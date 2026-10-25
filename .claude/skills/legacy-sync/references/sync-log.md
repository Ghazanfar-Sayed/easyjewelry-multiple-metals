# Legacy sync log

Newest first. One entry per sync. **Why this file exists:** `../ej` is not updated when the user
pastes newer legacy files into a chat, so `git -C ../ej show HEAD:<file>` stays the *old* baseline and
the next diff of the same file will show these changes again. Before implementing a diff hunk, check
here (and grep the marker) whether it is already ported.

Entry format: legacy file → what changed → where it went (Classic / Filament) → grep marker.

---

## 2026-10-25 — Gold ledger: the Classic report pages (Reports > Gold Ledger)

Source: **no legacy source — port-era feature** (README "Gold ledger", Reports). Six Classic pages with
no legacy file (`Pages\GoldLedgerReportController` is their base; Filament twins in
`app/Filament/Pages/Reports/GoldLedger`). Only the entry points below live in ported files; a re-port of
them must keep the marked lines.

| Change | Classic | Marker to grep |
|---|---|---|
| Pages `/goldtradingpnl`, `/goldmakingpnl`, `/goldinventoryvaluation` (+ POST "Save snapshot"), `/goldbusinesssummary`, `/goldobligations`, `/ledgerreconciliation` (admin only) | `routes/web.php` (allowed.url group, after `tradingprofitandloss`); `Pages\Gold*Controller`, `Pages\LedgerreconciliationController`; views `pages/gold*.blade.php`, `pages/ledgerreconciliation.blade.php`, `pages/partials/gold-ledger-*.blade.php` | `Reports > Gold Ledger` |
| Page access: each key aliased to `profitandlosssheet.php` (`ALIASES` is now `public`); `ledgerreconciliation` is in `Permissions::ADMIN_ONLY_PAGES` | `Middleware\EnsureAllowedUrl::ALIASES`, `Support\Permissions` | `Gold Ledger` |
| Classic links to an aliased page are no longer disabled for a role that may open it (`classicRules()` reads `ALIASES`; admin-only pages never) | `Support\LegacyAccess::classicRules()` | `aliased to` |
| Sidebar: a "Gold Ledger" group under the Reports section (`$nav['goldledger']` + one flag per page, `$section['reports']`) | `layouts/app.blade.php` (port of `includes/header.php`) | `PORT-ERA ADDITION (Gold Ledger reports` |
| AJAX `ajax/ajaxgoldledgerlayers?event=` (FIFO / making cost layers of a P&L line) and `ajax/ajaxgoldledgermovements?party=&metal=&todate=` (obligation movements) | `Ajax\AjaxController` (end of class), `routes/web.php` ajax group | `PORT-ERA ADDITION (gold ledger reports` |
| Tests | `tests/Feature/GoldLedger/ClassicReportsTest.php` | `ClassicReportsTest` |

---

## 2026-10-25 — Gold ledger: the Classic document writers post to the ledger

Source: **no legacy source — port-era feature** (the gold FIFO cost ledger, `App\Services\GoldLedger`).
Every Classic writer of a ledger document calls `GoldLedger::sync(SourceType::X, $id)` as the **last
statement inside its `DB::transaction`**, after the document's rows (and on delete, after the deletes).
A re-port of any page below must keep that line inside the closure, or the ledger silently drifts until
`ej:ledger-verify --repair`.

| Change | Classic | Filament / print | Marker to grep |
|---|---|---|---|
| Invoices (`INVOICE`) | `Pages\CreateinvoiceController`, `Createinvoice1Controller`, `Createinvoice2Controller`, `CreateinvoicewholesaleController`, `EditinvoiceController`, `Editinvoice1Controller`, `Editinvoice2Controller` | (Filament agent) | `PORT-ERA ADDITION: gold ledger` |
| Bills (`BILL`) | `EnterbillController`, `Enterbill1Controller`, `EnterbillwholesaleController`, `EditbillController`, `EditbillwholesaleController` | — | same |
| Sales / purchase returns (`SALES_RETURN` / `PURCHASE_RETURN`) | `EntersalesreturnController`, `Entersalesreturn1Controller`, `Entersalesreturn2Controller`, `EditsalesreturnController`, `EnterpurchasereturnController`, `EditpurchasereturnController` | — | same |
| Exchanges / metal vouchers (`EXCHANGE` / `VOUCHER`) | `ExchangemetalController`, `EditexchangemetalController`, `EntertransactionmController`, `EdittransactionmController`; `AjaxController::ajaxsetpartymetalexchange` (now in a transaction) | — | same |
| Fixings (`FIXING`) — **a transaction was added** | `FixmetalController::store`, `EditfixingController::store` (insert/update + audit + hook in one `DB::transaction`) | — | `the transaction, for the gold ledger hook` |
| Piece re-weighing after a save | `BarcodeitemsshowController`, `Barcodeitemsshow1Controller` (bill / exchange / sales return; an opening is not reposted here) | — | `$ledgerType` |
| Deletes | `AjaxController::ajaxdelete` types 5 (`PARTY_OPENING`), 9, 11, 14 (`OPENING`), 16, 17, 19, 21, 22 — type 19 reposts a hedge fixing's invoice / bill (`FixingMapper::owner()` read before the delete); type 42 is `LegacyDeleter`'s | — | `PORT-ERA ADDITION: gold ledger` |
| Refusal (ledger live) | `bootstrap/app.php` renders `LedgerRefusedException`: ajax → JSON 422 `{ledger, title, message}` shown by `partials/ledger-refusal.blade.php` (included in `layouts/app.blade.php` after `partials.closing-date`); a form → `swal_redirect()` back with input (`partials/swal`) | Livewire requests fall through (`X-Livewire`) | `LedgerRefusedException`, `ledger-refusal` |
| Tests | `tests/Feature/GoldLedger/ClassicHooksTest.php` | — | `ClassicHooksTest` |

