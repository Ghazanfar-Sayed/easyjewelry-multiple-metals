{{-- Gold Ledger reports (port-era, no legacy file — README "Gold ledger"): the styles the Classic pages share. --}}
@push('head')
<style>
  .gl-label { font-weight: 600; font-size: .85rem; margin-bottom: .2rem; }
  .gl-table th, .gl-table td { vertical-align: middle; }
  .gl-table td.num, .gl-table th.num { text-align: right; white-space: nowrap; }
  .gl-head th { background: #aebcd4; color: #13203a; }
  .gl-total td, .gl-total th { background: #7a9cc6; color: #fff; font-weight: bold; }
  .gl-memo td { font-style: italic; color: #6c757d; background: #f8f9fa; }
  .gl-note { color: #6c757d; font-size: .85rem; }
  .gl-block { height: 100%; }
  .gl-block .card-header { font-weight: bold; }
  .gl-block .gl-figure { font-size: 1.6rem; font-weight: bold; }
  .gl-kv td { padding: .3rem .5rem; }
  .gl-kv td.num { text-align: right; white-space: nowrap; }
  .gl-separate { border-left: 4px solid #e36c0a; background: #fff7ef; padding: .6rem .9rem; margin-bottom: 1rem; font-weight: 600; }
  .gl-unrealized { border-left: 4px solid #17a2b8; background: #eef9fb; padding: .6rem .9rem; margin-bottom: 1rem; }
  @media print {
    .gl-table { font-size: 11px; }
    .gl-table .gl-noprint, .dataTables_filter, .dt-buttons, .dataTables_info { display: none !important; }
    a[href]:after { content: none !important; }
  }
</style>
@endpush
