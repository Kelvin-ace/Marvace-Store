<?php
declare(strict_types=1);
namespace Edaps;

use PDO;
use RuntimeException;

final class Wishlist {
    public function __construct(private PDO $db) {}
    public function toggle(int $productId,?array $user): void {
        $q=$this->db->prepare("SELECT id FROM products WHERE id=? AND status='published'");$q->execute([$productId]);
        if (!$q->fetchColumn()) throw new RuntimeException('Product unavailable.');
        if ($user) {
            $q=$this->db->prepare('SELECT 1 FROM wishlists WHERE user_id=? AND product_id=?');$q->execute([$user['id'],$productId]);
            if ($q->fetchColumn()) $this->db->prepare('DELETE FROM wishlists WHERE user_id=? AND product_id=?')->execute([$user['id'],$productId]);
            else $this->db->prepare('INSERT INTO wishlists (user_id,product_id) VALUES (?,?)')->execute([$user['id'],$productId]);
        } else {
            $ids=array_map('intval',$_SESSION['wishlist']??[]);
            if (in_array($productId,$ids,true)) $ids=array_values(array_diff($ids,[$productId]));
            else $ids[]=$productId;
            $_SESSION['wishlist']=$ids;
        }
    }
    public function items(?array $user): array {
        if ($user) {
            $q=$this->db->prepare("SELECT p.*,m.path AS image_path FROM wishlists w JOIN products p ON p.id=w.product_id LEFT JOIN media m ON m.id=p.thumbnail_media_id WHERE w.user_id=? AND p.status='published' ORDER BY p.display_order");
            $q->execute([$user['id']]);return $q->fetchAll();
        }
        $ids=array_map('intval',$_SESSION['wishlist']??[]);if (!$ids) return [];
        $q=$this->db->prepare("SELECT p.*,m.path AS image_path FROM products p LEFT JOIN media m ON m.id=p.thumbnail_media_id WHERE p.id IN (".implode(',',array_fill(0,count($ids),'?')).") AND p.status='published' ORDER BY p.display_order");
        $q->execute($ids);return $q->fetchAll();
    }
}
