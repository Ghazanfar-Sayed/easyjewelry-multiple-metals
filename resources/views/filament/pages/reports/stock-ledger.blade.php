{{--
  "Reports > Stock Ledger" (App\Filament\Pages\Reports\StockLedger, App\Services\StockLedgerService):
  the summary (one line per barcode / non-barcoded item) with its totals and the stock check, or
  the detail of one line (?barcode= / ?detail_item=) with its opening, in, out and closing boxes.
  A tab per metal (the page's content() draws the bar); "All metals" shows no gram column.
--}}
<x-filament-panels::page>
    @include('filament.pages.reports.print')

    <style>
        .fi-ta-row.ej-sl-edge > td { background: rgba(250, 204, 21, .16) !important; font-weight: 600; }
        .ej-sl-boxes { display: grid; gap: .75rem; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); }
        .ej-sl-box { border: 1px solid rgba(100, 116, 139, .35); border-radius: .5rem; padding: .6rem .8rem; }
        .ej-sl-box h4 { font-size: .75rem; text-transform: uppercase; letter-spacing: .04em; opacity: .7; margin: 0 0 .25rem; }
        .ej-sl-box .ej-sl-v { font-size: 1.1rem; font-weight: 700; }
        .ej-sl-box .ej-sl-w { font-size: .85rem; opacity: .8; }
        .ej-sl-ok { color: #15803d; font-weight: 600; }
        .dark .ej-sl-ok { color: #86efac; }
        .ej-sl-bad { color: #b91c1c; font-weight: 600; }
        .dark .ej-sl-bad { color: #fca5a5; }
        .ej-sl-notes { font-size: .85rem; opacity: .85; }
        .ej-sl-notes li { margin: .2rem 0; }
        .ej-rt tr.ej-sl-all td { font-weight: 700; }
    </style>

    @php
        [$from, $to] = $this->period();
        $abb = fetchcurrencyabb(1);
        $q = fn ($v) => \App\Filament\Pages\Reports\StockLedger::qty($v);
        $g = fn ($v) => \App\Filament\Pages\Reports\StockLedger::grams($v).' g';
        $v = fn ($v) => \App\Filament\Pages\Reports\StockLedger::value($v).' '.$abb;
        $range = ($from ? date('d/M/Y', strtotime($from)) : 'the beginning').' to '.($to ? date('d/M/Y', strtotime($to)) : 'today');
    @endphp

    @if ($this->isDetail())
        @php($d = $this->detail())
        @if ($d)
            <x-filament::section>
                <x-slot name="heading">
                    {{ $d['item_code'] }}@if ($d['barcode']) &nbsp;·&nbsp; {{ $d['barcode'] }}@endif
                </x-slot>
                <x-slot name="description">
                    {{ $d['description'] }}{{ $d['karat'] !== '' ? ' · '.$d['karat'].'K' : '' }}
                    · {{ $d['barcoded'] ? 'Barcoded' : 'Non-barcoded' }}{{ $d['status'] !== '' ? ' · '.$d['status'] : '' }}
                    · {{ $d['branch'] }}, {{ $range }}
                </x-slot>

                <div class="ej-sl-boxes">
                    @foreach (['opening' => 'Opening', 'in' => 'In', 'out' => 'Out', 'closing' => 'Closing'] as $key => $label)
                        <div class="ej-sl-box">
                            <h4>{{ $label }}</h4>
                            <div class="ej-sl-v">{{ $v($d[$key]['value']) }}{{ $d['deemed'] ? ' ≈' : '' }}</div>
                            <div class="ej-sl-w">{{ $q($d[$key]['qty']) }} pcs · G {{ $g($d[$key]['gweight']) }} · P {{ $g($d[$key]['pweight']) }}</div>
                        </div>
                    @endforeach
                </div>
            </x-filament::section>
        @else
            <x-filament::section>
                <p>Nothing was recorded for this line in {{ \App\Services\StockLedgerService::branchFor($this->filters['branch'] ?? null) === null ? 'any branch' : 'this branch' }}.</p>
            </x-filament::section>
        @endif
    @endif

    {{ $this->content }}

    @unless ($this->isDetail())
        @php($report = $this->report())
        @php($grams = $this->showGrams())
        <x-filament::section>
            <x-slot name="heading">Totals</x-slot>
            <x-slot name="description">{{ $report['branch'] }}, {{ $range }}</x-slot>

            <div style="overflow-x:auto">
                <table class="ej-rt">
                    <thead>
                        <tr>
                            <th></th>
                            @foreach (['Opening', 'In', 'Out', 'Closing'] as $label)
                                <th class="num" colspan="{{ $grams ? 3 : 2 }}" style="text-align:center">{{ $label }}</th>
                            @endforeach
                        </tr>
                        <tr>
                            <th>Kind</th>
                            @for ($i = 0; $i < 4; $i++)
                                <th class="num">Qty</th>@if ($grams)<th class="num">P.Wt</th>@endif<th class="num">Value</th>
                            @endfor
                        </tr>
                    </thead>
                    <tbody>
                        @foreach (['barcoded' => 'Barcoded', 'nonbarcoded' => 'Non-barcoded', 'all' => 'All stock'] as $kind => $label)
                            @php($t = $report['totals'][$kind])
                            <tr class="{{ $kind === 'all' ? 'ej-sl-all' : '' }}">
                                <td>{{ $label }}</td>
                                @foreach (['opening', 'in', 'out', 'closing'] as $bucket)
                                    <td class="num">{{ $q($t[$bucket]['qty']) }}</td>
                                    @if ($grams)<td class="num">{{ $g($t[$bucket]['pweight']) }}</td>@endif
                                    <td class="num">{{ $v($t[$bucket]['value']) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>

        @php($check = $this->stockCheck())
        <x-filament::section>
            <x-slot name="heading">Stock check</x-slot>
            <x-slot name="description">Every movement ever recorded, against the stock on hand now (the Items list figures), whatever the dates above.</x-slot>

            @if ($check['differences'] === [])
                <p class="ej-sl-ok">All {{ $check['checked'] }} items match the stock on hand.</p>
            @else
                <p class="ej-sl-bad">{{ count($check['differences']) }} of {{ $check['checked'] }} items do not match. A document the ledger cannot see, or stock written without a document.</p>
                <div style="overflow-x:auto">
                    <table class="ej-rt">
                        <thead>
                            <tr>
                                <th>Item</th><th>Kind</th>
                                <th class="num">Ledger Qty</th><th class="num">Ledger G.Wt</th><th class="num">Ledger P.Wt</th>
                                <th class="num">Stock Qty</th><th class="num">Stock G.Wt</th><th class="num">Stock P.Wt</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($check['differences'] as $diff)
                                <tr>
                                    <td><b>{{ $diff['item_code'] }}</b></td>
                                    <td>{{ $diff['kind'] === 'barcoded' ? 'Barcoded' : 'Non-barcoded' }}</td>
                                    <td class="num">{{ $q($diff['ledger']['qty']) }}</td>
                                    <td class="num">{{ $g($diff['ledger']['gweight']) }}</td>
                                    <td class="num">{{ $g($diff['ledger']['pweight']) }}</td>
                                    <td class="num">{{ $q($diff['stock']['qty']) }}</td>
                                    <td class="num">{{ $g($diff['stock']['gweight']) }}</td>
                                    <td class="num">{{ $g($diff['stock']['pweight']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    @endunless

    <x-filament::section collapsible collapsed>
        <x-slot name="heading">How the figures are worked out</x-slot>
        <div class="ej-sl-notes">
            @include('partials.stock-ledger-notes', ['branchId' => $this->branchId()])
        </div>
    </x-filament::section>
</x-filament-panels::page>
