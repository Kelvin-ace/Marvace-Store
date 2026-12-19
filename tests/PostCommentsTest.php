<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';

use Edaps\PostComments;

$db=db();$post=$db->query("SELECT id FROM content WHERE kind='post' AND status='published' LIMIT 1")->fetchColumn();
if (!$post) throw new RuntimeException('No published article available.');
$email='comment-test-'.bin2hex(random_bytes(6)).'@example.test';$comment=new PostComments($db);$id=0;
try {
    $comment->submit(['content_id'=>$post,'name'=>'Comment Test','email'=>$email,'comment'=>'This is a local moderation test.'],null);
    $q=$db->prepare('SELECT id,status FROM post_comments WHERE author_email=?');$q->execute([$email]);$row=$q->fetch();$id=(int)($row['id']??0);
    if (!$id || $row['status']!=='pending') throw new RuntimeException('Comment did not enter moderation.');
    foreach ($comment->approved((int)$post) as $visible) if ($visible['body']==='This is a local moderation test.') throw new RuntimeException('Pending comment became public.');
    $db->prepare("UPDATE post_comments SET status='approved' WHERE id=?")->execute([$id]);
    $visible=$comment->approved((int)$post);
    if (!array_filter($visible,static fn($row)=>$row['body']==='This is a local moderation test.')) throw new RuntimeException('Approved comment is missing.');
    echo "PASS: article comment submission and moderation visibility\n";
} finally {if ($id) $db->prepare('DELETE FROM post_comments WHERE id=?')->execute([$id]);}
