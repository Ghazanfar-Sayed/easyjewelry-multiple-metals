# Accounting basics (primer for a beginner)

Use these explanations and examples when teaching. Keep the same wording across sessions so the
user hears one consistent story.

## 1. The one equation

**Assets = Liabilities + Equity**

- **Asset** – something the business owns or is owed: cash, bank, gold stock, money customers owe
  (receivables), VAT the government owes back (input VAT).
- **Liability** – something the business owes: money owed to suppliers (payables), VAT collected
  for the government (output VAT), loans, gold owed to a supplier (unfixed gold).
- **Equity** – what belongs to the owners/shareholders: capital they put in + profits kept
  (retained earnings) – drawings.

Profit feeds equity: **Equity = Capital + (Income – Expenses) – Drawings**. So the full form is
**Assets = Liabilities + Capital + Income – Expenses – Drawings**.

## 2. Debit and credit

Every transaction touches at least two accounts. Total debits = total credits, always.
"Debit" just means **left side**, "credit" means **right side**. Not good/bad.

| Account type | Increases with | Decreases with | Normal balance |
|---|---|---|---|
| Asset | Debit | Credit | Debit |
| Expense (incl. cost of sales) | Debit | Credit | Debit |
| Drawings | Debit | Credit | Debit |
| Liability | Credit | Debit | Credit |
| Equity / Capital | Credit | Debit | Credit |
| Income (sales) | Credit | Debit | Credit |

Memory trick: **DEAD CLIC** – Debit: Expenses, Assets, Drawings; Credit: Liabilities, Income, Capital.

Why does a bank statement say "credit" when money comes in? Because it is the **bank's** books: your
money is the bank's liability to you. In your books the same deposit is a **debit** to Bank.

## 3. Worked examples (AED, VAT 5%)

Cash sale of a ring, 1,000 + VAT 50:

| Account | Dr | Cr |
|---|---:|---:|
| Cash | 1,050 | |
| Sales | | 1,000 |
| Output VAT payable | | 50 |

Credit sale (customer pays later): debit **Accounts receivable (customer)** instead of Cash. When the
customer pays: Dr Cash 1,050 / Cr Customer 1,050. Paying is **not** income – the income happened at
the sale.

Purchase of stock on credit, 600 + VAT 30:

| Account | Dr | Cr |
|---|---:|---:|
| Inventory (stock) | 600 | |
| Input VAT recoverable | 30 | |
| Supplier (payable) | | 630 |

Cost of the ring sold (perpetual inventory): Dr Cost of sales 600 / Cr Inventory 600.
Gross profit = 1,000 – 600 = 400.

Owner puts money in: Dr Bank / Cr Capital. Owner takes money out: Dr Drawings / Cr Bank
(**not an expense** – it does not reduce profit).

## 4. Accrual vs cash

- **Accrual basis** (what UAE VAT, corporate tax and IFRS expect): record income when earned and
  expenses when incurred, regardless of when cash moves.
