# Legacy sync log

Newest first. One entry per sync. **Why this file exists:** `../ej` is not updated when the user
pastes newer legacy files into a chat, so `git -C ../ej show HEAD:<file>` stays the *old* baseline and
the next diff of the same file will show these changes again. Before implementing a diff hunk, check
here (and grep the marker) whether it is already ported.

Entry format: legacy file → what changed → where it went (Classic / Filament) → grep marker.

---

## 2026-10-17 — wholesale invoice print sheet + wholesale/retail toggle

Source: one print template pasted in chat (not committed to `../ej`, no file name given). It is the
sales-invoice twin of `billremovedpart.php` page 1 / `hedgevoucher.php`: reads `tbl_invoice`
(`tbl_sales_return` for `?type=2`), prints the gross/pure weight + making breakdown, the six amount
totals and the Debited / Credited amount-in-words block. Nothing in `../ej` matches it, so there was
no baseline to diff — it was ported as a new sheet.

| Change | Classic | Filament / print | Marker to grep |
|---|---|---|---|
| New wholesale sheet of a sales invoice | `pages/invoicewholesale.blade.php`, served by `Pages\InvoiceController` on `?layout=wholesale` (+ its `dueDate()`) | `print/invoice-wholesale.blade.php`, `Print\InvoiceController::wholesaleData()` on `?layout=wholesale` | `invoice-wholesale`, `layout=wholesale` |
| Button on the retail sheet to print it wholesale | "WHOLESALE" button in the controls bar of `pages/invoice.blade.php` | "Wholesale" toolbar link in `print/invoice.blade.php` (`@push('toolbar')`) | `pt('Wholesale')` |
| Button on the wholesale sheet to go back to retail (normal) | "RETAIL" button in its controls bar | "Retail" toolbar link | `pt('Retail')` |
| STAMP / Paid toggles on the wholesale sheet, as on the retail one | `#stampbtn` / `#paidbtn` in `pages/invoicewholesale.blade.php` (`stampurl('logo')`) | same two buttons in `print/invoice-wholesale.blade.php` (`stampurl($stamppath)`, `stamppath` from `wholesaleData()`) | `stamp-area` |
| Printed labels | `lang/fa/print.php`: `Total Invoice Amount`, `Wholesale`, `Retail` | same file | `Total Invoice Amount` |

Decisions / notes:
* **One route, two sheets.** The wholesale sheet hangs off the existing `/invoice` and
  `/admin/print/invoice/{id}` on `?layout=wholesale` instead of getting a route of its own. The pasted
  template guards on `in_array("invoice.php", $allowedurls)`, and `EnsureAllowedUrl` derives the legacy
  file name from the *path*: a new `/invoicewholesale` route would have been "invoicewholesale.php",
  which no existing role has, so the button would redirect every non-admin to `/`. `?layout=wholesale`
  keeps both sheets under the `invoice` print permission and mirrors the existing `?layout=1` / `?layout=2`.
* `?type=2` still redirects to the (Tax) Credit Note on both routes, so the template's
  `salesreturntype == 1` branch is unreachable; kept in both views (as in `print/hedge-voucher.blade.php`)
  with a comment.
* **Legacy quirk kept** (flagged to the user): the gold-rate line prints
  `metalgrate / usd_aed_rate` under an "AED" prefix, although `metalgrate` is already the AED gram rate —
  the printed figure is really USD/g. One-line fix if wanted: print `$rowinvoice->metalgrate` (what
  `billremovedpart.php` / `hedgevoucher.php` do). A `usd_aed_rate` of 0 would be a fatal division in
  PHP 8, so both views guard it.
* **Deliberate deviation from legacy:** the template hard-codes
  "Gilda Chain Precious Metal Products Manufacturing L.L.C." under the logo; both views print
  `$company_name` from Settings > General instead. Do not re-hard-code it on a future sync.
