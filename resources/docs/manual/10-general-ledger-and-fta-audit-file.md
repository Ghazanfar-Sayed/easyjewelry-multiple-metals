# General ledger and FTA Audit File

## General ledger

**General Ledger** (Classic *Reports → General Ledger*, Panel *Reports → General Ledger*) lists every posting of the period, account by account: the balance at the start, each transaction with its date, description, party, document and running balance, and the closing balance. It is the Trial Balance line by line, so the two always agree. Filter by dates, branch and account.

## FTA Audit File

The FTA can ask for an **FTA Audit File** (FAF) during a tax audit. Open **FTA Audit File** (Classic *VAT → FTA Audit File*, Panel *VAT Reports → FTA Audit File*), choose any period and check the summary:

- the company block (names, TRN, tax agent, software version);
- the number of purchase lines, sales lines and ledger lines, with their values and VAT;
- the **self-check**.

When the self-check passes, click **Download FAF (.csv)**. If it finds a problem — a missing TRN or Arabic name, a ledger that does not balance, a line without a tax code — the file is not made and the page says what to fix.

Every file you download is kept by the software with its fingerprint, and the download is recorded in the System Audit Log, so you can prove later which file you gave the auditor.
