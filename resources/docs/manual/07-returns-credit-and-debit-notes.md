# Returns: credit and debit notes

## Sales return = tax credit note

A sales return of a taxable invoice must name the **original invoice**. The software then:

- allows at most the quantities that invoice sold;
- keeps the tax code and VAT rate of the original lines;
- prints a **Tax Credit Note** with the original value, the corrected value, the difference and the VAT on the difference, and the reason.

## Purchase return = debit note

A purchase return reduces an earlier bill and prints as a **Debit Note** with the same correction block.

## Not available

A separate *sales* debit note (an extra charge on an invoice already issued) is not part of the software yet. Issue a new invoice for the extra amount, or ask your tax agent.
