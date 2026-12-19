<?php $editorial=in_array($content['slug'],['frequently-asked-questions','returns-exchanges','privacy-policy-2','terms-conditions'],true); ?>
<div class="shell page-main content-page content-<?= e($content['slug']) ?><?= $editorial?' editorial-page':'' ?>">
<?php if ($editorial): ?><header class="editorial-heading"><p class="editorial-brand">MarvAce Store</p><h1><?= e($content['title']) ?></h1><span class="editorial-rule" aria-hidden="true"></span></header><?php elseif (!in_array($content['slug'],['about-us','lookbook'],true)): ?><h1><?= e($content['title']) ?></h1><?php endif; ?>
<div class="content-body"><?php if ($content['structured_json'] && $content['template']==='template-builder.php'): ?><?= Edaps\Content::structured($content['structured_json']) ?><?php else: ?><?= Edaps\Content::safeHtml($content['body_html']) ?><?php endif; ?></div>
</div>
