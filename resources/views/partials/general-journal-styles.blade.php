{{--
  PORT-ERA ADDITION (multi-line General Journal, QuickBooks-style): the look of /enterjournal,
  /editjournal, /viewjournals and /viewjournal. Every class is prefixed gj- so nothing else changes.
  Push it once per page: @push('head') @include('partials.general-journal-styles') @endpush
--}}
<style>
  :root {
    --gj-border: #e5e7eb;
    --gj-soft: #f8fafc;
    --gj-muted: #6b7280;
    --gj-text: #111827;
    --gj-ok-bg: #d1fae5;
    --gj-ok-fg: #065f46;
    --gj-warn-bg: #fef3c7;
    --gj-warn-fg: #92400e;
    --gj-danger: #e11d48;
    --gj-shadow: 0 1px 2px rgba(16, 24, 40, .06), 0 1px 3px rgba(16, 24, 40, .04);
  }
  .gj-page { color: var(--gj-text); }
  .gj-card { background: #fff; border: 1px solid var(--gj-border); border-radius: 12px; box-shadow: var(--gj-shadow); margin-bottom: 1.25rem; }
  .gj-card > .gj-card-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; padding: 1rem 1.25rem; border-bottom: 1px solid var(--gj-border); }
  .gj-card > .gj-card-body { padding: 1.25rem; }
  .gj-card > .gj-card-foot { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: .5rem; padding: 1rem 1.25rem; border-top: 1px solid var(--gj-border); }
  .gj-title { font-size: 1.15rem; font-weight: 700; margin: 0; }
  .gj-sub { font-size: .85rem; color: var(--gj-muted); margin: .15rem 0 0; }
  .gj-icon { display: inline-grid; place-items: center; width: 2.6rem; height: 2.6rem; border-radius: 12px; background: #ecfdf5; color: #047857; margin-right: .75rem; flex: none; }
  .gj-head-left { display: flex; align-items: center; min-width: 0; }
  .gj-label { display: block; font-size: .82rem; font-weight: 600; color: #374151; margin-bottom: .35rem; }
  .gj-label .gj-req { color: var(--gj-danger); }
  .gj-kicker { font-size: .7rem; font-weight: 600; text-transform: uppercase; letter-spacing: .05em; color: var(--gj-muted); margin: 0; }
  .gj-muted { color: var(--gj-muted); }
  .gj-help { font-size: .82rem; color: var(--gj-muted); margin: .75rem 0 0; }
  .gj-num { font-variant-numeric: tabular-nums; text-align: right; white-space: nowrap; }
  .gj-branch-badge { display: inline-flex; align-items: center; gap: .35rem; padding: .3rem .7rem; border-radius: 999px; background: var(--gj-soft); border: 1px solid var(--gj-border); font-size: .82rem; font-weight: 600; }
  .gj-pill { display: inline-block; padding: .2rem .6rem; border-radius: 999px; font-size: .78rem; font-weight: 600; line-height: 1.4; }
  .gj-pill-ok { background: var(--gj-ok-bg); color: var(--gj-ok-fg); }
  .gj-pill-warn { background: var(--gj-warn-bg); color: var(--gj-warn-fg); }
  .gj-pill-soft { background: var(--gj-soft); color: #374151; border: 1px solid var(--gj-border); }
  .gj-page .form-control { border-radius: 8px; }
  .gj-page .btn { border-radius: 8px; }
  .gj-page textarea.form-control { min-height: 38px; }
  .gj-field-error { font-size: .78rem; color: var(--gj-danger); margin-top: .25rem; }

  /* ---- entry form: lines ---- */
  .gj-lines-head { display: flex; align-items: center; justify-content: space-between; gap: .75rem; margin: 1.5rem 0 .6rem; }
  .gj-lines-head h4 { font-size: .95rem; font-weight: 700; margin: 0; }
  .gj-lines { width: 100%; border-collapse: separate; border-spacing: 0; }
  .gj-lines th { font-size: .72rem; font-weight: 600; text-transform: uppercase; letter-spacing: .05em; color: var(--gj-muted); padding: .5rem .5rem; border-bottom: 1px solid var(--gj-border); }
  .gj-lines td { padding: .5rem; vertical-align: top; border-bottom: 1px solid #f1f5f9; }
  .gj-lines tr.gj-line-invalid td { background: #fff1f2; }
  .gj-lines .gj-col-no { width: 2.5rem; color: var(--gj-muted); font-variant-numeric: tabular-nums; padding-top: 1rem; }
  .gj-lines .gj-col-amt { width: 17%; min-width: 9rem; }
  .gj-lines .gj-col-del { width: 3rem; text-align: center; }
  .gj-lines .gj-amount { text-align: right; font-variant-numeric: tabular-nums; }
  .gj-lines .selectize-input { border-radius: 8px; min-height: 38px; }
  .gj-cell-label { display: none; }
  .gj-remove { color: var(--gj-danger); background: transparent; border: 0; padding: .45rem .55rem; border-radius: 8px; }
  .gj-remove:hover:not(:disabled) { background: #fff1f2; }
  .gj-remove:disabled { color: #d1d5db; cursor: not-allowed; }
  .gj-totals { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; margin-top: 1rem; padding: .9rem 1.1rem; border-radius: 12px; background: var(--gj-soft); border: 1px solid var(--gj-border); }
  .gj-totals-amounts { display: flex; flex-wrap: wrap; align-items: center; gap: 1.5rem; font-size: .9rem; }
  .gj-totals-amounts strong { font-variant-numeric: tabular-nums; margin-left: .4rem; }

  /* ---- register ---- */
  .gj-stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .75rem; margin-bottom: 1.25rem; }
  .gj-stat { border: 1px solid var(--gj-border); border-radius: 10px; background: var(--gj-soft); padding: .85rem 1rem; min-width: 0; }
  .gj-stat-value { font-size: 1.3rem; font-weight: 700; font-variant-numeric: tabular-nums; margin-top: .3rem; word-break: break-word; }
  .gj-filters { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .75rem; align-items: end; margin-bottom: 1rem; }
  .gj-filters .gj-span-2 { grid-column: span 2; }
  .gj-filter-buttons { display: flex; flex-wrap: wrap; gap: .35rem; }
  .gj-postings summary { cursor: pointer; font-size: .78rem; font-weight: 600; color: var(--gj-muted); margin-top: .35rem; outline: none; }
  .gj-postings[open] summary { margin-bottom: .4rem; }
  .gj-posting { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 1fr) minmax(0, 1fr); gap: .5rem; padding: .4rem .6rem; border: 1px solid var(--gj-border); border-radius: 8px; background: var(--gj-soft); font-size: .82rem; margin-bottom: .3rem; }
  .gj-posting span.gj-k { display: block; font-size: .68rem; color: var(--gj-muted); }
  .gj-ref { font-weight: 700; text-decoration: underline; text-underline-offset: 3px; }
  .gj-actions { display: flex; flex-wrap: nowrap; gap: .25rem; }
  .gj-actions .btn { padding: .3rem .5rem; }
  .gj-empty { border: 1px dashed #cbd5e1; border-radius: 12px; padding: 2.5rem 1rem; text-align: center; }
  .gj-empty p { margin: 0; }
  #table.gj-register td { vertical-align: top; }
  #table.gj-register thead th { font-size: .72rem; text-transform: uppercase; letter-spacing: .05em; color: var(--gj-muted); border-bottom-width: 1px; }
  #table.gj-register tbody tr:nth-child(even) { background: #fcfcfd; }

  /* ---- view ---- */
  .gj-facts { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .75rem 1.25rem; }
  .gj-facts .gj-fact-value { font-weight: 600; margin-top: .15rem; word-break: break-word; }
  .gj-view-lines { width: 100%; }
  .gj-view-lines th { font-size: .72rem; text-transform: uppercase; letter-spacing: .05em; color: var(--gj-muted); padding: .55rem .75rem; border-bottom: 1px solid var(--gj-border); }
  .gj-view-lines td { padding: .6rem .75rem; border-bottom: 1px solid #f1f5f9; }
  .gj-view-lines tfoot td { font-weight: 700; border-top: 2px solid var(--gj-border); border-bottom: 0; }

  @media (max-width: 991.98px) {
    .gj-stats, .gj-filters, .gj-facts { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  }
  @media (max-width: 767.98px) {
    .gj-card > .gj-card-body { padding: 1rem; }
    .gj-filters .gj-span-2, .gj-filters .gj-span-phone { grid-column: span 2; }
    .gj-stat-value { font-size: 1.05rem; }
    /* entry lines become cards */
    .gj-lines thead { display: none; }
    .gj-lines, .gj-lines tbody, .gj-lines tr, .gj-lines td { display: block; width: 100% !important; }
    .gj-lines tr { position: relative; display: flex; flex-wrap: wrap; border: 1px solid var(--gj-border); border-radius: 12px; padding: .5rem .5rem .25rem; margin-bottom: .75rem; }
    .gj-lines td { flex: 0 0 100%; box-sizing: border-box; border: 0; padding: .3rem .25rem; }
    .gj-lines .gj-col-no { padding-top: .2rem; font-weight: 600; }
    .gj-lines .gj-col-no::before { content: 'Line '; }
    .gj-lines .gj-col-del { position: absolute; top: .25rem; right: .25rem; width: auto !important; }
    .gj-cell-label { display: block; font-size: .75rem; font-weight: 600; color: var(--gj-muted); margin-bottom: .2rem; }
    .gj-lines td.gj-col-amt { flex: 0 0 50%; width: 50% !important; min-width: 0; }
    /* register rows become cards */
    #table.gj-register thead { display: none; }
    #table.gj-register, #table.gj-register tbody, #table.gj-register tr, #table.gj-register td { display: block; width: 100% !important; }
    #table.gj-register tr { display: flex; flex-wrap: wrap; border: 1px solid var(--gj-border); border-radius: 12px; margin-bottom: .75rem; padding: .5rem .75rem; background: #fff !important; }
    #table.gj-register td { flex: 0 0 100%; box-sizing: border-box; border: 0; padding: .3rem 0; text-align: left !important; }
    #table.gj-register td[data-label]::before { content: attr(data-label); display: block; font-size: .68rem; font-weight: 600; text-transform: uppercase; letter-spacing: .05em; color: var(--gj-muted); }
    #table.gj-register td.gj-amt-cell { flex: 0 0 50%; width: 50% !important; }
    .gj-posting { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
    .gj-posting > :first-child { grid-column: span 2; }
    .gj-view-lines thead { display: none; }
    .gj-view-lines, .gj-view-lines tbody, .gj-view-lines tfoot, .gj-view-lines tr, .gj-view-lines td { display: block; width: 100%; }
    .gj-view-lines tr { border: 1px solid var(--gj-border); border-radius: 10px; margin-bottom: .5rem; padding: .35rem .5rem; }
    .gj-view-lines td { border: 0 !important; padding: .2rem .25rem; text-align: left !important; }
    .gj-view-lines td[data-label]::before { content: attr(data-label); display: block; font-size: .68rem; font-weight: 600; text-transform: uppercase; color: var(--gj-muted); }
    .gj-card > .gj-card-foot .btn { flex: 1 1 auto; }
  }
</style>
