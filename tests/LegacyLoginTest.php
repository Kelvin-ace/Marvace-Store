<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';

use Edaps\Auth;

$sessionDir=dirname(__DIR__).'/storage/sessions';
if (!is_dir($sessionDir)) mkdir($sessionDir,0700,true);
ini_set('session.save_path',$sessionDir);
session_start();
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$db=db();
$db->beginTransaction();
try {
    $password='test-password-legacy!';
    $legacyHashes=[
        '$P$BTtfja6LsndWc4EZHm.Wv0/AP4Ju6.1',
        '$wp'.password_hash(base64_encode(hash_hmac('sha384',$password,'wp-sha384',true)),PASSWORD_BCRYPT),
    ];
    foreach ($legacyHashes as $index=>$hash) {
        $email='legacy-test-'.$index.'-'.bin2hex(random_bytes(4)).'@example.invalid';
        $db->prepare("INSERT INTO users (email,password_hash,full_name,role) VALUES (?,?,'Legacy test','customer')")->execute([$email,$hash]);
        $id=(int)$db->lastInsertId();
        (new Auth($db))->login($email,$password);
        if ((int)($_SESSION['user_id']??0)!==$id) throw new RuntimeException('Legacy login did not establish a session');
        $q=$db->prepare('SELECT password_hash FROM users WHERE id=?');$q->execute([$id]);
        $upgraded=(string)$q->fetchColumn();
        if (str_starts_with($upgraded,'$P$') || str_starts_with($upgraded,'$wp$') || !password_verify($password,$upgraded)) throw new RuntimeException('Legacy hash was not upgraded');
    }
    $db->rollBack();
    echo "PASS: legacy account login establishes a session and upgrades both hash formats\n";
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    throw $e;
}
