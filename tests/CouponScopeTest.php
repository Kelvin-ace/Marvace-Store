<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';

use Edaps\Coupons;

$db=db();
$rows=$db->query("SELECT id FROM products WHERE status='published' ORDER BY id LIMIT 2")->fetchAll(PDO::FETCH_COLUMN);
if (count($rows)<2) throw new RuntimeException('Two products are needed.');
$id=(int)$rows[0];$other=(int)$rows[1];$code='SCOPE'.strtoupper(bin2hex(random_bytes(5)));
$insert=$db->prepare("INSERT INTO coupons (code,kind,amount,status,product_ids_json) VALUES (?,'percent',10,'active',?)");
$insert->execute([$code,json_encode([$id])]);$couponId=(int)$db->lastInsertId();
try {
    $lines=[['product_id'=>$id,'unit_price'=>'100.00','quantity'=>1],['product_id'=>$other,'unit_price'=>'200.00','quantity'=>1]];
    $coupon=(new Coupons($db))->preview($code,30000,false,$lines);
    if ($coupon['discount_cents']!==1000) throw new RuntimeException('Restricted percentage discount used ineligible product.');
    try {(new Coupons($db))->preview($code,20000,false,[$lines[1]]);throw new RuntimeException('Ineligible cart accepted coupon.');}
    catch (RuntimeException $e) {if ($e->getMessage()==='Ineligible cart accepted coupon.') throw $e;}
    $q=$db->prepare('SELECT category_id FROM product_categories WHERE product_id=? LIMIT 1');$q->execute([$id]);$category=$q->fetchColumn();
    if ($category) {
        $db->prepare('UPDATE coupons SET product_ids_json=NULL,category_ids_json=? WHERE id=?')->execute([json_encode([(int)$category]),$couponId]);
        $coupon=(new Coupons($db))->preview($code,10000,false,[$lines[0]]);
        if ($coupon['discount_cents']!==1000) throw new RuntimeException('Category coupon missed eligible product.');
    }
    echo "PASS: product and category restricted coupons\n";
} finally {$db->prepare('DELETE FROM coupons WHERE id=?')->execute([$couponId]);}
