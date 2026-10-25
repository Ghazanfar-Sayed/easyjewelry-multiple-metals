{{--
  Shell of the "Gold Ledger" report pages (App\Filament\Pages\Reports\GoldLedger\*): the print
  chrome of the report pages, then the page content — filters, the page's figure blocks
  (gold-ledger/<page>.blade.php) and its table.
--}}
<x-filament-panels::page>
    @include('filament.pages.reports.print')

    <style>
        .ej-gl-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(17rem, 1fr)); gap: 1rem; align-items: start; }
        .ej-gl-stack > * + * { margin-top: 1rem; }
        .ej-gl-note { font-size: .8rem; opacity: .8; margin-top: .6rem; }
        .ej-gl-figures td:first-child { width: 55%; }
        .ej-rt tr.ej-gl-memo td { font-style: italic; background: rgba(234, 179, 8, .14); }
        .ej-gl-callout { padding: .6rem .8rem; border-radius: .5rem; border: 1px solid rgba(29, 78, 216, .35); background: rgba(29, 78, 216, .07); font-weight: 600; }
        .ej-gl-tag { display: inline-block; padding: 0 .4rem; border-radius: .35rem; font-size: .72rem; font-weight: 600; background: rgba(234, 179, 8, .25); }
        .ej-gl-tag.ej-gl-tag-info { background: rgba(29, 78, 216, .15); }
        .ej-gl-link { font-weight: 600; text-decoration: underline; }
        @media print { .ej-gl-grid { grid-template-columns: repeat(2, 1fr); } .ej-gl-links { display: none; } }
    </style>

    {{ $this->content }}
</x-filament-panels::page>
