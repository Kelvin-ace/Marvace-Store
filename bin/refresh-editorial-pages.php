<?php
declare(strict_types=1);

// Run once after the WordPress public import. Existing admin edits are protected.
require dirname(__DIR__).'/app/bootstrap.php';

$source=dirname(__DIR__).'/resources/editorial';
$pages=[
    'frequently-asked-questions'=>['title'=>'Frequently Asked Questions','marker'=>'completely transform efficient'],
    'returns-exchanges'=>['title'=>'Returns & Exchanges','marker'=>'reytheme'],
    'privacy-policy-2'=>['title'=>'Privacy Policy','marker'=>'shopify'],
    'terms-conditions'=>['title'=>'Terms and Conditions','marker'=>'shopify'],
];
$db=db();
$find=$db->prepare('SELECT id,body_html,structured_json FROM content WHERE kind=? AND slug=? FOR UPDATE');
$update=$db->prepare('UPDATE content SET title=?,body_html=?,structured_json=NULL,template=?,meta_title=?,meta_description=?,updated_at=NOW() WHERE id=?');
$db->beginTransaction();
try {
    foreach ($pages as $slug=>$config) {
        $find->execute(['page',$slug]);
        $row=$find->fetch(PDO::FETCH_ASSOC);
        if (!$row) { echo "Missing imported page: {$slug}\n"; continue; }
        $old=strtolower((string)$row['body_html'].' '.(string)$row['structured_json']);
        if (!str_contains($old,$config['marker'])) { echo "Preserved existing edits: {$slug}\n"; continue; }
        $html=file_get_contents($source.'/'.$slug.'.html');
        if ($html===false) throw new RuntimeException("Cannot read page copy: {$slug}");
        $intro=trim(preg_replace('/\s+/u',' ',strip_tags($html))??'');
        $update->execute([$config['title'],$html,'template-compact.php',$config['title'].' | E Daps Fashion',mb_substr($intro,0,155),(int)$row['id']]);
        echo "Updated: {$slug}\n";
    }
    $db->commit();
} catch (Throwable $error) {
    $db->rollBack();
    throw $error;
}
