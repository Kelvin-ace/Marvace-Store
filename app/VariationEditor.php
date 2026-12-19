<?php
declare(strict_types=1);
namespace Edaps;

use PDO;
use RuntimeException;

final class VariationEditor {
    public function __construct(private PDO $db) {}

    public function save(int $productId,?int $variationId,array $input,?int $actorUserId=null): int {
        $q=$this->db->prepare('SELECT product_type,attributes_json FROM products WHERE id=?');$q->execute([$productId]);$parent=$q->fetch();
        if (!$parent || $parent['product_type']!=='variable') throw new RuntimeException('Choose a variable product.');
        $definitions=json_decode($parent['attributes_json'],true)?:[];$posted=is_array($input['attributes']??null)?$input['attributes']:[];$attributes=[];
        foreach (array_keys($definitions) as $name) {
            $value=strtolower(trim((string)($posted[$name]??'')));
            if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$value) || strlen($value)>100) throw new RuntimeException('Complete every variation attribute.');
            $attributes[$name]=$value;
        }
        if (!$attributes) throw new RuntimeException('The product has no variation attributes.');
        $price=trim((string)($input['regular_price']??''));$sale=trim((string)($input['sale_price']??''));
        $sku=trim((string)($input['sku']??''));$stock=trim((string)($input['stock_quantity']??''));$lowStock=trim((string)($input['low_stock_threshold']??''));$status=(string)($input['status']??'published');$mediaId=(int)($input['image_media_id']??0);
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D',$price) || ($sale!=='' && (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D',$sale) || (float)$sale>(float)$price)) || mb_strlen($sku)>190 || ($stock!=='' && !preg_match('/^\d{1,9}$/D',$stock)) || ($lowStock!=='' && !preg_match('/^\d{1,6}$/D',$lowStock)) || !in_array($status,['draft','published'],true)) throw new RuntimeException('Invalid variation values.');
        if ($mediaId>0) { $q=$this->db->prepare('SELECT 1 FROM media WHERE id=?');$q->execute([$mediaId]);if (!$q->fetchColumn()) throw new RuntimeException('Choose a valid image.'); }
        $q=$this->db->prepare('SELECT id,attributes_json FROM product_variations WHERE product_id=?');$q->execute([$productId]);
        foreach ($q->fetchAll() as $other) { $existing=json_decode($other['attributes_json'],true)?:[];ksort($existing);$comparison=$attributes;ksort($comparison);if ((int)$other['id']!==$variationId && $existing===$comparison) throw new RuntimeException('That variation already exists.'); }
        $managed=$stock!=='';$stockStatus=$managed && (int)$stock===0?'outofstock':'instock';$json=json_encode($attributes,JSON_THROW_ON_ERROR);
        $this->db->beginTransaction();
        try {
            $before=null;
            if ($variationId!==null) {$q=$this->db->prepare('SELECT stock_quantity,manage_stock FROM product_variations WHERE id=? AND product_id=? FOR UPDATE');$q->execute([$variationId,$productId]);$before=$q->fetch();if (!$before) throw new RuntimeException('Variation not found.');}
            if ($variationId===null) {
                $q=$this->db->prepare('INSERT INTO product_variations (product_id,sku,attributes_json,regular_price,sale_price,effective_price,stock_quantity,low_stock_threshold,stock_status,manage_stock,image_media_id,status,sort_order) SELECT ?,?,?,?,?,?,?,?,?,?,?,?,COALESCE(MAX(sort_order),0)+1 FROM product_variations WHERE product_id=?');
                $q->execute([$productId,$sku?:null,$json,$price,$sale?:null,$sale?:$price,$managed?(int)$stock:null,$lowStock!==''?(int)$lowStock:null,$stockStatus,$managed?1:0,$mediaId?:null,$status,$productId]);$variationId=(int)$this->db->lastInsertId();
            } else {
                $q=$this->db->prepare('UPDATE product_variations SET sku=?,attributes_json=?,regular_price=?,sale_price=?,effective_price=?,stock_quantity=?,low_stock_threshold=?,stock_status=?,manage_stock=?,image_media_id=?,status=? WHERE id=? AND product_id=?');
                $q->execute([$sku?:null,$json,$price,$sale?:null,$sale?:$price,$managed?(int)$stock:null,$lowStock!==''?(int)$lowStock:null,$stockStatus,$managed?1:0,$mediaId?:null,$status,$variationId,$productId]);
                if ($q->rowCount()===0) { $check=$this->db->prepare('SELECT 1 FROM product_variations WHERE id=? AND product_id=?');$check->execute([$variationId,$productId]);if (!$check->fetchColumn()) throw new RuntimeException('Variation not found.'); }
            }
            if ($managed && ($before===null || !$before['manage_stock'] || (int)$before['stock_quantity']!==(int)$stock)) (new StockMovements($this->db))->record($productId,$variationId,null,$actorUserId,(int)$stock-($before && $before['manage_stock']?(int)$before['stock_quantity']:0),(int)$stock,$before?'admin_adjustment':'initial_stock');
            $q=$this->db->prepare("SELECT MIN(effective_price) AS lowest,MAX(stock_status='instock') AS available FROM product_variations WHERE product_id=? AND status='published'");$q->execute([$productId]);$state=$q->fetch();
            $this->db->prepare('UPDATE products SET effective_price=?,stock_status=? WHERE id=?')->execute([$state['lowest'],(int)$state['available']===1?'instock':'outofstock',$productId]);
            $this->db->commit();return $variationId;
        } catch (\Throwable $e) {$this->db->rollBack();throw $e;}
    }
}
