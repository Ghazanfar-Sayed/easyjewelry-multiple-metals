# Voiding a document

An invoice, debit note, sales return, bill or purchase return carries a number the FTA sees, so it is never removed silently. There are two ways to cancel one, both in the list (both screens) and on its view page in the panel:

| | **Void** (recommended) | **Delete** |
|---|---|---|
| The document | stays under its number, marked **VOID**, with every amount, weight and quantity at zero; its lines keep their descriptions | is removed |
| Stock and payments | undone: barcodes back in stock (or removed, for a bill or sales return that brought them in), loose grams back, payments and fixings removed | undone the same way |
| Register | its number, date, party, amounts as they were, the reason, who and when are kept in the **Voided Documents** register (*Kept as: Void (kept at zero)*) | the same (*Kept as: Deleted*) |
| Audit log | the action **Voided** with the document as it was | the action **Deleted** with the document as it was |

Both ask for a **reason**. This works like QuickBooks: *Void* keeps the transaction in the books at zero so the number sequence has no gap at all, which is what the FTA expects; *Delete* is kept for a document entered by mistake that was never issued (a test or a duplicate), and the register still explains its number.

Void in the screens:

- **Classic**: the list pages *View Invoices*, *View Bills*, *View Sales Returns*, *View Purchase Returns* — the **⊘** button beside the delete button.
- **Panel**: the **Void** row action of *Invoices*, *Bills*, *Sales Returns*, *Purchase Returns*, and the **Void** button on each document's view page.

A voided document:

- shows **VOID** with the reason on its view page and a VOID stamp on its print;
- counts **zero** in every report: the VAT registers, the VAT return and the FTA Audit File leave it out, and the general ledger, party balances and the sales and purchase reports see only zeros;
- cannot be edited, voided again or deleted, and takes no debit note or sales return. Enter a new document instead.

A bill or sales return whose barcodes have since been sold, put on layaway or listed on Shopify cannot be voided (nor deleted).

**Voided Documents**: Classic *VAT → Voided Documents*, Panel *VAT Reports → Voided Documents*. Filter by the date it was voided and by branch.

A document in a **filed VAT period** cannot be voided or deleted at all, and one before the **closing date** only with the closing-date password (see *Closing the books*).
