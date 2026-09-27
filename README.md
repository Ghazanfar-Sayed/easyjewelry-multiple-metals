# Easy Jewelry — Laravel edition

A complete port of the legacy procedural PHP application (`ej/`: AdminLTE 3 + jQuery + PDO) to
Laravel 13. Every legacy page, modal, AJAX endpoint, webhook, background job and database table has
an equivalent here, and the **database schema is unchanged** (`tbl_*` tables), so the existing data
works as is.

## Requirements

* PHP 8.3+, Composer, MySQL 8 (MariaDB works too)
* No Node build step is required: the front-end libraries are loaded from the same CDNs the legacy
  app used (`resources/views/partials/cdns.blade.php`).

## Setup

```bash
composer install
cp .env.example .env          # then edit DB_*, SHOPIFY_*, OPENAI_API_KEY, MAIL_*
php artisan key:generate
php artisan migrate           # creates all tbl_* tables + triggers (safe on an existing DB)
php artisan storage:link      # optional
```

To load an existing legacy database, either point `DB_DATABASE` at it (the migration only adds a
`remember_token` column to `tbl_user`) or import a legacy dump:

```bash
php artisan ej:import-backup /path/to/backup.sql --truncate
```

Serve with `php artisan serve` or a virtual host pointing at `public/`.

## Where things live

| Legacy | Laravel |
| --- | --- |
| `index.php`, `lockscr.php`, `signout.php` | `App\Http\Controllers\Auth\LoginController`, `resources/views/auth/*` — routes `/`, `/lockscr`, `/signout` |
| `config/main.php` | `App\Services\SiteConfig` (tbl_config row) + `config/legacy.php` (+ `.env`) |
| `includes/header.php` (layout, sidebar, global modals, shared JS) | `resources/views/layouts/app.blade.php`, `partials/global-modals.blade.php` |
| `includes/cdns.php`, `preloader.php`, `partybalance.php`, `barcodeprintingsetup.php` | `resources/views/partials/*` |
| `includes/features.php` (helper functions) | `app/Support/helpers.php` (same names, without the `$pdo` argument) |
| `includes/invoiceaudit.php` | `App\Services\InvoiceAuditService` (+ global `captureInvoiceState()` / `recordInvoiceAudit()`) |
| `includes/backup.php`, `downloadbackupnow.php`, PHPMailer | `App\Services\BackupService`, `App\Mail\BackupMail`, `php artisan ej:backup`, `/downloadbackupnow` |
| `includes/shopifysync.php`, Shopify curl calls | `App\Services\ShopifyService`, `php artisan ej:shopify-sync` |
| `includes/deletetokenauth.php`, `branchlimit.php` | `App\Http\Middleware\Housekeeping` (runs after each response) + scheduler (`routes/console.php`) |
| `login/*` (role check on `tbl_role.allowedurls`) | `App\Http\Middleware\EnsureAllowedUrl` |
| `<page>.php` | `GET /<page>` → `App\Http\Controllers\Pages\<Page>Controller@index`, `POST /<page>` → `store()`, view `resources/views/pages/<page>.blade.php` |
| `modals/<modal>.php` | `resources/views/modals/<modal>.blade.php` + `POST /modals/<modal>` → `App\Http\Controllers\Modals\<Modal>Controller@store` |
| `ajax/<name>.php` | `/ajax/<name>` → `App\Http\Controllers\Ajax\AjaxController::<name>()` |
| `webhooks/shopifyinventory.php`, `shopifyproduct.php` | `POST /webhooks/shopifyinventory`, `/webhooks/shopifyproduct` (`WebhookController`) |
| `downloadattachment.php`, `modals/modalattachment.php` upload | `AttachmentController` (`/downloadattachment`, `POST /modals/modalattachment`); files in `storage/app/attachments/` |
| `assets/logo`, `assets/userdp`, `plugins/BarcodePrinting`, `favicon.ico` | `public/assets/...`, `public/plugins/...`, `public/favicon.ico` |
| `tbl_*` tables | `App\Models\*` (one Eloquent model per table) — `database/schema/easyjewelry.sql` + migrations |

Old links keep working: any `/<page>.php?x=y` request is redirected to `/<page>?x=y`.

## New UI (Filament 5, Tailwind)

