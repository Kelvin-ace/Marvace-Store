<?php
declare(strict_types=1);
namespace Edaps;

use PDO;

final class Seo {
    public static function baseUrl(): string { return rtrim((string)\env_value('APP_URL','http://127.0.0.1:8086'),'/'); }
    public static function canonical(): string {
        $path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)?:'/';
        return self::baseUrl().'/'.trim($path,'/').($path==='/'?'':'/');
    }
    public static function json(mixed $data): string {
        return json_encode($data,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR);
    }
    public static function organizationSchema(): array {
        return ['@context'=>'https://schema.org','@type'=>'Organization','name'=>'MarvAce Store','url'=>self::baseUrl().'/','logo'=>self::baseUrl().'/media/marvace/logo.png','email'=>'info@marvace.store','telephone'=>'+27676860279','address'=>['@type'=>'PostalAddress','streetAddress'=>'50 Buitenkant Street','addressLocality'=>'Cape Town','addressRegion'=>'Western Cape','postalCode'=>'8000','addressCountry'=>'ZA']];
    }
    public static function breadcrumbSchema(array $product,array $categories=[]): array {
        $items=[['@type'=>'ListItem','position'=>1,'name'=>'Home','item'=>self::baseUrl().'/'],['@type'=>'ListItem','position'=>2,'name'=>'Store','item'=>self::baseUrl().'/shop-2/']];
        if ($categories) $items[]=['@type'=>'ListItem','position'=>3,'name'=>$categories[0]['name'],'item'=>self::baseUrl().'/product-category/'.$categories[0]['slug'].'/'];
        $items[]=['@type'=>'ListItem','position'=>count($items)+1,'name'=>$product['name'],'item'=>self::baseUrl().'/product/'.$product['slug'].'/'];
        return ['@context'=>'https://schema.org','@type'=>'BreadcrumbList','itemListElement'=>$items];
    }
    public static function sitemap(PDO $db): string {
        $urls=[self::baseUrl().'/'];
        foreach (['/shop-2/','/blog/','/contact-us/'] as $path) $urls[]=self::baseUrl().$path;
        foreach ($db->query("SELECT kind,slug FROM content WHERE status='published' AND kind IN ('page','post')") as $row) $urls[]=self::baseUrl().'/'.rawurlencode($row['slug']).'/';
        foreach ($db->query("SELECT slug FROM products WHERE status='published'") as $row) $urls[]=self::baseUrl().'/product/'.rawurlencode($row['slug']).'/';
        foreach ($db->query("SELECT slug FROM categories WHERE kind='product'") as $row) $urls[]=self::baseUrl().'/product-category/'.rawurlencode($row['slug']).'/';
        $xml="<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
        foreach (array_unique($urls) as $url) $xml.='  <url><loc>'.htmlspecialchars($url,ENT_XML1|ENT_QUOTES,'UTF-8')."</loc></url>\n";
        return $xml."</urlset>\n";
    }
    public static function productSchema(array $product): array {
        $data=['@context'=>'https://schema.org','@type'=>'Product','name'=>$product['name'],'url'=>self::baseUrl().'/product/'.$product['slug'].'/'];
        if (!empty($product['image_path'])) $data['image']=self::baseUrl().$product['image_path'];
        $description=trim(strip_tags((string)($product['short_description']?:$product['description_html'])));
        if ($description!=='') $data['description']=mb_substr($description,0,500);
        if (!empty($product['sku'])) $data['sku']=$product['sku'];
        if ($product['effective_price']!==null) $data['offers']=['@type'=>'Offer','priceCurrency'=>'ZAR','price'=>number_format((float)$product['effective_price'],2,'.',''),'availability'=>$product['stock_status']==='instock'?'https://schema.org/InStock':'https://schema.org/OutOfStock','url'=>$data['url']];
        return $data;
    }
}
