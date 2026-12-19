<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';

use Edaps\Catalog;
use Edaps\ProductEditor;

$db=db();$id=0;$slug='test-catalog-'.bin2hex(random_bytes(5));
$categoryId=(int)$db->query("SELECT id FROM categories WHERE kind='product' ORDER BY id LIMIT 1")->fetchColumn();
try {
    $input=['name'=>'Catalog Test Product','slug'=>$slug,'regular_price'=>'125.00','sale_price'=>'99.50','stock_quantity'=>'3','status'=>'published','description_html'=>'<p>Catalog test.</p>','category_id'=>$categoryId];
    $id=(new ProductEditor($db))->create($input);
    $product=(new Catalog($db))->product($slug);
    if (!$product || (int)$product['id']!==$id || $product['effective_price']!=='99.50' || (int)$product['stock_quantity']!==3 || (int)$product['manage_stock']!==1) throw new RuntimeException('Created product not available with expected values.');
    (new ProductEditor($db))->update($id,['name'=>'Updated Catalog Product','sku'=>'TEST-1','short_description'=>'Updated','description_html'=>'<p>Updated.</p>','regular_price'=>'150.00','sale_price'=>'','stock_quantity'=>'0','status'=>'draft','thumbnail_media_id'=>'0','category_ids'=>$categoryId?[(string)$categoryId]:[],'meta_title'=>'Test SEO title','meta_description'=>'Test SEO description']);
    if ((new Catalog($db))->product($slug)!==null) throw new RuntimeException('Draft product remained public.');
    $q=$db->prepare('SELECT name,effective_price,stock_status,meta_title FROM products WHERE id=?');$q->execute([$id]);$updated=$q->fetch();
    if ($updated['name']!=='Updated Catalog Product' || $updated['effective_price']!=='150.00' || $updated['stock_status']!=='outofstock' || $updated['meta_title']!=='Test SEO title') throw new RuntimeException('Product update mismatch.');
    try {(new ProductEditor($db))->create($input);throw new RuntimeException('Duplicate slug accepted.');}
    catch (RuntimeException $e) {if ($e->getMessage()==='Duplicate slug accepted.') throw $e;}
    echo "PASS: product creation and edit, visibility, pricing, stock, duplicate slug\n";
} finally {
    if ($id) {$db->prepare('DELETE FROM stock_movements WHERE product_id=?')->execute([$id]);$db->prepare('DELETE FROM product_categories WHERE product_id=?')->execute([$id]);$db->prepare('DELETE FROM products WHERE id=?')->execute([$id]);}
}
