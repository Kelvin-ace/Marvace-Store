<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';

use Edaps\Auth;

putenv('MAILER_DSN=null://null');
$db=db();$email='email-register-'.bin2hex(random_bytes(6)).'@example.test';$id=0;
try {
    (new Auth($db))->registerEmail($email);
    $q=$db->prepare('SELECT id,password_hash FROM users WHERE email=?');$q->execute([$email]);$user=$q->fetch();
    if (!$user || $user['password_hash']!==null) throw new RuntimeException('Email-only account was not created.');
    $id=(int)$user['id'];
    $q=$db->prepare('SELECT COUNT(*) FROM password_reset_tokens WHERE user_id=? AND used_at IS NULL AND expires_at>NOW()');$q->execute([$id]);
    if ((int)$q->fetchColumn()!==1) throw new RuntimeException('Password setup token was not created.');
    echo "PASS: email-only registration created a password setup link\n";
} finally {
    if ($id) {
        $db->prepare('DELETE FROM password_reset_tokens WHERE user_id=?')->execute([$id]);
        $db->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
    }
    putenv('MAILER_DSN');
}
