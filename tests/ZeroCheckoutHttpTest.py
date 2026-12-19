"""End-to-end local zero-total checkout without a payment key."""
from __future__ import annotations

import http.cookiejar
import re
import secrets
import subprocess
import urllib.parse
import urllib.request

BASE = "http://127.0.0.1:8086"
MYSQL = r"C:\xampp\mysql\bin\mysql.exe"


def sql(statement: str) -> None:
    subprocess.run([MYSQL, "-u", "root", "edaps_custom_dev", "-e", statement], check=True, capture_output=True)


def request(browser, path: str, data: dict[str, str] | None = None) -> str:
    body = None if data is None else urllib.parse.urlencode(data).encode()
    headers = {"Referer": BASE + "/checkout/"} if body is not None else {}
    return browser.open(urllib.request.Request(BASE + path, data=body, headers=headers), timeout=20).read().decode()


def csrf(html: str) -> str:
    match = re.search(r'name="_csrf" value="([0-9a-f]+)"', html)
    assert match, "CSRF token missing"
    return match.group(1)


def main() -> None:
    code = "FREEHTTP" + secrets.token_hex(4).upper()
    email = "zero-http-" + secrets.token_hex(6) + "@example.test"
    sql("INSERT INTO coupons (code,kind,amount,usage_limit) VALUES ('" + code + "','fixed_cart',699.99,1)")
    try:
        browser = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        product = request(browser, "/product/the-fresh-minimalism-tee/")
        product_id = re.search(r'name="product_id" value="(\d+)"', product).group(1)
        request(browser, "/cart/add/", {"_csrf": csrf(product), "product_id": product_id, "quantity": "1"})
        cart = request(browser, "/cart/")
        request(browser, "/cart/coupon/", {"_csrf": csrf(cart), "code": code})
        checkout = request(browser, "/checkout/")
        key = re.search(r'name="idempotency_key" value="([0-9a-f]{64})"', checkout).group(1)
        assert "R0.00" in checkout and "Place order" in checkout
        confirmation = request(browser, "/checkout/place/", {
            "_csrf": csrf(checkout), "idempotency_key": key,
            "first_name": "Zero", "last_name": "Checkout", "country": "ZA",
            "line1": "1 Test Road", "city": "Cape Town", "region": "Western Cape",
            "phone": "+27676860279", "email": email, "terms": "1",
        })
        assert "Order received" in confirmation and "confirmed" in confirmation, confirmation[:500]
        print("PASS: zero-total HTTP checkout completed without Paystack credentials")
    finally:
        sql(
            "START TRANSACTION; "
            "SET @order_id=(SELECT id FROM orders WHERE customer_email='" + email + "' ORDER BY id DESC LIMIT 1); "
            "DELETE FROM mail_outbox WHERE dedupe_key IN (SHA2(CONCAT('order:customer:',@order_id),256),SHA2(CONCAT('order:admin:',@order_id),256)); "
            "DELETE FROM stock_movements WHERE order_id=@order_id; "
            "DELETE r FROM inventory_reservations r JOIN order_items i ON i.id=r.order_item_id WHERE i.order_id=@order_id; "
            "DELETE FROM order_status_history WHERE order_id=@order_id; "
            "DELETE FROM refunds WHERE order_id=@order_id; "
            "DELETE FROM payments WHERE order_id=@order_id; "
            "DELETE FROM order_items WHERE order_id=@order_id; "
            "DELETE FROM orders WHERE id=@order_id; "
            "DELETE FROM coupons WHERE code='" + code + "'; COMMIT;"
        )


if __name__ == "__main__":
    main()
