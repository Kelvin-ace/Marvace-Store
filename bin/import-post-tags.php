<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';

$source=$argv[1]??'';
if (!is_file($source)) {fwrite(STDERR,"Usage: php bin/import-post-tags.php <WordPress-export.xml>\n");exit(2);}
$xml=simplexml_load_file($source,SimpleXMLElement::class,LIBXML_NONET);
if (!$xml) throw new RuntimeException('Invalid export.');
$db=db();$ns='http://wordpress.org/export/1.2/';$count=0;
$term=$db->prepare("INSERT INTO categories (kind,slug,name) VALUES ('post_tag',?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),id=LAST_INSERT_ID(id)");
$relation=$db->prepare('INSERT IGNORE INTO content_tags (content_id,tag_id) VALUES (?,?)');
$find=$db->prepare("SELECT id FROM content WHERE legacy_wp_id=? AND kind='post'");
$db->beginTransaction();
try {
    foreach ($xml->channel->item as $item) {
        $wp=$item->children($ns);
        if ((string)$wp->post_type!=='post' || (string)$wp->status!=='publish') continue;
        $find->execute([(int)$wp->post_id]);$id=$find->fetchColumn();if (!$id) continue;
        foreach ($item->category as $category) {
            if ((string)$category['domain']!=='post_tag') continue;
            $slug=(string)$category['nicename'];
            if (!preg_match('/^[a-z0-9-]{1,190}$/',$slug)) continue;
            $term->execute([$slug,html_entity_decode((string)$category,ENT_QUOTES|ENT_HTML5)]);
            $relation->execute([(int)$id,(int)$db->lastInsertId()]);$count++;
        }
    }
    $db->commit();
} catch (Throwable $e) {$db->rollBack();throw $e;}
echo "Imported {$count} post tag relationships.\n";
