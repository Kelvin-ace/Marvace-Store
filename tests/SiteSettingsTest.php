<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use Edaps\SiteSettings;
$db=db();$settings=new SiteSettings($db);$db->beginTransaction();
try {
    $settings->saveSocial(['facebook'=>'https://www.facebook.com/edaps-test','pinterest'=>'','instagram'=>'#']);
    $links=$settings->social();
    if ($links['facebook']!=='https://www.facebook.com/edaps-test' || $links['pinterest']!=='#' || $links['instagram']!=='#') throw new RuntimeException('Social settings not saved.');
    try {$settings->saveSocial(['facebook'=>'javascript:alert(1)']);throw new RuntimeException('Unsafe URL accepted.');}
    catch (RuntimeException $e) {if ($e->getMessage()==='Unsafe URL accepted.') throw $e;}
    $settings->saveContact(['store_name'=>'Test Store','address'=>"1 Test Road\nCape Town",'email'=>'test@example.test','phone'=>'+27 67 686 0279']);
    $contact=$settings->contact();if ($contact['store_name']!=='Test Store' || $contact['email']!=='test@example.test') throw new RuntimeException('Contact settings not saved.');
    try {$settings->saveContact(['store_name'=>'Test','address'=>'Road','email'=>'bad','phone'=>'123']);throw new RuntimeException('Invalid contact accepted.');}
    catch (RuntimeException $e) {if ($e->getMessage()==='Invalid contact accepted.') throw $e;}
    echo "PASS: editable social links and store contact details, input validation\n";
} finally {$db->rollBack();}
