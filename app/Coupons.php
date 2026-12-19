<?php
declare(strict_types=1);
namespace Edaps;

use PDO;
use RuntimeException;

final class Coupons {
    public function __construct(private PDO $db) {}
    public function preview(?string $code,int $subtotalCents,bool $lock=false,array $lines=[]): ?array {
        $code=strtoupper(trim((string)$code));
        if ($code==='') return null;
        if (!preg_match('/^[A-Z0-9_-]{2,100}$/',$code)) throw new RuntimeException('Invalid coupon code.');
        $q=$this->db->prepare('SELECT * FROM coupons WHERE code=?'.($lock?' FOR UPDATE':''));$q->execute([$code]);$coupon=$q->fetch();
        if (!$coupon || $coupon['status']!=='active' || ($coupon['expires_at']!==null && strtotime($coupon['expires_at'])<time())) throw new RuntimeException('Coupon is unavailable or expired.');
        if ($coupon['usage_limit']!==null && (int)$coupon['usage_count']+(int)$coupon['reserved_count']>=(int)$coupon['usage_limit']) throw new RuntimeException('Coupon usage limit has been reached.');
        if ($coupon['minimum_spend']!==null && $subtotalCents<(int)round((float)$coupon['minimum_spend']*100)) throw new RuntimeException('Cart does not meet the coupon minimum spend.');
        if ($coupon['maximum_spend']!==null && $subtotalCents>(int)round((float)$coupon['maximum_spend']*100)) throw new RuntimeException('Cart exceeds the coupon maximum spend.');
        $productIds=json_decode((string)($coupon['product_ids_json']??''),true)?:[];
        $categoryIds=json_decode((string)($coupon['category_ids_json']??''),true)?:[];
        $eligibleCents=$subtotalCents;
        if ($productIds || $categoryIds) {
            if (!$lines) throw new RuntimeException('Coupon needs eligible cart items.');
            $eligibleCents=0;
            $categoryLookup=[];
            if ($categoryIds) {
                $ids=array_values(array_unique(array_map(static fn($line)=>(int)$line['product_id'],$lines)));
                $marks=implode(',',array_fill(0,count($ids),'?'));
                $q=$this->db->prepare("SELECT product_id,category_id FROM product_categories WHERE product_id IN ({$marks})");$q->execute($ids);
                foreach ($q->fetchAll() as $row) $categoryLookup[(int)$row['product_id']][]=(int)$row['category_id'];
            }
            foreach ($lines as $line) {
                $id=(int)$line['product_id'];
                if (in_array($id,$productIds,true) || array_intersect($categoryIds,$categoryLookup[$id]??[])) {
                    $eligibleCents+=(int)round((float)$line['unit_price']*100)*(int)$line['quantity'];
                }
            }
        }
        $amount=(int)round((float)$coupon['amount']*100);
        $discount=match($coupon['kind']) {
            'fixed_cart'=>min($eligibleCents,$amount),
            'percent'=>min($eligibleCents,(int)round($eligibleCents*(float)$coupon['amount']/100)),
            default=>throw new RuntimeException('Coupon type is unavailable.'),
        };
        if ($discount<=0) throw new RuntimeException('Coupon does not apply to this cart.');
        $coupon['discount_cents']=$discount;
        return $coupon;
    }
}
