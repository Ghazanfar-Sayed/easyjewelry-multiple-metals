# Learning log

Newest at the bottom. One entry per topic taught. Keep each entry to 3–5 lines.

Format:
```
## YYYY-MM-DD – <topic>
- Knows now: …
- Gap spotted: …
- Next: …
```

## 2026-11-25 – Start
- Knows now: user is a beginner in accounting; owns/builds Easy Jewelry (UAE gold & jewellery,
  Fix/Unfix trading, VAT/FTA, e-invoicing). QuickBooks is the model they admire.
- Gap spotted: none yet.
- Next: let the user lead with questions. Good first topics if they ask "where to start":
  (1) debit/credit and the equation using one sale + one purchase from their own app,
  (2) Fix vs Unfix gold and why the debt is in grams, (3) how VAT flows to the VAT return.
- Biggest app gaps found on 2026-11-25 (great teaching material, details in the two maps):
  no stored general ledger (Trial Balance rebuilds postings from documents); posted documents
  edited in place, not reversed; no gold inventory asset (Fix purchases expensed, so profit and
  corporate-tax profit are wrong when stock is held); three different "profits"; no year-end close
  / retained earnings; Balance Sheet ends in a "Difference"; unfixed gold never valued; VAT box 1
  mismatch on wholesale Fix invoices; gold in Unfix sales never meets VAT.

## 2026-11-25 – One sales account for all metals (metal as a dimension)
- Knows now: the user felt separate accounts per metal are not needed; confirmed: keep one account per
  kind (Sales — Metal 4000, Sales — Making, Purchases, Returns) and tag each line with its metal (from the
  item), like QuickBooks Products/Classes; reports split by metal. Grams stay per metal (TB metal sheets).
- Gap spotted: none; good instinct. Watch: VAT depends on purity/investment grade, not on the metal.
- Next: when they ask, teach "dimension vs account" (class/location tags) and IFRS 15 revenue breakdown.

## 2026-11-25 – Why a Metal Opening shows as "Credit" on the stock card
- Knows now: user correctly reasoned that stock is an asset, so an increase is a debit. Confirmed:
  the Non-Barcode Stock card (/viewnonbarcodes, Filament NonBarcodeStock) labels In as "Credit" and
  Out as "Debit" (legacy, bank-statement style). The real double entry in grams is Dr Stock / Cr
  shareholder ("From"), money side Dr Metal Stock Making / Cr shareholder (making only).
- Gap spotted: none – the user's instinct was right; the screen label is wrong. Learned: a stock card
  is a quantity record, so In/Out is clearer than Dr/Cr (QuickBooks uses Qty +/-).
- Next: fix labels if user agrees; then teach "whose point of view?" (bank statement vs our books),
  and why the shareholder side is a credit (owner is owed the gold = equity).

## 2026-12-10 – Foreign-currency bank accounts: historical rate vs today's rate, revaluation
- Knows now: each transaction keeps its own rate (history); at report date a foreign account is
  revalued to (currency held × today's rate), the gap = unrealized gain/loss in Exchange Difference
  (QuickBooks "Home Currency Adjustment", IAS 21 closing rate). Saw why mixing rates on one account
  left 20 AED on an empty USD bank. Fix 1d6f2882 (TrialBalanceService::revalue()), live demo+ale ac23025f.
- Gap spotted: realized vs unrealized gain not yet distinguished; app keeps only today's rate per
  currency, so a TB for a past date is revalued at today's rate (no rate history).
- Next: realized vs unrealized in practice; why AED/USD is pegged (3.6725) so USD barely moves; a
  dated Home Currency Adjustment / rate-history table if the client wants historical cost.

## 2026-12-10 – Revaluing foreign-currency customers / suppliers (AR/AP)
- Knows now: a USD customer who still owes 1,000 USD is worth more or less AED as the rate moves;
  "adjusting to today's rate" shows that gain/loss on the report before payment (unrealized), the
  same as the bank fix; without it the gain only appears when they pay (realized). Same total, different timing.
- Gap spotted: asked what the phrase meant — the term "revalue" needed a plain example; fine.
- Next: if they say go, build party revaluation (gap 1 of the multi-currency review).

## 2026-12-20 – Income Debit / Credit (charging or giving back income to a party)
- Knows now: debiting a party with income = they owe more (Dr party / Cr income / Cr output VAT, a QuickBooks
  Invoice for a service); crediting = giving income back (Dr income / Dr output VAT / Cr party, a Credit Memo).
  Chose income accounts only, and Tax Invoice / Tax Credit Note titles whenever VAT is charged (UAE rule: a party
  charged VAT must receive a tax invoice).
- Gap spotted: none in the request; worth teaching that a tax credit note should name the original tax invoice
  (here only a free-text Reference).
- Next: why a credit note lowers box 1 of the VAT return instead of adding to input VAT.
