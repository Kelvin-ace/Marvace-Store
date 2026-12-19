<h1>Imported WordPress comments</h1>
<p>This is a read-only archive. The original approval state is preserved; pending entries are not shown on the storefront.</p>
<nav aria-label="Archived comment types">
<?php foreach (['review'=>'Reviews','comment'=>'Comments','order_note'=>'Order notes','trackback'=>'Trackbacks','all'=>'All'] as $value=>$label): ?>
 <a href="/admin/legacy-comments/?type=<?= e($value) ?>" <?= $type===$value?'aria-current="page"':'' ?>><?= e($label) ?></a>
<?php endforeach; ?>
</nav>
<p><?= (int)$total ?> archived records</p>
<table><thead><tr><th>ID</th><th>Type</th><th>Status</th><th>Source post</th><th>Author</th><th>Date</th><th>Content</th></tr></thead><tbody>
<?php foreach ($rows as $row): ?><tr><td><?= (int)$row['wp_comment_id'] ?></td><td><?= e($row['comment_type']) ?></td><td><?= e($row['original_status']) ?></td><td><?= (int)$row['wp_post_id'] ?></td><td><?= e($row['author_name']) ?><br><?= e($row['author_email']) ?></td><td><?= e($row['created_at']) ?></td><td><details><summary>View</summary><p><?= nl2br(e($row['body'])) ?></p></details></td></tr><?php endforeach; ?>
</tbody></table>
<nav aria-label="Archive pages">
<?php if ($pageNumber>1): ?><a href="/admin/legacy-comments/?type=<?= e($type) ?>&amp;page=<?= $pageNumber-1 ?>">Previous</a><?php endif; ?>
<span>Page <?= $pageNumber ?> of <?= max(1,(int)ceil($total/50)) ?></span>
<?php if ($pageNumber*50<$total): ?><a href="/admin/legacy-comments/?type=<?= e($type) ?>&amp;page=<?= $pageNumber+1 ?>">Next</a><?php endif; ?>
</nav>