Decisions / notes:
* **Never catch `LedgerRefusedException` in a writer.** Several writers wrap their transaction in
  `try { … } catch (QueryException)`; the refusal is a `RuntimeException`, so it passes through, the
  transaction rolls back and the handler answers — nothing of the document is saved.
* The invoice memo autosave (`ajaxupdateinvoicememo`) is **not** hooked: the memo is not part of any
  posting, so a sync there would always be a no-op.

---

## 2026-10-25 — Gold ledger master data: item metal, opening cost per pure gram, party opening hook

Source: **no legacy source — port-era feature** (the gold FIFO cost ledger, `App\Services\GoldLedger`).
The ledger needs two legacy-table columns the legacy app never had (migration
`2026_10_26_000100_add_ledger_columns_to_legacy_tables.php`) and a `GoldLedger::sync()` call in every
writer of the master data it reads. A re-port of any file below must keep the marked lines.

| Change | Classic | Filament | Marker to grep |
|---|---|---|---|
| Item metal (`tbl_item.metal`, `ItemMetal::OPTIONS`) — add: "Auto" (blank) = `ItemMetal::derive()` of karat / description / purity | `Modals\ModaladditemController`, `modals/modaladditem.blade.php` (`metaladditem`) | `Items\Schemas\ItemForm` (`metal`, blank = derive in `Item::booted()` `creating`) | `gold ledger metal` |
| Item metal — edit: blank keeps the stored metal; refused once live with ledger rows (`Item::metalLocked()`, `Item::METAL_LOCKED_MESSAGE`) | `Modals\ModaledititemController` (swal), `modals/modaledititem.blade.php` (`metaledititem`), filled by `pages/viewitems.blade.php` + `pages/branch.blade.php` (`$('#metaledititem')`) | `ItemForm` `->rule()` on `metal` (form error) | `gold ledger metal`, `metalLocked` |
| Item list: metal column + filter; item audit shows the metal | `ItemAuditService` (`metal` snapshot key + header field) | `Items\Tables\ItemsTable` | `ItemMetal::label` |
| Opening cost per pure gram (`tbl_opening.cost_per_pure_gram`, blank = NULL = book rate), hint "Blank = the gold rate on the books for the opening date" | `Pages\OpenmetalController`, `Pages\EditopeningController`, `pages/openmetal.blade.php`, `pages/editopening.blade.php` (`costperpuregram`, own AutoNumeric, min 0) | `Openings\Schemas\OpeningForm` (`cost_per_pure_gram`, `headerTotals()` → `costPerPureGram()`); opening audit shows it (`OpeningAuditService`) | `gold ledger opening cost` |
| `GoldLedger::sync(SourceType::OPENING, $id)` last in the save transaction | `OpenmetalController::store()`, `EditopeningController::store()` | `CreateOpening::handleRecordCreation()`, `EditOpening::handleRecordUpdate()` | `PORT-ERA ADDITION: gold ledger —` |
| `GoldLedger::sync(SourceType::PARTY_OPENING, $partyId)`; the write is now inside a `DB::transaction` (legacy ran it bare) | `Modals\ModaleditpartyopeningController`, `Pages\UpdateopeningController` (one transaction per party) | `Parties\Actions\PartyOpeningAction` | `PARTY_OPENING` |
| Tests | `tests/Feature/GoldLedger/MasterDataTest.php` | same | `MasterDataTest` |

