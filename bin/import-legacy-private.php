<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';

use Edaps\Countries;

if (PHP_SAPI!=='cli') exit(1);
if (!in_array(env_value('APP_ENV','local'),['local','staging'],true)) throw new RuntimeException('Run this importer only in an isolated local or staging environment.');
if (env_value('APP_ENV','local')==='staging' && env_value('ALLOW_PRIVATE_IMPORT','')!=='1') throw new RuntimeException('Set ALLOW_PRIVATE_IMPORT=1 for a one-time staging import.');
if (($argv[1]??'')!=='--apply') {echo "Dry run only. Pass --apply to import users, saved addresses, and historical orders.\n";exit(0);}

$target=db();
$sourceName=env_value('LEGACY_SOURCE_DB','edaps_legacy_source');
if (!preg_match('/^[a-zA-Z0-9_]+$/D',(string)$sourceName)) throw new RuntimeException('Invalid legacy source database name.');
$source=new PDO('mysql:host='.env_value('DB_HOST','127.0.0.1').';port='.env_value('DB_PORT','3306').';dbname='.$sourceName.';charset=utf8mb4',env_value('DB_USER','root'),env_value('DB_PASS',''),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$counts=['users'=>0,'addresses'=>0,'orders'=>0,'items'=>0,'comments'=>0,'newsletter'=>0];
$target->beginTransaction();
try {
    $roles=[];
    foreach ($source->query("SELECT user_id,meta_value FROM wp_usermeta WHERE meta_key='wp_capabilities'") as $row) {
        $value=(string)$row['meta_value'];
        $roles[(int)$row['user_id']]=str_contains($value,'administrator')?'super_admin':(str_contains($value,'shop_manager')?'store_manager':(str_contains($value,'editor')?'content_manager':'customer'));
    }
    $findUser=$target->prepare('SELECT id,legacy_wp_id FROM users WHERE legacy_wp_id=? OR email=? LIMIT 1');
    $insertUser=$target->prepare('INSERT INTO users (legacy_wp_id,email,password_hash,full_name,role,status,created_at) VALUES (?,?,?,?,?,\'active\',?)');
    $userMap=[];
    foreach ($source->query('SELECT ID,user_email,user_pass,display_name,user_registered FROM wp_users ORDER BY ID') as $row) {
        $wpId=(int)$row['ID'];$email=mb_strtolower(trim((string)$row['user_email']));
        if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>254) throw new RuntimeException('Source contains an invalid account email; import rolled back.');
        $findUser->execute([$wpId,$email]);$existing=$findUser->fetch();
        if ($existing) {
            if ((int)$existing['legacy_wp_id']!==$wpId) throw new RuntimeException('A source account email conflicts with a local account; import rolled back.');
            $userMap[$wpId]=(int)$existing['id'];
            continue;
        }
        $hash=(string)$row['user_pass'];
        if (!str_starts_with($hash,'$P$') && !str_starts_with($hash,'$wp$')) throw new RuntimeException('An unsupported source password hash was found; import rolled back.');
        $registered=(string)$row['user_registered'];
        $insertUser->execute([$wpId,$email,$hash,mb_substr((string)$row['display_name'],0,190),$roles[$wpId]??'customer',$registered==='0000-00-00 00:00:00'?date('Y-m-d H:i:s'):$registered]);
        $userMap[$wpId]=(int)$target->lastInsertId();$counts['users']++;
    }
    $addressMeta=[];
    foreach ($source->query("SELECT user_id,meta_key,meta_value FROM wp_usermeta WHERE meta_key REGEXP '^(billing|shipping)_(first_name|last_name|company|address_1|address_2|city|state|postcode|country|phone)$'") as $row) {
        $addressMeta[(int)$row['user_id']][(string)$row['meta_key']]=(string)$row['meta_value'];
    }
    $findAddress=$target->prepare('SELECT id FROM customer_addresses WHERE user_id=? AND address_type=?');
    $insertAddress=$target->prepare('INSERT INTO customer_addresses (user_id,address_type,first_name,last_name,company,line1,line2,city,region,postal_code,country,phone) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
    foreach ($addressMeta as $wpId=>$meta) foreach (['billing','shipping'] as $type) {
        $line1=trim($meta[$type.'_address_1']??'');$city=trim($meta[$type.'_city']??'');$country=strtoupper(trim($meta[$type.'_country']??''));
        if ($line1==='' || $city==='' || !Countries::valid($country)) continue;
        $findAddress->execute([$userMap[$wpId],$type]);if ($findAddress->fetchColumn()) continue;
        $insertAddress->execute([$userMap[$wpId],$type,mb_substr($meta[$type.'_first_name']??'',0,100),mb_substr($meta[$type.'_last_name']??'',0,100),mb_substr($meta[$type.'_company']??'',0,190),mb_substr($line1,0,190),mb_substr($meta[$type.'_address_2']??'',0,190),mb_substr($city,0,100),mb_substr($meta[$type.'_state']??'',0,100),mb_substr($meta[$type.'_postcode']??'',0,30),$country,mb_substr($meta[$type.'_phone']??'',0,40)]);
        $counts['addresses']++;
    }
    $findOrder=$target->prepare('SELECT id FROM orders WHERE order_number=?');
    $insertOrder=$target->prepare('INSERT INTO orders (order_number,user_id,idempotency_key,status,currency,subtotal,discount_total,shipping_total,tax_total,grand_total,billing_json,shipping_json,customer_email,notes,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $sourceAddress=$source->prepare('SELECT * FROM wp_wc_order_addresses WHERE order_id=? AND address_type=? LIMIT 1');
    $sourceItems=$source->prepare("SELECT i.order_item_name,i.order_item_id FROM wp_woocommerce_order_items i WHERE i.order_id=? AND i.order_item_type='line_item'");
    $sourceOperational=$source->prepare('SELECT shipping_total_amount,discount_total_amount FROM wp_wc_order_operational_data WHERE order_id=? LIMIT 1');
    $sourceItemMeta=$source->prepare("SELECT meta_key,meta_value FROM wp_woocommerce_order_itemmeta WHERE order_item_id=? AND meta_key IN ('_product_id','_variation_id','_qty','_line_subtotal','_line_total')");
    $findProduct=$target->prepare('SELECT id,sku FROM products WHERE legacy_wp_id=?');
    $findVariation=$target->prepare('SELECT id,attributes_json,sku FROM product_variations WHERE legacy_wp_id=? AND product_id=?');
    $insertItem=$target->prepare('INSERT INTO order_items (order_id,product_id,variation_id,sku,name,attributes_json,quantity,unit_price,line_total) VALUES (?,?,?,?,?,?,?,?,?)');
    $insertHistory=$target->prepare('INSERT INTO order_status_history (order_id,new_status,note,created_at) VALUES (?,?,?,?)');
    $statusMap=['wc-completed'=>'completed','wc-processing'=>'processing','wc-on-hold'=>'on_hold','wc-cancelled'=>'cancelled','wc-failed'=>'failed','wc-refunded'=>'refunded','wc-pending'=>'pending_payment'];
    foreach ($source->query("SELECT * FROM wp_wc_orders WHERE type='shop_order' ORDER BY id") as $order) {
        $wpOrderId=(int)$order['id'];$number='WP-'.$wpOrderId;
        $findOrder->execute([$number]);if ($findOrder->fetchColumn()) continue;
        $status=$statusMap[(string)$order['status']]??null;if (!$status) throw new RuntimeException('Unknown source order status; import rolled back.');
        $sourceItems->execute([$wpOrderId]);$items=$sourceItems->fetchAll();
        if (!$items) throw new RuntimeException('A source order lacks product lines; import rolled back.');
        $prepared=[];$subtotal=0.0;$lineTotal=0.0;
        foreach ($items as $item) {
            $sourceItemMeta->execute([$item['order_item_id']]);$meta=[];foreach ($sourceItemMeta as $entry) $meta[$entry['meta_key']]=$entry['meta_value'];
            $productWpId=(int)($meta['_product_id']??0);$variationWpId=(int)($meta['_variation_id']??0);$qty=(int)($meta['_qty']??0);
            $findProduct->execute([$productWpId]);$product=$findProduct->fetch();
            if (!$product || $qty<1 || $qty>100000) throw new RuntimeException('A source order item cannot map to a product; import rolled back.');
            $variation=null;
            if ($variationWpId) {$findVariation->execute([$variationWpId,$product['id']]);$variation=$findVariation->fetch();if (!$variation) throw new RuntimeException('A source variation cannot be mapped; import rolled back.');}
            $line=(float)($meta['_line_total']??0);$subtotal+=(float)($meta['_line_subtotal']??$line);$lineTotal+=$line;
            $prepared[]=['product'=>$product,'variation'=>$variation,'qty'=>$qty,'line'=>$line,'name'=>(string)$item['order_item_name']];
        }
        $addresses=[];
        foreach (['billing','shipping'] as $type) {
            $sourceAddress->execute([$wpOrderId,$type]);$address=$sourceAddress->fetch()?:[];
            $addresses[$type]=['name'=>trim(($address['first_name']??'').' '.($address['last_name']??'')),'first_name'=>$address['first_name']??'','last_name'=>$address['last_name']??'','company'=>$address['company']??'','line1'=>$address['address_1']??'','line2'=>$address['address_2']??'','city'=>$address['city']??'','region'=>$address['state']??'','postal_code'=>$address['postcode']??'','country'=>$address['country']??'','phone'=>$address['phone']??''];
        }
        $userId=(int)$order['customer_id'];$userId=$userId>0?($userMap[$userId]??null):null;
        $grand=(float)$order['total_amount'];$tax=(float)$order['tax_amount'];
        $sourceOperational->execute([$wpOrderId]);$operational=$sourceOperational->fetch()?:[];
        $discount=max(0.0,$subtotal-$lineTotal);$shipping=(float)($operational['shipping_total_amount']??0);
        if (abs($subtotal-$discount+$shipping+$tax-$grand)>0.02) throw new RuntimeException('A source order total cannot be reconciled; import rolled back.');
        $created=(string)$order['date_created_gmt'];$updated=(string)$order['date_updated_gmt'];
        $insertOrder->execute([$number,$userId,hash('sha256','legacy-wp-order-'.$wpOrderId),$status,(string)$order['currency'],number_format($subtotal,2,'.',''),number_format($discount,2,'.',''),number_format($shipping,2,'.',''),number_format($tax,2,'.',''),number_format($grand,2,'.',''),json_encode($addresses['billing'],JSON_THROW_ON_ERROR),json_encode($addresses['shipping'],JSON_THROW_ON_ERROR),mb_strtolower((string)$order['billing_email']),mb_substr((string)$order['customer_note'],0,5000),$created,$updated]);
        $orderId=(int)$target->lastInsertId();$counts['orders']++;
        foreach ($prepared as $item) {
            $variation=$item['variation'];$product=$item['product'];$qty=$item['qty'];
            $insertItem->execute([$orderId,$product['id'],$variation['id']??null,$variation['sku']??$product['sku'],$item['name'],$variation['attributes_json']??'{}',$qty,number_format($item['line']/$qty,2,'.',''),number_format($item['line'],2,'.','')]);$counts['items']++;
        }
        $insertHistory->execute([$orderId,$status,'Imported historical WordPress order',$created]);
    }
    $findImportedOrder=$target->prepare('SELECT id FROM orders WHERE order_number=?');
    $insertReference=$target->prepare('INSERT IGNORE INTO legacy_order_refs (order_id,wp_order_id,payment_method,payment_method_title,transaction_id,original_status) VALUES (?,?,?,?,?,?)');
    foreach ($source->query("SELECT id,payment_method,payment_method_title,transaction_id,status FROM wp_wc_orders WHERE type='shop_order'") as $legacyOrder) {
        $findImportedOrder->execute(['WP-'.$legacyOrder['id']]);$importedId=(int)$findImportedOrder->fetchColumn();
        if ($importedId) $insertReference->execute([$importedId,$legacyOrder['id'],$legacyOrder['payment_method'],$legacyOrder['payment_method_title'],$legacyOrder['transaction_id'],$legacyOrder['status']]);
    }
    $insertComment=$target->prepare('INSERT IGNORE INTO legacy_comments (wp_comment_id,wp_post_id,comment_type,original_status,author_name,author_email,body,created_at) VALUES (?,?,?,?,?,?,?,?)');
    foreach ($source->query('SELECT comment_ID,comment_post_ID,comment_type,comment_approved,comment_author,comment_author_email,comment_content,comment_date_gmt FROM wp_comments ORDER BY comment_ID') as $legacyComment) {
        $insertComment->execute([$legacyComment['comment_ID'],$legacyComment['comment_post_ID'],$legacyComment['comment_type'],$legacyComment['comment_approved'],mb_substr((string)$legacyComment['comment_author'],0,190),mb_substr((string)$legacyComment['comment_author_email'],0,254),$legacyComment['comment_content'],$legacyComment['comment_date_gmt']]);
        $counts['comments']+=$insertComment->rowCount();
    }
    $insertSubscription=$target->prepare('INSERT IGNORE INTO newsletter_subscriptions (email,status,created_at) VALUES (?,?,?)');
    foreach ($source->query('SELECT email,status,created_at FROM wp_mailpoet_subscribers ORDER BY id') as $subscriber) {
        $email=mb_strtolower(trim((string)$subscriber['email']));
        if (!filter_var($email,FILTER_VALIDATE_EMAIL)) throw new RuntimeException('A source newsletter email is invalid; import rolled back.');
        $status=(string)$subscriber['status'];
        if (!in_array($status,['subscribed','unconfirmed','unsubscribed','bounced','inactive'],true)) throw new RuntimeException('An unknown newsletter status was found; import rolled back.');
        $insertSubscription->execute([$email,$status,$subscriber['created_at']]);
        $counts['newsletter']+=$insertSubscription->rowCount();
    }
    $target->commit();
    echo 'Imported '.json_encode($counts,JSON_THROW_ON_ERROR)." from isolated local source database.\n";
} catch (Throwable $e) {
    if ($target->inTransaction()) $target->rollBack();
    throw $e;
}
