<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';

$db=db();
$counts=[];
foreach (['products','product_variations','orders','content','users'] as $table) {
    $sql=match($table) {
        'products'=>"SELECT COUNT(*) FROM products WHERE status<>'archived'",
        'product_variations'=>"SELECT COUNT(*) FROM product_variations v JOIN products p ON p.id=v.product_id WHERE p.status<>'archived'",
        default=>"SELECT COUNT(*) FROM {$table}",
    };
    $counts[$table]=(int)$db->query($sql)->fetchColumn();
}
$report=(new Edaps\AdminReports($db))->dashboard('', '');
$dashboardProducts=$db->query("SELECT p.id,p.name,p.effective_price,p.stock_quantity,p.stock_status,m.path AS image_path FROM products p LEFT JOIN media m ON m.id=p.thumbnail_media_id WHERE p.status<>'archived' ORDER BY p.display_order,p.id DESC LIMIT 7")->fetchAll();
$page='dashboard';
$user=['full_name'=>'E-DAPS manager'];
$_SERVER['REQUEST_URI']='/admin/';
require dirname(__DIR__).'/resources/views/admin.php';
