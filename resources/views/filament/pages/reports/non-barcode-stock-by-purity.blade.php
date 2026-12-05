{{--
  "Reports > Non-barcode Stock by Purity" (App\Filament\Pages\Reports\NonBarcodeStockByPurity,
  App\Services\NonBarcodeStockByPurityService): the filter bar and the grouped table
  (Metal → Purity → item, the totals rows), then the note on the making rate.
--}}
<x-filament-panels::page>
    @include('filament.pages.reports.print')

    <style>
        .fi-ta-row.ej-np-metal > td { background: rgba(128, 128, 128, .14) !important; font-size: 1rem; }
        .fi-ta-row.ej-np-purity > td { background: rgba(128, 128, 128, .06) !important; }
        .fi-ta-row.ej-np-purity > td:first-child { padding-left: 1.5rem; }
        .fi-ta-row.ej-np-item > td:first-child { padding-left: 2.5rem; }
        .fi-ta-row.ej-np-purity-total > td { border-top: 1px solid rgba(128, 128, 128, .45); }
        .fi-ta-row.ej-np-purity-total > td:first-child { padding-left: 1.5rem; }
        .fi-ta-row.ej-np-metal-total > td { border-top: 2px solid rgba(128, 128, 128, .55); background: rgba(128, 128, 128, .08) !important; }
        .fi-ta-row.ej-np-grand-total > td { border-top: 3px double rgba(128, 128, 128, .7); background: rgba(128, 128, 128, .14) !important; font-size: 1rem; }
        .ej-np-link { text-decoration: underline dotted; }
        .ej-np-note { font-size: .85rem; opacity: .8; margin-top: .5rem; }
    </style>

    {{ $this->content }}

    @php($report = $this->report())
    <p class="ej-np-note">
        Quantities and weights are the stock on {{ date('d/M/Y', strtotime($report['as_of'])) }} (every movement up to
        and including that day; voided documents left out).
        Making/g is today's making rate of the stock on hand, also for an earlier date; Making value = Gross g × Making/g.
        @unless ($report['one_metal'])
            Grams of different metals are not added up, so the TOTAL line shows pieces and making value only.
        @endunless
        Negative balances are in red.
    </p>
</x-filament-panels::page>