Decisions / notes:
* Opening **deletes** (`AjaxController::ajaxdelete`, `App\Services\Deletion\LegacyDeleter`) are hooked with the
  other delete paths, not here. `PartyopeningsController` and the Filament `PartyOpenings` page only read the
  balances; no party add / edit form writes `metal_opening_balance` (new parties take the column default).
* The metal lock looks at any `tbl_ledger_layer` / `tbl_ledger_event` row of the item (reversed ones too) and only
  once `GoldLedger::enforcing()` — before go-live the rebuild reads every item again, so it may change freely.
* `GoldLedger::sync()` may throw `LedgerRefusedException` once live; no writer catches it, so the save rolls back.
  Classic forms get the swal from the handler in `bootstrap/app.php`; the Filament pages that save (or mount
  `PartyOpeningAction`) use `App\Filament\Support\ReportsLedgerRefusal`: `CreateOpening`, `EditOpening`,
  `EditParty`, `ListParties`.

---

## 2026-10-21 — fix: a Blade directive inside a JS comment broke the three wholesale pages

Source: **no legacy source** — a defect in the port, introduced by commit `efba938` (the barcode
half of Metal Revaluation), which added the same 5-line modal fix to `enterbillwholesale`,
`editbillwholesale` and `viewbillwholesale`. Found while investigating a user report that
"enterbillwholesale has problem".

| Change | Classic | Filament / print | Marker to grep |
|---|---|---|---|
| Removed the directive from the JS comment | `pages/enterbillwholesale.blade.php`, `pages/editbillwholesale.blade.php`, `pages/viewbillwholesale.blade.php` | — | `before the content section` |
| Dropped the duplicated modal move | same three (a `prependTo()` and an `appendTo()` of the same element, back to back) | — | `entersubdetailsmodal` |
| Regression guard | `tests/Feature/BladeDirectiveInJsCommentTest.php` | — | `BladeDirectiveInJsComment` |

Decisions / notes:
* **Blade does not know what a JavaScript comment is.** The three pages carried
  `// modals through the layout's modal stack, which comes BEFORE @yield('content') - so the modal`
  inside their `<script>` block. Blade compiled that `@yield('content')` and re-rendered the WHOLE
  content section into the middle of the script, so every line of JavaScript after it rendered as
  **plain text on the page** and nothing on the page worked — no row could be added, no total
  calculated, no sub-details modal opened.
* **Nothing detected it.** The response is valid HTML with a 200, so `ej:smoke` passed all three
  pages, there is no exception and no log line. That is why the new test is **static** (it scans the
  Blade source) rather than a render assertion: it costs nothing and catches the cause, not a
  symptom.
* The guard flags `@word(` inside a `//` comment only. A directive is dangerous precisely when
  Blade recognises it, and the damaging ones take an argument list — so requiring the opening
  parenthesis keeps CSS (`@page`, `@media`), prose ("the `@php` block" in `invoicetemplate`) and
  email addresses out of it. Verified by reintroducing the original line and watching it fail.
* **The duplicated modal move** was a second bug in the same five lines: `prependTo()` immediately
  followed by `appendTo()` on `#entersubdetailsmodal`. Only the second had any effect. `prependTo()`
  is the one kept, because `EnterSubDetailsModalInFormTest` keys on it as its "shape (b)".
* Rule of thumb for any future comment in a pushed `<script>` block: describe the directive, never
  spell it. The replacement comment says "the content-yield directive" and warns the next reader.

---

## 2026-10-21 — Metal Revaluation: non-barcoded stock (and a making rate for it)

Source: **no legacy source — port-era feature.** The Non-Barcodes half of the same client spec the
barcode half (entry below) was built from. The blocker was that non-barcoded stock had no making
charge anywhere in the app: `tbl_item_barcode` carries `unitmaking`, `tbl_item_nonbarcode` carried
only `rem_qty / rem_gweight / rem_pweight`. A later re-port of any stock-moving legacy page must
expect the extra column and the blend call described below.

