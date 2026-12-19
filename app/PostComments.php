<?php
declare(strict_types=1);
namespace Edaps;

use PDO;
use RuntimeException;

final class PostComments {
    public function __construct(private PDO $db) {}
    public function submit(array $input,?array $user): void {
        $id=(int)($input['content_id']??0);
        if (!empty($input['company'])) return;
        $name=trim((string)($input['name']??($user['full_name']??'')));
        $email=mb_strtolower(trim((string)($input['email']??($user['email']??''))));
        $body=trim((string)($input['comment']??''));
        if ($id<1 || $name==='' || mb_strlen($name)>190 || !filter_var($email,FILTER_VALIDATE_EMAIL) || $body==='' || mb_strlen($body)>5000) throw new RuntimeException('Enter a name, email, and comment under 5,000 characters.');
        $q=$this->db->prepare("SELECT id FROM content WHERE id=? AND kind='post' AND status='published'");$q->execute([$id]);
        if (!$q->fetchColumn()) throw new RuntimeException('Article not found.');
        $q=$this->db->prepare("SELECT COUNT(*) FROM post_comments WHERE author_email=? AND created_at>DATE_SUB(NOW(),INTERVAL 10 MINUTE)");$q->execute([$email]);
        if ((int)$q->fetchColumn()>=3) throw new RuntimeException('Please wait before posting another comment.');
        $q=$this->db->prepare("INSERT INTO post_comments (content_id,user_id,author_name,author_email,body) VALUES (?,?,?,?,?)");
        $q->execute([$id,$user['id']??null,$name,$email,$body]);
    }
    public function approved(int $contentId): array {
        $q=$this->db->prepare("SELECT author_name,body,created_at FROM post_comments WHERE content_id=? AND status='approved' ORDER BY id");
        $q->execute([$contentId]);return $q->fetchAll();
    }
}
