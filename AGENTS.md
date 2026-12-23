# Easy Jewelry (Laravel port) — working notes for coding agents

This file is the shared rulebook for any coding agent working here (Kimi Code reads `AGENTS.md`; Claude Code reads
`CLAUDE.md`, which says the same). Keep the two in sync when a rule changes.

## The app

This is a 1:1 port of the legacy procedural app in `../ej` (same `tbl_*` schema, same URLs without `.php`).
Read `README.md` for the map between legacy files and Laravel classes, and `PORTING_GUIDE.md` for the conventions
every page/modal follows.

* Two UIs, and every feature is built in BOTH unless the user says otherwise:
  * **Classic** (AdminLTE): one controller per legacy page in `app/Http/Controllers/Pages` (`viewbill.php` →
    `ViewbillController`, view `resources/views/pages/viewbill.blade.php`); modals in `resources/views/modals` +
    `app/Http/Controllers/Modals`; AJAX in `app/Http/Controllers/Ajax/AjaxController.php`.
  * **Filament** panel at `/admin` (`app/Filament/...`). It must not depend on Classic routes (Classic can be switched off
    in Settings; `config/classic_redirects.php` maps Classic URLs to panel pages).
  * Put shared query/business logic in ONE class used by both UIs.
* Legacy helper functions keep their names (without `$pdo`) in `app/Support/helpers.php`; per-request legacy variables
  come from `App\Support\Legacy` and are shared with every view. Permissions: `App\Support\LegacyAccess`,
  `App\Support\Permissions`.
* Never hard-code secrets: `config/legacy.php` ↔ `.env`. Never print, copy or commit `.env` values or passwords.
* Newer legacy files to bring over (pasted in chat or committed in `../ej`): follow `.claude/skills/legacy-sync/SKILL.md`
  (Classic + Filament); what is already synced is in its `references/sync-log.md`.
* `php artisan ej:smoke` renders every page as an admin and reports errors (read-only). Use `--only=<route names/paths>`.
* Development database is `ej_laravel`, filled by the seeders (`database/seeders/README.md`); test admin is the seeded
  super admin `SEED_ADMIN_EMAIL` (default `superadmin@example.com`, password `SEED_ADMIN_PASSWORD` in `.env`), so run
  the smoke test as `php artisan ej:smoke --user=superadmin@example.com`. Local site:
  `http://easyjewelry-multiple-metals.test` (Classic) and `http://easyjewelry-multiple-metals.test/admin` (Filament).
* Environment: Windows 11 + Laragon. PHP 8.3 is on PATH; MySQL client:
  `C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysql.exe -uroot`. When editing files with a script, keep LF line endings.

## Product rules (decided by the user — do not undo)

* **QuickBooks is the inspiration**: check every feature against how QuickBooks does it (flow, layout, names), but
  **never copy its look**. New pages use the app's own style only: AdminLTE cards/tabs/tables/buttons in Classic,
  standard Filament components in `/admin`; no new per-page CSS beyond small layout rules. Study existing pages
  (Trial Balance, Party Openings, Daily Report) and reuse their components.
* Removed on purpose, never port or re-add: **X Report, Making PnL, Sold Out** reports.
* **Sales Fixing** (salesfixings, salesfixings1, salesfixing2, salesfixings3, modalsalesfixing, Filament
  SoldMetalFixings + Fixings/SalesFixings1-3) is switched OFF by commenting out (marker
  "Sales Fixing switched off 2026-12-05"); do not re-enable unless the user asks.
* Invoice templates: users may change only the defined options, never the layout (structure stays in Blade).
* Gold ledger: two separate P&Ls (gold trading vs making) never added together; priced-gold FIFO; refuse short sales.
* Metal types: one metal per bill / invoice / return; non-gold metals are priced per gram (no ounce rate).
* The user is new to accounting: for accounting questions or features that post money/gold, use
  `.claude/skills/accounting-tutor/` — explain why in plain English with small AED / gram examples, compare with
  QuickBooks, point out gaps kindly.

## How to work

