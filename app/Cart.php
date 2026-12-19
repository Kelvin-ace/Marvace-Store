<?php
declare(strict_types=1);
namespace Edaps;

use PDO;
use RuntimeException;

final class Cart {
    private string $id;
    public function __construct(private PDO $db) {
        $id=(string)($_SESSION['cart_id']??'');
        if (!preg_match('/^[0-9a-f-]{36}$/',$id)) {
            $raw=random_bytes(16); $hex=bin2hex($raw);
            $id=substr($hex,0,8).'-'.substr($hex,8,4).'-4'.substr($hex,13,3).'-a'.substr($hex,17,3).'-'.substr($hex,20,12);
            $_SESSION['cart_id']=$id;
        }
        $this->id=$id;
        $q=$db->prepare('INSERT IGNORE INTO carts (id) VALUES (?)'); $q->execute([$id]);
    }
    public function add(int $productId, ?int $variationId, int $quantity): void {
        if ($quantity<1 || $quantity>99) throw new RuntimeException('Choose a quantity from 1 to 99.');
        $q=$this->db->prepare("SELECT id,product_type,stock_status,manage_stock,stock_quantity,effective_price FROM products WHERE id=? AND status='published'");
        $q->execute([$productId]); $product=$q->fetch();
        if (!$product) throw new RuntimeException('Product unavailable.');
        if ($product['product_type']==='variable' && !$variationId) throw new RuntimeException('Select a product option.');
        if ($product['product_type']!=='variable' && $variationId) throw new RuntimeException('Invalid product option.');
        $stock=$product;
        if ($variationId) {
            $q=$this->db->prepare("SELECT * FROM product_variations WHERE id=? AND product_id=? AND status='published'");
            $q->execute([$variationId,$productId]); $stock=$q->fetch();
            if (!$stock) throw new RuntimeException('Selected option unavailable.');
        }
        if ($stock['stock_status']!=='instock' || $stock['effective_price']===null) throw new RuntimeException('This item is unavailable.');
        $key=hash('sha256',$productId.':'.($variationId??0));
        $q=$this->db->prepare('SELECT quantity FROM cart_items WHERE cart_id=? AND line_key=?'); $q->execute([$this->id,$key]);
        $newQuantity=(int)($q->fetchColumn()?:0)+$quantity;
        if ($newQuantity>99 || ($stock['manage_stock'] && $stock['stock_quantity']!==null && $newQuantity>(int)$stock['stock_quantity'])) throw new RuntimeException('Requested quantity exceeds available stock.');
        $q=$this->db->prepare('INSERT INTO cart_items (cart_id,product_id,variation_id,line_key,quantity) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE quantity=VALUES(quantity)');
        $q->execute([$this->id,$productId,$variationId,$key,$newQuantity]);
    }
    public function update(int $lineId, int $quantity): void {
        $q=$this->db->prepare('SELECT product_id,variation_id FROM cart_items WHERE id=? AND cart_id=?'); $q->execute([$lineId,$this->id]);
        $line=$q->fetch(); if (!$line) throw new RuntimeException('Cart item unavailable.');
        if ($quantity<=0) { $this->db->prepare('DELETE FROM cart_items WHERE id=? AND cart_id=?')->execute([$lineId,$this->id]); return; }
        if ($quantity>99) throw new RuntimeException('Quantity too high.');
        $stockTable=$line['variation_id']?'product_variations':'products'; $stockId=$line['variation_id']?:$line['product_id'];
        $q=$this->db->prepare("SELECT stock_status,manage_stock,stock_quantity FROM {$stockTable} WHERE id=?");$q->execute([$stockId]);$stock=$q->fetch();
        if (!$stock || $stock['stock_status']!=='instock' || ($stock['manage_stock'] && $stock['stock_quantity']!==null && $quantity>(int)$stock['stock_quantity'])) throw new RuntimeException('Requested quantity exceeds available stock.');
        $this->db->prepare('UPDATE cart_items SET quantity=? WHERE id=? AND cart_id=?')->execute([$quantity,$lineId,$this->id]);
    }
    public function lines(): array {
        $q=$this->db->prepare("SELECT ci.id,ci.quantity,p.id AS product_id,p.name,p.slug,v.id AS variation_id,v.attributes_json,
            COALESCE(v.effective_price,p.effective_price) AS unit_price,m.path AS image_path
            FROM cart_items ci JOIN products p ON p.id=ci.product_id
            LEFT JOIN product_variations v ON v.id=ci.variation_id LEFT JOIN media m ON m.id=COALESCE(v.image_media_id,p.thumbnail_media_id)
            WHERE ci.cart_id=? ORDER BY ci.id");
        // Prices come from current catalog records, never client input.
        $q->execute([$this->id]); return $q->fetchAll();
    }
    public function total(): string {
        $sum=0;
        foreach ($this->lines() as $line) $sum += (int)round(((float)$line['unit_price'])*100)*(int)$line['quantity'];
        return number_format($sum/100,2,'.','');
    }
    public function count(): int { $q=$this->db->prepare('SELECT COALESCE(SUM(quantity),0) FROM cart_items WHERE cart_id=?');$q->execute([$this->id]);return (int)$q->fetchColumn(); }
    public function clear(): void { $this->db->prepare('DELETE FROM cart_items WHERE cart_id=?')->execute([$this->id]); }
}
