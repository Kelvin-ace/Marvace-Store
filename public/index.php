<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use Edaps\Http;
use Edaps\Catalog;
use Edaps\Cart;
use Edaps\Auth;
use Edaps\Orders;
use Edaps\Paystack;
use Edaps\Admin;
use Edaps\Wishlist;
use Edaps\Seo;
use Edaps\Reviews;
use Edaps\Coupons;
use Edaps\Addresses;
use Edaps\Shipping;
use Edaps\PasswordResets;
use Edaps\Mail;

Http::start();
$db=db(); $catalog=new Catalog($db); $cart=new Cart($db); $auth=new Auth($db);
$wishlist=new Wishlist($db);
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH) ?: '/';
$path='/'.trim($path,'/'); if ($path==='//') $path='/';
$method=$_SERVER['REQUEST_METHOD']??'GET';

try {
    // Keep bookmarks to renamed catalog entries working.
    if ($method==='GET' && preg_match('~^/(product|quickview)/([a-z0-9-]+)$~D',$path,$legacy)) {
        $renamed=str_replace(['e-daps','-daps-'],['marvace','-marvace-'],$legacy[2]);
        if ($renamed!==$legacy[2] && $catalog->product($renamed)) {
            header('Location: /'.$legacy[1].'/'.$renamed.'/',true,301);
            return;
        }
    }
    if ($method==='GET' && $path==='/robots.txt') {
        header('Content-Type: text/plain; charset=UTF-8');
        echo env_value('APP_ENV','local')==='production' ? "User-agent: *\nDisallow: /admin/\nDisallow: /checkout/\nDisallow: /my-account/\nSitemap: ".Seo::baseUrl()."/sitemap.xml\n" : "User-agent: *\nDisallow: /\n";
        return;
    }
    if ($method==='GET' && $path==='/sitemap.xml') {
        if (env_value('APP_ENV','local')!=='production') Http::abort(404,'Sitemap unavailable in development');
        header('Content-Type: application/xml; charset=UTF-8');echo Seo::sitemap($db);return;
    }
    if ($method==='GET' && $path==='/my-account/lost-password') {Http::redirect('/account/forgot/');}
    if ($method==='GET' && $path==='/contact-us/__R_MSITE_URL_T__valencia/faq') {Http::redirect('/frequently-asked-questions/');}
    if ($method==='GET' && $path==='/api/shipping') {
        $country=strtoupper(trim((string)($_GET['country']??'')));
        if (!Edaps\Countries::valid($country)) Http::abort(400,'Invalid country');
        $quote=Shipping::method($db,$country);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($quote?['available'=>true,'title'=>$quote['title'],'cost'=>(float)$quote['cost']]:['available'=>false],JSON_THROW_ON_ERROR);
        return;
    }
    if ($method==='POST' && $path==='/webhooks/paystack') {
        $body=file_get_contents('php://input')?:'';
        $headers=['paystack-signature'=>(string)($_SERVER['HTTP_PAYSTACK_SIGNATURE']??''),'x-paystack-signature'=>(string)($_SERVER['HTTP_X_PAYSTACK_SIGNATURE']??'')];
        if (!Paystack::verifyWebhook($body,$headers)) Http::abort(401,'Invalid signature');
        $event=json_decode($body,true);
        if (($event['event']??'')==='charge.success' && is_string($event['data']['reference']??null)) {
            (new Orders($db,new Paystack()))->settle($event['data']['reference']);
        }
        if (str_starts_with((string)($event['event']??''),'refund.') && is_array($event['data']??null)) {
            (new Edaps\Refunds($db,new Paystack()))->refreshFromEvent($event['data']);
        }
        http_response_code(200);echo 'OK';return;
    }
    if (str_starts_with($path,'/admin')) { (new Admin($db,$auth))->handle($path,$method);return; }
    if ($method==='POST') {
        Http::verifyCsrf();
        if ($path==='/cart/add') {
            $cart->add((int)($_POST['product_id']??0), !empty($_POST['variation_id'])?(int)$_POST['variation_id']:null, (int)($_POST['quantity']??1));
            Http::redirect(($_POST['intent']??'')==='buy' ? '/checkout/' : '/cart/');
        }
        if ($path==='/cart/update') {
            $cart->update((int)($_POST['line_id']??0),(int)($_POST['quantity']??0));
            Http::redirect('/cart/');
        }
        if ($path==='/cart/coupon') {
            $code=strtoupper(trim((string)($_POST['code']??'')));
            if ($code==='') unset($_SESSION['coupon_code']);
            else { (new Coupons($db))->preview($code,(int)round((float)$cart->total()*100),false,$cart->lines());$_SESSION['coupon_code']=$code; }
            $back=(string)($_SERVER['HTTP_REFERER']??'');$base=(string)env_value('APP_URL','http://127.0.0.1:8086');
            Http::redirect($back!=='' && str_starts_with($back,$base) && parse_url($back,PHP_URL_PATH)==='/checkout/'?'/checkout/':'/cart/');
        }
        if ($path==='/account/register') {
            if (Mail::ready()) {$auth->registerEmail((string)($_POST['email']??''));$_SESSION['flash']='A password setup link has been sent to your email address.';}
            else $auth->register((string)($_POST['name']??''),(string)($_POST['email']??''),(string)($_POST['password']??''));
            Http::redirect('/my-account/');
        }
        if ($path==='/account/login') { $auth->login((string)($_POST['email']??''),(string)($_POST['password']??''),!empty($_POST['remember_me'])); Http::redirect('/my-account/'); }
        if ($path==='/account/logout') { $auth->logout(); Http::redirect('/my-account/'); }
        if ($path==='/account/forgot') { (new PasswordResets($db))->request((string)($_POST['email']??''));$_SESSION['reset_notice']='If an account uses that address, a reset link has been sent.';Http::redirect('/account/forgot/'); }
        if ($path==='/account/reset') { (new PasswordResets($db))->reset((string)($_POST['token']??''),(string)($_POST['password']??''));$_SESSION['flash']='Password changed. Please sign in.';Http::redirect('/my-account/'); }
        if ($path==='/account/address') {
            $user=$auth->user();if (!$user) Http::abort(403,'Sign in to save an address');
            (new Addresses($db))->save((int)$user['id'],$_POST);
            $_SESSION['flash']='Address saved.';Http::redirect('/my-account/#addresses');
        }
        if ($path==='/wishlist/toggle') { $wishlist->toggle((int)($_POST['product_id']??0),$auth->user()); $back=(string)($_SERVER['HTTP_REFERER']??'');$base=(string)env_value('APP_URL','http://127.0.0.1:8086');Http::redirect($back!=='' && str_starts_with($back,$base)?(parse_url($back,PHP_URL_PATH)?:'/wishlist/'):'/wishlist/'); }
        if ($path==='/reviews/submit') {
            $productId=(int)($_POST['product_id']??0);
            (new Reviews($db))->submit($_POST,$auth->user());
            $q=$db->prepare('SELECT slug FROM products WHERE id=?');$q->execute([$productId]);
            Http::redirect('/product/'.$q->fetchColumn().'/#reviews');
        }
        if ($path==='/comments/submit') {
            (new Edaps\PostComments($db))->submit($_POST,$auth->user());
            $q=$db->prepare("SELECT slug FROM content WHERE id=? AND kind='post'");$q->execute([(int)($_POST['content_id']??0)]);$slug=$q->fetchColumn();
            $_SESSION['flash']='Your comment is awaiting approval.';
            Http::redirect($slug?'/'.$slug.'/#comments':'/blog/');
        }
        if ($path==='/newsletter') {
            $email=mb_strtolower(trim((string)($_POST['email']??'')));
            if (strlen($email)>254 || !filter_var($email,FILTER_VALIDATE_EMAIL)) { $_SESSION['newsletter_message']='Enter a valid email address.'; Http::redirect('/#newsletter'); }
            $db->prepare("INSERT INTO newsletter_subscriptions (email,status) VALUES (?,'pending') ON DUPLICATE KEY UPDATE email=VALUES(email)")->execute([$email]);
            $_SESSION['newsletter_message']='Your signup request was recorded.';
            Http::redirect('/#newsletter');
        }
        if ($path==='/track-order') {
            $number=trim((string)($_POST['order_number']??''));$email=mb_strtolower(trim((string)($_POST['email']??'')));
            if (preg_match('/^[0-9]{1,20}$/D',$number)) $number='WP-'.$number;
            if (!preg_match('/^(?:ED-[A-F0-9]{12}|WP-[0-9]{1,20})$/D',$number) || !filter_var($email,FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Enter a valid order number and billing email.');
            $q=$db->prepare('SELECT order_number,status,created_at FROM orders WHERE order_number=? AND customer_email=?');$q->execute([$number,$email]);
            $_SESSION['tracked_order']=$q->fetch()?:['not_found'=>true];Http::redirect('/track-order/');
        }
        if ($path==='/checkout/place') {
            if (!hash_equals((string)($_SESSION['checkout_key']??''),(string)($_POST['idempotency_key']??''))) throw new RuntimeException('Checkout session expired.');
            $orders=new Orders($db,new Paystack());
            $url=$orders->start($_POST,$cart,$auth->user());
            if (str_starts_with($url,'/order-received/')) { $_SESSION['last_order']=explode('/',$url)[2]??'';unset($_SESSION['checkout_key'],$_SESSION['coupon_code']);$cart->clear();Http::redirect($url); }
            header('Location: '.$url,true,303);exit;
        }
        if ($path==='/contact-us' || $path==='/contact') {
            if (trim((string)($_POST['website']??''))!=='') {$_SESSION['flash']='Your message was received.';Http::redirect('/contact-us/');}
            $name=trim((string)($_POST['name']??''));$email=trim((string)($_POST['email']??''));
            $subject=trim((string)($_POST['subject']??''));$message=trim((string)($_POST['message']??''));
            if ($name==='' || !filter_var($email,FILTER_VALIDATE_EMAIL) || $subject==='' || mb_strlen($message)>2000) throw new RuntimeException('Complete the required contact fields and keep the message under 2,000 characters.');
            (new Edaps\ContactLimiter($db))->record((string)($_SERVER['REMOTE_ADDR']??'unknown'));
            $q=$db->prepare('INSERT INTO contact_submissions (name,email,subject,message) VALUES (?,?,?,?)');
            $q->execute([mb_substr($name,0,190),$email,mb_substr($subject,0,190),mb_substr($message,0,10000)]);
            (new Edaps\MailQueue($db))->enqueue('contact:'.$db->lastInsertId(),(string)env_value('MAIL_ADMIN','info@marvace.store'),'MarvAce Store contact: '.mb_substr($subject,0,100),"From: {$name} <{$email}>\n\n{$message}\n");
            $_SESSION['flash']='Your message was received.'; Http::redirect('/contact-us/');
        }
        Http::abort(404,'Page not found');
    }
    if ($path==='/') { Http::render('home',['title'=>'MarvAce Store','products'=>$catalog->products(sort:'arrivals'),'slides'=>(new Edaps\HomeSettings($db))->slides(),'cartCount'=>$cart->count(),'home'=>true]); return; }
    if (in_array($path,['/shop','/shop-2','/outlet','/new-arrivals'],true) || preg_match('~^/product-category/([^/]+)$~',$path,$m) || preg_match('~^/product-tag/([^/]+)$~',$path,$tagMatch) || preg_match('~^/brand/([^/]+)$~',$path,$brandMatch)) {
        $category=$m[1]??null;$tag=$tagMatch[1]??null;
        $brand=$brandMatch[1]??null;
        if ($tag || $brand) { $term=$db->prepare('SELECT name FROM categories WHERE kind=? AND slug=?');$term->execute([$tag?'product_tag':'brand',$tag?:$brand]);$heading=$term->fetchColumn();if (!$heading) Http::abort(404,'Archive not found'); }
        else $heading=$path==='/new-arrivals'?'New arrivals':'Store';
        $search=mb_substr(trim((string)($_GET['s']??'')),0,100);$sort=(string)($_GET['sort']??($path==='/new-arrivals'?'newest':'default'));
        $selectedCategory=(string)($_GET['category']??$category??'');
        $minRaw=(string)($_GET['min_price']??'');$maxRaw=(string)($_GET['max_price']??'');
        $minPrice=preg_match('/^\d{1,8}(?:\.\d{1,2})?$/',$minRaw)?(float)$minRaw:null;
        $maxPrice=preg_match('/^\d{1,8}(?:\.\d{1,2})?$/',$maxRaw)?(float)$maxRaw:null;
        $viewRaw=(string)($_GET['view']??'3');$view=in_array($viewRaw,['2','3','4'],true)?(int)$viewRaw:3;
        $allProducts=$brand?[]:$catalog->products($selectedCategory?:null,$search,$sort,$minPrice,$maxPrice,$tag);
        $perPage=6;$totalProducts=count($allProducts);$pageCount=max(1,(int)ceil($totalProducts/$perPage));
        $page=max(1,min($pageCount,(int)($_GET['page']??1)));
        Http::render('store',['title'=>$heading,'heading'=>$heading,'products'=>array_slice($allProducts,($page-1)*$perPage,$perPage),'totalProducts'=>$totalProducts,'page'=>$page,'pageCount'=>$pageCount,'pageSize'=>$perPage,'categories'=>$catalog->categories(),'cartCount'=>$cart->count(),'category'=>$selectedCategory,'search'=>$search,'sort'=>$sort,'minPrice'=>$minRaw,'maxPrice'=>$maxRaw,'columns'=>$view]); return;
    }
    if (preg_match('~^/quickview/([a-z0-9-]+)$~',$path,$m)) {
        $product=$catalog->product($m[1]);if (!$product) Http::abort(404,'Product not found');
        $variations=$catalog->variations((int)$product['id']);
        header('Content-Type: text/html; charset=UTF-8');header('Cache-Control: no-store, private');
        require dirname(__DIR__).'/resources/views/parts/quickview.php';return;
    }
    if (preg_match('~^/product/([^/]+)$~',$path,$m)) {
        $product=$catalog->product($m[1]); if (!$product) Http::abort(404,'Product not found');
        Http::render('product',['title'=>$product['name'],'product'=>$product,'variations'=>$catalog->variations((int)$product['id']),'gallery'=>$catalog->gallery((int)$product['id']),'productCategories'=>$catalog->productCategories((int)$product['id']),'productTags'=>$catalog->productTags((int)$product['id']),'relatedProducts'=>$catalog->relatedProducts((int)$product['id']),'reviews'=>(new Reviews($db))->forProduct((int)$product['id']),'cartCount'=>$cart->count()]); return;
    }
    if ($path==='/cart') {
        $coupon=null;
        try { $coupon=(new Coupons($db))->preview($_SESSION['coupon_code']??null,(int)round((float)$cart->total()*100),false,$cart->lines()); }
        catch (RuntimeException $e) {unset($_SESSION['coupon_code']);$_SESSION['error']=$e->getMessage();}
        Http::render('cart',['title'=>'Cart','lines'=>$cart->lines(),'total'=>$cart->total(),'coupon'=>$coupon,'cartCount'=>$cart->count()]); return;
    }
    if (in_array($path,['/wishlist','/wishlist-2'],true)) { Http::render('wishlist',['title'=>'Wishlist','products'=>$wishlist->items($auth->user()),'cartCount'=>$cart->count()]);return; }
    if ($path==='/checkout') {
        if (empty($_SESSION['checkout_key'])) $_SESSION['checkout_key']=bin2hex(random_bytes(32));
        $orders=\env_value('PAYSTACK_SECRET_KEY','')!==''?new Orders($db,new Paystack()):null;
        $coupon=null;try {$coupon=(new Coupons($db))->preview($_SESSION['coupon_code']??null,(int)round((float)$cart->total()*100),false,$cart->lines());} catch (RuntimeException $e) {unset($_SESSION['coupon_code']);$_SESSION['error']=$e->getMessage();}
        $customer=$auth->user();$savedAddresses=$customer?(new Addresses($db))->forUser((int)$customer['id']):[];
        $initialCountry=$savedAddresses['billing']['country']??'ZA';$initialShipping=Shipping::method($db,$initialCountry);
        Http::render('checkout-v2',['title'=>'Checkout','lines'=>$cart->lines(),'total'=>$cart->total(),'coupon'=>$coupon,'cartCount'=>$cart->count(),'paymentReady'=>$orders!==null,'checkoutKey'=>$_SESSION['checkout_key'],'customer'=>$customer,'savedAddresses'=>$savedAddresses,'initialShipping'=>$initialShipping]); return;
    }
    if ($path==='/payment/return') {
        $reference=(string)($_GET['reference']??'');
        $result=(new Orders($db,new Paystack()))->settle($reference);
        if ($result['status']==='success') { $_SESSION['last_order']=$result['order_number'];unset($_SESSION['checkout_key'],$_SESSION['coupon_code']);$cart->clear();Http::redirect('/order-received/'.$result['order_number'].'/'); }
        if (in_array($result['status'],['failed','abandoned','reversed'],true)) {unset($_SESSION['checkout_key']);$_SESSION['error']='The payment did not complete. Your cart is ready to try again.';Http::redirect('/checkout/');}
        Http::abort(402,'Payment has not been confirmed. Please return to checkout or contact support.');
    }
    if (preg_match('~^/order-received/([A-Z0-9-]+)$~',$path,$m)) {
        if (($m[1]??'')!==($_SESSION['last_order']??null)) Http::abort(403,'Order access denied');
        Http::render('order-received',['title'=>'Order received','orderNumber'=>$m[1],'cartCount'=>$cart->count()]);return;
    }
    if (in_array($path,['/contact-us','/contact'],true)) { Http::render('contact',['title'=>'Contact us','cartCount'=>$cart->count(),'flash'=>$_SESSION['flash']??null]); unset($_SESSION['flash']); return; }
    if ($path==='/track-order') { $tracked=$_SESSION['tracked_order']??null;unset($_SESSION['tracked_order']);Http::render('track-order',['title'=>'Track order','cartCount'=>$cart->count(),'tracked'=>$tracked]);return; }
    if (in_array($path,['/blog','/journal'],true) || preg_match('~^/(?:blog|journal)/page/([0-9]+)$~',$path,$archivePage) || preg_match('~^/(category|tag|author)/([a-z0-9-]+)$~',$path,$archiveTerm) || preg_match('~^/([0-9]{4})/([0-9]{2})$~',$path,$archiveDate)) {
        $kind='blog';$slug='';$page=1;
        if (!empty($archivePage)) $page=(int)$archivePage[1];
        if (!empty($archiveTerm)) {$kind=$archiveTerm[1];$slug=$archiveTerm[2];}
        if (!empty($archiveDate)) {$kind='date';$slug=$archiveDate[1].'/'.$archiveDate[2];}
        try {$archive=(new Edaps\Archives($db))->posts($kind,$slug,$page,(string)($_GET['s']??''));} catch (RuntimeException) {Http::abort(404,'Archive not found');}
        $archive['cartCount']=$cart->count();$archive['title']=$archive['heading'];$archive['basePath']=$kind==='blog'?'/blog/':($kind==='date'?'/'.$slug.'/':'/'.$kind.'/'.$slug.'/');
        Http::render('blog',$archive);return;
    }
    if ($path==='/account/forgot') { $notice=$_SESSION['reset_notice']??null;unset($_SESSION['reset_notice']);Http::render('password-forgot',['title'=>'Reset password','cartCount'=>$cart->count(),'notice'=>$notice]);return; }
    if ($path==='/account/reset') { $token=(string)($_GET['token']??'');$error=$_SESSION['reset_error']??null;unset($_SESSION['reset_error']);Http::render('password-reset',['title'=>'Choose new password','cartCount'=>$cart->count(),'token'=>$token,'valid'=>(new PasswordResets($db))->valid($token),'error'=>$error]);return; }
    if ($path==='/my-account') {
        $user=$auth->user();$userOrders=[];$savedAddresses=[];
        if ($user) { $q=$db->prepare('SELECT order_number,status,grand_total,created_at FROM orders WHERE user_id=? ORDER BY id DESC');$q->execute([$user['id']]);$userOrders=$q->fetchAll();$savedAddresses=(new Addresses($db))->forUser((int)$user['id']); }
        Http::render('account',['title'=>'My account','cartCount'=>$cart->count(),'user'=>$user,'userOrders'=>$userOrders,'savedAddresses'=>$savedAddresses,'flash'=>$_SESSION['flash']??null]); unset($_SESSION['flash']);return;
    }
    if (preg_match('~^/my-account/orders/(ED-[A-F0-9]{12})$~',$path,$m)) {
        $user=$auth->user();if (!$user) Http::abort(403,'Sign in to view this order');
        $q=$db->prepare('SELECT * FROM orders WHERE order_number=? AND user_id=?');$q->execute([$m[1],$user['id']]);$order=$q->fetch();
        if (!$order) Http::abort(404,'Order not found');
        $q=$db->prepare('SELECT * FROM order_items WHERE order_id=? ORDER BY id');$q->execute([$order['id']]);$items=$q->fetchAll();
        $q=$db->prepare('SELECT provider,status FROM payments WHERE order_id=? ORDER BY id DESC LIMIT 1');$q->execute([$order['id']]);$payment=$q->fetch();
        Http::render('order-detail',['title'=>$order['order_number'],'cartCount'=>$cart->count(),'order'=>$order,'items'=>$items,'payment'=>$payment]);return;
    }
    $slug=trim($path,'/');
    $q=$db->prepare("SELECT c.*,m.path AS image_path FROM content c LEFT JOIN media m ON m.id=c.featured_media_id WHERE c.slug=? AND c.status='published' AND c.kind IN ('page','post') LIMIT 1");
    $q->execute([$slug]); $content=$q->fetch();
    if ($content) {
        if ($content['kind']==='post') {
            $q=$db->prepare('SELECT c.name,c.slug FROM content_categories cc JOIN categories c ON c.id=cc.category_id WHERE cc.content_id=? ORDER BY c.name');$q->execute([$content['id']]);$postCategories=$q->fetchAll();
            $q=$db->prepare('SELECT c.name,c.slug FROM content_tags ct JOIN categories c ON c.id=ct.tag_id WHERE ct.content_id=? ORDER BY c.name');$q->execute([$content['id']]);$postTags=$q->fetchAll();
            $q=$db->prepare("SELECT slug,title FROM content WHERE kind='post' AND status='published' AND (published_at<? OR (published_at=? AND id<?)) ORDER BY published_at DESC,id DESC LIMIT 1");$q->execute([$content['published_at'],$content['published_at'],$content['id']]);$previous=$q->fetch();
            $q=$db->prepare("SELECT slug,title FROM content WHERE kind='post' AND status='published' AND (published_at>? OR (published_at=? AND id>?)) ORDER BY published_at ASC,id ASC LIMIT 1");$q->execute([$content['published_at'],$content['published_at'],$content['id']]);$next=$q->fetch();
            Http::render('post',['title'=>$content['title'],'content'=>$content,'cartCount'=>$cart->count(),'postCategories'=>$postCategories,'postTags'=>$postTags,'previous'=>$previous,'next'=>$next,'comments'=>(new Edaps\PostComments($db))->approved((int)$content['id']),'flash'=>$_SESSION['flash']??null]);unset($_SESSION['flash']);return;
        }
        Http::render('content',['title'=>$content['title'],'content'=>$content,'cartCount'=>$cart->count()]);return;
    }
    Http::abort(404,'Page not found');
} catch (RuntimeException $e) {
    if ($path==='/account/reset' && $method==='POST') { $_SESSION['reset_error']=$e->getMessage();Http::redirect('/account/reset/?token='.rawurlencode((string)($_POST['token']??''))); }
    $_SESSION['error']=$e->getMessage();
    if ($path==='/checkout/place') unset($_SESSION['checkout_key']);
    $referer=(string)($_SERVER['HTTP_REFERER']??'');$base=(string)env_value('APP_URL','http://127.0.0.1:8086');
    Http::redirect($referer!=='' && str_starts_with($referer,$base) ? (parse_url($referer,PHP_URL_PATH)?:'/') : '/cart/');
} catch (Throwable $e) {
    error_log('MarvAce Store request failure: '.get_class($e).' at '.basename($e->getFile()).':'.$e->getLine());
    Http::abort(500,'An unexpected error occurred.');
}
