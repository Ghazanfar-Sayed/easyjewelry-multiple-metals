# Deploying to Hostinger shared hosting (Premium)

This app contains **both** user interfaces (the classic AdminLTE pages and the Filament panel at
`/admin`), so you deploy one Laravel application and get both. The original `ej/` PHP folder does
**not** need to be uploaded any more.

Everything below assumes the domain `example.com` and the Hostinger home directory
`/home/u123456`. Replace both with your real values (`echo $HOME` over SSH shows yours).

---

## 0. What the server must provide

| Requirement | Why | Where to set it |
| --- | --- | --- |
| PHP **8.3** or newer | `composer.json` requires `^8.3` | hPanel → Websites → Manage → PHP Configuration |
| Extensions: `intl`, `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `curl`, `fileinfo`, `zip` | `intl` is **mandatory** — the invoice/bill/voucher print pages spell amounts in words with `NumberFormatter` | hPanel → PHP Configuration → PHP extensions |
| MySQL or MariaDB database | the 55 `tbl_*` tables | hPanel → Databases → MySQL Databases |
| Cron jobs | backup e-mail + Shopify sync | hPanel → Advanced → Cron Jobs |
| SSH (included on Premium) | `composer install`, `artisan` | hPanel → Advanced → SSH Access |
| `max_execution_time` ≥ 120, `memory_limit` ≥ 256M | some legacy reports are slow by design | hPanel → PHP Configuration → PHP options |

No Node/npm build is needed: the classic UI loads its libraries from CDNs and Filament ships
pre-built assets (already committed in `public/js`, `public/css`).

---

## 1. Prepare the database

1. hPanel → Databases → create a database + user, note the name, user and password.
2. Import your current data:
   - **Existing legacy database** — if the old app already runs on this account, simply reuse that
     database. Nothing needs importing.
   - **Fresh import** — export the old database (or use `php artisan ej:backup --dump-only`, which
     writes `storage/app/backup.sql`) and import it through hPanel → phpMyAdmin.
3. Hostinger shared hosting runs **MariaDB**. The schema in `database/schema/easyjewelry.sql` has been
   made MariaDB-compatible, but the two Shopify triggers need the `TRIGGER` privilege on your
   database (granted by default for your own databases).

---

## 2. Upload the code

Laravel must serve from `public/`, and on a shared plan the document root of the main domain is fixed
to `public_html`. So the app lives next to it and `public_html` holds only the front controller.

Target layout:

```
/home/u123456/domains/example.com/
├── laravel/          ← the whole project EXCEPT the public folder
│   ├── app/ bootstrap/ config/ database/ resources/ routes/ storage/ vendor/
│   ├── artisan
│   └── .env
└── public_html/      ← the CONTENTS of the project's public folder
    ├── .htaccess
    ├── index.php     ← edited, see below
    ├── assets/ css/ js/ fonts/ plugins/ favicon.ico
```

Steps:

1. Zip the project locally **without** `node_modules` and (optionally) without `vendor`.
2. Upload the zip through hPanel → File Manager into `domains/example.com/`, extract it, rename the
   folder to `laravel`.
3. Move the contents of `laravel/public/` into `public_html/` (including the hidden `.htaccess`),
   then delete the now-empty `laravel/public`.
4. Edit `public_html/index.php` and point the two paths one level up into `laravel`:

   ```php
   require __DIR__.'/../laravel/vendor/autoload.php';
   $app = require_once __DIR__.'/../laravel/bootstrap/app.php';
   ```

   (In a default Laravel 11+ `index.php` these are the `vendor/autoload.php` and
   `bootstrap/app.php` lines; also update the `maintenance.php` line if present.)

5. Upload the attachments (about 135 MB, 213 files) to
   `laravel/storage/app/private/attachments/` keeping the sub-folders
   `bills, expenses, invoices, orders, parties, transactionsc, transactionsm`.
   Zip them locally and extract server-side — do not upload 213 files one by one.
6. Confirm the branding images are in `public_html/assets/logo/` and `public_html/assets/userdp/`,
   and the Zebra scripts in `public_html/plugins/BarcodePrinting/`.

---

## 3. Configure `.env`

Create `laravel/.env` from `.env.example` and set at least:

```dotenv
APP_NAME="Easy Jewelry"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://example.com
APP_KEY=                      # generate in step 4

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=u123456_easyjewelry
DB_USERNAME=u123456_ej
DB_PASSWORD=**********
DB_TIMEZONE="+04:00"

