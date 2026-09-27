# Brief: transactional forms in Filament (phase 3)

Read `FILAMENT_GUIDE.md` first (Filament 5 API, access rules, testing), then this file.
Project: `D:\laragon\www\ej-laravel`. Legacy source: `D:\laragon\www\ej`. Ported Laravel code
(the exact queries/rules you must reproduce): `app/Http/Controllers/Pages/*Controller.php`
(`index()` shows what the form preloads, `store()` is the save logic) and
`resources/views/pages/*.blade.php` (the legacy HTML + inline JavaScript that holds the
calculations). The list-only resources already exist (e.g. `app/Filament/Resources/Invoices`),
with `LegacyList` helpers and `app/Services/Deletion/LegacyDeleter.php`.

## What to build

For each assigned document type: add **Create** and **Edit** pages to the existing list resource
(or create the resource when none exists), with a Filament form that reproduces the legacy entry
page, and save logic that performs exactly the same database writes as the ported `store()`.

- Pages: `Pages/CreateX.php` extends `CreateRecord`, `Pages/EditX.php` extends `EditRecord`; register
  them in `getPages()`; add `CreateAction` to the list header and `EditAction` to row actions
  (replace the URL action that pointed at the legacy edit page; keep Print/View URL actions).
- Save logic: override `handleRecordCreation(array $data)` / `handleRecordUpdate(Model $record, array $data)`
  (wrap in `DB::transaction`) and copy the ported `store()` body, mapping the form state to the
  legacy `$_POST` names. Do NOT call the legacy controllers. Header numbers (tbl_invoice_number /
  tbl_bill_number per branch), barcode `available/out_type/out_ref_id` updates, non-barcode stock
  (`tbl_item_nonbarcode`), fix-metal rows for hedged documents, payment rows
  (`tbl_transaction_currency`), audit (`recordInvoiceAudit`) and redirects (invoice → print page)
  must all be reproduced.
- Form layout: mirror the legacy page top to bottom — header selects (type Fix/Unfix, hedge, tax,
  term, salesman, party with balance display, currency, exchange rate, metal oz/g rates), a
  **Repeater** for line items, a Repeater for payments where the legacy had payment rows, and the
  totals block (subtotal, VAT, round-off, total, credit …).
- Calculations: every legacy JavaScript formula (unit making, total making, subtotal, VAT per line,
  totals, rounding, metal rate ↔ oz/g conversion, purity × weight = pure weight) becomes a reactive
  Filament rule: `->live(onBlur: true)` on inputs, `->afterStateUpdated(fn (Get $get, Set $set) => ...)`
  recomputing dependent fields, totals as `->disabled()->dehydrated()` fields or `Placeholder`s
  computed with `Get`. Put the formulas in one static class per document
  (e.g. `App\Filament\Support\InvoiceMath`) so create/edit/wholesale share them. Recompute on the
  server in `mutateFormDataBeforeCreate/Save` so the stored totals never depend on the browser.
- Item picking: legacy `getavailableitems()` built one `<select>` mixing barcodes (`value=id`),
  barcodeable item codes (`0<item id>`) and non-barcode items (`00<item id>`). Use a searchable
  `Select` with `getSearchResultsUsing` over `tbl_item_barcode` (available=0, layaway=0,
  soldtoshopify=0, branch scoped) + items, `getOptionLabelUsing`, and `afterStateUpdated` that
  fills description, purity, quantity, weights from the barcode/item like the legacy JS did.
  Barcodes already used in another line must be rejected (legacy prevented duplicates in JS).
- Sub-details (purchases/openings/returns that CREATE barcodes — legacy `modalentersubdetails`):
  for barcodeable items each line has a quantity; the legacy modal captured per-piece gross
  weight, tag weight, remarks and location. Reproduce as a nested `Repeater` ("pieces") inside the
  line Repeater whose row count follows the quantity, or as an `Action` on the line opening a modal
  with that repeater; saved rows go to `tbl_item_barcode` exactly like `store()` (barcode =
  `generatebarcode(insertGetId)`).
- Edit pages: `mutateFormDataBeforeFill` must load lines/payments/pieces like the legacy edit page's
  JavaScript prefill (see the ported edit controller `index()`), and `handleRecordUpdate` must
  reverse the old document effects before re-applying (the legacy edit pages delete details and
  re-insert; copy that order exactly, including barcode release / `validateeditanddeletein` guards).
- Branch: the form takes the branch from `?branch=` (create) or the record (edit); a user with
  branch 0 chooses it in a `Select` at the top (legacy "choose branch" modal). `validatepermission()`
  semantics apply (a branch user cannot use another branch).
- Party balance display (legacy `includes/partybalance.php` + `ajaxgetpartybal`): show metal and
  currency balances of the selected party via `fetchpartbal()` in `Placeholder`s that update when
  the party changes.
- Keep integer codes and legacy column names. Numeric precision from `cfg('weight_accuracy')`,
  `cfg('amount_accuracy')`, `cfg('exchange_rate_accuracy')`; VAT from `cfg('vat_rate')`.
- Role 2 (salesman) restrictions from the legacy page (date read-only, own branch only, salesman =
  self) must hold.
- Remove the corresponding entry from `AdminPanelProvider::LEGACY_LINKS`? **No** — report which
  labels can be removed; the coordinator edits the provider.
- Navigation: resources stay in their existing group; `$navigationIcon = null` (groups carry icons).
- Files you may create/edit: your assigned resource folders under `app/Filament/Resources`,
  `app/Filament/Support/*Math.php`, `app/Filament/Support/ItemPicker.php` (if you are the invoice
  agent, others may reuse it — check before creating). Nothing else.

## Testing

Render create and edit pages (real ids) as in the guide — 200 and no `Exception|Undefined`.
Additionally exercise the save logic **without keeping data**: write a scratchpad PHP script that
bootstraps the app (`require vendor/autoload.php; $app = require bootstrap/app.php; $kernel->bootstrap();`),
starts `DB::beginTransaction()`, logs in the test admin (`app()->instance('request', Request::create('/')); Auth::login($user)`),
builds the page component with Livewire's test helpers
(`Livewire\Livewire::test(CreateInvoice::class, ['branch' => 1])->fillForm([...])->call('create')->assertHasNoFormErrors()`)
— Livewire testing works in-process in a plain script when `$app->instance('env','testing')` is set —
then asserts the expected rows (invoice, details, barcode flags, payments, number increment) and
finally `DB::rollBack()`. If the Livewire test helper cannot be made to run, call your
`handleRecordCreation` logic directly with a hand-built `$data` array inside the transaction and
assert the rows. Report exactly what was verified.

## Final report

Files created/edited; per document: legacy behaviours reproduced, calculations implemented,
anything not reproduced and why; test results (rendered pages, save-logic assertions);
LEGACY_LINKS labels that can now be removed.
