<?php $contact=(new Edaps\SiteSettings(db()))->contact(); ?>
<div class="shell page-main contact-page">
  <div class="contact-heading"><p>MarvAce Store</p><h1>Get in touch</h1><span>Questions about an order or a piece you love? We’re here to help.</span></div>
  <div class="contact-grid">
    <section class="contact-panel contact-information" aria-labelledby="contact-information-title">
      <h2 id="contact-information-title">Let’s talk</h2>
      <p>Send us a message using the form, or reach out directly. You can also find quick answers in our <a href="/frequently-asked-questions/">frequently asked questions</a>.</p>
      <div class="contact-detail"><h3>Email</h3><a href="mailto:<?= e($contact['email']) ?>"><?= e($contact['email']) ?></a></div>
      <div class="contact-detail"><h3>Phone</h3><a href="tel:<?= e(preg_replace('/[^+0-9]/','',$contact['phone'])) ?>"><?= e($contact['phone']) ?></a></div>
      <div class="contact-detail"><h3>Visit us</h3><p><?= e($contact['store_name']) ?><br><?= nl2br(e($contact['address'])) ?></p></div>
    </section>
    <section class="contact-panel contact-form-panel" aria-labelledby="contact-form-title">
      <h2 id="contact-form-title">Send a message</h2>
      <p>Tell us how we can help and we’ll get back to you.</p>
      <?php if ($flash): ?><p class="contact-feedback" role="status"><?= e($flash) ?></p><?php endif; ?>
      <form action="/contact-us/" method="post">
        <input type="hidden" name="_csrf" value="<?= e(Edaps\Http::csrf()) ?>">
        <label class="contact-trap" aria-hidden="true">Website<input name="website" tabindex="-1" autocomplete="off"></label>
        <div class="contact-form-row"><label>Your name<input name="name" autocomplete="name" required></label><label>Your email<input name="email" type="email" autocomplete="email" required></label></div>
        <label>Subject<input name="subject" required></label>
        <label>Your message (optional)<textarea name="message" rows="6" maxlength="2000"></textarea></label>
        <button type="submit">Send message</button>
      </form>
    </section>
  </div>
</div>
