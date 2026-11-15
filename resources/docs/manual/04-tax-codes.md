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

## Item codes

An item's own code (Classic *VAT Codes*, Panel *VAT Codes*) is used for steps 2 and 5. The FTA codes cannot be renamed or deleted. These rules are defaults for your tax agent to confirm.
