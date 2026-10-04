# UAE e-invoicing readiness audit — Easy Jewelry (Laravel port)

**Audit date:** 2026-10-03 · **Repository:** `D:\laragon\www\ej-laravel` · **Branch:** `main` ·
**Commit:** `1eff3f470042a1e547e16fe07c0ead6ba5857738` ("color theme")

**Working tree at audit start:** 334 uncommitted entries (217 modified, 117 untracked). They were
preserved. The audit inspected the working tree as found. At the end of the audit the working
tree matches that baseline exactly, apart from this `audits/` directory.

This is an engineering readiness assessment. It does not certify anything as "FTA approved", it is
not ASP accreditation, and it does not replace a tax adviser's view on tax treatment.

Companion files:

* `UAE_EINVOICING_REQUIREMENTS.csv` — 60 requirements with status and evidence
* `UAE_EINVOICING_FIELD_MAPPING.csv` — 76 data elements
* `UAE_EINVOICING_IMPLEMENTATION_PLAN.md`
* `tests/EinvoicingAuditTest.php` and `tests/evidence.jsonl` — executed tests and their raw output
* `tests/data-checks/` — read-only aggregate queries

---

## 1. Executive verdict

### Overall: **NOT READY**

The application has **no e-invoicing capability**. There is no ASP integration, no PINT-AE or
other structured payload, no submission status, and no inbound processing.

It also has confirmed blocking gaps in the data and document model that any ASP integration would
depend on:

* issued invoices can be re-addressed, re-priced or deleted;
* there is no VAT category or reverse-charge model;
* business customers have no address and, almost all, no TRN;
* credit notes are not linked to invoices.

| Area | Verdict | Basis |
| --- | --- | --- |
| Data and tax calculation | **NOT READY** | No VAT category (S/Z/E/O/AE/N) or reason. "Tax-Free" covers 336 dev invoices with no reason. Buyer address 0 of 1,317 parties, TRN 12 of 1,317. No unit codes, transaction flags or type codes. The classic UI stores browser-computed VAT (T08). Line-level rounding breaches the PINT-AE ±0.02 tolerance on long invoices (T01, T04). |
| Document lifecycle and records | **NOT READY** | Issued invoices are edited in place (T10) and hard-deleted (T11). Reprints show current master data (T12). Sales returns have no invoice link and print as "Tax Invoice" (T13). Printed numbers are not stored. A fresh install starts every branch counter at 1 (T15). The audit log works (PASS). |
| Outbound / inbound ASP integration | **NOT READY** (absent) | No client, config, outbox, queue, status tracking, callbacks or inbound import in any inspected path (T14; static inspection). |
| Security and tenant isolation | **PARTIAL** | Single legal entity, so multi-tenant isolation is not applicable. Role permissions and audit logs exist. A classic page lets a branch user write into another branch (T07). Backups are e-mailed as unencrypted full dumps that include KYC data. No ASP credentials exist yet to protect. |
| Onboarding and operational readiness | **NOT VERIFIED / NOT READY** | No evidence of ASP selection, EmaraTax onboarding or the revenue band. No monitoring or runbook for the 2-business-day failure notice (MD 243 Art 12). |

### Most important blockers

1. **The deadline may be imminent.** For gross income ≥ AED 50M, an accredited ASP must be
   appointed by **30-10-2026** (MD 244/2025 Art 5(1)(a), as amended by MD 66/2026), with go-live
   on **1-1-2027**. Otherwise the dates are 31-3-2027 and 1-7-2027. The repository cannot show
   which band applies. The penalty for failing to implement, including late ASP appointment, is
   AED 5,000 per month (CD 106/2025).
2. **Issued invoices are not immutable.**
   * `InvoiceSaver::update` and the classic `Editinvoice*Controller` rewrite the header and lines.
   * `LegacyDeleter::deleteInvoice` deletes the rows outright.
   * MD 243 Art 6(2) requires corrections by electronic credit note.
3. **No tax-classification model.** One "Tax / Tax-Free" switch cannot express zero-rated
   investment gold (Z), the precious-metals reverse charge (AE, CD 127/2024), the margin scheme
   (N) or out-of-scope supplies. Wholesale invoices charge VAT on making only, and the metal value
   carries no category at all.
