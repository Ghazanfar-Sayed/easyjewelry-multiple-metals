---
name: audit-log
description: Add an audit log (who added / edited / deleted / printed a document, what changed, before/after snapshot with red/green highlighting) for another legacy document type in this Laravel port — Classic UI (AdminLTE) and Filament. Use when the user asks for an "audit log" / "history" / "log" for a module such as Exchanges, Fixings, Orders, Journals, etc.
---

# Audit log for a legacy document type

Invoices, sales returns, purchase returns, bills (metal purchases), metal transfers and most other
documents already have one (`ls app/Services/*AuditService.php`). Metal transfers have no edit form
(Added / Deleted only) — don't build one. Every new one is a **thin subclass** of the invoice audit — never copy the diff,
formatting or views. Always build the **Classic UI first**, then Filament, then test through the
real POST handlers.

## 0. Explore before writing (do not skip)

For the document table `tbl_X` (+ `tbl_X_details`):

1. Schema: `database/schema/easyjewelry.sql` (`CREATE TABLE IF NOT EXISTS \`tbl_X\``) — header
   columns, type/tax/hedge flags, `party`, `currency`, `creator`/`salesman`/`purchaser`, whether
   `id` is AUTO_INCREMENT (bills are not: the number comes from `tbl_bill_number`).
2. Payments: `SHOW COLUMNS FROM tbl_transaction_currency` for `Xidpaid` / `Xidpaidvat`. A column
   referenced in code may **not exist** (e.g. `purchasereturnidpaidvat`) — the classic page then
   crashes on save; guard it with `Schema::hasColumn()` like the Filament writer does.
