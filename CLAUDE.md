# Easy Jewelry (Laravel port) — working notes

This is a 1:1 port of the legacy procedural app in `../ej` (same `tbl_*` schema, same URLs without
`.php`). Read `README.md` for the map between legacy files and Laravel classes, and
`PORTING_GUIDE.md` for the conventions every page/modal follows.

* One controller per legacy page in `app/Http/Controllers/Pages` (`viewbill.php` → `ViewbillController`,
  view `resources/views/pages/viewbill.blade.php`); modals in `resources/views/modals` +
  `app/Http/Controllers/Modals`; AJAX in `app/Http/Controllers/Ajax/AjaxController.php`.
* Legacy helper functions keep their names (without `$pdo`) in `app/Support/helpers.php`;
  per-request legacy variables come from `App\Support\Legacy` and are shared with every view.
* Never hard-code secrets: `config/legacy.php` ↔ `.env`.
* Newer legacy files to bring over (pasted in chat or committed in `../ej`): follow
  `.claude/skills/legacy-sync/SKILL.md` (Classic + Filament); what is already synced is in its `references/sync-log.md`.
* `php artisan ej:smoke` renders every page as an admin and reports errors (read-only).
* Development database is `ej_laravel`, filled by the seeders (`database/seeders/README.md`); test admin is the
  seeded super admin `SEED_ADMIN_EMAIL` (default `superadmin@example.com`, password `SEED_ADMIN_PASSWORD` in `.env`),
  so run the smoke test as `php artisan ej:smoke --user=superadmin@example.com`.
