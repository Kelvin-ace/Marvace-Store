<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <?php $seoTitle=($product['meta_title']??null)?:($content['meta_title']??null)?:($title??'MarvAce Store');$seoDescription=($product['meta_description']??null)?:($content['meta_description']??null)?:(!empty($product)?mb_substr(trim(strip_tags((string)($product['short_description']?:$product['description_html']))),0,160):(!empty($content)?mb_substr(trim(strip_tags((string)($content['excerpt_html']?:$content['body_html']))),0,160):'')); ?>
  <title><?= e($seoTitle) ?><?= $seoTitle==="MarvAce Store"?"":" – MarvAce Store" ?></title>
  <link rel="canonical" href="<?= e(Edaps\Seo::canonical()) ?>">
  <?php if ($seoDescription!==''): ?><meta name="description" content="<?= e($seoDescription) ?>"><?php endif; ?>
  <?php if (!empty($product)): ?><script type="application/ld+json"><?= Edaps\Seo::json(Edaps\Seo::productSchema($product)) ?></script><script type="application/ld+json"><?= Edaps\Seo::json(Edaps\Seo::breadcrumbSchema($product,$productCategories??[])) ?></script><?php endif; ?>
  <script type="application/ld+json"><?= Edaps\Seo::json(Edaps\Seo::organizationSchema()) ?></script>
  <link rel="icon" href="/media/marvace/icon.png">
  <link rel="stylesheet" href="/assets/site.css">
  <link rel="stylesheet" href="/assets/editorial.css">


  <link rel="stylesheet" href="/assets/catalog.css">



  <link rel="stylesheet" href="/assets/marvace.css?v=dock3">
  <script defer src="/assets/site.js?v=dock3"></script>
</head>
<body class="<?= !empty($home)?'is-home':'' ?>">
<a class="skip" href="#main">Skip to content</a>
<?php
  $navPath=rtrim(parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH) ?: '/','/') ?: '/';
  $navSection=match(true){
    $navPath==='/' => 'home',
    $navPath==='/about-us' => 'about',
    $navPath==='/contact-us' => 'contact',
    $navPath==='/shop-2',
    $navPath==='/new-arrivals',
    str_starts_with($navPath,'/product/'),
    str_starts_with($navPath,'/product-category/') => 'store',
    default => '',
  };
?>
<?php require __DIR__.'/parts/navigation.php'; ?>
<main id="main"><?php require $path; ?></main>
<footer id="store-footer" class="lux-footer">
  <div class="lux-links">
    <?php $siteSettings=new Edaps\SiteSettings(db());$socialLinks=$siteSettings->social();$storeContact=$siteSettings->contact(); ?>
    <div class="lux-contact">
      <a href="/"><img class="lux-logo" loading="lazy" src="/media/marvace/white.png" alt="MarvAce Store"></a>
      <p>Premium Streetwear, Essentials<br>and Everyday Style.</p>
      <address>
        <a href="mailto:<?= e($storeContact['email']) ?>"><i><svg viewBox="0 0 24 24"><path d="M2 5h20v14H2z"/><path d="m2 6 10 8 10-8" stroke="black" fill="none"/></svg></i><?= e($storeContact['email']) ?></a>
        <a href="tel:<?= e(preg_replace('/[^+0-9]/','',$storeContact['phone'])) ?>"><i><svg viewBox="0 0 24 24"><path d="M6 2 2 5c0 9 8 17 17 17l3-4-6-4-3 3-6-6 3-3Z"/></svg></i><?= e($storeContact['phone']) ?></a>
        <div><i><svg viewBox="0 0 24 24"><path fill-rule="evenodd" d="M12 23S4 13 4 9a8 8 0 1 1 16 0c0 4-8 14-8 14M12 6a3 3 0 1 0 0 6 3 3 0 1 0 0-6"/></svg></i><?= nl2br(e($storeContact['address'])) ?></div>
      </address>
      <div class="lux-social">
        <?php foreach ($socialLinks as $network=>$url):
          if ($network==='pinterest' && $url==='#') continue;
          $label=$network==='x'?'X':ucfirst($network);
          if ($url!=='#'): ?><a href="<?= e($url) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= e($label) ?>"><?php else: ?><span aria-hidden="true"><?php endif; ?>
          <?php if ($network==='x'): ?><svg viewBox="0 0 24 24"><path d="M2 2h6l14 20h-6z" stroke="currentColor" stroke-width="1.6" fill="none"/><path d="M21 2 3 22" stroke="currentColor" stroke-width="2"/></svg>
          <?php elseif ($network==='youtube'): ?><svg viewBox="0 0 24 24"><rect y="4" width="24" height="16" rx="5"/><path d="M10 8v8l6-4Z" fill="#111"/></svg>
          <?php elseif ($network==='tiktok'): ?><svg viewBox="0 0 24 24"><path d="M14 2h4c0 3 2 5 5 5v4a10 10 0 0 1-5-2v7a7 7 0 1 1-8-7v4a3 3 0 1 0 4 3Z"/></svg>
          <?php else: ?><img src="/assets/icons/<?= e($network==='facebook'?'facebook-f':$network) ?>.svg" alt=""><?php endif; ?>
          <?= $url==='#'?'</span>':'</a>' ?>
        <?php endforeach; ?>
      </div>
    </div>
    <div><h2>Shop</h2><a href="/product-category/t-shirts-tops/">T-Shirts &amp; Tops</a><a href="/product-category/sweatshirts-hoodies/">Sweatshirts &amp; Hoodies</a><a href="/product-category/shorts/">Shorts</a><a href="/product-category/caps/">Caps</a><a href="/product-category/socks/">Socks</a></div>
    <div><h2>Help</h2><a href="/frequently-asked-questions/">Frequently Asked Questions</a><a href="/returns-exchanges/">Returns &amp; Exchanges</a><a href="/privacy-policy-2/">Privacy Policy</a><a href="/terms-conditions/">Terms &amp; Conditions</a><a href="/track-order/">Track Order</a><a href="/my-account/">My Account</a></div>
    <div><h2>About</h2><a href="/">Home</a><a href="/about-us/">Our Story</a><a href="/new-arrivals/">New Arrivals</a><a href="/blog/">Blog</a><a href="/contact-us/">Contact</a></div>
  </div>
  <div class="lux-legal"><span>© <?= date("Y") ?> <strong>MARVACE STORE.</strong> All Rights Reserved.</span> <a href="/terms-conditions/">Terms &amp; Conditions</a> <a href="/privacy-policy-2/">Privacy Policy</a></div>
