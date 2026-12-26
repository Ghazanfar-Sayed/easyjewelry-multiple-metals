# Audit logs

The software keeps two logs. Nothing in them can be changed or deleted, and both can be exported to CSV for an auditor. Only administrators can open them.

## Audit Log (documents)

**Audit Log** (Classic *Audit Log*, Panel *Audit Log*) lists who added, edited, deleted or printed every invoice, return, bill, payment, journal, fixing and other document, and when — with the document as it was before and after each change (for a currency payment or receipt, its exchange rate too). A *Deleted* line also says the reason that was typed (see *Voiding a document*). **Export all (CSV)** downloads every event of the filter.

## System Audit Log

**System Audit Log** (Classic *System Audit Log*, Panel *System Audit Log*) lists:

- changes to the company settings, parties (TRN, country, tax details), branches, users, roles, VAT codes, currencies and accounts, and VAT returns — each with the old and the new value;
- sign-ins, sign-outs and failed sign-ins, with the address they came from;
- every VAT return file and FTA Audit File downloaded, with its fingerprint.

Passwords and keys never appear in it: only "changed". Filter by date, area, action, user or text, and click **Export CSV**.

## If a log cannot be written

A change is only kept together with its log entry. If the log cannot be written, the change is not saved.
