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

## Best inspiration for building features
remember always to check the feature we are building against QuickBook because it is a great inspiration for us and we admire that most.


## graphify

This project has a knowledge graph at graphify-out/ with god nodes, community structure, and cross-file relationships.

Rules:
- When graphify-out/graph.json exists, run `graphify query "<question>"` before your first grep, search or source-file read for a codebase question, and put this rule in every subagent prompt that explores code. Read raw files only for lines the graph or an earlier read already located. Use `graphify path "<A>" "<B>"` for relationships and `graphify explain "<concept>"` for focused concepts. These return a scoped subgraph, usually much smaller than GRAPH_REPORT.md or raw grep output.
- If graphify-out/wiki/index.md exists, use it for broad navigation instead of raw source browsing.
- Read graphify-out/GRAPH_REPORT.md only for broad architecture review or when query/path/explain do not surface enough context.
- After modifying code, run `graphify update .` to keep the graph current (AST-only, no API cost).
- A committed graphify-out/graph.json is rewritten whole on every build, so a large diff to it in a pull request is expected. Do not flag it as churn or suggest skipping the graph rebuild or its hooks.
