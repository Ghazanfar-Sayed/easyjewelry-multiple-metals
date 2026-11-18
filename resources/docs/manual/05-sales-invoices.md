# Sales invoices

## What a tax invoice shows

When the invoice is taxable, the print is headed **Tax Invoice / فاتورة ضريبية** and shows what the FTA requires:

- your legal name, address and TRN; the customer's name, address and TRN (when registered);
- the invoice number, the issue date and the **date of supply** (when different);
- for each line: description, quantity, unit price, VAT rate, VAT amount and total;
- the totals — and, for an invoice in a foreign currency, the totals and VAT **in AED** with the exchange rate;
- on a reverse-charge sale, the statement that the buyer accounts for the VAT (Cabinet Decision 127 of 2024).

A tax-free invoice prints as **Invoice**.

## Numbers

Invoice numbers run in sequence per branch and are taken when the invoice is saved, so two people saving at once never get the same number. A number is never used again — a voided invoice stays under its number at zero, and a voided or deleted one is kept in the *Voided documents* register.

## The software works the figures out

The VAT, the line totals and the invoice total are worked out **on the server** when you save, from the item's taxable flag and the VAT rate — not from what the page showed. If a figure was changed by hand on the page, the saved invoice still carries the right VAT. A form that is not complete is refused with the reason (no party, a wrong date, no lines, a weight that is not a number, an exchange rate of 0).

## Date of supply

The **Date of supply** field (Classic: next to the invoice date on every create and edit invoice page; Panel: under the lines) shows the invoice date and follows it while you leave it alone. Change it only when the goods are handed over on another day (an order delivered later). A date that does not exist (31/02) is refused. When it differs from the invoice date it is kept with the invoice, printed on the tax invoice and shown in the audit log; the VAT return uses the invoice date.

## Tax code of a line

The software gives every line its tax code. A user with the permission can choose another code for one line, with a reason — see *Tax codes → Changing the code of one line*.
