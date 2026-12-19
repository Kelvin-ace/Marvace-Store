<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use Edaps\VariationEditor;

$db=db();$slug='test-variable-'.bin2hex(random_bytes(5));$productId=0;
try {
    $q=$db->prepare("INSERT INTO products (slug,name,description_html,product_type,stock_status,attributes_json) VALUES (?,'Variation Test','','variable','instock',?)");
    $q->execute([$slug,json_encode(['pa_color'=>['name'=>'pa_color'],'pa_size'=>['name'=>'pa_size']])]);$productId=(int)$db->lastInsertId();
    $editor=new VariationEditor($db);$input=['attributes'=>['pa_color'=>'black','pa_size'=>'m'],'sku'=>'VAR-TEST','regular_price'=>'120.00','sale_price'=>'99.00','stock_quantity'=>'2','status'=>'published'];
    $id=$editor->save($productId,null,$input);
    $q=$db->prepare('SELECT effective_price,stock_status FROM products WHERE id=?');$q->execute([$productId]);$parent=$q->fetch();
    if ($parent['effective_price']!=='99.00' || $parent['stock_status']!=='instock') throw new RuntimeException('Parent price or stock did not refresh.');
    try {$editor->save($productId,null,$input);throw new RuntimeException('Duplicate variation accepted.');}catch (RuntimeException $e) {if ($e->getMessage()==='Duplicate variation accepted.') throw $e;}
    $input['regular_price']='110.00';$input['sale_price']='';$input['stock_quantity']='0';$editor->save($productId,$id,$input);
    $q->execute([$productId]);$parent=$q->fetch();if ($parent['effective_price']!=='110.00' || $parent['stock_status']!=='outofstock') throw new RuntimeException('Variation update did not refresh parent.');
    echo "PASS: variation creation, unique attributes, pricing, stock and parent refresh\n";
} finally {
    if ($productId) {$db->prepare('DELETE FROM stock_movements WHERE product_id=?')->execute([$productId]);$db->prepare('DELETE FROM product_variations WHERE product_id=?')->execute([$productId]);$db->prepare('DELETE FROM products WHERE id=?')->execute([$productId]);}
}
