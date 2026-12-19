<?php
declare(strict_types=1);
namespace Edaps;

use PDO;
use RuntimeException;

final class PasswordResets {
    public function __construct(private PDO $db) {}
    public function request(string $email): void {
        $email=mb_strtolower(trim($email));
        if (!filter_var($email,FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Enter a valid email address.');
        $q=$this->db->prepare("SELECT id FROM users WHERE email=? AND status='active' LIMIT 1");
        $q->execute([$email]);$userId=(int)$q->fetchColumn();
        if (!$userId || !Mail::ready()) return;
        $q=$this->db->prepare('SELECT COUNT(*) FROM password_reset_tokens WHERE user_id=? AND created_at>DATE_SUB(NOW(),INTERVAL 5 MINUTE)');
        $q->execute([$userId]);if ((int)$q->fetchColumn()>0) return;
        $token=bin2hex(random_bytes(32));$hash=hash('sha256',$token);
        $this->db->prepare('INSERT INTO password_reset_tokens (user_id,token_hash,expires_at) VALUES (?,?,DATE_ADD(NOW(),INTERVAL 1 HOUR))')->execute([$userId,$hash]);
        $id=(int)$this->db->lastInsertId();
        try {
            Mail::send($email,'Reset your EDAPS Fashion password',"Use this link to reset your password within one hour:\n".Seo::baseUrl().'/account/reset/?token='.$token."\n\nIf you did not request this, you can ignore the message.\n");
        } catch (\Throwable $e) {
            $this->db->prepare('DELETE FROM password_reset_tokens WHERE id=?')->execute([$id]);
            error_log('EDAPS password recovery mail failed: '.get_class($e));
        }
    }
    public function valid(string $token): bool {
        if (!preg_match('/^[a-f0-9]{64}$/D',$token)) return false;
        $q=$this->db->prepare('SELECT id FROM password_reset_tokens WHERE token_hash=? AND used_at IS NULL AND expires_at>NOW() LIMIT 1');
        $q->execute([hash('sha256',$token)]);return (bool)$q->fetchColumn();
    }
    public function reset(string $token,string $password): void {
        if (!preg_match('/^[a-f0-9]{64}$/D',$token)) throw new RuntimeException('This reset link is invalid or has expired.');
        if (strlen($password)<12 || strlen($password)>1024) throw new RuntimeException('Use a password of at least 12 characters.');
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare('SELECT id,user_id FROM password_reset_tokens WHERE token_hash=? AND used_at IS NULL AND expires_at>NOW() FOR UPDATE');
            $q->execute([hash('sha256',$token)]);$row=$q->fetch();
            if (!$row) throw new RuntimeException('This reset link is invalid or has expired.');
            $this->db->prepare('UPDATE users SET password_hash=?,updated_at=NOW() WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$row['user_id']]);
            $this->db->prepare('UPDATE password_reset_tokens SET used_at=NOW() WHERE user_id=? AND used_at IS NULL')->execute([$row['user_id']]);
            $this->db->commit();
        } catch (\Throwable $e) { $this->db->rollBack();throw $e; }
    }
}
