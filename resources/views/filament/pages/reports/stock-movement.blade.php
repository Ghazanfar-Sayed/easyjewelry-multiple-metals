{{--
  "Reports > Stock Movement" (App\Filament\Pages\Reports\StockMovement, App\Services\StockMovementReport):
  the filter bar and the grouped table (metal → karat / category / item, the totals rows), then the notes.
--}}
<x-filament-panels::page>
    @include('filament.pages.reports.print')

    <style>
        .fi-ta-row.ej-sm-metal > td { background: rgba(128, 128, 128, .14) !important; }
        .fi-ta-row.ej-sm-metal-total > td { border-top: 2px solid rgba(128, 128, 128, .55); background: rgba(128, 128, 128, .08) !important; }
        .fi-ta-row.ej-sm-grand-total > td { border-top: 3px double rgba(128, 128, 128, .7); background: rgba(128, 128, 128, .14) !important; }
        .ej-sm-note { font-size: .85rem; opacity: .8; margin-top: .5rem; }
        @media print {
            @page { size: landscape; margin: 8mm; }
            .fi-ta-table { font-size: 9px; }
            .fi-ta-table th, .fi-ta-table td, .fi-ta-table .fi-ta-col, .fi-ta-table .fi-ta-text { padding: 2px 3px !important; }
            .fi-ta-table .fi-ta-text-item { font-size: 9px !important; }
        }
    </style>

    {{ $this->content }}

    <p class="ej-sm-note">@include('partials.stock-movement-notes', ['report' => $this->report()])</p>
</x-filament-panels::page>
