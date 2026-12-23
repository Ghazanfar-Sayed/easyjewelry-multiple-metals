# App map: VAT / FTA, corporate tax, gold and metal

Reference for the accounting tutor. It says **what the code does** on branch `local/ej-laravel-site`
(read 2026-11-25), so the tutor can answer "why does the software do X". Links are relative to the
repo root. User-facing wording of the same rules is in `resources/docs/manual/*.md` (chapters 02, 04–10).

**Read this first: the app keeps no stored general ledger.** Every report rebuilds the postings from the
documents each time it runs ([TrialBalanceService.php:14](app/Services/TrialBalanceService.php#L14)). "Dr/Cr posted"
below means "the Dr/Cr the Trial Balance / General Ledger / FTA Audit File *derive* from that document".
The ledger itself is described in `app-ledger-map.md`.

Two words used everywhere:

- **Fix** document (`invoicetype` / `billtype` / … = 2): the gold price is agreed on the document. The party pays money for gold + making.
- **Unfix** document (= 1): the gold is *not priced*. Rate (Ounce) is forced to 0, the party is charged money only for the making (+ VAT on it), and the pure grams go to the party's **metal (gold) account** as an open position ([README.md:79](README.md#L79)).

---

## 1. VAT in this app

### 1.1 How VAT on a line is calculated

| Document | Formula (server side) | Where |
| --- | --- | --- |
| Retail invoice | `vat = subtotal × 5%` (subtotal = gold value + making); typing the total: `subtotal = total / 1.05` | [InvoiceMath.php:202](app/Filament/Support/InvoiceMath.php#L202), [InvoiceMath.php:212](app/Filament/Support/InvoiceMath.php#L212) |
| Wholesale invoice | `vat = making / exchangerate × 5%` — **making only, the gold value carries no VAT** even on a Fix invoice | [InvoiceMath.php:245](app/Filament/Support/InvoiceMath.php#L245) |
| Bill (purchase) | `vat = subtotal × 5%` | [BillMath.php:15](app/Filament/Support/BillMath.php#L15) |
| Unfix document (any) | gold value is 0, so VAT is on making only; header VAT = `totalmaking − subtotalmaking` | [InvoiceMath.php:252](app/Filament/Support/InvoiceMath.php#L252), [TaxCodeOverride.php:400](app/Support/TaxCodeOverride.php#L400) |
| Expense cheque | per line `total − subtotal`; a line marked *VAT not recoverable* keeps its VAT as a cost | [TrialBalanceService.php:529](app/Services/TrialBalanceService.php#L529) |

The rate is 0 when the document is tax-free (`invoicetax`/`billtax` = 2) or the item is non-taxable
(`tbl_item.taxable` = 2) ([InvoiceMath.php:152](app/Filament/Support/InvoiceMath.php#L152)). The VAT rate (`cfg('vat_rate')`, 5)
cannot be edited in Settings. Pure weight `pweight = gweight × purity`
([InvoiceMath.php:172](app/Filament/Support/InvoiceMath.php#L172)); metal value on a retail line
`(pweight / grams_per_ounce_rate) × Rate(Ounce) / exchangerate` ([InvoiceMath.php:178](app/Filament/Support/InvoiceMath.php#L178)).

**The VAT figure of a whole document** (used by the VAT reports, VAT Payable, the Trial Balance):
Fix `total − subtotal + roundoff`, Unfix `totalmaking − subtotalmaking`, and only when the document is taxable
([VatRegisterService.php:20](app/Services/VatRegisterService.php#L20)). The round-off is kept *out* of VAT (it goes to the Round Off account).

### 1.2 Tax codes (SR / ZR / EX / OS / RC / IG)

Each line gets an FTA code, **stamped on the line when the document is saved** (`tbl_*_details.vat_code`),
so later changes to items or parties do not move past returns ([TaxCodeStamper.php:24](app/Support/TaxCodeStamper.php#L24)).
The rules ([TaxCodeResolver.php:53](app/Support/TaxCodeResolver.php#L53)):

- **Sales:** VAT charged → SR. Item EX/OS → that code. Customer abroad → IG (GCC + VAT registered) else ZR (export).
  A **tax-free** invoice to a UAE-registered dealer whose reverse-charge declaration covers the date → **RC**
  ([TaxCodeResolver.php:73](app/Support/TaxCodeResolver.php#L73), [PartyTax.php:136](app/Support/PartyTax.php#L136)).
  Item coded ZR (e.g. investment gold) → ZR. Other tax-free sale → the "Tax-free sales code" setting (ZR).
- **Purchases:** VAT charged → SR. Supplier abroad → RC (import). Tax-free bill from a VAT-registered UAE supplier
  with Settings "Reverse charge on gold purchases" on → **RC** ([TaxCodeResolver.php:94](app/Support/TaxCodeResolver.php#L94)).
  Supplier not registered → OS. Other tax-free bill → ZR.
- **Expenses:** VAT charged → SR, else OS.
- A permitted user can override one line's code with a reason; VAT of the line follows the code
  ([TaxCodeOverride.php:86](app/Support/TaxCodeOverride.php#L86)). Audit log keeps old/new.

### 1.3 Output VAT, input VAT and the VAT account

There is one liability account, **VAT Payable** (2200) ([TrialBalanceService.php:104](app/Services/TrialBalanceService.php#L104)). Derived postings
([TrialBalanceService.php:354](app/Services/TrialBalanceService.php#L354)):

| Document | Dr | Cr |
| --- | --- | --- |
| Sales invoice (Fix) | Party (total) | Sales — Gold, Sales — Making, **VAT Payable** (output VAT), Round Off |
| Sales invoice (Unfix) | Party (making + VAT) | Sales — Making, **VAT Payable**; the gold grams go to the party's metal account (not money) |
| Sales return (credit note) | Sales Returns — Gold / Making, **VAT Payable** | Party |
| Bill (Fix) | Purchases — Gold, Purchases — Making, **VAT Payable** (input VAT) | Party |
| Bill (Unfix) | Purchases — Making, **VAT Payable** | Party (making + VAT); grams to the supplier's metal account |
| Purchase return (debit note) | Party | Purchase Returns — Gold / Making, **VAT Payable** |
| Expense cheque, VAT recoverable | Expense (net), **VAT Payable** | Bank (or the party on "Credit Party") |
| Expense cheque, VAT not recoverable | Expense (net + VAT) | Bank |
| VAT payment to FTA (currency payment with **party = 0**) | **VAT Payable** (at the payment's own rate) | Bank; rate gap → Exchange Difference ([TrialBalanceService.php:499](app/Services/TrialBalanceService.php#L499)) |
| VAT refund from FTA (receipt with party = 0) | Bank | **VAT Payable** |

Foreign-currency documents convert at the document's own rate (rate of the date of supply, VAT Law Art. 69);
VAT payments at the rate typed on the payment ([PaymentRate.php:13](app/Support/PaymentRate.php#L13)).

**VAT balance** ([VatLedger.php:59](app/Services/VatLedger.php#L59)):
`VAT on Sales − VAT on Sales Return − VAT on Purchase + VAT on Purchase Return − VAT on Expense − VAT Paid + VAT Received`.
Positive = owed to the FTA. This equals VAT Payable on the Trial Balance (test-pinned).

Recoverable vs not: only the cheque "VAT recoverable" switch exists (R1.2). It removes the line from box 9,
from VAT on Expense and from VAT Payable, and puts the VAT on the expense account
([VatReturnService.php:197](app/Services/VatReturnService.php#L197)). There is no partial-recovery (apportionment) logic.

### 1.4 VAT registers and VAT Report

[VatRegisterService.php:80](app/Services/VatRegisterService.php#L80) defines eight registers (VAT on Sales, Zero Rated Sales,
VAT on Sales Return, VAT on Purchase, VAT on Purchase Return, VAT on Expense, VAT Paid, VAT Received), one row per document
or per line. Standard vs zero-rated is decided **per line** (line `vat` ≠ 0). Every line of a tax-free invoice — including
**RC sales to dealers** — is listed under *Zero Rated Sales*. Voided documents are left out. Taxable amount on an Unfix line = its making only.
Pages: Classic `/vatreport`, `/vatreport{sales,zerorated,…}`; Panel `/admin/reports/vat`, `/admin/reports/vat/…`.

### 1.5 VAT return (VAT 201)

[VatReturnService.php:14](app/Services/VatReturnService.php#L14) computes the boxes from the stamped codes, line by line, in AED at each document's rate:

| Box | Source |
| --- | --- |
| 1a–1g | SR **and RC** sale lines, by the emirate of the selling branch (no emirate → Dubai + warning, [VatReturnService.php:177](app/Services/VatReturnService.php#L177)); RC sales go in with VAT 0 |
| 2, 7 | typed by hand (tourist refunds, import corrections) |
| 3 and 10 | RC purchase lines: amount, and VAT = amount × 5% self-accounted on both sides, net zero ([VatReturnService.php:182](app/Services/VatReturnService.php#L182)) |
| 4 / 5 | ZR + IG sales / EX sales |
| 6 and 10 | a bill with a customs declaration no.: amount = its lines, VAT = the hand-typed `import_vat_paid` ([VatReturnService.php:145](app/Services/VatReturnService.php#L145)) |
| 9 | SR bill lines + SR **recoverable** expense lines |
| 8, 11, 12–14 | totals, due, recoverable, net |

The code-to-box map is `BOX` ([VatReturnService.php:80](app/Services/VatReturnService.php#L80)). Credit/debit notes go into their box as negatives.
"Line amount" = line subtotal on Fix, line making on Unfix. Document VAT minus line VAT (rounding) is put on the first VAT line.
Boxes are rounded to 2 decimals at the end ([VatReturnService.php:223](app/Services/VatReturnService.php#L223)). An *Adjustment* column takes hand entries.

**Filing lock:** *Mark as filed* (admin) freezes a JSON snapshot of the boxes with the date and FTA reference and locks the period for good — no add/edit/delete dated in it,
even with the closing-date password ([VatReturnService.php:281](app/Services/VatReturnService.php#L281), [VatReturnService.php:362](app/Services/VatReturnService.php#L362)).
*Reopen* needs an admin, their password and a reason; the old filing goes to `history_json`, a system alert stays open
([VatReturnService.php:315](app/Services/VatReturnService.php#L315)). Download `.xlsx`/`.xml` carries a fingerprint (`app/Services/VatReturnFile`).
Pages: Classic `/vatreturn`, Panel `/admin/reports/vat-return`.

### 1.6 FTA Audit File (FAF)

[FafExportService.php:14](app/Services/FafExportService.php#L14): CSV, FAFv1.0.0. Four tables: company info; **purchases** (bill lines, purchase returns negative,
expense cheque lines); **supplies** (invoice + sales return lines); **GL** (from `TrialBalanceService::ledger()`). Value per line = subtotal (Fix) or making (Unfix)
× rate; VAT = line `vat` when the document is taxable ([FafExportService.php:222](app/Services/FafExportService.php#L222)). `check()` refuses the download when footers
do not equal lines, the GL does not balance, the TRN is invalid or a line has no tax code ([FafExportService.php:162](app/Services/FafExportService.php#L162)).
Every downloaded file is kept with its hash and logged. Pages: Panel `/admin/reports/fta-audit-file`, Classic *VAT → FTA Audit File*.

### 1.7 Reverse charge (gold / precious metals between registered dealers)

Handled, with conditions:

- **Sales:** RC only if the invoice is marked tax-free *and* the buyer is UAE VAT-registered with a reverse-charge declaration whose date range covers the invoice date ([PartyTax.php:136](app/Support/PartyTax.php#L136)).
  Party fields `rc_declaration_date / _expiry / _ref` ([PartyForm.php:239](app/Filament/Resources/Parties/Schemas/PartyForm.php#L239)).
  The tax invoice prints the Cabinet Decision 127/2024 statement ([TaxInvoice.php:27](app/Support/TaxInvoice.php#L27), [TaxInvoice.php:77](app/Support/TaxInvoice.php#L77)); the hedge vouchers too.
- **Purchases:** RC when the bill is tax-free, the supplier is VAT-registered and the company-wide setting is on ([TaxCodeResolver.php:116](app/Support/TaxCodeResolver.php#L116)); also every bill from abroad.
- No check that the goods are actually gold / precious metal / stones, nor that the buyer buys for resale or manufacture.
- VAT on an RC sale is not posted (none charged); on an RC purchase the self-accounted VAT is only in boxes 3/10, not in VAT Payable (it nets to zero).

### 1.8 Zero-rated / investment gold

Investment gold is zero-rated only through the **item's VAT code ZR** (and the item set non-taxable so no VAT is computed). There is no purity (≥ 99%) or "investment" test in code.

### 1.9 Tax invoice requirements

Two prints of every invoice / credit note / bill: the everyday layout, and **Print Tax Invoice (FTA format)** built by [TaxInvoice.php:98](app/Support/TaxInvoice.php#L98):
legal name, address, TRN of seller and buyer, number, issue date and **date of supply**, per line qty / price / VAT % / VAT, AED totals and exchange rate,
RC statement. Tax-free documents print as "Invoice". Credit notes must name the original invoice and print original / corrected / difference.
Self-billed bills print with an SBI- number ([TaxInvoice.php:305](app/Support/TaxInvoice.php#L305)). Invoice numbers are sequential per branch, never reused; voids stay at zero.

### 1.10 E-invoicing register

[PostedDocument.php:16](app/Support/PostedDocument.php#L16): from the Settings "E-invoicing start date", every non-voided invoice / debit note / bill / return with at least one
**SR or ZR** line ([PostedDocument.php:120](app/Support/PostedDocument.php#L120)), and every cheque with VAT, is a **draft until posted**.
Posting is final for everyone (no unpost code path); it writes `posted_at`, a `tbl_einvoice` snapshot with sha256 and a UUID ([PostingService.php:80](app/Services/EInvoice/PostingService.php#L80)).
Deadline = document date + **13 days** ([PostedDocument.php:114](app/Support/PostedDocument.php#L114)); after it the draft is *overdue* and posting needs a reason.
A posted document is corrected only with a credit/debit note. Sending to the FTA through an accredited provider (W1) is not built yet; provider is a sample in development.

**Received e-invoices** (W3, [InboundMatcher.php:15](app/Services/EInvoice/Inbound/InboundMatcher.php#L15)): QuickBooks bank-feed style *For review → Match / Add / Exclude*.
Candidates scored on supplier, supplier ref, total within 0.01, date within 7 days ([InboundMatcher.php:263](app/Services/EInvoice/Inbound/InboundMatcher.php#L263)); differences in net / VAT / total / date / currency must be confirmed.
Matching only links; it never changes our document. Panel `/admin/reports/received-e-invoices`.

---

## 2. Corporate tax

[CorporateTaxService.php:14](app/Services/CorporateTaxService.php#L14), pages Classic `/corporatetax`, Panel `/admin/reports/corporate-tax`:

- Revenue = Trial Balance income lines (sales gold + making − returns, **metal fixing sell**, loan interest, income accounts) ([CorporateTaxService.php:62](app/Services/CorporateTaxService.php#L62)).
- Accounting profit = `TradingProfitService::summary()['net_profit']`, all branches (see 3.6).
- + CT expense add-back, + hand add-backs, − hand deductions, − loss relief capped at 75%.
- CT = 9% above AED 375,000 ([CorporateTaxService.php:39](app/Services/CorporateTaxService.php#L39)). Small Business Relief (revenue ≤ AED 3m, periods ending ≤ 31/12/2026) can be elected ([CorporateTaxService.php:196](app/Services/CorporateTaxService.php#L196)).
- Posting the provision: **Dr Corporate Tax Expense / Cr Corporate Tax Payable**, dated the last day of the tax year; the journal is locked.
- Not present: return filing, transfer pricing, free-zone status, deferred tax.

---

## 3. Gold and metal

### 3.1 Weight

Every line has gross weight (`gweight`), karat (`tbl_item.karat`), purity (decimal) and **pure weight** `pweight = gweight × purity`. Document headers keep `totalpweight`.
Gold balances (stock, party metal accounts) are in **pure grams**. Every metal counts as gold on this branch (metal types live on other branches).

### 3.2 Metal and karat rates

- **Rate (Ounce)** on each document (USD/oz); `grams_per_ounce_rate` already includes the USD→AED conversion. `Rate (g)` derived from it.
- **Karat rates** (`tbl_metal_rate`, [MetalRates.php:10](app/Services/MetalRates.php#L10)): price of one **gross** gram at that karat, in AED, with the shop's own margin (not purity × pure rate). Karat 22 mirrors `tbl_config.metal_rate`. They can be typed in the navbar or synced from a feed (`GoldRateFeed`).
- **Manual / Automatic switch** on bills and (since 5696298) invoices: on (default) a line's metal value = `gweight × karat rate` (÷ exchangerate where the page divides);
  off ("Manual") the line uses the document's own Rate (Ounce). **Not stored** on the document — a one-save form switch
  ([KaratPricing.php:70](app/Filament/Support/KaratPricing.php#L70), [KaratPricing.php:88](app/Filament/Support/KaratPricing.php#L88)).
  Rate (Ounce) = 0 always wins, so an Unfix document is never priced ([KaratPricing.php:39](app/Filament/Support/KaratPricing.php#L39)).

### 3.3 Fix, Unfix, Fixing

- **Fix invoice/bill:** money for gold + making (+VAT). Physical gold moves, party metal account does not.
- **Unfix invoice/bill:** money only for making (+VAT on making); the pure grams go to the party's metal account (customer owes us gold / we owe the supplier gold).
- **Metal Fixing** (`tbl_fix_metal`, Panel *Fix Metals*): later prices an open metal position. Type 1 Sell (metal → currency), type 0 Buy (currency → metal);
  `amount = pweight / grams_per_ounce_rate × Rate(Ounce) / exchangerate` ([FixMetalForm.php:17](app/Filament/Resources/FixMetals/Schemas/FixMetalForm.php#L17)).
  Posting ([TrialBalanceService.php:391](app/Services/TrialBalanceService.php#L391)): Sell **Dr Party / Cr Metal Fixing — Sell**; Buy **Dr Metal Fixing — Buy / Cr Party**. Grams move on the party metal account. **No VAT.**
- **Hedged invoice** (`invoicehedgetype` = 1): saving the invoice also inserts a Buy fixing for the same pure weight, amount = subtotal − making ([InvoiceSaver.php:368](app/Filament/Resources/Invoices/Support/InvoiceSaver.php#L368)).
  In effect the party's gold value is bought back into its metal account (interpretation, not verified with the user). Hedge vouchers print the RC statement when a line is RC.
- **Positions** (`tbl_position`): open buy Cr Party / Dr Gold Positions, closing reverses; valued `quantity × oz rate × 3.674` ([TrialBalanceService.php:417](app/Services/TrialBalanceService.php#L417)).
- **Metal received / paid, P2P, metal exchanges** move grams only (exchange melts metal in/out of stock).

Reports: Classic `/purchasereportunfixbills`, `/purchasereportunfixbarcodes` (and fix), `/salesreport{fix,unfix}invoices`, `/fixingreport`.

### 3.4 Gold weight ledger

[MetalLedgerService.php:53](app/Services/MetalLedgerService.php#L53) (Trial Balance → *Gold* tab, [README.md:87](README.md#L87)), pure grams, two pairs:
**Physical** (purchases, sales and returns Fix + Unfix, metal received/paid, exchanges, posted revaluations, branch transfers) and **Party** (Unfix documents, metal received/paid,
P2P, fixings, positions, party metal openings). Fix documents move only Physical; fixings/positions only Party. The stock's Metal Opening is on neither.

### 3.5 Stock valuation, openings, revaluation

- **No inventory asset in the money ledger.** Fix purchases go straight to *Purchases — Gold* (P&L). The only stock line is **Metal Stock Making (Metal Openings)**:
  a Metal Opening posts **Dr Metal Stock Making / Cr the shareholder in its "From"** for the making only; its grams are credited to that shareholder's metal account
  ([TrialBalanceService.php:680](app/Services/TrialBalanceService.php#L680), [README.md:66](README.md#L66)). Locked openings (fresh-start stock) cannot be edited except piece details by an admin.
- **Stock Ledger** (Classic `/stockledger`, Panel `/admin/reports/stock-ledger`, [StockLedgerService.php:14](app/Services/StockLedgerService.php#L14)): QuickBooks-style valuation.
  Barcoded pieces at their own cost (specific identification): metal at the cost per pure gram of the bill line + making (unitmaking × gweight). Unpriced pieces (opening, exchange,
  sales return, **Unfix bill**) are *deemed* at the item's average priced cost per gram, else the gold rate of the date, and flagged. Non-barcoded items by **FIFO**
  ([FifoEngine.php:5](app/Support/Fifo/FifoEngine.php#L5)); a derived unit cost is capped at 2 × market ([ReferencePrice.php:20](app/Support/Fifo/ReferencePrice.php#L20)). Nothing stored; replayed every time.
- **Company Balance Sheet** "Metal Value / Currency Value" boxes are always 0 (legacy JS bug reproduced on purpose) ([LegacyMetalRates.php:25](app/Filament/Pages/Reports/Support/LegacyMetalRates.php#L25)).
- **Metal Revaluation** ([MetalRevaluationWriter.php:19](app/Services/MetalRevaluationWriter.php#L19)): mainly restates **making** (bulk % / per g / per item), sometimes re-weighs. Draft touches no stock; *Approve & Post* writes stock ([MetalRevaluationWriter.php:258](app/Services/MetalRevaluationWriter.php#L258)).

### 3.6 Profit: Gold P&L and Making P&L

**Profit & Loss Statement** ([TradingProfitService.php:9](app/Services/TradingProfitService.php#L9), Classic `/tradingprofitandloss`, Panel `/admin/reports/profit-and-loss-calculation`), VAT-free, base currency:

- **Sell side:** Sales Fix (gold + making), Sales Unfix (making only; grams shown in red, not counted), Purchase Returns, Fixing Sell.
- **Buy side:** priced gold only — Fix purchases, Fix sales returns, Fixing Buy; no making ([TradingProfitService.php:92](app/Services/TradingProfitService.php#L92)).
- Gross = sell − buy. Net = gross + metal-exchange **making** difference + posted revaluation amount − expense accounts + other income ([TradingProfitService.php:107](app/Services/TradingProfitService.php#L107)).
- **Gold Summary**: pure grams and gold value of each side; if "Total Pure Fix" differs, part of the profit is an **open position**, not realised.
- **Making Summary**: making charged on sales − making cost of the pieces sold (barcoded `unitmaking × gweight`; non-barcoded today's weighted-average stock rate) ([TradingProfitService.php:213](app/Services/TradingProfitService.php#L213)).
- User rule: gold P&L and making P&L are never added together for decisions; **no FIFO gold cost** on main (the gold ledger was reverted, [README.md:93](README.md#L93)).
  FIFO exists only for **non-barcoded items** in *Position & Non-Barcoded Profit* ([FifoProfitService.php:12](app/Services/FifoProfitService.php#L12)).

---

## 4. Reports in these areas (how calculated)

| Report | Built from |
| --- | --- |
| VAT Report + 8 registers | `VatRegisterService` / `VatLedger` (1.3–1.4) |
| VAT Return | `VatReturnService::compute()` (1.5) |
| FTA Audit File | `FafExportService` (1.6) |
| E-invoicing register / Received e-invoices | `PostingService`, `InboundMatcher` (1.10) |
| Corporate Tax | `CorporateTaxService` (2) |
| Profit & Loss Statement | `TradingProfitService` (3.6) |
| Position & Non-Barcoded Profit | metal/currency position + `FifoProfitService` |
| Trial Balance (Currency / Gold) / General Ledger | `TrialBalanceService` / `MetalLedgerService` |
| Stock Ledger | `StockLedgerService` (3.5) |
| Sales / Purchase analysis (Fix/Unfix, Zero Rated, Tax Paid, Over 55,000) | `TradeAnalysis` subclasses, same split as the P&L ([README.md:93](README.md#L93)) |

---

## 5. Accounting / tax gaps or risks noticed

What a UAE accountant or FTA auditor would question. From the code only; items marked *(not verified)* need a test or the tax agent.

1. **Wholesale invoices charge VAT on making only**, even when the gold is priced (Fix) and the line is coded SR ([InvoiceMath.php:245](app/Filament/Support/InvoiceMath.php#L245)).
   The VAT return then puts the full line subtotal (gold + making) in box 1 with VAT of 5% of making only ([VatReturnService.php:163](app/Services/VatReturnService.php#L163)), so box 1 VAT ≠ 5% of box 1 amount. Correct only if the gold part is RC/zero-rated, which the code does not record separately.
2. **Unfix gold never meets VAT.** VAT is on making only; the later **Metal Fixing** that prices the gold carries no VAT and is in no VAT register, return box or FAF ([TrialBalanceService.php:391](app/Services/TrialBalanceService.php#L391)).
   For a non-RC buyer the gold value of the supply is untaxed *(not verified whether unfix is ever used with non-dealers)*.
3. **RC purchases on Unfix bills** report only the making in boxes 3/10 — the gold value is never reported (net VAT effect zero, but box values understated) ([VatReturnService.php:163](app/Services/VatReturnService.php#L163)).
4. **RC is not limited to gold / precious goods or to resale/manufacture**: any tax-free invoice to a dealer with a declaration, or any tax-free bill from a registered supplier with the setting on, is RC ([TaxCodeResolver.php:73](app/Support/TaxCodeResolver.php#L73), [TaxCodeResolver.php:94](app/Support/TaxCodeResolver.php#L94)).
5. **RC sales in box 1 with no VAT** is the code's default, flagged in the code itself for the tax agent to confirm ([VatReturnService.php:34](app/Services/VatReturnService.php#L34)). The same sales show under the *Zero Rated Sales* register, so register and return disagree on wording.
6. **E-invoicing scope leaves out RC-only documents**: in scope only with an SR or ZR line ([PostedDocument.php:120](app/Support/PostedDocument.php#L120)). A dealer-to-dealer RC gold invoice would never be posted/locked *(check against the e-invoicing rules)*.
7. **Import VAT is typed by hand** (`import_vat_paid`) and recovered in box 10, but it is **not in VAT Payable / the VAT Report balance**, and the FAF purchase line shows the line `vat`, not the import VAT ([VatReturnService.php:147](app/Services/VatReturnService.php#L147), [FafExportService.php:269](app/Services/FafExportService.php#L269)). So box 14 ≠ VAT ledger balance by the import VAT, the hand boxes and adjustments; no reconciliation report exists.
8. **Any currency payment/receipt without a party counts as a VAT payment/refund** ([TrialBalanceService.php:464](app/Services/TrialBalanceService.php#L464)). A payment saved without a party by mistake lowers VAT Payable.
9. **Investment gold zero-rating depends on item set-up** (VAT code ZR + non-taxable). An item coded ZR but still taxable gets 5% and is stamped SR, because "VAT charged → SR" runs first ([TaxCodeResolver.php:59](app/Support/TaxCodeResolver.php#L59)). No purity check *(not verified on data)*.
10. **Round-off is outside VAT** (`total − subtotal + roundoff`, [TrialBalanceService.php:370](app/Services/TrialBalanceService.php#L370)). If staff use round-off as a discount, the taxable amount and VAT are not reduced *(not verified how round-off is used)*.
11. **No input-VAT apportionment** (exempt or out-of-scope use): only an all-or-nothing switch per cheque line, and none on bills ([VatReturnService.php:197](app/Services/VatReturnService.php#L197)).
12. **Live master data in filed-period outputs**: the emirate of a branch (box 1a–1g) and the party name/TRN in the FAF are read today, not as at the document date ([VatReturnService.php:174](app/Services/VatReturnService.php#L174), [FafExportService.php:238](app/Services/FafExportService.php#L238)). Filed boxes are frozen, but a later FAF for a filed period can differ.
13. **Viewing the VAT return writes data**: `compute()` stamps missing tax codes first ([VatReturnService.php:106](app/Services/VatReturnService.php#L106)); old lines get *today's* rules.
14. **Gold stock is not on the balance sheet.** Fix purchases are expensed at once; there is no inventory account or closing-stock entry; only opening making is an asset ([TrialBalanceService.php:103](app/Services/TrialBalanceService.php#L103)); the Company Balance Sheet metal value is always 0 ([LegacyMetalRates.php:25](app/Filament/Pages/Reports/Support/LegacyMetalRates.php#L25)).
15. **Corporate-tax profit is a trading result, not accrual profit**: priced gold bought (even if still in stock) is deducted in full, Unfix grams owed are not valued, and there is no closing-stock adjustment ([TradingProfitService.php:92](app/Services/TradingProfitService.php#L92), [CorporateTaxService.php:14](app/Services/CorporateTaxService.php#L14)). Year-end stock or open positions can shift taxable profit between years.
16. **Gold weight gains/losses are not in money profit**: a metal exchange counts only the making difference, a revaluation only its amount; the pure-gram difference has no value ([TradingProfitService.php:107](app/Services/TradingProfitService.php#L107)).
17. **Unfixed party metal balances are not valued** in the Trial Balance ([TrialBalanceService.php:59](app/Services/TrialBalanceService.php#L59)): customer gold owed to us / supplier gold we owe has no AED value or revaluation at period end.
18. **Positions use a hard-coded 3.674 USD→AED factor** ([TrialBalanceService.php:77](app/Services/TrialBalanceService.php#L77)), while the peg is 3.6725 and documents use their own rate.
19. **Karat-rate switch is not stored** ([KaratPricing.php:66](app/Filament/Support/KaratPricing.php#L66)): an auditor cannot see from the document whether the price came from the shared karat rate or a typed Rate (Ounce). Memory notes an open bill-edit toggle bug *(not verified)*.
20. **Making cost for non-barcoded sales uses today's average stock rate**, not the rate at the time of sale ([TradingProfitService.php:206](app/Services/TradingProfitService.php#L206)), so past Making P&L changes as new stock arrives.
21. **Edits after VAT filing are blocked**, but before filing (and with the closing-date password before the closing date) documents can still be changed; posting to the e-invoicing register is the only permanent lock, and only from the start date ([PostedDocument.php:21](app/Support/PostedDocument.php#L21)).
