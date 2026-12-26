{{--
  "Reports > Purity Difference" (App\Filament\Pages\Reports\PurityDifference, App\Services\PurityDifferenceReport):
  the filter bar, the purchase and purchase return lines with their totals, then the notes.
--}}
<x-filament-panels::page>
    @include('filament.pages.reports.print')

    <style>
        .fi-ta-row.ej-pd-metal-total > td { background: rgba(128, 128, 128, .08) !important; }
        .fi-ta-row.ej-pd-grand-total > td { border-top: 3px double rgba(128, 128, 128, .7); background: rgba(128, 128, 128, .14) !important; }
        .ej-pd-note { font-size: .85rem; opacity: .8; margin-top: .5rem; }
        @media print {
            @page { size: landscape; margin: 8mm; }
            .fi-ta-table { font-size: 9px; }
            .fi-ta-table th, .fi-ta-table td, .fi-ta-table .fi-ta-col, .fi-ta-table .fi-ta-text { padding: 2px 3px !important; }
            .fi-ta-table .fi-ta-text-item { font-size: 9px !important; }
        }
    </style>

    {{ $this->content }}

    <p class="ej-pd-note">@include('partials.purity-difference-notes')</p>
</x-filament-panels::page>
