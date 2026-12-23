---
name: sweep
description: Find outdated material in this project that could confuse coding agents — TODO/FIXME comments in the code, tickets/plans in specs/ (with their not started / in progress / done status lines), stale lines in CLAUDE.md / AGENTS.md / rules files, and stale memory files. Every candidate is verified against the actual app and git history by a fresh subagent before it is flagged; unverifiable candidates are left alone. Produces an archive / update / cut report and changes nothing until the user approves. Use when the user runs /sweep or asks to sweep, clean up or audit outdated docs, TODOs, plans, tickets or memory.
---

# Sweep — hunt down outdated material

Anything an agent reads can mislead it once it's stale: a TODO for something already built, a ticket
marked "not started" whose feature shipped, a CLAUDE.md line describing behaviour that changed, a
memory file about a decision that was reversed. Sweep finds those, **proves** they're outdated, and
proposes what to archive, update or cut.

## Golden rules (read first)

1. **Proof or it stays.** Never call anything outdated without evidence from the current code, the
   database schema, or git history. If you can't prove it, leave it alone and list it as
   "uncertain — left alone".
2. **Fresh eyes verify.** All verification is done by subagents that start with empty context
   (phase 2). The main conversation only collects candidates and reports.
3. **Nothing changes before the user says yes.** Phases 1–3 are strictly read-only. Only phase 4
   writes, and only after explicit approval of the report.
4. **`.sweep-archive/` is write-only.** Never Read, Grep, Glob or `ls` into it, never quote from it.
   It's in `.gitignore` and denied in `.claude/settings.json` — don't route around that.

## Phase 1 — collect candidates (main context, read-only)

Collect cheaply, judge nothing yet. Build a candidate list of `(location, claim)` pairs from four
sources:

1. **TODOs in code** — Grep `TODO|FIXME|HACK|XXX|@todo` in `app/`, `routes/`, `resources/`,
   `config/`, `database/` (never `vendor/`, `node_modules/`, `graphify-out/`). Skip vendorish false
   positives (license headers, "todo" inside words).
2. **Tickets / plans** — scan `specs/` (if it doesn't exist yet, fall back to `docs/plans/`). Every
   ticket has a status line (`Status: not started | in progress | done`); record each ticket's
   file, title, status and date.
3. **Rules files** — read `CLAUDE.md`, `AGENTS.md`, `.claude/CLAUDE.md`, and `.ai/rules/**` if that
   folder exists. Extract *checkable factual claims*: "X is not ported yet", "premium appears
   nowhere in the codebase", file paths, feature descriptions, switched-off features, report names.
   Skip pure conventions and style rules — only claims that can be true or false.
4. **Memory** — read `~/.claude/projects/d--laragon-www-ej-laravel/memory/MEMORY.md` and every file
   it links. Extract each file's core claim(s).

Cap phase 1 at what fits comfortably; if one source is huge (e.g. 80 TODOs), group them by
file/module and sample the plausible ones — old-looking TODOs on actively-developed areas.

## Phase 2 — verify with fresh subagents (read-only)

Delegate verification to `explore` subagents — one per source area, or one per ~10 candidates when
an area is big. Each subagent starts cold, so every prompt must contain:

- Project root: `D:\laragon\www\easyjewelry-multiple-metals` (Laravel port of legacy `../ej`; two
  UIs: Classic in `app/Http/Controllers/Pages` + Filament in `app/Filament`).
- **The graphify rule**: run `graphify query "<question>"` before any grep/glob/file read for
  codebase questions; read raw files only for lines the graph located. (Project rule, mandatory.)
- The candidate list **verbatim** (location + claim), e.g. "`app/Services/GoldLedger.php:88` — TODO:
  'add FIFO for priced gold'".
- How to check: the claim against the actual code/schema (`git grep`, the file itself,
  `php artisan route:list --path=...`, `database-schema` for tables), and git history
  (`git log --oneline -- <file>`, `git log -S "<keyword>" --oneline`, `git log --since=...`) to see
  whether the work happened or the decision was reversed.
- For **tickets**: compare the status line against what's actually built — does the feature exist
  (routes, controllers, Filament resources, migrations, tests)? A "not started" ticket whose
  feature fully exists is outdated; a "done" ticket whose feature is absent or half-built is
  outdated; an "in progress" ticket with no related commits since its date and no partial
  implementation is *suspicious but usually UNCERTAIN* — flag it only with proof.
- Required output per candidate, nothing else:
  `PROVEN OUTDATED — <one line of evidence>` / `STILL VALID — <one line>` / `UNCERTAIN — <why>`.

UNCERTAIN is the default when evidence is missing. Do not let subagents fix or edit anything.

## Phase 3 — report (main context, still read-only)

Present one list, grouped by proposed action:

- **Archive** — whole files that are done-and-superseded or describe reversed decisions (done
  tickets, outdated plans). Destination: `.sweep-archive/`.
- **Update** — lines/statuses that are wrong but the file stays: wrong ticket status, stale
  CLAUDE.md/AGENTS.md line, memory file needing a correction.
- **Cut** — delete outright: TODO comments for long-done work, memory files that are pure noise.

For each item: location, the claim, the subagent's evidence, and the proposed action in one line.
Then a short "checked, still valid" count and the "uncertain — left alone" list. End with:

> Nothing has been changed yet. Say yes to apply all of it, or tell me which items to apply/skip.

**Stop here and wait.** Do not proceed to phase 4 without an explicit yes.

## Phase 4 — apply (only after approval)

- **Archive**: move the file (or append the cut section as its own file) into
  `.sweep-archive/<YYYY-MM-DD>/`, preserving the original relative path, and add a line to that
  folder's `MANIFEST.md`: `what — from where — why`. Write-only: never read it back; if a move
  fails, report it, don't open the folder to check.
- **Update**: edit in place. Ticket statuses get a dated note (`Status: done (verified by sweep
  2026-12-14 — feature live at /route)`). CLAUDE.md and AGENTS.md say the same things — **change
  both** so they stay in sync.
- **Cut**: delete the line/comment/file. For memory files, also remove the pointer line in
  `MEMORY.md`.
- After any code-comment removal: `vendor/bin/pint --dirty --format agent` if PHP files changed.
- Report exactly what was archived/updated/cut. **Don't commit unless the user asks** (stage by
  path only if they do).
