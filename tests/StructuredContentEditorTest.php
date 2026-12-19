<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';

use Edaps\Content;
use Edaps\StructuredContentEditor;

$json=db()->query("SELECT structured_json FROM content WHERE slug='about-us'")->fetchColumn();
$fields=StructuredContentEditor::fields($json);
if (count($fields)<4) throw new RuntimeException('Source page has no editable sections.');
$input=[];$headingIndex=null;$imageIndex=null;
foreach ($fields as $field) {
    $index=$field['index'];$type=$field['type'];
    if ($type==='heading') {$input[$index]=['title'=>$field['title']];$headingIndex??=$index;}
    elseif ($type==='text-editor') $input[$index]=['editor'=>$field['editor']];
    elseif ($type==='image') {$input[$index]=['image'=>$field['image'],'alt'=>$field['alt']];$imageIndex??=$index;}
    elseif ($type==='button') $input[$index]=['text'=>$field['text'],'link'=>$field['link']];
}
if ($headingIndex===null || $imageIndex===null) throw new RuntimeException('Source headings/images missing.');
$input[$headingIndex]['title']='Edited source heading';
$updated=StructuredContentEditor::apply($json,$input);
if (!str_contains(Content::structured($updated),'Edited source heading') || count(StructuredContentEditor::fields($updated))!==count($fields)) throw new RuntimeException('Section edit did not preserve the page.');
$input[$imageIndex]['image']='/media/wordpress/../../.env';
try {StructuredContentEditor::apply($json,$input);throw new RuntimeException('Unsafe image path was accepted.');}
catch (RuntimeException $e) {if ($e->getMessage()==='Unsafe image path was accepted.') throw $e;}
echo "PASS: visible page sections edit and image path validation\n";
