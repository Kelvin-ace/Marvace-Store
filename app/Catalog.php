<?php
declare(strict_types=1);
namespace Edaps;

use PDO;

final class Catalog {
    public function __construct(private PDO $db) {}
    public function products(?string $category=null, ?string $search=null, string $sort='default', ?float $minPrice=null, ?float $maxPrice=null, ?string $tag=null): array {
        $where="p.status='published'"; $params=[];
        if ($category) { $where.=' AND EXISTS (SELECT 1 FROM product_categories pc JOIN categories c ON c.id=pc.category_id WHERE pc.product_id=p.id AND c.slug=?)'; $params[]=$category; }
        if ($tag) { $where.=' AND EXISTS (SELECT 1 FROM product_tags pt JOIN categories t ON t.id=pt.tag_id WHERE pt.product_id=p.id AND t.slug=?)'; $params[]=$tag; }
        if ($search) { $where.=' AND (p.name LIKE ? OR p.description_html LIKE ?)'; $params[]='%'.$search.'%'; $params[]='%'.$search.'%'; }
        if ($minPrice!==null) { $where.=' AND p.effective_price>=?'; $params[]=$minPrice; }
        if ($maxPrice!==null) { $where.=' AND p.effective_price<=?'; $params[]=$maxPrice; }
        $order=match($sort) { 'arrivals'=>'(p.stock_status=\'instock\' AND p.effective_price IS NOT NULL) DESC,p.published_at DESC,p.id DESC', 'price'=>'p.effective_price ASC', 'price-desc'=>'p.effective_price DESC', 'newest'=>'p.published_at DESC', 'name'=>'p.name ASC', default=>'p.display_order ASC,p.id DESC' };
        $q=$this->db->prepare("SELECT p.*, (SELECT c.name FROM product_categories pc JOIN categories c ON c.id=pc.category_id WHERE pc.product_id=p.id ORDER BY c.id LIMIT 1) AS card_category, m.path AS image_path, alt.path AS alternate_image_path FROM products p LEFT JOIN media m ON m.id=p.thumbnail_media_id LEFT JOIN media alt ON alt.id=(SELECT g.media_id FROM product_gallery g WHERE g.product_id=p.id AND g.media_id<>p.thumbnail_media_id ORDER BY g.sort_order,g.media_id LIMIT 1) WHERE {$where} ORDER BY {$order}");
        $q->execute($params); return $q->fetchAll();
    }
    public function product(string $slug): ?array {
        $q=$this->db->prepare("SELECT p.*,m.path AS image_path FROM products p LEFT JOIN media m ON m.id=p.thumbnail_media_id WHERE p.slug=? AND p.status='published' LIMIT 1");
        $q->execute([$slug]); return $q->fetch() ?: null;
    }
    public function relatedProducts(int $productId, int $limit=4): array {
        $limit=max(1,min(8,$limit));
        $q=$this->db->prepare("SELECT p.*, (SELECT c.name FROM product_categories pc JOIN categories c ON c.id=pc.category_id WHERE pc.product_id=p.id ORDER BY c.id LIMIT 1) AS card_category,m.path AS image_path,alt.path AS alternate_image_path FROM products p LEFT JOIN media m ON m.id=p.thumbnail_media_id LEFT JOIN media alt ON alt.id=(SELECT g.media_id FROM product_gallery g WHERE g.product_id=p.id AND g.media_id<>p.thumbnail_media_id ORDER BY g.sort_order,g.media_id LIMIT 1) WHERE p.status='published' AND p.id<>? ORDER BY (SELECT COUNT(*) FROM product_categories other_pc JOIN product_categories current_pc ON current_pc.category_id=other_pc.category_id AND current_pc.product_id=? WHERE other_pc.product_id=p.id) DESC,p.display_order ASC,p.id DESC LIMIT {$limit}");
        $q->execute([$productId,$productId]);return $q->fetchAll();
    }
    public function variations(int $productId): array {
        $q=$this->db->prepare("SELECT v.*,m.path AS image_path FROM product_variations v LEFT JOIN media m ON m.id=v.image_media_id WHERE v.product_id=? AND v.status='published' ORDER BY v.sort_order,v.id");
        $q->execute([$productId]); return $q->fetchAll();
    }
    public function gallery(int $productId): array {
        $q=$this->db->prepare('SELECT m.path,m.alt_text FROM product_gallery g JOIN media m ON m.id=g.media_id WHERE g.product_id=? ORDER BY g.sort_order');
        $q->execute([$productId]); return $q->fetchAll();
    }
    public function productCategories(int $productId): array {
        $q=$this->db->prepare("SELECT c.name,c.slug FROM product_categories pc JOIN categories c ON c.id=pc.category_id WHERE pc.product_id=? ORDER BY c.name");
        $q->execute([$productId]);return $q->fetchAll();
    }
    public function productTags(int $productId): array {
        $q=$this->db->prepare('SELECT c.name,c.slug FROM product_tags pt JOIN categories c ON c.id=pt.tag_id WHERE pt.product_id=? ORDER BY c.name');
        $q->execute([$productId]);return $q->fetchAll();
    }
    public function categories(): array { return $this->db->query("SELECT * FROM categories WHERE kind='product' ORDER BY name")->fetchAll(); }
}
