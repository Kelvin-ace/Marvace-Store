<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use Edaps\MediaLibrary;

$db=db();$library=new MediaLibrary($db);$name=bin2hex(random_bytes(16)).'.png';$dir=dirname(__DIR__).'/public/media/uploads/2026/12';$path='/media/uploads/2026/12/'.$name;$file=$dir.'/'.$name;$id=0;
if (!is_dir($dir)) mkdir($dir,0755,true);
try {
    file_put_contents($file,'test image placeholder');
    $q=$db->prepare("INSERT INTO media (path,mime_type,title) VALUES (?,'image/png','Deletion test')");$q->execute([$path]);$id=(int)$db->lastInsertId();
    $db->prepare("INSERT INTO settings (key_name,value_json) VALUES ('media_deletion_test',?)")->execute([json_encode(['image'=>$path])]);
    try {$library->delete($id);throw new RuntimeException('Referenced image was deleted.');}
    catch (RuntimeException $e) {if ($e->getMessage()==='Referenced image was deleted.') throw $e;}
    $db->exec("DELETE FROM settings WHERE key_name='media_deletion_test'");
    $library->delete($id);$id=0;if (is_file($file)) throw new RuntimeException('Uploaded file remained after deletion.');
    echo "PASS: referenced image protection and safe uploaded-file deletion\n";
} finally {
    $db->exec("DELETE FROM settings WHERE key_name='media_deletion_test'");
    if ($id) $db->prepare('DELETE FROM media WHERE id=?')->execute([$id]);
    if (is_file($file)) unlink($file);
}
