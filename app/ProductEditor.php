<?php
declare(strict_types=1);
namespace Edaps;

use PDO;
use RuntimeException;

final class ProductEditor {
    public function __construct(private PDO $db) {}

    public function archive(int $id): void {
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare('SELECT id,status FROM products WHERE id=? FOR UPDATE');$q->execute([$id]);$product=$q->fetch();
            if (!$product) throw new RuntimeException('Product not found.');
            if ($product['status']==='archived') throw new RuntimeException('Product is already deleted.');
            $this->db->prepare("UPDATE products SET status='archived' WHERE id=?")->execute([$id]);
            $this->db->prepare('DELETE FROM cart_items WHERE product_id=?')->execute([$id]);
            $this->db->commit();
        } catch (\Throwable $e) {$this->db->rollBack();throw $e;}
    }

    public function update(int $id,array $input,?int $actorUserId=null): void {
        $q=$this->db->prepare('SELECT id,product_type FROM products WHERE id=?');$q->execute([$id]);$current=$q->fetch();
        if (!$current) throw new RuntimeException('Product not found.');
        $name=trim((string)($input['name']??''));$sku=trim((string)($input['sku']??''));
        $description=(string)($input['description_html']??'');$short=(string)($input['short_description']??'');
        $status=(string)($input['status']??'draft');$stock=trim((string)($input['stock_quantity']??''));
        $lowStock=trim((string)($input['low_stock_threshold']??''));
        $price=trim((string)($input['regular_price']??''));$sale=trim((string)($input['sale_price']??''));
        $mediaId=(int)($input['thumbnail_media_id']??0);
        $categoryIds=array_values(array_unique(array_filter(array_map('intval',is_array($input['category_ids']??null)?$input['category_ids']:[]),fn(int $id)=>$id>0)));
        $galleryIds=array_values(array_unique(array_filter(array_map('intval',is_array($input['gallery_ids']??null)?$input['gallery_ids']:[]),fn(int $id)=>$id>0)));
        $tagIds=array_values(array_unique(array_filter(array_map('intval',is_array($input['tag_ids']??null)?$input['tag_ids']:[]),fn(int $id)=>$id>0)));
        $metaTitle=trim((string)($input['meta_title']??''));$metaDescription=trim((string)($input['meta_description']??''));
        if ($name==='' || mb_strlen($name)>500 || mb_strlen($sku)>190 || strlen($description)>2_000_000 || mb_strlen($short)>5000 || !in_array($status,['draft','published','archived'],true) || ($stock!=='' && !preg_match('/^\d{1,9}$/D',$stock)) || ($lowStock!=='' && !preg_match('/^\d{1,6}$/D',$lowStock)) || mb_strlen($metaTitle)>500 || mb_strlen($metaDescription)>1000) throw new RuntimeException('Invalid product values.');
        if ($current['product_type']==='simple' && (!self::money($price) || ($sale!=='' && (!self::money($sale) || (float)$sale>(float)$price)))) throw new RuntimeException('Invalid product price.');
        if ($mediaId>0) { $q=$this->db->prepare('SELECT 1 FROM media WHERE id=?');$q->execute([$mediaId]);if (!$q->fetchColumn()) throw new RuntimeException('Choose a valid image.'); }
        foreach ($categoryIds as $categoryId) { $q=$this->db->prepare("SELECT 1 FROM categories WHERE id=? AND kind='product'");$q->execute([$categoryId]);if (!$q->fetchColumn()) throw new RuntimeException('Choose a valid category.'); }
        foreach ($galleryIds as $galleryId) { $q=$this->db->prepare('SELECT 1 FROM media WHERE id=?');$q->execute([$galleryId]);if (!$q->fetchColumn()) throw new RuntimeException('Choose a valid gallery image.'); }
        foreach ($tagIds as $tagId) { $q=$this->db->prepare("SELECT 1 FROM categories WHERE id=? AND kind='product_tag'");$q->execute([$tagId]);if (!$q->fetchColumn()) throw new RuntimeException('Choose a valid tag.'); }
        $managed=$stock!=='';
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare('SELECT stock_quantity,manage_stock FROM products WHERE id=? FOR UPDATE');$q->execute([$id]);$before=$q->fetch();
            if ($current['product_type']==='simple') {
                $q=$this->db->prepare('UPDATE products SET name=?,sku=?,short_description=?,description_html=?,regular_price=?,sale_price=?,effective_price=?,stock_quantity=?,low_stock_threshold=?,manage_stock=?,stock_status=?,thumbnail_media_id=?,status=?,meta_title=?,meta_description=?,published_at=IF(?=\'published\' AND published_at IS NULL,NOW(),published_at) WHERE id=?');
                $q->execute([$name,$sku?:null,$short,$description,$price,$sale?:null,$sale?:$price,$managed?(int)$stock:null,$lowStock!==''?(int)$lowStock:null,$managed?1:0,$managed && (int)$stock===0?'outofstock':'instock',$mediaId?:null,$status,$metaTitle?:null,$metaDescription?:null,$status,$id]);
                if ($managed && (!$before['manage_stock'] || (int)$before['stock_quantity']!==(int)$stock)) (new StockMovements($this->db))->record($id,null,null,$actorUserId,(int)$stock-($before['manage_stock']?(int)$before['stock_quantity']:0),(int)$stock,'admin_adjustment');
            } else {
                $q=$this->db->prepare('UPDATE products SET name=?,sku=?,short_description=?,description_html=?,thumbnail_media_id=?,status=?,meta_title=?,meta_description=?,published_at=IF(?=\'published\' AND published_at IS NULL,NOW(),published_at) WHERE id=?');
                $q->execute([$name,$sku?:null,$short,$description,$mediaId?:null,$status,$metaTitle?:null,$metaDescription?:null,$status,$id]);
            }
            $this->db->prepare('DELETE FROM product_categories WHERE product_id=?')->execute([$id]);
            foreach ($categoryIds as $categoryId) $this->db->prepare('INSERT INTO product_categories (product_id,category_id) VALUES (?,?)')->execute([$id,$categoryId]);
            $this->db->prepare('DELETE FROM product_gallery WHERE product_id=?')->execute([$id]);
            foreach ($galleryIds as $index=>$galleryId) $this->db->prepare('INSERT INTO product_gallery (product_id,media_id,sort_order) VALUES (?,?,?)')->execute([$id,$galleryId,$index]);
            $this->db->prepare('DELETE FROM product_tags WHERE product_id=?')->execute([$id]);
            foreach ($tagIds as $tagId) $this->db->prepare('INSERT INTO product_tags (product_id,tag_id) VALUES (?,?)')->execute([$id,$tagId]);
            $this->db->commit();
        } catch (\Throwable $e) {$this->db->rollBack();throw $e;}
    }

    public function create(array $input): int {
        $name=trim((string)($input['name']??''));$slug=trim((string)($input['slug']??''));
        $price=trim((string)($input['regular_price']??''));$sale=trim((string)($input['sale_price']??''));
        $sku=trim((string)($input['sku']??''));$stock=trim((string)($input['stock_quantity']??''));
        $lowStock=trim((string)($input['low_stock_threshold']??''));
        $status=(string)($input['status']??'draft');$description=(string)($input['description_html']??'');
        $short=trim((string)($input['short_description']??''));
        $categoryId=(int)($input['category_id']??0);$mediaId=(int)($input['thumbnail_media_id']??0);
        $tagIds=array_values(array_unique(array_filter(array_map('intval',is_array($input['tag_ids']??null)?$input['tag_ids']:[]),fn(int $id)=>$id>0)));
        if ($name==='' || mb_strlen($name)>500 || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$slug) || strlen($slug)>190 || !self::money($price) || ($sale!=='' && (!self::money($sale) || (float)$sale>(float)$price)) || mb_strlen($sku)>190 || ($stock!=='' && !preg_match('/^\d{1,9}$/D',$stock)) || ($lowStock!=='' && !preg_match('/^\d{1,6}$/D',$lowStock)) || !in_array($status,['draft','published'],true) || strlen($description)>2_000_000 || mb_strlen($short)>5000) throw new RuntimeException('Invalid product values.');
        if ($categoryId>0) { $q=$this->db->prepare("SELECT 1 FROM categories WHERE id=? AND kind='product'");$q->execute([$categoryId]);if (!$q->fetchColumn()) throw new RuntimeException('Choose a valid product category.'); }
        if ($mediaId>0) { $q=$this->db->prepare('SELECT 1 FROM media WHERE id=?');$q->execute([$mediaId]);if (!$q->fetchColumn()) throw new RuntimeException('Choose a valid image.'); }
        foreach ($tagIds as $tagId) { $q=$this->db->prepare("SELECT 1 FROM categories WHERE id=? AND kind='product_tag'");$q->execute([$tagId]);if (!$q->fetchColumn()) throw new RuntimeException('Choose a valid tag.'); }
        $q=$this->db->prepare('SELECT 1 FROM products WHERE slug=?');$q->execute([$slug]);if ($q->fetchColumn()) throw new RuntimeException('That product URL is already in use.');
        $effective=$sale!==''?$sale:$price;$managed=$stock!=='';
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare('INSERT INTO products (slug,name,short_description,description_html,sku,product_type,regular_price,sale_price,effective_price,stock_quantity,low_stock_threshold,stock_status,manage_stock,thumbnail_media_id,status,published_at,attributes_json) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            $q->execute([$slug,$name,$short,$description,$sku?:null,'simple',$price,$sale?:null,$effective,$managed?(int)$stock:null,$lowStock!==''?(int)$lowStock:null,$managed && (int)$stock===0?'outofstock':'instock',$managed?1:0,$mediaId?:null,$status,$status==='published'?date('Y-m-d H:i:s'):null,'{}']);
            $id=(int)$this->db->lastInsertId();
            if ($managed) (new StockMovements($this->db))->record($id,null,null,null,(int)$stock,(int)$stock,'initial_stock');
            if ($categoryId>0) $this->db->prepare('INSERT INTO product_categories (product_id,category_id) VALUES (?,?)')->execute([$id,$categoryId]);
            foreach ($tagIds as $tagId) $this->db->prepare('INSERT INTO product_tags (product_id,tag_id) VALUES (?,?)')->execute([$id,$tagId]);
            $this->db->commit();return $id;
        } catch (\Throwable $e) {$this->db->rollBack();throw $e;}
    }

    private static function money(string $value): bool {return (bool)preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D',$value);}
}