4. **Business-customer data is missing.** In the dev copy, every one of the 40 invoices to
   "Business" parties lacks a buyer TRN, and no party has an address. City, emirate, country,
   legal registration and Peppol endpoint fields do not exist.
5. **No ASP integration at all.** There is no outbound send, status tracking (ASP receipt →
   delivery → FTA reporting), retry/idempotency/outbox, or inbound supplier e-invoice processing.

### Next practical step

* **Business, this week:** confirm the gross income of the most recent accounting period. If it is
  ≥ AED 50M, contract an accredited ASP (60 listed on the MoF page, modified 2026-10-02) before
  30-10-2026. That is a legal deadline, independent of software readiness. Obtain its sandbox and
  input-contract documentation, and send the tax-adviser questions in §8.
* **Engineering, now:** start E1 (issued-document immutability) and E7 (close the classic-UI write
  paths). Neither depends on the ASP choice, and both also fix ordinary VAT-record risks.

---

## 2. Scope and method

**Inspected:**

* `composer.json` / `composer.lock`, `config/*`, `.env` key names only (no values printed),
  `routes/*`;
* the schema (`database/schema/easyjewelry.sql`, all migrations);
* invoice, sales-return, bill and print code in both UIs:
  * Filament `app/Filament/Resources/{Invoices,SalesReturns,Bills,Parties,Items}`;
  * classic `app/Http/Controllers/Pages/{Createinvoice*,Editinvoice*,...}`;
* `InvoiceMath`, `InvoiceSaver`, `LegacyDeleter`, `AjaxController::ajaxdelete`,
  `InvoiceAuditService`, `BackupService`, `Housekeeping`, the scheduler, the permission
  middleware, and the VAT report.

**Framework detected:** Laravel 13.17 + Filament 5 (PHP 8.3) on MySQL 8.4 (MariaDB in
production per `DEPLOYMENT.md`).

* There is no multi-tenant layer: one `tbl_config` row, one TRN and four branches.
* There are no queue jobs; `QUEUE_CONNECTION=sync`.
* The scheduler runs only `ej:backup` and `ej:shopify-sync`.
* The test suite contains only the two example tests.

**Evidence levels used:**

| Level | Used? | Notes |
| --- | --- | --- |
| Static inspection | yes | File and line references throughout. |
| Local execution on synthetic data | yes | 16 PHPUnit tests drive the real code paths: `InvoiceMath`, `InvoiceSaver`, `LegacyDeleter`, the classic `/createinvoice` controller over HTTP, and the print route. They ran against a **disposable** MySQL schema `ej_einv_audit_tmp`, created for the audit and dropped afterwards, with mail=array, queue=sync, backup and Shopify off. The test class refuses to run on any other database. |
| Read-only aggregates on the dev copy (`ej_laravel`) | yes | Counts and ratios only. No customer records or secrets were printed. |
| Mock / contract tests of an ASP adapter | not possible | No adapter exists. |
| ASP sandbox evidence | **none** | No ASP is identified and no sandbox access was available. All ASP requirements are NOT VERIFIED. |
| Production operational evidence | **none** | |

**Not done:**

* no application code changed;
* no migrations run on shared databases;
* no tax data changed;
* nothing sent to any ASP or the FTA.

---

## 3. Requirement baseline (sources retrieved 2026-10-03)

**Classification used in the CSV:**

* Legal obligation (`L-`)
* PINT-AE technical rule (`T-`)
* ASP contract/API requirement (`A-`)
* Recommended engineering control (`E-`)

### Source register

