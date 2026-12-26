# Voiding a document

An invoice, debit note, sales return, bill or purchase return carries a number the FTA sees, so it is never removed silently. There are two ways to cancel one, both in the list (both screens) and on its view page in the panel:

| | **Void** (recommended) | **Delete** |
|---|---|---|
| The document | stays under its number, marked **VOID**, with every amount, weight and quantity at zero; its lines keep their descriptions | is removed |
| Stock and payments | undone: barcodes back in stock (or removed, for a bill or sales return that brought them in), loose grams back, payments and fixings removed | undone the same way |
| Register | its number, date, party, amounts as they were, the reason, who and when are kept in the **Voided / Deleted Transactions** register (*Kept as: Void (kept at zero)*) | the same (*Kept as: Deleted*) |
| Audit log | the action **Voided** with the document as it was | the action **Deleted** with the document as it was |

Both ask for a **reason**. This works like QuickBooks: *Void* keeps the transaction in the books at zero so the number sequence has no gap at all, which is what the FTA expects; *Delete* is kept for a document entered by mistake that was never issued (a test or a duplicate), and the register still explains its number.

**Only an administrator can delete** one of these documents. Every other user, even one whose role has the delete permission, voids it: their Delete button is greyed out with the hint *Only an administrator can delete; use Void*, and the server refuses a delete from them too. The Void button needs the same delete permission. Every other transaction can still be deleted by a user whose role has its delete permission, but never without a reason (see *Deleting any other transaction* below).

Void in the screens:

- **Classic**: the list pages *View Invoices*, *View Bills*, *View Sales Returns*, *View Purchase Returns* — the **⊘** button beside the delete button —, and the **Void** button at the top of each document's view page (invoice or debit note, bill, sales return, purchase return); the page then reloads with the VOID notice.
- **Panel**: the **Void** row action of *Invoices*, *Bills*, *Sales Returns*, *Purchase Returns*, and the **Void** button on each document's view page.

A voided document:

- shows **VOID** with the reason on its view page and a VOID stamp on its print;
- is **left out of the sales and purchase reports**: the Sales Report and Purchase Report (every tab and detail page, and their analyses: by month, purity, supplier, nationality, Fix / Unfix, over 55,000, profit by customer...), the trading P&L (gross profit), the Daily Report's sales, sales returns, purchases and purchase returns, the Stock Ledger, the VAT report detail and the VAT registers, the Gold sheet of the trial balance and the non-barcode stock movements;
- still shows, with its **VOID** badge, in its list (*View Invoices*, *Invoices*...), in the Voided / Deleted Transactions register, the audit log and its view and print pages;
- counts **zero** everywhere else: the VAT return and the FTA Audit File leave it out, and the general ledger, trial balance and party balances see only zeros;
- cannot be edited, voided again or deleted, and takes no debit note or sales return. Enter a new document instead.

A bill or sales return whose barcodes have since been sold, put on layaway or listed on Shopify cannot be voided (nor deleted).

## Deleting any other transaction

Cheques, journals, currency and metal transactions, contras, exchanges, bank transfers, fixings, Fixing & Premium documents, Income Debit / Credit, metal openings, metal revaluation drafts, orders, stocktakings, layaways, loans and their repayments, schemes with their participants and payments, and positions have no Void. Their **Delete** asks for a **reason** in both screens and does nothing without one. The reason is kept:

- in the transaction's **audit log**, on the *Deleted* line, where it has one;
- in the **Voided / Deleted Transactions** register, with the transaction's number, date, party, amount (or grams), the user and the time.

Master lists (parties, items, accounts, users, currencies, branches...) are deleted as before, without a reason.

**Voided / Deleted Transactions**: Classic *VAT → Voided / Deleted Transactions*, Panel *VAT Filing → Voided / Deleted Transactions* (QuickBooks' report of the same name). Filter by the date it was voided or deleted, by branch and by the kind of document. A user sees the kinds whose lists their role opens.

A document in a **filed VAT period** cannot be voided or deleted at all, and one before the **closing date** only with the closing-date password (see *Closing the books*).