* **`.sweep-archive/` is write-only** (the `sweep` skill's archive): never read, grep, glob or list
  it, and never quote from it.
* **Read the shared memory first.** Project history, decisions, branch states and live-site rules are kept in
  `~/.claude/projects/d--laragon-www-ej-laravel/memory/` (index: `MEMORY.md`, one fact per linked file). It is shared
  with Claude Code: read the index at the start of a task and the files relevant to it; when you learn a lasting fact or
  the user decides something, update the matching file (or add one + a one-line pointer in `MEMORY.md`). Never store
  secrets there.
* **Ask first when the request is vague**; otherwise act. Give a recommendation, not a survey of options.
* **Branches**: other sessions work in this same checkout at the same time. Before committing check
  `git branch --show-current`, `git log -3`, `git reflog -5`, `git status`; stage files by path only, never
  `git add -A`. Big features get their own branch (and ideally their own worktree with its own `composer install`,
  never a vendor junction, and its own DB copy `ej_laravel_<task>`). The multi-metal local site runs branch
  `local/ej-laravel-site`; merge finished work into it with `--no-ff`.
* **Two versions, two folders, two repositories** (since 2026-12-06):
  * **multiple metals** (this file's version) = folder `D:\laragon\www\easyjewelry-multiple-metals`, site
    `http://easyjewelry-multiple-metals.test`, DB `ej_laravel`, branch `local/ej-laravel-site` → GitHub
    `Ghazanfar-Sayed/easyjewelry-multiple-metals` (git remote `multimetal`, branch `main`).
  * **single metal** = folder `D:\laragon\www\ej-laravel`, site `http://ej-laravel.test`, DB `ej_laravel_single`,
    branch `main` → GitHub `Ghazanfar-Sayed/ej-laravel` (remote `origin`: `main`, `awjb12-old-print`,
    `awjb1-fix-unfix-bills`, ...).
  * Both folders are worktrees of one git repository. Work on a version in its own folder. Never push multi-metal
    work to `origin` or single-metal work to `multimetal`.
* **Never `git push`, never merge into `main`**, unless the user says so. Several branches are local-only on purpose.
* **Tests** run against the MySQL dev DB of the folder's `.env` (`ej_laravel` here; phpunit.xml's sqlite can't load
  the schema):
  `APP_ENV=testing APP_CONFIG_CACHE=<tmp>/x-config.php APP_ROUTES_CACHE=<tmp>/x-routes.php APP_EVENTS_CACHE=<tmp>/x-events.php vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/<File>.php`
  Tests wrap their changes in a transaction and roll back. While building, run only the targeted test files of the
  area you touched plus `ej:smoke --only=...`; run the full suite (~1,800 tests, ~20 min) ONCE, right before a deploy,
  on the branch that goes out. 3 known failures are not yours: ChequePaymentModeTest panel credit-party cheque,
  InvoiceMetalFilamentTest wholesale print, MetalRatesTest dev gold rate. Every new feature gets a feature test.
* **Servers** (demo.aidevology.com = testing demo; ale / awjb1 / awjb12 = LIVE client sites; ejv2 = testing): deploy
  only when the user asks, following the runbook `~/.claude/plans/demo-deploy-runbook.md` (archive upload, backup
  inside the maintenance window, keep the old folder for rollback, ale's placeholder stamp). Live sites: confirm and
  back up before any write. Never `git pull` on demo/ale, never `source .env` before artisan.
* **Plans**: when you write a plan, also write it as a self-contained HTML page (light + dark, phone width) and open it.
* **When you finish a feature**, end with a "Try it yourself" section: the branch, the login, the exact URLs (Classic
  `http://easyjewelry-multiple-metals.test/...` and `http://easyjewelry-multiple-metals.test/admin/...`; single-metal
  work: `http://ej-laravel.test/...`), numbered steps and what the user should see.

## Skills

Project skills live in `.claude/skills/` and are also visible to Kimi Code through `.agents/skills/` (a local
directory junction to the same folder, not committed): `legacy-sync` (port newer legacy pages), `audit-log` (add an
audit log to a document type), `accounting-tutor` (explain accounting / review money postings), `graphify`
(knowledge graph). Load the matching skill's `SKILL.md` before doing that kind of task.

## graphify

This project has a knowledge graph at graphify-out/ with god nodes, community structure, and cross-file relationships.

Rules:
- When graphify-out/graph.json exists, run `graphify query "<question>"` before your first grep, search or source-file read for a codebase question, and put this rule in every subagent prompt that explores code. Read raw files only for lines the graph or an earlier read already located. Use `graphify path "<A>" "<B>"` for relationships and `graphify explain "<concept>"` for focused concepts. These return a scoped subgraph, usually much smaller than GRAPH_REPORT.md or raw grep output.
- If graphify-out/wiki/index.md exists, use it for broad navigation instead of raw source browsing.
- Read graphify-out/GRAPH_REPORT.md only for broad architecture review or when query/path/explain do not surface enough context.
- After modifying code, run `graphify update .` to keep the graph current (AST-only, no API cost).
- A committed graphify-out/graph.json is rewritten whole on every build, so a large diff to it in a pull request is expected. Do not flag it as churn or suggest skipping the graph rebuild or its hooks.

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.3. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain — don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This project uses PHPUnit. Create tests with `php artisan make:test --phpunit {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/phpunit` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>
