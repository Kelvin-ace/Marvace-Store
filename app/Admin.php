<?php
declare(strict_types=1);
namespace Edaps;

use PDO;
use RuntimeException;

final class Admin {
    public function __construct(private PDO $db,private Auth $auth) {}
    public function handle(string $path,string $method): void {
        $user=$this->auth->requireRole(['super_admin','store_manager','inventory_manager','content_manager','customer_support']);
        if ($method==='POST') Http::verifyCsrf();
        if ($path==='/admin') {
            $counts=[];
            foreach (['products','product_variations','orders','content','users'] as $table) {
                $sql=match($table) {
                    'products'=>"SELECT COUNT(*) FROM products WHERE status<>'archived'",
                    'product_variations'=>"SELECT COUNT(*) FROM product_variations v JOIN products p ON p.id=v.product_id WHERE p.status<>'archived'",
                    default=>"SELECT COUNT(*) FROM {$table}",
                };
                $counts[$table]=(int)$this->db->query($sql)->fetchColumn();
            }
            $report=(new AdminReports($this->db))->dashboard((string)($_GET['from']??''),(string)($_GET['to']??''));
            $dashboardProducts=$this->db->query("SELECT p.id,p.name,p.effective_price,p.stock_quantity,p.stock_status,m.path AS image_path FROM products p LEFT JOIN media m ON m.id=p.thumbnail_media_id WHERE p.status<>'archived' ORDER BY p.display_order,p.id DESC LIMIT 7")->fetchAll();
            $this->view('dashboard',['counts'=>$counts,'report'=>$report,'dashboardProducts'=>$dashboardProducts,'user'=>$user]);return;
        }
        if ($path==='/admin/legacy-comments') {
            $this->permit($user,['super_admin','store_manager','content_manager','customer_support']);
            $type=(string)($_GET['type']??'review');
            if (!in_array($type,['review','comment','order_note','trackback','all'],true)) $type='review';
            $page=max(1,min(1000,(int)($_GET['page']??1)));
            $where=$type==='all'?'':'WHERE comment_type=?';$params=$type==='all'?[]:[$type];
            $count=$this->db->prepare("SELECT COUNT(*) FROM legacy_comments {$where}");$count->execute($params);$total=(int)$count->fetchColumn();
            $offset=($page-1)*50;
            $q=$this->db->prepare("SELECT wp_comment_id,wp_post_id,comment_type,original_status,author_name,author_email,body,created_at FROM legacy_comments {$where} ORDER BY wp_comment_id DESC LIMIT 50 OFFSET {$offset}");$q->execute($params);
            $this->view('legacy-comments',['rows'=>$q->fetchAll(),'type'=>$type,'pageNumber'=>$page,'total'=>$total,'user'=>$user]);return;
        }
        if ($path==='/admin/products') {
            $this->permit($user,['super_admin','store_manager','inventory_manager']);
            $search=trim((string)($_GET['s']??''));
            $showArchived=($_GET['view']??'')==='archived';
            $q=$this->db->prepare("SELECT id,name,sku,effective_price,stock_quantity,stock_status,status FROM products WHERE status ".($showArchived?"='archived'":"<>'archived'")." AND (name LIKE ? OR slug LIKE ? OR sku LIKE ?) ORDER BY display_order,id LIMIT 250");
            $like='%'.$search.'%';$q->execute([$like,$like,$like]);
            $this->view('products',['products'=>$q->fetchAll(),'search'=>$search,'showArchived'=>$showArchived,'user'=>$user]);return;
        }
        if ($path==='/admin/products/new') {
            $this->permit($user,['super_admin','store_manager']);
            if ($method==='POST') {
                $id=(new ProductEditor($this->db))->create($_POST);
                $this->log($user,'product.create','product',(string)$id);Http::redirect('/admin/products/'.$id.'/');
            }
            $categories=$this->db->query("SELECT id,name FROM categories WHERE kind='product' ORDER BY name")->fetchAll();
            $tags=$this->db->query("SELECT id,name FROM categories WHERE kind='product_tag' ORDER BY name")->fetchAll();
            $media=$this->db->query('SELECT id,path,title FROM media ORDER BY id DESC LIMIT 300')->fetchAll();
            $this->view('product-new',['categories'=>$categories,'tags'=>$tags,'media'=>$media,'user'=>$user]);return;
        }
        if ($path==='/admin/categories') {
            $this->permit($user,['super_admin','store_manager']);
            if ($method==='POST') {
                $name=trim((string)($_POST['name']??''));$slug=trim((string)($_POST['slug']??''));
                if ($name==='' || mb_strlen($name)>190 || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$slug) || strlen($slug)>190) throw new RuntimeException('Invalid category.');
                try {$this->db->prepare("INSERT INTO categories (kind,slug,name) VALUES ('product',?,?)")->execute([$slug,$name]);}
                catch (\PDOException $e) {if ($e->getCode()==='23000') throw new RuntimeException('That category URL is already in use.');throw $e;}
                $this->log($user,'category.create','category',(string)$this->db->lastInsertId());Http::redirect('/admin/categories/');
            }
            $rows=$this->db->query("SELECT c.id,c.name,c.slug,COUNT(pc.product_id) AS products FROM categories c LEFT JOIN product_categories pc ON pc.category_id=c.id WHERE c.kind='product' GROUP BY c.id ORDER BY c.name")->fetchAll();
            $this->view('categories',['rows'=>$rows,'user'=>$user]);return;
        }
        if ($path==='/admin/tags') {
            $this->permit($user,['super_admin','store_manager']);
            if ($method==='POST') {
                $name=trim((string)($_POST['name']??''));$slug=trim((string)($_POST['slug']??''));
                if ($name==='' || mb_strlen($name)>190 || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$slug) || strlen($slug)>190) throw new RuntimeException('Invalid tag.');
                try {$this->db->prepare("INSERT INTO categories (kind,slug,name) VALUES ('product_tag',?,?)")->execute([$slug,$name]);}
                catch (\PDOException $e) {if ($e->getCode()==='23000') throw new RuntimeException('That tag is already in use.');throw $e;}
                $this->log($user,'tag.create','tag',(string)$this->db->lastInsertId());Http::redirect('/admin/tags/');
            }
            $rows=$this->db->query("SELECT c.id,c.name,c.slug,COUNT(pt.product_id) AS products FROM categories c LEFT JOIN product_tags pt ON pt.tag_id=c.id WHERE c.kind='product_tag' GROUP BY c.id ORDER BY c.name")->fetchAll();
            $this->view('tags',['rows'=>$rows,'user'=>$user]);return;
        }
        if (preg_match('~^/admin/tags/(\d+)$~',$path,$m)) {
            $this->permit($user,['super_admin','store_manager']);$id=(int)$m[1];
            if ($method==='POST') {
                $name=trim((string)($_POST['name']??''));if ($name==='' || mb_strlen($name)>190) throw new RuntimeException('Invalid tag name.');
                $q=$this->db->prepare("UPDATE categories SET name=? WHERE id=? AND kind='product_tag'");$q->execute([$name,$id]);
                $this->log($user,'tag.update','tag',(string)$id);Http::redirect('/admin/tags/'.$id.'/');
            }
            $q=$this->db->prepare("SELECT * FROM categories WHERE id=? AND kind='product_tag'");$q->execute([$id]);$tag=$q->fetch();if (!$tag) Http::abort(404,'Tag not found');
            $this->view('tag',['tag'=>$tag,'user'=>$user]);return;
        }
        if ($path==='/admin/settings/social') {
            $this->permit($user,['super_admin','content_manager']);
            $settings=new SiteSettings($this->db);
            if ($method==='POST') {$settings->saveSocial($_POST);$this->log($user,'settings.social','settings','social_links');Http::redirect('/admin/settings/social/');}
            $this->view('social-settings',['links'=>$settings->social(),'user'=>$user]);return;
        }
        if ($path==='/admin/settings/contact') {
            $this->permit($user,['super_admin','content_manager']);$settings=new SiteSettings($this->db);
            if ($method==='POST') {$settings->saveContact($_POST);$this->log($user,'settings.contact','settings','store_contact');Http::redirect('/admin/settings/contact/');}
            $this->view('contact-settings',['contact'=>$settings->contact(),'user'=>$user]);return;
        }
        if ($path==='/admin/settings/home') {
            $this->permit($user,['super_admin','content_manager']);$settings=new HomeSettings($this->db);
            if ($method==='POST') {$settings->save($_POST);$this->log($user,'settings.home','settings','home_slides');Http::redirect('/admin/settings/home/');}
            $media=$this->db->query("SELECT path,title FROM media WHERE mime_type LIKE 'image/%' ORDER BY id DESC LIMIT 500")->fetchAll();
            $this->view('home-settings',['slides'=>$settings->slides(),'media'=>$media,'user'=>$user]);return;
        }
        if (preg_match('~^/admin/categories/(\d+)/delete$~',$path,$m)) {
            $this->permit($user,['super_admin','store_manager']);
            if ($method!=='POST') Http::abort(405,'Method not allowed');
            $id=(int)$m[1];(new CategoryEditor($this->db))->delete($id);
            $this->log($user,'category.delete','category',(string)$id);$_SESSION['notice']='Category deleted. Its products remain in the store.';Http::redirect('/admin/categories/');
        }
        if (preg_match('~^/admin/categories/(\d+)$~',$path,$m)) {
            $this->permit($user,['super_admin','store_manager']);$id=(int)$m[1];
            if ($method==='POST') {
                $name=trim((string)($_POST['name']??''));if ($name==='' || mb_strlen($name)>190) throw new RuntimeException('Invalid category name.');
                $this->db->prepare("UPDATE categories SET name=? WHERE id=? AND kind='product'")->execute([$name,$id]);
                $this->log($user,'category.update','category',(string)$id);Http::redirect('/admin/categories/'.$id.'/');
            }
            $q=$this->db->prepare("SELECT * FROM categories WHERE id=? AND kind='product'");$q->execute([$id]);$category=$q->fetch();if (!$category) Http::abort(404,'Category not found');
            $this->view('category',['category'=>$category,'user'=>$user]);return;
        }
        if ($path==='/admin/media') {
            $this->permit($user,['super_admin','store_manager','content_manager']);
            if ($method==='POST') {
                $this->permit($user,['super_admin','store_manager','content_manager']);
                $library=new MediaLibrary($this->db);
                $action=(string)($_POST['action']??'update');
                if ($action==='upload') { $id=$library->upload($_FILES['image']??[],(string)($_POST['alt_text']??''),(string)($_POST['title']??''));$this->log($user,'media.upload','media',(string)$id); }
                elseif ($action==='replace') {$id=(int)($_POST['id']??0);$library->replace($id,$_FILES['replacement']??[],(string)($_POST['alt_text']??''),(string)($_POST['title']??''));$this->log($user,'media.replace','media',(string)$id);}
                elseif ($action==='delete') {$id=(int)($_POST['id']??0);$library->delete($id);$this->log($user,'media.delete','media',(string)$id);}
                elseif ($action==='update') { $id=(int)($_POST['id']??0);$library->update($id,(string)($_POST['alt_text']??''),(string)($_POST['title']??''));$this->log($user,'media.update','media',(string)$id); }
                else throw new RuntimeException('Invalid media action.');
                Http::redirect('/admin/media/');
            }
            $search=mb_substr(trim((string)($_GET['s']??'')),0,100);
            $q=$this->db->prepare('SELECT * FROM media WHERE title LIKE ? OR alt_text LIKE ? OR path LIKE ? ORDER BY id DESC LIMIT 100');$term='%'.$search.'%';$q->execute([$term,$term,$term]);
            $this->view('media',['rows'=>$q->fetchAll(),'search'=>$search,'user'=>$user]);return;
        }
        if ($path==='/admin/customers') {
            $this->permit($user,['super_admin','store_manager','customer_support']);
            $search=mb_substr(trim((string)($_GET['s']??'')),0,100);$term='%'.$search.'%';
            $q=$this->db->prepare("SELECT u.id,u.email,u.full_name,u.status,u.created_at,COUNT(o.id) AS order_count FROM users u LEFT JOIN orders o ON o.user_id=u.id WHERE u.role='customer' AND (u.email LIKE ? OR u.full_name LIKE ?) GROUP BY u.id ORDER BY u.id DESC LIMIT 100");
            $q->execute([$term,$term]);$this->view('customers',['rows'=>$q->fetchAll(),'search'=>$search,'user'=>$user]);return;
        }
        if (preg_match('~^/admin/customers/(\d+)$~',$path,$m)) {
            $this->permit($user,['super_admin','store_manager','customer_support']);$id=(int)$m[1];
            if ($method==='POST') {
                $this->permit($user,['super_admin','store_manager']);
                $status=(string)($_POST['status']??'');if (!in_array($status,['active','disabled'],true)) throw new RuntimeException('Invalid customer status.');
                $q=$this->db->prepare("UPDATE users SET status=?,updated_at=NOW() WHERE id=? AND role='customer'");$q->execute([$status,$id]);
                if ($q->rowCount()!==1) { $check=$this->db->prepare("SELECT id FROM users WHERE id=? AND role='customer' AND status=?");$check->execute([$id,$status]);if (!$check->fetchColumn()) throw new RuntimeException('Customer was not updated.'); }
                $this->log($user,'customer.status','customer',(string)$id);Http::redirect('/admin/customers/'.$id.'/');
            }
            $q=$this->db->prepare("SELECT id,email,full_name,status,created_at FROM users WHERE id=? AND role='customer'");$q->execute([$id]);$customer=$q->fetch();if (!$customer) Http::abort(404,'Customer not found');
            $q=$this->db->prepare('SELECT order_number,status,grand_total,created_at FROM orders WHERE user_id=? ORDER BY id DESC LIMIT 100');$q->execute([$id]);$orders=$q->fetchAll();
            $q=$this->db->prepare('SELECT * FROM customer_addresses WHERE user_id=? ORDER BY address_type');$q->execute([$id]);
            $this->view('customer',['customer'=>$customer,'orders'=>$orders,'addresses'=>$q->fetchAll(),'user'=>$user]);return;
        }
        if (preg_match('~^/admin/products/(\d+)/delete$~',$path,$m)) {
            $this->permit($user,['super_admin','store_manager']);
            if ($method!=='POST') Http::abort(405,'Method not allowed');
            $id=(int)$m[1];(new ProductEditor($this->db))->archive($id);
            $this->log($user,'product.delete','product',(string)$id);$_SESSION['notice']='Product deleted from the storefront and active carts.';Http::redirect('/admin/products/');
        }
        if (preg_match('~^/admin/products/(\d+)$~',$path,$m)) {
            $this->permit($user,['super_admin','store_manager','inventory_manager']);$id=(int)$m[1];
            if ($method==='POST') {
                $this->permit($user,['super_admin','store_manager']);
                (new ProductEditor($this->db))->update($id,$_POST,(int)$user['id']);
                $this->log($user,'product.update','product',(string)$id);Http::redirect('/admin/products/'.$id.'/');
            }
            $q=$this->db->prepare('SELECT * FROM products WHERE id=?');$q->execute([$id]);$product=$q->fetch();if (!$product) Http::abort(404,'Product not found');
            $q=$this->db->prepare('SELECT id,sku,attributes_json,effective_price,stock_quantity,stock_status FROM product_variations WHERE product_id=? ORDER BY sort_order,id');$q->execute([$id]);
            $variations=$q->fetchAll();$categories=$this->db->query("SELECT id,name FROM categories WHERE kind='product' ORDER BY name")->fetchAll();
            $q=$this->db->prepare('SELECT category_id FROM product_categories WHERE product_id=? ORDER BY category_id');$q->execute([$id]);$categoryIds=array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
            $q=$this->db->prepare('SELECT media_id FROM product_gallery WHERE product_id=? ORDER BY sort_order');$q->execute([$id]);$galleryIds=array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
            $q=$this->db->prepare('SELECT tag_id FROM product_tags WHERE product_id=?');$q->execute([$id]);$tagIds=array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
            $tags=$this->db->query("SELECT id,name FROM categories WHERE kind='product_tag' ORDER BY name")->fetchAll();
            $media=$this->db->query('SELECT id,path,title FROM media ORDER BY id DESC LIMIT 500')->fetchAll();
            $q=$this->db->prepare('SELECT sm.*,u.full_name AS actor_name,o.order_number FROM stock_movements sm LEFT JOIN users u ON u.id=sm.actor_user_id LEFT JOIN orders o ON o.id=sm.order_id WHERE sm.product_id=? ORDER BY sm.id DESC LIMIT 100');$q->execute([$id]);$movements=$q->fetchAll();
            $this->view('product',['product'=>$product,'variations'=>$variations,'categories'=>$categories,'categoryIds'=>$categoryIds,'galleryIds'=>$galleryIds,'tagIds'=>$tagIds,'tags'=>$tags,'media'=>$media,'movements'=>$movements,'user'=>$user]);return;
        }
        if (preg_match('~^/admin/products/(\d+)/variations/new$~',$path,$m)) {
            $this->permit($user,['super_admin','store_manager']);$productId=(int)$m[1];
            $q=$this->db->prepare("SELECT id,name,attributes_json FROM products WHERE id=? AND product_type='variable'");$q->execute([$productId]);$parent=$q->fetch();if (!$parent) Http::abort(404,'Variable product not found');
            if ($method==='POST') { $id=(new VariationEditor($this->db))->save($productId,null,$_POST,(int)$user['id']);$this->log($user,'variation.create','variation',(string)$id);Http::redirect('/admin/variations/'.$id.'/'); }
            $variation=['product_id'=>$productId,'product_name'=>$parent['name'],'attributes_json'=>'{}','regular_price'=>'','sale_price'=>'','stock_quantity'=>'','sku'=>'','image_media_id'=>null,'status'=>'published'];
            $definitions=json_decode($parent['attributes_json'],true)?:[];$media=$this->db->query('SELECT id,path,title FROM media ORDER BY id DESC LIMIT 500')->fetchAll();
            $this->view('variation-new',['variation'=>$variation,'definitions'=>$definitions,'media'=>$media,'user'=>$user]);return;
        }
        if (preg_match('~^/admin/variations/(\d+)$~',$path,$m)) {
            $this->permit($user,['super_admin','store_manager','inventory_manager']);$id=(int)$m[1];
            $q=$this->db->prepare('SELECT v.*,p.name AS product_name,p.attributes_json AS parent_attributes_json FROM product_variations v JOIN products p ON p.id=v.product_id WHERE v.id=?');$q->execute([$id]);$variation=$q->fetch();if (!$variation) Http::abort(404,'Variation not found');
            if ($method==='POST') {
                $this->permit($user,['super_admin','store_manager']);
                (new VariationEditor($this->db))->save((int)$variation['product_id'],$id,$_POST,(int)$user['id']);
                $this->log($user,'variation.update','variation',(string)$id);Http::redirect('/admin/variations/'.$id.'/');
            }
            $definitions=json_decode($variation['parent_attributes_json'],true)?:[];$media=$this->db->query('SELECT id,path,title FROM media ORDER BY id DESC LIMIT 500')->fetchAll();
            $this->view('variation',['variation'=>$variation,'definitions'=>$definitions,'media'=>$media,'user'=>$user]);return;
        }
        if ($path==='/admin/content') {
            $this->permit($user,['super_admin','content_manager']);
            $rows=$this->db->query("SELECT id,kind,title,slug,status FROM content ORDER BY kind,title")->fetchAll();
            $this->view('content-list',['rows'=>$rows,'user'=>$user]);return;
        }
        if ($path==='/admin/content/new') {
            $this->permit($user,['super_admin','content_manager']);
            if ($method==='POST') {
                $title=trim((string)($_POST['title']??''));$slug=trim((string)($_POST['slug']??''));$kind=(string)($_POST['kind']??'');$body=(string)($_POST['body_html']??'');$status=(string)($_POST['status']??'draft');
                if ($title==='' || mb_strlen($title)>500 || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$slug) || strlen($slug)>190 || !in_array($kind,['page','post'],true) || !in_array($status,['draft','published'],true) || strlen($body)>2_000_000) throw new RuntimeException('Invalid content values.');
                $reserved=['admin','account','api','assets','blog','cart','checkout','contact','contact-us','media','my-account','order-received','payment','product','product-category','reviews','shop-2','store','wishlist'];
                if (in_array($slug,$reserved,true)) throw new RuntimeException('That URL is reserved.');
                $q=$this->db->prepare('SELECT 1 FROM content WHERE slug=?');$q->execute([$slug]);if ($q->fetchColumn()) throw new RuntimeException('That URL is already in use.');
                $q=$this->db->prepare('INSERT INTO content (kind,slug,title,body_html,status,published_at,updated_at) VALUES (?,?,?,?,?,?,NOW())');
                $q->execute([$kind,$slug,$title,$body,$status,$status==='published'?date('Y-m-d H:i:s'):null]);$id=(int)$this->db->lastInsertId();
                $this->log($user,'content.create','content',(string)$id);Http::redirect('/admin/content/'.$id.'/');
            }
            $this->view('content-new',['user'=>$user]);return;
        }
        if (preg_match('~^/admin/content/(\d+)$~',$path,$m)) {
            $this->permit($user,['super_admin','content_manager']);$id=(int)$m[1];
            $q=$this->db->prepare('SELECT * FROM content WHERE id=?');$q->execute([$id]);$row=$q->fetch();if (!$row) Http::abort(404,'Content not found');
            if ($method==='POST') {
                $title=trim((string)($_POST['title']??''));$body=(string)($_POST['body_html']??'');
                $metaTitle=trim((string)($_POST['meta_title']??''));$metaDescription=trim((string)($_POST['meta_description']??''));$status=(string)($_POST['status']??'draft');
                if ($title==='' || mb_strlen($title)>500 || strlen($body)>2_000_000 || mb_strlen($metaTitle)>500 || mb_strlen($metaDescription)>1000 || !in_array($status,['draft','published'],true)) throw new RuntimeException('Invalid content values.');
                $structured=$row['structured_json'];
                if (isset($_POST['sections']) && is_array($_POST['sections'])) $structured=StructuredContentEditor::apply($structured,$_POST['sections']);
                $this->db->prepare('UPDATE content SET title=?,body_html=?,structured_json=?,meta_title=?,meta_description=?,status=?,updated_at=NOW(),published_at=IF(?=\'published\' AND published_at IS NULL,NOW(),published_at) WHERE id=?')->execute([$title,$body,$structured,$metaTitle?:null,$metaDescription?:null,$status,$status,$id]);
                $this->log($user,'content.update','content',(string)$id);Http::redirect('/admin/content/'.$id.'/');
            }
            $media=$this->db->query('SELECT path,title FROM media ORDER BY id DESC LIMIT 1000')->fetchAll();
            $this->view('content',['row'=>$row,'structuredFields'=>StructuredContentEditor::fields($row['structured_json']),'media'=>$media,'user'=>$user]);return;
        }
        if ($path==='/admin/orders') {
            $this->permit($user,['super_admin','store_manager','customer_support']);
            $search=mb_substr(trim((string)($_GET['s']??'')),0,100);$status=(string)($_GET['status']??'');
            $allowedStatuses=['','pending_payment','processing','on_hold','completed','cancelled','failed','refunded'];
            if (!in_array($status,$allowedStatuses,true)) throw new RuntimeException('Invalid order status filter.');
            $sql='SELECT id,order_number,status,customer_email,grand_total,created_at FROM orders WHERE (order_number LIKE ? OR customer_email LIKE ?)';$params=['%'.$search.'%','%'.$search.'%'];
            if ($status!=='') {$sql.=' AND status=?';$params[]=$status;}
            $sql.=' ORDER BY id DESC LIMIT 100';$q=$this->db->prepare($sql);$q->execute($params);
            $this->view('orders',['orders'=>$q->fetchAll(),'search'=>$search,'filterStatus'=>$status,'user'=>$user]);return;
        }
        if ($path==='/admin/reviews') {
            $this->permit($user,['super_admin','store_manager','customer_support']);
            if ($method==='POST') {
                $this->permit($user,['super_admin','store_manager']);
                $id=(int)($_POST['id']??0);$status=(string)($_POST['status']??'');
                if ($id<1 || !in_array($status,['approved','rejected'],true)) throw new RuntimeException('Invalid review decision.');
                $q=$this->db->prepare("UPDATE product_reviews SET status=?,reviewed_at=NOW(),reviewed_by=? WHERE id=? AND status='pending'");
                $q->execute([$status,$user['id'],$id]);
                if ($q->rowCount()!==1) throw new RuntimeException('Review is no longer pending.');
                $this->log($user,'review.'.$status,'review',(string)$id);Http::redirect('/admin/reviews/');
            }
            $rows=$this->db->query("SELECT r.*,p.name AS product_name FROM product_reviews r JOIN products p ON p.id=r.product_id ORDER BY CASE WHEN r.status='pending' THEN 0 ELSE 1 END,r.id DESC LIMIT 100")->fetchAll();
            $this->view('reviews',['rows'=>$rows,'user'=>$user]);return;
        }
        if ($path==='/admin/comments') {
            $this->permit($user,['super_admin','content_manager','customer_support']);
            if ($method==='POST') {
                $this->permit($user,['super_admin','content_manager']);
                $id=(int)($_POST['id']??0);$status=(string)($_POST['status']??'');
                if ($id<1 || !in_array($status,['approved','rejected'],true)) throw new RuntimeException('Invalid comment decision.');
                $q=$this->db->prepare("UPDATE post_comments SET status=?,reviewed_at=NOW(),reviewed_by=? WHERE id=? AND status='pending'");
                $q->execute([$status,$user['id'],$id]);
                if ($q->rowCount()!==1) throw new RuntimeException('Comment is no longer pending.');
                $this->log($user,'comment.'.$status,'post_comment',(string)$id);Http::redirect('/admin/comments/');
            }
            $rows=$this->db->query("SELECT pc.*,c.title AS post_title,c.slug AS post_slug FROM post_comments pc JOIN content c ON c.id=pc.content_id ORDER BY CASE WHEN pc.status='pending' THEN 0 ELSE 1 END,pc.id DESC LIMIT 100")->fetchAll();
            $this->view('comments',['rows'=>$rows,'user'=>$user]);return;
        }
        if ($path==='/admin/coupons') {
            $this->permit($user,['super_admin','store_manager']);
            if ($method==='POST') {
                $data=$this->couponInput($_POST);
                $q=$this->db->prepare('INSERT INTO coupons (code,kind,amount,minimum_spend,maximum_spend,usage_limit,expires_at,status,product_ids_json,category_ids_json) VALUES (?,?,?,?,?,?,?,?,?,?)');
                $q->execute(array_values($data));$id=(int)$this->db->lastInsertId();
                $this->log($user,'coupon.create','coupon',(string)$id);Http::redirect('/admin/coupons/'.$id.'/');
            }
            $rows=$this->db->query('SELECT * FROM coupons ORDER BY id DESC')->fetchAll();
            $this->view('coupons',['rows'=>$rows,'user'=>$user]);return;
        }
        if (preg_match('~^/admin/coupons/(\d+)$~',$path,$m)) {
            $this->permit($user,['super_admin','store_manager']);$id=(int)$m[1];
            if ($method==='POST') {
                $data=$this->couponInput($_POST);
                $q=$this->db->prepare('SELECT usage_count,reserved_count FROM coupons WHERE id=?');$q->execute([$id]);$current=$q->fetch();
                if (!$current) Http::abort(404,'Coupon not found');
                if ($data['usage_limit']!==null && (int)$data['usage_limit']<(int)$current['usage_count']+(int)$current['reserved_count']) throw new RuntimeException('Usage limit cannot be below existing use and reservations.');
                $q=$this->db->prepare('UPDATE coupons SET code=?,kind=?,amount=?,minimum_spend=?,maximum_spend=?,usage_limit=?,expires_at=?,status=?,product_ids_json=?,category_ids_json=? WHERE id=?');
                $q->execute([...array_values($data),$id]);$this->log($user,'coupon.update','coupon',(string)$id);Http::redirect('/admin/coupons/'.$id.'/');
            }
            $q=$this->db->prepare('SELECT * FROM coupons WHERE id=?');$q->execute([$id]);$coupon=$q->fetch();if (!$coupon) Http::abort(404,'Coupon not found');
            $this->view('coupon',['coupon'=>$coupon,'user'=>$user]);return;
        }
        if (preg_match('~^/admin/orders/(\d+)$~',$path,$m)) {
            $this->permit($user,['super_admin','store_manager','customer_support']);$id=(int)$m[1];
            if ($method==='POST') {
                if (($_POST['action']??'')==='note') {
                    $body=trim((string)($_POST['body']??''));if ($body==='' || mb_strlen($body)>5000) throw new RuntimeException('Enter an internal note under 5,000 characters.');
                    $q=$this->db->prepare('INSERT INTO order_notes (order_id,actor_user_id,body) VALUES (?,?,?)');$q->execute([$id,$user['id'],$body]);
                    $this->log($user,'order.note','order',(string)$id);Http::redirect('/admin/orders/'.$id.'/');
                }
                if (($_POST['action']??'')==='refund') {
                    $this->permit($user,['super_admin','store_manager']);
                    if ((string)\env_value('PAYSTACK_SECRET_KEY','')==='') throw new RuntimeException('Refunds require configured Paystack credentials.');
                    $amount=trim((string)($_POST['amount']??''));$reason=trim((string)($_POST['reason']??''));
                    if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D',$amount)) throw new RuntimeException('Enter a valid refund amount.');
                    $cents=(int)round((float)$amount*100);
                    $refundId=(new Refunds($this->db,new Paystack()))->initiate($id,$cents,$reason,!empty($_POST['restore_stock']),(int)$user['id']);
                    $this->log($user,'refund.initiate','refund',(string)$refundId);Http::redirect('/admin/orders/'.$id.'/');
                }
                $this->permit($user,['super_admin','store_manager']);$new=(string)($_POST['status']??'');
                $allowed=['processing'=>['on_hold','completed'],'on_hold'=>['processing','completed']];
                $this->db->beginTransaction();
                try {
                    $q=$this->db->prepare('SELECT status FROM orders WHERE id=? FOR UPDATE');$q->execute([$id]);$old=$q->fetchColumn();
                    if (!$old || !in_array($new,$allowed[$old]??[],true)) throw new RuntimeException('This order status change is not allowed.');
                    $this->db->prepare('UPDATE orders SET status=? WHERE id=?')->execute([$new,$id]);
                    $this->db->prepare('INSERT INTO order_status_history (order_id,old_status,new_status,actor_user_id) VALUES (?,?,?,?)')->execute([$id,$old,$new,$user['id']]);
                    $this->log($user,'order.status','order',(string)$id);$this->db->commit();
                } catch (\Throwable $e) {$this->db->rollBack();throw $e;}
                Http::redirect('/admin/orders/'.$id.'/');
            }
            $q=$this->db->prepare('SELECT * FROM orders WHERE id=?');$q->execute([$id]);$order=$q->fetch();if (!$order) Http::abort(404,'Order not found');
            $q=$this->db->prepare('SELECT * FROM order_items WHERE order_id=?');$q->execute([$id]);
            $items=$q->fetchAll();$q=$this->db->prepare('SELECT provider,status,reference,amount,verified_at FROM payments WHERE order_id=? ORDER BY id DESC LIMIT 1');$q->execute([$id]);$payment=$q->fetch();
            $q=$this->db->prepare('SELECT reference,amount,status,reason,created_at FROM refunds WHERE order_id=? ORDER BY id DESC');$q->execute([$id]);$refunds=$q->fetchAll();
            $q=$this->db->prepare('SELECT old_status,new_status,note,created_at FROM order_status_history WHERE order_id=? ORDER BY id DESC');$q->execute([$id]);$history=$q->fetchAll();
            $q=$this->db->prepare('SELECT n.body,n.created_at,u.full_name AS author FROM order_notes n JOIN users u ON u.id=n.actor_user_id WHERE n.order_id=? ORDER BY n.id DESC');$q->execute([$id]);$notes=$q->fetchAll();
            $q=$this->db->prepare('SELECT * FROM legacy_order_refs WHERE order_id=?');$q->execute([$id]);$legacyReference=$q->fetch();
            $this->view('order',['order'=>$order,'items'=>$items,'payment'=>$payment,'refunds'=>$refunds,'history'=>$history,'notes'=>$notes,'legacyReference'=>$legacyReference,'user'=>$user]);return;
        }
        if ($path==='/admin/shipping') {
            $this->permit($user,['super_admin','store_manager']);
            if ($method==='POST') {
                $id=(int)($_POST['id']??0);$cost=trim((string)($_POST['cost']??''));$zone=trim((string)($_POST['zone_name']??''));$title=trim((string)($_POST['title']??''));
                $methodCode=(string)($_POST['method_code']??'');$codes=array_values(array_unique(array_filter(array_map('trim',preg_split('/[\s,]+/',strtoupper((string)($_POST['country_codes']??'')))?:[]))));
                if ($id<1 || $zone==='' || mb_strlen($zone)>190 || $title==='' || mb_strlen($title)>190 || !in_array($methodCode,['free_shipping','flat_rate'],true) || !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D',$cost) || !$codes || (in_array('*',$codes,true) && count($codes)!==1)) throw new RuntimeException('Invalid shipping method.');
                foreach ($codes as $code) if ($code!=='*' && !Countries::valid($code)) throw new RuntimeException('Use valid two-letter country codes or * for other countries.');
                if ($methodCode==='free_shipping' && (float)$cost!==0.0) throw new RuntimeException('Free shipping must cost zero.');
                $q=$this->db->prepare('UPDATE shipping_methods SET zone_name=?,country_codes_json=?,method_code=?,title=?,cost=?,enabled=? WHERE id=?');
                $q->execute([$zone,json_encode($codes,JSON_THROW_ON_ERROR),$methodCode,$title,$cost,!empty($_POST['enabled'])?1:0,$id]);
                if ($q->rowCount()===0) {$check=$this->db->prepare('SELECT id FROM shipping_methods WHERE id=?');$check->execute([$id]);if (!$check->fetchColumn()) throw new RuntimeException('Shipping method not found.');}
                $this->log($user,'shipping.update','shipping',(string)$id);Http::redirect('/admin/shipping/');
            }
            $methods=$this->db->query('SELECT * FROM shipping_methods ORDER BY id')->fetchAll();
            $this->view('shipping',['methods'=>$methods,'user'=>$user]);return;
        }
        Http::abort(404,'Admin page not found');
    }
    private function permit(array $user,array $roles): void { if (!in_array($user['role'],$roles,true)) Http::abort(403,'Access denied'); }
    private function couponInput(array $input): array {
        $code=strtoupper(trim((string)($input['code']??'')));$kind=(string)($input['kind']??'');$amount=(string)($input['amount']??'');
        $minimum=trim((string)($input['minimum_spend']??''));$maximum=trim((string)($input['maximum_spend']??''));
        $limit=trim((string)($input['usage_limit']??''));$expires=trim((string)($input['expires_at']??''));$status=(string)($input['status']??'active');
        $money='/^\d{1,8}(?:\.\d{1,2})?$/';
        if (!preg_match('/^[A-Z0-9_-]{2,100}$/',$code) || !in_array($kind,['fixed_cart','percent'],true) || !preg_match($money,$amount) || (float)$amount<=0 || ($kind==='percent' && (float)$amount>100) || ($minimum!=='' && !preg_match($money,$minimum)) || ($maximum!=='' && !preg_match($money,$maximum)) || ($limit!=='' && (!ctype_digit($limit) || (int)$limit<1)) || !in_array($status,['active','disabled'],true)) throw new RuntimeException('Invalid coupon values.');
        if ($minimum!=='' && $maximum!=='' && (float)$minimum>(float)$maximum) throw new RuntimeException('Coupon spend range is invalid.');
        $expiry=null;
        if ($expires!=='') {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/',$expires)) throw new RuntimeException('Invalid coupon expiry.');
            $expiry=str_replace('T',' ',$expires).':00';
            if (strtotime($expiry)===false) throw new RuntimeException('Invalid coupon expiry.');
        }
        $scopes=[];
        foreach (['product_ids','category_ids'] as $field) {
            $raw=trim((string)($input[$field]??''));
            if ($raw!=='' && !preg_match('/^\d+(?:[\s,]+\d+)*$/D',$raw)) throw new RuntimeException('Enter comma-separated numeric product and category IDs.');
            $ids=$raw===''?[]:array_values(array_unique(array_map('intval',preg_split('/[\s,]+/',$raw))));
            if (count($ids)>100 || in_array(0,$ids,true)) throw new RuntimeException('Invalid coupon product or category ID.');
            if ($ids) {
                $table=$field==='product_ids'?'products':'categories';$marks=implode(',',array_fill(0,count($ids),'?'));
                $q=$this->db->prepare("SELECT COUNT(*) FROM {$table} WHERE id IN ({$marks})");$q->execute($ids);
                if ((int)$q->fetchColumn()!==count($ids)) throw new RuntimeException('Coupon refers to an unknown product or category.');
            }
            $scopes[$field.'_json']=$ids?json_encode($ids,JSON_THROW_ON_ERROR):null;
        }
        return ['code'=>$code,'kind'=>$kind,'amount'=>$amount,'minimum_spend'=>$minimum===''?null:$minimum,'maximum_spend'=>$maximum===''?null:$maximum,'usage_limit'=>$limit===''?null:(int)$limit,'expires_at'=>$expiry,'status'=>$status,...$scopes];
    }
    private function log(array $user,string $action,string $type,string $id): void {
        $this->db->prepare('INSERT INTO audit_log (actor_user_id,action,entity_type,entity_id) VALUES (?,?,?,?)')->execute([$user['id'],$action,$type,$id]);
    }
    private function view(string $page,array $data): void {
        extract($data,EXTR_SKIP);require dirname(__DIR__).'/resources/views/admin.php';
    }
}
