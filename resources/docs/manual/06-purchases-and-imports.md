# Purchases and imports

## Bills

Enter the supplier's own invoice number in **Bill Ref**. The same number for the same supplier is refused, so a supplier invoice cannot be entered twice.

## Cheques and expenses: VAT not recoverable

Some VAT on expenses cannot be recovered under the UAE rules (for example entertainment of customers, or goods and services blocked by the Executive Regulation). On **Enter / Edit Cheque** each account line has **VAT recoverable** (Classic: *Yes* / *No (a cost)*; Panel: a tick box, ticked by default). Set it to *No* for such a line. The supplier still charged the VAT, so the cheque total does not change, but:

- the VAT return leaves the line out of **box 9** (recoverable expenses);
- the *VAT on Expense* register, the VAT Report and the VAT payable balance leave its VAT out;
- the General Ledger and the Profit & Loss put the whole line, VAT included, on the expense account.

The switch of every line is in the cheque's audit log, before and after each change.

## Imports through UAE customs

On a bill for goods imported through customs, fill the **Import** section:

| Field | What to enter |
| --- | --- |
| Customs declaration no. | The number on the customs declaration. |
| Import VAT paid | The VAT paid at customs, in AED. |
| Country of origin | Where the goods came from. |

The bill then goes to boxes 6 and 10 of the VAT return, and its declaration number into the FTA Audit File (*PermitNo*).

## Self-billed tax invoices

When a supplier has a self-billing agreement (see *Parties*), the bill has a second print next to **Print**: **Print Self-Billed Tax Invoice**, with your own sequential number (SBI-...) and the agreement reference (see *Sales invoices → What a tax invoice shows*). **Print** keeps printing it as a normal bill. Without a valid agreement there is only the normal bill.
