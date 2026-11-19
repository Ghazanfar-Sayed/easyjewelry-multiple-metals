# Company and tax setup

Only an administrator can change these settings. Every change is kept in the **System Audit Log** (who, when, old value, new value).

## Company and tax details

Open **Settings > General** (Classic `/generalset`, Panel *Settings > General*).

| Field | What to enter |
| --- | --- |
| Company name | The legal name in English, as on the trade licence. |
| Company name (Arabic) | The legal name in Arabic. It prints on tax invoices and goes into the FTA files. |
| Address | The address printed on tax invoices. |
| Emirate | The emirate of the head office. A branch without its own emirate uses this one. |
| TRN | Exactly 15 digits. Without it the VAT return file and the FTA Audit File cannot be made. |
| Tax agency name / TAN, Tax agent name / TAAN | Only if a tax agency files for you. |

The VAT rate is shown but cannot be changed here: it is part of how the software works out tax.

## VAT rules

Also in **Settings > General**, section *VAT rules*:

- **Tax-free sales code** — the code a tax-free sale gets when nothing else applies (normally ZR, zero rated).
- **Reverse charge on gold purchases** — on when you give your registered gold suppliers a reverse-charge declaration, so their tax-free bills are coded RC.

Ask your tax agent before changing either.

## Tax invoice print

Also in **Settings > General**, *Tax* tab, section *Tax invoice print*: **Print invoices in the FTA tax-invoice layout**. It is **off** by default, and invoices, credit notes and bills print in your existing layout. Switch it on when your tax agent or the FTA requires the full tax invoice: the prints then show the tax-invoice particulars (Tax Invoice title by tax status, seller and buyer TRN and address, date of supply, VAT % per line, AED totals and exchange rate, reverse-charge statement). See *Sales invoices → What a tax invoice shows*.

## Branches

Each branch needs its **emirate** (Classic *Branches*, Panel *Branches*). Sales are reported in the VAT return box of the emirate of the branch that sold (boxes 1a–1g).

## Closing date

The closing date (Settings > General, *Closing date*) is a day and month, for example 31/12. The books are closed up to the last such day that has passed. A transaction dated on or before it can only be added, changed or deleted with the **closing-date password**, and every such change is marked in the audit log. See *Closing the books*.
