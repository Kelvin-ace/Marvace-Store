<header class="mv-head">
  <nav aria-label="Main" id="mv-main">
    <a href="/shop-2/">Shop</a><a href="/#collections">Collections</a>
    <a href="/new-arrivals/">New arrivals</a><a href="/blog/">Blog</a>
  </nav>
  <button class="menu-button" type="button" aria-label="Menu" aria-expanded="false" aria-controls="mobile-menu">☰</button>
  <a href="/" class="mv-logo"><img width="852" height="428" src="/media/marvace/logo.png" alt="MarvAce Store"></a>
  <nav aria-label="Customer">
    <a href="/about-us/">About us</a><a href="/contact-us/">Contact</a>
    <a href="/wishlist/" aria-label="Wishlist"><svg viewBox="0 0 24 24"><path d="M12 21 3 12C-3 4 7 0 12 6 17 0 27 4 21 12Z"/></svg></a>
    <a href="/cart/" aria-label="Shopping bag, <?= (int)$cartCount ?> items"><svg viewBox="0 0 24 24"><path d="M5 8h14l1 13H4L5 8Zm4 0V6a3 3 0 0 1 6 0v2"/></svg><?= $cartCount?:'' ?></a>
    <a class="mv-pill" href="/my-account/"><?= (new Edaps\Auth(db()))->user()?'Account':'Login' ?></a>
  </nav>
  <nav hidden id="mobile-menu" aria-label="Mobile"><a href="/">Home</a><a href="/shop-2/">Shop</a><a href="/new-arrivals/">New arrivals</a><a href="/#collections">Collections</a><a href="/about-us/">About us</a><a href="/contact-us/">Contact</a><a href="/blog/">Blog</a></nav>
</header>
<form class="mv-search" role="search" action="/shop-2/">
  <label><input type="search" aria-label="Search products" name="s" value="<?= e($search??'') ?>" placeholder="Search for clothing and accessories">
  <button aria-label="Search"><svg viewBox="0 0 24 24"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg></button></label>
  <details><summary>Filter <svg viewBox="0 0 24 24"><path d="M1 7h22M1 17h22M7 3v8M16 13v8"/></svg></summary>
    <div><label>Category<select name="category"><option value="">All categories</option><?php foreach ((new Edaps\Catalog(db()))->categories() as $cat): ?><option value="<?= e($cat['slug']) ?>" <?= ($category??'')===$cat['slug']?'selected':'' ?>><?= e($cat['name']) ?></option><?php endforeach; ?></select></label>
    <label>Minimum price (R)<input type="number" min="0" step=".01" name="min_price" value="<?= e($minPrice??'') ?>"></label>
    <label>Maximum price (R)<input type="number" min="0" step=".01" name="max_price" value="<?= e($maxPrice??'') ?>"></label>
    <button class="mv-pill">Apply filters</button></div>
  </details>
</form>
