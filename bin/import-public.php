<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

// Public WXR content only. Customer, order, password and payment tables are deliberately excluded.
$source = $argv[1] ?? '';
if (!is_file($source)) { fwrite(STDERR, "Usage: php bin/import-public.php <WordPress-export.xml>\n"); exit(2); }
$pdo = db();
$existing = (int)$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn() + (int)$pdo->query('SELECT COUNT(*) FROM content')->fetchColumn();
if ($existing > 0 && !in_array('--replace-existing', $argv, true)) {
    fwrite(STDERR, "Public content already exists. Reimport would overwrite catalog or admin edits. Use --replace-existing only after a verified backup.\n");
    exit(2);
}
$xml = simplexml_load_file($source, SimpleXMLElement::class, LIBXML_NONET);
if (!$xml) { fwrite(STDERR, "Invalid XML export\n"); exit(1); }
$ns = 'http://wordpress.org/export/1.2/';
$contentNs = 'http://purl.org/rss/1.0/modules/content/';
$excerptNs = 'http://wordpress.org/export/1.2/excerpt/';
$items = $xml->channel->item;

function meta_values(SimpleXMLElement $item, string $ns): array {
    $out = [];
    foreach ($item->children($ns)->postmeta as $meta) {
        $node = $meta->children($ns);
        $out[(string)$node->meta_key] = (string)$node->meta_value;
    }
    return $out;
}
function wp_field(SimpleXMLElement $item, string $ns, string $field): string {
    return (string)$item->children($ns)->{$field};
}
function date_or_null(string $value): ?string {
    return preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $value) && !str_starts_with($value, '0000') ? $value : null;
}
function money_or_null(?string $value): ?string {
    return $value !== null && $value !== '' && is_numeric($value) ? number_format((float)$value, 2, '.', '') : null;
}
function media_id(PDO $pdo, ?string $wpId): ?int {
    if (!$wpId || !ctype_digit($wpId)) return null;
    $q = $pdo->prepare('SELECT id FROM media WHERE legacy_wp_id = ?'); $q->execute([$wpId]);
    $id = $q->fetchColumn(); return $id ? (int)$id : null;
}
function json_text(mixed $value): string { return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR); }

