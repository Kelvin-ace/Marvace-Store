<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';

$_SESSION=[];
$db=db();
$user=['id'=>1,'full_name'=>'Test manager','role'=>'store_manager'];
$product=$db->query("SELECT * FROM products WHERE status<>'archived' ORDER BY id LIMIT 1")->fetch();
$category=$db->query("SELECT * FROM categories WHERE kind='product' ORDER BY id LIMIT 1")->fetch();
if (!$product || !$category) throw new RuntimeException('Catalog fixture is unavailable.');
$categories=$tags=$media=$variations=$movements=$categoryIds=$tagIds=$galleryIds=[];

$page='product';ob_start();require dirname(__DIR__).'/resources/views/admin.php';$productHtml=ob_get_clean();
if (!str_contains($productHtml,'action="/admin/products/'.$product['id'].'/delete/"') || !str_contains($productHtml,'name="_csrf"')) throw new RuntimeException('Product delete control is missing.');

$page='category';ob_start();require dirname(__DIR__).'/resources/views/admin.php';$categoryHtml=ob_get_clean();
if (!str_contains($categoryHtml,'action="/admin/categories/'.$category['id'].'/delete/"')) throw new RuntimeException('Category delete control is missing.');

$user['role']='inventory_manager';$page='product';ob_start();require dirname(__DIR__).'/resources/views/admin.php';$restrictedHtml=ob_get_clean();
if (str_contains($restrictedHtml,'action="/admin/products/'.$product['id'].'/delete/"')) throw new RuntimeException('Delete control leaked to a restricted role.');

echo "PASS: delete controls render for managers and stay hidden from restricted roles\n";