</footer>
<?php if (in_array(basename($path),['store.php','product.php'],true)): ?>
<nav class="store-dock" aria-label="Quick navigation">
  <a href="/"><svg viewBox="0 0 24 24"><path d="m2 11 10-9 10 9M5 9v12h5v-7h4v7h5V9"/></svg>Home</a>
  <a href="/shop-2/" <?= empty($product)?'aria-current="page"':'' ?>><svg viewBox="0 0 24 24"><path d="M4 11v10h16V11M2 8l2-5h16l2 5a3.3 3.3 0 0 1-6.6 0 3.4 3.4 0 0 1-6.8 0A3.3 3.3 0 0 1 2 8ZM9 21v-6h6v6"/></svg>Store</a>
  <?php if (!empty($product) && $product['stock_status']==='instock' && $product['effective_price']!==null): ?>
    <button type="submit" name="intent" value="buy" form="purchase-form" hidden>Buy now</button>
  <?php endif; ?>
  <a href="/wishlist/"><svg viewBox="0 0 24 24"><path d="M12 21 3 12C-3 4 7 0 12 6 17 0 27 4 21 12Z"/></svg>Wishlist</a>
  <a href="/cart/"><svg viewBox="0 0 24 24"><path d="M5 8h14l1 13H4L5 8Zm4 0V6a3 3 0 0 1 6 0v2"/></svg>Bag<?= $cartCount?' ('.(int)$cartCount.')':'' ?></a>
</nav>
<?php endif; ?>
<dialog class="quickview-dialog" aria-label="Product Quickview"><button class="quickview-close" type="button" data-quickview-close aria-label="Close Quickview">×</button><div data-quickview-content></div></dialog>
<dialog class="header-search-dialog" aria-label="Search products"><button class="header-search-close" type="button" data-search-close aria-label="Close search">×</button><form action="/shop-2/" method="get" role="search"><label for="header-search-input">Search products</label><div><input id="header-search-input" name="s" type="search" placeholder="Search products..." required><button type="submit">Search</button></div></form></dialog>
<aside class="cookie-notice" data-cookie-notice hidden aria-label="Cookie notice"><p>In order to provide you a personalized shopping experience, our site uses cookies. By continuing to use this site, you are agreeing to our <a href="/privacy-policy-2/">privacy policy</a>.</p><button type="button" data-cookie-accept>Accept</button></aside>
</body></html>
