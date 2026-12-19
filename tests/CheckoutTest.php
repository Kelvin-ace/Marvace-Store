<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use Edaps\Cart;
use Edaps\Orders;
use Edaps\Paystack;
use Edaps\Refunds;

final class FakePaystack extends Paystack {
    private int $amount=0;
    public string $status='success';
    private int $refundAmount=0;
    public function __construct() {}
    public function initialize(string $reference,string $email,int $cents): string { $this->amount=$cents;return 'https://checkout.paystack.com/test'; }
    public function verify(string $reference): array {return ['reference'=>$reference,'currency'=>'ZAR','amount'=>$this->amount,'status'=>$this->status];}
    public function refund(string $transaction,int $amountCents,string $reference,string $reason): array {$this->refundAmount=$amountCents;return ['id'=>987654321,'status'=>'pending','amount'=>$amountCents,'currency'=>'ZAR'];}
    public function refundStatus(int $providerId): array {return ['id'=>$providerId,'status'=>'processed','amount'=>$this->refundAmount,'currency'=>'ZAR'];}
}
function ensure(bool $condition,string $message): void {if (!$condition) throw new RuntimeException($message);}

$db=db();
$q=$db->query("SELECT id,stock_quantity,manage_stock,stock_status FROM products WHERE slug='the-fresh-minimalism-tee'");$original=$q->fetch();
ensure((bool)$original,'Test product missing');
$productId=(int)$original['id'];$key=bin2hex(random_bytes(32));$orderIds=[];$couponId=null;$freeCouponId=null;$newAccountId=0;
try {
    $db->prepare("UPDATE products SET stock_quantity=2,manage_stock=1,stock_status='instock' WHERE id=?")->execute([$productId]);
    $_SESSION=[];
    $cart=new Cart($db);$cart->add($productId,null,2);
    $gateway=new FakePaystack();$orders=new Orders($db,$gateway);
    ensure((float)$orders->shipping('ZA')['cost']===0.0,'South Africa shipping mismatch');
    ensure((float)$orders->shipping('US')['cost']===10.0,'International shipping mismatch');
    $input=['email'=>'checkout-test@example.test','country'=>'ZA','name'=>'Checkout Test','line1'=>'1 Test Road','city'=>'Cape Town','region'=>'Western Cape','phone'=>'+27676860279','terms'=>'1','idempotency_key'=>$key];
    $url=$orders->start($input,$cart,null);ensure($url==='https://checkout.paystack.com/test','Checkout URL mismatch');
    ensure($orders->start($input,$cart,null)===$url,'Idempotent checkout mismatch');
    $q=$db->prepare('SELECT id,status,grand_total FROM orders WHERE idempotency_key=?');$q->execute([$key]);$order=$q->fetch();ensure((bool)$order,'Order missing');$orderId=(int)$order['id'];$orderIds[]=$orderId;
    ensure($order['status']==='pending_payment' && $order['grand_total']==='1399.98','Order total or status wrong');
    $q=$db->prepare('SELECT stock_quantity FROM products WHERE id=?');$q->execute([$productId]);ensure((int)$q->fetchColumn()===0,'Stock was not reserved');
    $q=$db->prepare('SELECT change_quantity,quantity_after FROM stock_movements WHERE order_id=? AND reason=?');$q->execute([$orderId,'checkout_reservation']);$movement=$q->fetch();ensure($movement && (int)$movement['change_quantity']===-2 && (int)$movement['quantity_after']===0,'Reservation movement missing');
    $q=$db->prepare('SELECT reference FROM payments WHERE order_id=?');$q->execute([$orderId]);$reference=(string)$q->fetchColumn();
    $db->prepare("UPDATE inventory_reservations SET expires_at=DATE_SUB(NOW(),INTERVAL 1 MINUTE) WHERE order_item_id IN (SELECT id FROM order_items WHERE order_id=?)")->execute([$orderId]);
    $db->prepare("UPDATE payments SET next_check_at=DATE_SUB(NOW(),INTERVAL 1 MINUTE) WHERE order_id=?")->execute([$orderId]);
    $reconciled=$orders->reconcileExpired();ensure($reconciled['settled']===1,'Expired successful payment was not reconciled');
    $result=$orders->settle($reference);ensure($result['status']==='success','Verification failed');
    ensure($orders->settle($reference)['status']==='success','Repeated verification failed');
    $q=$db->prepare('SELECT status FROM orders WHERE id=?');$q->execute([$orderId]);ensure($q->fetchColumn()==='processing','Order not processing');
    $q=$db->prepare("SELECT COUNT(*) FROM inventory_reservations r JOIN order_items i ON i.id=r.order_item_id WHERE i.order_id=? AND r.status='consumed'");$q->execute([$orderId]);ensure((int)$q->fetchColumn()===1,'Reservation not consumed');
    $q=$db->prepare('SELECT COUNT(*) FROM mail_outbox WHERE dedupe_key IN (?,?)');$q->execute([hash('sha256','order:customer:'.$orderId),hash('sha256','order:admin:'.$orderId)]);ensure((int)$q->fetchColumn()===2,'Paid order emails were not queued once');
    $refunds=new Refunds($db,$gateway);$refundId=$refunds->initiate($orderId,139998,'Test full refund',true,null);
    $q=$db->prepare('SELECT status FROM refunds WHERE id=?');$q->execute([$refundId]);ensure($q->fetchColumn()==='pending','Refund was not initiated');
    ensure($refunds->reconcile()['processed']===1,'Provider refund did not reconcile');
    $q=$db->prepare('SELECT status FROM orders WHERE id=?');$q->execute([$orderId]);ensure($q->fetchColumn()==='refunded','Fully refunded order status did not update');
    $q=$db->prepare('SELECT stock_quantity FROM products WHERE id=?');$q->execute([$productId]);ensure((int)$q->fetchColumn()===2,'Refund did not restore stock');
    putenv('PAYSTACK_WEBHOOK_SECRET=whsec_test');$body='{"event":"charge.success"}';$timestamp=(string)time();$sig=hash_hmac('sha512',$timestamp.'.'.$body,'whsec_test');
    ensure(Paystack::verifyWebhook($body,['paystack-signature'=>'t='.$timestamp.',v1=whk_test:'.$sig]),'Signed webhook rejected');
    ensure(!Paystack::verifyWebhook($body,['paystack-signature'=>'t='.$timestamp.',v1=whk_test:'.str_repeat('0',128)]),'Invalid webhook accepted');
    $db->prepare("UPDATE products SET stock_quantity=1,stock_status='instock' WHERE id=?")->execute([$productId]);
    $couponCode='TEST'.strtoupper(bin2hex(random_bytes(4)));
    $db->prepare("INSERT INTO coupons (code,kind,amount,usage_limit) VALUES (?,'fixed_cart',100,1)")->execute([$couponCode]);
    $couponId=(int)$db->lastInsertId();$_SESSION['coupon_code']=$couponCode;
    $cart->clear();$cart->add($productId,null,1);$gateway->status='failed';$failedKey=bin2hex(random_bytes(32));
    $input['idempotency_key']=$failedKey;$input['ship_to_different']='1';$input['shipping_name']='Other Recipient';$input['shipping_line1']='2 Test Road';$input['shipping_city']='Test City';$input['shipping_region']='California';$input['shipping_phone']='+15555550123';$input['shipping_country']='US';$orders->start($input,$cart,null);
    $q=$db->prepare('SELECT o.id,p.reference FROM orders o JOIN payments p ON p.order_id=o.id WHERE o.idempotency_key=?');$q->execute([$failedKey]);$failedOrder=$q->fetch();$failedId=(int)($failedOrder['id']??0);ensure($failedId>0,'Failed test order missing');$orderIds[]=$failedId;
    $result=$orders->settle($failedOrder['reference']);ensure($result['status']==='failed','Provider-declined payment was not reported');
    $q=$db->prepare('SELECT stock_quantity FROM products WHERE id=?');$q->execute([$productId]);ensure((int)$q->fetchColumn()===1,'Released stock was not restored');
    $q=$db->prepare('SELECT change_quantity,quantity_after FROM stock_movements WHERE order_id=? AND reason=?');$q->execute([$failedId,'payment_failed']);$movement=$q->fetch();ensure($movement && (int)$movement['change_quantity']===1 && (int)$movement['quantity_after']===1,'Release movement missing');
    $q=$db->prepare('SELECT grand_total,discount_total,shipping_total,shipping_json FROM orders WHERE id=?');$q->execute([$failedId]);$discounted=$q->fetch();
    ensure($discounted['grand_total']==='609.99' && $discounted['discount_total']==='100.00' && $discounted['shipping_total']==='10.00' && str_contains($discounted['shipping_json'],'"country":"US"'),'Coupon discount or separate international shipping was not applied to server total');
    $q=$db->prepare('SELECT usage_count,reserved_count FROM coupons WHERE id=?');$q->execute([$couponId]);$counts=$q->fetch();
    ensure((int)$counts['usage_count']===0 && (int)$counts['reserved_count']===0,'Failed payment kept a coupon reservation');
    unset($input['ship_to_different'],$input['shipping_name'],$input['shipping_line1'],$input['shipping_city'],$input['shipping_region'],$input['shipping_phone'],$input['shipping_country']);
    $gateway->status='success';$successKey=bin2hex(random_bytes(32));$input['idempotency_key']=$successKey;$orders->start($input,$cart,null);
    $q=$db->prepare('SELECT o.id,p.reference FROM orders o JOIN payments p ON p.order_id=o.id WHERE o.idempotency_key=?');$q->execute([$successKey]);$couponOrder=$q->fetch();ensure((bool)$couponOrder,'Coupon order missing');$orderIds[]=(int)$couponOrder['id'];
    $orders->settle($couponOrder['reference']);
    $q=$db->prepare('SELECT usage_count,reserved_count FROM coupons WHERE id=?');$q->execute([$couponId]);$counts=$q->fetch();
    ensure((int)$counts['usage_count']===1 && (int)$counts['reserved_count']===0,'Successful payment did not consume coupon once');
    $db->prepare("UPDATE products SET stock_quantity=1,stock_status='instock' WHERE id=?")->execute([$productId]);
    $freeCode='FREE'.strtoupper(bin2hex(random_bytes(4)));
    $db->prepare("INSERT INTO coupons (code,kind,amount,usage_limit) VALUES (?,'fixed_cart',699.99,1)")->execute([$freeCode]);
    $freeCouponId=(int)$db->lastInsertId();$_SESSION['coupon_code']=$freeCode;
    $freeKey=bin2hex(random_bytes(32));$input['idempotency_key']=$freeKey;
    $input['email']='checkout-account-'.bin2hex(random_bytes(6)).'@example.test';$input['create_account']='1';putenv('MAILER_DSN=null://null');
    $noKeyOrders=new Orders($db,new Paystack());
    $freeUrl=$noKeyOrders->start($input,$cart,null);ensure(str_starts_with($freeUrl,'/order-received/'),'Zero-total coupon did not complete locally');
    ensure($noKeyOrders->start($input,$cart,null)===$freeUrl,'Zero-total checkout was not idempotent');
    $q=$db->prepare('SELECT id,status,grand_total,user_id FROM orders WHERE idempotency_key=?');$q->execute([$freeKey]);$freeOrder=$q->fetch();ensure($freeOrder['status']==='processing' && $freeOrder['grand_total']==='0.00','Zero-total order state mismatch');$orderIds[]=(int)$freeOrder['id'];
    $newAccountId=(int)$freeOrder['user_id'];ensure($newAccountId>0 && (int)($_SESSION['user_id']??0)===$newAccountId,'Checkout account was not created');
    $q=$db->prepare('SELECT COUNT(*) FROM password_reset_tokens WHERE user_id=? AND used_at IS NULL');$q->execute([$newAccountId]);ensure((int)$q->fetchColumn()===1,'Checkout account setup link was not prepared');
    $q=$db->prepare('SELECT usage_count,reserved_count FROM coupons WHERE id=?');$q->execute([$freeCouponId]);$counts=$q->fetch();
    ensure((int)$counts['usage_count']===1 && (int)$counts['reserved_count']===0,'Zero-total coupon was not consumed');
    echo "PASS: order total, shipping, idempotency, stock, reconciliation, coupons, zero-total order, webhook signature\n";
} finally {
    foreach ($orderIds as $orderId) {
        $db->prepare('DELETE FROM mail_outbox WHERE dedupe_key IN (?,?)')->execute([hash('sha256','order:customer:'.$orderId),hash('sha256','order:admin:'.$orderId)]);
        $db->prepare('DELETE r FROM inventory_reservations r JOIN order_items i ON i.id=r.order_item_id WHERE i.order_id=?')->execute([$orderId]);
        $db->prepare('DELETE FROM stock_movements WHERE order_id=?')->execute([$orderId]);
        $db->prepare('DELETE FROM refunds WHERE order_id=?')->execute([$orderId]);
        foreach (['order_status_history','payments','order_items','orders'] as $table) $db->prepare("DELETE FROM {$table} WHERE ".($table==='orders'?'id':'order_id')."=?")->execute([$orderId]);
    }
    if ($couponId) $db->prepare('DELETE FROM coupons WHERE id=?')->execute([$couponId]);
    if ($freeCouponId) $db->prepare('DELETE FROM coupons WHERE id=?')->execute([$freeCouponId]);
    unset($_SESSION['coupon_code']);
    if ($newAccountId) {$db->prepare('DELETE FROM password_reset_tokens WHERE user_id=?')->execute([$newAccountId]);$db->prepare('DELETE FROM users WHERE id=?')->execute([$newAccountId]);unset($_SESSION['user_id']);}
    putenv('MAILER_DSN');
    $db->prepare('UPDATE products SET stock_quantity=?,manage_stock=?,stock_status=? WHERE id=?')->execute([$original['stock_quantity'],$original['manage_stock'],$original['stock_status'],$productId]);
}
