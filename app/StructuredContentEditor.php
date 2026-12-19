<?php
declare(strict_types=1);
namespace Edaps;

use RuntimeException;

final class StructuredContentEditor {
    public static function fields(?string $json): array {
        $nodes=json_decode((string)$json,true);if (!is_array($nodes)) return [];
        $fields=[];$index=0;
        self::walk($nodes,$index,static function(array $node,int $index) use (&$fields):array {
            if (($node['elType']??'')!=='widget') return $node;
            $type=(string)($node['widgetType']??'');$settings=$node['settings']??[];
            if (!in_array($type,['heading','text-editor','image','button'],true)) return $node;
            $image=(string)($settings['image']['url']??'');
            $image=preg_replace('~^https://edaps\.store/wp-content/uploads/~i','/media/wordpress/',$image)??$image;
            $link=(string)($settings['link']['url']??'');
            $link=preg_replace('~^https://edaps\.store~i','',$link)??$link;
            $fields[]=['index'=>$index,'type'=>$type,'title'=>(string)($settings['title']??''),'editor'=>(string)($settings['editor']??''),'image'=>$image,'alt'=>(string)($settings['image']['alt']??''),'text'=>(string)($settings['text']??''),'link'=>$link];
            return $node;
        });
        return $fields;
    }
    public static function apply(?string $json,array $input): string {
        $nodes=json_decode((string)$json,true);
        if (!is_array($nodes)) throw new RuntimeException('This page has no editable section data.');
        if (count($input)>300) throw new RuntimeException('Too many section fields.');
        $index=0;
        self::walk($nodes,$index,static function(array $node,int $index) use ($input):array {
            if (($node['elType']??'')!=='widget' || !isset($input[$index]) || !is_array($input[$index])) return $node;
            $values=$input[$index];$type=(string)($node['widgetType']??'');
            if ($type==='heading') {
                $title=trim((string)($values['title']??''));
                if ($title==='' || mb_strlen($title)>500) throw new RuntimeException('Section heading must be under 500 characters.');
                $node['settings']['title']=$title;
            } elseif ($type==='text-editor') {
                $html=(string)($values['editor']??'');
                if (strlen($html)>20000) throw new RuntimeException('Section text is too long.');
                $node['settings']['editor']=$html;
            } elseif ($type==='image') {
                $url=trim((string)($values['image']??''));$alt=trim((string)($values['alt']??''));
                $current=(string)($node['settings']['image']['url']??'');$current=preg_replace('~^https://edaps\.store/wp-content/uploads/~i','/media/wordpress/',$current)??$current;
                if (mb_strlen($alt)>500 || ($url!==$current && (!preg_match('~^/media/(?:wordpress|uploads)/[A-Za-z0-9_./-]+$~D',$url) || str_contains($url,'..') || !is_file(dirname(__DIR__).'/public'.$url)))) throw new RuntimeException('Choose an existing local image for the section.');
                if ($url!==$current) $node['settings']['image']['url']=$url;
                $node['settings']['image']['alt']=$alt;
            } elseif ($type==='button') {
                $text=trim((string)($values['text']??''));$url=trim((string)($values['link']??''));
                $current=(string)($node['settings']['link']['url']??'');$current=preg_replace('~^https://edaps\.store~i','',$current)??$current;
                if ($text==='' || mb_strlen($text)>190 || ($url!==$current && !preg_match('~^/(?!/)[A-Za-z0-9_/?#=&.%+-]*$~D',$url))) throw new RuntimeException('Button text and a local link are required.');
                $node['settings']['text']=$text;if ($url!==$current) $node['settings']['link']['url']=$url;
            }
            return $node;
        });
        return json_encode($nodes,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    }
    private static function walk(array &$nodes,int &$index,callable $edit): void {
        foreach ($nodes as &$node) {
            if (!is_array($node)) continue;
            $current=$index++;
            $node=$edit($node,$current);
            if (isset($node['elements']) && is_array($node['elements'])) self::walk($node['elements'],$index,$edit);
        }
        unset($node);
    }
}
