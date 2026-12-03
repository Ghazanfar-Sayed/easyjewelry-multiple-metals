{{-- Look of the Financial Statements panel page (App\Filament\Pages\Reports\FinancialStatements), light + dark, screen + print. --}}
<style>
    .ej-fs { --ej-fs-line: #e5e7eb; --ej-fs-strong: #111827; --ej-fs-muted: #6b7280; --ej-fs-band: #f3f4f6;
             --ej-fs-ok-bg: #ecfdf5; --ej-fs-ok: #065f46; --ej-fs-warn-bg: #fffbeb; --ej-fs-warn: #92400e; --ej-fs-neg: #b91c1c; }
    .dark .ej-fs { --ej-fs-line: rgba(148, 163, 184, .25); --ej-fs-strong: #f3f4f6; --ej-fs-muted: #9ca3af; --ej-fs-band: rgba(148, 163, 184, .12);
                   --ej-fs-ok-bg: rgba(16, 185, 129, .14); --ej-fs-ok: #6ee7b7; --ej-fs-warn-bg: rgba(245, 158, 11, .14); --ej-fs-warn: #fcd34d; --ej-fs-neg: #fca5a5; }
    .ej-fs-head { text-align: center; margin-bottom: 1.25rem; }
    .ej-fs-company { font-size: 1.05rem; font-weight: 600; letter-spacing: .02em; }
    .ej-fs-title { font-size: 1.5rem; font-weight: 700; margin: .2rem 0 .1rem; color: var(--ej-fs-strong); }
    .ej-fs-period { font-size: .95rem; }
    .ej-fs-period small, .ej-fs-muted { color: var(--ej-fs-muted); }
    .ej-fs-status { border-radius: .375rem; padding: .55rem .8rem; margin: 0 0 1rem; font-size: .875rem; }
    .ej-fs-status.ok { background: var(--ej-fs-ok-bg); color: var(--ej-fs-ok); }
    .ej-fs-status.warn { background: var(--ej-fs-warn-bg); color: var(--ej-fs-warn); }
    .ej-fs-wrap { overflow-x: auto; }
    .ej-fs-t { width: 100%; max-width: 64rem; margin: 0 auto; border-collapse: collapse; font-size: .875rem; }
    .ej-fs-t th, .ej-fs-t td { padding: .3rem .55rem; vertical-align: top; }
    .ej-fs-t thead th { font-size: .75rem; text-transform: uppercase; letter-spacing: .04em; color: var(--ej-fs-muted); font-weight: 600;
                        text-align: right; border-bottom: 1px solid var(--ej-fs-strong); }
    .ej-fs-t thead th:first-child { text-align: left; }
    .ej-fs-t .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; width: 9.5rem; }
    .ej-fs-t .pct { width: 6rem; }
    .ej-fs-t tr.sec td { font-weight: 700; padding-top: .8rem; color: var(--ej-fs-strong); }
    .ej-fs-t tr.sub td { font-weight: 600; padding-left: 1.5rem; }
    .ej-fs-t tr.line td:first-child { padding-left: 1.5rem; }
    .ej-fs-t tr.l2 td:first-child { padding-left: 2.75rem; }
    .ej-fs-t tr.sum td { font-weight: 700; }
    .ej-fs-t tr.sum.l1 td:first-child { padding-left: 1.5rem; }
    .ej-fs-t tr.sum td.num { border-top: 1px solid var(--ej-fs-strong); }
    .ej-fs-t tr.big td { font-weight: 700; font-size: .95rem; padding-top: .6rem; }
    .ej-fs-t tr.big td.num { border-top: 1px solid var(--ej-fs-strong); border-bottom: 3px double var(--ej-fs-strong); }
    .ej-fs-t tr.empty td { color: var(--ej-fs-muted); font-style: italic; padding-left: 1.5rem; }
    .ej-fs-t tbody tr.line:hover td { background: var(--ej-fs-band); }
    .ej-fs-t a { color: inherit; text-decoration: none; }
    .ej-fs-t a:hover { text-decoration: underline dotted; }
    .ej-fs-t .note { margin-left: .45rem; font-size: .78rem; color: var(--ej-fs-muted); }
    .ej-fs .neg { color: var(--ej-fs-neg); }
    .ej-fs-warn { color: var(--ej-fs-neg); font-weight: 600; margin: .6rem auto 0; max-width: 64rem; font-size: .875rem; }
    .ej-fs-cash { margin: 1.75rem auto 0; max-width: 64rem; }
    .ej-fs-cash h3 { font-weight: 700; margin-bottom: .35rem; display: flex; gap: .75rem; align-items: center; flex-wrap: wrap; }
    .ej-fs-printed { margin-top: 1.25rem; font-size: .75rem; color: var(--ej-fs-muted); text-align: right; }
    .ej-fs-page + .ej-fs-page { margin-top: 2.5rem; padding-top: 1.5rem; border-top: 2px solid var(--ej-fs-line); }
    .ej-fs-cover { min-height: 22rem; display: flex; flex-direction: column; justify-content: center; align-items: center; text-align: center; gap: .4rem; }
    .ej-fs-cover .ej-fs-company { font-size: 1.6rem; }
    .ej-fs-cover .ej-fs-title { font-size: 2.2rem; }
    .ej-fs-contents { max-width: 32rem; margin: 0 auto; }
    .ej-fs-contents h2 { font-size: 1.25rem; font-weight: 700; margin-bottom: .75rem; text-align: center; }
    .ej-fs-contents li { display: flex; justify-content: space-between; border-bottom: 1px dotted var(--ej-fs-line); padding: .4rem 0; }

    @media print {
        .ej-fs { font-size: 10.5pt; color: #000; }
        .ej-fs .neg { color: #000; }
        .ej-fs-t { max-width: none; }
        .ej-fs-status { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .ej-fs-page + .ej-fs-page { break-before: page; page-break-before: always; border-top: 0; margin-top: 0; padding-top: 0; }
        .ej-fs-cover { min-height: 85vh; }
        .ej-fs-t tr { break-inside: avoid; page-break-inside: avoid; }
    }
</style>
