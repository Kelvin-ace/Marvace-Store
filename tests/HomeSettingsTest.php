<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use Edaps\HomeSettings;

$db=db();$home=new HomeSettings($db);$db->beginTransaction();
try {
    $slides=$home->slides();if (count($slides)!==5 || $slides[0]['title']!=='E-Daps') throw new RuntimeException('Default hero panels missing.');
    $slides[0]['title']='Test collection';$home->save(['slides'=>$slides]);
    if ($home->slides()[0]['title']!=='Test collection') throw new RuntimeException('Hero edit was not saved.');
    $slides[0]['image']='/media/wordpress/../missing.png';
    try {$home->save(['slides'=>$slides]);throw new RuntimeException('Invalid hero path accepted.');}
    catch (RuntimeException $e) {if ($e->getMessage()==='Invalid hero path accepted.') throw $e;}
    echo "PASS: editable homepage panels and local media validation\n";
} finally {$db->rollBack();}
