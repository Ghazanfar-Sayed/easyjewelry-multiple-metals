# Returns: credit and debit notes

## Sales return = tax credit note

A sales return of a taxable invoice must name the **original invoice**. The software then:

- allows at most the quantities that invoice sold;
- keeps the tax code and VAT rate of the original lines;
- prints a **Tax Credit Note** with the reason (**Print Credit Note**) and, with **Print Tax Credit Note (FTA format)** next to it, also the original value, the corrected value, the difference and the VAT on the difference (see *Sales invoices → What a tax invoice shows*).

## Purchase return = debit note

A purchase return reduces an earlier bill and prints as a **Debit Note** (**Print Debit Note**); **Print Tax Debit Note (FTA format)** adds the same correction block.

## Sales debit note = tax debit note

When the customer owes more on an invoice already issued — a price agreed later, a charge left off — issue a **debit note** on it:
Classic: open the invoice (*View*) → **Debit note**; Panel: the invoice → **Debit note**. Enter the date, the reason and one or more
charges (amount before VAT; VAT is added when the invoice is taxable, unless you mark the charge tax-free).

The debit note:

- takes the next number of the branch and prints as **Tax Debit Note** with its own number (MSDN-…), the original invoice's number and date,
  the reason, and the original value, this debit note and the corrected value;
- takes the invoice's customer, currency, exchange rate and branch, and counts as a sale of its own date — in the customer's balance,
  the reports, the VAT return of its period and the FTA Audit File;
- is never edited: if it is wrong, void it (with a reason) and issue a new one. A debit note cannot itself get a debit note.
