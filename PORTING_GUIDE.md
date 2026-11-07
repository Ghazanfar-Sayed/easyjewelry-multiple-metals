# Easy Jewelry → Laravel porting guide

The legacy app lives in `D:\laragon\www\ej` (procedural PHP + PDO + AdminLTE 3 / jQuery).
This project (`D:\laragon\www\ej-laravel`, Laravel 13, PHP 8.3) is a **faithful clone**: same
database tables, same URLs (minus `.php`), same HTML/JS/behaviour. Nothing may be dropped.

## Golden rules

1. **Behaviour parity first.** Keep every query, calculation, condition, message, column,
   button, DataTable option and inline `<script>` of the legacy file. Do not "improve" logic,
   rename form fields, or change JS ids/classes (the global layout JS and other pages rely on them).
2. **Same URLs.** `viewbill.php?id=5` → `/viewbill?id=5`. Links in Blade: `{{ url('/viewbill?id='.$row->id) }}`.
   Query parameters keep their names (`?id=`, `?branch=`, `?fromdate=`…).
3. **No PDO.** Use `DB::table(...)` (query builder) or `DB::select/insert/update/delete/statement`
   with `?` bindings. Never interpolate request input into SQL.
4. **Helpers keep their legacy names, minus the `$pdo` argument.**
   `fetchusername($pdo,$id)` → `fetchusername($id)`; `fetchpartbal($pdo,$id)` → `fetchpartbal($id)`;
   `validatepermission($pdo,$sessionbranch,$branch)` → `validatepermission($sessionbranch,$branch)`;
   `shopifyapicall($pdo,"products.json")` → `shopifyapicall("products.json")`;
   `recordInvoiceAudit($pdo,...)` → `recordInvoiceAudit(...)`, `captureInvoiceState($pdo,$id)` → `captureInvoiceState($id)`.
   Full list: `app/Support/helpers.php`. New helpers: `cfg('vat_rate')`, `todbdate($d)`,
   `branch_scope($query,'branch',$sessionbranch)`, `branch_sql('branch',$sessionbranch)`, `swal_redirect(...)`,
   `chronological_order($query)` / `sort_chronologically($rows)` (the order of every report: oldest first, by date and time),
   `report_datetime($date, $created_at)` (its "Date & Time" column, "02/Nov/2026 10:34 AM").
5. **The "branch = branch" trick.** Legacy code wrote `where branch=".$sessionbranch` where
   `$sessionbranch` is the literal string `branch` (all branches) or an id. Use
   `branch_scope($query, 'branch', $sessionbranch)` (adds `where` only when it is an id), or in raw
   SQL `branch_sql('branch', $sessionbranch)`. The same applies to `$sessionbranchfortblbranch`
   (`id`), `$sessionbranchfortbltm` (`from_branch`), `$sessionroleforsalesman` (`salesman`),
   `$sessionroleforcreator` (`creator`).
6. **Session variables.** `$_SESSION['userid'|'branch'|'role']` → `\App\Support\Legacy::userId()`,
   `::branch()`, `::role()` (or `auth()->user()->userid` …). In controllers extending
   `PageController`, `$this->vars()` returns every legacy global (`sessionbranch`,
   `weight_accuracy`, `amount_accuracy`, `exchange_rate_accuracy`, `vat_rate`, `company_name`,
   `trn`, `usd_aed_rate`, `grams_per_ounce_rate`, `logopicid`, `widelogopicid`, `widelogoarpicid`,
   `branchgetid`, `rowuser`, `api_url`, `access_token`, `openai_api_key`, …). Every Blade view
   automatically receives the same variables (view composer), so `$weight_accuracy`,
   `$sessionbranch`, `$company_name`, `$rowuser` etc. are available in views without passing them.
7. **Dates.** `date("Y-m-d",strtotime(str_replace('/', '-', $x)))` → `todbdate($x)`;
   with a default: `todbdate($request->query('fromdate'), '1970-01-01')`.
8. **Numbers.** Keep `number_format(...)` calls exactly (accuracy from `$weight_accuracy` etc.).
9. **Secrets** (Shopify token/store, OpenAI key, SMTP) come from `config('legacy.*')` / `.env`,
   never hard-coded. Shopify HTTP: use `app(\App\Services\ShopifyService::class)`
   (`get/post/put/delete/graphql/getAll/apiUrl()`), or `Http::withHeaders([...])`. OpenAI: `Http`.
