<?php
declare(strict_types=1);
namespace Edaps;

use PDO;
use RuntimeException;

final class Reviews {
    public function __construct(private PDO $db) {}
    public function forProduct(int $productId): array {
        $q=$this->db->prepare("SELECT author_name,rating,body,created_at FROM product_reviews WHERE product_id=? AND status='approved' ORDER BY id DESC LIMIT 100");
        $q->execute([$productId]);return $q->fetchAll();
    }
    public function submit(array $input,?array $user): void {
        $productId=(int)($input['product_id']??0);$name=trim((string)($input['name']??$user['full_name']??''));
        $email=mb_strtolower(trim((string)($input['email']??$user['email']??'')));
        $rating=(int)($input['rating']??0);$body=trim((string)($input['review']??''));
        if ($productId<1 || $name==='' || mb_strlen($name)>190 || !filter_var($email,FILTER_VALIDATE_EMAIL) || $rating<1 || $rating>5 || mb_strlen($body)<10 || mb_strlen($body)>5000) throw new RuntimeException('Complete the review, including a rating and at least 10 characters.');
        $q=$this->db->prepare("SELECT 1 FROM products WHERE id=? AND status='published'");$q->execute([$productId]);if (!$q->fetchColumn()) throw new RuntimeException('Product not found.');
        if (!empty($input['website'])) throw new RuntimeException('Review could not be submitted.');
        $q=$this->db->prepare("SELECT COUNT(*) FROM product_reviews WHERE author_email=? AND created_at>DATE_SUB(NOW(),INTERVAL 1 HOUR)");$q->execute([$email]);
        if ((int)$q->fetchColumn()>=3) throw new RuntimeException('Please wait before submitting another review.');
        $q=$this->db->prepare("INSERT INTO product_reviews (product_id,user_id,author_name,author_email,rating,body) VALUES (?,?,?,?,?,?)");
        $q->execute([$productId,$user['id']??null,$name,$email,$rating,$body]);
        $_SESSION['review_message']='Your review was received and is awaiting approval.';
    }
}