| Change | Classic | Filament / print | Marker to grep |
|---|---|---|---|
| Making rate on non-barcoded stock | migration `2026_10_21_000200_add_unitmaking_to_tbl_item_nonbarcode.php` (+ the `(item_id, branch)` index the table never had) | same table | `tbl_item_nonbarcode`, `unitmaking` |
| The two shared helpers | `fetchnonbarcodemakingrate()`, `nonbarcode_blend_rate()` in `app/Support/helpers.php` | same (global helpers) | `nonbarcode_blend_rate` |
| Non-barcoded revaluation grid | `Pages\MetalrevaluationnonbarcodeController` + `pages/metalrevaluationnonbarcode.blade.php`, routes `GET/POST /metalrevaluationnonbarcode` | `Pages\CreateNonBarcodeRevaluation` + `filament/resources/metal-revaluations/pages/create-non-barcode.blade.php`, resource page `create-non-barcode` | `revalitemid`, `revalnbnew` |
| Writer: real old figures, making-only lines, rate written at posting | `MetalRevaluationWriter::nonBarcodeLine()` + the non-barcode branch of `post()` | shared — one writer for both UIs | `KIND_NONBARCODE` |
| Stock-in carries its line's making | ~40 write sites across bills / openings / sales + purchase returns / exchanges / invoices / transfers / metal transactions, plus the 4 shared funnels | same funnels (`ExchangeMath`, `BillWriter`, `InvoiceSaver`, `SalesReturnWriter`, `PurchaseReturnWriter`, `TransferMetal`, `CreateTransactionMetal`) | `nonbarcode_blend_rate` |
| Kind + Qty on the shared document pages | `pages/viewmetalrevaluation.blade.php`, `pages/metalrevaluationreport.blade.php` (`pt('Kind')` / `pt('Qty')`, tfoot colspan 3 → 5), Kinds column on `pages/viewmetalrevaluations.blade.php` | `Pages\ViewMetalRevaluation` infolist, `Tables\MetalRevaluationsTable` (`withCount`) | `Non-barcode`, `kinds` |
| Reports count non-barcoded making | `BranchController`, `Balancesheet1Controller` | `Pages\BranchStock`, `Pages\Reports\BalanceSheet` | `fetchnonbarcodemakingrate` |
| 12th source in the availability helper | `fetchavailabilitynonbarcodes()` | shared | `twelfth source` |
| Dev fixture | `php artisan ej:seed-nonbarcode-stock` (`App\Console\Commands\SeedNonBarcodeStock`) | — | `NB-STOCK-FIXTURE` |

Decisions / notes — the ones that will bite a future re-port:

* **ONE column, the rate, not the amount.** `tbl_item_nonbarcode.unitmaking` mirrors
  `tbl_item_barcode` exactly: the rate is stored, the amount is always derived as
  `unitmaking * rem_gweight`. A `totalmaking` column was considered and rejected — on a *running
  balance* that is a live figure, and the house rule ("a making amount is never stored") exists
  precisely so a live amount cannot go stale against the weight beside it. A separate
  `tbl_item_making_rate` table was also rejected: every report needing a non-barcode making total
  has to reach `rem_gweight` anyway, so it would have added a join and a second write path without
  removing one. **The earlier code comments promising "release 3, tbl_item_making_rate" are gone.**
* **The rate must be read as an AGGREGATE.** The column is per row while the fact is per
  item + branch, and the legacy delta rule leaves a second signed-delta row behind whenever it
  cannot adjust in place. So making is `SUM(unitmaking * rem_gweight)` and the rate is its weighted
  average. The invariant that keeps this exact: `post()` SETs one uniform rate across every row of
  the pair, **after** the weight delta, so a row `adjustNonBarcodeStock()` has just inserted is
  covered too. `adjustNonBarcodeStock()` itself was left byte-identical to its `ExchangeMath` twin —
  the rate is the caller's business, not the legacy rule's.
* **`nonbarcode_blend_rate()` is its own statement and must stay one.** MySQL evaluates UPDATE
  assignments left to right, so folding the blend into a caller's `['rem_gweight' => ...]` array
  makes the result silently depend on whether `unitmaking` is listed before `rem_gweight`
  (`+50 g at 12.00` onto `50 g at 8.80` gives 10.40 one way and 9.8667 the other, with no error
  either way). Verified both ways against MySQL before choosing. Same reasoning as re-deriving
  `pweight` with a second statement. **Never add a `'unitmaking'` key to an UPDATE array here.**
* **Direction decides what happens to the rate**, and the 4 funnels infer it from the sign of their
  `$gweight` argument, so callers only pass their line's rate: a stock **IN** blends, a stock
  **OUT** leaves the rate alone (stock leaves at the prevailing rate), and the signed-delta INSERT
  of an OUT carries `fetchnonbarcodemakingrate()` so the aggregate loses exactly the value that
  left. Reversing an IN is applied as an OUT, so it removes value at the *current* average rather
  than un-weighting the original contribution — not recoverable once other stock has arrived, and
  the legacy rule has the same property for weight.