10. **Uploads.** User pictures → `public/assets/userdp/<id>.jpeg`, logos → `public/assets/logo/<id>.png`,
    favicon → `public/favicon.ico`, attachments → `storage/app/attachments/<type>/<record id>/`
    (see `AttachmentController`, already done). Use `$request->file(...)->move(...)` / `Storage`.
11. **Mail** → Laravel `Mail` (PHPMailer is gone).

## Page → controller + view

For a legacy `foo.php` there is already a **stub** `app/Http/Controllers/Pages/FooController.php`
(class name = ucfirst(name)+`Controller`) and `resources/views/pages/foo.blade.php`.
Routes already exist in `routes/web.php`: `GET /foo` → `index()`, and `POST /foo` → `store()` when
the legacy page handled `$_POST`. **Overwrite the stubs; do not rename them or edit routes.**

Controller shape:

```php
namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FooController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $branch = $this->branchFromRequest();            // ?branch=  + validatepermission()
        // …top-of-file legacy queries → query builder…
        return view('pages.foo', compact(...));          // legacy globals are auto-shared
    }

    public function store(Request $request)              // only when the page had isset($_POST[...])
    {
        // one branch per legacy isset($_POST['savexxx']) block; check $request->has('savexxx')
        DB::transaction(function () use ($request) { ... });
        return redirect('/foo?branch='.$branch);         // legacy header("Location: ...")
    }
}
```

* Legacy `header('Location: '.basename($_SERVER['REQUEST_URI']))` → `return back();`
  `header('Location: invoice.php?id='.$id)` → `return redirect('/invoice?id='.$id);`
* Legacy inline `echo '<script>swal("Please try again !","Duplicate ...","error")</script>'` after a
  failed insert → `return swal_redirect('Please try again !', 'Duplicate ...');`
  (the layout renders the popup from the session flash). Catch `Illuminate\Database\QueryException`
  where the legacy code relied on `execute()` returning false (unique key violations).
* `$pdo->lastInsertId()` → `DB::table(...)->insertGetId([...])`.
* `header("Location:index.php")` (permission failure) → `validatepermission(...)` already throws a redirect;
  for custom checks `throw new \Illuminate\Http\Exceptions\HttpResponseException(redirect('/'));`
* Pages that need the branch chooser modal or the Zebra printing scripts:
  `@include('partials.partybalance')` (was includes/partybalance.php) and
  `@include('partials.barcodeprintingsetup')` (was includes/barcodeprintingsetup.php).
* Pages that included `modals/modalentersubdetails.php` add
  `@push('modals') @include('modals.modalentersubdetails') @endpush`.
* `dashboard.php` simply required `dailyreport.php`; its route already points at `DailyreportController`.

View shape (`resources/views/pages/foo.blade.php`):

```blade
{{-- Port of foo.php --}}
@extends('layouts.app')          {{-- or 'layouts.print' for stand-alone print pages --}}
@push('head') <style>…page styles…</style> @endpush
@section('content')
  <div class="content-wrapper"> …exact legacy HTML with Blade loops… </div>
@endsection
@push('scripts')
<script> …exact legacy page JS, with ajax URLs changed to {{ url('/ajax/ajaxedit') }} etc… </script>
@endpush
```

* Use `{{ }}` for plain values and `{!! !!}` only where the legacy output contained HTML
  (badges, `<td>` fragments, `fetchselect*()` option lists, `checkbarcodingstatus*()`).
* Big `while($row = $select->fetch())` loops that echo HTML: fetch the rows in the controller
  (`DB::table(...)->get()`), loop with `@foreach` in Blade. Complex per-row computations may be
  done in the controller (build an array of rows) or in `@php` blocks — parity matters more than purity.
* A legacy page that starts with `<form ... method="post">` wrapping the whole content-wrapper keeps that
  form: `<form method="post" action="{{ url('/foo?branch='.$branch) }}">@csrf …</form>`.
  **Every `<form method="post">` needs `@csrf`.** Multiple submit buttons (`name="savexxx"`) keep their names.
