# How the Easy Jewelry ledger really works (app-ledger-map)

A map of the accounting core of this app, for answering "why does the software do X". Every claim
points at code. Links are relative to the repo root. "(not verified)" means it was not read in code.
Gold/metal FIFO, karat rates, VAT/FTA and e-invoicing have their own reference; they show up here only
where they touch the money (cash) ledger.

**The one sentence to remember:** the app has **no journal table that every document posts to**.
Each document type keeps its own table (`tbl_invoice`, `tbl_bill`, `tbl_expense`, ...). Balances are
*added up from those tables every time a page asks*, and the Trial Balance / General Ledger *rebuild*
the double entry on the fly ([TrialBalanceService.php:17](app/Services/TrialBalanceService.php#L17)).

---

## 1. Data model

### 1.1 Accounts (the chart of accounts) — `tbl_account`
- Model: [Account.php:17](app/Models/Account.php#L17). One row per bank / expense / income / asset /
  liability account, with `type`, `currency`, `branch`, `code`, `parent_account`,
  `currency_opening_balance`, `opening_from_party`, `opening_edit_date`.
- **Account types** are a fixed list of numbers, not a table: [helpers.php:280](app/Support/helpers.php#L280)
  (`accounttypename()`): 1 Bank, 2 Expense, 3 Sales Income, 4 Other Income, 5 Liability, 6 Current
  Asset, 7 Fix/Deposit Asset, 8 Long Term Liability, 9 Loan, 10 Opening Balance Equities,
  11 Shareholders' Equity ([Account.php:20](app/Models/Account.php#L20)).
- **Sub-accounts**, QuickBooks style: `parent_account`, max 5 levels
  ([Account.php:41](app/Models/Account.php#L41)); deleting a parent moves its children up
  ([Account.php:72](app/Models/Account.php#L72)). Full name "Parent:Child" via `Account::fullName()`.
  The older legacy grouping `parentcategory` → `tbl_subaccount` still exists
  ([Account.php:60](app/Models/Account.php#L60)).
- **Account numbers** ([AccountCodes.php:11](app/Support/AccountCodes.php#L11)): optional `code` per
  account (else shown as `ACC-<id>`), suggested ranges 1xxx assets … 6xxx expenses
  ([AccountCodes.php:65](app/Support/AccountCodes.php#L65)). The *virtual* accounts that no table holds
  (VAT Payable 2200, Sales — Gold 4000, Retained Earnings 3200, Suspense 9000, …) have fixed numbers in
  [AccountCodes.php:37](app/Support/AccountCodes.php#L37); party control accounts are 1200 + party type
  ([AccountCodes.php:30](app/Support/AccountCodes.php#L30)).

### 1.2 Parties (customers, suppliers, partners) — `tbl_party`
- Customers and suppliers are **not** accounts in `tbl_account`; they are parties with their own
  balance. A party is grouped by `tbl_party.type` → `tbl_party_type`
  ([PartyType.php](app/Models/PartyType.php)): Retail 1, Business 2, Partners 3, Online 5, plus user types.
  The same party can be both customer and supplier: it has **one** running balance.
- A party carries **two balances at once**: money (in its own currency) and gold (pure grams, plus a
  gross-grams figure). Openings: `currency_opening_balance` + `currency_opening_creditdebit`,
  `metal_opening_balance` + `metal_opening_creditdebit` (0 = credit)
  ([PartyBalanceService.php:194](app/Services/PartyBalanceService.php#L194)).
- **Shareholders / partners** are parties whose type has `is_partner` set
  ([PartyType.php:110](app/Models/PartyType.php#L110)). Each branch has one `tbl_account` of type 11
  "Shareholders" that holds nothing itself: its balance is the sum of the partner parties
  ([Account.php:9](app/Models/Account.php#L9), [helpers.php:902](app/Support/helpers.php#L902)).

### 1.3 Where the "transaction lines" live (one table per document type)
| Document | Header / lines | Money side read from |
|---|---|---|
| Sales invoice | `tbl_invoice` / `tbl_invoice_details` | `total`, `subtotal`, `subtotalmaking`, `totalmaking`, `roundoff`, `invoicetype` (1 Unfix, 2 Fix) |
| Purchase **bill** | `tbl_bill` / `tbl_bill_details` | same columns, `billtype` |
| Sales return | `tbl_sales_return` / `_details` | same, `salesreturntype` |
| Purchase return | `tbl_purchase_return` / `_details` | same, `purchasereturntype` |
| Receipt / payment | `tbl_transaction_currency` (`type` 1 pay, 2 receive) | `amount`, `bank_account`, `party` (0 = VAT payment) |
| Cheque / expense | `tbl_expense_main` / `tbl_expense` | `total`, `vat`, `payment_mode` |
| Bank transfer | `tbl_bank_transfer` | `amount`, `to_amount` |
| Journal | `tbl_journal` (one row = one Dr/Cr pair) | `amount`, `from_*`, `to_*`, `entry_no` |
| Loan / repayment | `tbl_loan`, `tbl_loan_repayment` | `amount`, `bank` |
| Metal fixing | `tbl_fix_metal` | `amount`, `pweight`, `type` |
| Position | `tbl_position`, `tbl_closed_position` | `quantity × metalozrate × 3.674` |
| Metal opening | `tbl_opening` / `tbl_opening_details` | `totalmaking`, `from_party` |

Beginner note: "bill" in this app means a **purchase**, not a sale ([TrialBalanceService.php:129](app/Services/TrialBalanceService.php#L129)).

Watch out: `tbl_expense` names its two columns the wrong way round. `expense_account` holds the **bank**
and `bank_account` holds the **expense account** ([TrialBalanceService.php:516](app/Services/TrialBalanceService.php#L516)).

### 1.4 How a balance is computed
- **Account balance** = `fetchaccountbal()` → `fetchaccountbals()`
  ([helpers.php:735](app/Support/helpers.php#L735)). It sums 9 sources on the fly:
  `balance = opening − cheques out of this bank + cheques charged to this account − loans + repayments
  + receipts − payments + transfers in − transfers out + journals in − journals out`
  ([helpers.php:810](app/Support/helpers.php#L810)). The opening counts **only when no from-date is
  given** ([helpers.php:759](app/Support/helpers.php#L759)).
- **Party balance** = `fetchpartbal()` → `PartyBalanceService::balances()`
  ([PartyBalanceService.php:26](app/Services/PartyBalanceService.php#L26)). It returns
  `[name, pure-gram balance, money balance, currency, …, gross-gram balance]`. The money formula is at
  [PartyBalanceService.php:232](app/Services/PartyBalanceService.php#L232), the gold formula at
  [PartyBalanceService.php:227](app/Services/PartyBalanceService.php#L227). It always runs from 1970
  to the to-date, so it has no from-date.
- **BalanceCache** ([BalanceCache.php:17](app/Support/BalanceCache.php#L17)) only speeds up reports
  (one grouped query for all parties or accounts). It is not a stored balance: nothing is ever saved.

### 1.5 Signs
- **Positive = Debit** everywhere in code: an account with money in it is positive, an expense
  account is positive, a party that owes us is positive, income is negative
  ([TrialBalanceService.php:20](app/Services/TrialBalanceService.php#L20)).
- Capital (partners) is a credit, so it is negative in the ledger. Balance sheets flip it for display
  with `Account::capital()` ([Account.php:275](app/Models/Account.php#L275)).
- Openings: an account opening is a signed number (negative = credit opening); a party opening uses
  the separate `creditdebit` flag (0 = credit).

---

## 2. How double entry is stored

- **No shared ledger.** Saving a document writes only that document's own rows. A sales invoice
  only moves the *party*; nothing writes a "Sales" row
  ([TrialBalanceService.php:17](app/Services/TrialBalanceService.php#L17)).
- The **Trial Balance service is the "posting engine"**, and it is read-only. Each time it runs, it
  turns every document row into its implied Dr/Cr lines, in base currency
  ([TrialBalanceService.php:175](app/Services/TrialBalanceService.php#L175)). Because each source
  posts both sides with the same amount, the report always balances by construction.
- **Journals are the exception that is truly double entry:** each `tbl_journal` row is one
  "from (Cr) → to (Dr)" pair of the same amount. A multi-line entry is split into balanced pairs that
  share `entry_no` ([JournalEntryService.php:13](app/Services/JournalEntryService.php#L13),
  [JournalEntryService.php:141](app/Services/JournalEntryService.php#L141); it refuses unbalanced lines).
- Payments typed on an invoice or bill are saved as `tbl_transaction_currency` receipt/payment rows
  linked by `invoiceidpaid` / `billidpaid`
  ([InvoiceSaver.php:399](app/Filament/Resources/Invoices/Support/InvoiceSaver.php#L399)). A hedged
  invoice also writes a `tbl_fix_metal` row
  ([InvoiceSaver.php:368](app/Filament/Resources/Invoices/Support/InvoiceSaver.php#L368); for the gold
  side, see the metal reference).
- **There is no per-invoice allocation (open items)** apart from these links. A party is "balance
  forward": every receipt simply lowers the one balance.

---

## 3. What each document posts (as the Trial Balance rebuilds it)

Source: [TrialBalanceService.php:24-43](app/Services/TrialBalanceService.php#L24) plus the methods
listed. "Fix" = the gold price is agreed on the document; "Unfix" = only the making charge is money,
and the gold stays a weight the party owes.

| Document | Debit | Credit | Code |
|---|---|---|---|
| Sales invoice, Fix | Party (total) · Round Off | Sales — Gold (subtotal − making) · Sales — Making · VAT Payable | [L354](app/Services/TrialBalanceService.php#L354) |
| Sales invoice, Unfix | Party (totalmaking) | Sales — Making · VAT (on the making only) | same |
| Sales return | Sales Returns — Gold / Making · VAT | Party · Round Off | same, sign −1 |
| Purchase bill | Purchases — Gold (Fix only) / Making · VAT | Party · Round Off | same, sign −1 |
| Purchase return | Party | Purchase Returns — Gold / Making · VAT | same |
| Receipt from party | Bank | Party (a scheme instalment not yet confirmed: Scheme Deposits) | [L473](app/Services/TrialBalanceService.php#L473) |
| Payment to party | Party | Bank | same |
| Receipt/payment with no party | VAT Payable (VAT paid to the FTA) · Exchange Difference | Bank | same |
| Cheque, "Buy and Pay" | Expense account (net of VAT) · VAT | Bank | [L523](app/Services/TrialBalanceService.php#L523) |
| Cheque, "Credit Party" | Expense account · VAT | Party (like a bill: accounts payable) | same; [ChequePayment.php:16](app/Support/ChequePayment.php#L16) |
| Non-recoverable VAT on a cheque | the whole amount stays on the expense account | Bank | [L528](app/Services/TrialBalanceService.php#L528) |
| Bank transfer | To-bank | From-bank (a cross-currency gap: Exchange Difference) | [L562](app/Services/TrialBalanceService.php#L562) |
| General journal (any lines) | each "to" side (account or party) | each "from" side | [L586](app/Services/TrialBalanceService.php#L586) |
| Loan given | Loans to Customers | Bank | [L603](app/Services/TrialBalanceService.php#L603) |
| Loan repayment | Bank | Loans to Customers (interest, type 2: Loan Interest Income) | same |
| Metal fixing, sell | Party | Metal Fixing — Sell | [L391](app/Services/TrialBalanceService.php#L391) |
| Metal fixing, buy | Metal Fixing — Buy | Party | same |
| Position (open buy / sell; closing reverses) | Gold Positions / Party | Party / Gold Positions | [L417](app/Services/TrialBalanceService.php#L417) |
| Account opening | the account | the shareholder in "From" (none: Opening Balance Equity) | [L644](app/Services/TrialBalanceService.php#L644) |
| Party opening | the party (or Cr if a credit opening) | the shareholder in "From" / Opening Balance Equity | same |
| Metal / barcode opening | Metal Stock Making (making value only) | the shareholder in "From" | [L680](app/Services/TrialBalanceService.php#L680) |
| Capital in / drawings | Bank / partner party | partner party / Bank (an ordinary receipt or payment with a partner) | via L473 |
| Corporate Tax provision | Corporate Tax Expense | Corporate Tax Payable (one journal row, last day of the year) | [CorporateTaxService.php:391](app/Services/CorporateTaxService.php#L391) |

Notes:
- The **VAT line of an invoice or bill is worked out as what is left**: `total − subtotal + roundoff`
  (Fix) or `totalmaking − subtotalmaking` (Unfix). It is not read from the `vat` column
  ([TrialBalanceService.php:370](app/Services/TrialBalanceService.php#L370)).
- Since 2026-11-09 every opening must name a shareholder "From"; older openings were backfilled to the
  branch's default shareholder
  ([2026_11_09_000100_every_opening_from_a_shareholder.php](database/migrations/2026_11_09_000100_every_opening_from_a_shareholder.php)).
  So Opening Balance Equity is normally empty and **shareholders absorb every opening**.
- **Gold weight is never in the money ledger** ([TrialBalanceService.php:59](app/Services/TrialBalanceService.php#L59)).
  Grams owed by parties and grams in stock are on the Gold tab (`MetalLedgerService`; see the metal reference).
- Metal exchange (`tbl_exchange_metal`), metal revaluation, layaway and order deposits
  (not verified beyond `tbl_transaction_currency` links) are not separate Trial Balance sources; see
  gap 5.

---

## 4. Reports

| Report | Built from | Notes |
|---|---|---|
| **Trial Balance** ([TrialBalance.php](app/Filament/Pages/Reports/TrialBalance.php), Classic `/trialbalance`) | `TrialBalanceService::build()` | Balance-sheet lines as of To date; income/expense lines for From→To; income/expense before From → **Retained Earnings**, worked out on the fly ([L807](app/Services/TrialBalanceService.php#L807)). Parties shown as one control line per party type, partners as one Shareholders line. Missing account → Suspense ([L941](app/Services/TrialBalanceService.php#L941)). |
| **General Ledger** ([GeneralLedger.php](app/Filament/Pages/Reports/GeneralLedger.php), `/generalledger`) | `TrialBalanceService::ledger()` ([L231](app/Services/TrialBalanceService.php#L231)) | Same postings, line by line with running balance, so it **ties to the TB**. |
| **Account Statement** ([AccountStatement.php](app/Filament/Pages/Reports/AccountStatement.php)) | Raw document rows + `fetchaccountbal()` for opening/closing | Running balance = previous + "credit" − "debit" ([L321](app/Filament/Pages/Reports/AccountStatement.php#L321)): "Credit" here means *money in* (a bank-statement view), the opposite of accounting Dr/Cr. Includes VAT on expense accounts. |
| **Chart of Accounts** ([ChartOfAccounts.php](app/Filament/Pages/Reports/ChartOfAccounts.php)) | `fetchpartbal()` + `fetchaccountbal()` + VAT Report balance | Skips type 10 accounts; expense balances include VAT; with a From date the party balance uses the From date as its *to* date (legacy quirk, kept). |
| **Balance Sheet** ([BalanceSheet.php](app/Filament/Pages/Reports/BalanceSheet.php), `balancesheet1`) | `fetchpartbal()`/`fetchaccountbal()`, stock grams, VAT Report | **Not from the TB.** Two columns: grams and money. Capital = partner parties; "Stock & Liabilities" = metal stock (grams, money 0) + stock making + party balances + account types 1,5,6,7,8,9 + VAT. Bottom line is a **"Difference"** ([L260](app/Filament/Pages/Reports/BalanceSheet.php#L260)) explained by `BalanceSheetDifference` ([BalanceSheetDifference.php](app/Services/BalanceSheetDifference.php)). Income, expense and retained earnings are not shown. |
| Company Balance Sheet, Assets & Liabilities, old Balance Sheet, legacy "Profit & Loss" sheet | Legacy formulas, quirks kept 1:1 | See the docblocks: e.g. the legacy P&L ignores credit/debit flags and currency of openings ([ProfitAndLossSheet.php](app/Filament/Pages/Reports/ProfitAndLossSheet.php)); Assets & Liabilities lists liabilities inside "Assets" ([AssetsAndLiabilities.php](app/Filament/Pages/Reports/AssetsAndLiabilities.php)). |
| **Profit & Loss Statement** ("Trading P&L", [TradingProfitService.php:78](app/Services/TradingProfitService.php#L78)) | Documents directly, VAT-free | Sell side (Fix + Unfix sales, purchase returns, fixing sells) − buy side (**priced gold only**: Fix purchases, Fix sales returns, fixing buys, [L92](app/Services/TradingProfitService.php#L92)) + metal exchange + revaluation − expenses + other income ([L107](app/Services/TradingProfitService.php#L107)). |
| **Corporate Tax** ([CorporateTaxService.php:245](app/Services/CorporateTaxService.php#L245)) | Revenue from the TB, **profit from the Trading P&L** ([L269](app/Services/CorporateTaxService.php#L269)) | 9% above AED 375,000, Small Business Relief to 31/12/2026. |

**Do they tie out?**
- TB ↔ General Ledger: yes (same engine).
- TB ↔ account/party balances: yes for parties; for expense accounts the TB is net of VAT while
  `fetchaccountbal()` includes the VAT. The test checks exactly that difference
  ([TrialBalanceTest.php:129](tests/Feature/TrialBalanceTest.php#L129)).
- TB ↔ Balance Sheet: **no shared source.** The Balance Sheet works in grams and money, and its
  "Difference" stands in for equity + profit.
- TB income lines ↔ Trading P&L: the sales lines agree; the purchase lines do not on purpose (TB
  carries Unfix purchases and making paid; the P&L buy side is priced gold only)
  ([TrialBalanceService.php:46](app/Services/TrialBalanceService.php#L46)).
- **Current-year profit** never posts anywhere. In the TB it is the income/expense lines of the
  period; earlier years become "Retained Earnings", computed on the fly. Profit is never moved to the
  shareholders.

---

## 5. Controls

- **Edit = overwrite, not reverse.** Editing an invoice puts stock back, deletes its lines, linked
  payments and fixing, then rewrites the header in place
  ([InvoiceSaver.php:135](app/Filament/Resources/Invoices/Support/InvoiceSaver.php#L135),
  [L171-174](app/Filament/Resources/Invoices/Support/InvoiceSaver.php#L171)). Bills do the same
  ([BillWriter.php:227](app/Filament/Resources/Bills/Support/BillWriter.php#L227)). Journals are updated
  in place under the same `entry_no` ([JournalEntryService.php:468](app/Services/JournalEntryService.php#L468)).
- **Delete = hard delete** of the rows, with stock reversed
  ([LegacyDeleter.php:28](app/Services/Deletion/LegacyDeleter.php#L28)).
- **Void** (invoices, returns, bills): the number stays, every amount is set to zero, and the document
  is listed in the Voided Documents register. Only an admin may delete one; everyone else voids
  ([VoidedDocument.php:22](app/Support/VoidedDocument.php#L22), [L104](app/Support/VoidedDocument.php#L104)).
- **Posted (e-invoicing):** once posted, a tax document can never be edited, deleted or voided, by
  anyone. A mistake is fixed with a credit or debit note
  ([PostedDocument.php:35](app/Support/PostedDocument.php#L35)).
- **Audit log:** each document type has its own `tbl_*_audit` table and service. They record who
  added, edited, deleted or printed it, with a before snapshot (19 audit services, e.g.
  `recordAccountOpeningAudit` at [AccountOpeningAction.php:95](app/Filament/Resources/Accounts/Actions/AccountOpeningAction.php#L95)).
- **Closing date (period lock):** QuickBooks-style "MM-DD" that repeats every year, global and per
  branch. Creating, editing or deleting a document dated on or before it needs the closing password,
  admins included ([ClosingDate.php:14](app/Support/ClosingDate.php#L14); documents covered:
  [L40](app/Support/ClosingDate.php#L40)). A **filed VAT return** locks its period for good
  ([ClosingDate.php:308](app/Support/ClosingDate.php#L308)).
- **Corporate Tax lock:** the provision journal can be changed only from the Corporate Tax page
  ([JournalEntryService.php:627](app/Services/JournalEntryService.php#L627)).
- **Concurrent edits:** an edit token and edit lock stop two users from overwriting each other
  ([EditGuard.php:58](app/Support/EditGuard.php#L58)).
- **Who can post:** permissions per role (`tbl_role_permission`); role 1 = super admin has everything
  ([Permissions.php](app/Support/Permissions.php)). A user tied to a branch may only post to that
  branch ([helpers.php:585](app/Support/helpers.php#L585)). Posting the Corporate Tax provision is
  admin only.

---

## 6. Accounting gaps or risks noticed (compare with QuickBooks Online)

1. **No stored general ledger; the double entry is rebuilt at report time.** Two separate
   calculations exist for the same balance: `fetchaccountbals()`/`PartyBalanceService` and the TB
   ([TrialBalanceService.php:17](app/Services/TrialBalanceService.php#L17)). A new document type must
   be added to both, or the two quietly disagree. QBO writes every transaction to one ledger.
2. **Posted documents are edited in place.** The old lines and payments are deleted and rewritten,
   with no reversing entry ([InvoiceSaver.php:171](app/Filament/Resources/Invoices/Support/InvoiceSaver.php#L171)).
   History lives only in the audit snapshot. This is mitigated by the closing date and the e-invoice
   posting lock.
3. **Openings ignore their own date and the closing date.** The TB treats openings as undated
   ([TrialBalanceService.php:641](app/Services/TrialBalanceService.php#L641)), and the "As of" date
   (`opening_edit_date`) is stored but never used. `fetchaccountbals()` drops the opening whenever a
   from-date is given ([helpers.php:759](app/Support/helpers.php#L759)). Account and party openings
   are not in `ClosingDate::DOCUMENTS` ([ClosingDate.php:40](app/Support/ClosingDate.php#L40)), so
   they can be changed at any time and silently change every past period. Only the edit guard and the
   audit log apply ([AccountOpeningAction.php:88](app/Filament/Resources/Accounts/Actions/AccountOpeningAction.php#L88)).
4. **No inventory asset in the money ledger.** Fix purchases are debited straight to "Purchases —
   Gold", an income-statement line, and no closing-stock entry exists. The only stock line is "Metal
   Stock Making" from metal openings ([TrialBalanceService.php:101](app/Services/TrialBalanceService.php#L101)).
   Buying gold that is still in the safe therefore shows as a cost in the TB. Stock is valued only in
   grams on the Balance Sheet ([BalanceSheet.php:209](app/Filament/Pages/Reports/BalanceSheet.php#L209)).
5. **Three different "profits".** The TB income/expense lines, the Trading P&L
   ([TradingProfitService.php:107](app/Services/TradingProfitService.php#L107): priced gold only, plus
   metal exchange and revaluation, which the TB does not post) and the Balance Sheet "Difference"
   ([BalanceSheet.php:260](app/Filament/Pages/Reports/BalanceSheet.php#L260)). Corporate Tax mixes
   them: revenue from the TB, profit from the Trading P&L
   ([CorporateTaxService.php:252-269](app/Services/CorporateTaxService.php#L252)).
6. **No year-end close or profit allocation.** Retained Earnings is only a computed TB line
   ([TrialBalanceService.php:807](app/Services/TrialBalanceService.php#L807)). Profit never reaches the
   shareholders' accounts, and the Balance Sheet shows no equity line for it.
7. **The Balance Sheet does not come from the TB** and does not "balance": it ends in a "Difference".
   With a from-date in the URL, account balances lose their openings
   ([BalanceSheet.php:235](app/Filament/Pages/Reports/BalanceSheet.php#L235)), which is wrong for a
   point-in-time statement.
8. **Gold weight and money live in one party balance**, as two numbers on the same party
   ([PartyBalanceService.php:227-232](app/Services/PartyBalanceService.php#L227)). Unfix sales put
   only the making into money; the gold owed is never valued in the money ledger.
9. **Mixed exchange rates.** Documents use their own rate, but receipts, payments, transfers, loans,
   positions and openings use **today's** rate
   ([TrialBalanceService.php:55](app/Services/TrialBalanceService.php#L55),
   [L492](app/Services/TrialBalanceService.php#L492)). A foreign-currency party's TB line changes
   when today's rate changes, and no realised or unrealised FX gain/loss is booked (only transfers
   and VAT payments have an Exchange Difference line).
10. **VAT on invoices and bills is a plug figure.** It is `total − subtotal + roundoff`, not the
    stored `vat` column ([TrialBalanceService.php:370](app/Services/TrialBalanceService.php#L370)).
    Any header that does not add up lands in VAT Payable unnoticed.
11. **Receivables and payables are netted.** One balance per party and one control line per party
    type ([TrialBalanceService.php:790](app/Services/TrialBalanceService.php#L790)), so a party that
    is both customer and supplier nets AR against AP. There is also no invoice-level allocation, so
    no proper A/R ageing by invoice.
12. **Shareholders absorb every opening** (no Opening Balance Equity in practice, per the
    2026-11-09 migration). A wrong opening changes capital directly.
13. **The Account Statement uses Debit/Credit the bank's way round**, and loans run the opposite way
    to the closing balance. "Loan Given" is shown as *credit* (raises the running balance)
    ([AccountStatement.php:409](app/Filament/Pages/Reports/AccountStatement.php#L409)), while
    `fetchaccountbals()` subtracts loans ([helpers.php:810](app/Support/helpers.php#L810)). The
    running balance then cannot end at the footer balance when a bank has loans (seen in code, not
    run).
14. **The expense-account balance includes VAT** on the Chart of Accounts and Account Statement, but
    not on the TB ([TrialBalanceTest.php:143](tests/Feature/TrialBalanceTest.php#L143)). The same
    account shows two different balances.
15. **A posting with a missing account is allowed** and sent to Suspense
    ([TrialBalanceService.php:941](app/Services/TrialBalanceService.php#L941)), instead of being refused
    when it is saved.
16. **Delete is a hard delete** ([LegacyDeleter.php:28](app/Services/Deletion/LegacyDeleter.php#L28)),
    for admins on voidable types and for anyone with permission on other types (cheques, journals,
    receipts). The number sequence can get gaps; only the audit snapshot remains.
