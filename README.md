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
| *(new)* sales return audit | `App\Services\SalesReturnAuditService` extends the invoice audit (+ `captureSalesReturnState()` / `recordSalesReturnAudit()`), table `tbl_sales_return_audit`, pages `/salesreturnaudit` + `/salesreturnauditdetail`, Filament `SalesReturnAuditResource` |
| *(new)* purchase return audit | `App\Services\PurchaseReturnAuditService` (+ `capturePurchaseReturnState()` / `recordPurchaseReturnAudit()`), table `tbl_purchase_return_audit`, pages `/purchasereturnaudit` + `/purchasereturnauditdetail`, Filament `PurchaseReturnAuditResource` |
| *(new)* metal purchase (bill) audit | `App\Services\BillAuditService` (+ `captureBillState()` / `recordBillAudit()`), table `tbl_bill_audit`, pages `/billaudit` + `/billauditdetail`, Filament `BillAuditResource` |
| *(new)* metal exchange audit | `App\Services\ExchangeMetalAuditService` (+ `captureExchangeMetalState()` / `recordExchangeMetalAudit()`), table `tbl_exchange_metal_audit`, pages `/exchangemetalaudit` + `/exchangemetalauditdetail`, Filament `ExchangeMetalAuditResource` |
| *(new)* metal item audit | `App\Services\ItemAuditService` (+ `captureItemState()` / `recordItemAudit()`; Filament writes via `App\Models\Item` model events), table `tbl_item_audit`, pages `/itemaudit` + `/itemauditdetail`, Filament `ItemAuditResource` |
| *(new)* item categories | table `tbl_item_category` + optional `tbl_item.category_id` (no FK; NULL or 0 = none), page `/viewitemcategories` (`ViewitemcategoriesController`), modals `modaladditemcategory` / `modaledititemcategory`, `ajaxedit` / `ajaxdelete` type 39, category select in the item modals, Filament `ItemCategoryResource` (`/admin/item-categories`), permissions `item_category.*` |
| *(new)* party types | table `tbl_party_type` (`App\Models\PartyType`; ids 1 Retail, 2 Business, 3 Partners & Equities, 5 Online kept for `tbl_party.type`, new types from 6; flags `is_partner` = balance-sheet Partners & Equities block instead of Party Balances, `no_trn` = TRN cleared/locked; the 4 built-in types can be renamed only), page `/viewpartytypes` (`ViewpartytypesController`), modals `modaladdpartytype` / `modaleditpartytype`, `ajaxedit` / `ajaxdelete` type 40, type options in the party modals (`partials/party-type-options`), Filament `PartyTypeResource` (`/admin/party-types`), permissions `party_type.*` |
| *(new)* salesmen | table `tbl_salesman` (`App\Models\Salesman`; name, optional e-mail, branch (0 = all), `active` — like a user without role / password, salesmen do not log in). `tbl_invoice.salesman` holds its id: the migration copied the legacy salesman users under the same ids (active Salesman-role users active, other users that invoices name inactive); `ej:import-backup` does the same after an old-app dump. Delete makes a salesman an invoice uses inactive instead (`Salesman::deleteOrDeactivate()`). Page `/viewsalesmen` (`ViewsalesmenController`), modals `modaladdsalesman` / `modaleditsalesman`, `ajaxedit` / `ajaxdelete` type 41, invoice select `salesmanoptions()` / `fetchselectsalesman()` (active salesmen; pre-selects `defaultsalesman()`, the one with the logged-in user's e-mail), names `fetchsalesmanname()`, Filament `SalesmanResource` (`/admin/salesmen`), permissions `salesman.*` |
| *(new)* party in several branches | Add Party's Branch is a multi-select with "All Branches" (users who see every branch): one `tbl_party` row per chosen branch, own id, same details, skipping branches that already have that contact number + currency (`Party::createInBranches()`; Classic `ModaladdpartyController`, Filament `CreateParty`). Edit Party's branch (read-only in legacy) can be changed while the party has no records in it (`Party::branchLocked()`, `ajaxedit` type 5 `branchlocked`) |
| *(new)* Edit Party edits the KYC block | the legacy add modal collects place of birth, birthday, passport / ID, nationality, residential status, address, source of fund, political connection and employment status / details, and `invoice.php` prints them, but `modaleditparty.php` had none of those inputs — a wrong passport number or birthday could never be corrected. Both UIs now edit them: Classic `modals/modaleditparty.blade.php` (ids `<column>editparty`, filled from `ajaxedit` type 5, saved by `ModaleditpartyController`) and Filament `PartyForm` (the KYC section is no longer `hiddenOn('edit')`). `tbl_party.birthday` is NOT NULL, so a party added without one holds `0000-00-00`: both forms read that back as an empty date box (`EditParty::mutateFormDataBeforeFill()`, which the picker would otherwise show as 30/11/-001). Test `tests/Feature/PartyKycFieldsTest.php` |
| *(new)* edit reminder | the legacy app could only add / delete reminders: modal `modaleditreminder` (`Modals\ModaleditreminderController`, date + memo, creator / created_at kept), Edit button on `/viewreminders`, `ajaxedit` type 38, Filament `EditReminder` page (`/admin/reminders/{id}/edit`), permission `reminder.edit` |
| *(new)* metal fixing audit | `App\Services\FixMetalAuditService` (+ `captureFixMetalState()` / `recordFixMetalAudit()`), table `tbl_fix_metal_audit`, pages `/fixmetalaudit` + `/fixmetalauditdetail`, Filament `FixMetalAuditResource` |
| *(new)* metal transaction audit | `App\Services\TransactionMetalAuditService` (+ `captureTransactionMetalState()` / `recordTransactionMetalAudit()`), table `tbl_transaction_metal_audit`, pages `/transactionmetalaudit` + `/transactionmetalauditdetail`, Filament `TransactionMetalAuditResource` |
| *(new)* currency transaction audit | `App\Services\TransactionCurrencyAuditService` (+ `captureTransactionCurrencyState()` / `recordTransactionCurrencyAudit()`), table `tbl_transaction_currency_audit`, pages `/transactioncurrencyaudit` + `/transactioncurrencyauditdetail`, Filament `TransactionCurrencyAuditResource` |
| *(new)* bank transfer audit | `App\Services\BankTransferAuditService` (+ `captureBankTransferState()` / `recordBankTransferAudit()`), table `tbl_bank_transfer_audit`, pages `/banktransferaudit` + `/banktransferauditdetail`, Filament `BankTransferAuditResource` |
| *(new)* metal transfer audit | `App\Services\TransferMetalAuditService` (+ `captureTransferMetalState()` / `recordTransferMetalAudit()`; Added / Deleted only — transfers have no edit form or print), table `tbl_transfer_metal_audit`, pages `/transfermetalaudit` + `/transfermetalauditdetail`, Filament `TransferMetalAuditResource` |
| *(new)* location change audit | `App\Services\LocationChangeAuditService` (+ `captureLocationChangeState()` / `recordLocationChangeAudit()`; one Added event per `tbl_location_change` batch: Change Location, barcode items pages, `/initiatenewinventorylocationsystem`), table `tbl_location_change_audit`, pages `/locationchangeaudit` + `/locationchangeauditdetail`, Filament `LocationChangeAuditResource` |
| *(new)* cheque audit | `App\Services\ChequeAuditService` (+ `captureChequeState()` / `recordChequeAudit()`; covers `tbl_expense_main` + `tbl_expense`, incl. the single-line editexpense1 / viewexpense1 saves), table `tbl_cheque_audit`, pages `/chequeaudit` + `/chequeauditdetail`, Filament `ChequeAuditResource` |
| *(new)* journal audit | `App\Services\JournalAuditService` (+ `captureJournalState()` / `recordJournalAudit()`), table `tbl_journal_audit`, pages `/journalaudit` + `/journalauditdetail`, Filament `JournalAuditResource` |
| *(new)* metal opening audit | `App\Services\OpeningAuditService` (+ `captureOpeningState()` / `recordOpeningAudit()`), table `tbl_opening_audit`, pages `/metalopeningaudit` + `/metalopeningauditdetail`, Filament `OpeningAuditResource` |
| *(new)* party opening balance audit | `App\Services\PartyOpeningAuditService` (+ `capturePartyOpeningState()` / `recordPartyOpeningAudit()`; also logs every `/updateopening` run), table `tbl_party_opening_audit`, pages `/partyopeningaudit` + `/partyopeningauditdetail`, Filament `PartyOpeningAuditResource` |
| *(new)* account opening balance audit | `App\Services\AccountOpeningAuditService` (+ `captureAccountOpeningState()` / `recordAccountOpeningAudit()`), table `tbl_account_opening_audit`, pages `/accountopeningaudit` + `/accountopeningauditdetail`, Filament `AccountOpeningAuditResource` |
| *(new)* metal revaluation | Re-weighing stock already on the books and re-stating its making charge, as one dated, authorised document (client spec; no legacy file). Tables `tbl_metal_revaluation` + `tbl_metal_revaluation_details`, writer `App\Services\MetalRevaluationWriter` **shared by both UIs** (`saveDraft()` stores a draft and moves no stock; `post()` is the only thing that writes stock). Pages `/metalrevaluation` (filtered batch grid, barcoded pieces), `/metalrevaluationnonbarcode` (the same for non-barcoded stock), `/postmetalrevaluation`, `/viewmetalrevaluations`, `/viewmetalrevaluation`, `/metalrevaluationreport`; Filament `MetalRevaluationResource` (list + view) with the custom create pages `CreateMetalRevaluation` and `CreateNonBarcodeRevaluation` (a Repeater cannot carry `MAX_ROWS` = 1000 rows); `ajaxdelete` type 42 (**drafts only**); permissions `metal_revaluation.*` incl. the new `approve` action. "New Amount" is back-solved into `tbl_item_barcode.unitmaking` (barcoded) or `tbl_item_nonbarcode.unitmaking` (non-barcoded) because making amount is never stored, so every report picks the new valuation up unchanged. A posted revaluation is immutable — it is corrected by entering another one. See "Metal revaluation" below |
| *(new)* metal revaluation audit | `App\Services\MetalRevaluationAuditService` (+ `captureMetalRevaluationState()` / `recordMetalRevaluationAudit()`; Added / Edited / Deleted concern a draft, **Posted** is the apply-to-stock event), table `tbl_metal_revaluation_audit`, pages `/metalrevaluationaudit` + `/metalrevaluationauditdetail`, Filament `MetalRevaluationAuditResource`. `AuditTrail::ACTIONS` gained `Posted` so the company-wide log can filter it |
| *(new)* company-wide audit log (QuickBooks style) | `App\Services\AuditTrail` (one UNION over every `tbl_*_audit`, sources listed in `AuditTrail::SOURCES`), page `/auditlog` (`AuditlogController`), Filament `App\Filament\Pages\AuditLog` (`/admin/audit-log`) |
| *(new)* closing date (QuickBooks "Closing Date and Password") | `tbl_config.closing_date` + `closing_password` (bcrypt) in Settings > General, `tbl_branch.closing_date` in the branch forms (a day and month without a year, `MM-DD`, applying to every year); `App\Support\ClosingDate` (a branch is closed up to the later of the two last passed closing days, `lastPassed()`; document registry `DOCUMENTS`, `guard()` / `unlock()`), classic rules `App\Support\ClosingDateRules` enforced by the `closing.date` middleware (`EnsureOpenPeriod`) + `/ajax/ajaxclosingcheck` + `partials/closing-date` (password prompt), Filament `GuardsClosingDateOnCreate` / `GuardsClosingDateOnEdit` page traits, `ClosingDateFields` (delete / action password field), `LegacyDeleter` backstop. See "Closing date" below |
| *(gotcha)* tbl_expense account columns are named backwards | `enterexpense.php` fills `expense_account` from `fetchselectaccount($branch, 1)` — the **bank** the cheque is drawn on, which `fetchaccountbals()` *subtracts* the total from — and `bank_account` from `fetchselectaccount($branch, 2)`, the **expense / income account being charged**, which it *adds* to. So the cost of a period sits on `bank_account`, not on `expense_account`. `TradingProfitService::accountMovement()` reads it accordingly and scopes the cheque by `tbl_expense_main.branch` (the document's branch, as the daily report and VAT report do) rather than by the account's own branch, so a branch may post to an account set up elsewhere. Pinned by `test_expenses_are_read_from_the_account_the_cheque_charges()` and `test_expenses_follow_the_branch_of_the_cheque()` |
| *(fix)* row recalculation scoped to the item table | 14 loops across 12 pages (`enterpurchasereturn`, `editpurchasereturn`, `viewpurchasereturn`, `createinvoice1/2`, `enterbill1`, `entersalesreturn1/2`, `exchangemetal`, `editexchangemetal`, `viewexchangemetal`, `viewinvoice1`) recalculated over `$("tbody")` — **every** tbody in the document. The layout's Suggest Price modal renders one *before* the item table, and a tbody without a `.pid` makes `AutoNumeric.getAutoNumericElement('.autonumericamountrow' + undefined + '.psubtotal')` return null; `.set()` on it throws and aborts the handler, so Subtotal / VAT / Total were never written — purchase returns saved with `subtotal = 0, total = 0`. Now `$('#table').find('tbody')`, matching the pages that always scoped it. Guard: `test_row_loops_are_scoped_to_the_item_table()` |
| *(new)* Unfix prices no gold | choosing **Unfix** (`invoicetype` / `billtype` / `salesreturntype` / `purchasereturntype` = 1) zeroes the document's Rate (Ounce) and locks both rate boxes, so the line's metal value is 0 and the making is what was typed — the party ledger already treats an unfix document that way (`fetchpartbals()` posts only `totalmaking` in currency and carries `totalpweight` as metal). Choosing **Fix** puts the rate back. `window.ejApplyFixType()` in `layouts/app.blade.php`, bound to the four type selects; the 11 entry pages also apply it on load, edit and view pages do not so a saved document keeps the rate it was written with. A zero Rate (Ounce) also beats a karat rate in `ejKaratValue()` — otherwise a karat priced in the navbar valued the gold of an unfix line anyway. Tests `tests/Feature/MetalRatesTest.php` |
| *(new)* per-karat gold rates in the header | `tbl_metal_rate` + `App\Services\MetalRates` — one shared rate per karat the items use, the price of a **gross** gram at that karat (what "22K g/AED" always meant). The legacy navbar's 18K / 21K / 24K boxes only wrote `localStorage` and were read by nothing; these are saved for everyone through `/ajax/ajaxupdatekaratrate`, listed from `tbl_item.karat`, and karat `22` stays mirrored with `tbl_config.metal_rate` in both directions so `fetchgoldrate()` and the suggest-price modals are unchanged. Classic navbar `partials/metal-rates`, Filament topbar `filament/metal-rates` (`PanelsRenderHook::TOPBAR_START`). The 11 entry pages (`createinvoice*`, `enterbill*`, `entersalesreturn*`, `enterpurchasereturn`) carry a hidden `.pkarat` per row and price the line with `window.ejKaratValue(tbody, <the page's own formula>[, <its exchange rate>])`: the karat rate when one is set, otherwise that page's original pure-weight formula, so a karat left at **0** changes nothing. Seeded at purity × the pure rate the 22K box implied, i.e. today's prices. Edit pages keep the rate stored on the document. Tests `tests/Feature/MetalRatesTest.php` |
| *(new)* seeded rates match the page arithmetic | `cfg('grams_per_ounce_rate')` is **not** 31.1035: `SiteConfig` multiplies the stored value by `0.27218291` (= 1 / `$usd_aed_rate`), so the USD -> AED conversion already sits inside the divisor every page uses for `metalvalue = pweight / grams_per_ounce_rate * metalozrate`. Nothing may apply `metalexchangerate` on top of it. `ej:seed-pnl-guidance` therefore stores `metalozrate = rate per pure gram * cfg('grams_per_ounce_rate')` (the inverse of what the pages do, and what `fetchgoldrate()` spells out as `* 31.1035 / 3.674`); dividing by `$usd_aed_rate` as well stored a rate 3.674x too small and every form restated the seeded making on reopen. Pinned by `test_the_seeded_rates_value_the_gold_the_way_the_pages_do()` |
| *(known)* metalgrate / metalozrate disagree by $/AED | the page JS converts `metalgrate = (metalozrate / grams_per_ounce_rate) * metalexchangerate`, which with the already-scaled divisor is `$usd_aed_rate` times the gram rate the value formula implies, so the "Rate (g)" box does not match `fetchgoldrate()`. The retail pages value gold from the ounce rate (correct) while `createinvoicewholesale` / `InvoiceMath::wholesaleMetalValue()` multiply by `metalexchangerate` as well, so the two variants read the same `tbl_invoice.metalozrate` column 3.674x apart. Legacy behaviour, ported as is — not yet resolved |
| *(new)* `tbl_fix_metal.type` on hedged invoices | the 8 invoice-side inserts (`Createinvoice*`, `Editinvoice*`, `InvoiceSaver::insertFixMetal()`) left `type` out and relied on the implicit 0; the column is `NOT NULL` with no default, so that only works while `config/database.php` has `'strict' => false`. They now pass `'type' => 0` (Buy — the hedge of a sale is a buy-back), like the bill pages already did with `'type' => 1` |
| *(new)* Profit & Loss Statement | `App\Services\TradingProfitService` — the period trading result of the business guidance sheet: metal **out** (sales, purchase returns, `tbl_fix_metal` type 1 sell positions) against metal **in** (purchases, sales returns, type 0 buy positions), each row split into gold value and making; a **Fix** document (`invoicetype`/`billtype`/`salesreturntype`/`purchasereturntype` = 2) contributes gold + making and its pure weight counts towards "Total Pure Fix", an **Unfix** document (= 1) contributes only its making and its pure weight is shown in red but not counted. Gross profit = sell total − buy total; all VAT free (`subtotal` / `subtotalmaking`) in the base currency. Two results that are not a trade with a party follow it — both are stock the company re-weighed on its own books: **Metal Exchange gain & loss** (`tbl_exchange_metal_details`: the pure weight and making that came back in, `type` = 2, less what went out of stock, `type` = 1; no gold value, an exchange agrees no price) and **Revaluation gain & loss** (`tbl_metal_revaluation`, **posted documents only**, `status` = 2, since a draft has changed no stock: signed `new_pweight − old_pweight` and `amount_difference`). Net profit = gross + metal exchange + revaluation − Expense-account movement (`tbl_expense` + `tbl_journal` on `tbl_account.type` 2) + Other Income (types 3, 4). The page closes with the guidance sheet's own **Summary Report Profit & Loss** grid (`summary` in the service: metal (g) / gold amount / making amount for Sales, Purchase, Gross Profit, Metal Exchange Gain & Loss, Revaluation Gain & Loss, All Expenses, Net Profit) — Sales and Purchase are the inputs of Gross Profit and are never summed (`counted` = false), the metal column of Gross Profit is purchase − sales while its amount columns are sales − purchase, expenses carry their own minus sign, and the two amount columns of the `counted` lines add up to exactly the net profit — the sheet's "sum all". A null cell is a figure that does not exist for the line and stays blank. The summary is the only result block on the page: the earlier line-by-line "Result" table (metal margin / making margin / gross / expenses / net, each with its arithmetic spelled out) is **commented out, not deleted**, in both views — uncomment it to get the long reading back. The position statement (fixed metal out = fixed metal in, or the open position) closes the page, under the summary it refers to. Page `/tradingprofitandloss` (`TradingprofitandlossController`, titled **Profit & Loss Statement**), Filament `Reports\TradingProfitAndLoss` (`/admin/reports/profit-and-loss-calculation`, same title; the slug and route are unchanged so old links keep working), permission alias to `profitandlosssheet.php` in `EnsureAllowedUrl::ALIASES`. The date filter is the preset list of `App\Support\ReportPeriod` (Today / This Month / Last Week / Last Month / Last 3 Months / Last 6 Months / This Year / Last Year / All / Custom Date, `?period=`): it opens on **This Month** with **All** branches, the From / To boxes only drive the range on Custom Date, and a link carrying just the legacy `?fromdate` / `?todate` still lands on Custom Date with those dates (test `tests/Unit/ReportPeriodTest.php`). `php artisan ej:seed-pnl-guidance [--branch=3] [--date=] [--item=] [--mixed] [--extras] [--fresh] [--remove] [--wipe] [--wipe-openings]` writes the guidance sheet into a branch as real documents (`--wipe` empties every document, stock and audit table first, keeping master data, so the sheet is the only data in the database). The lines go on an item that already exists rather than a new one: `--item=CODE` puts every line on one non-barcoded item, `--mixed` spreads them the way a shop would — a 22K and an 18K piece sold, scrap or old gold and a gold bar bought, the exchange melting the scrap into 22K — and gives each of them 150 pure grams of stock first so nothing goes negative (silver items are skipped; roles fall back to any non-barcoded item). Every line carries its item’s own purity, so only the gross weight is derived and the pure weight stays exactly what the sheet says. `--extras` adds the two results that are not a trade with a party — a metal exchange (−2.000 g, 200.00) and a posted revaluation (+1.500 g, 300.00), net profit 20,500.00 — so the Summary Report has a figure on every line; test `tests/Feature/TradingProfitAndLossTest.php` |
| *(new)* FIFO cost of non-barcoded items | `App\Services\FifoProfitService` over `App\Support\Fifo\*` (`FifoEngine` replays every non-barcode movement in pure grams on each request — nothing stored; `NonBarcodeMovements` = the document sources, `ReferencePrice` / `MarketRate` = valuations without a price). Shown as "Non-barcoded items — FIFO gross profit" on `/profitandlosssheet` and Filament `ProfitAndLossSheet` — both titled **Position & Non-Barcoded Profit** (page heading "Metal & Currency Position"), renamed from "Profit/Loss Sheet" so it is not mistaken for the Profit & Loss Statement; route and slug unchanged; tests `tests/Unit/Fifo` |
| *(new)* Gold ledger: Gold Trading P&L and Making P&L | perpetual priced-gold FIFO (pure grams, one pool per metal), per-piece / per-item making layers and Unfix obligations, posted by `App\Services\GoldLedger\GoldLedger::sync()` from every document writer in both UIs; reports in the **Gold Ledger** group; `ej:ledger-rebuild` / `ej:ledger-verify` / `ej:ledger-golive`. See "Gold ledger" below |
| *(new)* Barcode History | `App\Services\BarcodeHistoryService` — every transaction of one barcoded piece, oldest first, from each table that points at it: how each `tbl_item_barcode` row came in (`in_type` 1/3/4/7), `tbl_transfer_metal` (type 1), `tbl_invoice_details`, `tbl_exchange_metal_details` (type 1, the "From" side), `tbl_purchase_return_details`, `tbl_layaway` and its payments (`tbl_transaction_currency.layawayidpaid`), `tbl_location_change`, `tbl_metal_revaluation_details` (draft or posted) and `tbl_metal_stocktaking` (present / missing). The piece is followed by its barcode **number**, since a metal transfer copies the row into the destination branch under the same number; the `*_details` matches are limited to `tbl_item.barcodeable = 1` because non-barcoded lines keep the item id in `item_details_id`. A sales return books the piece back under a new barcode (no line-level link), so the returned piece starts its own history. Opened from the History button on the Metal Barcodes rows: page `/barcodehistory?barcode=` (or `?id=<tbl_item_barcode id>`, `BarcodehistoryController`), Filament `Barcodes\BarcodeHistory` (`/admin/barcodes/history`), both with a box for a typed or scanned barcode; a branch user needs one row of the piece in their branch and then sees the whole chain. Permission alias to `viewbarcodes.php` in `EnsureAllowedUrl::ALIASES`; test `tests/Feature/BarcodeHistoryTest.php` |
| *(new)* Transaction Search (party history, amount / gram search) | `App\Services\TransactionSearch` — one search over every transaction table: a **party** (every document naming it in any role: journals from / to via the `from_party` / `to_party` flags, the other side of a P2P metal transaction, a cheque line, a scheme participant, loan repayments …; also the tables the Party Statement skips), an **amount ± margin** (every money field, header and lines, matched as *printed* in the document's own currency: `ABS(col)` in `[v − m − h, v + m + h)` with h half of the last printed digit — never `ROUND()`, a zero never matches) and / or **grams ± margin** (gross / pure / both: header totals, lines, barcoded pieces). One SELECT per table (`SOURCES`), UNION ALL of numbers / dates / literals only, grouped to one row per document whose `matched` names every field that hit; names and figures are read for the shown rows only; capped at 5,000 rows. Visibility in SQL on every scan: the role's view permission per document type (`Permissions::RESOURCES`), the branch scope, and the "documents of all users" rule on invoices, bills, layaways and currency transactions. A figure alone is searched in This Year, a party over All dates. Pages `/transactionsearch` (`TransactionsearchController`) and Filament `Pages\FindTransactions` (`/admin/transaction-search`); both sit with Barcode Search (the Barcode History page) in a **Search** group right after Reminders in both sidebars, with a party summary (balances from `fetchpartbal()`, link to the Party Statement); History buttons on View Parties / the Filament parties list and Edit Party, a "Transaction search" button on the Party Statement (both UIs). Permission alias to `viewparties.php` in `EnsureAllowedUrl::ALIASES`; test `tests/Feature/TransactionSearchTest.php` |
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

* **Master data** — items (with categories), parties (with types and opening balances), accounts and sub accounts, branches,
  currencies, locations (with location checks), fields, reminders, users, salesmen, roles, barcodes;
  general, backup and invoice-template settings; profile.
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
* Access rules: `App\Support\LegacyAccess` (admin everything, other roles their permissions — see **Roles**).

## Printed documents: language and country

**Settings > General > Printing** (classic `/generalset` and the panel's General Settings) chooses
the language and the country of every printed document — invoices (3 layouts + KYC), bills,
removed part, hedge vouchers, currency / metal vouchers (classic pages and `/admin/print/*`) and
the party / account statement sheets. Stored in `tbl_config.print_language` / `tbl_config.country`;
English + United Arab Emirates (the defaults) print exactly what the legacy app printed.

* **Persian (`fa`)**: right to left, bundled Vazirmatn font (`public/fonts/vazirmatn`, OFL — no
  CDN, prints offline), Solar Hijri dates (`1405/07/11`), Latin digits, amounts in words in
  Persian. Texts: `lang/fa/print.php` (the English text is the key; a missing key prints English).
* **Country**: only the UAE prints the tax content — "Tax Invoice" heading, company / customer
  TRN, the FTA reverse-charge declaration of the hedge vouchers and the Arabic captions. Elsewhere
  (Afghanistan) a document is a plain "Invoice", and its Subtotal / VAT lines print only when the
  document does carry VAT, so the printed lines always add up.
* Code: `App\Support\PrintLocale`, helpers `pt()` / `pdate()`. New print views: labels through
  `pt()`, dates through `pdate()`, logical CSS (`float: inline-start`, `margin-inline-start`,
  `text-align: end`) so the markup mirrors itself; classic print views also declare
  `@section('print-document', '1')`.
* Not covered: report pages printed from the screen (their Print button / DataTables print) and
  barcode labels stay English.

### Stamp

**Settings > General > Stamp** (classic `/generalset` and the panel's General Settings) uploads the
stamp the STAMP button prints on invoices, currency / metal vouchers and return notes, for every
branch. Stored like the logos: `public/assets/logo/<tbl_config.stamppicid>.png`. While none is
uploaded (`stamppicid` 0, or Remove Stamp) the legacy bundled stamps print — `assets/logo.png`
(branch 1, every invoice) / `assets/logo1.png` (branches 2–4). Print views show it through
`stampurl($stamppath)`.

## Metal transactions: normal and P2P

The enter / edit form (classic `/entertransactionm`, panel Metal Transactions) has a **Kind**
(`App\Support\MetalTransactionKind`; `?kind=p2p` presets it, the sidebars link both, it is fixed on edit):

* **Normal**: Type (Pay / Receive) + **Party**; the company is the other side. Stored with `to_party = 0`.
* **P2P**: **From Party → To Party**, no Type; the two must be different parties (the To list never
  offers the From party, and both controllers refuse it). Stored as `type = 2`, `party = From`,
  `to_party = To`, which is what party balances and the party statement already read as "From gives,
  To receives" (they mirror `type` for the `to_party` side). An older P2P stored with `type = 1`
  (metal `to_party → party`) is shown From / To accordingly and keeps its orientation when edited.
* **A P2P never moves the branch's non-barcoded stock** (create, edit and delete): the metal never
  passes through the company, as the stock reports and FIFO already assumed (`to_party = 0` only).
  An older P2P keeps the stock effect it had; editing or deleting it does not reverse it.

## Closing date

**Settings > General > Closing date** (classic `/generalset` and the panel's General Settings) sets
a company-wide closing date and the closing-date password; each branch can have its own closing date
(classic Branches add / edit modals, panel Branches form). A closing date is a **day and month without
a year** (`dd/mm`, stored `MM-DD`) and applies to **every year**: the books are closed up to the last
such day that has passed — with 31/12, up to 31/12/2025 all through 2026 and up to 31/12/2026 from
1/1/2027 (the day itself stays open until it is over; 29/02 is 28/02 outside leap years), every earlier
year included. A branch is closed up to the **later** of the two (each taken as its last passed date).
Creating, editing or deleting a transaction of that branch dated on or before it — invoices,
bills, returns, exchanges, fixings, currency / metal transactions, bank transfers (branch of the
"from" account), cheques, journals, openings, orders, stocktakings, metal transfers (either branch),
layaways, schemes; loans, positions and sales fixings (no branch) follow the global date — asks for
the closing-date password, **every time and for admins too**. An edit checks the stored and the new
date, so a document cannot be moved into or out of a closed period. Saves unlocked with the
password are noted in the document's audit log ("closed period: saved with the closing-date
password") and in `storage/logs`.

* No password set: closed periods cannot be changed at all.
* Changing a closing date so that less is closed today (an earlier last passed date), clearing it or
  changing the password needs the current password; closing more does not.
* 5 wrong passwords a minute per user are allowed.
* Not guarded (no effect on the figures): the invoice memo, invoice templates, order status, loan close / reopen,
  barcode-piece and attachment edits, party / account opening balances, location changes.
* Classic: a new transaction write route must be listed in `ClosingDateRules::FORMS` (or
  `DELETE_TYPES` for an `ajaxdelete` type). Panel: a new transaction create / edit page uses
  `GuardsClosingDateOnCreate` / `GuardsClosingDateOnEdit` (+ `$closingDocument`), other writing
  actions `ClosingDateFields::passwordField()` + `ClosingDateFields::authorize()`.

## Invoice templates

**Settings > Invoice Templates** (classic `/invoicetemplate` and the panel's Settings > Invoice
Templates) lets a user design the **retail** and the **wholesale** invoice sheet without touching
code: the item-table columns (order, printed heading, show / hide, alignment), which parts print
(logo, company name, document title, customer block and its fields, company TRN, gold-rate line,
column totals row, totals block, VAT lines, amount in words, FTA declaration, memo, customer
message, stamps, signatures, terms, branch footer, KYC page), paper size and margins, font and
size, six colours, the filler-row count, the stamp's size / position / offset, and free header,
footer and terms text.

* **Opt-in.** Until a document's switch is on, the four built-in sheets print **exactly** as
  before — the legacy views are untouched and are still the default. `?template=off` on
  `/invoice` or `/admin/print/invoice/{id}` forces the built-in sheet at any time, and
  "Restore Defaults" puts one document back.
* One template per document, company-wide (no per-branch and no named templates). Stored as JSON
  in `tbl_config.invoice_retail_template` / `invoice_wholesale_template`.
* A **live preview** on sample data shows the sheet while you edit. It reads no invoice, writes
  nothing and records no "Printed" audit event, so it also renders on an empty database
  (`/admin/print/invoice-template?doc=retail|wholesale`).
* Printed labels still go through `pt()` / `pdate()`, and a section flag can only ever *hide*
  something: the UAE tax content keeps its `PrintLocale::vat()` / `showVat()` / `arabic()` guards,
  so a template cannot make a non-VAT country print a Tax Invoice. A heading the user types is
  printed through `pt()` too, so it can be translated in `lang/fa/print.php` later.
* A template is structured data, never code: labels and free text are escaped, colours must match
  `#rrggbb`, fonts and enums are whitelisted and numbers are clamped. There is no `Blade::render`
  anywhere in the project.
* Not guarded by the closing date — a template is not a dated transaction.
* Code: `App\Support\InvoiceTemplate` (constants both UIs loop over, the column registry, the
  defaults, `normalize()`, `styles()`), `App\Support\InvoiceTemplateSample` (the preview's
  synthetic invoice), the shared sheet in `resources/views/print/template/*` with its two thin
  wrappers (`print/template/sheet.blade.php` for the panel, `pages/invoice-template-sheet.blade.php`
  for the classic UI), `Pages\InvoicetemplateController` + `pages/invoicetemplate.blade.php`,
  `App\Filament\Pages\InvoiceTemplates`, tests in `tests/Unit/InvoiceTemplateTest.php`.

## Metal revaluation

A revaluation re-states the **making charge** of stock that is already on the books; re-weighing
is the secondary case. It exists because stock making and weight **are** stock value: overwriting
`tbl_item_barcode.unitmaking` or `gweight` in place would silently move the balance sheet and make
last month's figures unreproducible, so the change is recorded as a dated document with the before
value, the after value and the signed difference on every line. Built from a client spec (an
8-step workflow plus a column sketch); there is no legacy file.

**The headline tool is the bulk making adjustment**: raise or lower the making of the ticked
pieces — or of every piece currently shown — by a percentage, or by a fixed figure applied either
**per gram** (added to the rate, so a heavier piece gains more) or **per item** (added to the
total, so every piece gains the same money). A negative figure lowers making, a rate can never go
below zero, and the rate is always taken from what stock holds *now*, so pressing Apply twice is
not silently compounded. The grid also has a free-text search over barcode / item code /
description, row ticks with "tick all shown", and both **New Unit Making** and **New Amount** are
editable and bound two ways.

* **Two stages.** Saving stores a **draft** (`status` 1) and touches no stock.
  **Approve & Post** (`status` 2, permission `metal_revaluation.approve`) is the only thing that
  writes stock. Everything lives in `App\Services\MetalRevaluationWriter`, which is **shared by
  both UIs** — a deliberate deviation from `FILAMENT_FORMS_BRIEF` (that rule exists so a panel page
  does not inherit a controller's `$_POST` shape; a static writer taking plain arrays has none), and
  the reason is that the stock write and the audit hook then exist in exactly one place.
* **Making amount is never stored anywhere in this app** — every report derives it as SQL
  `unitmaking * gweight`. So "New Amount" cannot be saved as an amount: the **rate is the
  authority** and the amount is derived from it (`New Amount / gweight`, and the rate wins when
  both arrive). Posting writes `gweight`, `gweighttag` and `unitmaking`, then recomputes `pweight`
  with `DB::raw('gweight * purity')` as a second statement, the house rule. Every report therefore
  reflects the new valuation with **no report changes**.
* **A row may change its making alone**, with no new weight: that is the normal case. A blank
  New G.Weight keeps the stock weight, and the printed tag is then left alone too (a tag only
  mirrors a *new* weight). A row counts as touched when any of the four New columns is filled.
* **The document records what the books will say, not what was typed.** `new_making` is recomputed
  from the stored rate, so a typed amount that does not divide evenly by the weight is recorded as
  the figure the reports will actually derive. Consequence: because the rate is kept to
  `amount_accuracy` (2) decimals, a **fixed per-item** adjustment lands on the nearest
  representable rate rather than exactly — on a 43.580 g piece, "+2.00 per item" becomes +2.18.
  Percentage and per-gram adjustments are exact. The grid shows the real resulting amount before
  anything is saved.
* **A blank New G.Weight means "untouched", never zero.** The grid loads every matching piece and
  most rows stay empty, and `num('')` is `0.0` — so a blank reaching the arithmetic would write 0
  over a whole branch's stock in one click. It is the first check in the row loop and the first test
  in `tests/Feature/MetalRevaluationTest.php`. A typed 0 or a negative weight is a write-off rather
  than a revaluation and is refused and reported, not stored.
* **Only in-stock pieces may be revalued** (`available` / `layaway` / `soldtoshopify` all clear).
  `MakingPnlByBarcode` reads the *live* barcode row even for sold pieces, so revaluing one would
  silently rewrite the making profit of a closed invoice. `soldtoshopify` holds a Shopify id, not a
  flag, so it is tested against 0. The locked set is re-read **at posting time**, not at load time,
  and a line whose current `gweight` no longer matches what the draft recorded is refused as stale
  rather than overwriting somebody else's re-weigh; both are reported back to the user.
* **A posted revaluation is immutable.** It is corrected by entering another revaluation. Reversal
  is unsound in general: between posting and reversing a piece may have been revalued again,
  re-weighed by Print Batch, moved, sold, put on layaway or listed on Shopify, so restoring the old
  weight would overwrite a *newer* truth. Only a draft can be edited or deleted (`ajaxdelete`
  type 42, `LegacyDeleter::deleteMetalRevaluation()`).
* **`gweighttag` feeds Shopify** (it is published as the product weight and the reconciliation pages
  compare against it), so the grid badges pieces with a `shopifyid` and the save confirmation says
  how many will show as weight-mismatched until the next product update.
* **Known limitation, by design.** `tbl_item_barcode` has no date column, so stock making is always
  "as of now" for every report date (`Reports\BalanceSheet` sums the barcode table with no date
  filter). A revaluation today therefore changes the printed stock figure of a past balance-sheet
  date. This cannot be fixed without rearchitecting stock valuation.

### Non-barcoded stock

The Non-Barcodes half of the spec, on its own page (`/metalrevaluationnonbarcode`, panel
`CreateNonBarcodeRevaluation`). It is a separate page rather than a second section of the barcode
grid because the two kinds share only half their columns — non-barcoded stock has no barcode, no
printed tag, no location and no Shopify id, but it does have a piece count — and because the row
keys come from different tables whose ids **overlap** (`tbl_item.id` vs `tbl_item_barcode.id`), so
one grid holding both would be one off-by-one away from writing a piece's weight onto an item's
aggregate. The two POST families (`revalbarcodeid[]` vs `revalitemid[]`) are kept distinct for the
same reason. One document therefore holds one kind; the shared view / print / list pages carry a
**Kind** and a **Qty** column so a reader can tell which.

* **Non-barcoded stock now carries a making rate**, `tbl_item_nonbarcode.unitmaking`, mirroring
  `tbl_item_barcode` exactly: the RATE is stored and the amount is always derived as
  `unitmaking * rem_gweight`, so the house rule holds. A second `totalmaking` column was
  deliberately not added — on a running balance that is a live figure, and the house rule exists
  precisely so a live amount cannot go stale against the weight beside it.
* **A row is an AGGREGATE per item + branch, not a piece.** "Stock of item X in branch Y" is a SUM,
  because the legacy delta rule leaves a second signed-delta row behind whenever it cannot adjust
  in place. So making is `SUM(unitmaking * rem_gweight)` and the displayed rate is its weighted
  average (`fetchnonbarcodemakingrate()`). The **invariant** that makes this exact: `post()` SETs
  one uniform rate across every row of the pair, **after** the weight delta, so a row
  `adjustNonBarcodeStock()` has just inserted is covered too — afterwards the weighted average *is*
  the stored rate and `SUM(unitmaking * rem_gweight)` equals the document's `new_making` to the
  last fils.
* **Staleness is strict**, as for a barcoded piece: a line is refused when the live
  `SUM(rem_gweight)` no longer matches what the draft recorded. The weight delta would compose, but
  `amount_difference` — the figure that was approved, is audited and will feed the journal seam —
  was computed against the old base. The guard also guarantees a row exists to receive the rate and
  that stock cannot be driven negative. A refused non-barcoded line is reported as `'N|<item id>'`,
  the same notation `MetalRevaluationAuditService::lineIdentity()` uses; `skipped` stays
  barcode-only, because an aggregate has no `available` / `layaway` / `soldtoshopify`.
* **Stock-in carries its making.** Every document that posts non-barcoded stock now also carries
  its line's rate onto the balance row. Weight is additive and a rate is not, so the direction
  decides: a stock **IN** blends the arriving rate into what is on hand (a moving average over the
  making value, `nonbarcode_blend_rate()`), a stock **OUT** leaves the rate alone because stock
  leaves at the prevailing rate, and the signed-delta INSERT of an OUT carries
  `fetchnonbarcodemakingrate()` so the aggregate loses exactly the value that left.
  `tbl_transfer_metal` and `tbl_transaction_metal` have no making columns at all, so a transfer
  moves the **source branch's** prevailing rate with the weight, and a metal transaction (one
  branch, both directions) leaves the rate untouched.
  **The blend is always its own statement, placed before the `rem_*` update** — MySQL evaluates
  UPDATE assignments left to right, so folding it into the array would make the result depend on
  whether `unitmaking` happened to be listed before `rem_gweight`: a silent valuation error with no
  symptom. Same house rule as re-deriving `pweight` with a second statement.
* **A stored rate is clamped at 0**, on both the write and the read side: a making rate is never
  negative, but a document line can carry a negative making (there is a purchase line with
  `unitmaking = -496` in the development data), and without the clamp that would subtract making
  from the balance sheet. `nonbarcode_blend_rate()` wraps its result in `GREATEST(0, ...)` and
  guards a non-positive denominator; `fetchnonbarcodemakingrate()` returns 0 for a non-positive
  aggregate weight and for a negative result.
* **A percentage cannot lift a rate of 0**, and non-barcoded stock starts with no rate until a
  document gives it one, so the first rate is set with a **fixed, per gram** figure. **Per item**
  adds the figure once per grid row, and a row is the item's whole stock in the branch, not one
  piece. Both notes are on the page.
* **Reports now count it.** `BranchStock` / `BranchController` and `Reports\BalanceSheet` /
  `Balancesheet1Controller` no longer show zero making for non-barcoded stock: they multiply
  `fetchnonbarcodemakingrate()` by **the weight the page itself prints**, rather than taking
  `SUM(unitmaking * rem_gweight)` off the balance table, so each row stays internally consistent —
  `making / gweight` is a rate a reader can look up. With no rate set the figure is 0, exactly as
  before, so the rollout is quiet until the first revaluation posts.
* **`fetchavailabilitynonbarcodes()` gained a twelfth source**: a POSTED revaluation's
  `new_gweight - old_gweight` over `tbl_metal_revaluation_details` (non-barcoded lines only).
  Without it a re-weigh would be invisible to that helper's seven consumers — it writes only the
  `tbl_item_nonbarcode` balance, which the helper never reads — so the new making figure would move
  while the weight beside it did not. It is a *difference* rather than a movement, additive like the
  other eleven, and cannot double-count because nothing else feeding the helper reads that table.
* **Dev fixture**: `php artisan ej:seed-nonbarcode-stock [--branch=1] [--items=3] [--remove]`.
  Nothing in the development database holds non-barcoded stock, so the grid and the report figures
  have nothing to show without it. It writes balance rows (the first item deliberately in **two**
  rows at different rates, to exercise the weighted average and the uniform-rate invariant) plus
  one `tbl_opening_details` row per item, because the reports derive their weight from the
  transaction tables rather than from the balance.
* **Not yet built** (designed, deferred): posting the net making difference to `tbl_journal` as a
  revaluation gain / loss — the seam is the bound no-op `App\Contracts\PostsMetalRevaluation` /
  `NullMetalRevaluationPosting`, which now has a real non-barcoded `amount_difference` to post.
  `App\Support\Fifo\NonBarcodeMovements` does not yet know about revaluations either.
* Code: `App\Services\MetalRevaluationWriter`, `App\Services\MetalRevaluationAuditService`,
  `App\Filament\Support\MetalRevaluationAuditDiff`, models `MetalRevaluation` /
  `MetalRevaluationDetail` / `MetalRevaluationAudit`, `Pages\MetalrevaluationController` and
  `Pages\MetalrevaluationnonbarcodeController` (+ the list / view / report / audit controllers)
  with `pages/metalrevaluation.blade.php`, `pages/metalrevaluationnonbarcode.blade.php` and
  friends, `App\Filament\Resources\MetalRevaluations\*`, the helpers
  `fetchnonbarcodemakingrate()` / `nonbarcode_blend_rate()` in `app/Support/helpers.php`, tests in
  `tests/Feature/MetalRevaluationTest.php`.

## Gold ledger (Gold Trading P&L and Making P&L)

Port-era feature, no legacy file. A perpetual, **stored** cost ledger behind two P&Ls that the
business keeps **separate and never adds together**:

* **Gold Trading P&L**: the profit or loss on *priced* gold bought and sold. It is measured in pure
  grams, at the agreed rates, against the actual FIFO acquisition cost.
* **Making P&L**: making charges earned, against the making cost of the very piece or weight they
  were earned on.

It does not replace the guidance-sheet *Profit & Loss Statement* (`TradingProfitService`), the
replay-only non-barcode FIFO block on *Position & Non-Barcoded Profit*, or the legacy *Making PnL By
Barcode*. All three are unchanged.

### The business rules (decided with the shop, 2026-10-25)

* **Only priced gold has a FIFO cost.**
  * Layers are created by the priced gold coming in:
    * Fix purchases (`billtype` 2, the line's gold = `subtotal − totalmaking`, VAT-free, base
      currency);
    * buy fixings (`tbl_fix_metal.type` 0);
    * openings;
    * Fix sales returns.
  * Layers are consumed by the priced gold going out: Fix sales, sell fixings (type 1) and Fix
    purchase returns.
  * The pool is **one per metal, company-wide, in pure grams**. Fixings carry no item, so the pool
    cannot be per item, and branch transfers do not change a cost.
* **Unfix documents only record weight.** An Unfix document (type 1) creates no layer: its pure
  grams become an **obligation** with the party (`tbl_ledger_obligation`, `+` the party owes the
  company, `−` the company owes the party — the signs of `fetchpartbals()`).
  * Fixings, metal vouchers and Unfix returns settle obligations, matched FIFO
    (`tbl_ledger_obligation_match`).
  * A party-to-party voucher moves an obligation between two parties.
* **A hedged Fix invoice or bill** (with the `tbl_fix_metal` row its writer inserts) is netted to
  an Unfix one, exactly as party balances net it.
* **A priced disposal short of priced grams is refused** in both UIs: "Fix the metal first".
  * The check counts only the layers dated on or before the document.
  * During the history rebuild such a document is recorded as an `uncovered_gold` exception
    instead, and excluded from the realised result.
* **Openings** take `tbl_opening.cost_per_pure_gram` (an optional field on the opening form). When
  it is blank, the opening is costed at the gold rate on the books for its date
  (`App\Support\Fifo\MarketRate`, a deemed cost), and that rate is frozen on later reposts.
* **Making is recognised independently** on Fix and Unfix documents, and is **matched to the sale**.
  * Every barcode piece gets its own making layer: the line's making split by the pieces' gross
    weight, found by the barcode number, which survives branch transfers.
  * Weight stock is FIFO per item by gross gram.
  * A piece leaves whole even if a revaluation re-weighed it.
  * An exchange carries the making of what it took out into what it brought in.
  * A metal revaluation changes the live `unitmaking` but **never** this recorded cost, and the
    ledger is never given a gold market value: the unrealized gain lives only in the valuation
    report.
* **Edits and deletes stay as free as before.**
  * Each save reverses the document's posting (an exact restore of the layers it took) and posts
    the new version.
  * Allocations other documents hold on its layers are re-homed at their frozen cost.
  * A re-priced layer posts a dated **cost adjustment** or **making variance**.
  * An edit or delete is refused only when it would take back priced grams a later document
    already used. The message names that document.
* **Manufacturing** (WIP, scrap, wastage, production making cost) is not built. Pool kinds 4 and 5
  are reserved for it.

### How it is wired

* **The call.** Every document writer in both UIs ends its own transaction with
  `App\Services\GoldLedger\GoldLedger::sync(SourceType::X, $id)`. The Classic hooks are marked
  `PORT-ERA ADDITION … keep on re-port`.
* **What sync does.** It maps the document as it is now (`Mapping\*Mapper`; a deleted document maps
  to nothing). `App\Support\GoldLedger\LedgerPoster` then applies the plan.
  * The plan is idempotent by fingerprint.
  * Pools are locked `FOR UPDATE` in id order.
  * Everything is computed in `BigDecimal` (`Dec`) and stored in `DECIMAL` columns.
* **When sync fails.** Only a `LedgerRefusedException` (live ledger) aborts the save. Any other
  ledger failure is rolled back to its savepoint and recorded as a `sync_failed` exception, so a
  ledger bug never stops invoicing.
* **Where a refusal shows.** Classic shows a SweetAlert (redirect, or JSON 422 for AJAX); Filament
  shows a persistent notification (`ReportsLedgerRefusal`).
* **Item metal.** `tbl_item.metal` (`ItemMetal`) puts an item's metal in the right pool. Existing
  items were classified from their karat label and description; unclassified ones are reported.
* **Tables:** `tbl_ledger_document`, `_posting`, `_pool`, `_layer`, `_allocation`, `_event` (the P&L
  fact table), `_obligation`, `_obligation_match`, `_exception`, `_run`, plus `tbl_metal_rate_history`
  (written by `MetalRates::set`) and `tbl_ledger_valuation_snapshot` / `_line`. Posted rows are never
  edited, only re-statused, each change naming the posting that made it.

### Reports

All of them are in the **Gold Ledger** group in both UIs.

* **Gold Trading P&L**: each disposal with its gold value, FIFO cost and result, and the FIFO layers
  it consumed.
* **Making P&L**
* **Gold Inventory Valuation**: unrealized. It shows priced grams left × the current pure rate
  against their FIFO cost, the making inventory at cost, and an obligations memo. "Save snapshot"
  stores the figures and touches no layer.
* **Gold Business Summary**: the blocks side by side, no combined total.
* **Gold Obligations**
* **Ledger Reconciliation** (admin): exceptions, runs and verification.

Services: `App\Services\GoldLedger\Reports\*`.

**Filament pages** (group **Gold Ledger**, `App\Filament\Pages\Reports\GoldLedger\*` on the bases
`GoldLedgerPage` / `EventPnlPage`):

* `/admin/reports/gold-trading-pnl`, `gold-making-pnl`, `gold-inventory-valuation`,
  `gold-business-summary`, `gold-obligations`, `ledger-reconciliation` (admin);
* the same `profitandlosssheet` access as the Classic pages;
* test: `tests/Feature/GoldLedger/FilamentReportsTest.php`.

**Classic pages** (Reports section > Gold Ledger; base `Pages\GoldLedgerReportController`):

* the URLs are `/goldtradingpnl`, `/goldmakingpnl`, `/goldinventoryvaluation` (POST = Save
  snapshot), `/goldbusinesssummary`, `/goldobligations` and `/ledgerreconciliation` (`?verify=1` runs
  the verification);
* each is aliased to `profitandlosssheet.php` in `EnsureAllowedUrl::ALIASES`, the audience of the P&L
  pages, and `/ledgerreconciliation` is also admin only (`Permissions::ADMIN_ONLY_PAGES`);
* the FIFO layers and obligation movements modals are filled by `ajax/ajaxgoldledgerlayers` and
  `ajax/ajaxgoldledgermovements`;
* the shared filter bar is `pages/partials/gold-ledger-filters`;
* test: `tests/Feature/GoldLedger/ClassicReportsTest.php`.

### Go-live checklist

1. `php artisan migrate`
2. Items without a metal (seeded, or restored with `ej:import-backup` — the legacy schema has no
   such column) are classified from their karat / description by
   `php artisan ej:ledger-classify-items` (the rebuild runs it too). Correct any wrong one on the
   item form, and set the ones it cannot tell (the `unclassified_metal` exceptions).
3. `php artisan ej:ledger-rebuild --dry-run`, then `php artisan ej:ledger-rebuild`. This empties the
   ledger and replays every document in date order (inflows before outflows on the same day) in
   soft mode.
4. Work through the exceptions on **Ledger Reconciliation**:
   * `uncovered_gold`: Fix sales of gold that was never priced; after go-live these are refused;
   * `unlinked_return`;
   * `hedge_mismatch`;
   * …

   Correct the data, then rebuild again.
5. `php artisan ej:ledger-verify` must report "consistent". `--repair` reposts stale documents, e.g.
   ones saved while a rebuild ran.
6. `php artisan ej:ledger-golive`. Refusals are enforced from then on. `--off` returns to soft mode,
   and `ej:ledger-rebuild` then needs `--force`.

### Known limitations

* **Hedge positions.** `tbl_position` hedges are not part of priced FIFO. `fetchpartbals()` counts
  them, so verify reports that difference.
* **Fixings are gold.** `tbl_fix_metal` has no metal column, and party metal openings are read as
  gold.
* **Silver openings.** The book rate is a gold rate, so a silver opening without a cost of its own
  is costed at 0 and reported.
* **Karat-rate pricing** puts the karat margin into gold revenue and gold cost.
* **Foreign-currency wholesale making.** The split inherits `TradingProfitService`'s convention.
* **No FX remeasurement.**
* **Same-date FIFO order** is the document rank, then id, then line position. It is not the time of
  entry (dates have no time).
* **Classic refusals lose typed lines.** A refused Classic form is redirected back, and lines built
  in JavaScript must be typed again. There is no advisory pre-check before submit yet.
* **Classic voucher edit drift.** The Classic metal-voucher edit puts back only the first line's
  stock (legacy bug, not fixed here), so physical stock can drift from the ledger. Verify shows it
  as "unexplained".
* Code: `App\Support\GoldLedger\*` (engine, pure PHP), `App\Services\GoldLedger\*` (mappers, DB
  store, rebuild / verify, reports). Tests: `tests/Unit/GoldLedger` (DB-free:
  `vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Unit/GoldLedger`)
  and `tests/Feature/GoldLedger` (`APP_ENV=testing vendor/bin/phpunit --no-configuration
  tests/Feature/GoldLedger`).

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
php artisan ej:ledger-rebuild [--dry-run]   # rebuild the gold ledger from every document (see "Gold ledger")
php artisan ej:ledger-verify [--repair]     # check the gold ledger against the documents and the stock
php artisan ej:ledger-golive [--off]        # enforce gold-ledger refusals (or back to soft mode)
```

## Roles and permissions

Roles are managed by admins in either UI — classic **Users > Roles** (`/viewroles`, `/editrole`) or
the panel's **Users > Roles** (`/admin/roles`): create a role, tick what it may do, then give it to users
on **Users > View Users**. Both screens edit the same data and the same rules apply in both UIs.
No package is involved (no Spatie / Shield).

* **Resources** — one card per resource with the actions it has: View, Create, Edit, Delete, Print
  (e.g. an "Invoice printer" role = Invoices: View + Print).
* **Pages** — every other legacy page (reports, settings, Shopify ...).
* **Special** — *Documents of all users*: without it a non-admin only lists and prints the invoices,
  bills, layaways and transactions it created (the legacy rule went by an invoice's salesman, which is
  a `tbl_salesman` id now, not a user).

How it fits together:

* `App\Support\Permissions` is the registry: `<subject>.<action>` names (`invoice.print`), the legacy
  pages each action opens, `page.<name>` for the other pages, the special permissions and
  `MODALS` (the permission each classic modal form needs).
* `tbl_role_permission` (model `RolePermission`) stores one row per granted permission. Saving a role
  (`Role::syncPermissions()`) also rewrites `tbl_role.allowedurls` from them, so everything that checks
  pages (the `allowed.url` middleware, `LegacyAccess::allows()`, the print pages) follows.
* Checks: `LegacyAccess::can('invoice.print')`, `$user->hasPermission(...)`, or the Gate —
  `$user->can('invoice.print')`, `@can('invoice.print')`, `->authorize('invoice.print')`.
* **Classic UI** (`layouts/app.blade.php`):
  * the sidebar shows a link when the role may open its page (`$page('viewinvoices')`) and a modal
    button when it has the form's permission (`$can('party.create')`); empty groups disappear;
  * **Sidebar**: every group's rule is one flag in the `$nav` map at the top of the menu, and the groups
    are laid out under the section of the business they belong to — **Sales** (invoices, credit notes,
    orders, layaway), **Purchasing** (bills, debit notes), **Inventory** (items, barcodes, transfers,
    exchanges, locations, stocktakings), **Metal Position** (fixings, trading, revaluations),
    **Parties & Settlements** (parties, metal / currency transactions, schemes, loans), **Accounting**
    (accounts, journals, cheques, bank transfers, openings), **Reports** and **Administration** (users,
    settings, Shopify); Daily Report, Reminders, the Audit Log and the branch links stay above the first
    heading. `$section` is the OR of its groups, so a heading never shows above pages the role may not
    open. The menu is an accordion: opening a group folds the open one away, and the group holding the
    current page opens itself with the link highlighted. Opening and closing a group is the
    sidebar's own script, not AdminLTE's treeview: AdminLTE adds `.menu-open` only in the
    slide-down **completion** callback, and both its accordion and its "click again to close" read
    that class, so either can be wrong for the first 300ms after a click — long enough to leave
    several groups unfolded at once. The handler therefore takes the click
    (`stopImmediatePropagation`) and does the whole toggle itself, at every level of the menu.
    `data-accordion="true"` stays on the `<ul>` as a best-effort fallback if the script never runs. A heading can also be clicked, and the sections are an
    accordion of their own: opening one folds away the one that was open, so a single part of the
    business is on screen at a time (clicking the open one folds it too, leaving none). On load the
    section holding the page being shown wins; otherwise the one left open last time comes back,
    kept in `localStorage` per browser. The Filament panel
    has one level of grouping, so `AdminPanelProvider::GROUPS` carries the same order with the section
    boundaries as comments. Test: `tests/Feature/SidebarNavigationTest.php`.
  * on a resource's list / view pages the layout disables the record buttons of the actions the role
    lacks — by the legacy class names `btnedit*`, `btndelete*`, `btnprint*` — plus links to pages it may
    not open and buttons of modal forms it may not submit (`LegacyAccess::classicRules()`);
  * the server checks the same: pages via `allowed.url`, `/modals/*` via `EnsureModalPermission`,
    `/ajax/ajaxdelete` via `AjaxController::DELETE_PERMISSIONS`, print pages via `<subject>.print`.
* **Panel**: resources `use HasPermissions` with `protected static string $permission = 'invoice';`,
  which maps Filament's view / create / update / delete authorization to the role's permissions; the
  shared print / edit / delete buttons (`LegacyList`, `LegacyActions`, `DocumentViewActions`) check the
  permission of the resource they are shown in, and `/admin/print/*` checks `<subject>.print`.
* Role 1 = Admin can do everything and is never stored; the audit logs stay admin only. 2 = Salesman
  and 3 = Shopify keep their landing pages and salesman-only form rules. Roles 1-3 cannot be deleted,
  nor can a role that active users still have. Other roles start on the daily report or their first
  list after login. Only an admin can change an admin account or give the Admin role.
* Adding a resource: add it to `Permissions::RESOURCES` (and its modals to `Permissions::MODALS`),
  `use HasPermissions` in the Filament resource, and wrap its classic sidebar entries in `$page(...)` /
  `$can(...)`; name its classic record buttons `btnedit…` / `btndelete…` / `btnprint…`.
