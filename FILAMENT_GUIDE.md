# Filament (new UI) conventions

The new Tailwind UI is a **Filament 5** panel at `/admin` (`app/Providers/Filament/AdminPanelProvider.php`).
It runs next to the ported AdminLTE pages during the transition and shares the same session, users
(`tbl_user`), helpers and role rules. The goal is the same behaviour as the legacy page it replaces,
with Filament's standard look: no custom CSS or JavaScript unless unavoidable.

Reference implementation: `app/Filament/Resources/Items/*` (replaces `viewitems.php`,
`modals/modaladditem.php`, `modals/modaledititem.php`). Study it first.

## Filament 5 API essentials (differs from v3!)

- Resource folder layout (generate with `php artisan make:filament-resource Foo --generate --no-interaction`
  and then rewrite): `Resources/Foos/FooResource.php`, `Schemas/FooForm.php`, `Tables/FoosTable.php`,
  `Pages/ListFoos.php`, `CreateFoo.php`, `EditFoo.php`.
- Forms: `Filament\Schemas\Schema`, components from `Filament\Forms\Components\*` (`TextInput`, `Select`,
  `Textarea`, `DatePicker`, `Toggle`, `FileUpload`, `Repeater`), layout from `Filament\Schemas\Components\*`
  (`Section`, `Grid`, `Fieldset`), utilities `Filament\Schemas\Components\Utilities\{Get,Set}`.
- Tables: `Filament\Tables\Table`, columns `Filament\Tables\Columns\*`, filters `Filament\Tables\Filters\*`.
  Row actions go in `->recordActions([...])`, toolbar/bulk in `->toolbarActions([...])`, header actions on the
  List page in `getHeaderActions()`.
- Actions (both table and page): `Filament\Actions\{Action,EditAction,DeleteAction,CreateAction,ViewAction,BulkActionGroup,DeleteBulkAction}`.
- Icons: `Filament\Support\Icons\Heroicon::OutlinedXxx`. Notifications: `Filament\Notifications\Notification::make()->title()->success()->send()`.
- Navigation: `protected static string|UnitEnum|null $navigationGroup = 'Parties';` — use exactly one of the
  group names in `AdminPanelProvider::GROUPS` (they mirror the legacy sidebar). `$navigationSort` orders
  items inside a group. `$navigationLabel` is the legacy sidebar text (e.g. "View Parties").
- Access: every resource/page implements `public static function canAccess(): bool { return LegacyAccess::allows('viewparties'); }`
  with the legacy page name(s) it replaces (`App\Support\LegacyAccess`). Admin (role 1) always passes.
- Docs: use the context7 MCP tool (`/websites/filamentphp_5_x`) or read `vendor/filament/*/src` when unsure.
  Never guess a method name — check it exists in vendor.

## Behaviour parity rules

- Every validation, default, computed column, badge, permission and side effect of the legacy page/modal
  must be reproduced. Read the legacy PHP (`D:\laragon\www\ej\<page>.php`, `modals\<modal>.php`) and the
  already-ported Laravel controller/blade (`app/Http/Controllers/Pages`, `Modals`, `resources/views`) — the
  ported code is the quickest way to see the exact queries and rules.
- Legacy "duplicate" handling (unique key → swal "Duplicate X") → `->unique(ignoreRecord: true)->validationMessages(['unique' => 'Duplicate X'])`
  or a `->rule()` closure when the unique key spans several columns (`Rule::unique('tbl_party')->where(...)`).
- Legacy "delete disabled when in use" → `DeleteAction::make()->disabled(fn ($record) => ...)` with a
  `->tooltip()`; legacy soft deletes (users: random password + `deleted = 1`) → a custom `Action` that
  performs the same update, `->requiresConfirmation()`.
- Legacy list columns computed via helpers (`fetchpartbal`, `fetchaccountbal`, `fetchbranchname`, …) →
  `TextColumn::make('x')->state(fn ($record) => ...)`. Keep `number_format(..., cfg('amount_accuracy'))`.
  Helper output that is HTML → wrap in `new HtmlString()` and `->html()`.
- Branch scoping: `branch_scope($query, 'branch', Legacy::sessionBranch())` in `->modifyQueryUsing()`;
  branch selects offer only the user's branch unless `Legacy::branch() === 0` (then all + "All" where legacy had it).
- Values stored as legacy integers (1/2 flags, credit/debit 0/1, type codes) stay integers; show them with
  `Select` options / badge `formatStateUsing`, never change the storage format.
- Dates: DB columns are `date`; `DatePicker::make('date')->native(false)->displayFormat('d/m/Y')`.
  `0000-00-00` legacy values must not crash: cast in `formatStateUsing`.
- Secrets/config via `cfg()` / `config('legacy.*')`. Uploads to the same locations as the legacy port
  (`public/assets/userdp`, `public/assets/logo`, `storage/app/private/attachments`).
- Links to pages that are still legacy-only (print views, reports) use `Action::make()->url(url('/viewbill?id='.$id))`.
- Do not touch `routes/web.php`, the legacy controllers/views, helpers, models (except adding relationships)
  or the panel provider. New shared helpers → describe them in your report instead.

- A panel page whose twin is a **port-era** classic page (one with no legacy file, e.g.
  `/invoicetemplate`) must NOT carry the `Filament replacement for <file>.php` marker —
  `scripts/find_counterparts.py` greps that phrase for legacy file names. Name the classic route
  instead: *the panel twin of the classic /invoicetemplate designer*.

## Testing

Log in with the legacy form (same guard), then request panel pages — use your **own** cookie jar file:

```bash
J=/tmp/cj_<agent>.txt; rm -f $J
curl -s -c $J -b $J -o /tmp/l.html "http://127.0.0.1:8765/?diff=1"
T=$(grep -oE 'name="_token" value="[^"]+"' /tmp/l.html | head -1 | sed -E 's/.*value="([^"]+)"/\1/')
curl -s -c $J -b $J -o /dev/null -X POST -d "_token=$T&member_email=admin.test@example.com&member_password=Test1234!&remember=1" http://127.0.0.1:8765/login
curl -s -c $J -b $J -o /tmp/p.html -w "%{http_code}\n" --max-time 180 "http://127.0.0.1:8765/admin/parties"
grep -oE "Exception|ErrorException|Undefined" /tmp/p.html | head    # must be empty
```

Render list, create and edit (with a real id) for every resource; check `storage/logs/laravel.log`.
Do not create/modify database rows through the UI while testing (GET only). Livewire interactions
(saving forms) cannot be exercised with curl — instead verify form schemas by rendering the pages and by
reviewing the code against the legacy handler.
