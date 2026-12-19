<?php
declare(strict_types=1);
namespace Edaps;

use PDO;
use RuntimeException;

final class Archives {
    public function __construct(private PDO $db) {}
    public function posts(string $kind,string $slug='',int $page=1,string $search=''): array {
        if ($page<1 || $page>1000) throw new RuntimeException('Invalid archive page.');
        $where="c.kind='post' AND c.status='published'";$params=[];$heading='Blog';
        if (in_array($kind,['category','tag'],true)) {
            $type=$kind==='category'?'post':'post_tag';
            $q=$this->db->prepare('SELECT id,name FROM categories WHERE kind=? AND slug=?');$q->execute([$type,$slug]);$term=$q->fetch();
            if (!$term) throw new RuntimeException('Archive not found.');
            $table=$kind==='category'?'content_categories':'content_tags';
            $column=$kind==='category'?'category_id':'tag_id';
            $where.=" AND EXISTS (SELECT 1 FROM {$table} ct WHERE ct.content_id=c.id AND ct.{$column}=?)";
            $params[]=$term['id'];$heading=(string)$term['name'];
        } elseif ($kind==='date') {
            if (!preg_match('/^\d{4}\/\d{2}$/D',$slug)) throw new RuntimeException('Archive not found.');
            $where.=' AND c.published_at>=? AND c.published_at<?';
            $start=str_replace('/','-',$slug).'-01';$params[]=$start;
            $params[]=date('Y-m-d',strtotime($start.' +1 month'));
            $heading=date('F Y',strtotime($start));
        } elseif ($kind==='author') {
            if ($slug!=='edaps') throw new RuntimeException('Archive not found.');
            $heading='Posts by EDAPS';
        } elseif ($kind!=='blog') throw new RuntimeException('Archive not found.');
        $search=mb_substr(trim($search),0,100);
        if ($search!=='') {$where.=' AND (c.title LIKE ? OR c.body_html LIKE ?)';$params[]='%'.$search.'%';$params[]='%'.$search.'%';$heading='Search results';}
        $q=$this->db->prepare("SELECT COUNT(*) FROM content c WHERE {$where}");$q->execute($params);$total=(int)$q->fetchColumn();
        $limit=10;$offset=($page-1)*$limit;
        $q=$this->db->prepare("SELECT c.*,m.path AS image_path,(SELECT cat.name FROM content_categories cc JOIN categories cat ON cat.id=cc.category_id WHERE cc.content_id=c.id ORDER BY cat.id LIMIT 1) AS category_name FROM content c LEFT JOIN media m ON m.id=c.featured_media_id WHERE {$where} ORDER BY c.published_at DESC,c.id ASC LIMIT {$limit} OFFSET {$offset}");
        $q->execute($params);$posts=$q->fetchAll();
        if ($page>1 && !$posts) throw new RuntimeException('Archive page not found.');
        $recent=$this->db->query("SELECT slug,title FROM content WHERE kind='post' AND status='published' ORDER BY published_at DESC,id ASC LIMIT 5")->fetchAll();
        $categories=$this->db->query("SELECT name,slug FROM categories WHERE kind='post' ORDER BY name")->fetchAll();
        $months=$this->db->query("SELECT DATE_FORMAT(published_at,'%Y/%m') AS path,DATE_FORMAT(published_at,'%M %Y') AS label FROM content WHERE kind='post' AND status='published' AND published_at IS NOT NULL GROUP BY path,label ORDER BY path DESC")->fetchAll();
        return ['heading'=>$heading,'posts'=>$posts,'page'=>$page,'pages'=>max(1,(int)ceil($total/$limit)),'recent'=>$recent,'postCategories'=>$categories,'months'=>$months,'search'=>$search];
    }
}
