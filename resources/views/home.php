<?php $lead=$slides[0]; ?>
<section class="mv-hero" aria-label="Collections">
  <picture><source media="(max-width:700px)" srcset="<?= e($lead['image']) ?>"><img fetchpriority="high" src="<?= e($lead['desktop_image']) ?>" alt=""></picture>
  <span class="mv-echo" aria-hidden="true">MarvAce</span><i class="rings"></i>
  <div aria-live="polite"><h1><?= e($lead['title']) ?></h1><p><?= e($lead['description']) ?></p>
    <a class="mv-pill" href="<?= e($lead['link']) ?>">Discover collection →</a>
  </div>
  <template id="mv-slides"><?php foreach($slides as $slide): ?>
    <span data-image="<?= e($slide['image']) ?>" data-desktop="<?= e($slide['desktop_image']) ?>" data-title="<?= e($slide['title']) ?>" data-description="<?= e($slide['description']) ?>" data-link="<?= e($slide['link']) ?>"></span>
  <?php endforeach; ?></template>
  <button type="button" aria-label="Previous collection" data-step="-1">‹</button>
  <button type="button" aria-label="Next collection" data-step="1">›</button>
</section>
<nav class="mv-strip"><a href="/new-arrivals/">New arrivals at MarvAce Store</a><span>✦</span><a href="/shop-2/">Explore the full collection</a><span>✦</span><a href="/track-order/">Track your order</a></nav>
<div class="mv-wrap">
  <section class="mv-intro"><h2>Fashion forward<br>Style eternal</h2><?php require __DIR__.'/parts/marks.php'; ?></section>
  <section class="mv-feature" aria-label="Featured styles">
    <a href="/shop-2/"><img loading="lazy" src="/media/marvace/studio.webp" alt="Seated model wearing a black turtleneck and grey cargo pants"><i class="rings"></i><b class="mv-round">See<br>more</b></a>
    <?php foreach(array_slice($products,count($products)>=8?6:0,2) as $pick): ?>
    <a href="/product/<?= e($pick['slug']) ?>/"><img loading="lazy" src="<?= e($pick['image_path']?:'/assets/blank.svg') ?>" alt="">
      <span><?= e($pick['name']) ?><small><?= $pick['effective_price']!==null?'R'.number_format((float)$pick['effective_price'],2):'Price coming soon' ?></small></span></a>
    <?php endforeach; ?>
  </section>
  <section class="mv-arrivals">
    <div><h2>New arrivals ＋</h2><a class="mv-pill" href="/new-arrivals/">See all →</a></div>
    <div class="product-grid"><?php foreach(array_slice($products,0,6) as $item) require __DIR__.'/parts/product-card.php'; ?></div>
  </section>
  <section id="collections">
    <i class="rings"></i><h2>Unleash your fashion fantasy</h2>
    <a class="mv-pill" href="/shop-2/">Discover collection →</a>
    <div class="mv-promos">
      <a href="/product-category/t-shirts-tops/"><img loading="lazy" src="/media/marvace/street.webp" alt="Street style in an oversized white tee"><strong aria-hidden="true">Street</strong><span>T-shirts &amp; tops<b class="mv-pill">Shop now</b></span></a>
      <a href="/new-arrivals/"><img loading="lazy" src="/media/marvace/shoes.webp" alt="Lacing up cream sneakers"><strong aria-hidden="true">Brand new</strong><span>New arrivals<b class="mv-pill">Shop now</b></span></a>
    </div>
  </section>
</div>
<?php require __DIR__.'/parts/marks.php'; ?>
<section id="newsletter">
  <span class="mv-echo" aria-hidden="true">MarvAce</span><i class="rings"></i>
  <h2>Subscribe for exclusive<br>fashion insights</h2>
  <form action="/newsletter/" method="post"><input type="hidden" name="_csrf" value="<?= e(Edaps\Http::csrf()) ?>">
    <input aria-label="Your email" placeholder="Your email" name="email" type="email" autocomplete="email" maxlength="254" required>
    <button class="mv-pill">Subscribe now</button>
  </form>
  <?php if(isset($_SESSION['newsletter_message'])): ?><p role="status"><?= e($_SESSION['newsletter_message']) ?></p><?php unset($_SESSION['newsletter_message']); endif; ?>
</section>