$counts = ['media'=>0,'pages'=>0,'posts'=>0,'products'=>0,'variations'=>0,'categories'=>0];
$pdo->beginTransaction();
try {
    // Attachment records precede product and content image relationships.
    $q = $pdo->prepare('INSERT INTO media (legacy_wp_id,path,mime_type,alt_text,title) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE path=VALUES(path),mime_type=VALUES(mime_type),alt_text=VALUES(alt_text),title=VALUES(title)');
    foreach ($items as $item) {
        if (wp_field($item,$ns,'post_type') !== 'attachment') continue;
        $meta = meta_values($item,$ns); $path = $meta['_wp_attached_file'] ?? '';
        if ($path === '' || str_contains($path, '..') || str_starts_with($path, '/')) continue;
        $q->execute([(int)wp_field($item,$ns,'post_id'), '/media/wordpress/' . $path, wp_field($item,$ns,'post_mime_type'), $meta['_wp_attachment_image_alt'] ?? '', html_entity_decode((string)$item->title, ENT_QUOTES | ENT_HTML5)]);
        $counts['media']++;
    }
    $categoryQuery = $pdo->prepare('INSERT INTO categories (kind,slug,name) VALUES (?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),id=LAST_INSERT_ID(id)');
    $relationQuery = $pdo->prepare('INSERT IGNORE INTO product_categories (product_id,category_id) VALUES (?,?)');
    $contentRelation = $pdo->prepare('INSERT IGNORE INTO content_categories (content_id,category_id) VALUES (?,?)');
    $productQuery = $pdo->prepare('INSERT INTO products (legacy_wp_id,slug,name,short_description,description_html,sku,product_type,regular_price,sale_price,effective_price,stock_quantity,stock_status,manage_stock,thumbnail_media_id,status,published_at,attributes_json) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE slug=VALUES(slug),name=VALUES(name),short_description=VALUES(short_description),description_html=VALUES(description_html),sku=VALUES(sku),product_type=VALUES(product_type),regular_price=VALUES(regular_price),sale_price=VALUES(sale_price),effective_price=VALUES(effective_price),stock_quantity=VALUES(stock_quantity),stock_status=VALUES(stock_status),manage_stock=VALUES(manage_stock),thumbnail_media_id=VALUES(thumbnail_media_id),published_at=VALUES(published_at),attributes_json=VALUES(attributes_json),id=LAST_INSERT_ID(id)');
    $galleryQuery = $pdo->prepare('INSERT INTO product_gallery (product_id,media_id,sort_order) VALUES (?,?,?) ON DUPLICATE KEY UPDATE sort_order=VALUES(sort_order)');
    $productIds = [];
    foreach ($items as $item) {
        if (wp_field($item,$ns,'post_type') !== 'product' || wp_field($item,$ns,'status') !== 'publish') continue;
        $meta = meta_values($item,$ns); $wpId=(int)wp_field($item,$ns,'post_id');
        $type='simple';
        foreach ($item->category as $category) if ((string)$category['domain']==='product_type') $type=(string)$category['nicename'];
        $attrs = isset($meta['_product_attributes']) ? @unserialize($meta['_product_attributes'], ['allowed_classes'=>false]) : [];
        if (!is_array($attrs)) $attrs=[];
        $stock = isset($meta['_stock']) && $meta['_stock']!=='' && is_numeric($meta['_stock']) ? (int)$meta['_stock'] : null;
        $productQuery->execute([$wpId,wp_field($item,$ns,'post_name'),html_entity_decode((string)$item->title,ENT_QUOTES|ENT_HTML5),(string)$item->children($excerptNs)->encoded,(string)$item->children($contentNs)->encoded,$meta['_sku']??null,$type,money_or_null($meta['_regular_price']??null),money_or_null($meta['_sale_price']??null),money_or_null($meta['_price']??null),$stock,$meta['_stock_status']??'instock',($meta['_manage_stock']??'no')==='yes'?1:0,media_id($pdo,$meta['_thumbnail_id']??null),'published',date_or_null(wp_field($item,$ns,'post_date')),json_text($attrs)]);
        $id=(int)$pdo->lastInsertId(); $productIds[$wpId]=$id; $counts['products']++;
        foreach (explode(',', $meta['_product_image_gallery']??'') as $index=>$galleryWpId) {
            $mid=media_id($pdo,trim($galleryWpId)); if ($mid) $galleryQuery->execute([$id,$mid,$index]);
        }
        foreach ($item->category as $category) {
            if ((string)$category['domain']!=='product_cat') continue;
            $slug=(string)$category['nicename']; $categoryQuery->execute(['product',$slug,html_entity_decode((string)$category,ENT_QUOTES|ENT_HTML5)]);
            $relationQuery->execute([$id,(int)$pdo->lastInsertId()]); $counts['categories']++;
        }
    }
    $variationQuery = $pdo->prepare('INSERT INTO product_variations (legacy_wp_id,product_id,sku,attributes_json,regular_price,sale_price,effective_price,stock_quantity,stock_status,manage_stock,image_media_id,status,sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE product_id=VALUES(product_id),sku=VALUES(sku),attributes_json=VALUES(attributes_json),regular_price=VALUES(regular_price),sale_price=VALUES(sale_price),effective_price=VALUES(effective_price),stock_quantity=VALUES(stock_quantity),stock_status=VALUES(stock_status),manage_stock=VALUES(manage_stock),image_media_id=VALUES(image_media_id),status=VALUES(status),sort_order=VALUES(sort_order)');
    foreach ($items as $item) {
        if (wp_field($item,$ns,'post_type')!=='product_variation' || wp_field($item,$ns,'status')!=='publish') continue;
        $parent=(int)wp_field($item,$ns,'post_parent'); if (!isset($productIds[$parent])) continue;
        $meta=meta_values($item,$ns); $attrs=[];
        foreach ($meta as $key=>$value) if (str_starts_with($key,'attribute_')) $attrs[substr($key,10)]=$value;
        $stock=isset($meta['_stock']) && $meta['_stock']!=='' && is_numeric($meta['_stock']) ? (int)$meta['_stock'] : null;
        $variationQuery->execute([(int)wp_field($item,$ns,'post_id'),$productIds[$parent],$meta['_sku']??null,json_text($attrs),money_or_null($meta['_regular_price']??null),money_or_null($meta['_sale_price']??null),money_or_null($meta['_price']??null),$stock,$meta['_stock_status']??'instock',($meta['_manage_stock']??'no')==='yes'?1:0,media_id($pdo,$meta['_thumbnail_id']??null),'published',(int)wp_field($item,$ns,'menu_order')]);
        $counts['variations']++;
    }
    $contentQuery = $pdo->prepare('INSERT INTO content (legacy_wp_id,kind,slug,title,body_html,structured_json,excerpt_html,template,featured_media_id,status,published_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE slug=VALUES(slug),title=VALUES(title),body_html=VALUES(body_html),structured_json=VALUES(structured_json),excerpt_html=VALUES(excerpt_html),template=VALUES(template),featured_media_id=VALUES(featured_media_id),published_at=VALUES(published_at),updated_at=VALUES(updated_at),id=LAST_INSERT_ID(id)');
    foreach ($items as $item) {
        $type=wp_field($item,$ns,'post_type'); if (!in_array($type,['page','post'],true) || wp_field($item,$ns,'status')!=='publish') continue;
        $meta=meta_values($item,$ns);
        $structured=$meta['_elementor_data']??null;
        if ($structured!==null && json_decode($structured,true)===null) $structured=null;
        $contentQuery->execute([(int)wp_field($item,$ns,'post_id'),$type,wp_field($item,$ns,'post_name'),html_entity_decode((string)$item->title,ENT_QUOTES|ENT_HTML5),(string)$item->children($contentNs)->encoded,$structured,(string)$item->children($excerptNs)->encoded,$meta['_wp_page_template']??null,media_id($pdo,$meta['_thumbnail_id']??null),'published',date_or_null(wp_field($item,$ns,'post_date')),date_or_null(wp_field($item,$ns,'post_modified'))]);
        $id=(int)$pdo->lastInsertId(); $counts[$type==='page'?'pages':'posts']++;
        foreach ($item->category as $category) {
            if ((string)$category['domain']!=='category') continue;
            $slug=(string)$category['nicename']; $categoryQuery->execute(['post',$slug,html_entity_decode((string)$category,ENT_QUOTES|ENT_HTML5)]);
            $contentRelation->execute([$id,(int)$pdo->lastInsertId()]); $counts['categories']++;
        }
    }
    $pdo->commit();
} catch (Throwable $e) { $pdo->rollBack(); throw $e; }
foreach ($counts as $kind=>$count) echo "{$kind}: {$count}\n";
