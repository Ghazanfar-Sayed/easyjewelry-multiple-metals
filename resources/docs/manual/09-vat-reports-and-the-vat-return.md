# VAT reports and the VAT return

## VAT reports

The VAT registers list every document line with its tax code, net amount and VAT, per document type. The **VAT Report** and the balance sheet use the same figures, so they always agree.

**Foreign currency.** A document in a foreign currency is converted to AED at its own exchange rate, the rate of its date of supply — the VAT return boxes too. A VAT payment to the FTA or a refund from it (a payment or receipt without a party) keeps its own exchange rate: **VAT Paid**, **VAT Received** and the VAT balance count it at that rate, so a later change of the currency's rate does not change the VAT you settled. Payments entered before this rate was kept count at the currency's current rate.

**Paying the FTA in another currency.** On **Enter Transaction** / **Edit Transaction** choose the party **Federal Tax Authority** to record a VAT payment (*Pay*) or a VAT refund (*Receive*). The FTA has no currency of its own: the payment is in the currency of the bank account you pay from or receive into. The form starts in AED; the **Currency** box becomes a list you can change, and choosing a bank in another currency switches the payment to that bank's currency (changing the currency clears a bank of another currency — the bank must always be in the payment's currency, as for any party). The **Exchange Rate** then works as above: today's rate of that currency, which you change to the rate the bank used; 1 for AED. The VAT figures convert the payment at that rate: **VAT Paid** / **VAT Received**, the VAT balance on the VAT Report, Assets & Liabilities, the Balance Sheet, the Company Balance Sheet and the Chart of Accounts, the VAT Report's *View* lists of VAT Paid / VAT Received (each payment in AED, with the amount and rate it was paid at), and VAT Payable on the Trial Balance and General Ledger. The bank is valued at the currency's rate of the day, as every foreign-currency bank; the difference between the two rates goes to **Exchange Difference**, so the trial balance still balances. The VAT return boxes are not affected: they come from the documents. The voucher and the payment's view page show the amount in the payment's currency.

**The Exchange Rate field of a payment.** **Enter Transaction** and **Edit Transaction** (Classic *Currency Transactions → Enter Transaction*, Panel *Currency Transactions → View Transactions → Enter Transaction*) show an **Exchange Rate** next to the amount, as QuickBooks does on a foreign-currency payment: AED for 1 unit of the payment's currency. It is filled in with the currency's rate of the day (*Currencies*) when the party brings its currency, and filled in again when another party brings another currency; you can change it to the rate the bank actually used, with {{exchange_rate_accuracy}} decimals. For AED it is 1 and cannot be changed. A rate of 0 or less is refused. The edit form shows the rate the payment was saved with, and the payment's view page shows it too. The rate you save is the one VAT Paid / VAT Received use, and the payment's audit log records it, before and after an edit. Payments inside invoices and bills (and order, layaway and scheme payments) are in the document's currency and use the document's own Exchange Rate field.

## The VAT return

Open **VAT Return** (Classic *VAT → VAT Return*, Panel *VAT Reports → VAT Return*), choose the year and the tax period.

The boxes follow the FTA's VAT 201 form:

{{vat_boxes}}

Click a box to see the documents behind it. Credit and debit notes reduce the box of their code. A line whose code a user chose (*Tax codes → Changing the code of one line*) is in the box of that code; expense lines marked *VAT not recoverable* are not in box 9.

### Hand-entered boxes

Box 2 (tourist refunds), box 7 (import adjustments) and the *Adjustment* column are typed in. Click **Save draft** to keep them.

### Mark as filed

After you submit the return on the FTA portal, click **Mark as filed** (administrators only) and enter the date and the FTA reference. The return is frozen as filed, and **its period is locked for good**: nothing dated in it can be added, changed or deleted, with or without the closing-date password. Correct a later-found error with a credit note, debit note or journal dated in an open period, or with a voluntary disclosure to the FTA.

### Reopen a filed return

An administrator can **Reopen** a filed return (Classic: *Reopen this return* under the boxes; Panel: the **Reopen** button). It asks for **your own password** and a **reason**, and warns that:

> The FTA already has this return as it was filed: reopening it here does not change what was submitted on EmaraTax. A correction normally goes through a voluntary disclosure (Form 211), or, when the net tax difference is AED 10,000 or less, an adjustment in the return of the next period.

So reopen only to correct the books behind a voluntary disclosure, or when the FTA asks for the return again. When you reopen it:

- the filing — its frozen boxes, the date filed, who filed it and the FTA reference — is kept under **Earlier filings of this return**, with who reopened it, when and why; it is never lost;
- the return shows **Reopened — not filed** and works like a draft; its period is **unlocked**, so documents dated in it can be corrected (with the closing-date password if it is also before the closing date);
- the System Audit Log records the change, and a system alert *VAT return reopened* stays open until it is filed again (the *due* / *overdue* alert comes back if its time has passed).

**Mark as filed** again freezes a new snapshot with the new date and reference, locks the period again and closes the alert.

### VAT return file

**Download .xlsx** or **Download .xml** gives the return as a protected file that carries the software name, version, your TRN and a fingerprint, so any change to it can be seen. A draft's file is marked DRAFT.