* **A stored making rate is clamped at 0, on both the write and the read side.** A rate is never
  negative — the revaluation writer refuses a typed negative one and `bulkRate()` already clamped —
  but a *document line* can carry a negative making, and the development database really does have
  a purchase line with `unitmaking = -496`. Without the clamp that line would have propagated a
  negative rate onto the balance and subtracted 49,600 of making from the balance sheet. So
  `nonbarcode_blend_rate()` wraps its result in `GREATEST(0, ...)` and tests its denominator with
  `<= 0` rather than `= 0` (a non-positive total weight would otherwise flip the sign), and
  `fetchnonbarcodemakingrate()` returns 0 both for a non-positive aggregate weight and for a
  negative result. Four tests pin this.
* **`tbl_transfer_metal` and `tbl_transaction_metal` have no making columns at all.** A transfer
  therefore moves the **source branch's** prevailing rate with the weight (read before anything
  moves, or the two branch valuations drift apart). A metal transaction stays inside one branch, so
  an IN would blend a rate into itself — a no-op — and the UPDATE branches deliberately do not
  touch `unitmaking`; only a NEW row is given the prevailing rate. Both facts are commented at
  every such site so they do not read as an omission.
* **Staleness is strict for a non-barcoded line too**, even though the weight write is a signed
  delta that would compose: `amount_difference` was computed against the old base, and that is the
  figure that gets approved, audited and (release 2) posted to `tbl_journal`. The guard doubles as
  the proof that a row exists to receive the rate and that stock cannot be driven negative.
* **`stale` / `invalid` now carry `'N|<item id>'` for a non-barcoded line**, the same notation
  `MetalRevaluationAuditService::lineIdentity()` already used, so the codebase has one way of
  naming a revaluation line. `skipped` stays barcode-only — an aggregate has no `available` /
  `layaway` / `soldtoshopify`. Both callers only use `count()` / `!== []`, so nothing broke.
* **Two separate pages, not one grid with a Kind filter.** `tbl_item.id` and `tbl_item_barcode.id`
  **overlap**, so a mixed grid keyed by raw id is one off-by-one away from writing a piece's weight
  onto an item's aggregate. The POST families are kept distinct for the same reason
  (`revalbarcodeid[]` / `revalnewgweight[]` vs `revalitemid[]` / `revalnbnewgweight[]`), and the
  Livewire keys are `rv-` vs `rvnb-`. The writer already took `$itemRows` as its third argument;
  both old callers passed `[]`.
* **No Location filter on the non-barcode page**: `tbl_item` has no `location` column, because a
  location is a per-piece idea. `filter_location` is always written as 0 from that page.
* **`(clone $query)->count()` is a trap on the grouped stock query** — it returns the size of the
  first group and ignores the `HAVING`. Both the controller and the panel page use
  `DB::query()->fromSub($query, 'nb')->count()`.
* **A percentage cannot lift a rate of 0**, and non-barcoded stock starts with no rate, so the
  first rate has to be set with a fixed per-gram figure. Said on both pages, and asserted in a test.
* **`fetchavailabilitynonbarcodes()` gained a twelfth source** — a POSTED revaluation's
  `new_gweight - old_gweight`, non-barcoded lines only. Without it a re-weigh was invisible to all
  seven consumers of that helper (it writes only the balance table, which the helper never reads),
  so the new making figure would have moved while the weight beside it did not. A *difference*
  rather than a movement, additive like the other eleven, and it cannot double-count because
  nothing else feeding the helper reads `tbl_metal_revaluation_details`. **This was a pre-existing
  release-1 hole for the weight half, not something this change introduced.**
* **Reported figures move.** "Metal Stock Making" and the Branch Stock making totals now include
  non-barcoded stock. The reports multiply the rate by **the weight the page itself prints**
  (transaction-derived) rather than taking `SUM(unitmaking * rem_gweight)` off the balance table,
  so each row stays internally consistent: `making / gweight` is a rate a reader can look up. With
  no rate set the figure is 0, exactly as before, so the rollout is quiet until the first
  revaluation posts. `BalanceSheetLegacy` / `BalancesheetController` have no making row and were
  left alone.
