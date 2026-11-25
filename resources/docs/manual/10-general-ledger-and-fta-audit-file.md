# General ledger and FTA Audit File

## General ledger

**General Ledger** (Classic *Reports → General Ledger*, Panel *Reports → General Ledger*) lists every posting of the period, account by account: the balance at the start, each transaction with its date, description, party, document and running balance, and the closing balance. It is the Trial Balance line by line, so the two always agree. Filter by dates, branch and account.

## Account numbers

Like QuickBooks, every account can have an **account number**: the list, the pickers, the Chart of Accounts, the account statement, the Trial Balance and the General Ledger show it before the name ("1010 · Cash").

- Type it in **Account No.** when you add or edit an account (Classic *Accounts → View Accounts*, Panel *Accounts → View Accounts*). It is optional, up to 20 letters, digits, dots or dashes, and no two accounts can have the same number.
- The accounts the software keeps itself — VAT Payable 2200, Sales — Metal 4000, Purchases — Metal 5000, Round Off 6900 and the others, one control account per party type (Retail 1201, Business 1202, …) and Shareholders 3100 — always have a number. An administrator can change them on **Account Numbers** (Classic *Accounts → Account Numbers*, Panel *Accounts → Account Numbers*).
- **Number accounts** on the same page suggests a number for every account that has none, by its type: 1xxx assets (banks 1010…, current assets 1110…, fixed assets 1510…), 2xxx liabilities, 3xxx equity, 4xxx income, 6xxx expenses. Untick or change any of them, then click **Number the ticked accounts**. Nothing is numbered until you confirm, and an account that has a number keeps it.

The General Ledger and the FTA Audit File use the number as the account ID. An account without a number keeps its old ID, `ACC-` and its record number, so a ledger is valid either way.

## FTA Audit File

The FTA can ask for an **FTA Audit File** (FAF) during a tax audit. Open **FTA Audit File** (Classic *VAT → FTA Audit File*, Panel *VAT Reports → FTA Audit File*), choose any period and check the summary:

- the company block (names, TRN, tax agent, software version);
- the number of purchase lines, sales lines and ledger lines, with their values and VAT;
- the **self-check**.

When the self-check passes, click **Download FAF (.csv)**. If it finds a problem — a missing TRN or Arabic name, a ledger that does not balance, a line without a tax code — the file is not made and the page says what to fix.

Every file you download is kept by the software with its fingerprint, and the download is recorded in the System Audit Log, so you can prove later which file you gave the auditor.
