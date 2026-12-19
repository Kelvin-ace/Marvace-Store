<?php
declare(strict_types=1);
namespace Edaps;

use PDO;
use RuntimeException;

final class Orders {
    public function __construct(private PDO $db,private Paystack $gateway) {}
    public function shipping(string $country): ?array {
        return Shipping::method($this->db,$country);
    }
    public function start(array $input,Cart $cart,?array $user): string {
        $email=mb_strtolower(trim((string)($input['email']??'')));
        $country=strtoupper(trim((string)($input['country']??'')));
        $shipCountry=!empty($input['ship_to_different'])?strtoupper(trim((string)($input['shipping_country']??''))):$country;
        $first=trim((string)($input['first_name']??''));$last=trim((string)($input['last_name']??''));
        $name=($first!=='' || $last!=='')?trim($first.' '.$last):trim((string)($input['name']??''));
        if (($first!=='' || $last!=='') && ($first==='' || $last==='')) throw new RuntimeException('Enter both first and last name.');
        $line1=trim((string)($input['line1']??''));$city=trim((string)($input['city']??''));$region=trim((string)($input['region']??''));$phone=trim((string)($input['phone']??''));
        if (!filter_var($email,FILTER_VALIDATE_EMAIL) || !Countries::valid($country) || !Countries::valid($shipCountry) || $name==='' || $line1==='' || $city==='' || $region==='' || !preg_match('/^[+0-9() .-]{7,40}$/D',$phone) || empty($input['terms'])) throw new RuntimeException('Complete the checkout details and accept the terms.');
        $createAccount=!$user && !empty($input['create_account']);
        $shipping=$this->shipping($shipCountry);if (!$shipping) throw new RuntimeException('Shipping is unavailable for this destination.');
        $lines=$cart->lines();if (!$lines) throw new RuntimeException('Your cart is empty.');
        $key=(string)($input['idempotency_key']??'');if (!preg_match('/^[a-f0-9]{64}$/',$key)) throw new RuntimeException('Checkout session expired.');
        $existing=$this->db->prepare('SELECT p.authorization_url,p.provider,o.order_number FROM orders o JOIN payments p ON p.order_id=o.id WHERE o.idempotency_key=? LIMIT 1');
        $existing->execute([$key]);$existingPayment=$existing->fetch();
        if ($existingPayment) {
            if ($existingPayment['provider']==='none') return '/order-received/'.$existingPayment['order_number'].'/';
            if ($existingPayment['authorization_url']) return (string)$existingPayment['authorization_url'];
            throw new RuntimeException('Checkout is being prepared. Please try again shortly.');
        }
        if ($createAccount && !Mail::ready()) throw new RuntimeException('Account setup email is unavailable. Check out as a guest or try again later.');
        if ($createAccount) { $q=$this->db->prepare('SELECT id FROM users WHERE email=?');$q->execute([$email]);if ($q->fetchColumn()) throw new RuntimeException('This email has an account. Sign in before checkout.'); }
        $shippingCents=(int)round((float)$shipping['cost']*100);$subtotalCents=0;
        $address=['name'=>mb_substr($name,0,190),'first_name'=>$first,'last_name'=>$last,'company'=>mb_substr(trim((string)($input['company']??'')),0,190),'line1'=>mb_substr($line1,0,190),'line2'=>mb_substr(trim((string)($input['line2']??'')),0,190),'city'=>mb_substr($city,0,100),'region'=>mb_substr(trim((string)($input['region']??'')),0,100),'postal_code'=>mb_substr(trim((string)($input['postal_code']??'')),0,30),'country'=>$country,'phone'=>mb_substr(trim((string)($input['phone']??'')),0,40)];
        $shippingAddress=$address;
        if (!empty($input['ship_to_different'])) {
            $shippingFirst=trim((string)($input['shipping_first_name']??''));$shippingLast=trim((string)($input['shipping_last_name']??''));
            $shippingName=($shippingFirst!=='' || $shippingLast!=='')?trim($shippingFirst.' '.$shippingLast):trim((string)($input['shipping_name']??''));
            if (($shippingFirst!=='' || $shippingLast!=='') && ($shippingFirst==='' || $shippingLast==='')) throw new RuntimeException('Enter both shipping names.');
            $shippingLine1=trim((string)($input['shipping_line1']??''));$shippingCity=trim((string)($input['shipping_city']??''));$shippingRegion=trim((string)($input['shipping_region']??''));$shippingPhone=trim((string)($input['shipping_phone']??''));
            if ($shippingName==='' || $shippingLine1==='' || $shippingCity==='' || $shippingRegion==='' || !preg_match('/^[+0-9() .-]{7,40}$/D',$shippingPhone)) throw new RuntimeException('Complete the shipping address.');
            $shippingAddress=['name'=>mb_substr($shippingName,0,190),'first_name'=>$shippingFirst,'last_name'=>$shippingLast,'company'=>mb_substr(trim((string)($input['shipping_company']??'')),0,190),'line1'=>mb_substr($shippingLine1,0,190),'line2'=>mb_substr(trim((string)($input['shipping_line2']??'')),0,190),'city'=>mb_substr($shippingCity,0,100),'region'=>mb_substr(trim((string)($input['shipping_region']??'')),0,100),'postal_code'=>mb_substr(trim((string)($input['shipping_postal_code']??'')),0,30),'country'=>$shipCountry,'phone'=>mb_substr(trim((string)($input['shipping_phone']??'')),0,40)];
        }
        $reference='ED'.bin2hex(random_bytes(12));$orderNumber='ED-'.strtoupper(bin2hex(random_bytes(6)));$newAccountId=0;
        $this->db->beginTransaction();
        try {
            if ($createAccount) {
                try { $q=$this->db->prepare("INSERT INTO users (email,password_hash,full_name,role) VALUES (?,?,?,'customer')");$q->execute([$email,password_hash(bin2hex(random_bytes(32)),PASSWORD_DEFAULT),mb_substr($name,0,190)]);$newAccountId=(int)$this->db->lastInsertId(); }
                catch (\PDOException $e) {if ($e->getCode()==='23000') throw new RuntimeException('This email has an account. Sign in before checkout.');throw $e;}
            }
            $locked=[];
            foreach ($lines as $line) {
                $table=$line['variation_id']?'product_variations':'products';$id=(int)($line['variation_id']?:$line['product_id']);
                $q=$this->db->prepare("SELECT effective_price,stock_status,manage_stock,stock_quantity,status FROM {$table} WHERE id=? FOR UPDATE");$q->execute([$id]);$stock=$q->fetch();
                if (!$stock || $stock['status']!=='published' || $stock['stock_status']!=='instock' || $stock['effective_price']===null) throw new RuntimeException('An item in your cart is unavailable.');
                $quantity=(int)$line['quantity'];$unit=(int)round((float)$stock['effective_price']*100);
                if ($quantity<1 || $quantity>99) throw new RuntimeException('Invalid cart quantity.');
                if ($stock['manage_stock'] && ($stock['stock_quantity']===null || (int)$stock['stock_quantity']<$quantity)) throw new RuntimeException('An item in your cart has insufficient stock.');
                $subtotalCents+=$unit*$quantity;$locked[]=['line'=>$line,'table'=>$table,'stock_id'=>$id,'unit'=>$unit,'manage'=>(bool)$stock['manage_stock'],'stock_before'=>$stock['stock_quantity']];
            }
            $couponLines=array_map(static function(array $entry):array {
                return ['product_id'=>$entry['line']['product_id'],'unit_price'=>number_format($entry['unit']/100,2,'.',''),'quantity'=>$entry['line']['quantity']];
            },$locked);
            $coupon=(new Coupons($this->db))->preview($_SESSION['coupon_code']??null,$subtotalCents,true,$couponLines);
            $discountCents=$coupon['discount_cents']??0;
            if ($coupon) $this->db->prepare('UPDATE coupons SET reserved_count=reserved_count+1 WHERE id=?')->execute([$coupon['id']]);
            $totalCents=max(0,$subtotalCents-$discountCents)+$shippingCents;
            $q=$this->db->prepare("INSERT INTO orders (order_number,user_id,idempotency_key,status,currency,subtotal,discount_total,shipping_total,grand_total,billing_json,shipping_json,customer_email,shipping_method_id,coupon_id,notes) VALUES (?,?,?,'pending_payment','ZAR',?,?,?,?,?,?,?,?,?,?)");
            $q->execute([$orderNumber,$newAccountId?:($user['id']??null),$key,number_format($subtotalCents/100,2,'.',''),number_format($discountCents/100,2,'.',''),number_format($shippingCents/100,2,'.',''),number_format($totalCents/100,2,'.',''),json_encode($address,JSON_THROW_ON_ERROR),json_encode($shippingAddress,JSON_THROW_ON_ERROR),$email,$shipping['id'],$coupon['id']??null,mb_substr(trim((string)($input['notes']??'')),0,5000)]);
            $orderId=(int)$this->db->lastInsertId();
            foreach ($locked as $entry) {
                $line=$entry['line'];$unit=$entry['unit'];$quantity=(int)$line['quantity'];
                $q=$this->db->prepare('INSERT INTO order_items (order_id,product_id,variation_id,sku,name,attributes_json,quantity,unit_price,line_total) VALUES (?,?,?,?,?,?,?,?,?)');
                $q->execute([$orderId,$line['product_id'],$line['variation_id'],null,$line['name'],$line['attributes_json']??'{}',$quantity,number_format($unit/100,2,'.',''),number_format($unit*$quantity/100,2,'.','')]);
                $orderItemId=(int)$this->db->lastInsertId();
                if ($entry['manage']) {
                    $after=(int)$entry['stock_before']-$quantity;
                    $this->db->prepare("UPDATE {$entry['table']} SET stock_quantity=?,stock_status=? WHERE id=?")->execute([$after,$after===0?'outofstock':'instock',$entry['stock_id']]);
                    if ($line['variation_id']) $this->refreshVariableAvailability((int)$line['product_id']);
                    (new StockMovements($this->db))->record((int)$line['product_id'],$line['variation_id']?(int)$line['variation_id']:null,$orderId,null,-$quantity,$after,'checkout_reservation');
                    $this->db->prepare("INSERT INTO inventory_reservations (order_item_id,product_id,variation_id,quantity,expires_at) VALUES (?,?,?,?,DATE_ADD(NOW(),INTERVAL 30 MINUTE))")->execute([$orderItemId,$line['product_id'],$line['variation_id'],$quantity]);
                }
            }
            if ($totalCents===0) {
                $this->db->prepare("INSERT INTO payments (order_id,provider,reference,status,amount,currency,verified_at) VALUES (?,'none',?,'success',0,'ZAR',NOW())")->execute([$orderId,$reference]);
                $this->db->prepare("UPDATE orders SET status='processing' WHERE id=?")->execute([$orderId]);
                $this->db->prepare("UPDATE inventory_reservations r JOIN order_items i ON i.id=r.order_item_id SET r.status='consumed' WHERE i.order_id=? AND r.status='active'")->execute([$orderId]);
                if ($coupon) $this->db->prepare('UPDATE coupons SET reserved_count=GREATEST(0,reserved_count-1),usage_count=usage_count+1 WHERE id=?')->execute([$coupon['id']]);
                $this->db->prepare("INSERT INTO order_status_history (order_id,old_status,new_status,note) VALUES (?,'pending_payment','processing','Zero-total coupon order')")->execute([$orderId]);
                (new MailQueue($this->db))->order(['id'=>$orderId,'order_number'=>$orderNumber,'grand_total'=>number_format(0,2,'.',''),'customer_email'=>$email]);
                $this->db->commit();
                $this->finishAccountSetup($newAccountId,$email);
                return '/order-received/'.$orderNumber.'/';
            }
            $this->db->prepare("INSERT INTO payments (order_id,provider,reference,status,amount,currency,next_check_at) VALUES (?,'paystack',?,'pending',?,'ZAR',DATE_ADD(NOW(),INTERVAL 30 MINUTE))")->execute([$orderId,$reference,number_format($totalCents/100,2,'.','')]);
            $this->db->prepare("INSERT INTO order_status_history (order_id,new_status,note) VALUES (?,'pending_payment','Checkout started')")->execute([$orderId]);
            $this->db->commit();
        } catch (\Throwable $e) { $this->db->rollBack(); throw $e; }
        $this->finishAccountSetup($newAccountId,$email);
        try {
            $url=$this->gateway->initialize($reference,$email,$totalCents);
            $this->db->prepare('UPDATE payments SET authorization_url=? WHERE reference=?')->execute([$url,$reference]);
            return $url;
        } catch (\Throwable $e) { $this->fail($reference); throw $e; }
    }
    private function finishAccountSetup(int $newAccountId,string $email): void {
        if (!$newAccountId) return;
        if (session_status()===PHP_SESSION_ACTIVE) session_regenerate_id(true);
        $_SESSION['user_id']=$newAccountId;
        try {(new PasswordResets($this->db))->request($email);}
        catch (\Throwable $e) {error_log('EDAPS account setup email deferred: '.get_class($e));}
    }
    public function settle(string $reference): array {
        $verified=$this->gateway->verify($reference);
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare('SELECT p.*,o.order_number,o.status AS order_status,o.coupon_id,o.customer_email,o.grand_total FROM payments p JOIN orders o ON o.id=p.order_id WHERE p.reference=? FOR UPDATE');$q->execute([$reference]);$payment=$q->fetch();
            if (!$payment) throw new RuntimeException('Payment record not found.');
            if (($verified['reference']??'')!==$reference || ($verified['currency']??'')!==$payment['currency'] || (int)($verified['amount']??-1)!==(int)round((float)$payment['amount']*100)) throw new RuntimeException('Payment details do not match the order.');
            if (($verified['status']??'')==='success' && $payment['status']!=='success') {
                if ($payment['order_status']!=='pending_payment') throw new RuntimeException('Order is no longer payable.');
                $this->db->prepare("UPDATE payments SET status='success',verified_at=NOW() WHERE id=?")->execute([$payment['id']]);
                $this->db->prepare("UPDATE orders SET status='processing' WHERE id=?")->execute([$payment['order_id']]);
                if ($payment['coupon_id']) $this->db->prepare('UPDATE coupons SET reserved_count=GREATEST(0,reserved_count-1),usage_count=usage_count+1 WHERE id=?')->execute([$payment['coupon_id']]);
                $this->db->prepare("UPDATE inventory_reservations r JOIN order_items i ON i.id=r.order_item_id SET r.status='consumed' WHERE i.order_id=? AND r.status='active'")->execute([$payment['order_id']]);
                $this->db->prepare("INSERT INTO order_status_history (order_id,old_status,new_status,note) VALUES (?,'pending_payment','processing','Paystack verified')")->execute([$payment['order_id']]);
                (new MailQueue($this->db))->order(['id'=>$payment['order_id'],'order_number'=>$payment['order_number'],'grand_total'=>$payment['grand_total'],'customer_email'=>$payment['customer_email']]);
            }
            $this->db->commit();
            $status=$payment['status']==='success'?'success':(string)($verified['status']??'unknown');
            if (in_array($status,['failed','abandoned','reversed'],true)) $this->fail($reference,'Payment '.$status.' after provider verification');
            return ['order_number'=>$payment['order_number'],'status'=>$status];
        } catch (\Throwable $e) { $this->db->rollBack(); throw $e; }
    }
    public function reconcileExpired(int $limit=50): array {
        $limit=max(1,min($limit,200));
        $q=$this->db->query("SELECT p.reference FROM payments p JOIN orders o ON o.id=p.order_id WHERE p.status='pending' AND o.status='pending_payment' AND p.next_check_at<=NOW() ORDER BY p.next_check_at,p.id LIMIT {$limit}");
        $counts=['settled'=>0,'released'=>0,'extended'=>0];
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $reference) {
            try {
                $verified=$this->gateway->verify($reference);
                $payment=$this->db->prepare('SELECT amount,currency FROM payments WHERE reference=?');
                $payment->execute([$reference]);$expected=$payment->fetch();
                if (!$expected || ($verified['reference']??'')!==$reference || ($verified['currency']??'')!==$expected['currency'] || (int)($verified['amount']??-1)!==(int)round((float)$expected['amount']*100)) {
                    $this->extendReservation($reference);$counts['extended']++;continue;
                }
                $status=(string)($verified['status']??'');
                if ($status==='success') { $this->settle($reference);$counts['settled']++; }
                elseif (in_array($status,['failed','abandoned','reversed'],true)) { $this->fail($reference,'Payment '.$status.' after provider verification');$counts['released']++; }
                else { $this->extendReservation($reference);$counts['extended']++; }
            } catch (\Throwable $e) {
                error_log('EDAPS payment reconciliation deferred for reference '.substr(hash('sha256',$reference),0,12).': '.get_class($e));
                $this->extendReservation($reference);$counts['extended']++;
            }
        }
        return $counts;
    }
    private function extendReservation(string $reference): void {
        $this->db->prepare("UPDATE payments SET next_check_at=DATE_ADD(NOW(),INTERVAL 30 MINUTE) WHERE reference=? AND status='pending'")->execute([$reference]);
        $q=$this->db->prepare("UPDATE inventory_reservations r JOIN order_items i ON i.id=r.order_item_id JOIN payments p ON p.order_id=i.order_id SET r.expires_at=DATE_ADD(NOW(),INTERVAL 30 MINUTE) WHERE p.reference=? AND r.status='active' AND p.status='pending'");
        $q->execute([$reference]);
    }
    public function fail(string $reference,string $reason='Payment initialization failed'): void {
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare('SELECT p.id,p.order_id,p.status,o.coupon_id FROM payments p JOIN orders o ON o.id=p.order_id WHERE p.reference=? FOR UPDATE');$q->execute([$reference]);$payment=$q->fetch();
            if ($payment && $payment['status']==='pending') {
                $this->db->prepare("UPDATE payments SET status='failed' WHERE id=?")->execute([$payment['id']]);
                $this->db->prepare("UPDATE orders SET status='failed' WHERE id=? AND status='pending_payment'")->execute([$payment['order_id']]);
                if ($payment['coupon_id']) $this->db->prepare('UPDATE coupons SET reserved_count=GREATEST(0,reserved_count-1) WHERE id=?')->execute([$payment['coupon_id']]);
                $reservations=$this->db->prepare("SELECT r.* FROM inventory_reservations r JOIN order_items i ON i.id=r.order_item_id WHERE i.order_id=? AND r.status='active' FOR UPDATE");$reservations->execute([$payment['order_id']]);
                foreach ($reservations->fetchAll() as $r) {
                    $table=$r['variation_id']?'product_variations':'products';$id=$r['variation_id']?:$r['product_id'];
                    $this->db->prepare("UPDATE {$table} SET stock_quantity=stock_quantity+?,stock_status='instock' WHERE id=?")->execute([$r['quantity'],$id]);
                    if ($r['variation_id']) $this->refreshVariableAvailability((int)$r['product_id']);
                    $q=$this->db->prepare("SELECT stock_quantity FROM {$table} WHERE id=?");$q->execute([$id]);$after=(int)$q->fetchColumn();
                    (new StockMovements($this->db))->record((int)$r['product_id'],$r['variation_id']?(int)$r['variation_id']:null,(int)$payment['order_id'],null,(int)$r['quantity'],$after,'payment_failed');
                    $this->db->prepare("UPDATE inventory_reservations SET status='released' WHERE id=?")->execute([$r['id']]);
                }
                $this->db->prepare("INSERT INTO order_status_history (order_id,old_status,new_status,note) VALUES (?,'pending_payment','failed',?)")->execute([$payment['order_id'],$reason]);
            }
            $this->db->commit();
        } catch (\Throwable $e) { $this->db->rollBack(); throw $e; }
    }
    private function refreshVariableAvailability(int $productId): void {
        $this->db->prepare("UPDATE products SET stock_status=IF(EXISTS(SELECT 1 FROM product_variations WHERE product_id=? AND status='published' AND stock_status='instock'),'instock','outofstock') WHERE id=? AND product_type='variable'")->execute([$productId,$productId]);
    }
}
