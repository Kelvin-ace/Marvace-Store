<?php
declare(strict_types=1);
namespace Edaps;

use PDO;
use RuntimeException;

final class AdminReports {
    public function __construct(private PDO $db) {}
    public function dashboard(?string $from,?string $to): array {
        $from=$from?:date('Y-m-d',strtotime('-30 days'));$to=$to?:date('Y-m-d');
        foreach ([$from,$to] as $date) { $d=\DateTimeImmutable::createFromFormat('!Y-m-d',$date);if (!$d || $d->format('Y-m-d')!==$date) throw new RuntimeException('Invalid report date.'); }
        if ($from>$to) throw new RuntimeException('Report start must precede report end.');
        $params=[$from,$to];$paid="status IN ('processing','on_hold','completed','refunded')";
        $q=$this->db->prepare("SELECT COUNT(*) AS paid_orders,COALESCE(SUM(subtotal),0) AS merchandise,COALESCE(SUM(discount_total),0) AS discounts,COALESCE(SUM(shipping_total),0) AS shipping,COALESCE(SUM(tax_total),0) AS tax,COALESCE(SUM(grand_total),0) AS collected FROM orders WHERE {$paid} AND DATE(created_at) BETWEEN ? AND ?");
        $q->execute($params);$financials=$q->fetch();
        $q=$this->db->prepare('SELECT status,COUNT(*) AS count FROM orders WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY status');$q->execute($params);$statuses=[];foreach ($q->fetchAll() as $row) $statuses[$row['status']]=(int)$row['count'];
        $q=$this->db->prepare("SELECT DATE(created_at) AS day,COUNT(*) AS orders,COALESCE(SUM(grand_total),0) AS total FROM orders WHERE {$paid} AND DATE(created_at) BETWEEN ? AND ? GROUP BY DATE(created_at) ORDER BY day");$q->execute($params);$trend=$q->fetchAll();
        $q=$this->db->prepare("SELECT i.product_id,i.name,SUM(i.quantity) AS units,COALESCE(SUM(i.line_total),0) AS merchandise_total FROM order_items i JOIN orders o ON o.id=i.order_id WHERE o.{$paid} AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY i.product_id,i.name ORDER BY units DESC LIMIT 10");$q->execute($params);$best=$q->fetchAll();
        $q=$this->db->prepare('SELECT order_number,status,grand_total,created_at FROM orders WHERE DATE(created_at) BETWEEN ? AND ? ORDER BY id DESC LIMIT 10');$q->execute($params);$recent=$q->fetchAll();
        $q=$this->db->prepare("SELECT COUNT(*) FROM payments WHERE status='failed' AND DATE(created_at) BETWEEN ? AND ?");$q->execute($params);$failedPayments=(int)$q->fetchColumn();
        $q=$this->db->prepare("SELECT COALESCE(SUM(amount),0) FROM refunds WHERE status='processed' AND DATE(updated_at) BETWEEN ? AND ?");$q->execute($params);$refundTotal=$q->fetchColumn();
        $inventory=$this->db->query("SELECT (SELECT COUNT(*) FROM products p WHERE p.status='published' AND p.product_type='simple' AND p.manage_stock=1 AND p.stock_quantity BETWEEN 1 AND COALESCE(p.low_stock_threshold,2))+(SELECT COUNT(*) FROM product_variations v JOIN products p ON p.id=v.product_id WHERE p.status='published' AND v.status='published' AND v.manage_stock=1 AND v.stock_quantity BETWEEN 1 AND COALESCE(v.low_stock_threshold,2)) AS low_stock,(SELECT COUNT(*) FROM products WHERE status='published' AND stock_status='outofstock') AS out_of_stock")->fetch();
        return compact('from','to','financials','statuses','trend','best','recent','failedPayments','refundTotal','inventory');
    }
}
