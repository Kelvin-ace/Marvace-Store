<?php
declare(strict_types=1);
namespace Edaps;

use PDO;
use RuntimeException;

final class Auth {
    public function __construct(private PDO $db) {}
    public function user(): ?array {
        $id=(int)($_SESSION['user_id']??0); if (!$id) return null;
        $q=$this->db->prepare("SELECT id,email,full_name,role,status FROM users WHERE id=? AND status='active'");$q->execute([$id]);return $q->fetch()?:null;
    }
    public function register(string $name,string $email,string $password): void {
        $name=trim($name);$email=mb_strtolower(trim($email));
        if ($name==='' || mb_strlen($name)>190 || !filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($password)<12) throw new RuntimeException('Enter a name, valid email, and password of at least 12 characters.');
        try {
            $q=$this->db->prepare("INSERT INTO users (email,password_hash,full_name,role) VALUES (?,?,?,'customer')");
            $q->execute([$email,password_hash($password,PASSWORD_DEFAULT),$name]);
        } catch (\PDOException $e) { if ($e->getCode()==='23000') throw new RuntimeException('This email is already registered.'); throw $e; }
        session_regenerate_id(true);$_SESSION['user_id']=(int)$this->db->lastInsertId();
        $this->syncWishlist();
    }
    public function registerEmail(string $email): void {
        $email=mb_strtolower(trim($email));
        if (!filter_var($email,FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Enter a valid email address.');
        if (!Mail::ready()) throw new RuntimeException('Registration email is unavailable. Please try again later.');
        try {
            $q=$this->db->prepare("INSERT INTO users (email,password_hash,full_name,role) VALUES (?,NULL,'','customer')");
            $q->execute([$email]);$id=(int)$this->db->lastInsertId();
        } catch (\PDOException $e) {if ($e->getCode()==='23000') throw new RuntimeException('This email is already registered.');throw $e;}
        try {(new PasswordResets($this->db))->request($email);}
        catch (\Throwable $e) {$this->db->prepare('DELETE FROM users WHERE id=?')->execute([$id]);throw $e;}
        $q=$this->db->prepare('SELECT COUNT(*) FROM password_reset_tokens WHERE user_id=? AND used_at IS NULL AND expires_at>NOW()');$q->execute([$id]);
        if (!(int)$q->fetchColumn()) {
            $this->db->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
            throw new RuntimeException('Registration email could not be sent. Please try again later.');
        }
    }
    public function login(string $email,string $password,bool $remember=false): void {
        $limiter=new LoginLimiter($this->db,$email,(string)($_SERVER['REMOTE_ADDR']??'cli'));
        $limiter->check();
        $q=$this->db->prepare("SELECT id,password_hash,status FROM users WHERE email=?");$q->execute([mb_strtolower(trim($email))]);$user=$q->fetch();
        $valid=$user && $user['password_hash'] && $user['status']==='active' && (password_verify($password,$user['password_hash']) || LegacyPasswords::verify($password,$user['password_hash']));
        if (!$valid) {
            $limiter->failed();
            throw new RuntimeException('Invalid email or password.');
        }
        if (str_starts_with($user['password_hash'],'$wp$') || str_starts_with($user['password_hash'],'$P$')) {
            $this->db->prepare('UPDATE users SET password_hash=?,updated_at=NOW() WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$user['id']]);
        }
        $limiter->succeeded();
        session_regenerate_id(true);$_SESSION['user_id']=(int)$user['id'];
        if ($remember) Http::rememberSession();
        $this->syncWishlist();
    }
    public function logout(): void { unset($_SESSION['user_id']);session_regenerate_id(true); }
    public function requireRole(array $roles): array {
        $user=$this->user(); if (!$user || !in_array($user['role'],$roles,true)) Http::abort(403,'Access denied');
        return $user;
    }
    private function syncWishlist(): void {
        foreach (array_unique(array_map('intval',$_SESSION['wishlist']??[])) as $productId) {
            if ($productId>0) $this->db->prepare('INSERT IGNORE INTO wishlists (user_id,product_id) VALUES (?,?)')->execute([$_SESSION['user_id'],$productId]);
        }
        unset($_SESSION['wishlist']);
    }
}