| # | Source | Version / date | Used for | Limitations |
| --- | --- | --- | --- | --- |
| S1 | MoF eInvoicing page — mof.gov.ae/en/about-us/initiatives/einvoicing/ | "last updated 02/10/2026" | 5-corner model, document links | Timeline is an image |
| S2 | MoF ASP register — …/einvoicing-accredited-service-providers-asps/ | modified 2026-10-02 | 60 accredited, 6 pre-approved | Changes frequently |
| S3 | Ministerial Decision 243/2025 (Electronic Invoicing System), MoF PDF | issued 29-09-2025 | Arts 3–6, 11, 12 (scope, obligations, storage, failure notice) | Gazette date not in PDF |
| S4 | Ministerial Decision 244/2025 (Implementation), MoF PDF | 29-09-2025 | Arts 1, 3–5 (revenue definition, phases, B2C deferral) | as S3 |
| S5 | Ministerial Resolution 66/2026, MoF PDF | announced 10-05-2026 | Art 1: ≥ AED 50M ASP deadline moved to 30-10-2026 | Effective "day after publication"; Gazette date unverified |
| S6 | Cabinet Decision 106/2025 (e-invoicing penalties), MoF PDF | PDF dated 8-12-2025 | Penalty table | Effective date not in PDF |
| S7 | UAE Electronic Invoicing Guidelines | v1.1, 01-06-2026 | §§5–12, 15, App. 4–5 | Guidance; its §8.3 timeline predates MD 66/2026 |
| S8 | UAE Electronic Invoice Mandatory Fields | v1.0, 23-02-2026 | 51 tax-invoice / 49 commercial-invoice fields | — |
| S9 | MoF eInvoicing FAQ | undated | Scope (B2B/B2G), 7-year retention statement, no QR | Non-binding |
| S10 | Federal Decree-Law 8/2017 (VAT), consolidated | through Decree-Law 16/2024 | Art 45(8), 55(1)(c), 65, 69 | Unofficial translation; excludes Decree-Law 16/2025 |
| S11 | Cabinet Decision 52/2017 (VAT ER), consolidated | through CD 100/2025 | Art 29 (margin), 36 (investment metals), 59, 60 | Unofficial |
| S12 | Cabinet Decision 127/2024 (reverse charge, precious metals and stones) | effective 26-02-2025 (primary) | Art 2 (scope, declarations) | Secondary sources say 15-02-2025 |
| S13 | Cabinet Decision 74/2023 (Tax Procedures ER) | 2023 text | Art 3 retention (5 years, extensions) | CD 17/2026 amendment not retrieved |
| S14 | Federal Decree-Law 47/2022 (Corporate Tax) | v13.1.26 | Art 56 (7-year retention) | — |
| S15 | OpenPeppol PINT-AE Billing — docs.peppol.eu/poac/ae/ | **1.0.4** (released 2026-06-02, PDK 1.4.4 of 29-07-2026) | Semantic model, Schematron (`resources.zip`), code lists, rule IDs | No page ties a version to an effective date; Guidelines tell ASPs to use the latest |
| S16 | PINT-AE Self-Billing 1.0.4; UAE Tax Data Document 1.0.4 | 2026-07-29 | Type codes 389/261; corner-5 report | Self-billing checked only partially |

### Key requirements in force

* **Scope**
  * Any person conducting business in the UAE, for business transactions (MD 243 Art 3),
    regardless of VAT registration (Guidelines §6.1).
  * **B2C is deferred** until a Ministerial decision says otherwise (MD 244 Art 5(2)). Supplies
    to or from natural persons not in business (C2B) are out of scope (Guidelines §6.2).
* **Architecture**
  * Decentralised 5-corner model. An accredited ASP is compulsory (MD 243 Art 6(7)); there is no
    direct-to-FTA route.
  * No QR code, no extra signature and no clearance before issue (Guidelines §5.3; FAQ).
  * A UUID is required (BTAE-07).
* **Obligations**
  * Issue within 14 days (Art 6(4)–(5)); e-credit notes for corrections (Art 6(2)); recipients
    process received invoices (Art 6(3)); reporting through the ASP (Art 6(6)–(7)).
  * Notify the FTA within 2 business days of a system failure (Art 12); notify the ASP within
    5 business days of data changes (Art 5(3)).
* **Records**
  * 5 years under the Tax Procedures ER Art 3 vs 7 years under CT Art 56 and the MoF FAQ.
  * Storage "within the State" (MD 243 Art 11) vs guidance stressing retrievability regardless of
    server location. These conflict: flagged for the business decision B5.
* **Technical**
  * PINT-AE 1.0.4. CustomizationID `urn:peppol:pint:billing-1@ae-1`, ProfileID
    `urn:peppol:bis:billing`.
  * Type codes 380/480 (invoice) and 381/81 (credit note).
  * Categories S, Z, E, O, AE, N.
  * The S breakdown tax must equal round(taxable × 5 %, 2) within ±0.02 (aligned-ibrp-s-09).
  * Rounding happens only at the invoice total.
  * AED line amounts are mandatory (BTAE-08, BTAE-10).
  * AE lines need the buyer TRN, goods type `DL8.48.8.1`, and a GTIN (ibr-174-ae).

