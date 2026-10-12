# Legacy sync log

Newest first. One entry per sync. **Why this file exists:** `../ej` is not updated when the user
pastes newer legacy files into a chat, so `git -C ../ej show HEAD:<file>` stays the *old* baseline and
the next diff of the same file will show these changes again. Before implementing a diff hunk, check
here (and grep the marker) whether it is already ported.

Entry format: legacy file → what changed → where it went (Classic / Filament) → grep marker.

---

## 2026-10-12 — uploads newer than `../ej` HEAD `d7e9530`

Source: 8 files pasted in chat (not committed to `../ej`). Baseline: `git -C ../ej show HEAD:<file>`.

| Legacy file | Change | Classic | Filament / print | Marker to grep |
|---|---|---|---|---|
| `branch.php` | Total Making column (Σ unitmaking × gweight of available barcodes, 0 for non-barcoded); purity (pweight / gweight) on every karat total and the grand total; "Check Purity Accuracy" button + modal (OK / X against 18 → 0.750, 21 → 0.880, 22 → 0.920, 24-995/999/9999 → 1.000) | `Pages/BranchController` (`EXPECTED_PURITY`, `purityMatches()`), `pages/branch.blade.php` | `Filament/Pages/BranchStock` (`purityAccuracy` action), `filament/pages/branch-stock*.blade.php` | `purityAccuracyModal`, `EXPECTED_PURITY` |
| `enterbill.php` | Next disabled until a party is chosen (button `disabled` at load, click guard, `validatebutton()` party check) | `pages/enterbill.blade.php` | not needed — `BillForm` party is `->required()` | `Party must be selected` |
| `enterbillwholesale.php` | `validatebutton()` keeps Next disabled while no party | `pages/enterbillwholesale.blade.php` | not needed (same reason) | `$('#party').val() == null` |
| `generalset.php` | Remove Logo / Wide Logo / Arabic Wide Logo / Favicon buttons (delete file, id → 0; disabled when nothing uploaded); unlink only when the id is set; JS `$(this).val` → `$(this).val()` | `Pages/GeneralsetController` (`REMOVE_LOGO_BUTTONS`, `logoUploaded()`), `pages/generalset.blade.php` | `Filament/Pages/GeneralSettings::removeAction()` (keyed `remove*-actions`) | `remove_logo`, `removeAction(` |
| `includes/header.php` | Navbar: 18K / 21K / 24K rate boxes ("remembered in this browser" → localStorage `ej_rate_18k`…); 3 nearest upcoming reminders (`tbl_reminder`, date ≥ today, "Today" / "1 Day" / "N Days", "No memo", grey "No Reminder" slots, hidden < 1100px). Sidebar unchanged. | `layouts/app.blade.php` | none — the Filament topbar has no legacy rate boxes | `nearest-reminder-btn`, `purity-rate` |
| `invoice.php` | "T" button removed, "Paid" button added (`assets/paid1.png` centred between the two customer messages, toggled with `visibility`); headings QTY / Amount; stamp always `assets/logo.png` (no per-branch logo / logo1); A4 `@page`, page breaks, KYC footer pinned to the bottom of page 2; missing barcode → line weight, missing item → no "K"; dead `if(true)…else` branches dropped | `Pages/InvoiceController`, `pages/invoice.blade.php`, `lang/fa/print.php` (`QTY`) | `Print/InvoiceController::defaultData()` (`missingRowGuards`, invoice2 untouched), `print/invoice.blade.php` | `paidstamp`, `kyc-footer` |
| `viewbills.php` | Numerical filter box (column, =, ≥, ≤, between, Reset) via `$.fn.dataTable.ext.search` | `pages/viewbills.blade.php` | `BillsTable::numericFilter()` | `numFilterCol`, `numericFilter(` |
| `viewinvoices.php` | none (identical after normalisation) | — | — | — |

Decisions / notes:
* `public/assets/paid1.png` was not uploaded — a generated red "PAID" stamp is in place; replace it with
  the legacy image when available (same file name).
* Legacy quirk kept (documented in the view): the viewbills filter's typing formatter uses
  `parts.join('')`, which drops the decimal point while typing. The Filament filter accepts decimals.
* `modals/modalchangedisplaypicture` and `generalbac` still have the old `$(this).val != ""` bug — they were
  not part of this upload.
