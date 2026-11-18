# Backups

Open **Settings > Backup** (Classic *Backup*, Panel *Settings → Backup*).

## How backups are made

- A backup is made every *frequency* hours (set on the page) and kept on the server, with the date and time in its name.
- Every backup is **encrypted**: only Easy Jewelry with your backup key can open it. Keep a copy of the key (`BACKUP_KEY`, or the application key when none is set) somewhere other than the server — without it a backup cannot be restored.
- When a backup e-mail is set, each backup is e-mailed to it (encrypted). A backup too big for e-mail stays on the server and the e-mail only says it was made.
- Daily backups are kept 30 days; the first backup of each month is kept 5 years. Backups you make by hand, backups you upload, backups taken before a restore and year archives are always kept.

## The list of backups

The page lists every backup with its date, size, number of rows, and whether it was **verified**. Every night the newest backup is checked: the file is unchanged (its fingerprint), it can be decrypted, and it holds every table and row it should. **Verify** checks one now; **Download** gives you a copy.

**Back up now** makes a backup straight away. **Download a backup now** makes one and downloads it.

## Restoring a backup

Only an administrator can restore, on either Backup page (Classic or panel): **Restore** on the backup in the list, then your password and the word RESTORE. Every table is replaced with the backup, so everything saved since then is replaced. A backup of the data as it was just before is taken first (it appears in the list as *prerestore*), so a restore can be undone by restoring that one.

If the backup was made by an older version of Easy Jewelry, the database changes of the newer versions are applied right after the restore, and the message says how many. A backup made by a newer version than this site cannot be restored: update this site first.

The upload and the restore are recorded in the **System Audit Log** (area *Backup*): who, when and which file. A restore replaces the log too, with the one in the backup; the restore itself is written after it, and the log as it was is kept in the *prerestore* backup.

## Restoring from a backup file

To bring back a backup you downloaded earlier — from this site, or from another site running Easy Jewelry (for example to move to a new server) — an administrator uploads it first:

1. On the Backup page, use **Upload a backup** (Classic: the *Upload a backup* box; panel: the **Upload a backup** button at the top).
2. Choose the backup file (`.ejbk`). The largest file you can upload is shown under the field; it is the smallest of the server's upload limits (PHP `upload_max_filesize` and `post_max_size`) and `BACKUP_UPLOAD_MAX_MB` (64 MB unless set).
3. **Backup key** — only for a file made on another server. A backup is encrypted with the key of the server that made it: enter that server's `BACKUP_KEY`, or its application key (`APP_KEY`) when it had no `BACKUP_KEY`. The key is used only to open this file; it is never stored or written to any log. Leave it blank for a backup of this site.
4. **Upload and check.** Nothing is restored yet. The file is checked like **Verify** does: that it is an Easy Jewelry backup, that it opens with the key, that it is complete (every table with its rows, and its end mark) and that it is a backup of this app and not of a newer version. If anything is wrong, the message says what: a wrong key, a damaged file, a file that is not a backup of Easy Jewelry, a backup of a newer version, or a file that is already in the list.
5. The backup appears in the list as **uploaded**, with its file name and the date it was made. A file from another server is now kept encrypted with this site's key, so it can be downloaded, verified and restored like any other backup.
6. Press **Restore** on it, with your password and RESTORE, as above.

## Archiving a year

Once a year has ended and its VAT returns are filed, **Archive a year** (administrators) keeps, read-only on the server: the year's FTA Audit File, the files of its filed VAT returns and a backup, with a list of their fingerprints. The FTA can ask for records of the last five years.

On either Backup page (Classic: the *Archive a year* box; panel: the **Archive a year** button at the top), choose the year — last year back to ten years ago — and confirm. A year is archived once; its backup then appears in the list as **archive** with the year, and the archive is written in the **System Audit Log**.

The software never deletes records by itself: invoices, logs and VAT returns of past years stay available, and the FTA Audit File can be made for any past period.
