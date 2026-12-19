<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';

use Edaps\Archives;

$archives=new Archives(db());
$first=$archives->posts('blog');$second=$archives->posts('blog','',2);
if (count($first['posts'])!==10 || count($second['posts'])!==10 || $first['pages']!==2) throw new RuntimeException('Blog pagination lost source posts.');
$category=$archives->posts('category','fashion');
$tag=$archives->posts('tag','fashion');
if (!$category['posts'] || !$tag['posts']) throw new RuntimeException('Imported taxonomy archives are empty.');
foreach ($tag['posts'] as $post) if ($post['kind']!=='post') throw new RuntimeException('Tag archive includes other content.');
try {$archives->posts('tag','not-a-source-tag');throw new RuntimeException('Unknown tag was accepted.');}
catch (RuntimeException $e) {if ($e->getMessage()==='Unknown tag was accepted.') throw $e;}
echo "PASS: paginated Blog and imported category/tag archives\n";
