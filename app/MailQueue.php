<?php
declare(strict_types=1);
namespace Edaps;

use PDO;

final class MailQueue {
    public function __construct(private PDO $db) {}
    public function enqueue(string $key,string $recipient,string $subject,string $body): void {
        if (!filter_var($recipient,FILTER_VALIDATE_EMAIL)) return;
        $q=$this->db->prepare('INSERT IGNORE INTO mail_outbox (dedupe_key,recipient,subject,body_text) VALUES (?,?,?,?)');
        $q->execute([hash('sha256',$key),$recipient,$subject,$body]);
    }
    public function order(array $order): void {
        $number=$order['order_number'];$total='R'.$order['grand_total'];
        $link=Seo::baseUrl().'/track-order/';
        $this->enqueue('order:customer:'.$order['id'],$order['customer_email'],'MarvAce Store order '.$number,"Thank you for your order {$number}.\nTotal: {$total}\nTrack your order: {$link}\n");
        $admin=(string)\env_value('MAIL_ADMIN','info@marvace.store');
        $this->enqueue('order:admin:'.$order['id'],$admin,'New MarvAce Store order '.$number,"Order {$number} was paid.\nTotal: {$total}\nOpen the store administration to review it.\n");
    }
    public function deliver(int $limit=20,?int $onlyId=null): array {
        $limit=max(1,min($limit,100));
        if ($onlyId===null) {
            $this->db->exec("UPDATE mail_outbox SET status='pending',next_attempt_at=NOW() WHERE status='sending' AND claimed_at<DATE_SUB(NOW(),INTERVAL 10 MINUTE)");
            $this->db->exec("DELETE FROM mail_outbox WHERE status='sent' AND sent_at<DATE_SUB(NOW(),INTERVAL 30 DAY)");
        }
        $q=$this->db->prepare("SELECT * FROM mail_outbox WHERE status='pending' AND next_attempt_at<=NOW()".($onlyId===null?'':' AND id=?')." ORDER BY id LIMIT {$limit}");
        $q->execute($onlyId===null?[]:[$onlyId]);
        $counts=['sent'=>0,'deferred'=>0];
        foreach ($q->fetchAll() as $item) {
            $claim=$this->db->prepare("UPDATE mail_outbox SET status='sending',attempts=attempts+1,claimed_at=NOW() WHERE id=? AND status='pending'");$claim->execute([$item['id']]);
            if ($claim->rowCount()!==1) continue;
            try {
                Mail::send($item['recipient'],$item['subject'],$item['body_text']);
                $this->db->prepare("UPDATE mail_outbox SET status='sent',sent_at=NOW(),claimed_at=NULL,last_error_class=NULL WHERE id=?")->execute([$item['id']]);$counts['sent']++;
            } catch (\Throwable $e) {
                $minutes=min(1440,2**min(10,(int)$item['attempts']+1));
                $this->db->prepare("UPDATE mail_outbox SET status='pending',claimed_at=NULL,next_attempt_at=DATE_ADD(NOW(),INTERVAL {$minutes} MINUTE),last_error_class=? WHERE id=?")->execute([get_class($e),$item['id']]);
                error_log('MarvAce Store email delivery deferred for outbox item '.(int)$item['id'].': '.get_class($e));$counts['deferred']++;
            }
        }
        return $counts;
    }
}
