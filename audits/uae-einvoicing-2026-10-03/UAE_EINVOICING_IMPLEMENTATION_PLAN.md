# UAE e-invoicing — implementation plan

Companion to `UAE_EINVOICING_AUDIT.md` (audit date 2026-10-03, baseline commit `1eff3f4` plus the
uncommitted working tree at audit start). Requirement IDs (`L-`, `T-`, `A-`, `E-`) refer to
`UAE_EINVOICING_REQUIREMENTS.csv`; field IDs refer to `UAE_EINVOICING_FIELD_MAPPING.csv`.

Priorities: **P0** blocks e-invoicing go-live · **P1** required before the relevant go-live ·
**P2** improvement. Nothing here has been implemented.

---

## 0. Decisions that gate the engineering work

These come first because they change what gets built. Owners are business / tax adviser, not
engineering.

| # | Decision / action | Owner | Why it gates engineering | Blocks |
| --- | --- | --- | --- | --- |
| B1 | Confirm gross income for the most recent accounting period (MD 244 Art 1) and therefore the phase. **≥ AED 50M → appoint an ASP by 30-10-2026, go live 1-1-2027; < AED 50M → appoint by 31-3-2027, go live 1-7-2027.** | Business (finance) | Sets the critical path. The ≥ 50M deadline is 27 days after this audit. | everything |
| B2 | Select an accredited ASP (60 accredited on the MoF list, modified 2026-10-02) and get its sandbox, API documentation and input contract (JSON, CSV or UBL; who builds the PINT-AE XML; status and callback model; inbound delivery). | Business + engineering | Decides the adapter in E5 and whether the app has to produce PINT-AE XML or only a provider-specific payload. | E5, E6, E7 |
| B3 | Onboard on EmaraTax (E-INVOICING tile → ASP) and obtain the Peppol participant ID (0235 + TIN, where TIN = first 10 digits of the TRN). | Business | Needed for sandbox and live exchange. | E5 |
| B4 | Tax adviser classification of every document flow the app produces. List in §4. | Tax adviser | Defines the VAT category, transaction-type flags and goods-type values that E2 must store. | E2, E3 |
| B5 | Decide where e-invoice records are stored and for how long. Sources conflict: retention is 5 years under the Tax Procedures ER vs 7 years under CT Art 56 / MoF FAQ; MD 243 Art 11 says storage "within the State" while the Guidelines focus on retrievability. Recommendation: keep 7 years and confirm the hosting location. | Business + adviser | Sets the archive design (E9) and hosting choice (the current docs target Hostinger shared hosting). | E9 |
| B6 | Master-data clean-up: collect TRN, legal registration (trade licence) ID and type, address, city and emirate for every business customer and supplier. The dev copy has 0 of 1,317 parties with an address and 12 with a TRN. | Business (operations) | B2B e-invoices cannot be issued without buyer data (fields F21–F29). | go-live |

---

## 1. Ordered engineering work

Effort is in **engineer-weeks for one developer who knows this codebase**. Assumptions: the
Filament path (`InvoiceSaver` / `InvoiceMath`) becomes the only write path for invoices; the
selected ASP accepts a JSON or UBL payload over REST and generates or validates the PINT-AE XML;
no multi-entity support is needed (one TRN today). Ranges widen if the ASP requires the app to
produce full PINT-AE UBL itself (+2–4 weeks) or if the tax adviser's answers in B4 add scenarios.
These are not dates.

### E1 — Issued-document lifecycle and immutability (P0, 2–3 wk)

* **Requirements:** E-01, E-02, E-19, L-03, L-09.
* **Change:**
  * Add `status` (draft / issued / cancelled-by-credit-note), `issued_at`, `issued_by`, `uuid`
    (BTAE-07) and `invoice_number` (the immutable printed number, e.g. `MSF-10002`) to
    `tbl_invoice`.
  * "Issue" becomes an explicit action. After issue, header and lines are read-only in every
    entry point:
    * `InvoiceSaver::update`
    * `EditInvoice`
    * classic `Editinvoice*Controller`
    * `AjaxController::ajaxupdateinvoicememo`
    * `ViewInvoice` memo action
  * Delete is allowed only for drafts: `LegacyDeleter::deleteInvoice`, `AjaxController::ajaxdelete`
    type 9, `InvoicesTable` delete action. Issued invoices are corrected only by a credit note
    (E4).
  * The printed number is taken from `invoice_number`, not recomputed from the mutable
    `invoicetype` (Print\InvoiceController / Pages\InvoiceController).
