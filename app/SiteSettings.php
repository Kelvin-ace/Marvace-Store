<?php
declare(strict_types=1);
namespace Edaps;

use PDO;
use RuntimeException;

final class SiteSettings {
    private const SOCIAL=['instagram','tiktok','facebook','youtube','x','pinterest'];
    public function __construct(private PDO $db) {}
    public function social(): array {
        $q=$this->db->prepare("SELECT value_json FROM settings WHERE key_name='social_links'");$q->execute();
        $stored=json_decode((string)($q->fetchColumn()?:''),true);
        $links=[];foreach (self::SOCIAL as $name) $links[$name]=is_string($stored[$name]??null)?$stored[$name]:'#';
        return $links;
    }
    public function saveSocial(array $input): void {
        $links=[];
        foreach (self::SOCIAL as $name) {
            $url=trim((string)($input[$name]??''));
            if ($url==='' || $url==='#') {$links[$name]='#';continue;}
            if (strlen($url)>500 || !filter_var($url,FILTER_VALIDATE_URL) || parse_url($url,PHP_URL_SCHEME)!=='https' || !parse_url($url,PHP_URL_HOST) || parse_url($url,PHP_URL_USER)!==null || parse_url($url,PHP_URL_PASS)!==null) throw new RuntimeException('Social links must be HTTPS URLs or blank placeholders.');
            $links[$name]=$url;
        }
        $q=$this->db->prepare("INSERT INTO settings (key_name,value_json) VALUES ('social_links',?) ON DUPLICATE KEY UPDATE value_json=VALUES(value_json)");
        $q->execute([json_encode($links,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)]);
    }
    public function contact(): array {
        $defaults=['store_name'=>'MarvAce Store','address'=>"50 Buitenkant Street\nCape Town, Western\nCape. SA 8000",'email'=>'info@marvace.store','phone'=>'+27-67-686-0279'];
        $q=$this->db->prepare("SELECT value_json FROM settings WHERE key_name='store_contact'");$q->execute();$stored=json_decode((string)($q->fetchColumn()?:''),true);
        return array_replace($defaults,is_array($stored)?array_intersect_key($stored,$defaults):[]);
    }
    public function saveContact(array $input): void {
        $name=trim((string)($input['store_name']??''));$address=trim((string)($input['address']??''));$email=mb_strtolower(trim((string)($input['email']??'')));$phone=trim((string)($input['phone']??''));
        if ($name==='' || mb_strlen($name)>190 || $address==='' || mb_strlen($address)>500 || !filter_var($email,FILTER_VALIDATE_EMAIL) || !preg_match('/^[+0-9() .-]{7,40}$/D',$phone)) throw new RuntimeException('Invalid store contact details.');
        $value=['store_name'=>$name,'address'=>$address,'email'=>$email,'phone'=>$phone];
        $q=$this->db->prepare("INSERT INTO settings (key_name,value_json) VALUES ('store_contact',?) ON DUPLICATE KEY UPDATE value_json=VALUES(value_json)");
        $q->execute([json_encode($value,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
    }
}