---

## 4. Applicability and architecture

**Entity and branches.** One legal entity:

* one `tbl_config` row with one 15-digit TRN, which matches the PINT-AE format
  `^1\d{12}03$`;
* four branches sharing that TRN;
* AED is the only currency configured; timezone Asia/Dubai.

UAE-based and in scope as a person conducting business.

**Revenue band:** UNKNOWN. MD 244 Art 1 uses gross income of the most recent accounting period.
The dev copy only covers invoices from 2025-11-25 to 2026-09-24 and is not a basis for the band.

**Transaction mix (dev copy, 1,655 invoices):**

| Customer type | Invoices | e-invoicing status |
| --- | --- | --- |
| Retail parties (type 1) | 1,591 | B2C: out of e-invoicing scope for now; VAT ER Art 59 tax invoices continue |
| Online parties (type 5, Shopify) | 24 | Presumably B2C |
| Business parties (type 2) | 40 | All without a TRN; 36 of them tax-free "Unfix" metal-account invoices. **In scope (B2B)** |

* 10 invoices went to parties that have a TRN on file.
* There are 435 purchase bills from 235 suppliers, only 3 of which have a TRN. These are the
  **inbound** e-invoices the business must process once suppliers go live.
* 7 sales returns.

**Volume in scope is small but not zero**, and every in-scope document type is affected:

* outgoing B2B invoices;
* credit notes;
* incoming supplier invoices.

**ASP:** none identified. No configuration, credentials or code reference an ASP.

**Who does what (target):**

* **App:** calculation, tax classification, identifiers, invoice-time snapshot, outbox, status
  storage, archive.
* **ASP:** PINT-AE conversion and validation (if its contract says so), Peppol exchange (AS4),
  FTA corner-5 reporting.
* **Today the app performs only calculation, and stores none of the rest.**

**Outbound document trace (current):**

```text
Filament CreateInvoice ──► InvoiceMath::recompute (server-side) ──► InvoiceSaver::create
Classic /createinvoice ──► (no validation, browser totals) ───────► direct inserts
      │  tbl_invoice (id from tbl_invoice_number.branch_N) + tbl_invoice_details
      │  + stock (tbl_item_barcode / tbl_item_nonbarcode) + tbl_fix_metal (hedge) + tbl_transaction_currency (payments)
      │  + tbl_invoice_audit 'Added'
      ▼
Print /admin/print/invoice/{id} (reads tbl_party live; prefix MSF/MSU from invoicetype; audit 'Printed')
      ▼
Edit (InvoiceSaver::update / Editinvoice*Controller: full rewrite, audit 'Edited')
Delete (LegacyDeleter::deleteInvoice / ajaxdelete type 9: hard delete, audit 'Deleted')
Return (SalesReturnWriter: new document, no link to the invoice, printed as "Tax Invoice")
      ▼
VAT report (VatReport sums stored vat from tbl_invoice, tbl_sales_return, tbl_bill, tbl_purchase_return, …)
Backup (BackupService: full INSERT dump e-mailed; single storage/app/backup.sql)
      ✗ no export · ✗ no transmission · ✗ no confirmation · ✗ no structured archive
```

**Inbound trace (current):** the supplier's paper or PDF invoice is keyed manually through Enter
Bill (`BillForm` → `BillWriter`) into `tbl_bill` and `tbl_bill_details`:

