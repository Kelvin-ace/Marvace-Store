<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
$email=mb_strtolower(trim((string)($argv[1]??'')));
if (!filter_var($email,FILTER_VALIDATE_EMAIL)) { fwrite(STDERR,"Usage: php bin/promote-admin.php <existing-local-account-email>\n");exit(2); }
$db=db();$q=$db->prepare("UPDATE users SET role='super_admin',updated_at=NOW() WHERE email=? AND legacy_wp_id IS NULL");$q->execute([$email]);
if ($q->rowCount()!==1) { fwrite(STDERR,"No eligible local account found.\n");exit(1); }
echo "Local account promoted.\n";