* **Four files were committed with CRLF** against the repo's own `.gitattributes` (`* text=auto
  eol=lf`) — `Enter/Edit salesreturn` and the two `Entersalesreturn1/2` controllers, the only four
  in the repo. Editing any of them showed a whole-file diff either way, so they were normalised to
  LF in this change. One stray double-CR line in `EntersalesreturnController` went with it; content
  is unchanged.
* **Deployment note:** `metalrevaluationnonbarcode` was added to the `create` action of
  `Permissions::RESOURCES['metal_revaluation']`, but `tbl_role.allowedurls` is only rewritten when a
  role is **saved** (`Role::syncPermissions()`), and there is no resync command. Role 1 passes
  everything, so admins are unaffected; any other role already holding `metal_revaluation.create`
  must be re-saved once (open it in Roles and save) before `EnsureAllowedUrl` will let it open the
  new page. No role in the development database holds that permission, so nothing to do there.
* `SmokeTest::$idSources` needed **no** new key: `sampleId()` matches by `str_contains` in insertion
  order, so `/metalrevaluationnonbarcode` already hits the existing `metalrevaluation` key, which
  points at the right table.


## 2026-10-18 — wholesale purchase sheet + wholesale/bill toggle

Source: **no legacy source — port-era feature.** There is no `billwholesale.php` in `../ej`; the
user asked for "the same print wholesale button and template for purchase". It is the purchase twin
of the 2026-10-17 wholesale invoice sheet below: same template, fed from `tbl_bill` /
`tbl_bill_details` (which already carry `purity`, `unitmaking`, `totalmaking`, `subtotal`, `vat`,
`metalozrate`, `metalgrate`, so no migration). A later sync of `bill.php` must not expect any of
this to be in the upload.

| Change | Classic | Filament / print | Marker to grep |
|---|---|---|---|
| New wholesale sheet of a purchase bill | `pages/billwholesale.blade.php`, served by `Pages\BillController` on `?layout=wholesale` | `print/bill-wholesale.blade.php`, served by `Print\BillController@show` on `?layout=wholesale` | `bill-wholesale`, `billwholesale` |
| Button on the normal sheet to print it wholesale | "WHOLESALE" button in a **new** controls bar in `pages/bill.blade.php` | "Wholesale" toolbar link in `print/bill.blade.php` (`@push('toolbar')`) | `pt('Wholesale')` |
| Button on the wholesale sheet to go back | "BILL" button in its controls bar | "Bill" toolbar link | `pt('Bill')` |
| STAMP / Paid toggles | `#stampbtn` / `#paidbtn` (`stampurl('logo')`) | same two buttons (`stampurl($stamppath)`, `stamppath` set in `show()`) | `stamp-area` |
| Printed labels | none new — every key already existed in `lang/fa/print.php` | same | — |

Decisions / notes:
* **One route, two sheets**, exactly as on the sales side: `?layout=wholesale` on `/bill` and
  `/admin/print/bill/{id}`, so `EnsureAllowedUrl` still derives `bill.php` and no role needs a new
  allowed URL. A `/billwholesale` route would have locked every non-admin out.
* `?type=2` still redirects to the Debit Note before the layout branch, so the wholesale sheet only
  ever renders `tbl_bill`. The `billreturntype == 1` half of the Credited condition is therefore
  dead (and `billreturntype` is not a column of `tbl_bill` anyway) — kept, commented, so the
  condition reads the same as `bill.blade.php`.
* **Purchase identity, wholesale layout.** From the sales sheet: the 10-column making breakdown,
  8 filler rows, the gold-rate line, the six totals, the amount-in-words block and both stamps.
  From the purchase sheets: the `$title` heading (no "Tax Invoice"), the "Name" party box (not
  "Bill To"), `$title1 # : {id}` (no `MPU-` prefix, as in `bill.blade.php`), the **silver/black**
  rule every purchase document uses, "Total Bill Amount" and **Credited** (not Debited).
* **The FTA reverse-charge declaration is deliberately not printed** — a supplier's bill is not our
  tax invoice. The `colspan="7" rowspan="7"` cell stays blank, as in `bill.php`.
* **Legacy quirk carried over on purpose**: the gold-rate line prints `metalgrate / usd_aed_rate`
  under an "AED" prefix although `metalgrate` is already the AED gram rate. It is wrong on both
  sheets, but the two must not disagree — fix them together (print `$rowbill->metalgrate`) or not
  at all. A `usd_aed_rate` of 0 is guarded (fatal division in PHP 8).
* **Deviation from legacy, flagged:** `bill.php` had no controls bar at all (Ctrl+P only). One was
  added to `pages/bill.blade.php` to host the Wholesale button; it also carries the back arrow and
  print button of `invoice.php`, and is `no-print`, so the printed output is unchanged.
* **Not wired to Settings > Invoice Templates** — that designer knows two documents, `retail` and
  `wholesale`, both reading `tbl_invoice`. The purchase sheets are the built-in ones only.

Verification: `php -l` on both controllers; all four touched Blade files compile
(`Blade::compileString` + `php -l` on the output). **The data-driven render and `ej:smoke` were not
run — MySQL was down** (127.0.0.1:3306 refused); re-run
`ej:smoke --user=superadmin@example.com --only=bill` plus both `?layout=wholesale` URLs once it is up.

## 2026-10-17 — invoice template designer (retail + wholesale)

Source: **no legacy source — port-era feature.** There is no `invoicetemplate.php` in `../ej`; the
user asked for a way to design the invoice and wholesale sheets from the settings. Nothing was
diffed, so a later sync of `generalset.php` must not expect any of this to be in the upload.

