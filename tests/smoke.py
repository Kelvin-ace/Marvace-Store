"""Local HTTP smoke checks. Run only against the local development server."""
from __future__ import annotations

import http.cookiejar
import re
import secrets
import time
import subprocess
import urllib.error
import urllib.parse
import urllib.request

BASE = "http://127.0.0.1:8086"


def client():
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))


def get(opener, path):
    return opener.open(BASE + path, timeout=15).read().decode("utf-8")


def token(html):
    return re.search(r'name="_csrf" value="([0-9a-f]+)"', html).group(1)


def post(opener, path, data, referer="/my-account/"):
    request = urllib.request.Request(BASE + path, urllib.parse.urlencode(data).encode(), headers={"Referer": BASE + referer})
    return opener.open(request, timeout=15).read().decode("utf-8")


def main():
    browser = client()
    for path in ("/", "/shop-2/", "/product/the-fresh-minimalism-tee/", "/cart/", "/contact-us/", "/blog/", "/about-us/"):
        assert "Warning:" not in get(browser, path), path
    product = get(browser, "/product/the-fresh-minimalism-tee/")
    csrf = token(product)
    product_id = re.search(r'name="product_id" value="(\d+)"', product).group(1)
    email = "edaps-smoke-" + secrets.token_hex(6) + "@example.test"
    password = secrets.token_urlsafe(18)
    coupon_code = "SMOKE" + secrets.token_hex(4).upper()
    cart = post(browser, "/cart/add/", {"_csrf": csrf, "product_id": product_id, "quantity": "2"}, "/product/the-fresh-minimalism-tee/")
    assert "The Fresh Minimalism Tee" in cart and "R1,399.98" in cart
    variable = get(browser, "/product/e-daps-tough-fashion-shorts/")
    variable_id = re.search(r'name="product_id" value="(\d+)"', variable).group(1)
    variation_id = re.search(r'<option value="(\d+)"', variable).group(1)
    cart = post(browser, "/cart/add/", {"_csrf": token(variable), "product_id": variable_id, "variation_id": variation_id, "quantity": "1"}, "/product/e-daps-tough-fashion-shorts/")
    assert "E Daps Tough Fashion Shorts" in cart
    invalid = post(browser, "/cart/add/", {"_csrf": token(variable), "product_id": product_id, "variation_id": variation_id, "quantity": "1"}, "/product/the-fresh-minimalism-tee/")
    assert "Invalid product option" in invalid
    post(browser, "/wishlist/toggle/", {"_csrf": csrf, "product_id": product_id}, "/product/the-fresh-minimalism-tee/")
    assert "The Fresh Minimalism Tee" in get(browser, "/wishlist/")
    assert "Secure payment is not configured" in get(browser, "/checkout/")
    try:
        get(browser, "/my-account/orders/ED-000000000000/")
    except urllib.error.HTTPError as error:
        assert error.code == 403
    else:
        raise AssertionError("guest reached account order detail")
    try:
        post(browser, "/webhooks/paystack/", {"event": "charge.success"})
    except urllib.error.HTTPError as error:
        assert error.code == 401
    else:
        raise AssertionError("unsigned webhook accepted")
    reviewed = post(browser, "/reviews/submit/", {"_csrf": csrf, "product_id": product_id, "name": "Smoke Test", "email": email, "rating": "5", "review": "This is a controlled local review test."}, "/product/the-fresh-minimalism-tee/")
    assert "awaiting approval" in reviewed
    assert "Add a review" in get(browser, "/product/the-fresh-minimalism-tee/")
    article_path = "/a-lesson-in-pant-silhouettes-with-our-design-team/"
    article = get(browser, article_path)
    content_id = re.search(r'name="content_id" value="(\d+)"', article).group(1)
    commented = post(browser, "/comments/submit/", {"_csrf": token(article), "content_id": content_id, "name": "Smoke Test", "email": email, "comment": "This is a controlled local article comment."}, article_path)
    assert "awaiting approval" in commented
    assert "controlled local article comment" not in get(browser, article_path)
    account = get(browser, "/my-account/")
    try:
        result = post(browser, "/account/register/", {"_csrf": token(account), "name": "Smoke Test", "email": email, "password": password})
        assert "Welcome, Smoke Test" in result
        result = post(browser, "/account/address/", {"_csrf": token(result), "address_type": "shipping", "first_name": "Smoke", "last_name": "Recipient", "company": "", "line1": "7 Local Test Lane", "line2": "", "city": "Cape Town", "region": "Western Cape", "postal_code": "8000", "country": "ZA", "phone": ""}, "/my-account/")
        assert "Address saved" in result and "7 Local Test Lane" in result
        assert "The Fresh Minimalism Tee" in get(browser, "/wishlist/")
        try:
            get(browser, "/my-account/orders/ED-000000000000/")
        except urllib.error.HTTPError as error:
            assert error.code == 404
        else:
            raise AssertionError("nonexistent account order was exposed")
        try:
            get(browser, "/admin/")
        except urllib.error.HTTPError as error:
            assert error.code == 403
        else:
            raise AssertionError("customer reached admin")
        promoted = subprocess.run(["php", "bin/promote-admin.php", email], capture_output=True, text=True, check=True)
        assert "promoted" in promoted.stdout
        assert "Dashboard" in get(browser, "/admin/")
        assert "Products" in get(browser, "/admin/products/")
        assert "Content" in get(browser, "/admin/content/")
        archive = get(browser, "/admin/legacy-comments/")
        assert "36 archived records" in archive and "read-only archive" in archive
        content_list = get(browser, "/admin/content/")
        about_id = re.search(r'href="/admin/content/(\d+)/">About us</a>', content_list, re.I)
        assert about_id
        about_editor = get(browser, "/admin/content/" + about_id.group(1) + "/")
        assert "Visible page sections" in about_editor and 'name="sections[' in about_editor
        review_admin = get(browser, "/admin/reviews/")
        row = review_admin[review_admin.index(email):]
        review_id = re.search(r'name="id" value="(\d+)"', row).group(1)
        approved = post(browser, "/admin/reviews/", {"_csrf": token(review_admin), "id": review_id, "status": "approved"}, "/admin/reviews/")
        assert "approved" in approved
        assert "controlled local review test" in get(browser, "/product/the-fresh-minimalism-tee/")
        comments_admin = get(browser, "/admin/comments/")
        comment_row = comments_admin[comments_admin.index(email):]
        comment_id = re.search(r'name="id" value="(\d+)"', comment_row).group(1)
        post(browser, "/admin/comments/", {"_csrf": token(comments_admin), "id": comment_id, "status": "approved"}, "/admin/comments/")
        assert "controlled local article comment" in get(browser, article_path)
        coupons = get(browser, "/admin/coupons/")
        created = post(browser, "/admin/coupons/", {"_csrf": token(coupons), "code": coupon_code, "kind": "fixed_cart", "amount": "25.00", "minimum_spend": "", "maximum_spend": "", "usage_limit": "2", "expires_at": "", "status": "active"}, "/admin/coupons/")
        assert coupon_code in created
        assert coupon_code in get(browser, "/admin/coupons/")
        cart = get(browser, "/cart/")
        applied = post(browser, "/cart/coupon/", {"_csrf": token(cart), "code": coupon_code}, "/cart/")
        assert coupon_code in applied and "−R25.00" in applied
        account = get(browser, "/my-account/")
        post(browser, "/account/logout/", {"_csrf": token(account)}, "/my-account/")
        login = get(browser, "/my-account/")
        remembered = post(browser, "/account/login/", {"_csrf": token(login), "email": email, "password": password, "remember_me": "1"}, "/my-account/")
        assert "Welcome, Smoke Test" in remembered
        session_cookies = [cookie for handler in browser.handlers if hasattr(handler, "cookiejar") for cookie in handler.cookiejar if cookie.name == "edaps_session"]
        assert session_cookies and session_cookies[0].expires and session_cookies[0].expires > time.time() + 25 * 86400
    finally:
        subprocess.run([r"C:\xampp\mysql\bin\mysql.exe", "-u", "root", "edaps_custom_dev", "-e", "DELETE FROM coupons WHERE code='" + coupon_code + "'; DELETE FROM product_reviews WHERE author_email='" + email + "'; DELETE FROM post_comments WHERE author_email='" + email + "'; DELETE a FROM customer_addresses a JOIN users u ON u.id=a.user_id WHERE u.email='" + email + "'; DELETE w FROM wishlists w JOIN users u ON u.id=w.user_id WHERE u.email='" + email + "'; DELETE a FROM audit_log a JOIN users u ON u.id=a.actor_user_id WHERE u.email='" + email + "'; DELETE FROM users WHERE email='" + email + "'"], check=True, capture_output=True)
    print("PASS: public routes, cart, wishlist, addresses, product review and article comment moderation, coupon admin, checkout gate, webhook rejection, account, admin access, remembered login")


if __name__ == "__main__":
    main()
