# Sales invoices

## What a tax invoice shows

Every invoice, credit note and bill has **two prints** (invoices and bills under the reverse charge have a third, see *The RCM print* below), and you choose each time you print — there is no setting:

- **Print** (also *Print Credit Note*, *Print Debit Note*) — the everyday print in **your existing layout**: headed **Tax Invoice / فاتورة ضريبية** in the UAE, with your TRN and the customer's TRN, and on the wholesale sheet the reverse-charge declaration it always had.
- **Print Tax Invoice (FTA format)** — the full tax invoice the FTA asks for (for a sales return **Print Tax Credit Note (FTA format)**, for a purchase return **Print Tax Debit Note (FTA format)**, for a self-billed bill **Print Self-Billed Tax Invoice**). Use it when your tax agent, the FTA or the customer asks for the full tax invoice.

Both buttons are on the view page of the document (Classic *View Invoice*, *View Bill*, *View Sales Return*, *View Purchase Return*; Panel the same pages) and in each row of the lists (the small **FTA** button under Print; hover it for its full name). On the print itself, the toolbar has a button to switch to the other print, and the *Retail* / *Wholesale* / *Built-in Sheet* buttons keep the print you chose. **Save and print** after saving opens the everyday print. Only the print changes: the tax codes, the date of supply and the VAT are worked out and kept the same way either way, and a voided document prints **VOID** in both.

The FTA format is headed **Tax Invoice / فاتورة ضريبية** when the invoice is taxable and shows what the FTA requires:

- your legal name, address and TRN; the customer's name, address and TRN (when registered);
- the invoice number, the issue date and the **date of supply** (when different);
- for each line: description, quantity, unit price, VAT rate, VAT amount and total;
- the totals — and, for an invoice in a foreign currency, the totals and VAT **in AED** with the exchange rate;
- on a reverse-charge sale, the statement that the buyer accounts for the VAT (Cabinet Decision 127 of 2024).

A tax-free invoice then prints as **Invoice**.

## The RCM print (gold under the reverse charge)

Gold dealers often print the reverse charge their own way: the making with its VAT and the gold value without VAT, side by side. **Print RCM format** (the small **RCM** button in the lists) gives that sheet for sales invoices and purchase bills:

- **page 1** — each line with its gross weight, purity and pure weight, the **making with 5 % VAT** and the **gold value under RCM** (no VAT); a *VAT Summary*; what was entered in the party's account in money and in gold; the two buyer's declarations of Cabinet Decision 127 of 2024 and the signatures;
- **page 2** — for a hedged document, the hedging: the pure grams, the rate and the value.

It is offered when only the making is taxed: a **Fix** document **with Hedge**, an **Unfix** document (with or without Hedge), or a document with the tax code RC. On a **Fix** document **without Hedge** the VAT is on the whole price, the gold too, so the button is grey and says why: such a document must not say that the gold is under RCM.

The reverse charge only applies when the buyer is registered for VAT and has given you the written declarations. The sheet reminds you on the screen (not on the paper) when the party has no TRN or has no declaration on file. Ask your tax agent before you use it for a new customer.

## Numbers

Invoice numbers run in sequence per branch and are taken when the invoice is saved, so two people saving at once never get the same number. A number is never used again — a voided invoice stays under its number at zero, and a voided or deleted one is kept in the *Voided documents* register.

## The software works the figures out

The VAT, the line totals and the invoice total are worked out **on the server** when you save, from the item's taxable flag and the VAT rate — not from what the page showed. If a figure was changed by hand on the page, the saved invoice still carries the right VAT. A form that is not complete is refused with the reason (no party, a wrong date, no lines, a weight that is not a number, an exchange rate of 0).

## Date of supply

The **Date of supply** field (Classic: next to the invoice date on every create and edit invoice page; Panel: under the lines) shows the invoice date and follows it while you leave it alone. Change it only when the goods are handed over on another day (an order delivered later). A date that does not exist (31/02) is refused. When it differs from the invoice date it is kept with the invoice and shown in the audit log, and printed on the invoice in the FTA format (see above; the everyday print has no such line); the VAT return uses the invoice date.

## Tax code of a line

The software gives every line its tax code. A user with the permission can choose another code for one line, with a reason — see *Tax codes → Changing the code of one line*.
