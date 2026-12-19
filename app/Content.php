<?php
declare(strict_types=1);
namespace Edaps;

final class Content {
    public static function structured(?string $json): string {
        $nodes=json_decode((string)$json,true);
        if (!is_array($nodes)) return '';
        $h1Seen=false;
        return self::nodes($nodes,$h1Seen);
    }
    private static function nodes(array $nodes,bool &$h1Seen): string {
        $out='';
        foreach ($nodes as $node) {
            if (!is_array($node)) continue;
            $type=(string)($node['elType']??'');$settings=$node['settings']??[];
            if ($type==='section' || $type==='container') {
                $out.='<section class="legacy-section">'.self::nodes($node['elements']??[],$h1Seen).'</section>';
            } elseif ($type==='column') {
                $out.='<div class="legacy-column">'.self::nodes($node['elements']??[],$h1Seen).'</div>';
            } elseif ($type==='widget') {
                $widget=(string)($node['widgetType']??'');
                if ($widget==='heading') {
                    $tag=strtolower((string)($settings['header_size']??'h2'));
                    if (!in_array($tag,['h1','h2','h3','h4'],true)) $tag='h2';
                    if ($tag==='h1') { if ($h1Seen) $tag='h2'; else $h1Seen=true; }
                    $out.='<'.$tag.'>'.\e(strip_tags((string)($settings['title']??''))).'</'.$tag.'>';
                } elseif ($widget==='text-editor') {
                    $out.='<div class="legacy-text">'.self::safeHtml((string)($settings['editor']??'')).'</div>';
                } elseif ($widget==='image') {
                    $image=$settings['image']??[];$src=self::assetUrl((string)($image['url']??''));
                    if ($src) $out.='<img class="legacy-image" loading="lazy" src="'.\e($src).'" alt="'.\e((string)($image['alt']??'')).'">';
                } elseif ($widget==='button') {
                    $href=self::pageUrl((string)($settings['link']['url']??''));
                    if ($href) $out.='<a class="legacy-button" href="'.\e($href).'">'.\e((string)($settings['text']??'')).'</a>';
                } elseif ($widget==='divider') { $out.='<hr>'; }
                elseif ($widget==='video') {
                    $src=self::assetUrl((string)($settings['hosted_url']['url']??''));
                    if ($src) $out.='<video class="legacy-video" src="'.\e($src).'" controls playsinline></video>';
                }
            }
        }
        return $out;
    }
    private static function assetUrl(string $source): ?string {
        if (str_ends_with($source,'/2023/12/E-Daps-De.png')) return '/media/marvace/logo.png';
        if (str_ends_with($source,'/2019/07/signature.svg')) return null;
        if (preg_match('~^/media/(?:wordpress|uploads)/[A-Za-z0-9_./-]+$~D',$source) && !str_contains($source,'..') && is_file(dirname(__DIR__).'/public'.$source)) return $source;
        if (preg_match('~^https://(?:edaps|marvace)\.store/wp-content/uploads/(.+)$~i',$source,$m)) return '/media/wordpress/'.$m[1];
        return null;
    }
    private static function pageUrl(string $source): ?string {
        if (str_starts_with($source,'/') && !str_starts_with($source,'//')) return $source;
        if (preg_match('~^https://(?:edaps|marvace)\.store(/[^?#]*)~i',$source,$m)) return $m[1];
        if (preg_match('~^https://[^\s]+$~i',$source)) return $source;
        return null;
    }
    public static function safeHtml(?string $html): string {
        if (!$html) return '';
        $doc=new \DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><div id="content-root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        $root=$doc->getElementById('content-root'); if (!$root) return '';
        $allowed=['p','br','strong','b','em','i','u','ul','ol','li','h1','h2','h3','h4','h5','h6','blockquote','a','img','figure','figcaption','table','thead','tbody','tr','th','td','hr','div','span','details','summary'];
        $walk=function (\DOMNode $node) use (&$walk,$allowed,$doc): void {
            foreach (iterator_to_array($node->childNodes) as $child) {
                if (!$child instanceof \DOMElement) continue;
                if (!in_array(strtolower($child->tagName),$allowed,true)) { $node->removeChild($child); continue; }
                foreach (iterator_to_array($child->attributes) as $attribute) {
                    $name=strtolower($attribute->name);
                    if (!in_array($name,['href','src','alt','title','width','height','loading'],true)) { $child->removeAttribute($attribute->name); continue; }
                    if (in_array($name,['href','src'],true)) {
                        $value=$attribute->value;
                        $value=preg_replace('~https?://(?:i\d\.wp\.com/)?(?:edaps|marvace)\.store/wp-content/uploads/~i','/media/wordpress/',$value) ?? $value;
                        $value=preg_replace('~https?://(?:edaps|marvace)\.store/~i','/',$value) ?? $value;
                        $normalized=preg_replace('/[\x00-\x20\x7f]+/','',$value)??'';
                        $valid=$name==='src'
                            ? (str_starts_with($normalized,'/') && !str_starts_with($normalized,'//')) || preg_match('~^https?://[^\s]+$~i',$normalized)
                            : $normalized==='#' || (str_starts_with($normalized,'/') && !str_starts_with($normalized,'//')) || preg_match('~^(?:https?://[^\s]+|mailto:[^\s]+|tel:[+0-9() -]+|\#[A-Za-z0-9_-]+)$~i',$normalized);
                        if (!$valid) { $child->removeAttribute($attribute->name); continue; }
                        if ($name==='src' && str_starts_with($value,'/media/wordpress/') && !is_file(dirname(__DIR__).'/public'.$value)) $value='/assets/blank.svg';
                        $child->setAttribute($attribute->name,$value);
                    }
                }
                $walk($child);
            }
        };
        $walk($root);
        $out=''; foreach ($root->childNodes as $child) $out.=$doc->saveHTML($child);
        return $out;
    }
}