* jQuery AJAX URLs: `/ajax/ajaxedit.php` → `{{ url('/ajax/ajaxedit') }}` (same method + data).
  `ajax/ajaxdeleteattachment.php` → `{{ url('/ajax/ajaxdeleteattachment') }}`. The CSRF header is added globally.
* `<?php echo $_SESSION['userid']; ?>` in JS → `{{ $rowuser->userid }}`.
* `location.href = 'viewbill.php?id='+id` → `location.href = '{{ url('/viewbill') }}?id='+id`.
* Print pages (`invoice`, `invoice1`, `invoice2`, `bill`, `billhedgevoucher`, `billremovedpart`,
  `hedgevoucher`, `voucherc`, `voucherm`, `multipletransfermetal`, `partybalances1`, `updateopening`)
  never used `includes/header.php`: they extend `layouts.print` and reproduce their own auth checks
  (already covered by the `auth` middleware) plus any role/salesman checks they had.
* Printed documents follow Settings > General > Printing (language + country, `App\Support\PrintLocale`):
  declare `@section('print-document', '1')`, print every label through `pt('English text')` and every
  date through `pdate($value, 'd/M/Y')`, use logical CSS (`float: inline-start`, `margin-inline-start`,
  `text-align: end`) and guard UAE tax content with `PrintLocale::vat()` / `showVat()` / `arabic()`.
  See README, "Printed documents: language and country".
* A page / modal / ajax endpoint that creates, edits or deletes a dated transaction must be listed in
  `App\Support\ClosingDateRules::FORMS` (its date, branch and stored document — see the class) so the
  closing date applies; its Filament twin uses `GuardsClosingDateOnCreate` / `GuardsClosingDateOnEdit`
  or `ClosingDateFields`. See README, "Closing date".
* An edit form (page or modal) gets the edit lock and concurrent edit protection (`App\Support\EditGuard`): put
  `<x-edit-guard doc="…" />` inside its `<form>` (`modal` for an edit modal filled by `ajaxedit`, which
  then needs an `EditGuardRules::AJAXEDIT_TYPES` entry) and, unless `ClosingDateRules::FORMS` lists it
  with a `doc`, add it to `EditGuardRules::EXTRA`; a new document type also needs an `EditGuard::DOCS`
  entry (its tables), and its delete type an entry in `EditGuardRules::deleteDocs()` (dated documents
  come from `ClosingDateRules::DELETE_TYPES`, master data from `DELETE_MASTER_TYPES`). Its Filament twin
  uses `GuardsEditConflict` (edit pages) or `EditGuardField::configure()` + `fill()` + `make()` + `guard()`
  (modal actions). See README, "Concurrent edits".
* A form that creates something (page or pop-up) goes into `App\Support\FormOnceRules::FORMS` (its
  route path, what was saved, its list), so a double click on Save saves it once. See README,
  "Double submit".
* A print's stamp image is `stampurl($stamppath)` (the stamp uploaded in Settings > General, else the
  legacy `assets/<$stamppath>.png`), never `asset('assets/logo.png')` directly. See README, "Stamp".

* **Port-era pages with no legacy file** (`/invoicetemplate`) still follow every classic idiom —
  `PageController`, submit-button dispatch in `store()`, hard casts, no FormRequest — but their
  docblock says *port-era feature, no legacy file* instead of *Port of x.php*, so
  `legacy_diff.py` / `find_counterparts.py` are not sent looking for a baseline that does not
  exist. When such a page needs an entry point from a page that **does** have a legacy file (the
  Invoice Templates link in `generalset.blade.php`), mark it
  `{{-- PORT-ERA ADDITION … keep on re-port --}}` and log it in the sync log.

## Roles and permissions on classic pages

Access is no longer decided by role id (see README, *Roles and permissions*). For a new or changed page:
a sidebar entry declares its rule once as a flag in the `$nav` map at the top of the sidebar
(`'viewinvoices' => $page('viewinvoices')`, `$can('<subject>.<action>')`), wraps its markup in
`@if ($nav['<key>'])`, and is placed under the section header of the part of the business it belongs to
(see README, *Sidebar*) with its key added to that `$section` line; record buttons
keep the `btnedit<page>` / `btndelete<page>` / `btnprint<page>` class names (the layout disables them
when the role lacks the action); a new modal form gets its permission in `Permissions::MODALS`; a new
`ajaxdelete` type gets one in `AjaxController::DELETE_PERMISSIONS`. Keep the salesman-only (role 2)
form rules of the legacy code as they are.

