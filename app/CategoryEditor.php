<?php
declare(strict_types=1);
namespace Edaps;

use PDO;
use RuntimeException;

final class CategoryEditor {
    public function __construct(private PDO $db) {}

    public function delete(int $id): void {
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare("SELECT id,parent_id FROM categories WHERE id=? AND kind='product' FOR UPDATE");$q->execute([$id]);$category=$q->fetch();
            if (!$category) throw new RuntimeException('Product category not found.');
            $q=$this->db->prepare("SELECT 1 FROM categories WHERE parent_id=? AND kind<>'product' LIMIT 1");$q->execute([$id]);
            if ($q->fetchColumn()) throw new RuntimeException('Move linked content categories before deleting this category.');
            foreach (['content_categories'=>'category_id','content_tags'=>'tag_id','product_tags'=>'tag_id'] as $table=>$column) {
                $q=$this->db->prepare("SELECT 1 FROM {$table} WHERE {$column}=? LIMIT 1");$q->execute([$id]);
                if ($q->fetchColumn()) throw new RuntimeException('Remove other content links before deleting this category.');
            }
            foreach ($this->db->query('SELECT category_ids_json FROM coupons WHERE category_ids_json IS NOT NULL') as $coupon) {
                $ids=json_decode((string)$coupon['category_ids_json'],true);
                if (is_array($ids) && in_array($id,array_map('intval',$ids),true)) throw new RuntimeException('Remove this category from coupon rules before deleting it.');
            }
            $q=$this->db->prepare("UPDATE categories SET parent_id=? WHERE parent_id=? AND kind='product'");$q->execute([$category['parent_id'],$id]);
            $this->db->prepare('DELETE FROM product_categories WHERE category_id=?')->execute([$id]);
            $this->db->prepare("DELETE FROM categories WHERE id=? AND kind='product'")->execute([$id]);
            $this->db->commit();
        } catch (\Throwable $e) {$this->db->rollBack();throw $e;}
    }
}
