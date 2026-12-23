# Pitfalls to watch for

Two lists: misconceptions a beginner often has (check the user's wording against these), and
design pitfalls in accounting software (check features and code against these). App-specific
gaps found in the code live in the two app maps, section "gaps".

## A. Beginner misconceptions

| # | Misconception | Correct idea | How to spot it |
|---|---|---|---|
| A1 | "Debit = money in, credit = money out" (from bank statements) | Debit/credit are sides; meaning depends on account type. | User calls a sale a "debit to sales". |
| A2 | Profit = cash in the bank | Accrual profit ≠ cash; receivables, stock, payables sit between them. | "We made 50k profit but the bank has 10k – bug?" |
| A3 | Customer payment is income | Income is recorded at the sale; payment just settles the receivable. | Wants receipts on the P&L. |
| A4 | VAT collected is our money | Output VAT is a liability to the FTA. | Sales figures quoted including VAT. |
| A5 | Owner withdrawals are expenses | They are drawings (equity), not expenses. | Shareholder payouts in expense accounts. |
| A6 | Buying stock is an expense | It's an asset until sold; then it becomes cost of sales. | Purchases on P&L in a perpetual system (double counting). |
| A7 | Buying equipment is an expense | It's a fixed asset, depreciated over its life. | Big one-off "expense" months. |
| A8 | A balanced trial balance means the books are right | It only proves Dr = Cr. Wrong account, wrong amount, missing entries still balance. | Uses TB as the only check. |
| A9 | Delete a wrong entry | Reverse it (or correct with a new entry), keep the trail – essential once VAT is filed. | "Just delete the bill." |
| A10 | Unfixed gold has a money value we can book as sales/purchases now | Unfixed = an obligation in grams; value is open until fixed. Mark-to-rate only for reporting. | Wants unfixed weight in AED sales. |
| A11 | Gross weight = what's owed | Gold is owed in pure grams (net × purity). | Comparing 22K and 24K grams directly. |
| A12 | Making charge and gold value are one income | Two different income sources, two P&Ls (user rule). | Combines them into one "profit". |
| A13 | Opening balances can be typed in alone | Every opening needs an equity counterpart (Opening Balance Equity). | Balance sheet off after openings. |
| A14 | Year-end means starting new books | Balances carry forward; only income/expense close into retained earnings. | Wants to "reset" accounts. |
| A15 | Discount is an expense line | Sales discounts reduce revenue (contra-income); VAT is on the discounted price. | VAT computed before discount. |
| A16 | Rounding doesn't matter | VAT is rounded per invoice/line per FTA rules; tiny differences break reconciliations. | 0.01 differences "ignored". |

## B. Accounting-software design pitfalls

| # | Pitfall | What good software (QuickBooks) does |
|---|---|---|
| B1 | Postings that can be unbalanced | Every transaction saves balanced Dr/Cr lines or nothing (DB transaction). |
| B2 | Edit/delete of posted documents with no trail | Audit log of who/what/when; voiding keeps the record with zero amounts. |
| B3 | No period lock | "Closing date" with password; edits before it are blocked or warned. Critical after a VAT return is filed. |
| B4 | Report balances computed by different code paths | One ledger source; every report ties to the trial balance. |
| B5 | No retained-earnings rollover | Prior-year profit moves into Retained earnings automatically. |
| B6 | Hard-coded account IDs | Account roles/codes mapped in settings so the chart can change. |
| B7 | Mixing units (grams and AED) in one balance | Separate quantity ledgers and money ledgers; link them, don't add them. |
| B8 | VAT computed on the wrong base | VAT on the taxable value after discount; reverse charge and zero-rating handled per line. |
| B9 | Opening balances posted without counterpart | Opening Balance Equity account. |
| B10 | Sub-ledger ≠ control account | AR/AP aging total equals the AR/AP account on the balance sheet. |
| B11 | Inventory value ≠ stock account | Stock valuation report total equals the inventory account. |
| B12 | Date of entry vs date of transaction confused | Reports use the transaction date; entry timestamp is for audit. |
| B13 | Floating-point money | Decimal columns, rounding rules applied in one place. |
| B14 | Deleting master data (accounts, parties) with history | Inactivate instead; history stays readable. |
| B15 | Bank never reconciled | Bank reconciliation screen: match book entries to statement lines. |

## C. Month-end mini checklist (teach this gradually)

1. All sales, purchases, receipts, payments of the month entered.
2. Bank and cash: book balance = statement / counted cash (reconcile).
3. Customers and suppliers: statements agree with their balances.
4. Gold: physical stock grams (per karat) = system stock; party metal balances confirmed.
5. Unfixed gold positions reviewed (open grams × today's rate = exposure).
6. VAT: output and input accounts tie to the VAT report for the period.
7. Trial balance balanced; P&L looks sensible vs last month.
8. Lock the period once VAT is filed.