## Modals

`modals/foo.php` = optional `if(isset($_POST['savefoo'])) {…}` block + `<form method="post">` modal HTML + JS.

* View: `resources/views/modals/foo.blade.php` (stub exists — overwrite). The form posts to its own
  route: `<form method="post" action="{{ url('/modals/foo') }}" [enctype=...]>@csrf …`.
  Legacy globals (`$weight_accuracy`, `$sessionbranch`, `$rowuser` …) are auto-shared; data the modal
  fetched at the top of the file (`$pdo->prepare("select * from tbl_branch")`) is fetched in the
  view with `@php($branches = DB::table('tbl_branch')->get())` or via the `fetchselect*` helpers.
  Modals are included on every page by `partials/global-modals.blade.php`, so keep them self-contained.
* POST handler: `app/Http/Controllers/Modals/FooController.php` (stub exists, `store()`), route
  `POST /modals/foo` already exists. Redirect with `return back();` (legacy reloaded the same page)
  or `swal_redirect(...)` on failure. Modals whose success redirect went to another page keep that
  (`return redirect('/viewpositions')`).
* `modalattachment` upload is already implemented in `AttachmentController::upload` — only its view is needed.

## AJAX

All `ajax/*.php` scripts are already ported in `app/Http/Controllers/Ajax/AjaxController.php`
(same request field names, same JSON/HTML output). Do not duplicate them.

An endpoint that writes an audit entry (`ajaxupdateinvoicememo`, `ajaxsetpartymetalexchange`)
must stay a *per-edit* endpoint, never a per-keystroke one:

* bind the browser side to `change` (blur / Enter), not to `keyup` or `input` — the legacy files
  used `change keyup`, which wrote one `tbl_*_audit` row for every character typed;
* skip the write and the audit entry server side when the submitted value equals the stored one,
  so a stale or chatty caller cannot flood the log either.

The invoice memo box of `invoice.php` / `invoice2.php` follows this through the shared
`resources/views/partials/memo-autosave.blade.php`.

## Verification checklist per file

1. `php -l` passes for the controller; `php artisan view:cache` (or rendering the page) compiles the Blade.
2. Every `$_POST[...]` / `$_GET[...]` / `$_FILES[...]` of the legacy file has an equivalent `$request->...`.
3. Every table touched by the legacy file is touched the same way (same columns, same conditions).
4. All `.php` links/ajax URLs in the view are converted; no `$pdo`, `$_SESSION`, `header(` or `include` remains.
5. The page renders without exceptions for an admin (branch 0) — test with
   `php artisan tinker` or by requesting it through the local server (`php artisan serve`) with the
   admin test account `admin.test@example.com` / `Test1234!` (cookie jar + CSRF token, see below).

Quick render test from the shell (server running on 127.0.0.1:8765):

```bash
J=/tmp/cj.txt; rm -f $J
curl -s -c $J -b $J http://127.0.0.1:8765/ -o /tmp/l.html
T=$(grep -oE 'name="_token" value="[^"]+"' /tmp/l.html | head -1 | sed -E 's/.*value="([^"]+)"/\1/')
curl -s -c $J -b $J -o /dev/null -X POST -d "_token=$T&member_email=admin.test@example.com&member_password=Test1234!&remember=1" http://127.0.0.1:8765/login
curl -s -b $J -c $J -o /tmp/p.html -w "%{http_code}\n" "http://127.0.0.1:8765/foo?branch=1"
grep -oE "Exception|Undefined|ErrorException" /tmp/p.html | head   # must print nothing
tail -3 storage/logs/laravel.log
```

Reference implementations: `Pages/ViewitemsController.php` + `pages/viewitems.blade.php`,
`Modals/ModaladditemController.php` + `modals/modaladditem.blade.php`, `modals/modaledititem.blade.php`.
