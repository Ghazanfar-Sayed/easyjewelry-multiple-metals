# Brief: reports, document views and print pages in Filament (phase 4)

Read `FILAMENT_GUIDE.md` first, then this file. Project `D:\laragon\www\ej-laravel`; legacy source
`D:\laragon\www\ej`; the ported (classic) Laravel pages are in `app/Http/Controllers/Pages` +
`resources/views/pages` — they hold the exact queries and calculations to reproduce.

**The classic UI stays.** Never delete, stub or redirect the classic routes/controllers/views. You add
Filament pages next to them. If you fix a real bug, apply the same fix to the classic page too and say so.

## Page types

- **Report page**: `Filament\Pages\Page` in `app/Filament/Pages/Reports/` (group 'Reports' unless the
  legacy sidebar put it elsewhere), `$navigationIcon = null`, `canAccess()` via `LegacyAccess::allows('<legacy page>')`.
  Filters (date range, branch, party …) as a header form (`InteractsWithSchemas` + a `form()` schema
  with `->live()` fields, or a header `Action` with a modal), data as a Filament **table** where the legacy
  page was a list (use `Filament\Tables\Concerns\InteractsWithTable` + `HasTable` on the page, query via
  `->records(fn () => ...)` for computed arrays or an Eloquent/Query builder, summarizers for footers) or
  as an **infolist/Blade** section for figure blocks. Keep every column, total and grouping of the legacy
  page. Legacy DataTables export → `Filament\Actions\Exports` is NOT required; provide a "Print" header
  action that opens the page with `?print=1` rendering a clean table (or skip if the table has none).
- **Document view page**: `ViewRecord` page on the existing resource (`Pages/ViewX.php`, route `/{record}`),
  with an infolist (`Filament\Infolists\Components\*` + `Filament\Schemas\Components\Section/Grid`) or a
  custom Blade view under `resources/views/filament/resources/<x>/view.blade.php`
  (`<x-filament-panels::page>` wrapper; see `resources/views/filament/resources/invoice-audit/view.blade.php`
  for the style of a custom page). Replace the "View" URL action in the resource table with `ViewAction`.
  Header actions: Edit (when the edit page exists and the legacy allowed it), Print (opens the print page
  in a new tab), the legacy "attachments" listing (download links from `storage/app/private/attachments/<folder>/<id>`
  via `url('/downloadattachment?file=<id>/<name>&type=<n>')`).
- **Print page**: a stand-alone Blade view (no panel chrome) reachable at
  `/admin/print/<document>/{id}` through a route you add in `routes/filament-print.php` (create it and
  register it in `routes/web.php` ONLY by appending `require __DIR__.'/filament-print.php';` at the end)
  guarded by the `auth` middleware and the same permission checks as the legacy print page. Layout:
  Tailwind via the CDN `<script src="https://cdn.tailwindcss.com"></script>` is NOT allowed (offline
  printing); write plain CSS in the view instead (A4, `@media print`), reproduce the legacy print layout
  (logo, company TRN, party block, item table, totals, amount in words via `NumberFormatter`, footer,
  KYC page where the legacy had one). Record the "Printed" audit event exactly where the legacy did.

## Rules recap

- Reproduce legacy queries/conditions exactly (branch sentinels via `branch_scope()`/`branch_sql()`,
  `fetchpartbal`, `fetchaccountbal`, `number_format` with `cfg('amount_accuracy')` etc.).
- Filament 5 API only — check `vendor/filament` when unsure; `Placeholder` is deprecated, use `TextEntry`.
- Never mix inline `@php(...)` with `@php ... @endphp` in one Blade file.
- New files only in your assigned folders (`app/Filament/Pages/...`, `app/Filament/Resources/<X>/Pages`,
  `resources/views/filament/...`, `routes/filament-print.php`). Report `LEGACY_LINKS` labels to remove.
- Test: render every page (own cookie jar, `--max-time 300`, sequential) with realistic query params /
  real ids; for print pages compare the rendered figures with the legacy page output for the same id.
