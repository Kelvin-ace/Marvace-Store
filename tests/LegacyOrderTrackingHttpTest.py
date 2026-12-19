"""Local-only guest tracking check for an imported WooCommerce order."""
import http.cookiejar
import re
import subprocess
import urllib.parse
import urllib.request

base = 'http://127.0.0.1:8086'
row = subprocess.run(
    ['mysql', '-u', 'root', '-N', 'edaps_custom_dev', '-e', "SELECT order_number,customer_email FROM orders WHERE order_number LIKE 'WP-%' LIMIT 1"],
    capture_output=True, text=True, check=True,
).stdout.strip().split('\t')
if len(row) != 2:
    raise SystemExit('No imported historical order available for local tracking check')
number, email = row
browser = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
form = browser.open(base + '/track-order/').read().decode()
csrf = re.search(r'name="_csrf" value="([a-f0-9]+)"', form).group(1)
source_number = number.removeprefix('WP-')
request = urllib.request.Request(
    base + '/track-order/',
    urllib.parse.urlencode({'_csrf': csrf, 'order_number': source_number, 'email': email}).encode(),
    headers={'Referer': base + '/track-order/'},
)
result = browser.open(request).read().decode()
if f'Order {number} is completed.' not in result:
    raise AssertionError('Historical guest order was not found by original number and billing email')
print('Historical guest order tracking: PASS')
