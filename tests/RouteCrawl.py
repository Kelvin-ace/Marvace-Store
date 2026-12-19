"""Check every published public WXR slug against the local custom router."""
import sys
import urllib.error
import urllib.request
import xml.etree.ElementTree as ET

if len(sys.argv) != 2:
    raise SystemExit("Usage: python tests/RouteCrawl.py <WordPress-export.xml>")

root = ET.parse(sys.argv[1]).getroot()
ns = {"wp": "http://wordpress.org/export/1.2/"}
routes = {"/", "/shop-2/", "/cart/", "/checkout/", "/my-account/", "/blog/"}
for item in root.findall(".//item"):
    if item.findtext("wp:status", "", ns) != "publish":
        continue
    kind = item.findtext("wp:post_type", "", ns)
    slug = item.findtext("wp:post_name", "", ns)
    if kind in {"page", "post"} and slug:
        routes.add(f"/{slug}/")
    elif kind == "product" and slug:
        routes.add(f"/product/{slug}/")

failures = []
for route in sorted(routes):
    try:
        response = urllib.request.urlopen("http://127.0.0.1:8086" + route, timeout=15)
        if response.status >= 400:
            failures.append((route, response.status))
    except urllib.error.HTTPError as error:
        failures.append((route, error.code))
if failures:
    raise SystemExit(f"Failed routes: {failures}")
print(f"PASS: {len(routes)} published page, post, product, and core routes return successfully")