* **Dependencies:** none. Do this first; it also helps VAT records independently of e-invoicing.
* **Acceptance:**
  * Editing or deleting an issued invoice is refused through every UI and endpoint.
  * Drafts behave as today.
  * The audit log records Issued.
* **Verification:** turn audit tests T10 and T11 into permanent tests and make them pass. Add
  tests for each entry point: Filament edit, classic edit (×3), ajax delete, ajax memo, Filament
  delete.

### E2 — Tax classification on every line (P0, 2–3 wk, after B4)

* **Requirements:** L-11, L-12, L-13, T-04, T-05, T-10, T-12, T-15, T-16.
* **Change:**
  * Per-line `vat_category` (S / Z / E / O / AE / N), `exemption_reason_code` and `_text`,
    `item_type` (G / S / B) and `rc_goods_type` (BTAE-09).
  * Invoice-level `invoice_type_code`, transaction-type flags (BTAE-02, 8 positions) and
    tax-invoice vs commercial-invoice indicator.
  * Defaults come from rules the tax adviser signs off, for example:
    * karat ≥ 99% investment metal → Z;
    * standard jewellery → S;
    * a registered buyer with a valid CD 127/2024 declaration, buying for resale or manufacture
      → AE for the precious-metal portion.
  * The user can override with a reason.
  * Replace the single "Tax / Tax-Free" switch (`invoicetax`) with this model. Keep `invoicetax`
    for legacy reports.
  * **Wholesale lines:** today VAT is charged on making only (`InvoiceMath::wholesaleAmounts`) and
    the metal value carries no category. Split each line into category portions, or into separate
    lines (metal = AE or Z, making = S), as B4 decides.
  * **PINT-AE v1.0.4 constraints to design for:**
    * AE lines need the buyer TRN (ibr-103-ae), goods type `DL8.48.8.1` "Gold and Diamonds"
      (ibr-166-ae), and a **GTIN** standard item ID with scheme 0160 (ibr-174-ae). Jewellery
      rarely has GTINs, so raise this with the ASP and MoF before relying on AE e-invoices.
    * Sending item type G (BTAE-13) makes an HS code mandatory (ibr-188-ae). Add an HS code per
      item (`tbl_item`), or leave the item type out.
    * N (margin scheme) needs flag position 3, and every category on the invoice must then be N
      (ibr-116-ae).
    * 380/381 invoices cannot contain only E/O lines (ibr-151-ae); 480/81 allow only E, O and Z
      (ibr-122-ae).
* **Dependencies:** B4.
* **Acceptance:**
  * Every issued line has a category; Z/E/O lines carry a reason; AE lines carry a goods type and
    a stored buyer declaration.
  * The VAT report (`VatReport`, `VatReportDetail`) reconciles by category.
* **Verification:**
  * Unit tests per category rule.
  * A golden-file test that issues one invoice per scenario (S, Z bullion, AE gold to a
    registrant, mixed, wholesale) and compares the produced payload with fixtures the tax adviser
    has reviewed.

### E3 — Seller and buyer master data, validation and snapshots (P0, 1.5–2 wk)

* **Requirements:** T-07, T-08, E-03, L-14, L-16.
* **Change:**
  * **Seller** (`tbl_config` / `tbl_branch`):
    * legal name (the current `company_name` is varchar(50));
    * TRN and derived TIN;
    * legal registration ID, type (TL/EID/PAS/CD) and issuing authority;
    * address line, city, emirate subdivision code (AUH, DXB, SHJ, UAQ, FUJ, AJM, RAK —
      ibr-128-ae), country `AE`;
    * Peppol endpoint (0235 + TIN).
  * **Buyer** (`tbl_party`):
    * business vs consumer (reuse `type`, but make "Business" drive the rules);
    * TRN (15 digits) and TIN;
    * legal registration ID and type;
    * structured address and emirate;
    * country;
    * endpoint and onboarding status — use 0235:9900000098 when the buyer is not yet on the
      network, 0235:9900000099 for exports;
    * reverse-charge declaration (file + date + expiry).
  * Conditional server-side validation in `PartyForm`, `ModaladdpartyController` /
    `ModaleditpartyController` and at issue time.
  * At issue, store an immutable JSON snapshot of seller and buyer and of the full canonical
    invoice payload (plus a content hash) on the invoice. Prints and resubmissions read the
    snapshot.
* **Dependencies:** E1 (an issue action exists), B6 (data).
* **Acceptance:**
  * A B2B invoice cannot be issued without the mandatory fields F10–F29.
  * Changing a party after issue does not change the issued document or its reprint (T12).
