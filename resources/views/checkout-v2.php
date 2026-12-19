<?php $billing=$savedAddresses['billing']??[];$savedShipping=$savedAddresses['shipping']??[];$countryNames=Edaps\Countries::all();$shippingCost=(float)($initialShipping['cost']??0);$discountCents=(int)($coupon['discount_cents']??0);$initialPayableCents=max(0,(int)round((float)$total*100)-$discountCents)+(int)round($shippingCost*100); ?>
<div class="shell page-main checkout-page">
  <h1>Checkout</h1>
  <div class="checkout-steps" aria-label="Checkout progress"><div><strong>✓ &nbsp; Shopping bag</strong><small>View your items</small></div><div class="current"><strong>✓ &nbsp; Shipping and checkout</strong><small>Enter your details</small></div><div><strong>Confirmation</strong><small>Review your order!</small></div></div>
  <?php if (!$lines): ?><p>Your cart is currently empty.</p><a class="button" href="/shop-2/">Return to shop</a><?php else: ?>
  <?php if (!empty($_SESSION['error'])): ?><p class="form-error" role="alert"><?= e($_SESSION['error']) ?></p><?php unset($_SESSION['error']); endif; ?>
  <?php if (!$customer): ?><p class="checkout-login">Returning customer? <a href="/my-account/">Click here to login</a></p><?php endif; ?>
  <details class="checkout-coupon" <?= $coupon?'open':'' ?>><summary>Have a coupon? Click here to enter your code</summary><form action="/cart/coupon/" method="post"><input type="hidden" name="_csrf" value="<?= e(Edaps\Http::csrf()) ?>"><label>Coupon code<input name="code" value="<?= e($_SESSION['coupon_code']??'') ?>"></label><button type="submit">Apply coupon</button></form></details>
  <form class="checkout-form checkout-grid" action="/checkout/place/" method="post" data-checkout-form data-order-subtotal="<?= (int)round((float)$total*100) ?>" data-order-discount="<?= $discountCents ?>" data-payment-ready="<?= $paymentReady?'1':'0' ?>"><input type="hidden" name="_csrf" value="<?= e(Edaps\Http::csrf()) ?>"><input type="hidden" name="idempotency_key" value="<?= e($checkoutKey) ?>">
    <div class="checkout-fields">
      <h2>Billing details</h2>
      <div class="checkout-name-row"><label>First name <b>*</b><input name="first_name" value="<?= e($billing['first_name']??'') ?>" autocomplete="given-name" required></label><label>Last name <b>*</b><input name="last_name" value="<?= e($billing['last_name']??'') ?>" autocomplete="family-name" required></label></div>
      <label>Company name (optional)<input name="company" value="<?= e($billing['company']??'') ?>" autocomplete="organization"></label>
      <label>Country / Region <b>*</b><?php $fieldName='country';$fieldId='billing-country';$countryRequired=true;$countryData='data-billing-country';$selectedCountry=$billing['country']??'ZA';require __DIR__.'/parts/country-select.php'; ?></label>
      <label>Street address <b>*</b><input name="line1" value="<?= e($billing['line1']??'') ?>" placeholder="House number and street name" autocomplete="address-line1" required></label>
      <label><span class="visually-hidden">Apartment, suite, unit, etc.</span><input name="line2" value="<?= e($billing['line2']??'') ?>" placeholder="Apartment, suite, unit, etc. (optional)" autocomplete="address-line2"></label>
      <label>Town / City <b>*</b><input name="city" value="<?= e($billing['city']??'') ?>" autocomplete="address-level2" required></label>
      <label>State <b>*</b><input name="region" value="<?= e($billing['region']??'') ?>" autocomplete="address-level1" required></label>
      <label>Postcode (optional)<input name="postal_code" value="<?= e($billing['postal_code']??'') ?>" autocomplete="postal-code"></label>
      <label>Phone <b>*</b><input name="phone" type="tel" value="<?= e($billing['phone']??'') ?>" autocomplete="tel" required></label>
      <label>Email address <b>*</b><input name="email" type="email" value="<?= e($customer['email']??'') ?>" autocomplete="email" required></label>
      <?php if (!$customer): ?><label class="checkout-check"><input type="checkbox" name="create_account" value="1">Create an account?</label><?php endif; ?>
      <label class="checkout-check"><input type="checkbox" name="ship_to_different" value="1" data-shipping-toggle>Ship to a different address?</label>
      <div class="shipping-fields" data-shipping-fields hidden>
        <div class="checkout-name-row"><label>First name <b>*</b><input name="shipping_first_name" value="<?= e($savedShipping['first_name']??'') ?>"></label><label>Last name <b>*</b><input name="shipping_last_name" value="<?= e($savedShipping['last_name']??'') ?>"></label></div>
        <label>Company name (optional)<input name="shipping_company" value="<?= e($savedShipping['company']??'') ?>"></label>
        <label>Country / Region <b>*</b><?php $fieldName='shipping_country';$fieldId='shipping-country';$countryRequired=false;$countryData='data-shipping-country';$selectedCountry=$savedShipping['country']??'ZA';require __DIR__.'/parts/country-select.php'; ?></label>
        <label>Street address <b>*</b><input name="shipping_line1" value="<?= e($savedShipping['line1']??'') ?>" placeholder="House number and street name"></label>
        <label><span class="visually-hidden">Apartment, suite, unit, etc.</span><input name="shipping_line2" value="<?= e($savedShipping['line2']??'') ?>" placeholder="Apartment, suite, unit, etc. (optional)"></label>
        <label>Town / City <b>*</b><input name="shipping_city" value="<?= e($savedShipping['city']??'') ?>"></label>
        <label>State <b>*</b><input name="shipping_region" value="<?= e($savedShipping['region']??'') ?>"></label>
        <label>Postcode (optional)<input name="shipping_postal_code" value="<?= e($savedShipping['postal_code']??'') ?>"></label>
        <label>Phone <b>*</b><input name="shipping_phone" type="tel" value="<?= e($savedShipping['phone']??'') ?>"></label>
      </div>
      <h2>Additional information</h2><label>Order notes (optional)<textarea name="notes" rows="3" maxlength="5000" placeholder="Notes about your order, e.g. special notes for delivery."></textarea></label>
    </div>
    <div class="checkout-right"><h2>Your order</h2><div class="checkout-order-box"><div class="checkout-order-head"><strong>Product</strong><strong>Subtotal</strong></div><?php foreach ($lines as $line): ?><div class="checkout-order-item"><img src="<?= e($line['image_path']) ?>" alt=""><span><?= e($line['name']) ?><br>× <?= (int)$line['quantity'] ?></span><span>R<?= e(number_format((float)$line['unit_price']*$line['quantity'],2)) ?></span></div><?php endforeach; ?><div class="checkout-order-row"><strong>Subtotal</strong><span>R<?= e(number_format((float)$total,2)) ?></span></div><?php if ($coupon): ?><div class="checkout-order-row"><strong>Coupon <?= e($coupon['code']) ?></strong><span>−R<?= e(number_format($discountCents/100,2)) ?></span></div><?php endif; ?><div class="checkout-order-row"><strong>Shipment</strong><span data-shipping-rate><?= $initialShipping?e($initialShipping['title']).': R'.e(number_format($shippingCost,2)):'Unavailable' ?></span></div><div class="checkout-order-row"><strong>VAT</strong><span>R0.00</span></div><div class="checkout-order-row checkout-order-final"><strong>Total</strong><strong data-order-total>R<?= e(number_format(max(0,(float)$total-$discountCents/100)+$shippingCost,2)) ?></strong></div></div>
      <div class="checkout-payment"><div class="checkout-payment-title"><span class="payment-radio">●</span><strong>Debit/Credit Cards</strong><img src="/media/wordpress/2019/05/visa-pay-logo.svg" alt="Visa"><img src="/media/wordpress/2019/05/master-card-logo.svg" alt="Mastercard"></div><p>Make payment using your debit and credit cards</p><div class="checkout-privacy">Your personal data will be used to process your order, support your experience throughout this website, and for other purposes described in our <a href="/privacy-policy-2/">privacy policy</a>.</div><label class="checkout-terms"><input name="terms" type="checkbox" value="1" required>I have read and agree to the website <a href="/terms-conditions/">terms and conditions</a> <b>*</b></label><?php if (!$paymentReady): ?><p class="form-error" role="status" data-payment-unavailable <?= $initialPayableCents===0?'hidden':'' ?>>Secure payment is not configured in this development environment.</p><?php endif; ?><button type="submit" <?= !$paymentReady && $initialPayableCents>0?'disabled':'' ?>>Place order</button></div>
    </div>
  </form>
  <?php endif; ?>
</div>