A Filament panel at **`/admin`** now covers the whole application; the classic AdminLTE/jQuery UI
remains fully available at its own URLs and is **not** being removed. Both share the same session,
users and role rules, so you can switch at any time: the rocket icon in the classic navbar opens the
panel, "Classic UI" in the panel's user menu goes back. Navigation groups and icons mirror the legacy
sidebar, and `/admin` lands on the Daily Report like the old app did.

In the panel:

* **Master data** — items, parties (with opening balances), accounts and sub accounts, branches,
  currencies, locations (with location checks), fields, reminders, users, roles, barcodes;
  general and backup settings; profile.
* **Documents** — invoices (retail/wholesale), bills (retail/wholesale, with per-piece barcodes),
  sales and purchase returns, metal exchanges, openings, stocktakings, currency and metal
  transactions, bank transfers, metal fixings, cheques, journals, orders: list, create, edit and
  read-only view pages.
* **Operations** — loans (repayments, dashboard), schemes (participants, payments), layaways,
  trading positions, metal transfers, change location, sales fixings, barcode label printing
  (Zebra Browser Print), print batches.
* **Reports** — daily report, party and account balances, chart of accounts, party and account
  statements, sales and purchase reports (4 tabs + 8 drill-downs), fixing report, VAT report and
  detail, stock aging, sold out, making PnL, assets and liabilities, balance sheets, company balance
  sheet, profit and loss, X report.
* **Print sheets** — `/admin/print/...` for invoices (3 layouts), bills, removed part, hedge
  vouchers, currency and metal vouchers, party and account statements. Plain CSS, A4, print dialog.
* **Shopify** — to be added, active, invalid, draft, sold, price check, price change (4 variants),
  sync inventory, product update and upload. Every write to the store is behind a confirmation.

Notes: figures on every report and document page were compared cell for cell against the classic
page for the same ids. Legacy quirks and bugs were reproduced on purpose and are documented in the
code. The heaviest lists are paginated in the panel (with an "All" option); the classic pages keep the
legacy show-everything behaviour.

* Panel: `app/Providers/Filament/AdminPanelProvider.php` (`GROUPS`, `GROUP_ICONS`; `LEGACY_LINKS` is
  now empty because nothing is classic-only any more).
* Code: `app/Filament/Resources/*`, `app/Filament/Pages/*`, formulas in `app/Filament/Support/*Math.php`,
  print pages in `app/Http/Controllers/Print` + `resources/views/print`; conventions in
  `FILAMENT_GUIDE.md`, `FILAMENT_FORMS_BRIEF.md`, `FILAMENT_PAGES_BRIEF.md`.
* Access rules: `App\Support\LegacyAccess` (admin everything, other roles `tbl_role.allowedurls`).

## Deploying

See **`DEPLOYMENT.md`** for a step-by-step Hostinger shared-hosting deployment (PHP/extension
requirements, the `public_html` layout, `.env`, migrations, cron, Shopify webhooks and smoke tests).

## Configuration (`.env`)

* `DB_TIMEZONE=+04:00` and `APP` timezone `Asia/Dubai` (legacy `date_default_timezone_set`).
* `SHOPIFY_STORE_ID`, `SHOPIFY_ACCESS_TOKEN`, `SHOPIFY_API_VERSION`, `SHOPIFY_WEBHOOK_SECRET`
* `OPENAI_API_KEY` (Shopify product description generation)
* `MAIL_*` (backup e-mails), `BRANCH_LIMIT` (max branches, default 4)
* `BACKUP_ENABLED` / `SHOPIFY_SYNC_ENABLED` — set to `false` on development machines so no
  backup e-mails are sent and the live Shopify store is not updated.

## Scheduled jobs

Add `* * * * * php /path/to/artisan schedule:run` to cron. The scheduler runs the backup check
hourly and the Shopify availability sync every five minutes (the legacy app did both on page load;
the `Housekeeping` middleware still does that after each response as a fallback).

## Useful commands

```bash
php artisan ej:smoke            # render every page as an admin and report errors (read-only)
php artisan ej:backup --force   # dump + e-mail the database now
php artisan ej:backup --dump-only
php artisan ej:shopify-sync
php artisan ej:import-backup backup.sql --truncate
```

## Roles

`tbl_role.allowedurls` still holds the legacy file names (`createinvoice.php,...`); the middleware maps
`/createinvoice` to `createinvoice.php` when checking. Role 1 = admin (everything), 2 = salesman,
3 = Shopify user — the post-login landing page depends on the role exactly as before.
