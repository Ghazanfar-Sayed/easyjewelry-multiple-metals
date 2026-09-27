# Brief for porting agents

You are porting part of a legacy procedural PHP app (`D:\laragon\www\ej`) into an existing Laravel 13
project (`D:\laragon\www\ej-laravel`). The framework, layout, helpers, models, routes, ajax endpoints
and STUB controllers/views already exist. Your job is to replace the stub controller + Blade view (or
modal view + modal controller) of each file assigned to you with a **faithful port**.

## Read first (in full)

1. `D:\laragon\www\ej-laravel\PORTING_GUIDE.md`
2. Reference implementation: `app\Http\Controllers\Pages\ViewitemsController.php`,
   `resources\views\pages\viewitems.blade.php`, `app\Http\Controllers\Modals\ModaladditemController.php`,
   `resources\views\modals\modaladditem.blade.php`, `resources\views\modals\modaledititem.blade.php`
3. Skim: `app\Support\helpers.php` (function list), `app\Support\Legacy.php`,
   `app\Http\Controllers\Pages\PageController.php`, `resources\views\layouts\app.blade.php`,
   `resources\views\layouts\print.blade.php`, `resources\views\partials\global-modals.blade.php`
4. Legacy `D:\laragon\www\ej\includes\header.php` lines 1-190 (the variables pages rely on:
   `$sessionbranch`, `$sessionbranchfortblbranch`, `$sessionbranchfortbltm`, `$branchgetid`,
   `$sessionroleforsalesman`, `$sessionroleforcreator`, `$rowuser`) and `config\main.php`.

## Rules

- Port EVERYTHING in each file: every query, every `isset($_POST[...])` branch, every HTML element,
  every inline `<script>`/`<style>`. Do not summarise, simplify, "clean up" or drop anything.
  Preserve element ids/names/classes exactly — page JS and the global layout JS depend on them.
- Read each legacy file completely (use offset/limit for big files) before writing its port.
- `DB::table()` / `DB::select()` with `?` bindings; never `$pdo`. Remove the leading `$pdo` argument
  from helper calls (`fetchusername($pdo,$x)` → `fetchusername($x)`). Use `branch_scope($q,'col',$v)`
  or `branch_sql('col',$v)` for the legacy `where branch = branch` sentinel trick.
- `$_SESSION['userid']` → `\App\Support\Legacy::userId()`; `['branch']` → `Legacy::branch()`;
  `['role']` → `Legacy::role()`. In Blade `$rowuser` (auth user), `$weight_accuracy`, `$amount_accuracy`,
  `$exchange_rate_accuracy`, `$vat_rate`, `$company_name`, `$trn`, `$sessionbranch`, `$branchgetid`,
  `$usd_aed_rate`, `$grams_per_ounce_rate`, `$logopicid`, `$widelogopicid`, `$widelogoarpicid`,
  `$api_url`, `$access_token`, `$openai_api_key` are always available (view composer).
- Every `<form method="post">` gets `@csrf`. Legacy inline `echo '<script>swal(...)</script>'` on failure →
  `return swal_redirect('title','text')`. `header('Location: x.php?a=b')` → `redirect('/x?a=b')`.
  `header('Location: '.basename($_SERVER['REQUEST_URI']))` / `$_SERVER['PHP_SELF']` → `back()`.
- Links: `x.php?id=` → `{{ url('/x?id=') }}…`; JS ajax URLs `/ajax/ajaxedit.php` → `{{ url('/ajax/ajaxedit') }}`;
  `location.href='x.php?id='+id` → `location.href='{{ url('/x') }}?id='+id`.
- `includes/partybalance.php` → `@include('partials.partybalance')`; `includes/barcodeprintingsetup.php` →
  `@include('partials.barcodeprintingsetup')`; `modals/modalentersubdetails.php` included by a page →
  `@push('modals') @include('modals.modalentersubdetails') @endpush`.
- Multi-statement POST handlers: `DB::transaction(function () { ... })`.
- `$pdo->lastInsertId()` → `insertGetId()`. Duplicate-key failures the legacy code detected via
  `execute()` returning false → catch `Illuminate\Database\QueryException`.
- Legacy PHP tolerated undefined indexes/nulls: use `??`, `(float)`, `(int)` casts so PHP 8 does not warn
  (e.g. `number_format((float) $x, ...)`, `$request->input('x', 0)`).
- Shopify/OpenAI: use `app(\App\Services\ShopifyService::class)` (`get/post/put/delete/graphql/getAll/apiUrl()`)
  or `Illuminate\Support\Facades\Http`; tokens from `config('legacy.shopify.access_token')`,
  `config('legacy.openai_api_key')`. Never hard-code secrets.
- File uploads: user pictures `public/assets/userdp/<id>.jpeg`, logos `public/assets/logo/<id>.png`,
  favicon `public/favicon.ico`, attachments `storage/app/attachments/<type>/<id>/`.
- Do NOT edit `routes/web.php`, layouts, partials, `helpers.php`, `AjaxController`, models, config, or any
  file outside your assignment. If a shared helper is missing, implement a private method in your
  controller (or a `@php` block in the view) and mention it in your report.
- Do NOT run migrations, composer, npm, git, or `php artisan serve` (a dev server already runs on
  `http://127.0.0.1:8765`). Do NOT create/modify/delete database rows while testing — GET requests only.
- Test account: `admin.test@example.com` / `Test1234!` (branch 0, admin). Log in with the curl
  cookie-jar recipe in the guide (use `http://127.0.0.1:8765/?diff=1` as the login URL). Find real record
  ids for `?id=` tests with `php artisan tinker --execute="echo DB::table('tbl_x')->value('id');"`.
- After writing each file: `php -l` the controller, render the page/modal through the server and grep the
  HTML for `Exception|Undefined|ErrorException`; check `tail storage/logs/laravel.log`. Fix what you find.
  Modals are rendered on every page, so a broken modal view breaks every page — test by loading `/viewitems`.
- Use the Bash tool for curl/grep; paths are under `D:\laragon\www` (`/d/laragon/www` in bash).

## Final report (concise)

Files written; per file any legacy behaviour you could not reproduce exactly and why; render-test
results (HTTP status, errors found/fixed); helpers you added locally; anything the coordinator must fix
in shared files.
