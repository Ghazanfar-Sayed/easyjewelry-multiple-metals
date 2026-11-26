# Scheduled reports

**Report Schedules** (Classic *Report Schedules*, Panel *Reports → Report Schedules*; administrators) e-mails reports by themselves, and downloads any of them now.

## Reports

{{scheduled_reports}}

The **Metal ledger** is the Trial Balance's metal sheets: one sheet for each metal (Gold, Silver, Platinum …) — only the metals the chosen branch trades, or every metal without a branch — so grams of different metals are never added together. Each sheet lists every movement of that metal in pure grams: the metal that came in or went out (*Metal in / out / balance*) and the parties' metal account (*Party in / out / balance*), the openings first, then the balance brought forward from before the period, and the totals and closing balances at the end.

Each report is a file: **Excel (.xlsx)**, one sheet per part, **CSV**, or **PDF**. Every file starts with the company (in English and Arabic), its TRN, the report, the period and when it was made. The PDF is a printable table for each part, with the column headings repeated on every page and *Page n of m* at the foot; Arabic names print joined and right to left. A PDF lists at most 10,000 rows of a part; the last line then says how many more there are, and the Excel or CSV file of the same report has every row.

## A schedule

**New schedule**: a name, the report, how often, the file type, who receives it (up to 10 e-mail addresses) and, if you like, one branch.

| How often | The period it covers | When it is sent |
| --- | --- | --- |
| Weekly | Monday to Sunday of last week | Every Monday at 07:00 |
| Monthly | Last month | The 1st of each month at 07:00 |
| Quarterly | The last VAT period (Settings: VAT period) | The day after each VAT period ends, at 07:00 |
| Annually | Last year | 1 January at 07:00 |

**Run now** sends the report of the last complete period straight away. **Pause** stops a schedule without deleting it. Every report sent is kept on the server and noted in the System Audit Log; a report that cannot be sent opens a system alert.

## Download a report now

Choose the report, any dates, a branch and the file type (Excel, CSV or PDF), and click **Download**. Every file downloaded is noted in the System Audit Log with its SHA-256 checksum.

## Export from a report page

Every report page of the Panel has an **Export** button next to *Print*: **Excel (.xlsx)**, **CSV** or **PDF** of exactly what the page shows — the same columns, every row of the filters you set (not only the page on screen) and the totals. This covers the VAT registers, the VAT Report and VAT Return, the FTA Audit File summary, the Trial Balance, General Ledger, Balance Sheet, Assets & Liabilities, Profit & Loss, Corporate Tax, the sales and purchase reports, the stock reports, party and account balances and statements, and both audit logs. In Excel the figures are numbers (with their unit, e.g. *g* or *AED*), so they can be added up.

Only someone who may open a report can export it, and every export is noted in the System Audit Log (*File · Exported*) with the report, its period, the file type and the file's checksum.

The Classic report pages have their own *Copy / CSV / Excel / PDF / Print* buttons above the list.
