"""Read only non-secret WooCommerce flags from a supplied SQL gzip export."""
import gzip
import re
import sys

if len(sys.argv) != 2:
    raise SystemExit("Usage: python scripts/inspect-commerce-flags.py <source.sql.gz>")

with gzip.open(sys.argv[1], "rb") as source:
    data = source.read()

for key in (
    "woocommerce_calc_taxes",
    "woocommerce_prices_include_tax",
    "woocommerce_enable_coupons",
    "woocommerce_default_country",
    "woocommerce_registration_generate_password",
    "woocommerce_enable_signup_and_login_from_checkout",
    "woocommerce_enable_myaccount_registration",
    "woocommerce_paystack_settings",
    "woocommerce_paypal_settings",
):
    match = re.search(rb"\(\d+,'" + re.escape(key.encode()) + rb"','(.*?)','", data, re.S)
    if match is None:
        print(f"{key}: absent")
        continue
    value = match.group(1)
    if key.endswith("_settings"):
        flag = re.search(rb'enabled.{0,25}', value)
        enabled = bool(flag and re.search(rb'yes', flag.group(0), re.I))
        print(f"{key}: enabled={enabled}" if flag else f"{key}: enabled flag absent")
    else:
        flag = value[:20].decode("ascii", "replace")
        print(f"{key}: {flag}")

print("woocommerce_tax_rates: insert statements=" + str(len(re.findall(rb"INSERT INTO .{0,80}woocommerce_tax_rates", data))))
