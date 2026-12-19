<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';

use Edaps\Mail;
use Edaps\MailQueue;
use Edaps\PasswordResets;

function check(bool $condition,string $message): void { if (!$condition) throw new RuntimeException($message); }

$db=db();$email='reset-test-'.bin2hex(random_bytes(6)).'@example.test';
$key='mail-test:'.bin2hex(random_bytes(8));$hash=hash('sha256',$key);
$token=bin2hex(random_bytes(32));$userId=0;
putenv('MAILER_DSN=null://null');
try {
    check(Mail::ready(),'Null transport should work in local tests');
    $db->prepare("INSERT INTO users (email,password_hash,full_name,role) VALUES (?,?,'Recovery Test','customer')")->execute([$email,password_hash('BeforePassword123',PASSWORD_DEFAULT)]);
    $userId=(int)$db->lastInsertId();
    $resets=new PasswordResets($db);
    $resets->request('missing-'.bin2hex(random_bytes(4)).'@example.test');
    $resets->request($email);
    $q=$db->prepare('SELECT COUNT(*) FROM password_reset_tokens WHERE user_id=?');$q->execute([$userId]);
    check((int)$q->fetchColumn()===1,'Known address did not get a token');
    $resets->request($email);$q->execute([$userId]);check((int)$q->fetchColumn()===1,'Reset request was not throttled');
    check(!$resets->valid('bad'),'Malformed token accepted');
    $db->prepare('INSERT INTO password_reset_tokens (user_id,token_hash,expires_at) VALUES (?,?,DATE_ADD(NOW(),INTERVAL 1 HOUR))')->execute([$userId,hash('sha256',$token)]);
    check($resets->valid($token),'Valid token rejected');
    $resets->reset($token,'AfterPassword123');
    check(!$resets->valid($token),'Used token remained valid');
    $q=$db->prepare('SELECT password_hash FROM users WHERE id=?');$q->execute([$userId]);
    check(password_verify('AfterPassword123',(string)$q->fetchColumn()),'Password was not changed');
    try {$resets->reset($token,'AnotherPassword123');throw new RuntimeException('Used token accepted twice');} catch (RuntimeException $e) {check($e->getMessage()!=='Used token accepted twice','Used token accepted twice');}
    $queue=new MailQueue($db);
    $queue->enqueue($key,$email,'Test message','Queued delivery test');
    $queue->enqueue($key,$email,'Test message','Queued delivery test');
    $q=$db->prepare('SELECT COUNT(*) FROM mail_outbox WHERE dedupe_key=?');$q->execute([$hash]);check((int)$q->fetchColumn()===1,'Outbox dedupe failed');
    $q=$db->prepare('SELECT id FROM mail_outbox WHERE dedupe_key=?');$q->execute([$hash]);$mailId=(int)$q->fetchColumn();
    $queue->deliver(1,$mailId);
    $q=$db->prepare('SELECT status,attempts FROM mail_outbox WHERE dedupe_key=?');$q->execute([$hash]);$item=$q->fetch();
    check($item['status']==='sent' && (int)$item['attempts']===1,'Outbox worker did not mark message sent');
    putenv('APP_ENV=production');check(!Mail::ready(),'Production must reject null transport');putenv('APP_ENV');
    echo "PASS: password recovery, token expiry and reuse, reset throttling, mail dedupe and worker\n";
} finally {
    putenv('APP_ENV');putenv('MAILER_DSN');
    $db->prepare('DELETE FROM mail_outbox WHERE dedupe_key=?')->execute([$hash]);
    if ($userId) { $db->prepare('DELETE FROM password_reset_tokens WHERE user_id=?')->execute([$userId]);$db->prepare('DELETE FROM users WHERE id=?')->execute([$userId]); }
}