- **Cash basis**: record only when money moves. Simpler, but hides what is owed.
- Consequence: **profit ≠ cash**. A profitable month can have an empty bank account (customers
  haven't paid, stock was bought).

## 5. Ledgers and reports

- **Journal** – the diary of entries (date, accounts, Dr, Cr, memo).
- **General ledger** – all entries grouped per account; gives each account's balance.
- **Sub-ledgers** – detail behind a control account: one account per customer (receivables) or
  supplier (payables). Their total must equal the control account.
- **Trial balance** – list of every account's balance; total Dr must equal total Cr. Equal totals
  prove arithmetic, not correctness (a posting to the wrong account still balances).
- **Profit & Loss (income statement)** – Income – Expenses for a **period** (e.g. Jan–Dec).
- **Balance sheet** – Assets, Liabilities, Equity at a **date**. Must balance; this period's profit
  appears inside equity.
- **Year-end close** – income and expense accounts are reset to zero and their net goes to
  **Retained earnings**. QuickBooks does this automatically (virtually) on the fiscal year start.

## 6. Inventory and cost of sales

- **Perpetual** – stock and cost of sales updated at each sale. (This app tracks pieces and grams
  perpetually in its stock reports, but its money ledger has **no gold inventory asset**: Fix gold
  purchases are posted straight to "Purchases — Gold". See app-ledger-map gaps.)
- **Periodic** – count stock at period end: Cost of sales = Opening stock + Purchases – Closing stock.
- **Cost methods**: specific identification (each barcode has its own cost – typical for jewellery
  pieces), FIFO (first in, first out – used for priced gold grams), weighted average (QuickBooks
  default for inventory items).
- Stock is valued at the **lower of cost and net realisable value** (IFRS/IAS 2). Gold price drops
  can force a write-down.

## 7. VAT (UAE, as of 2026)

- Standard rate **5%**. VAT you charge customers = **output VAT** (liability). VAT you pay suppliers
  and can recover = **input VAT** (asset). Net payable = output – input, paid to the FTA.
- Return periods usually quarterly; return and payment due **28 days after the period ends**.
- **Tax invoice** needed for standard-rated supplies to registered customers; keep records at least
  **5 years**.
- VAT is **not your income**; you only hold it for the government. Sales figures exclude VAT.
- Gold-specific (verify details in the FTA gold & diamonds guide before relying on them):
  - **Investment precious metals** (gold/silver/platinum ≥ 99% purity, tradeable in the global
    bullion market) – first supply is zero-rated.
  - **Domestic reverse charge** (Cabinet Decision No. 127 of 2024, in force since early 2025;
    replaced the older Decision 25 of 2018 that covered gold and diamonds only): gold, silver,
    platinum, diamonds and precious stones supplied between VAT-registered dealers for resale or
    manufacturing, with the buyer's declaration – the **buyer** accounts for the VAT, the seller
    invoices without charging it and prints the reverse-charge statement.
  - Jewellery to consumers – standard-rated 5% on the full price (gold value + making), tourists may
    claim a refund through the tourist scheme.
- Not all input VAT is recoverable (e.g. entertainment, some motor vehicles) – the non-recoverable
  part is an expense.

## 8. Corporate tax (UAE, as of 2026)

- 9% on taxable profit above AED 375,000 (0% up to that), for tax periods starting on/after
  1 June 2023. Small business relief (revenue ≤ AED 3m) is available for periods ending on or
  before 31 Dec 2026. Profit is based on the accounting profit with adjustments, so the P&L must be
  accrual-based and correct. Keep records 7 years.

## 9. Gold terms used in this business

| Term | Meaning |
|---|---|
| Gross weight | Weight of the piece on the scale (grams), including stones. |
| Net weight | Gross minus stones. |
| Karat / purity | 24K ≈ 999 (99.9%), 22K = 916, 21K = 875, 18K = 750. |
| Pure weight (fine gold) | Net weight × purity. 10 g of 22K = 9.16 g pure. Gold is traded and owed in **pure grams**. |
| Gold rate | Price per gram (usually quoted per 24K gram; karat rates derived by purity). |
| Making charge | Labour/craft charge on top of gold value. Income separate from gold value. |
| **Fix** (fixed / priced) | Gold value is converted to money at an agreed rate now. The debt is in AED. |
| **Unfix** (unfixed / unpriced) | Gold is received/given but the price is set later. The debt is in **grams of pure gold**, not AED. Price risk stays open until it is fixed. |
| Fixing | The later act of pricing open unfixed grams at a rate. |
| Metal account | A party's balance kept in grams (gold owed to/by them), beside their AED balance. |
| Realised gain/loss | Profit made when gold bought at one rate is sold/fixed at another. |
| Unrealised gain/loss | Paper profit/loss on gold still held (or still owed) because the rate moved. |
| Hedging | Taking an opposite position (e.g. selling gold forward) so rate moves don't hurt. |

Two P&Ls in this business (user's rule): **Gold trading P&L** (in pure grams × rates, FIFO) and
**Making P&L** (making charged vs making cost). Show them side by side; never add them into one
profit figure.

## 10. Opening balances

When starting books mid-life, every opening balance needs a counterpart. QuickBooks puts it in
**Opening Balance Equity** and the accountant later moves it to capital/retained earnings. If
opening stock or customer balances are entered with no equity side, the balance sheet won't balance.
