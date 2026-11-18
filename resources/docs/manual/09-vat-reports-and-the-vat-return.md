# VAT reports and the VAT return

## VAT reports

The VAT registers list every document line with its tax code, net amount and VAT, per document type. The **VAT Report** and the balance sheet use the same figures, so they always agree.

## The VAT return

Open **VAT Return** (Classic *VAT → VAT Return*, Panel *VAT Reports → VAT Return*), choose the year and the tax period.

The boxes follow the FTA's VAT 201 form:

{{vat_boxes}}

Click a box to see the documents behind it. Credit and debit notes reduce the box of their code.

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