3. Every **write path** — grep `tbl_X'\)->(insert|insertGetId|where\(.*\)->(update|delete))`
   across `app/`. Typical set:
   - classic create/edit controllers `app/Http/Controllers/Pages/Enter*`, `Edit*` (several
     variants: `…1`, `…2`, `…wholesale`), and modal POST handlers `app/Http/Controllers/Modals/*`;
   - Filament writer (`app/Filament/Resources/<X>s/…Writer.php` / `Support/*Writer.php`) or a
     Filament page with its own `transfer()`-style static method;
   - deletes: `AjaxController::ajaxdelete` `case N:` **and** `App\Services\Deletion\LegacyDeleter`
     (`delete()` match, or the appended `deleteByType()` match for types 12, 25-36 — its closures
     don't receive `$userId`, pass it explicitly);
   - prints: `Pages/*Controller` + `Print/*Controller` (`?type=2` often means "the return" of the
     same print page — record the right log in each branch).
   - one-off scripts that write on GET (e.g. `/multipletransfermetal`) — hook them too, and make
     sure `ej:smoke` skips them.
4. No edit page or no print? List only the actions that exist in `ACTIONS`. Don't build an edit
   form just for the log — ask first.
5. Lines: does a line point at a **stable** barcode (`item_details_id` of an existing barcode →
   match like invoices, show barcode) or create barcodes that are **regenerated on edit** (→ match
   by `item_id|description`, `barcode => ''`)?

## 1. Core (service, diff, table, model, helpers)

| File | What |
|---|---|
| `app/Services/XAuditService.php` | `extends InvoiceAuditService`; override consts + `captureState()` + `headerFields()` (+ `lineIdentity()` when lines regenerate barcodes). |
| `app/Filament/Support/XAuditDiff.php` | `extends InvoiceAuditDiff { public const SERVICE = XAuditService::class; }` (override `LINE_FIELDS` only if the lines have other columns). |
| `database/migrations/2026_…_create_tbl_X_audit.php` | copy an existing audit migration, rename table/columns/index names; guard with `Schema::hasTable`. Run `php artisan migrate`. |
| `app/Models/XAudit.php` | plain model on `tbl_X_audit`, `$timestamps = false`. |
| `app/Support/helpers.php` | `captureXState($id)` / `recordXAudit($id, $action, $userId, $before = null)` next to the others (+ `use`). |

Service constants (see `InvoiceAuditService` for defaults):

```php
public const NOUN = 'Purchase return';          // "Purchase return added", titles, labels
public const PARTY_LABEL = 'Supplier';          // column label of party_name (Customer default)
public const AUDIT_TABLE = 'tbl_purchase_return_audit';
public const DOC_ID_COLUMN = 'purchasereturn_id';
public const DOC_DATE_COLUMN = 'purchasereturn_date';
public const DOC_REF_COLUMN = 'purchasereturnrefnumber';
public const HAS_PAYMENTS = false;              // hides the Payments section
public const HAS_LINES = true;                  // false hides the Items section
public const ACTIONS = ['Added', 'Edited', 'Deleted', 'Printed']; // only the ones that exist
public const TOTAL_LABEL = 'Total';             // list column; e.g. 'G.Weight' when there is no money
public const TOTAL_TYPE = 'amount';             // amount|weight|qty|rate (formatting of `total`)
```

`captureState()` returns: `id, ref, date, party_name, …header keys…, total, currency, branch_id,
branch_name, lines[], payments[]`. Line keys: `item_id` / `item_details_id`, `description`,
`barcode`, `purity, quantity, gweight, pweight, unit_making, total_making, subtotal, vat, total`.
Payments via `static::paymentRow($row, 'Payment' | 'VAT payment')`, plus
`'payment_states' => static::linkedPaymentStates($id, ['Xidpaid', 'Xidpaidvat'])` so `record()` also
logs them in the currency transaction audit (invoices and bills do; the key is never saved). Keep every value the header
fields reference; wrap in try/catch + `Log::error` like the others. `branch_id` decides who can
see the event (branch users only see their branch) — use the branch the list page scopes by.

## 2. Recording hooks

- **Added**: after the details/payments are written, inside the transaction:
  `recordXAudit($id, 'Added', $userId);`
- **Edited**: `$before = captureXState($id);` as the **first** statement in the transaction
  (before details are deleted), `recordXAudit($id, 'Edited', $userId, $before);` as the last.
  An edit with no field change records nothing (built in).
- **Deleted**: `$before = captureXState($id);` before deleting, `recordXAudit($id, 'Deleted',
  $userId, $before)` after deleting the head row — in **both** `AjaxController` and
  `LegacyDeleter` (add `int $userId = 0` to the delete method and pass it from the match).
- **Printed**: in the print controllers after the permission guard, only for this document type.
- Filament writers usually serve create **and** edit — hook the writer, not the pages.

## 3. Classic UI (first!)

- `app/Http/Controllers/Pages/XauditController.php` extends `InvoiceauditController`, overriding
  `auditConfig()` (service, diff, noun, plural, title, subtitle, `param` = query key,
  `listUrl`, `detailUrl`, `printUrl` (`null` when there is no printable document), `docTable`).
- `XauditdetailController` extends `InvoiceauditdetailController`, `auditConfig()` returns the list
  controller's config. The views `pages/invoiceaudit.blade.php` / `invoiceauditdetail.blade.php`
  are shared — do not create new views.
- Routes in `routes/web.php` next to the other audit routes; add `'xaudit' => 'tbl_X_audit'` to
  `SmokeTest::$idSources` (**before** any shorter key that is a substring of it).
- Sidebar `resources/views/layouts/app.blade.php`: `@if ($role == 1)` "X Audit Log" item at the end
  of the module's `nav-treeview`.
- List page: a Log button `url('/xaudit?param='.$id)` for `$role == 1`. Check the page JS first:
  DataTables `exportOptions` indexes and **hard-coded colspans** (viewbills subtotal rows) — if
  adding a column would break them, put the button inside an existing cell (Print cell).
- View page(s): an "Audit Log" `btn btn-info` in the content header, `@if ($role == 1)`.

## 4. Filament

`app/Filament/Resources/XAudits/` — generate from an existing one:

```bash
cd app/Filament/Resources && mkdir -p XAudits/Tables XAudits/Pages
for x in PurchaseReturnAuditResource.php Tables/PurchaseReturnAuditsTable.php Pages/ListPurchaseReturnAudits.php Pages/ViewPurchaseReturnAudit.php; do
  sed -e 's/PurchaseReturnAudit/XAudit/g; …group / label / slug / DOC_URL / DOC_TABLE…' PurchaseReturnAudits/$x > XAudits/${x/PurchaseReturnAudit/XAudit}; done
grep -rn "urchase" XAudits   # no leftovers
```

- Resource: `$navigationGroup` = the module's group from `AdminPanelProvider::GROUPS`, label, slug
  `x-audit`, `const TABLE`. Table: `SERVICE`, `DOC_URL` (`null` = no print link), `DOC_TABLE`.
- Module list table: `LegacyList::link('log', 'Log', fn ($r) => XAuditResource::urlForDocument((int) $r->id), 'info', Heroicon::OutlinedClock)->visible(Legacy::role() === 1)` first in `recordActions`.
- Module view page: `Action::make('log')->label('Audit Log')…->visible(fn () => Legacy::role() === 1)` in `getHeaderActions()`.
- README.md: one row in the legacy→Laravel table.
- Company-wide Audit Log (`/auditlog`, Filament `AuditLog` page): add one line to
  `App\Services\AuditTrail::SOURCES` (`'key' => [XauditController::class, XAuditResource::class]`);
  labels, columns and links come from the service / `auditConfig()`. The table must keep the
  standard audit columns (`id, <doc id>, action, user_id, branch, event_at, <doc date>, <ref>,
  party_name, total, currency_abb, summary`) — the page UNIONs them.

## 5. Verify (all inside a rolled-back transaction)

1. `php -l` every changed file, `php artisan migrate --force`.
2. Round trip through the **real HTTP handlers** with `php artisan tinker <script>` — template in
   `scripts/roundtrip_test.php` (logs in the test admin, POSTs the classic create + edit forms with
   a CSRF token, GETs the print page, deletes via `LegacyDeleter`, renders classic + Filament list
   and detail pages, prints the audit rows, then `DB::rollBack()`). Expect: 4 events (or the
   actions that exist), a readable edit summary, `audit-old`/`audit-new` on both detail pages.
   The dev DB may have no suitable document — create one through the enter form in the script.
   - Run tinker scripts from **PowerShell** (`php artisan tinker <path>`); under Git Bash with a
     pipe it can hang waiting for input — a killed run rolls back, but check with
     `information_schema.innodb_trx` that no transaction is left open.
   - Modal POST handlers live under `/modals/…` (`php artisan route:list --path=<name>`).
   - Pick fixtures that really exist (e.g. a non-barcode item with stock rows in the branches you
     use) and print the stock / barcode rows before and after — a query that returns no row
     silently tests item 0.
   - Rows in the audit table you did not create are real users' actions — never delete them.
3. `php artisan ej:smoke --only=<audit pages, module list/view/edit/enter pages, print pages>`.
4. Report: where it lives (classic + Filament), what is recorded from where, the test output,
   bugs found on the way (don't silently change behaviour — fix obvious crashes, ask otherwise),
   and that `php artisan migrate` is needed elsewhere. Don't commit unless asked.