SESSION_DRIVER=file           # no extra tables needed
CACHE_STORE=file
QUEUE_CONNECTION=sync

MAIL_MAILER=smtp              # backup e-mails
MAIL_HOST=smtp.titan.email
MAIL_PORT=587
MAIL_SCHEME=tls
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS="..."
MAIL_FROM_NAME="Technova"

SHOPIFY_STORE_ID=...
SHOPIFY_ACCESS_TOKEN=...
SHOPIFY_API_VERSION=2025-10
SHOPIFY_WEBHOOK_SECRET=...
OPENAI_API_KEY=...

BRANCH_LIMIT=4
BACKUP_ENABLED=true           # false on dev machines
SHOPIFY_SYNC_ENABLED=true     # false on dev machines
```

`APP_DEBUG=false` matters: with it on, any error page would expose these credentials.

---

## 4. Install and prime (over SSH)

```bash
cd ~/domains/example.com/laravel

# only if you did not upload vendor/
composer install --no-dev --optimize-autoloader

php artisan key:generate          # writes APP_KEY (skip if you set one already)
php artisan migrate --force       # see the note below
php artisan filament:assets

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan filament:optimize
```

**About `migrate --force` on a database that already holds your data:** every `CREATE TABLE` uses
`IF NOT EXISTS`, so the only real change is adding `remember_token` to `tbl_user`. Take a database
backup in phpMyAdmin first anyway.

**Never** run `migrate:fresh`, `migrate:refresh` or `migrate:rollback` in production: the rollback of
the first migration drops all 55 tables.

If a `.env` value changes later, re-run `php artisan config:cache`.

---

## 5. Permissions

PHP runs as your own user on Hostinger, so the defaults usually work. If you get "failed to open
stream" or a blank page:

```bash
cd ~/domains/example.com/laravel
chmod -R 755 storage bootstrap/cache
```

---

## 6. Cron (backup + Shopify sync)

hPanel → Advanced → Cron Jobs, one entry, **every minute** if your plan allows it:

```
/usr/bin/php8.3 /home/u123456/domains/example.com/laravel/artisan schedule:run >> /dev/null 2>&1
```

Check the exact PHP binary path with `which php8.3` over SSH. If your plan enforces a longer minimum
interval (some shared plans only allow every 5 or 15 minutes), the scheduler still works; the backup
check and the Shopify availability sync simply run at that interval instead. Both jobs also run after
each page load via the `Housekeeping` middleware, exactly as the legacy app did.

---

## 7. Shopify webhooks

In the Shopify admin, repoint the two webhooks to the new domain:

- inventory levels → `https://example.com/webhooks/shopifyinventory`
- products → `https://example.com/webhooks/shopifyproduct`

They are verified with `SHOPIFY_WEBHOOK_SECRET`, so that value must match the webhook signing secret.

---

## 8. Smoke-test the deployment

1. Open `https://example.com/` and log in with an existing account.
2. Admins land on the daily report; the panel is at `https://example.com/admin`, and the rocket icon
   in the classic navbar and "Classic UI" in the panel user menu switch between the two UIs.
3. Check one of each: an invoice print page, a report, a create form, an attachment download.
4. Force-run the background jobs once to prove mail and the API work:

   ```bash
   php artisan ej:backup --force
   php artisan ej:shopify-sync
   ```

5. Watch `laravel/storage/logs/laravel.log` for the first day.

---

## Known constraints on shared hosting

- **Slow legacy reports.** The classic party balances page runs thousands of queries and takes
  minutes; the Filament version is paginated and much faster. If a page times out, raise
  `max_execution_time` in hPanel, or use the panel version.
- **Zebra label printing** talks to the Zebra Browser Print agent on `http://localhost:9100` from the
  browser. Over HTTPS some browsers block that as mixed content, and the agent must be installed on
  the PC doing the printing. This is the same limitation the legacy app had.
- **`vendor/` is large (about 250 MB).** Uploading a zip and running `composer install` over SSH is
  faster than transferring the folder.
- **Shopify pages call the live store** on every load and can take a while; a failing API call shows a
  notification rather than an error page.

---

## Updating later

```bash
cd ~/domains/example.com/laravel
php artisan down
# upload changed files, then:
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan filament:assets
php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan filament:optimize
php artisan up
```

Remember: any new feature must be implemented in **both** UIs (classic pages and the Filament panel).
