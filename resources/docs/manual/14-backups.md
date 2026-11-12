# Backups

Open **Settings > Backup** (Classic *Backup*, Panel *Settings → Backup*).

## How backups are made

- A backup is made every *frequency* hours (set on the page) and kept on the server, with the date and time in its name.
- Every backup is **encrypted**: only Easy Jewelry with your backup key can open it. Keep a copy of the key (`BACKUP_KEY`, or the application key when none is set) somewhere other than the server — without it a backup cannot be restored.
- When a backup e-mail is set, each backup is e-mailed to it (encrypted). A backup too big for e-mail stays on the server and the e-mail only says it was made.
- Daily backups are kept 30 days; the first backup of each month is kept 5 years. Backups you make by hand, backups taken before a restore and year archives are always kept.

## The list of backups

The page lists every backup with its date, size, number of rows, and whether it was **verified**. Every night the newest backup is checked: the file is unchanged (its fingerprint), it can be decrypted, and it holds every table and row it should. **Verify** checks one now; **Download** gives you a copy.

**Back up now** makes a backup straight away. **Download a backup now** makes one and downloads it.

## Restoring a backup

Only an administrator can restore, on the panel's Backup page: **Restore** on the backup, your password and the word RESTORE. Every table is replaced with the backup, so everything saved since then is replaced. A backup of the data as it was just before is taken first, so a restore can be undone.

## Archiving a year

Once a year has ended and its VAT returns are filed, **Archive a year** (administrators) keeps, read-only on the server: the year's FTA Audit File, the files of its filed VAT returns and a backup, with a list of their fingerprints. The FTA can ask for records of the last five years.

The software never deletes records by itself: invoices, logs and VAT returns of past years stay available, and the FTA Audit File can be made for any past period.
