<?php
declare(strict_types=1);

require dirname(__DIR__, 2).'/app/bootstrap.php';

$campaignProducts = [
    ['crimson-reign-varsity-jacket', 'Crimson Reign Varsity Jacket', '/media/campaign/hero-crimson-varsity.png', 'Glossy red statement jacket with an illustrated front patch.', 'Sweatshirts & Hoodies'],
    ['midnight-armor-puffer-jacket', 'Midnight Armor Puffer Jacket', '/media/campaign/hero-midnight-puffer.png', 'Glossy black hooded puffer jacket.', 'Sweatshirts & Hoodies'],
    ['shadow-motion-graphic-hoodie', 'Shadow Motion Graphic Hoodie', '/media/campaign/hero-shadow-hoodie.png', 'Black hoodie with E-DAPS graphic artwork.', 'Sweatshirts & Hoodies'],
    ['ivory-standard-polo', 'Ivory Standard Polo', '/media/campaign/hero-ivory-polo.png', 'White polo shirt with the E-DAPS emblem.', 'T-Shirts & Tops'],
    ['graffiti-spirit-tee', 'Graffiti Spirit Tee', '/media/campaign/hero-graffiti-tee.png', 'Black T-shirt with anime street art graphic.', 'T-Shirts & Tops'],
];

$db = db();
$db->beginTransaction();
try {
    $findMedia = $db->prepare('SELECT id FROM media WHERE path=? LIMIT 1');
    $addMedia = $db->prepare('INSERT INTO media (path,mime_type,alt_text,title) VALUES (?, ?, ?, ?)');
    $findProduct = $db->prepare('SELECT id FROM products WHERE slug=? LIMIT 1');
    $addProduct = $db->prepare("INSERT INTO products (slug,name,short_description,description_html,product_type,stock_status,thumbnail_media_id,status,published_at,attributes_json,display_order) VALUES (?,?,?,?,'simple','outofstock',?,'published',NOW(),'{}',80)");
    $findCategory = $db->prepare("SELECT id FROM categories WHERE kind='product' AND name=? LIMIT 1");
    $addCategory = $db->prepare('INSERT IGNORE INTO product_categories (product_id,category_id) VALUES (?,?)');
    foreach ($campaignProducts as [$slug,$name,$image,$description,$category]) {
        if (!is_file(dirname(__DIR__, 2).'/public'.$image)) throw new RuntimeException('Missing campaign image: '.$image);
        $findMedia->execute([$image]);
        $mediaId = $findMedia->fetchColumn();
        if (!$mediaId) {
            $addMedia->execute([$image,'image/png',$name,$name]);
            $mediaId = (int)$db->lastInsertId();
        }
        $findProduct->execute([$slug]);
        $productId = $findProduct->fetchColumn();
        if (!$productId) {
            $addProduct->execute([$slug,$name,$description,'<p>'.htmlspecialchars($description,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</p>',$mediaId]);
            $productId = (int)$db->lastInsertId();
        }
        $findCategory->execute([$category]);
        $categoryId = $findCategory->fetchColumn();
        if ($categoryId) $addCategory->execute([$productId,$categoryId]);
        echo $slug.PHP_EOL;
    }
    $db->commit();
} catch (Throwable $error) {
    $db->rollBack();
    throw $error;
}
