# MarvAce Store

PHP 8.2 and MariaDB storefront with server-rendered product pages, a shared shopping bag and Paystack checkout. Buy Now adds the selected item to the current bag and opens checkout.

## Local setup

Requirements currently verified locally: PHP 8.2 with `pdo_mysql`, `xml`, `dom`, `intl`, `fileinfo`, `mbstring`, and `curl`; MariaDB 10.4; Composer dependencies from `composer.lock`; and a local web server. Point the document root at `public/`.

1. Create a database named `marvace_store_dev` with UTF-8 support, or set a different database name in `.env`.
2. Copy `.env.example` to `.env` and set the local database connection. Keep `.env` private.
3. Run `composer install --no-dev --prefer-dist`, then `php bin/migrate.php`.
The catalog and private runtime data are managed separately from Git. For an existing MarvAce database, skip legacy import steps. To initialize a blank local store, run `php -S 127.0.0.1:8097 -t public public/router.php`. Configure contact and social links in Admin.

## Optional legacy import on a fresh database

4. Run `php bin/import-public.php "<path to supplied WordPress XML export>"`.
5. Run `php bin/import-product-taxonomy.php "<path to supplied WordPress XML export>"`, `php bin/import-post-tags.php "<path to supplied WordPress XML export>"`, then `php bin/seed-public-settings.php`.
   Run `php bin/refresh-editorial-pages.php` to replace the imported placeholder FAQ and unrelated theme/Shopify policy text with the EDAPS pages. This one-time command skips pages already changed in the admin.
6. Run `python scripts/extract-public-assets.py "<path to supplied hosting archive>"` if `public/media/wordpress` is absent.
7. Run `php -S 127.0.0.1:8097 -t public public/router.php` and open `http://127.0.0.1:8097/`.

The local build also has a separate private-data importer. Load the supplied SQL gzip into an isolated `edaps_legacy_source` database, run `php bin/import-legacy-private.php --apply`, verify the counts in `DATA_MIGRATION_REPORT.md`, then delete that temporary source database. The original gzip remains intact. The local destination now contains 148 legacy accounts, four addresses, one historical guest order, 820 archived comments/notes, and 16 preserved newsletter states. To create a separate administrator for local development, register a new account at `/my-account/` and run `php bin/promote-admin.php <that-email>` locally.

Run `python tests/smoke.py` with the local server running, then `php tests/CheckoutTest.php`. Additional focused tests are in `tests/`, including catalog editors, password and mail handling, archives, article comments, structured page sections, coupon scope, and the zero-total HTTP checkout. Run database-writing tests sequentially. The checkout test uses a fake gateway for payments and refunds and makes no external charge. A Paystack **test** key is required for a real hosted checkout test. Production keys are rejected when `APP_ENV` is not `production`.

The public content importer stops if products or pages already exist. This protects later admin edits from an accidental reimport. Replacing imported content requires a verified database backup and an explicit `--replace-existing` argument. Public store settings are inserted only when absent, preserving later shipping edits. The owner confirmed that shipping is free for South Africa and R10 for every other country; the footer email link uses `info@edaps.store`.

When Paystack is configured, schedule `php bin/reconcile-payments.php` every five minutes. It checks payments after their 30-minute review time, marks verified successes, restores reserved stock for verified terminal failures, and postpones unresolved or unavailable provider responses. It does not substitute for an end-to-end gateway test.

Also schedule `php bin/reconcile-refunds.php` every five minutes after configuring Paystack. Refunds are initiated from paid order pages in the admin and require provider confirmation before changing an order to refunded or restoring stock. An `unknown` refund needs manual review in Paystack by its reference before any retry.

Order and contact notices use a database outbox. Configure `MAILER_DSN` and schedule `php bin/send-mail.php` every minute to deliver it. Password recovery sends a one-hour, single-use link directly through the configured mail transport. No SMTP credentials have been supplied or externally tested. `null://null` is allowed for local transport tests and rejected in production.
