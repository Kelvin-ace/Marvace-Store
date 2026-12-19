<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';

$db=db();
$ip='test-'.bin2hex(random_bytes(8));
$key=(string)env_value('APP_KEY','');
$bucket=$key!=='' ? hash_hmac('sha256','contact:'.$ip,$key) : hash('sha256','contact:'.$ip);
try {
    $limiter=new Edaps\ContactLimiter($db);
    for ($i=0;$i<5;$i++) $limiter->record($ip);
    $blocked=false;
    try {$limiter->record($ip);} catch (RuntimeException $e) {$blocked=str_contains($e->getMessage(),'Too many messages');}
    if (!$blocked) throw new RuntimeException('Sixth contact submission was not rate limited.');
    echo "PASS: contact submissions limited after five per ten-minute IP window\n";
} finally {
    $db->prepare('DELETE FROM contact_rate_limits WHERE bucket_hash=?')->execute([$bucket]);
}
