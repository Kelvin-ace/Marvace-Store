<?php
declare(strict_types=1);
namespace Edaps;

use PDO;
use RuntimeException;

final class HomeSettings {
    public function __construct(private PDO $db) {}
    public function slides(): array {
        $defaults=[
            ['eyebrow'=>'New arrivals','title'=>'New · Collection','description'=>'Elevate your wardrobe with our exclusive collection','image'=>'/media/marvace/city-sm.webp','desktop_image'=>'/media/marvace/city.webp','link'=>'/new-arrivals/'],
            ['eyebrow'=>'The jacket edit','title'=>'Crimson Reign','description'=>'A statement red layer built to lead the look.','image'=>'/media/campaign/hero-crimson-varsity.png','desktop_image'=>'/media/campaign/hero-crimson-varsity.png','link'=>'/product/crimson-reign-varsity-jacket/'],
            ['eyebrow'=>'The outerwear edit','title'=>'Midnight Armor','description'=>'Glossy black outerwear with a commanding silhouette.','image'=>'/media/campaign/hero-midnight-puffer.png','desktop_image'=>'/media/campaign/hero-midnight-puffer.png','link'=>'/product/midnight-armor-puffer-jacket/'],
            ['eyebrow'=>'The hoodie edit','title'=>'Shadow Motion','description'=>'Street art energy in an easy black hoodie.','image'=>'/media/campaign/hero-shadow-hoodie.png','desktop_image'=>'/media/campaign/hero-shadow-hoodie.png','link'=>'/product/shadow-motion-graphic-hoodie/'],
            ['eyebrow'=>'The essentials edit','title'=>'Ivory Standard','description'=>'A clean white polo made for an effortless finish.','image'=>'/media/campaign/hero-ivory-polo.png','desktop_image'=>'/media/campaign/hero-ivory-polo.png','link'=>'/product/ivory-standard-polo/'],
            ['eyebrow'=>'The graphic edit','title'=>'Graffiti Spirit','description'=>'Make the artwork the center of your everyday fit.','image'=>'/media/campaign/hero-graffiti-tee.png','desktop_image'=>'/media/campaign/hero-graffiti-tee.png','link'=>'/product/graffiti-spirit-tee/'],
        ];
        $q=$this->db->prepare("SELECT value_json FROM settings WHERE key_name='home_slides'");$q->execute();$stored=json_decode((string)($q->fetchColumn()?:''),true);
        if (!is_array($stored) || count($stored)!==count($defaults)) return $defaults;
        foreach ($stored as $i=>$slide) if (!is_array($slide)) return $defaults;else $defaults[$i]=array_replace($defaults[$i],array_intersect_key($slide,$defaults[$i]));
        if (in_array($defaults[0]['eyebrow'],['New trens','Custom streetwear'],true)) $defaults[0]['eyebrow']='The streetwear edit';
        if (in_array($defaults[0]['description'],['Exclusive Street Designs For All Seasons Trends.','Shop ready-to-wear collections or ask us about a custom design.'],true)) $defaults[0]['description']='Discover the latest MarvAce Store looks, made to stand out every day.';
        if ($defaults[0]['image']==='/media/wordpress/2025/02/high-res-image-7.png') $defaults[0]['image']='/media/campaign/streetwear-rack.png';
        if ($defaults[0]['desktop_image']==='/media/wordpress/2025/02/high-res-image-1.png') $defaults[0]['desktop_image']='/media/campaign/streetwear-rack.png';
        return $defaults;
    }
    public function save(array $input): void {
        $posted=$input['slides']??null;if (!is_array($posted) || count($posted)!==6) throw new RuntimeException('All six hero panels are required.');
        $slides=[];
        foreach (array_values($posted) as $slide) {
            if (!is_array($slide)) throw new RuntimeException('Invalid hero panel.');
            $values=[];
            foreach (['eyebrow'=>100,'title'=>190,'description'=>1000] as $name=>$limit) {
                $value=trim((string)($slide[$name]??''));if (mb_strlen($value)>$limit || ($name==='title' && $value==='')) throw new RuntimeException('Invalid hero text.');$values[$name]=$value;
            }
            foreach (['image','desktop_image'] as $name) {
                $path=trim((string)($slide[$name]??''));
                if (!preg_match('~^/media/(?:wordpress|uploads|campaign|marvace)/[A-Za-z0-9/_ .-]+\.(?:jpe?g|png|webp|gif|avif)$~iD',$path) || str_contains($path,'..') || !is_file(dirname(__DIR__).'/public'.$path)) throw new RuntimeException('Choose an existing local hero image.');
                $values[$name]=$path;
            }
            $link=trim((string)($slide['link']??''));if (!preg_match('~^/(?!/)[a-zA-Z0-9/_-]{1,250}$~D',$link)) throw new RuntimeException('Hero links must be local site paths.');$values['link']=$link;
            $slides[]=$values;
        }
        $q=$this->db->prepare("INSERT INTO settings (key_name,value_json) VALUES ('home_slides',?) ON DUPLICATE KEY UPDATE value_json=VALUES(value_json)");
        $q->execute([json_encode($slides,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
    }
}