Users design the retail and the wholesale sheet in **Settings > Invoice Templates**: item-table
columns (order / heading / show / align), which sections print, paper, margins, font, six colours,
filler rows, stamp placement, and free header / footer / terms text. **Opt-in**: until a document's
switch is on, the four built-in sheets print byte for byte as before.

| Change | Classic | Filament / print | Marker to grep |
|---|---|---|---|
| Storage + engine | `tbl_config.invoice_retail_template` / `invoice_wholesale_template` (longtext, **utf8mb4** — the table itself is utf8mb3), migration `2026_10_18_000000_add_invoice_template_columns_to_tbl_config.php`, both columns added to `SiteConfig::vars()` | shared | `InvoiceTemplate`, `invoice_retail_template` |
| The template engine | `App\Support\InvoiceTemplate` — constants both UIs loop over, the column registry (value + totals closures), `defaults()`, `normalize()`, `save()`, `styles()` | shared | `App\Support\InvoiceTemplate` |
| The designed sheet | `pages/invoice-template-sheet.blade.php` (extends `layouts.print`, `@section('print-document','1')`) | `print/template/sheet.blade.php` (extends `print.layout`) — both include the **one** shared body `print/template/body.blade.php` + `items` / `summary` / `words` / `kyc` / `partials/*` | `tpl-items`, `print.template.body` |
| Dispatch | `Pages\InvoiceController@index`: the two `return view(...)` calls choose the designed sheet when `InvoiceTemplate::enabled()`; `?template=off` forces the built-in one | `Print\InvoiceController@show`: the same two swaps | `InvoiceTemplate::enabled`, `template=off` |
| Retail lines carry their raw row | `'details' => $rowinvoicedetails` added to both retail `$rows` loops so the optional purity / making columns have data (additive; the built-in sheets never read it) | same in `Print\InvoiceController::weightedRows()` | `'details' => $rowinvoicedetails` |
| The designer | `/invoicetemplate` (`Pages\InvoicetemplateController` + `pages/invoicetemplate.blade.php`), two `nav-tabs` like `/editrole`, column reorder by arrows + a visible `[order]` input (**no new JS dependency**) | `App\Filament\Pages\InvoiceTemplates` (`Tabs` like `RoleForm`, `Repeater->reorderable()`), views `filament/pages/invoice-templates*.blade.php` | `invoicetemplate`, `InvoiceTemplates` |
| Live preview on sample data | `POST /invoicetemplate` with `preview=<doc>` → iframe `srcdoc`; `GET /invoicetemplate?preview=<doc>` opens it | Livewire `$previewHtml` → `srcdoc`; shared `GET /admin/print/invoice-template?doc=` (`Print\InvoiceTemplatePreviewController`) | `invoice-template`, `InvoiceTemplateSample` |
| **Port-era cross-links** | link in the `generalset.blade.php` **card header** | `Section::make('Invoice templates')` in `GeneralSettings::form()` | `PORT-ERA ADDITION` |
| Sidebar / navigation | Settings > Invoice Templates after Backup (`layouts/app.blade.php`), group condition extended | `$navigationGroup = 'Settings'`, `$navigationSort = 3` | `invoicetemplate` |
| Persian | 7 new keys in `lang/fa/print.php` (Terms & Conditions, AED, Print, Back, STAMP, Built-in Sheet, the preview banner) | shared | `Built-in Sheet` |

**⚠ The row that matters for the next sync:** `resources/views/pages/generalset.blade.php` gained a
link in its card header, marked `{{-- PORT-ERA ADDITION … keep on re-port --}}`. `generalset.php`
*does* exist in `../ej` and is diffed every time — carry that link over on any re-port.

Decisions:
* **Own page, not inside `/generalset`** — `generalset.php` is a diffed legacy file, the designer
  adds ~45 controls, and a separate route earns its own auto-discovered `page.invoicetemplate`
  permission (so a role can have the designer without the closing-date password).
* **One page, two tabs**, not two pages: ~80 % of the options are shared. Precedent pair:
  classic `nav-tabs` in `pages/editrole.blade.php` ↔ `Tabs` in `Roles/Schemas/RoleForm.php`.
* **Arrows + a visible `[order]` input instead of SortableJS** — `partials/cdns.blade.php` is a
  diffed legacy file loaded on every page, and an explicit `[order]` means the server never
  depends on POST ordering, which is what lets both UIs feed one `normalize()`.
