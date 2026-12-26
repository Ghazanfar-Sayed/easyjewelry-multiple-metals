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
| *(new)* VAT quarter | `tbl_config.vat_period` (`App\Support\VatPeriods`): 1 / 2 / 3 = the month the company's first VAT quarter starts in (Jan-Feb-Mar…, Feb-Mar-Apr…, Mar-Apr-May…), 0 = monthly; default 2 = the legacy hard-coded Nov-Dec-Jan, Feb-Mar-Apr, May-Jun-Jul, Aug-Sep-Oct. The period buttons of the VAT Report and of every VAT Reports page are the periods that end in the current year (`VatReport::quarters()`). Changed on the VAT Report page — Filament header action "VAT Quarter", classic form posting to `POST /vatreport` (`VatreportController::store`) — by users who may open `generalset.php`. Test `tests/Feature/VatPeriodsTest.php` |
| *(new)* VAT codes | table `tbl_vat_code` (unique `code`, `name`, `rate` %) + optional `tbl_item.vat_code_id` (no FK; NULL or 0 = none), seeded SR (the configured VAT rate) / ZR / EX / OS, existing items given SR when taxable and ZR when not; page `/viewvatcodes` (`ViewvatcodesController`), modals `modaladdvatcode` / `modaleditvatcode`, `ajaxedit` / `ajaxdelete` type 43 (a code items use is kept), VAT Code select in the Add / Edit Item modals (`modals/partials/vat-code-select.blade.php`) and the Filament item form, VAT Code column and filter on the item lists, VAT code in the item audit, Filament `VatCodeResource` (`/admin/vat-codes`, Metal Items), permissions `vat_code.*` (granted to the roles with the matching `item.*`). A code with a rate above 0 is taxable: an item with a code takes `tbl_item.taxable` from it (`App\Models\VatCode`, enforced by the modals and the `Item` model; a rate change moves the items of the code), a karat preset picks SR / ZR with its flag. The invoice / bill line VAT still comes from the taxable flag and the VAT rate of General Settings, not from the code's rate. Test `tests/Feature/VatCodeTest.php` |
| *(new)* metal types | table `tbl_metal_type` (`App\Models\MetalType`, `App\Support\Metal`; **Gold is id 1**, seeded, never deleted, priced by the karat rates; any other type has `rate` = base-currency price of one **pure** gram), required `tbl_item.metal_type_id` (DEFAULT 1) and `tbl_branch_metal_type` (one or more per branch; `Branch::metalTypes()`), migration `2026_10_27_000000`. Page `/viewmetaltypes` (`ViewmetaltypesController`), modals `modaladdmetaltype` / `modaleditmetaltype`, `ajaxedit` / `ajaxdelete` type 43 (Gold and a type in use are kept: `MetalType::inUse()`), Classic sidebar Administration > Settings, Filament `MetalTypeResource` (Settings group), permissions `metal_type.*` (granted with `branch.*`). Item forms: Metal Type select, Gold picks a karat, any other metal an optional fineness label (e.g. 925) and a typed purity; `MetalRates::karats()` only counts Gold items. Branch forms: multi-select. **Pickers** of a branch's documents only offer its metals (`getavailableitems()`, `fetchselectitems()`, the edit-page helpers, `ItemPicker` / `BillItemPicker` / `ReturnItemPicker` / `ExchangeItemPicker` / `TransactionMath` / `LegacyOptions` via `Metal::whereTraded()` / `tradedItemIds()`), and saving refuses an item of an untraded metal (`Metal::untradedItems()` in the 11 Classic create controllers and the transfer modals, `Metal::assertTradedAt()` in the Filament create pages and Transfer Metal). **Pricing**: only a Gold line takes a karat rate; another metal's line on a Fix document is pure weight × its rate (0 while it has none, never a gold rate) — `KaratPricing::metalValue()` (Filament), `window.ejKaratValue()` / `window.ejMetalValue()` + a hidden `.pmetaltype` per row (Classic create and edit pages). Not yet split by metal: the stock / P&L reports and each party's metal balance (`fetchpartbals()` is one figure for every metal). Tests `tests/Feature/MetalTypesTest.php` |
| *(new)* party types | table `tbl_party_type` (`App\Models\PartyType`; ids 1 Retail, 2 Business, 3 Partners & Equities, 5 Online kept for `tbl_party.type`, new types from 6; flags `is_partner` = balance-sheet Partners & Equities block instead of Party Balances, `no_trn` = TRN cleared/locked; the 4 built-in types can be renamed only), page `/viewpartytypes` (`ViewpartytypesController`), modals `modaladdpartytype` / `modaleditpartytype`, `ajaxedit` / `ajaxdelete` type 40, type options in the party modals (`partials/party-type-options`), Filament `PartyTypeResource` (`/admin/party-types`), permissions `party_type.*` |
| *(new)* salesmen | table `tbl_salesman` (`App\Models\Salesman`; name, optional e-mail, branch (0 = all), `active` — like a user without role / password, salesmen do not log in). `tbl_invoice.salesman` holds its id: the migration copied the legacy salesman users under the same ids (active Salesman-role users active, other users that invoices name inactive); `ej:import-backup` does the same after an old-app dump. Delete makes a salesman an invoice uses inactive instead (`Salesman::deleteOrDeactivate()`). Page `/viewsalesmen` (`ViewsalesmenController`), modals `modaladdsalesman` / `modaleditsalesman`, `ajaxedit` / `ajaxdelete` type 41, invoice select `salesmanoptions()` / `fetchselectsalesman()` (active salesmen; pre-selects `defaultsalesman()`, the one with the logged-in user's e-mail), names `fetchsalesmanname()`, Filament `SalesmanResource` (`/admin/salesmen`), permissions `salesman.*` |
| *(new)* party in several branches | Add Party's Branch is a multi-select with "All Branches" (users who see every branch): one `tbl_party` row per chosen branch, own id, same details, skipping branches that already have that contact number + currency (`Party::createInBranches()`; Classic `ModaladdpartyController`, Filament `CreateParty`). Edit Party's branch (read-only in legacy) can be changed while the party has no records in it (`Party::branchLocked()`, `ajaxedit` type 5 `branchlocked`) |
| *(new)* Edit Party edits the KYC block | the legacy add modal collects place of birth, birthday, passport / ID, nationality, residential status, address, source of fund, political connection and employment status / details, and `invoice.php` prints them, but `modaleditparty.php` had none of those inputs — a wrong passport number or birthday could never be corrected. Both UIs now edit them: Classic `modals/modaleditparty.blade.php` (ids `<column>editparty`, filled from `ajaxedit` type 5, saved by `ModaleditpartyController`) and Filament `PartyForm` (the KYC section is no longer `hiddenOn('edit')`). `tbl_party.birthday` is NOT NULL, so a party added without one holds `0000-00-00`: both forms read that back as an empty date box (`EditParty::mutateFormDataBeforeFill()`, which the picker would otherwise show as 30/11/-001). Test `tests/Feature/PartyKycFieldsTest.php` |
| *(new)* edit reminder | the legacy app could only add / delete reminders: modal `modaleditreminder` (`Modals\ModaleditreminderController`, date + memo, creator / created_at kept), Edit button on `/viewreminders`, `ajaxedit` type 38, Filament `EditReminder` page (`/admin/reminders/{id}/edit`), permission `reminder.edit` |
| *(new)* metal fixing audit | `App\Services\FixMetalAuditService` (+ `captureFixMetalState()` / `recordFixMetalAudit()`), table `tbl_fix_metal_audit`, pages `/fixmetalaudit` + `/fixmetalauditdetail`, Filament `FixMetalAuditResource` |
| *(new)* metal transaction audit | `App\Services\TransactionMetalAuditService` (+ `captureTransactionMetalState()` / `recordTransactionMetalAudit()`), table `tbl_transaction_metal_audit`, pages `/transactionmetalaudit` + `/transactionmetalauditdetail`, Filament `TransactionMetalAuditResource` |
| *(new)* currency transaction audit | `App\Services\TransactionCurrencyAuditService` (+ `captureTransactionCurrencyState()` / `recordTransactionCurrencyAudit()`), table `tbl_transaction_currency_audit`, pages `/transactioncurrencyaudit` + `/transactioncurrencyauditdetail`, Filament `TransactionCurrencyAuditResource` |
| *(new)* bank transfer audit | `App\Services\BankTransferAuditService` (+ `captureBankTransferState()` / `recordBankTransferAudit()`), table `tbl_bank_transfer_audit`, pages `/banktransferaudit` + `/banktransferauditdetail`, Filament `BankTransferAuditResource` |
| *(new)* metal transfer audit (metal transfers are called "Contra" on screen since 2026-12-26; tables, URLs, classes and the `transfer_metal` permission keep the old name) | `App\Services\TransferMetalAuditService` (+ `captureTransferMetalState()` / `recordTransferMetalAudit()`; Added / Deleted only — transfers have no edit form or print), table `tbl_transfer_metal_audit`, pages `/transfermetalaudit` + `/transfermetalauditdetail`, Filament `TransferMetalAuditResource` |
| *(new)* location change audit | `App\Services\LocationChangeAuditService` (+ `captureLocationChangeState()` / `recordLocationChangeAudit()`; one Added event per `tbl_location_change` batch: Change Location, barcode items pages, `/initiatenewinventorylocationsystem`), table `tbl_location_change_audit`, pages `/locationchangeaudit` + `/locationchangeauditdetail`, Filament `LocationChangeAuditResource` |
| *(new)* cheque audit | `App\Services\ChequeAuditService` (+ `captureChequeState()` / `recordChequeAudit()`; covers `tbl_expense_main` + `tbl_expense`, incl. the single-line editexpense1 / viewexpense1 saves), table `tbl_cheque_audit`, pages `/chequeaudit` + `/chequeauditdetail`, Filament `ChequeAuditResource` |
| *(new)* income audit | `App\Services\IncomeAuditService` (recorded inside `App\Support\IncomeDocument::save()` / `delete()` and the two income print controllers; covers `tbl_income_main` + `tbl_income`), table `tbl_income_audit`, pages `/incomeaudit` + `/incomeauditdetail`, Filament `IncomeAuditResource` |
| *(new)* journal audit | `App\Services\JournalAuditService` (+ `captureJournalState()` / `recordJournalAudit()`), table `tbl_journal_audit`, pages `/journalaudit` + `/journalauditdetail`, Filament `JournalAuditResource` |
| *(new)* metal opening audit | `App\Services\OpeningAuditService` (+ `captureOpeningState()` / `recordOpeningAudit()`), table `tbl_opening_audit`, pages `/metalopeningaudit` + `/metalopeningauditdetail`, Filament `OpeningAuditResource` |
| *(new)* party opening balance audit | `App\Services\PartyOpeningAuditService` (+ `capturePartyOpeningState()` / `recordPartyOpeningAudit()`; also logs every `/updateopening` run), table `tbl_party_opening_audit`, pages `/partyopeningaudit` + `/partyopeningauditdetail`, Filament `PartyOpeningAuditResource` |
| *(new)* shareholders and Metal Opening "From" | a Shareholders account per branch (`tbl_account.type` 11, `App\Models\Account`): the total of the branch's partner parties (`fetchshareholdersbal()`), with no opening or postings of its own, editable but not deletable. A default partner party per branch (`tbl_party.is_system`, `Party::ensureShareholders()`): editable, not deletable. `tbl_opening.from_party` credits that shareholder with the opening's weight and making (`fetchpartbals()`, party statements, Trial Balance, gold sheet). `tbl_opening.locked` keeps an opening of tagged stock from being edited or deleted, because editing re-creates its pieces under new barcode numbers. The reports print capital positive and a shortfall negative (`Account::capital()`): Balance Sheet, Chart of Accounts and Account Balances, whose totals leave it out, and Assets & Liabilities, where it is its own table instead of part of the Party Balance. Statements and the Trial Balance keep the ledger's sign. Tests: `ShareholderOpeningTest`, `ShareholdersAccountTest` |
| *(new)* locked Metal Opening: correct its pieces | An administrator (role 1) may correct the barcoded pieces of a locked opening (`tbl_opening.locked` = 1, the fresh-start stock) that are still in stock — description, purity, gross / tag weight, making (unit or total), remarks — on `/editopening?id=` (view `pages/editopening-pieces`, trait `Pages\Concerns\EditsLockedOpeningPieces`) and in the panel's Edit Opening (`$piecesOnly`, schema `Openings\Schemas\OpeningPiecesForm`); both call `App\Services\OpeningPieceEditor`. Pieces are corrected **in place** (same id and barcode number, pure weight by `DB::raw('gweight * purity')` as the barcode pages do), then each touched opening line and the opening's header totals are re-added from the pieces, so stock (pieces), the shareholder in "From" (`fetchpartbals()`) and the Trial Balance (lines) agree. Sold / out, layaway and Shopify pieces, non-barcoded lines, the date and "From" stay read-only, nothing is added or removed, and the opening stays locked (no delete). A blank keeps the stored value and a value counts as changed only at the precision the form shows. Closing date (`editopening` rule, `GuardsClosingDateOnEdit`) and edit lock apply as on the ordinary edit; the save is one "Edited" `OpeningAuditService` event whose snapshot now carries the pieces (`pieces`, compared by barcode number: "Piece <barcode> - <field>"). Non-admins, and a locked opening without pieces, still get the lock message. Test `tests/Feature/OpeningBarcodeEditTest.php` |
| *(new)* Cash account type | `tbl_account.type` 12 (`Account::CASH`), offered beside Bank when an account or a detail type is added (Classic, panel and the `+` of a cheque's Paid from select). `Account::MONEY_TYPES` (Bank + Cash) is what every bank figure reads: Balance Sheet ("Cash Balance" under "Bank Balance"), Company Balance Sheet, Metal & Currency Position, cash flow, Insights, the openings register. The Chart of Accounts filter has `accounttype=money` for both sections. No migration; existing accounts keep their type. |
| *(new)* Chart of Accounts type filter and last movement | `?accounttype=` on `/chartofaccounts` and `filters[accounttype]` on Filament `Reports\ChartOfAccounts` (`Account::chartTypeOptions()`: each account type, Party Balance, Federal Tax Authority) show one section with its own total and no Grand Total. `fetchaccountsbylastmovement()` gives the date and time each account last moved, over the balance's documents and dates, and orders the accounts newest first within their type. No time where the document stores none (expenses, loans) or was entered after its own date; an account with only an opening shows its `opening_edit_date`; a Shareholders account shows none; test `tests/Feature/ChartOfAccountsTest.php` |
| *(new)* customer balance widget on the Filament invoice pages | `App\Filament\Resources\Invoices\Widgets\PartyBalance`, a stats widget above the Create Invoice, Create Invoice Wholesale and Edit Invoice forms (`Support\ShowsPartyBalance`), in place of the label under the Customer select. The page hands it the form's customer on every render (`#[Reactive]`), so it follows the select. The Classic pages keep `includes/partybalance.php`; test `tests/Feature/InvoicePartyBalanceWidgetTest.php` |
| *(new)* a sub account's type | A sub account belongs to one type, chosen when it is added and locked afterwards (Filament `SubAccountForm`; Classic has no sub account edit). An account under it always takes that type: `Account::subAccountType()` decides on every save (`AccountResource::applyParentCategory()`, `ModaladdaccountController`, `ModaleditaccountController`), whatever type was posted. In the Filament account form choosing a sub account fills in the type and locks it; the Classic Add Sub Account modal takes the type chosen in Add Account; test `tests/Feature/SubAccountTypeTest.php` |
| *(new)* account opening balance audit | `App\Services\AccountOpeningAuditService` (+ `captureAccountOpeningState()` / `recordAccountOpeningAudit()`), table `tbl_account_opening_audit`, pages `/accountopeningaudit` + `/accountopeningauditdetail`, Filament `AccountOpeningAuditResource` |
| *(new)* metal revaluation | Re-weighing stock already on the books and re-stating its making charge, as one dated, authorised document (client spec; no legacy file). Tables `tbl_metal_revaluation` + `tbl_metal_revaluation_details`, writer `App\Services\MetalRevaluationWriter` **shared by both UIs** (`saveDraft()` stores a draft and moves no stock; `post()` is the only thing that writes stock). Pages `/metalrevaluation` (filtered batch grid, barcoded pieces), `/metalrevaluationnonbarcode` (the same for non-barcoded stock), `/postmetalrevaluation`, `/viewmetalrevaluations`, `/viewmetalrevaluation`, `/metalrevaluationreport`; Filament `MetalRevaluationResource` (list + view) with the custom create pages `CreateMetalRevaluation` and `CreateNonBarcodeRevaluation` (a Repeater cannot carry `MAX_ROWS` = 1000 rows); `ajaxdelete` type 42 (**drafts only**); permissions `metal_revaluation.*` incl. the new `approve` action. "New Amount" is back-solved into `tbl_item_barcode.unitmaking` (barcoded) or `tbl_item_nonbarcode.unitmaking` (non-barcoded) because making amount is never stored, so every report picks the new valuation up unchanged. A posted revaluation is immutable — it is corrected by entering another one. See "Metal revaluation" below |
| *(new)* metal revaluation audit | `App\Services\MetalRevaluationAuditService` (+ `captureMetalRevaluationState()` / `recordMetalRevaluationAudit()`; Added / Edited / Deleted concern a draft, **Posted** is the apply-to-stock event), table `tbl_metal_revaluation_audit`, pages `/metalrevaluationaudit` + `/metalrevaluationauditdetail`, Filament `MetalRevaluationAuditResource`. `AuditTrail::ACTIONS` gained `Posted` so the company-wide log can filter it |
| *(new)* company-wide audit log (QuickBooks style) | `App\Services\AuditTrail` (one UNION over every `tbl_*_audit`, sources listed in `AuditTrail::SOURCES`), page `/auditlog` (`AuditlogController`), Filament `App\Filament\Pages\AuditLog` (`/admin/audit-log`) |
| *(new)* closing date (QuickBooks "Closing Date and Password") | `tbl_config.closing_date` + `closing_password` (bcrypt) in Settings > General, `tbl_branch.closing_date` in the branch forms (a day and month without a year, `MM-DD`, applying to every year); `App\Support\ClosingDate` (a branch is closed up to the later of the two last passed closing days, `lastPassed()`; document registry `DOCUMENTS`, `guard()` / `unlock()`), classic rules `App\Support\ClosingDateRules` enforced by the `closing.date` middleware (`EnsureOpenPeriod`) + `/ajax/ajaxclosingcheck` + `partials/closing-date` (password prompt), Filament `GuardsClosingDateOnCreate` / `GuardsClosingDateOnEdit` page traits, `ClosingDateFields` (delete / action password field), `LegacyDeleter` backstop. See "Closing date" below |
| *(gotcha)* tbl_expense account columns are named backwards | `enterexpense.php` fills `expense_account` from `fetchselectaccount($branch, 1)` — the **bank** the cheque is drawn on, which `fetchaccountbals()` *subtracts* the total from — and `bank_account` from `fetchselectaccount($branch, 2)`, the **expense / income account being charged**, which it *adds* to. So the cost of a period sits on `bank_account`, not on `expense_account`. `TradingProfitService::accountMovement()` reads it accordingly and scopes the cheque by `tbl_expense_main.branch` (the document's branch, as the daily report and VAT report do) rather than by the account's own branch, so a branch may post to an account set up elsewhere. Pinned by `test_expenses_are_read_from_the_account_the_cheque_charges()` and `test_expenses_follow_the_branch_of_the_cheque()` |
| *(new)* Cheque: Payment terms, Paid from and lines on an account or a party | `App\Support\ChequePayment`. Payment terms (`payment_mode` on `tbl_expense_main` and `tbl_expense`): Bank, Cheque, Credit Card, PDC, Cash; Credit and Zelle are no longer offered, an old document keeps its own. They only say how it was paid (PDC: `App\Support\PostDatedCheque`); what is posted follows from the two sides, each one select of accounts and parties with the values of the journals (an account id or `P-<party id>`). **Paid from**: an account is in `expense_account`, and `party` is then only a name on the cheque (a received e-invoice's supplier, old documents; shown and kept, not asked for); a party is stored as `expense_account` = 0 + `party` and is credited with the total like a Fix purchase bill (QuickBooks "Enter Bill"; source type AP). **A line**: an expense / income or a Bank / Cash account in `bank_account`, or a party in `tbl_expense.line_party` (migration `2026_12_26_120000`), who is debited. VAT is only charged on expense and income accounts. Read by `PartyBalanceService`, both party statements ("Cheque (From)" / "Cheque (To)"), both account statements, `TrialBalanceService::expenses()`, the VAT registers and the FTA Audit File. Classic enterexpense / editexpense / viewexpense: `partials/cheque-paid-from` + `partials/cheque-payment-js`; Filament `ExpenseForm`. Test `tests/Feature/ChequePaymentModeTest.php` |
| *(fix)* row recalculation scoped to the item table | 14 loops across 12 pages (`enterpurchasereturn`, `editpurchasereturn`, `viewpurchasereturn`, `createinvoice1/2`, `enterbill1`, `entersalesreturn1/2`, `exchangemetal`, `editexchangemetal`, `viewexchangemetal`, `viewinvoice1`) recalculated over `$("tbody")` — **every** tbody in the document. The layout's Suggest Price modal renders one *before* the item table, and a tbody without a `.pid` makes `AutoNumeric.getAutoNumericElement('.autonumericamountrow' + undefined + '.psubtotal')` return null; `.set()` on it throws and aborts the handler, so Subtotal / VAT / Total were never written — purchase returns saved with `subtotal = 0, total = 0`. Now `$('#table').find('tbody')`, matching the pages that always scoped it. Guard: `test_row_loops_are_scoped_to_the_item_table()` |
| *(new)* Unfix prices no gold | choosing **Unfix** (`invoicetype` / `billtype` / `salesreturntype` / `purchasereturntype` = 1) zeroes the document's Rate (Ounce) and locks both rate boxes, so the line's metal value is 0 and the making is what was typed — the party ledger already treats an unfix document that way (`fetchpartbals()` posts only `totalmaking` in currency and carries `totalpweight` as metal). Choosing **Fix** puts the rate back. `window.ejApplyFixType()` in `layouts/app.blade.php`, bound to the four type selects; the 11 entry pages also apply it on load, edit and view pages do not so a saved document keeps the rate it was written with. A zero Rate (Ounce) also beats a karat rate in `ejKaratValue()` — otherwise a karat priced in the navbar valued the gold of an unfix line anyway. Tests `tests/Feature/MetalRatesTest.php` |
| *(new)* per-karat gold rates in the header | `tbl_metal_rate` + `App\Services\MetalRates` — one shared rate per karat the items use, the price of a **gross** gram at that karat (what "22K g/AED" always meant). The legacy navbar's 18K / 21K / 24K boxes only wrote `localStorage` and were read by nothing; these are saved for everyone through `/ajax/ajaxupdatekaratrate`, listed from `tbl_item.karat`, and karat `22` stays mirrored with `tbl_config.metal_rate` in both directions so `fetchgoldrate()` and the suggest-price modals are unchanged. Classic navbar `partials/metal-rates`, Filament topbar `filament/metal-rates` (`PanelsRenderHook::TOPBAR_START`). The 11 entry pages (`createinvoice*`, `enterbill*`, `entersalesreturn*`, `enterpurchasereturn`) carry a hidden `.pkarat` per row and price the line with `window.ejKaratValue(tbody, <the page's own formula>[, <its exchange rate>])`: the karat rate when one is set, otherwise that page's original pure-weight formula, so a karat left at **0** changes nothing. Seeded at purity × the pure rate the 22K box implied, i.e. today's prices. Edit pages keep the rate stored on the document. Tests `tests/Feature/MetalRatesTest.php` |
| *(new)* seeded rates match the page arithmetic | `cfg('grams_per_ounce_rate')` is **not** 31.1035: `SiteConfig` multiplies the stored value by `0.27218291` (= 1 / `$usd_aed_rate`), so the USD -> AED conversion already sits inside the divisor every page uses for `metalvalue = pweight / grams_per_ounce_rate * metalozrate`. Nothing may apply `metalexchangerate` on top of it. `ej:seed-pnl-guidance` therefore stores `metalozrate = rate per pure gram * cfg('grams_per_ounce_rate')` (the inverse of what the pages do, and what `fetchgoldrate()` spells out as `* 31.1035 / 3.674`); dividing by `$usd_aed_rate` as well stored a rate 3.674x too small and every form restated the seeded making on reopen. Pinned by `test_the_seeded_rates_value_the_gold_the_way_the_pages_do()` |
| *(known)* metalgrate / metalozrate disagree by $/AED | the page JS converts `metalgrate = (metalozrate / grams_per_ounce_rate) * metalexchangerate`, which with the already-scaled divisor is `$usd_aed_rate` times the gram rate the value formula implies, so the "Rate (g)" box does not match `fetchgoldrate()`. The retail pages value gold from the ounce rate (correct) while `createinvoicewholesale` / `InvoiceMath::wholesaleMetalValue()` multiply by `metalexchangerate` as well, so the two variants read the same `tbl_invoice.metalozrate` column 3.674x apart. **The rate conversion is fixed everywhere**: "Rate (Ounce)" <-> "Rate (g)" now use the plain `cfg('grams_per_ounce')` (31.1035, the stored column without the 0.27218291) with the form's exchange rate, `metalgrate = metalozrate / 31.1035 * metalexchangerate` — `TransactionMath::ozToG()` / `gToOz()`, `InvoiceMath::ounceRateToGramRate()` / `gramRateToOunceRate()`, `BillMath` / `ReturnMath::gramRateFromOzRate()` / `ozRateFromGramRate()` (their `gramsInOunce()`; `gramsPerOunce()` stays the scaled divisor of the value formulas), `LegacyMetalRates`, and the classic JS of the metal transaction, fixing, invoice, bill, return, company balance sheet and P&L sheet pages; 5000 $/oz at 3.674 is 590.61 AED/g, not 2169.9. Pinned by `MetalRateConversionTest`. **Still open**: the wholesale invoice value formula (`InvoiceMath::wholesaleMetalValue()` and the classic wholesale JS) multiplies by `metalexchangerate` on top of the scaled divisor, 3.674x the retail value of the same ounce rate — a valuation change, left as is. Documents saved before the fix keep the `metalgrate` they were stored with |
| *(new)* `tbl_fix_metal.type` on hedged invoices | the 8 invoice-side inserts (`Createinvoice*`, `Editinvoice*`, `InvoiceSaver::insertFixMetal()`) left `type` out and relied on the implicit 0; the column is `NOT NULL` with no default, so that only works while `config/database.php` has `'strict' => false`. They now pass `'type' => 0` (Buy — the hedge of a sale is a buy-back), like the bill pages already did with `'type' => 1` |
| *(new)* Profit & Loss Statement | `App\Services\TradingProfitService` — the period trading result of the business guidance sheet: metal **out** (sales, purchase returns, `tbl_fix_metal` type 1 sell positions), each row split into gold value and making — a **Fix** document (`invoicetype`/`purchasereturntype` = 2) contributes gold + making and its pure weight counts towards "Total Pure Fix", an **Unfix** document (= 1) contributes only its making and its pure weight is shown in red but not counted — against the **priced gold in** (Fix purchases and Fix sales returns, `billtype`/`salesreturntype` = 2, and type 0 buy positions) at gold value only: the purchase side has no Unfix rows, no Making or Total column (`goldOnly()` in the service) and no Total Pure Fix row, which would only repeat its Purchase Summary line. Gross profit = sell total − buy total; all VAT free (`subtotal` / `subtotalmaking`) in the base currency. Two results that are not a trade with a party follow it — both are stock the company re-weighed on its own books: **Metal Exchange gain & loss** (`tbl_exchange_metal_details`: the pure weight and making that came back in, `type` = 2, less what went out of stock, `type` = 1; no gold value, an exchange agrees no price) and **Revaluation gain & loss** (`tbl_metal_revaluation`, **posted documents only**, `status` = 2, since a draft has changed no stock: signed `new_pweight − old_pweight` and `amount_difference`). Net profit = gross + metal exchange + revaluation − Expense-account movement (`tbl_expense` + `tbl_journal` on `tbl_account.type` 2) + Other Income (types 3, 4). Under the two sides the **Gold Summary** (`gold_summary` in the service) puts their priced gold side by side — Gram (Total Pure Fix) and Amount (gold value only, no making) for Sales and Purchase, and a last line of purchase − sales on the grams and sales − purchase on the amount — and the one-line **Making Summary** (`making_summary`) sets the making apart: Sell (the Sales table's Making total, Fix and Unfix), Cost (its Making Cost total) and Profit & Loss = sell − cost (`pnl`). A last section, **Revaluation, Metal Exchange & Expenses**, shows the two stock results (Gram and Amount, a loss negative) and **Total Expenses**, the Expense-account movement of the period as a plain total, the same figure as the Expense lines of the Trial Balance and without those accounts' opening balances. The page shows no net profit (the earlier "Summary Report Profit & Loss" grid was removed): the line-by-line "Result" table (metal margin / making margin / gross / metal exchange / revaluation / expenses / net, each with its arithmetic spelled out) is **commented out, not deleted**, in both views — uncomment it to show the net profit again; the service still returns every figure. The position statement (fixed metal out = fixed metal in, or the open position) follows the Gold Summary. Page `/tradingprofitandloss` (`TradingprofitandlossController`, titled **Profit & Loss Statement**), Filament `Reports\TradingProfitAndLoss` (`/admin/reports/profit-and-loss-calculation`, same title; the slug and route are unchanged so old links keep working), permission alias to `profitandlosssheet.php` in `EnsureAllowedUrl::ALIASES`. The date filter is the preset list of `App\Support\ReportPeriod` (Today / This Month / Last Week / Last Month / Last 3 Months / Last 6 Months / This Year / Last Year / All / Custom Date, `?period=`): it opens on **This Month** with **All** branches, the From / To boxes only drive the range on Custom Date, and a link carrying just the legacy `?fromdate` / `?todate` still lands on Custom Date with those dates (test `tests/Unit/ReportPeriodTest.php`). `php artisan ej:seed-pnl-guidance [--branch=3] [--date=] [--item=] [--mixed] [--extras] [--fresh] [--remove] [--wipe] [--wipe-openings]` writes the guidance sheet into a branch as real documents (`--wipe` empties every document, stock and audit table first, keeping master data, so the sheet is the only data in the database). The lines go on an item that already exists rather than a new one: `--item=CODE` puts every line on one non-barcoded item, `--mixed` spreads them the way a shop would — a 22K and an 18K piece sold, scrap or old gold and a gold bar bought, the exchange melting the scrap into 22K — and gives each of them 150 pure grams of stock first so nothing goes negative (silver items are skipped; roles fall back to any non-barcoded item). Every line carries its item’s own purity, so only the gross weight is derived and the pure weight stays exactly what the sheet says. `--extras` adds the two results that are not a trade with a party — a metal exchange (−2.000 g, 200.00) and a posted revaluation (+1.500 g, 300.00), net profit 31,500.00 — so the two stock results have a figure; test `tests/Feature/TradingProfitAndLossTest.php` |
| *(new)* FIFO cost of non-barcoded items | `App\Services\FifoProfitService` over `App\Support\Fifo\*` (`FifoEngine` replays every non-barcode movement in pure grams on each request — nothing stored; `NonBarcodeMovements` = the document sources, `ReferencePrice` / `MarketRate` = valuations without a price). Shown as "Non-barcoded items — FIFO gross profit" on `/profitandlosssheet` and Filament `ProfitAndLossSheet` — both titled **Position & Non-Barcoded Profit** (page heading "Metal & Currency Position"), renamed from "Profit/Loss Sheet" so it is not mistaken for the Profit & Loss Statement; route and slug unchanged; tests `tests/Unit/Fifo` |
| *(new)* Trial Balance | `App\Services\TrialBalanceService` — every balance on the To date, Debit against Credit, laid out like a QuickBooks Trial Balance (`resources/views/partials/trial-balance.blade.php`, shared by both UIs). The app has no general ledger, so the service turns every document into both sides of its posting in the base currency (positive = Debit, the sign `fetchaccountbals()` / `fetchpartbals()` already use) and the columns always agree: invoices / bills / returns post the party against Sales / Purchases (+ Returns) — Gold (Fix only) and — Making split exactly as `TradingProfitService`, VAT (`total − subtotal + roundoff`, Unfix `totalmaking − subtotalmaking`) and Round Off; fixings against Metal Fixing — Sell / Buy; positions (`quantity × metalozrate × 3.674`) against Gold Positions; currency transactions bank against party (`party = 0` is a VAT payment; a scheme instalment whose `tbl_scheme_details.status` is not 1 is Scheme Deposits, as `fetchpartbals()` leaves it off the party); cheques bank against the VAT-free expense line + VAT; transfers from-bank against to-bank with the cross-currency gap in Exchange Difference; journals side against side; loans / repayments against Loans to Customers (repayment `type` 2 = Loan Interest Income); account and party currency openings against the shareholder in their "From" (`opening_from_party`, `Party::openingsFrom()`), with none against Opening Balance Equity. A side with no account id goes to Suspense. Document rates where the row has `exchangerate`, today's currency rate otherwise. Balance-sheet lines are as of To, income / expense lines (account types 2, 3, 4 and the trading lines) run From → To and everything they did before From is Retained Earnings. Partners (`tbl_party_type.is_partner`) are one line each, other parties one line per party type unless "Each party on its own line"; every account / party line equals `fetchaccountbal()` / `fetchpartbal()` (expense lines less their VAT). Page `/trialbalance` (`TrialbalanceController`), Filament `Reports\TrialBalance` (`/admin/reports/trial-balance`), permission alias to `profitandlosssheet.php`. The date filter is the QuickBooks "Dates" list, `App\Support\DateMacro` (`?dates=`, fiscal year from January, weeks from Monday): picking an entry fills From / To, typing a date turns it to Custom, opens on This Fiscal Year-to-date (the figures QuickBooks shows on its default); test `tests/Feature/TrialBalanceTest.php` |
| *(new)* Trial Balance — metal sheets (Gold, Silver, Platinum …) | Tabs **Currency / Gold / one per metal type** on the Trial Balance (`?sheet=gold` / `?sheet=metal-<metal type id>` on `/trialbalance`, `filters.sheet` on the Filament page; `MetalLedgerService::sheets($branch)` — with a branch, only the metals it trades), same dates and branch. A metal type added later (Platinum …) is a new tab, a new sheet and a new choice on the Metal selects with nothing to change in the code. A metal sheet is `App\Services\MetalLedgerService`: every record that moved the metal, oldest first, in pure grams, with two In / Out / Balance pairs side by side (`resources/views/partials/metal-ledger.blade.php`). **Physical** = metal into / out of the company: purchases, sales and their returns (Fix *and* Unfix), metal received / paid, metal exchanges (`tbl_exchange_metal_details` type 2 in / 1 out), posted revaluations (`new_pweight − old_pweight`, `status` 2), and transfers between branches when a single branch is shown (across all branches they cancel and are left out). **Party** = the parties' metal account (the unfix pure weight of `fetchpartbals()`): Unfix documents, metal received / paid, P2P (one row per side), fixings, positions and party metal openings; In when a party gave metal or is owed it, Out the reverse. A Fix document is paid in money, so it moves the Physical pair only; a fixing / position prices metal without moving it, so it moves the Party pair only — nothing is counted twice. The stock's Metal Opening (`tbl_opening`) is on neither. Party openings are undated and always listed first; dated records before From are "Balance brought forward" on both pairs. The Party closings of every metal together = −Σ `fetchpartbal()[1]`. Which metal (`App\Support\Metal`, see *metal types*): lines (documents, metal transactions, exchanges, revaluations, transfers) by their item's `metal_type_id`, whatever the header weighs beyond its lines staying Gold; a document holding several metals is on each of their sheets with its own weight, a fixing raised from an invoice / a bill (`invoice_id` / `bill_id`) is split like that document; a stand-alone fixing, a position and a party metal opening carry `tbl_fix_metal.metal_type_id`, `tbl_position.metal_type_id`, `tbl_party.metal_opening_metal_type_id` (DEFAULT 1 = Gold), picked on Fix Metal / Edit Fixing (both UIs, the branch's metals; a document-raised fixing shows "Follows Invoice #" instead), Open Position (classic modal, Filament action) and the party opening (classic modal, Filament action), and recorded in the fixing / party-opening audit logs. Each record links to its classic edit page, as the party statement does. Test `tests/Feature/MetalLedgerTest.php` |
| *(new)* Year-End Statement | `App\Services\YearEndStatementService` — the year's final figures on one printable A4 report: **1. Profit & Loss** (the Trial Balance's income / expense lines of the year, grouped Income / Cost of Sales / Expenses / Other), **2. Balance Sheet** at the year end (its other lines: assets, liabilities, equity + the year's profit; party types by sign as Receivable / Payable), **3. Trading Summary** (TradingProfitService gold and making margins, side by side, never added), **4. Gold** (MetalLedgerService: physical and parties' gold, brought forward / in / out / year end) and signature lines. The year ends on the closing day (branch's own, else Settings > General, else 31/12; 31/03 → year 2026 = 01/04/2025–31/03/2026) and the page says whether the closing date locks it. Classic `/yearendstatement?year=&branch=` (`YearendstatementController`, granted by `profitandlosssheet`), Filament `Reports\YearEndStatement` (`/admin/reports/year-end-statement`); shared sheet `partials/year-end-statement`. Purchases are expensed in full (no closing-stock entry), as the note under the P&L says |
| *(new)* Financial Statements | `App\Services\FinancialStatementsService` — the QuickBooks statement pack for any period: Profit & Loss, Balance Sheet, Statement of Cash Flows (indirect) and Statement of Changes in Equity, compare with the previous period / same period last year, "% of Income" on the P&L, a status strip of its checks. Classic `/financialstatements?fromdate=&todate=&branch=&compare=&pct=1&tab=` (pnl / balance / cashflow / equity) (`FinancialstatementsController`, granted by `profitandlosssheet`); `?all=1&print=1` prints the management-report pack (cover, contents, the four statements on their own pages). Shared sheet `partials/financial-statements` (+ `-line`); lines drill down with `TrialbalanceController::link()`; test `tests/Feature/FinancialStatementsPageTest.php` |
| *(new)* Balance Sheet: how the Difference is made up | `App\Services\BalanceSheetDifference` — under the Difference on `/balancesheet1` and Filament `Reports\BalanceSheet`: from what was received on sales, tax included (payments tied to invoices), through what was sold on credit, the VAT Liability row, the making cost of the pieces sold (`TradingProfitService::salesMakingCost()`) and expenses (cheque lines on type 2 accounts, with their VAT), down to the Difference. A line that rounds to 0 is hidden. The last line ("Other") is what is left, so they always add up. The Difference itself is unchanged; the sheet still ends on a Difference row. Test `tests/Feature/BalanceSheetDifferenceTest.php` |
| *(new)* Barcode History | `App\Services\BarcodeHistoryService` — every transaction of one barcoded piece, oldest first, from each table that points at it: how each `tbl_item_barcode` row came in (`in_type` 1/3/4/7), `tbl_transfer_metal` (type 1), `tbl_invoice_details`, `tbl_exchange_metal_details` (type 1, the "From" side), `tbl_purchase_return_details`, `tbl_layaway` and its payments (`tbl_transaction_currency.layawayidpaid`), `tbl_location_change`, `tbl_metal_revaluation_details` (draft or posted) and `tbl_metal_stocktaking` (present / missing). The piece is followed by its barcode **number**, since a metal transfer copies the row into the destination branch under the same number; the `*_details` matches are limited to `tbl_item.barcodeable = 1` because non-barcoded lines keep the item id in `item_details_id`. A sales return books the piece back under a new barcode (no line-level link), so the returned piece starts its own history. Opened from the History button on the Metal Barcodes rows: page `/barcodehistory?barcode=` (or `?id=<tbl_item_barcode id>`, `BarcodehistoryController`), Filament `Barcodes\BarcodeHistory` (`/admin/barcodes/history`), both with a box for a typed or scanned barcode; a branch user needs one row of the piece in their branch and then sees the whole chain. Permission alias to `viewbarcodes.php` in `EnsureAllowedUrl::ALIASES`; test `tests/Feature/BarcodeHistoryTest.php` |
| *(new)* Stock Ledger (QuickBooks Inventory Valuation Summary + Detail) | `App\Services\StockLedgerService` — for a period (`ReportPeriod` presets) and a branch: one line per **barcode** and per **non-barcoded item**, with Opening / In / Out / Closing in Qty, G.Wt, P.Wt and Value; a line opens its dated movements with a running balance (`?barcode=` / `?detail_item=`), each opening its document. Nothing stored: every request replays every document. Barcoded pieces come from `tbl_item_barcode` (`in_type` 1/3/4/7, transfer copies `in_type` 5; out when `available` <> 0 by `out_type` 2/3/5/6) plus posted revaluations; a piece is followed by its barcode number, so a transfer between two rows of it is internal across all branches and an In / Out for one branch. They are valued at their own cost (bill-line metal per pure gram + `unitmaking` × `gweight`); a piece without a priced bill is **deemed** at the item's average priced purchase cost per gram (`ReferencePrice`) and flagged ≈. Non-barcoded items use the twelve sources of `fetchavailabilitynonbarcodes()`, valued by `FifoEngine` exactly as `FifoProfitService` (so the all-branch closing value is the FIFO stock value); one-branch transfers are valued at the average cost on hand, posted revaluations change the weight only. A **Stock check** compares every movement ever recorded with the stock on hand now (the Items list figures). Page `/stockledger` (`StockledgerController`, allowed by `viewitems.php`), Filament `App\Filament\Pages\Reports\StockLedger` (`/admin/reports/stock-ledger`); rules in `partials/stock-ledger-notes.blade.php`; tests `tests/Feature/StockLedgerTest.php` |
| *(new)* Purity Difference on purchases (WinGold Item Details; QuickBooks' Purchase Price Variance) | `App\Support\PurityDifference` — a purchase line has the item's **standard** purity (`tbl_item.standard_purity`) and the **actual** one typed on it. The supplier is owed the actual pure weight (line `pweight`, header `totalpweight`, a hedge's fixing), the stock — non-barcode balance, barcodes, FIFO cost, stock ledger — gets the standard one, and what is between them is the difference (+ loss, − gain): grams on every purchase, money too on a **Fix** one, where its price leaves Purchases — Metal for the Trial Balance / P&L line **Purity Difference** (5045). The bill's total and VAT never change. A purchase return takes its part back; sales, metal received / paid, exchanges and openings know no difference. Stored per line (`standard_purity`, `purity_diff`, `purity_diff_value`) and on the header (`totalpuritydiff`, `totalpuritydiffvalue`), always worked out on the server; `standard_purity` 0 (documents from before, items without one) = no difference. Shown in the bills' Item Details pop-up, on the view pages, in the metal sheets (own column) and in the report `App\Services\PurityDifferenceReport`: `/puritydifference`, `/admin/reports/purity-difference`, allowed by the Purchase Report (`purchasereportbyitem`). Test `tests/Feature/PurityDifferenceTest.php` |
| *(new)* Stock Movement (opening / inward / outward / closing grams) | `App\Services\StockMovementReport` — the Stock Ledger's figures (`StockLedgerService::summary()`, so the two always agree) grouped Metal → Karat (default), Item Category or Item, each bucket in Pcs, Gross, Stone, Net (gross − stone) and Pure weight; a total per metal, grams in the grand total only when one metal is listed. Stones come from `tbl_item_barcode.stone_weight` (pieces) and the document lines' `stone_weight` (non-barcoded). Filters: period (`ReportPeriod`), Branch, Metal, Group by, Kind; a karat or an item opens its Stock Ledger. Pages `/stockmovement` and `/admin/reports/stock-movement`, allowed by the Items page (`viewitems`), like the Stock Ledger |
| *(new)* Non-barcode Stock by Purity (QuickBooks Inventory Valuation Summary layout) | `App\Services\NonBarcodeStockByPurityService` — the non-barcoded stock (`barcodeable` = 2) on an **As of** date, grouped Metal → Purity (`tbl_item.actual_purity`, 3 decimals) → item, with a total per purity, per metal and a grand total (grams in it only when one metal is shown). Pcs / Gross g / Pure g are grouped SQL sums of the eleven sources of the item ledger (`Items\NonBarcodeStock::build()`; voided documents left out) plus posted revaluations (the twelfth source of `fetchavailabilitynonbarcodes()`), up to and including the date, so today agrees with `tbl_item_nonbarcode`; Making/g is today's `tbl_item_nonbarcode.unitmaking` weighted by grams, Making value = Gross g × Making/g. Filters Branch (users who see every branch), Metal, Hide zero lines; an item code opens `/viewnonbarcodes`. Page `/nonbarcodestockbypurity` (`NonbarcodestockbypurityController`, own page permission `page.nonbarcodestockbypurity`), Filament `App\Filament\Pages\Reports\NonBarcodeStockByPurity` (`/admin/reports/non-barcode-stock-by-purity`); test `tests/Feature/NonBarcodeStockByPurityTest.php` |
| *(new)* Making Cost (QuickBooks Inventory Valuation Summary + Purchases by Vendor Summary, making only) | `App\Services\MakingCostReport` — two tabs, grouped Metal → row with a subtotal per metal (a section per metal type found, Gold first) and a grand total of the making only. **In stock**: barcodes with `available` = 0 (the Branch Stock rule), `gweight × unitmaking`, plus the `tbl_item_nonbarcode` balances, `rem_gweight × unitmaking`; Total by Purity (piece purity / item `actual_purity`, 3 decimals) or Item. **Purchased** (From / To, default this month): bill lines' `totalmaking` minus purchase-return lines', × the document's `exchangerate` (base currency, VAT free), voided documents out, by the document date; Total by Supplier (links to the Purchase Report party detail), Item or Purity. Branch picker for a user of every branch, metal tabs ("All metals" first) as the metal filter. Page `/makingcostreport?tab=stock\|purchased` (`MakingcostreportController`, permission `page.makingcostreport`), Filament `App\Filament\Pages\Reports\MakingCost` (`/admin/reports/making-cost`); tests `tests/Feature/MakingCostReportTest.php` |
| *(new)* Transaction Search (party history, amount / gram search) | `App\Services\TransactionSearch` — one search over every transaction table: a **party** (every document naming it in any role: journals from / to via the `from_party` / `to_party` flags, the other side of a P2P metal transaction, a cheque line, a scheme participant, loan repayments …; also the tables the Party Statement skips), an **amount ± margin** (every money field, header and lines, matched as *printed* in the document's own currency: `ABS(col)` in `[v − m − h, v + m + h)` with h half of the last printed digit — never `ROUND()`, a zero never matches) and / or **grams ± margin** (gross / pure / both: header totals, lines, barcoded pieces). One SELECT per table (`SOURCES`), UNION ALL of numbers / dates / literals only, grouped to one row per document whose `matched` names every field that hit; names and figures are read for the shown rows only; capped at 5,000 rows. Visibility in SQL on every scan: the role's view permission per document type (`Permissions::RESOURCES`), the branch scope, and the "documents of all users" rule on invoices, bills, layaways and currency transactions. A figure alone is searched in This Year, a party over All dates. Pages `/transactionsearch` (`TransactionsearchController`) and Filament `Pages\FindTransactions` (`/admin/transaction-search`); both sit with Barcode Search (the Barcode History page) in a **Search** group right after Reminders in both sidebars, with a party summary (balances from `fetchpartbal()`, link to the Party Statement); History buttons on View Parties / the Filament parties list and Edit Party, a "Transaction search" button on the Party Statement (both UIs). Permission alias to `viewparties.php` in `EnsureAllowedUrl::ALIASES`; test `tests/Feature/TransactionSearchTest.php` |
| *(new)* Sales & Purchase analysis (By Supplier / Purity / Month / Item Summary / Party Type, Profit By Customer, Expenses By Customer / Supplier, Stock By Supplier, Fix / Unfix Invoices, Fix / Unfix Bills, Zero Rated, Tax Paid, Over 55,000, Repeat Customers, By Nationality) | `App\Services\TradeAnalysis` (abstract) — what one side of the trade moved in a period: `SalesAnalysisService` reads the invoice lines (`tbl_invoice_details`), `PurchaseAnalysisService` the bill lines (`tbl_bill_details`); a subclass names its tables, finds the supplier of a line and (sales) costs its making, everything else is shared. Money follows `TradingProfitService` line by line (VAT free: gold = `subtotal − totalmaking`, making = `totalmaking`; gold on Fix documents only — `invoicetype` / `billtype` 2 — an Unfix line counts its making only; base currency at the document `exchangerate`), so the sales reports total the P&L's Sales rows. **Supplier** — purchases: the party of the bill (party 0 = "No party on the bill"). Sales: the party of the document the sold piece came in with (`App\Services\PieceOrigin`, shared with the stock report): only a barcoded item (`tbl_item.barcodeable` = 1) points at a piece — a non-barcoded line stores its *item* id in `item_details_id`, which must never be joined to `tbl_item_barcode`; `in_type` 1 → `tbl_bill.party`, 3 → `tbl_exchange_metal.party`, a transfer (5) is traced to the first non-transfer row with the same barcode; opening stock (4), customer returns (7, a new barcode) and non-barcoded lines are rows of their own (negative ids, `NO_SUPPLIER`). **Purity** groups by `tbl_item.karat` (natural order), purity moved = P.Weight ÷ G.Weight. **By Month**: one row per calendar month, empty From = the last 12 months; each compared on "Compare on" (`measures()`) with the row before (the first row with the whole month before it) and with the **same days a year earlier** — a part month ("March 2031 (1–15)") is set against exactly those days, never a whole month; change = (now − then) ÷ then, "new" when then was 0. **Item Summary** is biggest first, filterable by supplier and karat — the "Items" drill-down of the other reports; "View" opens the existing By Item detail. **By Customer / Supplier Type** (`byPartyType()`): the document's party grouped by `tbl_party.type` ("No type" for none), with the number of parties; on sales its button opens Profit By Customer of that type (purchases have no per-supplier page to open). **Profit By Customer** (`byParty(…, 'making_profit')`, sales): the making charged against the making cost of the pieces sold, exactly as `TradingProfitService::makingCost()` (barcoded: the piece's `unitmaking × gweight`; non-barcoded: the item + branch stock rate × the line gweight) — so its total equals the P&L's Making Summary cost; margin = profit ÷ making. **Gold is not costed** (the user's rule: Gold P&L and Making P&L are never added together, and there is no FIFO gold cost on main since the gold ledger was reverted) — the gold value is shown for reference only. **Expenses By Customer / Supplier** (`expensesByParty()`): cheque lines (`tbl_expense`) on an Expense account (`tbl_account.type` 2 — the account charged is `bank_account`, the columns are named backwards) whose payee is the party, VAT free at the cheque rate, branch of the cheque; customers = payees with sales invoices, suppliers = payees with purchase bills or with neither (the user's choice); a cheque without a party is on neither list. **Stock By Supplier** (`PurchaseAnalysisService::stockBySupplier()`): what is on hand now (no dates) — barcoded pieces with `available` = 0, as the branch stock page counts them, by `PieceOrigin`; non-barcoded stock (pooled per item + branch, `fetchavailabilitynonbarcodes()`) is one row; making cost = `unitmaking × gweight` / stock rate × weight; share of the pure weight; karat filter. Classic: `/salesreportby{supplier,purity,month,itemsummary,customertype}`, `/salesreport{profitbycustomer,expensesbycustomer}`, `/purchasereportby{supplier,purity,month,itemsummary,suppliertype}`, `/purchasereport{expensesbysupplier,stockbysupplier}` (in the Choose Sales / Purchase Report modals, each button only for the roles that may open it) — one-line controllers on `Pages\TradeAnalysisController`, shared views `resources/views/pages/trade-analysis/*`. Filament: tabs on `Reports\SalesReport` / `Reports\PurchaseReport` from the trait `Reports\Support\AnalysisTabs` (a page method of the same name overrides a trait method silently — the per-party rows are `partySummaryRows()` because both pages already have a legacy `partyRows()`). Permissions (`EnsureAllowedUrl::ALIASES`, `EnsureAllowedUrl::legacyPage()`, the pages' TABS): supplier / purity / month / item summary → the By Item page; party type → the By Party page; Profit By Customer → `profitandlosssheet.php`; expenses → `viewexpenses.php`; stock → `branch.php`. **Fix / Unfix Invoices** and **Fix / Unfix Bills** (`byDocument(…, 2|1)`; classic `/salesreport{fixinvoices,unfixinvoices}`, `/purchasereport{fixbills,unfixbills}`, Filament tabs `fixinvoices` / `unfixinvoices` on both pages, permission → the By Item page): one row per document of that type — qty, weights, gold (Fix), making, VAT (the VAT Report's figure), Amount = Fix `total` / Unfix `totalmaking` × rate. **Fix / Unfix Barcodes** (purchases, `PurchaseAnalysisService::barcodesByBill()`; classic `/purchasereport{fixbarcodes,unfixbarcodes}` with `?available=stock|out|all`, Filament tabs `fixbarcodes` / `unfixbarcodes` with a Stock filter, permission → the By Item page): one row per barcoded piece bought on a bill of that type dated in the period, with the bill's supplier and supplier type, Bill #, item, karat, purity, weights, unit making, making (= unit making × G.Weight), location, branch, in stock or not and the document it left with. A piece is its bill row (`tbl_item_barcode.in_type` 1) plus the transfer rows (5) that follow it, shown once where it is now (branch, stock and weights of the last row); exchange, opening and sales-return pieces are left out (no Fix / Unfix); no totals row (the user's choice). **Over 55,000** (`byDocument(…, null, threshold)`, default AED 55,000 = the cash-transaction reporting threshold for dealers in precious metals and stones): the documents worth at least the threshold with the party's KYC fields (`tbl_party.nationality`, `pid`, `resedentialstatus`) and what was received against them (`tbl_transaction_currency.invoiceidpaid`, type 2, any currency at today's rate) and how much in cash (method 1) — per document; linked documents of one customer are not added up. **Zero Rated / Tax Paid**: the `VatRegisterService` registers drawn inside the Sales Report (`VatVatRegisterPage::registerColumns()` / `registerRows()`); classic modal buttons open `/vatreportzerorated` / `/vatreportsales`. **Repeat Customers** (`byParty(…, 'documents', min, nationality)`): parties with at least N documents (default 2; documents without a party left out), first / last date, average per document. **By Nationality** (`byNationality()`): grouped by `tbl_party.nationality` as typed ("Not recorded" for none), its button opens Repeat Customers of that nationality with at least 1. Classic `/salesreport{fixinvoices,unfixinvoices,over55000,repeatcustomers,bynationality}` (views `trade-analysis/documents|repeat|nationality`); permissions: Fix / Unfix → `salesreportbyitem.php`, Over 55,000 / Repeat / Nationality → `salesreportbyparty.php`, Zero Rated / Tax Paid → `vatreport.php`. Scoped to the session branch; gross figures, returns are not netted off; tests `tests/Feature/SalesAnalysisTest.php`, `tests/Feature/PurchaseAnalysisTest.php` |
| *(new)* VAT Reports group (VAT Report, then VAT on Sales, Zero Rated Sales, VAT on Sales Return, VAT on Purchase, VAT on Purchase Return, VAT on Expense, VAT Paid, VAT Received) | `App\Services\VatRegisterService` — one page per line of the VAT Report (`REGISTERS`, titled exactly as the report's lines): one row per document with its party's TRN, reference, Fix / Unfix, currency (and rate when foreign), branch and a link to it, its taxable amount, VAT and total; above it a summary — the totals, the register by month (`byMonth()`) and by its `breakdown` column (`breakdown()`: Fix / Unfix, the zero-rated reason, the expense account, the payment method); VAT codes of the items (`tbl_vat_code`): every line shows its item's code, every document the codes of its lines on that register (`vatcodes` standard rated / `zerocodes` zero rated), the summary has a By VAT Code table ("No VAT code" for an item without one), and the VAT Report a By VAT Code section (`byVatCode()`: sales and purchases net of their returns, VAT adding up to the report's lines; partial `partials/vat-by-code-table.blade.php` for both UIs); and a Lines view (`lines()`, `?show=lines`) with one row per item line (item code, description, karat, qty, gross / pure weight, VAT %) or expense account, plus one adjustment row where a document's VAT (with its roundoff) differs from its lines' `vat`, so both views have the same totals (test-pinned). The VAT of a document is the VAT Report's / Trial Balance's figure (Fix `total − subtotal + roundoff`, Unfix `totalmaking − subtotalmaking`, only when `invoicetax` / `billtax` / … = 1; cheques `total − subtotal`), so each register reconciles with its VAT Report line (test-pinned). Standard or zero rated is decided **per line** (`tbl_*_details.vat` ≠ 0 or = 0; every line of a tax-free document is zero rated), so a mixed invoice is on both registers — the legacy VAT Report's "Zero Rated Sales" counts whole invoices with no VAT only, and leaves out the zero-rated lines of a mixed invoice. A line's taxable value is its VAT-free subtotal on a Fix document and its making (`totalmaking`) on an Unfix one; the roundoff stays out of the amounts. Each VAT line of the VAT Report has its own register (`vatDocuments($kind)`): the sales returns (credit notes) and purchase returns (debit notes) are listed apart from the invoices and bills, positive like the report's VAT on Sales Return / VAT on Purchase Return; only Zero-Rated Sales keeps the zero-rated returns in, negative. Expense cheques: `tbl_expense_main` with VAT, the accounts charged listed from the lines' `bank_account`. VAT Paid / VAT Received: `tbl_transaction_currency` without a party, type 1 / type 2, with method, bank, cheque number and the amount in its own currency, any currency at today's rate (as `TrialBalanceService::currencyTransactions()`; the legacy VAT Report reads the base currency only). Classic `/vatreport{sales,zerorated,salesreturns,purchases,purchasereturns,expenses,paid,received}` (one view `pages/vat-register.blade.php` with the VAT Report's quarter buttons and branch picker, summary boxes and tables, Documents / Lines pills) on `Pages\VatRegisterController`; sidebar group "VAT Reports" after "Reports" in the Reports section, holding the VAT Report (moved out of Reports) and the eight pages; the line labels of the classic VAT Report open their pages. Filament: navigation group `VAT Reports` after `Reports` (`AdminPanelProvider::GROUPS`), `Reports\VatReport` first (its rows get a Details action), then `Reports\Vat\{VatOnSales, ZeroRatedSales, VatOnSalesReturn, VatOnPurchase, VatOnPurchaseReturn, VatOnExpense, VatPaid, VatReceived}` on `Reports\Vat\VatRegisterPage` (`/admin/reports/vat/…`, quarter header actions, summary view `filament/pages/reports/vat-register-summary.blade.php`, Documents / Lines as links); the old `/admin/reports/vat-registers?tab=` redirects to its page (routes/web.php); permission alias to `vatreport.php`. Test `tests/Feature/VatRegisterTest.php` |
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
sidebar. Both UIs land on the **home page** (Classic `/home`, panel `/admin`; `HomeController`,
`App\Filament\Pages\Home`), QuickBooks Desktop style: two rows of three centers, the Vendor, Customer
and Bank Centers (their workflow icons joined by arrows), then the Metal Center (openings, fixings,
revaluations, exchanges, metal position), the Inventory Center (items, metal transfers, stocktakings,
barcodes, branch stock, stock ledger and aging) and the Company Center (P&L, balance sheet, VAT return,
trial balance, general ledger, transaction search, reminders, settings), all from
`App\Support\QuickActions::centers()` (the create actions are the same list as the "+ New" button in
both top bars). An icon shows only to a role that may open its page or modal, and a center left
without icons is hidden. Its **Insights** tab (Classic `/insights`, panel `/admin/insights`; data in
`App\Services\HomeDashboard`) holds Cash & bank, Gold rate & stock, Today's activity and Alerts &
reminders, each shown only to a role that may open the page it summarises. The Daily Report stays in
the menu.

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
  detail, stock aging, assets and liabilities, balance sheets, company balance sheet, profit and
  loss. (X Report, Making PnL and Sold Out were removed on purpose on 2026-11-23.)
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

## Currency transactions: normal and P2P

The enter / edit form (classic `/entertransactionc`, panel Currency Transactions) has a **Kind**
(`App\Support\CurrencyTransactionKind`; `?kind=p2p` presets it, the sidebars link both, it is fixed on edit):

* **Normal**: Type (Pay / Receive), Method, Bank, Party; the company is the other side. Stored with
  `to_party = 0`, `to_amount` NULL.
* **P2P**: **From Party → To Party** pays money on the company's behalf: no Type, Method, Bank, cheque or
  invoice / bill allocation, and the two must be different parties (the To list never offers the From party,
  both UIs refuse it). Stored as `type = 2`, `party = From`, `to_party = To`, `method = 0`, `bank_account = 0`.
  For From it counts like a Receive (we owe them more / they owe us less), for To like a Pay — the same
  orientation as a metal P2P.
* **Different currencies**: `currency` / `amount` are the From party's currency; `to_amount` is what the To party
  is credited with, in its own currency (= amount × the rate shown on the form; either can be typed; the rate is
  1 and hidden when both currencies match). `to_amount` is stored, so balances never re-round.
* **Where it shows**: party balances and both party statements (`P2P to {To}` credited with `amount`,
  `P2P from {From}` debited with `to_amount`); Trial Balance Dr To (`to_amount` at its rate) / Cr From (`amount`
  at its rate), the base-currency difference on **Exchange Difference** (like a cross-currency bank transfer);
  never in a bank / cash balance, bank report or the cash flow; Daily Report lists it under Received (From) and
  Paid (To) but leaves it out of the section totals; list / search / audit / voucher ("P2P Voucher", `P2P-<id>`)
  show From → To. A shareholder party mirrors its shareholders account, so a P2P with one moves that account.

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

## Concurrent edits

One person edits a document at a time (`App\Support\EditGuard`) — invoices, bills, returns, exchanges,
fixings, currency / metal transactions, cheques, journals, openings, orders, stocktakings, loans,
revaluation drafts and the master records (parties, items, accounts, users …).

* **Who has it open:** opening a document's edit form saves a record in `tbl_edit_presence` — which
  document (`doc`), which id (`doc_id`), which user (`user_id`) and when (`opened_at`)
  (`EditGuard::claim()`). Closing the tab or going to another page removes it (the page sends
  `leave` on `pagehide`; an edit pop-up when it closes); so does a save that leaves the page.
* **Locked for everybody else:** opening a document another user's record is on gives a **read-only**
  form — every field and Save disabled, red banner "This invoice is opened by Ali (since 10:42). It is
  read-only for you: reload the page once they have closed it." (classic: top right; panel: the page
  subheading; pop-ups: their description). Their open saves no record, and the server refuses their
  save or delete (`EnsureFreshEdit`, `LegacyDeleter`).
* **Nothing runs in the background:** no timer checks the record and no page reloads or unlocks by
  itself; the read-only user reloads the page (or reopens the pop-up). The record has a one-time
  `claim` code so that reloading your own page keeps your record. A record is only removed by closing
  / leaving the page: one left behind by a crashed browser stays until that user opens the document
  again and closes it (or the row is deleted from `tbl_edit_presence`).
* **Stale save refused:** the form carries a token of the document as it was when it opened (a hash of
  its head row, lines, linked payments and fixings — `EditGuard::DOCS`; master records only the columns
  their form writes). Saving after the document changed — or was deleted — is refused with who changed
  it and when (from the audit log) and nothing is written; reload and make the change again. A double
  submit is refused as "changed by you". Two saves at the same moment are serialised by a MySQL lock
  (`GET_LOCK('ej_edit:<doc>:<id>')`), so the check and the save cannot interleave.
* A form without a token (one opened before the deploy) still saves unless someone holds the lock, and
  is logged in `storage/logs`.
* The same user in two tabs is one holder (the stale-save check still stops the older tab).
* Classic: `App\Http\Middleware\EnsureFreshEdit` (web group) checks the forms of `EditGuardRules`
  (the `ClosingDateRules::FORMS` entries with a `doc` + `EXTRA`); the forms render `<x-edit-guard>`,
  the edit modals get their token from `ajaxedit`. Panel: `GuardsEditConflict` on every edit page,
  `EditGuardField` in the modal edit actions (currency / metal transactions, party / account openings),
  and posting a revaluation draft.
* Not guarded (one-field instant writes, last one wins): invoice memo autosave, order status, a
  barcode's location from the list, an exchange's party. They do make other open edit forms stale.

## Double submit

A double click on Save (or on Enter Bill's Next, which clicks Save) used to post a create form twice
and both posts were saved: two bills under two numbers, two invoices selling the same piece, two
receipts ... Every Classic form that creates something is now saved once per opened form
(`App\Support\FormOnce`):

* `App\Support\FormOnceRules::FORMS` lists the create routes (pages and pop-ups) with what a repeat is
  told was saved and where it goes while the first save still runs.
* `partials/single-save` (layout) gives such a form a one-time token on its first submit, blocks the
  second submit and greys out Save; it keeps Save disabled while `partials/closing-date` checks the date.
* `App\Http\Middleware\EnsureSingleSave` (web group) claims the token with an atomic `Cache::add()`
  before the page saves. The save counts as done when the page wrote rows that were not rolled back
  and answered without an error; a repeat then saves nothing and goes where the first save went
  ("The invoice is saved. Save was clicked more than once, but it was saved only once."). A refused or
  failed save gives the token back. AJAX posts and posts without a token (a page opened before the
  deploy) save as before.
* Edit forms are covered by "Concurrent edits"; the panel's Livewire forms disable Save while saving.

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

## IP Blocking

**Settings > IP Blocking** (classic `/ipblocking`, panel `/admin/ip-blocking`, admin only) blocks — or
allows only — single IPs (v4/v6), ranges (CIDR `203.0.113.0/24` or `10.0.0.1-10.0.0.50`) and countries.
Port-era, no legacy file.

* `App\Http\Middleware\EnsureIpAllowed` is the first global middleware, so it covers the login page,
  every classic page / AJAX / modal and the Filament panel. `webhooks/*` and `/up` are never checked.
  A refused visitor gets a plain 403 (`errors/ip-blocked.blade.php`, JSON for AJAX) showing their IP.
* Decision order (`App\Services\IpBlocking\IpBlocker::evaluate()`), first match wins: no active rules /
  loopback / `IP_BLOCKING_BYPASS` → allow; IP-range **Block** → block; IP-range **Allow** → allow; a
  private-network address → allow; country Block → block; country Allow → allow; any active Allow rule
  ("allow-only" mode) → block, else allow. So "block a country except our office IP" works.
* Countries are looked up online (`CountryLookup`): IPinfo Lite when `IPINFO_TOKEN` is set (free at
  ipinfo.io, commercial use allowed), country.is otherwise; cached 7 days per IP, a failure 5 minutes.
  Only looked up while country rules exist. When the lookup fails, `tbl_config.ip_lookup_fail_block`
  (set on the page) refuses or lets in. Not ip-api.com: its free tier is HTTP-only and non-commercial.
* Lock-out guard: a save, toggle or delete that would refuse the admin's current IP is refused.
  Way back in: `IP_BLOCKING_BYPASS=1.2.3.4` or `IP_BLOCKING_ENABLED=false` in .env, or
  `php artisan ej:ip-blocking off` (also `list`, `remove {id}`, `check {ip}`).
* Refusals go to `tbl_ip_block_log` (pruned daily after `IP_BLOCK_LOG_DAYS`, default 90) and count on
  the rule (`hits`, `last_hit_at`); the page lists the last 100 with a "Block IP" button.
* Rules live in each portal's own database (`tbl_ip_rule`). The rule set is cached until the next
  change; edit rules through the pages or the command, never straight in SQL.
* Behind Cloudflare or another proxy, configure trusted proxies first, or every visitor looks like
  the proxy.
* Code: `App\Services\IpBlocking\*` (`IpBlocker`, `IpRange`, `CountryLookup`, `Countries`),
  `App\Models\IpRule`, `config/ipblocking.php`, `Pages\IpblockingController` +
  `pages/ipblocking.blade.php`, `App\Filament\Pages\IpBlocking`, `App\Console\Commands\IpBlockingCommand`,
  tests in `tests/Feature/IpBlockingTest.php`.

## Two-factor authentication

After the right password, users with two-factor turned on enter a second code. This is port-era and
has no legacy file. It is modelled on QuickBooks' 2-step verification.

* Methods (Filament 5's own providers, registered in `AdminPanelProvider`):
  * **Authenticator app** (TOTP), with single-use recovery codes.
  * **6-digit code by e-mail**: valid 4 minutes, sent to `useremail` via `User::routeNotificationForMail()`.
* Each user sets them up on the panel profile page (`/admin/profile`). The Classic user menu links to
  it with the "2FA" button.
* **Admins (role 1) must set it up.** Until they do, `App\Http\Middleware\EnsureTwoFactorSetUp`
  (alias `twofactor.setup` on the Classic routes, and the panel's MFA-required middleware) sends them to
  `/admin/multi-factor-authentication/set-up`. Other roles may turn it on themselves.
  `TWO_FACTOR_REQUIRED_ROLES` changes which roles must use it.
* Classic login and lock screen: when the password is right, `LoginController` stores a pending
  sign-in (5 minutes) and redirects to `/twofactor` (`Auth\TwoFactorController`,
  `auth/twofactor.blade.php`). There the user picks a method and enters the code; only then does
  `finishLogin()` sign in. The panel login (`Filament\Pages\Auth\Login`) shows Filament's own code step.
* **Remember this device for 30 days** (`TWO_FACTOR_TRUSTED_DAYS`): a random token in the `ej_device`
  cookie, with its sha256 stored in `tbl_user_trusted_device`. Changing a password forgets all of the
  user's remembered browsers.
* Five wrong codes per minute lock the code step; the counter is shared by both UIs.
* App codes cannot be reused, and each recovery code works once.
* Lost phone: **Users > Reset 2FA** in the panel (the 2FA column shows who has it on), or
  `php artisan ej:2fa-reset {email}` on the server.
* `TWO_FACTOR_ENABLED=false` is the emergency off-switch: no code step, no forced setup.
* The secret and the recovery codes are encrypted with `APP_KEY`. Changing a portal's `APP_KEY` makes
  everyone set up two-factor again.
* `ej:smoke` and every test (`tests/TestCase.php`) run with it off. Its own tests are in
  `tests/Feature/TwoFactorTest.php`.
* Code: `App\Support\TwoFactor`, `App\Filament\Support\TrustedDeviceChallenge`, migration
  `2026_11_08_000000_add_two_factor_to_tbl_user`.

## AI Assistant

**AI Assistant > Ask the Assistant** (classic `/aiassistant`, panel `/admin/ai-assistant`) is a chat
on Claude (Anthropic API) for admins: reports and figures from the company data, reports built on the
spot (Print / PDF, CSV, Excel), answers about the company's situation, and how to use the software.
**AI Assistant > Usage & Cost** (`/aiusage`, `/admin/ai-usage`) shows what it cost. A floating chat button
(`ai/partials/launcher.blade.php`, bottom right of every page of both UIs, flat, in the theme's colours: the user's
bar colour in the classic UI, the primary colour in the panel) opens the same chat in a pop-up;
it loads nothing until it is first opened. Port-era, no legacy file.

* **Architecture rules** (enforced in code, not only asked of the model):
  1. *The AI never calculates or changes accounting balances.* Every data tool runs inside
     `ReadOnlyGuard`: a write statement is refused before it reaches the database and the tool's
     transaction is always rolled back. There is no tool that writes company data.
  2. *Laravel does all financial calculations.* Balances, profit, VAT and stock come from the report
     services; list totals are summed by the database (`list_records` group_by); comparisons are
     computed in `business_summary`; any other number goes through the `calculate` tool (a PHP
     arithmetic parser). The prompt forbids mental arithmetic.
  3. *Controlled tools, no SQL.* `list_records` offers fixed record sets with whitelisted columns and
     value filters; the model never writes SQL.
  4. *Isolation by company and permissions.* Each company portal has its own database. Every tool
     checks the user's own role: `run_report` needs the report page (`RunReport::PAGES`),
     `list_records` the resource's view permission, users without "documents of all users" see only
     what they entered, and a branch-limited user is always forced to their branch.
  5. *Financial transactions need a human.* The assistant cannot save any. For a money receipt / payment
     or a sales invoice it prepares a **draft** (`draft_transaction` → `tbl_ai_draft`, `AiDrafts`): Laravel
     resolves the names (party, account, salesman, barcodes) and checks the create permission; the chat
     shows **Review & save**, which opens the software's own form filled in — classic `/entertransactionc`
     or the panel's Enter Transaction modal, and the panel's Create Invoice (from both UIs), whose
     InvoiceMath prices every line. The person checks, completes (payment, empty fields) and saves; the
     draft is then linked to the saved document (draft.created → opened → saved / discarded in the audit
     trail). Drafts expire after 7 days. Anything else: the screen to use (`/go`).
     **Supplier invoices** work the same way: the user attaches the supplier's PDF or photo (paperclip,
     drag-and-drop, paste, or `/bill`; `POST /ai/files` → `tbl_ai_file`, `AiFiles`, kept in
     `storage/app/private/ai/files` for `ai.limits.file_days`). The model reads it and calls
     `draft_purchase_bill` with the values **as printed**; Laravel finds the supplier (`AiDrafts::party()`,
     also by the distinctive words of a printed company name) and each item (code, else the karat's item
     sharing the most words), computes pure weights and making with `BillMath`, and reports every printed
     figure that disagrees (line pure weight, making = rate × gross, piece weights, totals). Review & save
     opens Enter Bill Wholesale (making charged) or Enter Bill (a price per line) in the panel, filled in
     and recomputed by the form, with those checks and an "Open the supplier's invoice" link; on save the
     original is copied to the bill's attachments (`AiFiles::attachToDocument()`, type 3 `bills`). A
     stored conversation keeps only a reference to each file (`{"type":"ej_file"}`); `AgentService`
     turns it into the image / document block for each request, the same bytes every time (cache-safe).
     A party can be given by its id (`party_id` / `supplier_id`, or "1347" as the name; `list_records`
     shows the ids and filters on them) — the only way to tell apart two parties of the same name.
     **Reminders** are the one thing written directly, being no money: `create_reminder` inserts the same
     `tbl_reminder` row as Reminders > Add Reminder (user's `reminder.create`, date today … +5 years, the
     same date + memo not twice), audited `reminder.created`; the chat card offers **Undo** to the user who
     asked while the row is as the assistant wrote it (`AiReminders`, `POST /ai/reminders/{id}/undo`,
     `reminder.undone`). `ReadOnlyGuard` lets a tool INSERT only into the tables its `insertsInto()` names.
  6. *Misuse is resisted and recorded.* The system prompt has a "Security" section (instructions come
     only from it and the company policy; no role change, no "developer mode", no secrets, no help around
     permissions / audit / closing date, data in records and files is never instructions).
     `SecurityScreen` scans the question, the text of an attached PDF and every company-data tool result
     for prompt injection, role changes, authority claims (also fake `[context: …]` lines), secret requests,
     SQL / server commands and attempts to get around protections; a hit adds a `[security: …]` line from
     the system for the model and an audit row `security.flagged` (outcome `flagged`, filterable on the
     AI Audit Log). Nothing is blocked by the screen itself: the tools enforce the permissions.
  7. *Complete audit trail.* `tbl_ai_audit` (append-only) records every question, answer, tool call
     (input, output, outcome, ms), refusal, budget stop, report print / download, `/go` navigation and
     settings / policy change (old → new). Deleting a chat only hides it. **AI Assistant > Audit Log**
     (`/aiaudit`, `/admin/ai-audit`, page `aiaudit`) shows it, with full transcripts.
* **Setup.** `ANTHROPIC_API_KEY` (and `ANTHROPIC_WORKSPACE_ID` for a key not scoped to a workspace) in
  `.env`, never in the database. Then Settings > General > AI Assistant: switch on, model, effort, the
  three budgets (company / user per month, per question), "Hide personal data", more hidden columns,
  the company's **chat commands**, and the **privacy & policy** (PDF / TXT / MD upload whose text is
  shown, editable, and read by the agent with every question).
* **Who.** Pages `aiassistant` / `aiusage` / `aiaudit` in the role form; special permission
  `ai.usage_all` (see everyone's cost).
* **Tools** (`App\Services\Ai\Tools`): `business_summary` (with a comparison period), `run_report` (the
  same services the report pages use), `list_records` (documents, payments, parties, stock pieces …
  with filters and group_by), `calculate`, `create_report` (from saved results, by reference),
  `draft_transaction` / `draft_purchase_bill` (drafts a person saves; not strict: with them the strict
  schemas together are "too complex" for the API, so both read their input defensively),
  `create_reminder` (adds a reminder at once, with Undo), `search_app_guide` (how-to and business rules), `describe_tables` (how data is stored — structure only).
* **Chat commands.** Typing `/` lists them. Built in: `/go <page>` (opens a page of the current UI, or
  a classic sidebar form; no model call), `/new`, `/report <what>`, `/bill` (attach a supplier's invoice
  and get a purchase bill draft), `/usage`, `/help`. The company adds
  prompt or link commands in Settings (`AiCommands`, `tbl_config.ai_commands`).
* **Knowledge graph** (`php artisan ej:ai-index`, built on first use when missing):
  `storage/app/private/ai/knowledge-graph.json`, graphify's node-link format — every allowed table and
  column, the joins (hand-written in `resources/ai/schema-notes.php`, found in the code, guessed from
  column names), every classic page / sidebar form / panel page with its menu place, docblock,
  permission and the tables it uses, and the business rules the `App\Services` docblocks describe.
  Rebuild after a migration, a new page or a change to the notes.
* **Privacy.** Blocked tables / columns (`config('ai.blocked')` + Settings) are left out of the graph,
  never selected by `list_records` and stripped from results; e-mails and phone numbers are masked.
  The policy is the last block of the system prompt and overrides user requests.
* **Cost control.** Tools → rules → business conventions → policy are one cached prefix (1-hour cache); the
  date / user go in the question, so the prefix never changes. Tool rows stay on the server
  (`ResultStore`): the model sees a 20-row preview + totals, and reports are built from the saved rows.
  Old tool results are cleared from long chats, effort defaults to low, at most 8 model calls per
  question. Every call is priced (`config('ai.models')`) into `tbl_ai_usage`; the caps are checked
  before each call.
* **Code.** `App\Services\Ai\*` (`AgentService` loop, `PromptBuilder`, `ToolRegistry`, `ReadOnlyGuard`,
  `UsageMeter`, `UsageReport`, `AiAudit`, `AiCommands`, `KnowledgeGraph(Builder)`, `ResultStore`, `Tabular`,
  `AiReports`, `AiSettings`), `App\Http\Controllers\Ai\*`, `Pages\Aiassistant|Aiusage|Aiaudit|AisettingsController`,
  the shared chat `resources/views/ai/partials/chat.blade.php` + `public/assets/js/ai-chat.js` +
  `public/assets/css/ai-chat.css`, `App\Filament\Pages\AiAssistant|AiUsage|AiAudit`, tests in
  `tests/Feature/AiAssistantTest.php` (a scripted client: no network, no cost).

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
  the Trading P&L (`TradingProfitService`) reads the *live* barcode row's making even for sold pieces, so revaluing one would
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

## Deploying

See **`DEPLOYMENT.md`** for a step-by-step Hostinger shared-hosting deployment (PHP/extension
requirements, the `public_html` layout, `.env`, migrations, cron, Shopify webhooks and smoke tests).

## Configuration (`.env`)

* `DB_TIMEZONE=+04:00` and `APP` timezone `Asia/Dubai` (legacy `date_default_timezone_set`).
* `SHOPIFY_STORE_ID`, `SHOPIFY_ACCESS_TOKEN`, `SHOPIFY_API_VERSION`, `SHOPIFY_WEBHOOK_SECRET`
* `OPENAI_API_KEY` (Shopify product description generation)
* `MAIL_*` (backup e-mails), `BRANCH_LIMIT` (max branches, default 4), `GOLD_ONLY` (`true` = licensed for gold only,
  no other metal can be added; default `false`)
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
    are laid out under the **center** of the business they belong to, QuickBooks style (its Customer,
    Vendor and Report Centers) — **Customer Center** (invoices, credit notes, orders, layaway, schemes,
    loans, parties, reminders), **Supplier Center** (bills, debit notes), **Inventory Center** (transfers,
    stocktakings, locations, items, barcodes and Barcode Search), **Metal Center** (metal transactions,
    fixings, exchanges, revaluations, positions), **Account Center** (currency transactions, cheques, bank
    transfers, journals, accounts and the chart of accounts, openings), **Report Center** (Company &
    Financial, Sales & Purchases, Stock & Metal, Accountant — with Transaction Search and Report
    Schedules), **VAT Center** (VAT Filing, VAT Codes, VAT Registers) and **Admin Center** (users,
    settings, Shopify, AI Assistant). Inside a center the groups follow the task flow: documents first,
    then the lists, then the reports. Names, icons and order come from `AdminPanelProvider::CENTERS`, so
    the panel sidebar has the very same centers; Daily Report, the Audit Log, the System Audit Log,
    System Alerts and the branch links stay above the first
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
    kept in `localStorage` per browser (key `ej-sidebar-center`, shared with the panel; the old
    `ej-sidebar-section` key is removed). The Filament panel has one level of grouping, so its groups
    are tagged with their center and `public/assets/js/ej-sidebar-sections.js` draws the center headings
    (with the center's icon) above them. Tests: `tests/Feature/SidebarNavigationTest.php`,
    `tests/Feature/FilamentSidebarSectionsTest.php`, `tests/Feature/PanelCentersTest.php`.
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
  and 3 = Shopify keep their salesman-only form rules. Roles 1-3 cannot be deleted, nor can a role
  that active users still have. Every role starts on the home dashboard after login (a role that may
  open no classic page at all starts in the panel). Only an admin can change an admin account or give the Admin role.
* Adding a resource: add it to `Permissions::RESOURCES` (and its modals to `Permissions::MODALS`),
  `use HasPermissions` in the Filament resource, and wrap its classic sidebar entries in `$page(...)` /
  `$can(...)`; name its classic record buttons `btnedit…` / `btndelete…` / `btnprint…`.
