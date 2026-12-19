<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';

$db=db();
foreach ([
    'products'=>'id BIGINT PRIMARY KEY, status VARCHAR(20) NOT NULL',
    'cart_items'=>'id BIGINT PRIMARY KEY, product_id BIGINT NOT NULL',
    'categories'=>'id BIGINT PRIMARY KEY, kind VARCHAR(20) NOT NULL, parent_id BIGINT NULL',
    'product_categories'=>'product_id BIGINT NOT NULL, category_id BIGINT NOT NULL',
    'content_categories'=>'category_id BIGINT NOT NULL',
    'content_tags'=>'tag_id BIGINT NOT NULL',
    'product_tags'=>'tag_id BIGINT NOT NULL',
    'coupons'=>'category_ids_json TEXT NULL',
] as $table=>$columns) $db->exec("CREATE TEMPORARY TABLE {$table} ({$columns}) ENGINE=InnoDB");

$db->exec("INSERT INTO products (id,status) VALUES (7,'published')");
$db->exec('INSERT INTO cart_items (id,product_id) VALUES (1,7)');
(new Edaps\ProductEditor($db))->archive(7);
if ($db->query('SELECT status FROM products WHERE id=7')->fetchColumn()!=='archived' || (int)$db->query('SELECT COUNT(*) FROM cart_items')->fetchColumn()!==0) throw new RuntimeException('Product deletion did not remove it from shopping and carts.');

$db->exec("INSERT INTO categories (id,kind,parent_id) VALUES (11,'product',NULL),(12,'product',11),(13,'product',12)");
$db->exec('INSERT INTO product_categories (product_id,category_id) VALUES (7,12)');
$db->exec("INSERT INTO coupons (category_ids_json) VALUES ('[12]')");
try {(new Edaps\CategoryEditor($db))->delete(12);throw new RuntimeException('Coupon guard did not block category deletion.');}
catch (RuntimeException $e) {if (!str_contains($e->getMessage(),'coupon')) throw $e;}
$db->exec('DELETE FROM coupons');
(new Edaps\CategoryEditor($db))->delete(12);
if ((int)$db->query('SELECT COUNT(*) FROM categories')->fetchColumn()!==2 || (int)$db->query('SELECT parent_id FROM categories WHERE id=13')->fetchColumn()!==11 || (int)$db->query('SELECT COUNT(*) FROM product_categories')->fetchColumn()!==0 || (int)$db->query('SELECT COUNT(*) FROM products')->fetchColumn()!==1) throw new RuntimeException('Category deletion removed the wrong records.');

echo "PASS: product archive clears carts; category deletion preserves products, reparents children, and blocks coupon scopes\n";
