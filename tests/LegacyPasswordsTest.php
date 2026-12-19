<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';

use Edaps\LegacyPasswords;

$old='$P$BTtfja6LsndWc4EZHm.Wv0/AP4Ju6.1';
if (!LegacyPasswords::verify('test-password-legacy!',$old)) throw new RuntimeException('Portable legacy hash rejected');
if (LegacyPasswords::verify('wrong-password',$old)) throw new RuntimeException('Portable legacy hash accepted incorrect password');
$new='$wp'.password_hash(base64_encode(hash_hmac('sha384','test-password-legacy!','wp-sha384',true)),PASSWORD_BCRYPT);
if (!LegacyPasswords::verify('test-password-legacy!',$new)) throw new RuntimeException('WordPress bcrypt hash rejected');
if (LegacyPasswords::verify('wrong-password',$new)) throw new RuntimeException('WordPress bcrypt hash accepted incorrect password');
echo "PASS: both WordPress password formats verify without WordPress runtime\n";