* `billrefnumber` (the supplier's invoice number) is optional and empty on 343 of 435 bills;
* there is no duplicate check;
* there is no supplier e-invoice intake, so there is no reconciliation.

---

## 5. Findings

Every FAIL below lists the location, expected behaviour, observed behaviour, consequence and fix.
Plan item IDs (E1…E14) refer to the implementation plan.

### P0 — blockers

**1. No ASP integration (L-02, L-04, L-06, T-01, E-08–E-11) — FAIL**

* **Where:** absent. No ASP, XML, UBL or Peppol code in `app/`, `config/`, `routes/` or
  `composer.lock`. `QUEUE_CONNECTION=sync`. `routes/console.php` schedules only backup and
  Shopify.
* **Expected:** every in-scope document is sent through the ASP. Distinct statuses are tracked
  (local issue, ASP receipt, validation, delivery, FTA reporting). There is a durable outbox with
  idempotency, retries, dead-letter and reconciliation, and supplier e-invoices are received.
* **Observed:** none of these exist (T14: no status, UUID or submission fields).
* **Consequence:** the business cannot meet MD 243 Art 6 from the app.
* **Fix:** E5 and E6, after the ASP choice (B2).

**2. Issued invoices can be altered and deleted (E-01, E-02, L-03) — FAIL**

* **Where:**
  * `app/Filament/Resources/Invoices/Support/InvoiceSaver.php:131-201` (update rewrites the
    header and all lines);
  * classic `EditinvoiceController::store` (lines 145-148 also store browser totals);
  * `app/Services/Deletion/LegacyDeleter.php:69-80` (`deleteInvoice` deletes `tbl_invoice`,
    its details, payments and fixings);
  * `AjaxController::ajaxdelete` type 9;
  * the `InvoicesTable` delete action.
* **Expected:** after issue, the document is immutable. Corrections and cancellations happen only
  through linked e-credit notes. Drafts may change.
* **Observed (T10):** invoice 100001 was re-addressed from party 53 to party 54, re-priced from
  1,050.00 to 10.50, and changed from Fix to Unfix (printed prefix MSF→MSU) under the same
  number.
* **Observed (T11):** the delete removed the header and lines. Only a JSON snapshot remains in
  `tbl_invoice_audit`.
* **Consequence:** documents already transmitted to a buyer and the FTA would diverge from the
  app. VAT records can be rewritten.
* **Fix:** E1.

**3. No VAT category, reverse-charge or zero-rate model (T-12, L-11, L-12, T-04, T-05) — FAIL**

* **Where:**
  * `InvoiceForm` `invoicetax` options `[1 => 'Tax', 2 => 'Tax-Free']`;
  * `InvoiceMath::lineVatRate` (`InvoiceMath.php:138-145`) zeroes VAT for tax-free invoices or
    items with `taxable = 2` (karat presets 24-995, 24-999 and 24-9999 in `ItemForm`);
  * `InvoiceMath::wholesaleAmounts` (`InvoiceMath.php:219-228`) computes VAT = making × 5% while
    the subtotal includes the metal value.
* **Expected:**
  * every line carries a category (S/Z/E/O/AE/N), with reasons where required;
  * AE lines carry buyer TRN, goods type `DL8.48.8.1` and evidence of the recipient declarations
    required by CD 127/2024 Art 2(3)–(4);
  * an invoice type code (380/480) and the 8 transaction-type flags.
* **Observed:**
  * 336 dev invoices are "Tax-Free" with no reason;
  * 603 invoice lines use non-taxable items;
  * wholesale metal value is uncategorised (T05 evidence: AED invoice subtotal 3,361.56, of which
    2,361.56 is metal value with no category);
  * nothing stores type codes or flags (T14).
* **Consequence:** no e-invoice can be built, and the VAT treatment cannot be evidenced per line.
* **Fix:** B4 (tax adviser) then E2.
* **Note:** PINT-AE requires a **GTIN on every AE line** (ibr-174-ae). Jewellery rarely has one,
  so raise this with the ASP and MoF early.

**4. Seller and buyer master data incomplete (T-07, T-08, L-14, L-16) — FAIL**

* **Where:** `tbl_party` has one free-text `address` and a `trn` varchar(15), with no city,
  emirate, country, legal registration or endpoint. `tbl_config` has
  `company_name varchar(50)` and `trn`. `tbl_branch.address` is free text.
* **Validation gaps:**
  * `PartyForm` checks only that the TRN is digits, and disables it for Retail;
  * classic `ModaladdpartyController` stores raw input;
  * `GeneralSettings` lets a 255-character company name and TRN go into 50- and 15-character
    columns with no format check.
* **Expected:** fields F10–F29 of the mapping, and 0235 + TIN endpoints (or the predefined
  9900000098 / 9900000099 values).
* **Observed:** dev copy — address 0 of 1,317 parties; TRN 12 of 1,317, all format-valid; 0 of the
  40 invoiced Business parties has a TRN. T09: a tax-free invoice to a Business party with no
  TRN, no address and no reason was accepted.
* **Consequence:** B2B e-invoices would be rejected (ibr-144-ae, ibr-150-ae and others), or
  cannot be addressed at all.
* **Fix:** E3 plus data collection B6.

**5. Credit notes are not credit notes (L-03, T-13, E-19) — FAIL**

* **Where:** `tbl_sales_return` has only a free-text `salesreturnrefnumber`. `SalesReturnForm`
  picks lines from items, not from the original invoice. `Print/InvoiceController::show` renders
  `?type=2` with `print/invoice.blade.php` (headings at lines 137 and 148 say "Tax Invoice").
* **Expected:** type 381/81, preceding invoice reference(s) (IBT-025/026, ibr-055-ae), a
  mandatory reason (BTAE-03), credits no larger than the original, and a "Tax Credit Note"
  presentation (VAT ER Art 60).
* **Observed (T13):** no invoice-link column; the print says "Tax Invoice"; the number is
  `MSR-<id>`.
* **Consequence:** returns cannot be reported as credit notes.
* **Fix:** E4. Buy-backs from consumers are C2B and out of scope.

**6. Classic-UI invoice write paths bypass all server checks (E-04, E-05, E-18, T-11) — FAIL**

* **Where:** `app/Http/Controllers/Pages/CreateinvoiceController.php`:
  * line 57 checks `?branch=`;
  * lines 66-77 take the number from that branch's counter;
  * lines 91, 150 and 189 write to `createinvoicebranch` from the request body;
  * line 171 increments that branch's counter;
  * lines 129-150 store `subtotalamountshow`, `vatamountshow` and `totalamountshow` as sent;
  * lines 152-157 and 269-271 swallow the `QueryException` and `return back()`.
* **Same pattern:** `Createinvoice1/2Controller`, `CreateinvoicewholesaleController`, and
  `Editinvoice*Controller` (totals).
* **Expected:** the server recomputes or rejects totals; the branch written is the branch
  authorised; failures are reported to the user.
* **Observed (T08):** a taxed invoice with a taxable 1,000.00 line was stored with VAT 0.00 and
  total 999.99.
* **Observed (T07):** a branch-2 salesman created invoice 10001 inside branch 4. The branch-4
  counter advanced to 100002, while the branch-2 counter stayed at 10001, so the next branch-2
  invoice collides.
* **Observed (T16):** leaving the optional Reference empty silently drops the invoice. Laravel's
  `ConvertEmptyStringsToNull` sends NULL into a NOT NULL column, the insert fails, and the error
  is swallowed.
* **Consequence:** wrong VAT can be recorded, invoices can be lost without notice, and numbering
  can break.
* **Fix:** E7. Retire these pages or route them through `InvoiceMath::recompute` +
  `InvoiceSaver`.

**7. Invoice numbering (T-02, E-06) — PARTIAL**

* **Uniqueness holds.** `tbl_invoice.id` is the primary key. T06 PASS: a collision during the race
  window raised `DuplicateInvoiceNumberException` and left no partial rows.
* **Weaknesses:**
  * `InvoiceSaver::nextNumber` (`InvoiceSaver.php:42-52`) reads the counter without a lock,
    outside the transaction. `BillWriter.php:118` uses `lockForUpdate()`, so concurrent users get
    an error instead of the next number.
  * The printed number (`MSF-`/`MSU-<id>`) is recomputed from the editable `invoicetype`
    (`Print/InvoiceController.php:62`).
  * The fresh-install migration seeds all four branch counters at 1 (T15), so branches collide.
    The dev data uses hand-set ranges 1001 / 10001 / 50000 / 100001; branch 2 runs into branch
    3's range at 50000.
* **Fix:** E8 and E1.

**8. No invoice-time snapshot (E-03) — FAIL**

* **Where:** `tbl_invoice` stores only the party id. `Print/InvoiceController.php:52` reads
  `tbl_party` live. The audit snapshot keeps only `party_name`.
* **Observed (T12):** after a party was renamed and its TRN changed, the reprint showed the new
  values.
* **Expected:** the seller and buyer as they were at issue are preserved and reused for
  reprints and resubmissions.
* **Fix:** E3.

**9. Onboarding (L-01, L-08, A-01–A-08) — NOT VERIFIED**

* No evidence of ASP selection, an EmaraTax e-invoicing onboarding, a participant ID or the
  revenue band.
* None of these can be determined from the repository.
* **Fix:** B1–B3.

### P1 — required before go-live

**10. Category VAT rounding (T-10, T-17) — FAIL against PINT-AE aligned-ibrp-s-09.**
`InvoiceMath::totals` sums per-line rounded VAT.

* T01: ten lines of 10.10 give 5.10 instead of round(101.00 × 5%) = 5.05, a gap of 0.05, beyond
  ±0.02.
* T04: 60 of 20,000 random invoices fell outside the tolerance, all with six or more lines.
* Real dev data: 0 of 925 taxed invoices outside the tolerance (121 non-zero gaps, largest exactly
  0.02). 38 dev invoices have five or more lines.
* Fix: E10. Compute per category and allocate the rounding to lines.

**11. Foreign currency (T-14) — PARTIAL, latent.** Only AED is configured. However,
`InvoiceMath::wholesaleAmounts` divides the subtotal by the exchange rate but not the VAT.

* T05: a USD invoice gets VAT 50.00 (the AED figure) instead of 13.61.
* AED line and total amounts (BTAE-08/10, IBT-111, BTAE-20) are not stored.
* Fix: E10.

**12. Payment due date and means (T-06) — FAIL.** `invoiceterm` is a hidden field fixed at 1 on
every invoice form; there is no due date; payment methods (including "Zelle") have no UNCL4461
mapping; bank accounts have no IBAN. Fix: E11.

**13. Monitoring and incidents (L-05, L-07, E-13) — FAIL.** Nothing detects failed or aged
submissions, and no runbook exists for the 2-business-day FTA notice. The penalty is AED 1,000 per
day. Fix: E12.

**14. Records, retention, backups (L-09, E-15) — PARTIAL.**

* Invoices persist in MySQL with no purge, but see findings 2 and 8.
* There is no structured e-invoice archive.
* `BackupService` overwrites a single `storage/app/backup.sql` and e-mails an unencrypted full
  dump. That dump includes KYC columns: passport/ID number, birth date and nationality.
* The hosting location (Hostinger per `DEPLOYMENT.md`) is not stated, and the retention period
  is not decided (5 vs 7 years).
* Fix: B5 + E9.

**15. Test infrastructure (E-17) — FAIL.** `phpunit.xml` forces in-memory SQLite, which cannot
load the MySQL schema; the repo has only the example tests. Fix: E13.

### P2 — improvements

**16. Money stored as DOUBLE, VAT rate as FLOAT (E-07) — PARTIAL.** No drift was observed:

* T02: line VAT matched exact decimal half-up rounding for all 100,000 values from 0.01 to
  1,000.00.
* T03: 0 drift across 5,000 random invoices.

Still, binary floating point should be replaced with DECIMAL when the schema is touched. Fix: E10.

**17. Permissions for new actions (issue, credit note, resubmit) and optional maker-checker.**
Fix: E14.

### Passing controls

* **Audit trail (E-12) — PASS.** `InvoiceAuditService` records Added, Edited, Deleted and Printed
  with before/after snapshots, from both UIs, the deleter and the print route (T10, T11). It is
  not a substitute for immutability.
* **Dev data integrity.** Header and line totals agree on every dev invoice: 0 mismatches for
  subtotal, VAT and total.
* **TRN format.** Every TRN present (config and 12 parties) matches the PINT-AE TRN format.
* **Tenant isolation (E-16) — NOT APPLICABLE.** Single legal entity and single database. Branch
  isolation is covered under finding 6.

---

## 6. Verification performed

Command:

```text
DB_DATABASE=ej_einv_audit_tmp vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php audits/uae-einvoicing-2026-10-03/tests/EinvoicingAuditTest.php
```

The disposable schema is created with `CREATE DATABASE ej_einv_audit_tmp` and
`DB_DATABASE=ej_einv_audit_tmp php artisan migrate --force`, and dropped after the run. Each test
runs inside a rolled-back transaction with synthetic fixtures: fake TRN `100000000000003`, two
synthetic parties, and two items (22K, 9999 bar).

Final run: **16 tests, 3 passed, 13 failed.** Each test asserts the required behaviour, so a
failure is a confirmed gap. Raw values are in `tests/evidence.jsonl`.

| Test | Fixture → expected | Actual | Status |
| --- | --- | --- | --- |
| T01 | 10 lines × 10.10, S 5% → document VAT within ±0.02 of round(101.00×5%)=5.05 (aligned-ibrp-s-09) | 5.10 (gap 0.05) | FAIL |
| T02 | Every subtotal 0.01–1,000.00 → line VAT = exact decimal half-up | 0 mismatches / 100,000 | PASS |
| T03 | 5,000 random invoices, 1–12 lines → totals equal exact decimal sums | 0 drift | PASS |
| T04 | 20,000 random invoices, mixed net / tax-inclusive entry → all within ±0.02 | 60 outside (all ≥ 6 lines); 3,037 of 129,714 lines have VAT ≠ round(net×5%) | FAIL |
| T05 | Wholesale USD invoice (making 1,000, rate 3.6725) → VAT 13.61 in USD | VAT 50.00 | FAIL (latent; AED only today) |
| T06 | Number taken during the race window → duplicate rejected, no partial rows, counter unchanged | Exception raised; 0 detail rows; counter 100001 | PASS |
| T07 | Branch-2 salesman posts `?branch=2` with `createinvoicebranch=4` → stays in branch 2 | Invoice 10001 stored in branch 4; branch-4 counter → 100002; branch-2 counter unchanged | FAIL |
| T08 | Classic POST: taxable 1,000.00 line, VAT sent as 0, total 999.99 → recompute or reject | Stored VAT 0, total 999.99 | FAIL |
| T09 | Tax-free invoice to a Business party with no TRN / address / reason → rejected | Accepted | FAIL |
| T10 | Edit an issued invoice's party and amounts → refused | Party 53→54, total 1,050→10.50, Fix→Unfix | FAIL |
| T11 | Delete an issued invoice → row retained or cancelled by credit note | Row and lines deleted; audit snapshot kept | FAIL |
| T12 | Rename the party and change its TRN after issue → reprint unchanged | Reprint shows new name and TRN | FAIL |
| T13 | Sales return → linked to an invoice, printed as a credit note | No link column; prints "Tax Invoice", `MSR-<id>` | FAIL |
| T14 | Schema has status, UUID, category, reason, unit-code fields | None; money columns DOUBLE | FAIL |
| T15 | Fresh-install counters → distinct per branch; seller TRN set | All four = 1; TRN '' | FAIL |
| T16 | Classic POST with empty optional Reference → saved or error shown | Not saved, no error | FAIL |

**Read-only dev-data checks** (`tests/data-checks/`):

* the profile figures used above (counts and ratios only);
* the s-09 tolerance applied to 925 real taxed invoices: 0 outside.

**Blocked or not applicable:**

* ASP contract tests, duplicate send, timeout after remote acceptance, callback
  authenticity/replay, out-of-order events, inbound duplicates, queue outage recovery: **blocked**,
  because no ASP adapter exists to test.
* Cross-tenant tests: **not applicable** (single entity).
* Advances, self-billing, summary invoices: **not applicable**, because the app has no such flows
  for business customers. Layaway deposits are B2C; see the adviser question.

---

## 7. What remains unknown

* The revenue band, and so the phase and deadline.
* Whether an ASP is selected, and its input contract, status model and XML responsibility.
* EmaraTax onboarding status and the participant ID.
* Tax treatment of each business flow (see §8).
* The production hosting location; the retention period decision.
* MoF and ASP position on the GTIN requirement for AE lines (ibr-174-ae).
* Whether the reporting timeline under MD 243 Art 6(6) has been prescribed: no instrument was found.
* Gazette and effective dates of MD 243, MD 244, MD 66/2026 and CD 106/2025: not stated in the PDFs.

## 8. Minimum questions to answer

1. **Finance:** what was gross income for the most recent accounting period? Is it ≥ AED 50M?
2. **Business:** has an accredited ASP been chosen or contracted? Can we get its sandbox and API
   docs, and does it generate PINT-AE XML from a JSON/CSV input?
3. **Tax adviser:**
   * the VAT treatment and document type for sales to business customers without a TRN, including
     the 36 tax-free "Unfix" invoices;
   * whether wholesale metal vs making is AE, Z or S;
   * whether investment bullion sold to registrants is Z or AE;
   * how reverse-charge purchases are recorded.
4. **Tax adviser:** is the profit-margin scheme used for second-hand jewellery? Are there exports,
   designated-zone or B2B e-commerce sales?
5. **Business:** where is production hosted? Is a 7-year retention acceptable as the policy?
6. **ASP / MoF:** how should AE jewellery lines satisfy the GTIN rule?