* Port-era conventions carried over: `pt()` / `pdate()`, `PrintLocale::vat()` / `arabic()` guards on the
  Tax Invoice heading, the party TRN and the FTA declaration, logical CSS (`float: inline-start`,
  `border-inline-start`, `margin-inline-start`, `text-align: start`), `@section('print-document')` on the
  classic sheet (neutralises AdminLTE's Bootstrap print rules), no CDN in the `print/` view.
* The pasted template has no stamp; the STAMP / Paid toggles of the retail sheet were carried over to the
  wholesale one so both sheets behave the same. Both stamps are absolutely positioned inside a zero-height
  `.stamp-area` after the item table, so switching either on never reflows the sheet onto a second page,
  and the legacy `#paidstamp { visibility: inherit !important }` is deliberately absent (as on the retail
  sheet) — do not re-add it. Layouts 1 and 2 and the retail sheet's own markup are otherwise untouched.

Verification: 64 data-driven checks (classic + Filament print, English and Persian) against the MySQL dev
DB, rows inserted and rolled back; `php artisan view:cache`; `ej:smoke --only=invoice,invoice1,invoice2,viewinvoices,hedgevoucher`
(0 failures); both sheets rendered to PDF — one A4 page each (595 x 842 pt), also with both stamps on
(image count 5 -> 8, so the stamps reach the print output and are gone when toggled off).

## 2026-10-15 — port-only change (not a sync): add a party to several branches

**Deliberate deviation from legacy (user request):** the Add Party branch is a multi-select with
"All Branches"; the party is inserted once per chosen branch (own id, same details, own balance),
skipping branches that already have that contact number + currency (`Party::createInBranches()`,
like the unused legacy `modaladdparty1.php`). The Edit Party branch, read-only in legacy, can be
changed while the party has no records in it (`Party::branchLocked()`). Every other page still sees one
branch per party row. When a later legacy file still uses the old code, keep the port's version:

| Legacy code | Port keeps |
|---|---|
| single `branchaddparty` select + one `insert` in `modaladdparty.php` | `branchaddparty[]` multi-select (selectize, `ALL_BRANCHES` = 0) + `Party::chosenBranches()` / `createInBranches()` in `ModaladdpartyController` |
| read-only `brancheditparty` in `modaleditparty.php` | editable select, locked by `viewparties` from `ajaxedit` type 5 `branchlocked`; `ModaleditpartyController` checks `Party::branchLocked()` |

Markers to grep: `createInBranches(`, `branchlocked`.

---

## 2026-10-13 — port-only change (not a sync): salesmen table

**Deliberate deviation from legacy (user request):** the invoice "Salesman" is a `tbl_salesman` row
(`App\Models\Salesman`, Users > Salesmen in both UIs), no longer a user. When a later legacy file still
uses the old user-based code, keep the port's version:

| Legacy code | Port keeps |
|---|---|
| `fetchselectuser($sessionbranch)` / role-2 `<option>` in the salesman `<select>` of `createinvoice*.php`, `editinvoice*.php`, `viewinvoice*.php` | `fetchselectsalesman($sessionbranch, …)` (create pages pass `defaultsalesman($sessionbranch)`) |
| `$('#invoicesalesman').val(<?php echo $userid ?>)` on the create pages | nothing (server-side `selected`) |
| `fetchusername($pdo, $row['salesman'])` (invoice / print / report pages) | `fetchsalesmanname($row->salesman)` |
| `$userid != $row['salesman']` guards, `salesman = $sessionroleforsalesman` list filters | `creator` / `Legacy::sessionRoleForCreator()` |
| `salesreportbysalesman*.php` looping `tbl_user` | loops `tbl_salesman` (`id`, `name`) |

Markers to grep: `fetchsalesmanname(`, `fetchselectsalesman(`, `tbl_salesman`.

---

## 2026-10-12 — uploads newer than `../ej` HEAD `d7e9530`

Source: 8 files pasted in chat (not committed to `../ej`). Baseline: `git -C ../ej show HEAD:<file>`.

| Legacy file | Change | Classic | Filament / print | Marker to grep |
|---|---|---|---|---|
| `branch.php` | Total Making column (Σ unitmaking × gweight of available barcodes, 0 for non-barcoded); purity (pweight / gweight) on every karat total and the grand total; "Check Purity Accuracy" button + modal (OK / X against 18 → 0.750, 21 → 0.880, 22 → 0.920, 24-995/999/9999 → 1.000) | `Pages/BranchController` (`EXPECTED_PURITY`, `purityMatches()`), `pages/branch.blade.php` | `Filament/Pages/BranchStock` (`purityAccuracy` action), `filament/pages/branch-stock*.blade.php` | `purityAccuracyModal`, `EXPECTED_PURITY` |
| `enterbill.php` | Next disabled until a party is chosen (button `disabled` at load, click guard, `validatebutton()` party check) | `pages/enterbill.blade.php` | not needed — `BillForm` party is `->required()` | `Party must be selected` |
| `enterbillwholesale.php` | `validatebutton()` keeps Next disabled while no party | `pages/enterbillwholesale.blade.php` | not needed (same reason) | `$('#party').val() == null` |
| `generalset.php` | Remove Logo / Wide Logo / Arabic Wide Logo / Favicon buttons (delete file, id → 0; disabled when nothing uploaded); unlink only when the id is set; JS `$(this).val` → `$(this).val()` | `Pages/GeneralsetController` (`REMOVE_LOGO_BUTTONS`, `logoUploaded()`), `pages/generalset.blade.php` | `Filament/Pages/GeneralSettings::removeAction()` (keyed `remove*-actions`) | `remove_logo`, `removeAction(` |
| `includes/header.php` | Navbar: 18K / 21K / 24K rate boxes ("remembered in this browser" → localStorage `ej_rate_18k`…); 3 nearest upcoming reminders (`tbl_reminder`, date ≥ today, "Today" / "1 Day" / "N Days", "No memo", grey "No Reminder" slots, hidden < 1100px). Sidebar unchanged. | `layouts/app.blade.php` | none — the Filament topbar has no legacy rate boxes | `nearest-reminder-btn`, `purity-rate` |
| `invoice.php` | "T" button removed, "Paid" button added (`assets/paid1.png` centred between the two customer messages, toggled with `visibility`); headings QTY / Amount; stamp always `assets/logo.png` (no per-branch logo / logo1); A4 `@page`, page breaks, KYC footer pinned to the bottom of page 2; missing barcode → line weight, missing item → no "K"; dead `if(true)…else` branches dropped | `Pages/InvoiceController`, `pages/invoice.blade.php`, `lang/fa/print.php` (`QTY`) | `Print/InvoiceController::defaultData()` (`missingRowGuards`, invoice2 untouched), `print/invoice.blade.php` | `paidstamp`, `kyc-footer` |
| `viewbills.php` | Numerical filter box (column, =, ≥, ≤, between, Reset) via `$.fn.dataTable.ext.search` | `pages/viewbills.blade.php` | `BillsTable::numericFilter()` | `numFilterCol`, `numericFilter(` |
| `viewinvoices.php` | none (identical after normalisation) | — | — | — |

Decisions / notes:
* `public/assets/paid1.png` was not uploaded at first — a generated placeholder was used, then replaced the
  same day with the user's real image (211×103 PNG, white background).
* **Deliberate deviation from legacy (user request):** the legacy print CSS had
  `#paidstamp { visibility: inherit !important; }`, which printed the Paid stamp even when Paid was off.
  Removed from `pages/invoice.blade.php` and `print/invoice.blade.php` — do not re-add it on a future sync.
* **Second deliberate deviation (user report: "aligned left" + "KYC between two pages"):** legacy
  `.page:last-child { page-break-after: auto }` matched both pages (each `.page` is alone in its `.book`), so
  nothing forced the KYC onto its own sheet. Replaced in both invoice prints by `.kyc-page { break-before: page }`
  and `.page { break-after: auto }`. Root cause of the shrink: `adminlte.min.css` (Bootstrap 4 print rules
  `body{min-width:992px!important}`, `@page{size:a3}`) — neutralised in `layouts/print.blade.php` for every
  `print-document` page. Measured with `scripts/pdf_layout.py`: hr 431 pt → 538 pt, 2 sheets.
* "invoice.php for SGM" (pasted later the same day) is identical to the `invoice.php` above — nothing to port.
  Its Arabic thank-you line is hard-coded to Al Wahdah Jewellers in both legacy and port.
* Legacy quirk kept (documented in the view): the viewbills filter's typing formatter uses
  `parts.join('')`, which drops the decimal point while typing. The Filament filter accepts decimals.
* `modals/modalchangedisplaypicture` and `generalbac` still have the old `$(this).val != ""` bug — they were
  not part of this upload.
