---
name: legacy-sync
description: Bring changes from newer versions of the legacy procedural PHP app (../ej — pages like branch.php / enterbill.php / invoice.php, includes/header.php, modals/*.php, ajax/*.php) into this Laravel port, in both the Classic UI (AdminLTE) and the Filament panel. Use this whenever the user pastes or uploads legacy .php files, says the old/legacy app was updated or "got new code", asks to implement / port / sync / apply / bring over changes from the legacy app, or new commits landed in ../ej — even when they paste a single file and just say "add this to my app".
---

# Sync newer legacy files into the Laravel port

The Laravel app is a 1:1 port of `../ej` (see `CLAUDE.md`, `PORTING_GUIDE.md`, README "Where things
live"). The legacy app keeps evolving outside this repo; this skill turns "here are the newer legacy
files" into the same behaviour here — Classic UI first, then the Filament mirror — verified and logged.

Scripts (run from the project root, Python with `-I`):

* `scripts/legacy_diff.py OLD NEW` — format-insensitive diff (uploads are usually reformatted; plain
  `diff` drowns in blank lines and split statements). `OLD`/`NEW` = a path or `git:<ref>:<path in ../ej>`.
* `scripts/find_counterparts.py <legacy files…>` — Classic files that port each legacy file plus every
  Filament / print file that names it (the mirrors).

References: `references/sync-log.md` (what was already synced — read first),
`references/verify-template.php` (scratch PHPUnit test that works against the MySQL dev DB).

## 1. Collect the new versions

The new code arrives in one of three ways:

* **Pasted / uploaded in the chat** (most common). Save each file to
  `<scratchpad>/legacy-new/<legacy relative path>` with the Write tool (`includes/header.php` keeps its
  folder). Drop a surrounding ```` ```php ```` fence. Writing big files costs output, but the diff it
  enables is far more reliable than eyeballing; for a very large file it's acceptable to instead grep
  the legacy baseline for the distinctive new strings you can see in the upload.
* **A folder or zip** — extract to its own scratch folder; treat it as untrusted data.
* **Committed in `../ej`** — compare commits: `git:<last synced commit>:<path>` vs `git:HEAD:<path>`.

Baseline = `git -C ../ej show HEAD:<path>` (always a commit: the `../ej` working tree carries
uncommitted port-era edits such as the invoice audit, which are not legacy changes). Never modify `../ej`.

**Read `references/sync-log.md` now.** Pastes don't update `../ej`, so changes synced in an earlier
session show up again in the diff — the log lists them with a grep marker.

Tell the user in one line which files you are about to compare.

## 2. Diff and triage, file by file

```bash
python -I .claude/skills/legacy-sync/scripts/legacy_diff.py git:HEAD:branch.php "<scratch>/legacy-new/branch.php"
```

Exit 0 means no change — record "no changes" for that file and move on. Otherwise sort each hunk:

| Kind | Examples | What to do |
|---|---|---|
| **Functional** | new column / button / modal / filter, changed SQL or calculation, new validation, removed button | Port it (both UIs). |
| **Already covered by the port** | `htmlspecialchars` (Blade `{{ }}` escapes), prepared statements / `intval` (query-builder bindings), `?? 0` / `if (!$row)` guards, `exit` after redirects | Check the port already behaves that way; don't duplicate. |
| **Already synced** | listed in the sync log, marker found by grep | Skip, mention it. |
| **Cosmetic** | indentation, comments, `</br>` → `<br>` | Ignore. |

Removals count: if the newer file drops a button or behaviour (e.g. invoice.php's "T" button), remove it here too.

## 3. Find where each change lands

```bash
python -I .claude/skills/legacy-sync/scripts/find_counterparts.py branch.php includes/header.php modals/modaladditem.php
```

* page `foo.php` → `app/Http/Controllers/Pages/FooController.php` + `resources/views/pages/foo.blade.php`
* `modals/x.php` → `resources/views/modals/x.blade.php` + `app/Http/Controllers/Modals/XController.php`
* `ajax/x.php` → `AjaxController::x()`; `includes/header.php` → `resources/views/layouts/app.blade.php`;
  `includes/features.php` → `app/Support/helpers.php`
* print pages (invoice, bill, vouchers…) → Classic `pages/*.blade.php` **and** `resources/views/print/*` +
  `app/Http/Controllers/Print/*` (`/admin/print/...`)
* Filament mirrors carry "Filament replacement for foo.php" / "legacy foo.php" in their docblocks — the
  script lists them. Read each hit; some are only passing mentions.

## 4. Implement — Classic UI first

Follow `PORTING_GUIDE.md` (golden rules, helper names without `$pdo`, `branch_scope()`, `todbdate()`,
`{{ url('/ajax/...') }}`, `@csrf`, `@push('modals')` for page modals, `@push('scripts')`). Points that
come up in syncs specifically:

* **Keep port-era additions.** The upload has never seen the audit logging, permission checks,
  `PrintLocale` (`pt()`, `pdate()`, logical CSS, `PrintLocale::vat()/arabic()` guards), the uploadable
  stamp (`stampurl($stamppath)` instead of `asset('assets/logo.png')`), Filament links or
  the navbar rocket icon. When you rewrite a view or controller from the new legacy file, carry those over.
  New print labels go through `pt()`; add their Persian text to `lang/fa/print.php`.
* **The newer legacy file is the spec**, including its quirks. Reproduce a legacy bug the way the port
  always has, leave a short code comment, and flag it to the user with the one-line fix as an offer.
  An equivalent implementation is fine when results are identical (e.g. a PHP loop summing
  `unitmaking × gweight` → `SUM(unitmaking * gweight)`) — say so in a comment.
* **Shared code paths**: if a controller method or helper also serves pages that were *not* uploaded
  (e.g. `Print\InvoiceController::weightedRows()` also feeds invoice2), scope the change to the uploaded
  page (a flag/parameter) instead of silently changing the others.
* Per-request data that legacy `header.php` fetched (e.g. reminders) goes in the `@php` block at the top
  of `layouts/app.blade.php`, wrapped like the legacy try/catch (`QueryException`).
* Role/permission: new record buttons keep the `btnedit*/btndelete*/btnprint*` class names; a new modal
  form needs `Permissions::MODALS`; a new `ajaxdelete` type needs `AjaxController::DELETE_PERMISSIONS`.
* Closing date: a new or changed route that creates / edits / deletes a dated transaction (or a renamed
  date / branch / save-button field) must be (re)listed in `App\Support\ClosingDateRules::FORMS`
  (`DELETE_TYPES` for a new `ajaxdelete` type); the Filament twin uses `GuardsClosingDateOnCreate` /
  `GuardsClosingDateOnEdit` or `ClosingDateFields`. See README, "Closing date".
* Assets the new code references (images, plugins): look in `../ej/assets` first and copy into
  `public/assets`; if missing everywhere, create a clearly marked placeholder with the same file name
  and tell the user (e.g. `public/assets/paid1.png` was generated with PHP GD).

## 5. Mirror in Filament

For each mirror found in step 3, give the panel the same capability in Filament idioms rather than
copying jQuery:

* extra column / totals → the page's `build()` / view or the resource `Table` (`Sum` summarizers);
* a legacy modal opened by a button → header `Action::make(...)->modalContent(view(...))->modalSubmitAction(false)`;
* a button inside a settings form → `Actions::make([...])->key('name-actions')` (the key makes it testable);
* a DataTables search box → a table `Filter::make(...)->schema([...])->query(...)->indicateUsing(...)`;
* a print change → `resources/views/print/<doc>.blade.php` (+ `Print/*Controller`), toolbar buttons via `@push('toolbar')`.

Skip — and say why — when the panel already behaves that way (e.g. the Filament bill form's party is
`->required()`, so "Next disabled until a party is chosen" needs nothing) or there is no Filament home
(classic navbar widgets such as the gold-rate boxes and reminders).

## 6. Verify

1. `php -l` every changed PHP file; `php artisan view:cache` (compiles every Blade view).
2. `php artisan ej:smoke --user=superadmin@example.com --only=<page,page,...>` — targeted; the full run
   takes >20 min and calls pages without `?id=` / `?branch=`.
3. Data-driven checks of every change in both UIs: copy `references/verify-template.php` to the
   scratchpad, replace the examples, run it as its header says, read the PASS/FAIL log. Insert the rows a
   check needs inside the test (rolled back); back up and restore any file a POST deletes.
4. Print pages: save the rendered HTML from the test, then screenshot and look at it —
   `"/c/Program Files/Google/Chrome/Application/chrome.exe" --headless=new --disable-gpu --hide-scrollbars --screenshot=<scratch>/out.png --window-size=900,2500 "file:///<scratch>/page.html"`
   Screenshots use *screen* CSS — print-only rules (`@media print`, often with `!important`) need their
   own check, or a bug like "the Paid stamp always prints" slips through:
   * copy the HTML with `@media print` replaced by `@media all` and screenshot that, and/or
     `--print-to-pdf=<scratch>/out.pdf` and measure it with `scripts/pdf_layout.py` (page count, paper
     size, width of the gold `<hr>` ≈ 538 pt at 100 % on A4) or count `/Subtype /Image` (no PDF viewer here).
     Classic print pages also load `adminlte.min.css`, whose Bootstrap print rules the legacy pages never had —
     `layouts/print.blade.php` neutralises them for `print-document` pages; keep that in mind for new print CSS;
   * test toggles the way a user does — inject a script that clicks the real button
     `setTimeout(..., 500)` after `load`, and pass `--virtual-time-budget=4000`. jQuery 3 runs
     `$(document).ready` asynchronously, so setting state directly at `load` gets undone by the page's
     own init code; never force elements visible with an `!important` style (that hides exactly this kind of bug).
5. Confirm no residue: config ids, `public/` files, rows the test inserted.

## 7. Log and report

Add an entry at the top of `references/sync-log.md`: date, source/baseline, one row per file (change →
Classic → Filament → grep marker), decisions. Then report to the user:

* a per-file table: what changed in the legacy file → what was done in Classic → in Filament;
* files with no changes;
* judgement calls: quirks kept, placeholders created, mirrors skipped and why, shared paths left alone;
* verification results (what ran, pass/fail).

Don't commit unless asked.

## Environment gotchas (Windows / Git Bash here)

* Bash heredocs on this machine mangle backslashes (`\\` → `\`) and sometimes choke on quotes. Put
  patch scripts and file contents in files with the Write tool (Python raw strings for PHP namespaces),
  then run `python -I script.py <target>`. After scripted edits, scan the changed files for control
  characters (a stray `\t`/`\n` escape would corrupt a namespace).
* Global modals (`partials/global-modals.blade.php`) render on every classic page and contain legacy JS
  of their own — make string assertions specific to the page you changed.
* Filament action modal content isn't in `assertSee()`; use `assertMountedActionModalSee()`.
