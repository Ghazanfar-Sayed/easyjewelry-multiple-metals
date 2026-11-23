# System alerts

Administrators see a warning sign in the top bar with the number of **system alerts** that need attention, and receive an e-mail when one opens (again every 7 days while it stays open). Click the sign for the **System Alerts** page (Classic *System Alerts*, Panel *System Alerts*).

## What is checked

Every morning, and whenever you click **Check now**:

| Alert | When it opens | How it closes |
| --- | --- | --- |
| No backup | No backup for more than two days (or twice the backup frequency). | The next backup. |
| Backup failed / failed its check | A backup could not be made, or the nightly check found it damaged. | The next good backup / check. |
| VAT return due | A VAT period has ended and its return is not marked as filed: *due by* the 28th day after the period, then *overdue*. | Mark the return as filed on the VAT Return page. |
| VAT return reopened | An administrator reopened a filed VAT return; its period is unlocked. | Correct the books, then mark the return as filed again. |
| No closing date | The company has a TRN but no closing date. | Set a closing date in Settings > General. |
| FTA Audit File | The FTA Audit File of the last VAT period fails its self-check (for example no TRN or Arabic name). | Fix what it lists. |

An alert closes by itself once its cause is fixed; closed alerts stay on the page for 30 days. **Dismiss** takes an open alert off the count in the top bar without closing it.
