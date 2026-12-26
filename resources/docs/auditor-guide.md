# Auditor guide

How {{version}} records, codes, reports and protects VAT data, for the FTA's Tax Accounting Software review and for a tax auditor. Vendor: {{vendor}}.

## Data flow

1. **Documents** — invoices, sales returns (tax credit notes), bills, purchase returns (debit notes), expense cheques, journals, payments — are entered in either screen. Both screens save through the same rules.
2. **Tax code per line** — when a document is saved, every line is stamped with its tax code and VAT rate (see *Tax codes*). The stamp is never recomputed for a saved line, so later changes to items, parties or rates do not change past figures.
3. **Server-side figures** — line VAT, line totals and document totals are worked out by the software when the document is saved, never taken from the browser.
4. **Reports** — the VAT registers, the VAT Report, the VAT 201 return, the balance sheet and the general ledger all read the same stored lines and codes, so they agree with each other.
5. **Outputs** — the VAT return file (.xlsx / .xml) and the FTA Audit File (.csv) are generated from the same data; every file handed out is kept with its SHA-256 fingerprint.

## Tax codes

{{tax_codes}}

The rules that choose a code are described in the user manual, chapter *Tax codes*. They are defaults agreed with the company's tax agent; item codes and two settings (tax-free sales code, reverse charge on gold purchases) change them without changing the software.

## VAT return box mapping

{{vat_boxes}}

Sales returns and purchase returns are reported, as negative amounts, in the box of their line's code. Out-of-scope lines and zero-rated or exempt purchases are not reported. Amounts in a foreign currency are converted at the exchange rate stored on the document.

## General ledger

Every posting carries an account ID — the account number (QuickBooks style, `tbl_account.code`, unique) of a chart account that has one, else `ACC-<id>`; the fixed numbers of the accounts the software keeps itself: one control account per party type (`1200` + the type, e.g. `1201` Retail), Shareholders `3100`, VAT Payable `2200`, Sales — Metal `4000`, Round Off `6900` … (an administrator may change them on *Account Numbers*; before account numbers these were `PTY-<type>`, `SHAREHOLDERS` and `SYS-<n>`) — a transaction ID, a source document and a source type:

{{gl_sources}}

The general ledger is the trial balance posting by posting: for any period its debits equal its credits and every account's closing balance equals the trial balance figure. Income-statement accounts open each period at zero; earlier results are in Retained Earnings.

## FTA Audit File

The FAF follows Appendix 5 of the FTA's requirements (version FAFv1.0.0): the tables CompInfo, PurcData, SuppData and GLData, each opened by its start row, its field-name row, the data rows, and closed by its end row with the footer totals and row count. Values contain no commas; dates are DD-MM-YYYY; amounts have 2 decimals.

{{faf_fields}}

