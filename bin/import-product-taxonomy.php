<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
if (PHP_SAPI!=='cli') {http_response_code(403);exit;}
$source=$argv[1]??'';
if (!is_file($source)) {fwrite(STDERR,"Usage: php bin/import-product-taxonomy.php <WordPress-export.xml>\n");exit(2);}
$xml=simplexml_load_file($source,SimpleXMLElement::class,LIBXML_NONET);
if (!$xml) {fwrite(STDERR,"Invalid XML export\n");exit(1);}
$ns='http://wordpress.org/export/1.2/';$db=db();$termCount=0;$linkCount=0;
$db->beginTransaction();
try {
    $insert=$db->prepare('INSERT IGNORE INTO categories (kind,slug,name) VALUES (?,?,?)');
    foreach ($xml->channel->children($ns)->term as $term) {
        $tax=(string)$term->children($ns)->term_taxonomy;
        if (!in_array($tax,['product_cat','product_tag'],true)) continue;
        $slug=(string)$term->children($ns)->term_slug;
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$slug)) continue;
        $name=html_entity_decode((string)$term->children($ns)->term_name,ENT_QUOTES|ENT_HTML5);
        $insert->execute([$tax==='product_cat'?'product':'product_tag',$slug,$name]);$termCount++;
    }
    $findProduct=$db->prepare('SELECT id FROM products WHERE legacy_wp_id=?');
    $findTerm=$db->prepare('SELECT id FROM categories WHERE kind=? AND slug=?');
    $linkCategory=$db->prepare('INSERT IGNORE INTO product_categories (product_id,category_id) VALUES (?,?)');
    $linkTag=$db->prepare('INSERT IGNORE INTO product_tags (product_id,tag_id) VALUES (?,?)');
    foreach ($xml->channel->item as $item) {
        $wp=$item->children($ns);if ((string)$wp->post_type!=='product' || (string)$wp->status!=='publish') continue;
        $findProduct->execute([(int)$wp->post_id]);$productId=(int)$findProduct->fetchColumn();if (!$productId) continue;
        foreach ($item->category as $category) {
            $tax=(string)$category['domain'];if (!in_array($tax,['product_cat','product_tag'],true)) continue;
            $kind=$tax==='product_cat'?'product':'product_tag';$slug=(string)$category['nicename'];
            $findTerm->execute([$kind,$slug]);$termId=(int)$findTerm->fetchColumn();if (!$termId) continue;
            ($kind==='product'?$linkCategory:$linkTag)->execute([$productId,$termId]);$linkCount++;
        }
    }
    $db->commit();echo "Source terms checked: {$termCount}; product links checked: {$linkCount}\n";
} catch (Throwable $e) {$db->rollBack();throw $e;}