* **Preview route in `routes/filament-print.php`, not `web.php`** — that group carries only `auth`,
  so `EnsureAllowedUrl` cannot derive an `invoice-template.php` that locks non-admins out, and
  `Permissions::pagePermissions()` (which only enumerates `allowed.url` routes) gains no stray
  checkbox. It is parameterless (`?doc=`) because `SmokeTest` skips any URI containing `{`, so
  `ej:smoke` renders the whole generic sheet on every run.
* **The preview must never audit**: it is drawn on `InvoiceTemplateSample` (literal PHP, zero
  queries) and its memo box is read-only *without* the `.memoinvoice` class, so it cannot POST to
  `/ajax/ajaxupdateinvoicememo` and log an edit against invoice 0.
* Legacy quirks kept: the wholesale gold rate still prints `metalgrate / usd_aed_rate` under an
  "AED" prefix; retail's filler-row default is **1**, not 0 (`while ($count <= 0)` pads an empty
  invoice with one row). The FTA declaration reuses the built-in sheet's exact wording so the
  existing `lang/fa` translation applies.
* `ClosingDateRules` untouched: a template is not a dated transaction, and `EnsureOpenPeriod`
  passes through any path `ClosingDateRules::rule()` does not know.

Verification: `php artisan migrate`; `php -l` on every changed PHP file; `php artisan view:cache`;
`ej:smoke --only=invoicetemplate,generalset,invoice,invoice1,invoice2,admin/print/invoice-template`
→ 0 failures; `tests/Unit/InvoiceTemplateTest.php` → 19 passed; a scratch MySQL/Livewire test →
23 PASS, including **the classic POST shape and the Filament repeater shape normalising to
identical JSON**, the preview adding no `tbl_invoice_audit` row, and `?template=off` reaching the
built-in sheet. With both templates off, the rendered HTML of `/invoice?id=`,
`?layout=wholesale`, `/admin/print/invoice/{id}` and `?layout=1|2` is **byte-identical** to the
pre-change capture, and `git diff` shows no change to the four built-in sheet views.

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

## 2026-10-21 — Metal Revaluation (port-era feature, no legacy file)

Built from a client spec (an 8-step workflow plus `Metal Revaluations.xlsx`), not from `../ej`.
Nothing to diff: `grep -ri revalu` finds nothing in the legacy app. Docblocks therefore say
*port-era feature, no legacy file* rather than *Port of x.php*, so `legacy_diff.py` /
`find_counterparts.py` are not sent looking for a baseline.

Deliberate deviations to keep on a future re-port:
* **The writer is shared by both UIs.** `App\Services\MetalRevaluationWriter` is called from both
  `Pages\MetalrevaluationController` and the Filament pages, against
  `FILAMENT_FORMS_BRIEF` ("copy the ported `store()` body"). That rule exists so a panel page does
  not inherit a controller's `$_POST` shape and `return redirect()`; a static writer taking plain
  arrays has neither. The reason to share it is that the stock write and the audit hook then exist
  in exactly one place.
* **The detail rows store a making amount** (`old_making` / `new_making`), which the rest of the
  project never does. The house rule exists so a *live* figure cannot go stale; these are
  *historical* and become unrecoverable the instant posting overwrites
  `tbl_item_barcode.unitmaking` — the same reason `tbl_invoice_details.totalmaking` is stored. The
  migration docblock says so; do not "fix" it.
* **Its own arithmetic instead of `ExchangeMath`.** `ExchangeMath` lives in `App\Filament\Support`
  and nothing outside `app/Filament` imports it, so a shared `app/Services` writer must not depend
  on the UI layer. Same semantics, same `cfg()` keys.
* **`Permissions::ACTIONS` gained `approve`** and `AuditTrail::ACTIONS` gained `Posted`. Both are
  consumed generically, so each was a one-line change.
* **`line_count`, not `lines`**, on `tbl_metal_revaluation`: `LINES` is a MySQL reserved word and
  would break any `selectRaw`.
* **Collation `utf8mb4_unicode_ci`** in both migrations, following
  `2026_10_18_000001_create_tbl_metal_rate.php` ("production runs MariaDB, which lacks the MySQL 8
  0900 collations") rather than the older `utf8mb4_0900_ai_ci` tables.
* A `{{-- PORT-ERA ADDITION ... keep on re-port --}}` marker sits above the sidebar block in
  `layouts/app.blade.php`, which is otherwise a port of `includes/header.php`.

Two bugs the tests caught while building, worth knowing about if similar code is written again:
* `soldtoshopify` holds a Shopify **id**, not a boolean, so a lock check must test it against `0`,
  never against `1`.
* `InvoiceAuditService::DOC_REF_COLUMN` names a column in the **audit** table. Pointing it at a
  column that does not exist makes the insert throw, and `record()` swallows exceptions into a log
  line — so the document saved fine and left no audit trail at all.