Before a file is handed out the software checks it (the FTA's output control): the company TRN is 15 digits, the Arabic name is present, the ledger balances, every purchase and supply line has a tax code. A file that fails is not produced; the user is told what to correct.

## Controls

| Control | How it works |
| --- | --- |
| Error correction | QuickBooks-style. In an open period a document can be edited; every edit is logged with before and after. Before the closing date a change needs the closing-date password and is marked in the log. In a **filed VAT period** nothing can be added, changed or deleted by anyone; corrections are credit / debit notes or journals in an open period (or, for the FTA, a voluntary disclosure; an administrator may reopen the return — see *Filed VAT returns*). |
| Voided documents | QuickBooks-style **Void**: an invoice, debit note, sales return, bill or purchase return stays under its number marked VOID, every amount at zero, its stock and payments undone; it cannot be edited and counts zero in every report (left out of the VAT return and the FTA Audit File). Void and Delete both require a reason; the number, the amounts as they were, the reason, user and time are kept in the Voided / Deleted Transactions register (showing whether it was kept at zero or deleted) and the document's audit log records *Voided* / *Deleted* with its full snapshot, so numbers are never reused and gaps are explained. Both are refused in a filed VAT period and need the closing-date password before the closing date. |
| Filed VAT returns | *Mark as filed* freezes the return and locks its period (no password override). Only an administrator can **reopen** it, with their own password and a reason, after a warning that the FTA keeps the filed figures (corrections normally by voluntary disclosure or the next period). Each earlier filing — its boxes, filed on / by, FTA reference — is kept in the return's history with who reopened it, when and why; the change is in the System Audit Log and a system alert stays open until the return is filed again, which freezes a new snapshot. |
| Printed tax invoice | Both prints are always available and the user chooses when printing; there is no setting. **Print** gives the company's existing layout (in the UAE headed *Tax Invoice* with the seller's and buyer's TRN). **Print Tax Invoice (FTA format)** — *Print Tax Credit Note (FTA format)* for a sales return, *Print Tax Debit Note (FTA format)* for a purchase return, *Print Self-Billed Tax Invoice* for a self-billed bill — next to it on every view page and list, in both UIs, gives the full tax invoice: Article 59 particulars (title by tax status, seller and buyer name, address and TRN, date of supply, unit price, taxable amount, tax code, VAT rate and VAT per line, AED totals and exchange rate for another currency, the Cabinet Decision 127/2024 reverse-charge statement), the Article 60 correction block on credit and debit notes, self-billed tax invoices. The choice changes the print only: the stored codes, dates and VAT, the VAT return and the FTA Audit File are the same either way, each print is logged as *Printed* in the document's audit log, and a voided document prints VOID in both. |
| Numbering | Invoice numbers are taken inside the save with the counter row locked; a supplier invoice number cannot be entered twice for the same supplier. |
| Audit trail | Per-document audit logs (who, when, before / after snapshot) and the System Audit Log (settings, parties and TRNs, branches, users, roles, VAT codes, currencies, accounts, VAT returns, sign-ins, file exports). Both export to CSV. A change is kept only together with its log entry. |
| Concurrency | A document open for editing is locked for others; a save based on an out-of-date copy is refused. |
| Access | Roles and permissions per page and action; only administrators manage administrators; two-factor sign-in for administrators. |
| Passwords | {{password_rules}} A password given by an administrator, or an expired one, must be changed at the next sign-in; repeated wrong passwords pause the sign-in. |
| Input validation | Documents are checked on the server (party, date, lines, numbers, exchange rate) before they are saved. |
| User notification | System alerts for the administrators — a backup missing, failed or failing its check, a VAT return due or overdue (28 days after the period), no closing date, an FTA Audit File failing its self-check — shown in the top bar of both screens and e-mailed when they open; each closes by itself when its cause is fixed and stays as history. Refused saves always tell the user why. |
| Reports | Every report on screen and printable in both screens, and exported from its page as Excel (.xlsx), CSV or PDF with the filters shown (only by a user who may open the page; each export logged with its SHA-256). The VAT registers, VAT return, trial balance, general ledger, gross profit, voided documents and both audit logs also as Excel / CSV / PDF files for any period, downloaded now or e-mailed on a schedule (weekly, monthly, each VAT quarter, yearly), each file kept with its checksum and logged. Every file names the company, TRN, report, period, when it was made and the software version; the PDF numbers its pages. |
| No purging | The software never deletes records by itself; any past period can be reported and exported. |
| Backup and restore | Scheduled backups of every table (schema and rows), compressed and encrypted (AES-256-GCM), each with its SHA-256 and row counts in a register. Daily backups are kept 30 days, monthly ones 5 years. The newest is verified every night (checksum, decryption, structure, row counts; a full restore into a spare database when one is configured). A restore takes a backup of the current data first and is logged. A closed year can be archived read-only: its FTA Audit File, filed VAT return files and a backup, with a manifest of checksums. |

## VAT rounding

VAT is worked out **per line**: line VAT = line taxable amount × the VAT rate, rounded half up (0.005 → 0.01) to {{amount_accuracy}} decimals, the company's amount accuracy. The document's VAT is the sum of its rounded line VAT; a rounding amount entered on the document (shown separately) adjusts the document total, not the line VAT. The VAT return adds the stored line amounts of the period and rounds each box to 2 decimals. Amounts in a foreign currency are converted to AED at the document's exchange rate (the rate of the date of supply, Federal Decree-Law No. 8 of 2017, Art. 69), line by line, in the registers and in every VAT return box. A VAT payment to or refund from the FTA in a foreign currency is converted at the payment's own rate, stored with the payment when it is entered (`tbl_transaction_currency.exchangerate`: the Exchange Rate field of the payment form, prefilled with the currency's rate of the day and editable, 1 for AED, above 0; recorded in the payment's audit log): VAT Paid, VAT Received, the VAT balance and VAT Payable on the trial balance use it, and the difference to the bank's current-rate value is an exchange difference. A payment to or refund from the FTA can be made in any currency (decision 2026-11-18): it is in the currency of the bank account used — the bank's currency must match the payment's, checked on the server in both interfaces — and its stored rate converts it to AED on the VAT Paid / VAT Received registers and their VAT Report detail lists; the AED amount at that rate is what reduces the VAT balance, and the bank stays valued at the currency's rate of the day. A payment entered before the rate was stored is converted at the currency's current rate.

## Points to confirm with the tax agent

- The box for reverse-charge sales of gold to registered dealers (reported in the emirate box with no VAT).
- VAT on the making charge only for wholesale invoices.
- Whether the company's existing invoice layout is enough for its customers or the FTA format (*Print Tax Invoice (FTA format)*) must be the one issued.
- Zero rating of investment gold and its purity threshold.
- Sales debit notes are reported in the box of their tax code in the period they are issued (amount column), like invoices.
