<form method="post"><input type="hidden" name="_csrf" value="<?= e(Edaps\Http::csrf()) ?>">
<label>Code<input name="code" value="<?= e($coupon['code']??'') ?>" pattern="[A-Za-z0-9_-]{2,100}" required></label>
<label>Discount type<select name="kind"><option value="fixed_cart" <?= ($coupon['kind']??'')==='fixed_cart'?'selected':'' ?>>Fixed cart discount</option><option value="percent" <?= ($coupon['kind']??'')==='percent'?'selected':'' ?>>Percentage</option></select></label>
<label>Amount<input name="amount" type="number" min="0.01" step="0.01" value="<?= e($coupon['amount']??'') ?>" required></label>
<label>Minimum spend (optional)<input name="minimum_spend" type="number" min="0" step="0.01" value="<?= e($coupon['minimum_spend']??'') ?>"></label>
<label>Maximum spend (optional)<input name="maximum_spend" type="number" min="0" step="0.01" value="<?= e($coupon['maximum_spend']??'') ?>"></label>
<label>Usage limit (optional)<input name="usage_limit" type="number" min="1" step="1" value="<?= e($coupon['usage_limit']??'') ?>"></label>
<label>Eligible product IDs (optional; comma-separated)<input name="product_ids" value="<?= e(implode(', ',json_decode((string)($coupon['product_ids_json']??''),true)?:[])) ?>" placeholder="All products"></label>
<label>Eligible category IDs (optional; comma-separated)<input name="category_ids" value="<?= e(implode(', ',json_decode((string)($coupon['category_ids_json']??''),true)?:[])) ?>" placeholder="All categories"></label>
<p>When either list is set, the discount applies only to matching products. Products matching either list qualify.</p>
<label>Expiry (optional)<input name="expires_at" type="datetime-local" value="<?= e(isset($coupon['expires_at'])?str_replace(' ','T',substr($coupon['expires_at'],0,16)):'') ?>"></label>
<label>Status<select name="status"><option value="active" <?= ($coupon['status']??'active')==='active'?'selected':'' ?>>Active</option><option value="disabled" <?= ($coupon['status']??'')==='disabled'?'selected':'' ?>>Disabled</option></select></label>
<button><?= isset($coupon['id'])?'Save coupon':'Create coupon' ?></button></form>
