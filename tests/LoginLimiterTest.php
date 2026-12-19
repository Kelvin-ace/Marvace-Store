<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use Edaps\LoginLimiter;
$db=db();$email='limit-'.bin2hex(random_bytes(8)).'@example.test';$ip='test-'.bin2hex(random_bytes(8));
$account=hash('sha256','account:'.$email.':'.$ip);$ipHash=hash('sha256','ip:'.$ip);
try {
    $limiter=new LoginLimiter($db,$email,$ip);
    for ($i=0;$i<5;$i++) {$limiter->check();$limiter->failed();}
    try {$limiter->check();throw new RuntimeException('Account/IP bucket did not block');} catch (RuntimeException $e) {if ($e->getMessage()==='Account/IP bucket did not block') throw $e;}
    $q=$db->prepare('SELECT failed_count,blocked_until FROM login_attempts WHERE bucket_hash=?');$q->execute([$account]);$state=$q->fetch();
    if ((int)$state['failed_count']!==5 || $state['blocked_until']===null) throw new RuntimeException('Limiter state incorrect');
    $limiter->succeeded();$q->execute([$account]);if ($q->fetch()) throw new RuntimeException('Account bucket not cleared');
    echo "PASS: persistent login throttling and bucket cleanup\n";
} finally { $db->prepare('DELETE FROM login_attempts WHERE bucket_hash IN (?,?)')->execute([$account,$ipHash]); }
