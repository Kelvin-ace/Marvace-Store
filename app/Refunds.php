<?php
declare(strict_types=1);
namespace Edaps;

use PDO;
use RuntimeException;

final class Refunds {
    public function __construct(private PDO $db,private Paystack $gateway) {}

    public function initiate(int $orderId,int $amountCents,string $reason,bool $restoreStock,?int $actorUserId): int {
        $reason=mb_substr(trim($reason),0,500);
        if ($amountCents<1 || $reason==='') throw new RuntimeException('Enter a refund amount and reason.');
        $reference='EDRF_'.strtoupper(bin2hex(random_bytes(12)));
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare('SELECT o.status,p.id AS payment_id,p.reference AS payment_reference,p.amount,p.currency,p.status AS payment_status,p.provider FROM orders o JOIN payments p ON p.order_id=o.id WHERE o.id=? ORDER BY p.id DESC LIMIT 1 FOR UPDATE');$q->execute([$orderId]);$order=$q->fetch();
            if (!$order || !in_array($order['status'],['processing','on_hold','completed'],true) || $order['currency']!=='ZAR' || $order['payment_status']!=='success' || $order['provider']!=='paystack') throw new RuntimeException('This order is not eligible for a provider refund.');
            $q=$this->db->prepare("SELECT COALESCE(SUM(amount),0) FROM refunds WHERE payment_id=? AND status NOT IN ('failed')");$q->execute([$order['payment_id']]);
            $reserved=(int)round((float)$q->fetchColumn()*100);$paid=(int)round((float)$order['amount']*100);
            if ($amountCents>$paid-$reserved) throw new RuntimeException('Refund exceeds the remaining paid amount.');
            if ($restoreStock && $amountCents!==$paid) throw new RuntimeException('Stock can only be restored with a full refund.');
            $q=$this->db->prepare("INSERT INTO refunds (order_id,payment_id,reference,amount,currency,status,reason,restore_stock,actor_user_id) VALUES (?,?,?,?,?,'initiating',?,?,?)");
            $q->execute([$orderId,$order['payment_id'],$reference,number_format($amountCents/100,2,'.',''),'ZAR',$reason,$restoreStock?1:0,$actorUserId]);$id=(int)$this->db->lastInsertId();
            $this->db->commit();
        } catch (\Throwable $e) {$this->db->rollBack();throw $e;}
        try {
            $provider=$this->gateway->refund((string)$order['payment_reference'],$amountCents,$reference,$reason);
            $this->applyProvider($id,$provider);
        } catch (\Throwable $e) {
            $this->db->prepare("UPDATE refunds SET status='unknown' WHERE id=? AND status='initiating'")->execute([$id]);
            throw new RuntimeException('Refund state could not be confirmed. Check Paystack using reference '.$reference.' before another attempt.',0,$e);
        }
        return $id;
    }

    public function reconcile(int $limit=50): array {
        $limit=max(1,min(200,$limit));$counts=['processed'=>0,'pending'=>0,'failed'=>0,'deferred'=>0];
        $q=$this->db->query("SELECT id,provider_refund_id FROM refunds WHERE status IN ('pending','processing','needs-attention') AND provider_refund_id IS NOT NULL ORDER BY id LIMIT {$limit}");
        foreach ($q->fetchAll() as $row) {
            try {$data=$this->gateway->refundStatus((int)$row['provider_refund_id']);$status=$this->applyProvider((int)$row['id'],$data);$counts[$status==='processed'?'processed':($status==='failed'?'failed':'pending')]++;}
            catch (\Throwable $e) {error_log('EDAPS refund reconciliation deferred: '.get_class($e));$counts['deferred']++;}
        }
        return $counts;
    }

    public function refreshFromEvent(array $data): void {
        $providerId=(int)($data['id']??0);$reference=(string)($data['refund_reference']??$data['reference']??'');
        if ($providerId<1 && $reference==='') return;
        $q=$this->db->prepare('SELECT id,provider_refund_id FROM refunds WHERE provider_refund_id=? OR reference=? LIMIT 1');$q->execute([$providerId,$reference]);$row=$q->fetch();
        if (!$row || !$row['provider_refund_id']) return;
        $this->applyProvider((int)$row['id'],$this->gateway->refundStatus((int)$row['provider_refund_id']));
    }

    public function applyProvider(int $refundId,array $data): string {
        $status=(string)($data['status']??'');$providerId=(int)($data['id']??0);
        if ($providerId<1 || !in_array($status,['pending','processing','needs-attention','processed','failed'],true)) throw new RuntimeException('Unexpected provider refund response.');
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare('SELECT r.*,p.amount AS paid_amount FROM refunds r JOIN payments p ON p.id=r.payment_id WHERE r.id=? FOR UPDATE');$q->execute([$refundId]);$refund=$q->fetch();
            if (!$refund || ($refund['provider_refund_id']!==null && (int)$refund['provider_refund_id']!==$providerId)) throw new RuntimeException('Refund record mismatch.');
            if ((int)($data['amount']??-1)!==(int)round((float)$refund['amount']*100) || ($data['currency']??'')!==$refund['currency']) throw new RuntimeException('Refund amount or currency mismatch.');
            if ($refund['status']==='processed' || $refund['status']==='failed') {$this->db->commit();return $refund['status'];}
            $this->db->prepare('UPDATE refunds SET provider_refund_id=?,status=? WHERE id=?')->execute([$providerId,$status,$refundId]);
            if ($status==='processed') {
                if ($refund['restore_stock'] && $refund['stock_restored_at']===null) $this->restoreStock($refund);
                $q=$this->db->prepare("SELECT COALESCE(SUM(amount),0) FROM refunds WHERE payment_id=? AND status='processed'");$q->execute([$refund['payment_id']]);
                if ((int)round((float)$q->fetchColumn()*100)>=(int)round((float)$refund['paid_amount']*100)) {
                    $q=$this->db->prepare('SELECT status FROM orders WHERE id=? FOR UPDATE');$q->execute([$refund['order_id']]);$old=(string)$q->fetchColumn();
                    if (in_array($old,['processing','on_hold','completed'],true)) {
                        $this->db->prepare("UPDATE orders SET status='refunded' WHERE id=?")->execute([$refund['order_id']]);
                        $this->db->prepare("INSERT INTO order_status_history (order_id,old_status,new_status,note) VALUES (?,?,'refunded','Provider refund processed')")->execute([$refund['order_id'],$old]);
                    }
                }
            }
            $this->db->commit();return $status;
        } catch (\Throwable $e) {$this->db->rollBack();throw $e;}
    }

    private function restoreStock(array $refund): void {
        $q=$this->db->prepare('SELECT product_id,variation_id,quantity FROM order_items WHERE order_id=? ORDER BY id FOR UPDATE');$q->execute([$refund['order_id']]);
        foreach ($q->fetchAll() as $item) {
            $table=$item['variation_id']?'product_variations':'products';$stockId=(int)($item['variation_id']?:$item['product_id']);
            $q=$this->db->prepare("SELECT manage_stock,stock_quantity FROM {$table} WHERE id=? FOR UPDATE");$q->execute([$stockId]);$stock=$q->fetch();
            if (!$stock || !$stock['manage_stock']) continue;
            $after=(int)$stock['stock_quantity']+(int)$item['quantity'];
            $this->db->prepare("UPDATE {$table} SET stock_quantity=?,stock_status='instock' WHERE id=?")->execute([$after,$stockId]);
            (new StockMovements($this->db))->record((int)$item['product_id'],$item['variation_id']?(int)$item['variation_id']:null,(int)$refund['order_id'],null,(int)$item['quantity'],$after,'refund_restock');
            if ($item['variation_id']) $this->db->prepare("UPDATE products SET stock_status='instock' WHERE id=?")->execute([$item['product_id']]);
        }
        $this->db->prepare('UPDATE refunds SET stock_restored_at=NOW() WHERE id=?')->execute([$refund['id']]);
    }
}
