# Tax codes

Every line of an invoice, return, bill or cheque carries a **tax code** that says why it has VAT or not. The code is chosen by the software when the document is saved and stays on the line, so later changes to an item or a party never change past documents or past VAT returns.

{{tax_codes}}

## How a sales line gets its code

1. VAT charged → **SR**.
2. The item is exempt or out of scope → **EX** / **OS**.
3. A customer abroad → **IG** if VAT registered in a GCC state, otherwise **ZR** (export).
4. A tax-free sale to a registered dealer with a valid reverse-charge declaration → **RC**.
5. A zero-rated item (for example investment gold) → **ZR**.
6. Any other tax-free sale → the *Tax-free sales code* setting (normally ZR).

## How a purchase line gets its code

1. VAT charged → **SR**. 2. Item exempt / out of scope → **EX** / **OS**. 3. A supplier abroad → **RC** (import). 4. A tax-free bill from a registered UAE gold supplier, when the reverse-charge setting is on → **RC**. 5. A supplier not VAT registered → **OS**. 6. Any other tax-free bill → **ZR**.

Expense lines: VAT charged → **SR**, otherwise **OS**.

## Changing the code of one line

When the rules give a line the wrong code, a user whose role has the permission *Tax codes: change the tax code of a line* (Settings → Roles, special permissions; admins always have it) can choose another code for that one line, as in QuickBooks:

- **Classic** — on the invoice, sales return, bill or purchase return page click **Line tax codes** next to Save / Next. Pick the code of a line, write the reason, click **Apply**. A line with its own code shows the code in a yellow badge.
- **Panel** — click the **%** button of the line (*Tax code*), pick the code, write the reason, click **Apply**.

Choose *The rules decide* to give the line back to the rules. The reason is required, and only the active line codes can be chosen (not the adjustment codes OA / IA).

The VAT of the line follows the code, worked out again on the server when the document is saved:

| Code chosen | VAT on the line |
| --- | --- |
| SR | the VAT rate — only on a document switched to **Tax** (refused on a tax-free one) |
| ZR, EX, OS, IG | none |
| RC | none charged; the reverse charge is accounted for on the VAT return (boxes 3 and 10 for a purchase) |

The line keeps the chosen code: later saves, the nightly stamp and changes to the rules leave it alone. The VAT registers, the VAT return, the FTA Audit File and the General Ledger use it, so the line lands in the box of its code. The audit log of the document shows the code of every line — *ZR (override: reason)* for a chosen one — before and after each change. Anyone may save a document whose lines were given a code by someone else, but only a user with the permission can change or remove those codes.

## Item codes

An item's own code (Classic *VAT Codes*, Panel *VAT Codes*) is used for steps 2 and 5. The FTA codes cannot be renamed or deleted. These rules are defaults for your tax agent to confirm.