* **Verification:** T09 and T12 become permanent passing tests; validation tests for each
  conditional rule.

### E4 — Credit notes linked to the original invoice (P0, 1.5–2 wk)

* **Requirements:** L-03, T-13, E-19.
* **Change:**
  * A credit-note document: either extend `tbl_sales_return` with `type_code` 381,
    `preceding_invoice_id` / `number` / `date` (IBT-025/026, many allowed), `reason_code`
    (BTAE-03, mandatory; codes DL8.61.1.A–E or VD) and `reason_text`, or add a new table.
  * Amounts carry the same sign as the original invoice; PINT-AE does not allow negative
    invoices.
  * Partial and full credits; the total credited cannot exceed the invoice (per line and
    category).
  * Own numbering series, the same lifecycle as E1, and the "Tax Credit Note" print heading
    (today the sales-return print reuses `print/invoice.blade.php` with the heading "Tax
    Invoice").
  * Buy-backs from consumers (C2B) stay out of scope and should not produce an e-credit note.
* **Dependencies:** E1, E2.
* **Acceptance:** every credit note for an e-invoiced sale references its original invoice(s) and
  carries a reason.
* **Verification:** T13 becomes a permanent test; full/partial/over-credit tests.

### E5 — ASP adapter, durable outbox, status tracking (P0, 3–5 wk, after B2)

* **Requirements:** L-02, L-06, T-01, T-03, A-01…A-08, E-08, E-09, E-10.
* **Change:**
  * An `EInvoiceProvider` interface with one implementation for the chosen ASP.
  * Credentials in `.env` → `config/einvoicing.php`, never in code, with separate sandbox and
    production base URLs and keys.
  * A `tbl_einvoice_submission` outbox row written in the **same DB transaction** that issues the
    document. Key it by the document UUID (idempotency key).
  * A queued job sends it. Hosting is shared, so use the database queue driven by the existing
    cron `schedule:run` with `queue:work --stop-when-empty`; `QUEUE_CONNECTION=sync` today must
    change.
  * A status machine with separate states, each with timestamp and raw provider payload:
    * `pending → sent → accepted_by_asp | rejected (validation errors stored) → delivered_to_buyer → reported_to_fta`.
  * Timeouts:
    * **Remote acceptance followed by a local timeout** is resolved by querying the ASP by UUID
      or document number before any resend; never create a second document.
    * Retries with exponential backoff for recoverable errors only.
    * A dead-letter state after N attempts.
    * A manual "reprocess" action (permission `einvoice.resubmit`).
    * A reconciliation job that polls ASP status for anything not yet final.
  * Callbacks, if the ASP uses them: verify signature or HMAC (pattern already used for Shopify
    in `WebhookController`), reject replays (store event IDs and timestamps), and treat
    out-of-order events as monotonic status updates.
* **Dependencies:** B2, B3, E1–E4.
* **Acceptance:**
  * No issued in-scope document can exist without a submission row.
  * Duplicate sends and timeout-after-accept create no duplicate at the ASP.
  * Every non-final submission is visible in a Filament list.
* **Verification:**
  * Contract tests against recorded ASP fixtures (mocked HTTP) for success, validation reject,
    5xx, timeout-after-accept, and duplicate callback or replay.
  * Then **sandbox** runs with ASP evidence (message IDs, validation reports).
  * A mock pass is not provider acceptance.

### E6 — Inbound supplier e-invoices (P0 for go-live as a recipient, 2–3 wk)

* **Requirements:** L-04, E-11.
* **Change:**
  * Receive (via callback or poll) the supplier invoices and credit notes the ASP delivers.
  * Store the raw XML plus parsed fields and the ASP status.
  * Duplicate detection on supplier TIN + document number + type.
  * Map to a **draft** bill (`tbl_bill`) or purchase return, which a user then completes with
    items, barcodes and stock, as today's Enter Bill flow does.
  * Keep a link from the bill to the e-invoice.
  * Reverse-charge purchases (AE) post the self-accounted VAT per the adviser's answer.
* **Dependencies:** B2, E5.
* **Acceptance:** every received e-invoice is either linked to a bill or listed as pending; the
  same document is never booked twice.
* **Verification:** fixture-based import tests (S, Z, AE, credit note, duplicate).

### E7 — Remove or route the classic-UI invoice write paths (P0, 1–1.5 wk)

* **Requirements:** E-04, E-05, E-18.
* **Change:**
  * The classic controllers have two kinds of defect:
    * **Trust and branch defects** — `CreateinvoiceController`, `Createinvoice1/2Controller`,
      `CreateinvoicewholesaleController`, `Editinvoice*Controller`:
      * they store browser-computed VAT and totals (T08);
      * a branch user can write into another branch through the `createinvoicebranch` body
        field, and the counters go out of step (T07).
    * **Silent save failure** — confirmed on the classic `/createinvoice` controller by T16:
      * an empty optional Reference makes the save fail silently, because
        `ConvertEmptyStringsToNull` turns it into NULL, the NOT NULL insert fails, and the
        controller catches the error and redirects back with no message;
      * `Createinvoice1/2Controller` and `CreateinvoicewholesaleController` use the same insert
        and catch pattern and are likely affected, but were not executed.
  * Either redirect these pages to the Filament create/edit pages, or make them call
    `InvoiceMath::recompute` + `InvoiceSaver` with the branch taken from the authorised query
    value.
* **Dependencies:** none (can run in parallel with E1).
* **Acceptance:** T07, T08 and T16 pass; no write path stores totals the server did not compute.
* **Verification:** HTTP tests for every classic POST route that writes `tbl_invoice`.

### E8 — Numbering (P0, 0.5–1 wk)

* **Requirements:** T-02, E-06.
* **Change:**
  * Allocate numbers inside the issuing transaction with `lockForUpdate()`, as `BillWriter`
    already does.
  * Guard each branch range: refuse, with a clear error, when a branch counter would enter the
    next branch's range. Dev data: branch 2 reaches branch 3's range at 50000.
  * Make the fresh-install seed give distinct ranges (the migration seeds all four counters at 1;
    T15).
  * Store the printed number (E1).
  * Credit notes get their own series.
* **Acceptance:** concurrent issue never returns an error to the user for a race; numbers are
  unique per TRN and immutable.
* **Verification:** T06 and T15 permanent; a two-connection concurrency test.

### E9 — Records, archive, retention (P1, 1–1.5 wk)

* **Requirements:** L-09, E-15.
* **Change:**
  * Keep issued documents, their snapshot, the e-invoice XML returned or produced by the ASP, and
    every status event, for the period chosen in B5 (recommend ≥ 7 years). Block purging.
  * Export by period for FTA requests.
  * Encrypt backups. Today `BackupService` e-mails an unencrypted full SQL dump, including KYC
    fields such as passport numbers and birth dates, and overwrites a single
    `storage/app/backup.sql`.
  * Record a restore test.
  * Plan for ASP replacement: archived XML must stay readable without the ASP.
* **Acceptance:** any issued document from N years ago can be retrieved with its XML and status
  trail; a restore test is documented.

### E10 — Monetary precision and currency (P1, 1–1.5 wk)

* **Requirements:** E-07, T-11, T-14.
* **Change:**
  * Move money columns of the e-invoiced documents from `double` to `DECIMAL(18,2)` and the VAT
    rate from `float` to `DECIMAL(5,2)`.
  * Do calculations with bcmath or brick/math.
  * Compute the document tax total per category as round(Σ taxable × rate, 2), which is what
    PINT-AE aligned-ibrp-s-09 checks (tolerance ±0.02). Today the app sums per-line rounded VAT:
    * a 10-line invoice of 10.10 per line gives 5.10 instead of 5.05 (T01);
    * 60 of 20,000 random invoices, all with six or more lines, fell outside ±0.02 (T04);
    * no real dev invoice is outside the tolerance (0 of 925; largest gap exactly 0.02), so this
      is a P1 risk for long invoices, not a blocker.
  * Keep per-line BTAE-08 values that add up to the category total, by allocating the rounding
    difference to one line.
  * Fix wholesale VAT not converted to the invoice currency (T05).
  * Store AED line and VAT amounts (F48, F49) and the exchange-rate source (Central Bank rate per
    VAT law Art 69).
* **Acceptance:** golden-file payloads validate at the ASP sandbox with no calculation rejections.

### E11 — Payment terms, due date, payment means (P1, 0.5 wk)

* **Requirements:** T-06.
* **Change:**
  * `invoiceterm` is a hidden field fixed at 1 (Cash) on every invoice page, and no due date is
    stored.
  * Add a due date (or derive it from wholesale terms of 3 / 7 / 15 / 21 / 30 days) and map the
    payment-method rows to UNCL4461 codes.

### E12 — Monitoring, incident handling, operations (P1, 0.5–1 wk + runbook)

* **Requirements:** L-05, L-07, E-13.
* **Change:**
  * Alerts when a submission is not final after X hours, when the dead-letter count is above 0,
    and when ASP errors spike.
  * A dashboard of documents approaching the 14-day issue limit.
  * A runbook for system failure: who notifies the FTA within 2 business days, through which
    channel, and with what evidence.
* **Acceptance:** a simulated ASP outage produces an alert and a documented notification
  decision.

### E13 — Test infrastructure (P1, 0.5–1 wk, start early)

* **Requirements:** E-17.
* **Change:**
  * `phpunit.xml` forces SQLite in memory, which cannot load the legacy MySQL schema (triggers);
    the repo has only the two example tests.
  * Add a MySQL testing database (`.env.testing`) and move the audit tests from
    `audits/uae-einvoicing-2026-10-03/tests/` into `tests/Feature` once they describe intended
    behaviour.
  * CI runs them.

### E14 — Permissions and approvals (P2, 0.5 wk)

* **Change:** new permissions `invoice.issue`, `credit_note.create`, `einvoice.resubmit`,
  `einvoice.view_raw`, plus optional maker-checker for credit notes above a threshold. Wire them
  into `App\Support\Permissions` and `HasPermissions`.

---

## 2. Suggested sequence

```text
B1 ─┬─ B2 ── B3 ─────────────────────────┐
    └─ B4 (adviser) ──┐                   │
E13 (tests) ──────────┤                   │
E7 (classic paths) ───┤                   │
E1 lifecycle ── E8 numbering ── E2 tax model ── E3 master data/snapshots ── E4 credit notes
                                                     │
                                         E5 ASP adapter/outbox ── E6 inbound
                                                     │
                                         E10 precision · E11 terms · E9 archive · E12 monitoring
                                                     │
                                         ASP sandbox certification → pilot with 1–2 business customers → go-live
```

Rough total: **18–29 engineer-weeks** before sandbox certification, under the assumptions above.
That cannot meet the ≥ AED 50M go-live of 1-1-2027 with one developer starting now. If B1 puts the
business in that band, appoint the ASP on time (the legal obligation by 30-10-2026) and ask the ASP
whether its portal or upload tooling can cover the low B2B volume (about 40–50 business invoices in
10 months in the dev copy) while E1–E6 are built. That is a business and ASP question, not a code
fix.

## 3. Verification gates

1. **Local:** all permanent tests pass on MySQL. Golden-file payloads for every scenario in §4 are
   reviewed by the tax adviser.
2. **Contract:** mocked-HTTP tests of the adapter cover every failure mode in E5.
3. **ASP sandbox:** each scenario is accepted, with ASP message IDs and validation reports
   archived as evidence. Rejections are fixed until clean. Inbound fixtures are received from the
   sandbox.
4. **Pilot:** live with one or two consenting business customers. Reconcile the ASP status of
   every document with the app daily for two weeks.
5. **Go-live readiness review:** onboarding done (EmaraTax / ASP), runbook signed off,
   archive/retention confirmed, monitoring tested.

## 4. Questions for the tax adviser (B4)

1. **Retail:** confirm retail sales to individuals are B2C and therefore outside e-invoicing until
   the Minister decides otherwise (MD 244 Art 5(2)), while Art 59 tax invoices continue. Online
   (Shopify) sales are presumably the same.
2. **Business customers without a TRN:** the dev copy has 40 invoices to "Business" parties, none
   with a TRN on file, 36 of them tax-free "Unfix" (metal-account) invoices. Which VAT treatment
   applies (CD 127/2024 reverse charge needs a registered recipient and written declarations), and
   is each an e-invoice (tax invoice vs commercial invoice)?
3. **Unfix invoices:** when the price is fixed later through `tbl_fix_metal`, at what point is the
   e-invoice issued and with what value? Is a later price fixing an adjustment (credit or debit
   note)?
4. **Wholesale invoices:** VAT is charged on the making charge only. Should the metal portion be
   coded AE (reverse charge, registered buyer) or Z, and is it one line or two?
5. **Investment bullion** (24-995 / 999 / 9999) to a registrant: Z or AE? The legal research could
   not retrieve VATP043.
6. **Second-hand jewellery:** is the profit-margin scheme (ER Art 29) used? If so, the
   transaction-type flag position 3 is needed.
7. **Sales returns and buy-backs:** which `tbl_sales_return` records are credit notes for
   e-invoiced sales, and which are C2B purchases of old gold (out of scope)?
8. **Layaway and order deposits:** for business customers, are tax invoices issued on receipt of
   an advance (Guidelines App. 5)?
9. **Purchases:** which supplier bills are reverse-charge (AE) purchases, and how is the
   self-accounted VAT recorded after Decree-Law 16/2025 removed reverse-charge self-invoicing?
