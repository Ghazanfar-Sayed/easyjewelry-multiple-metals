{{--
  "Reports > Profit & Loss Calculation" (App\Filament\Pages\Reports\TradingProfitAndLoss):
  the two sides of the business guidance sheet — metal out vs metal in, each split into gold
  value and making — followed by the gross profit, the expenses and the net profit.
--}}
<x-filament-panels::page>
    @include('filament.pages.reports.print')

    <style>
        .ej-pnl thead th { background: rgba(99, 125, 170, .28); }
        .ej-pnl tr.ej-pnl-total td { background: rgba(70, 110, 170, .35); font-weight: 700; }
        .ej-pnl tr.ej-pnl-summary td { background: rgba(250, 204, 21, .30); font-weight: 700; font-size: 1.05rem; }
        .ej-pnl td.ej-pnl-unfixed { color: #b91c1c; }
        .dark .ej-pnl td.ej-pnl-unfixed { color: #fca5a5; }
        .ej-pnl tr.ej-pnl-gross td { background: rgba(234, 109, 10, .35); font-weight: 700; font-size: 1.05rem; }
        .ej-pnl tr.ej-pnl-net td { background: rgba(146, 208, 80, .40); font-weight: 700; font-size: 1.15rem; }
        .ej-pnl-note { font-size: .8rem; opacity: .75; }
    </style>

    {{ $this->content }}

    @php($pnl = $this->report())
    @php($w = \App\Filament\Pages\Reports\TradingProfitAndLoss::weightAccuracy())
    @php($a = \App\Filament\Pages\Reports\TradingProfitAndLoss::amountAccuracy())
    @php($abb = fetchcurrencyabb(1))
    @php($gram = fn ($v) => number_format((float) $v, $w).' g')
    @php($money = fn ($v) => number_format((float) $v, $a))

    @foreach ([['sell', 'Sales Summary', 'Metal and making that left the company'], ['buy', 'Purchase Summary', 'Metal and making that came in']] as [$side, $summary, $subtitle])
        @php($rows = $pnl[$side]['rows'])
        @php($totals = $pnl[$side]['totals'])

        <x-filament::section>
            <x-slot name="heading">{{ $summary }}</x-slot>
            <x-slot name="description">
                {{ $subtitle }} &mdash; {{ $pnl['branch'] }},
                {{ date('d/M/Y', strtotime($pnl['from'])) }} to {{ date('d/M/Y', strtotime($pnl['to'])) }}
            </x-slot>

            <table class="ej-rt ej-pnl">
                <thead>
                    <tr>
                        <th>Transaction</th>
                        <th>Type</th>
                        <th class="num">Pure Amount</th>
                        <th class="num">Gold Price</th>
                        <th class="num">Making</th>
                        <th class="num">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td>{{ $row['label'] }}</td>
                            <td>{{ $row['type'] }}</td>
                            <td class="num {{ $row['pure_counted'] ? '' : 'ej-pnl-unfixed' }}"
                                title="{{ $row['pure_counted'] ? '' : 'Unfixed: this metal has no agreed price yet, so it is not part of Total Pure Fix' }}">
                                {{ $gram($row['pure']) }}
                            </td>
                            <td class="num">{{ $money($row['gold']) }}</td>
                            <td class="num">{{ $money($row['making']) }}</td>
                            <td class="num">{{ $money($row['total']) }}</td>
                        </tr>
                    @endforeach
                    <tr class="ej-pnl-total">
                        <td colspan="2">Total Pure Fix</td>
                        <td class="num">{{ $gram($totals['pure']) }}</td>
                        <td class="num">{{ $money($totals['gold']) }}</td>
                        <td class="num">{{ $money($totals['making']) }}</td>
                        <td class="num">{{ $money($totals['total']) }}</td>
                    </tr>
                    <tr class="ej-pnl-summary">
                        <td colspan="2">{{ $summary }}</td>
                        <td class="num">{{ $gram($totals['pure']) }}</td>
                        <td class="num" colspan="3">{{ $money($totals['total']) }} <b>{{ $abb }}</b></td>
                    </tr>
                </tbody>
            </table>

            <p class="ej-pnl-note" style="margin-top:.6rem">
                Unfixed pure weight ({{ $gram($totals['pure_unfixed']) }}, in red) is shown but not counted:
                only its making is earned, its metal is still an open position with the party until a Metal Fixing prices it.
            </p>
        </x-filament::section>
    @endforeach

    <x-filament::section>
        <x-slot name="heading">Result</x-slot>

        <table class="ej-rt ej-pnl">
            <tbody>
                <tr>
                    <td>Metal margin <span class="ej-pnl-note">(gold sold {{ $money($pnl['sell']['totals']['gold']) }} &minus; gold bought {{ $money($pnl['buy']['totals']['gold']) }})</span></td>
                    <td class="num">{{ $money($pnl['metal_margin']) }} <b>{{ $abb }}</b></td>
                </tr>
                <tr>
                    <td>Making margin <span class="ej-pnl-note">(making earned {{ $money($pnl['sell']['totals']['making']) }} &minus; making paid {{ $money($pnl['buy']['totals']['making']) }})</span></td>
                    <td class="num">{{ $money($pnl['making_margin']) }} <b>{{ $abb }}</b></td>
                </tr>
                <tr class="ej-pnl-gross">
                    <td>Gross Profit <span style="font-weight:400">({{ $money($pnl['sell']['totals']['total']) }} &minus; {{ $money($pnl['buy']['totals']['total']) }})</span></td>
                    <td class="num">{{ $money($pnl['gross_profit']) }} <b>{{ $abb }}</b></td>
                </tr>
                <tr>
                    <td>Expenses <span class="ej-pnl-note">(cheques and journals on Expense accounts, VAT free)</span></td>
                    <td class="num">&minus;{{ $money($pnl['expenses']) }} <b>{{ $abb }}</b></td>
                </tr>
                @if (abs($pnl['other_income']) > 0)
                    <tr>
                        <td>Other income <span class="ej-pnl-note">(Sales Income / Other Income accounts)</span></td>
                        <td class="num">{{ $money($pnl['other_income']) }} <b>{{ $abb }}</b></td>
                    </tr>
                @endif
                <tr class="ej-pnl-net">
                    <td>Net Profit</td>
                    <td class="num">{{ $money($pnl['net_profit']) }} <b>{{ $abb }}</b></td>
                </tr>
            </tbody>
        </table>

        @if ($pnl['position']['balanced'])
            <p style="margin-top:.75rem" class="ej-rt-pos">
                <b>Position balanced.</b> {{ $gram($pnl['position']['sell_pure']) }} of fixed metal went out and
                {{ $gram($pnl['position']['buy_pure']) }} came in, so the gross profit above is fully realised.
            </p>
        @else
            <p style="margin-top:.75rem" class="ej-rt-neg">
                <b>Open position: {{ $gram($pnl['position']['difference']) }}.</b>
                {{ $gram($pnl['position']['sell_pure']) }} of fixed metal went out against {{ $gram($pnl['position']['buy_pure']) }} in.
                The two "Total Pure Fix" figures only match once every open weight has been priced by a Metal Fixing,
                so part of the gross profit above is still an unrealised metal position rather than a trading result.
            </p>
        @endif

        <p class="ej-pnl-note" style="margin-top:.75rem">
            Every amount is VAT free and converted to {{ $abb }} with the document's own exchange rate.
            Item-level profit has its own reports: "Making PnL" for barcoded pieces and the FIFO block on the
            "Profit &amp; Loss" sheet for non-barcoded items.
        </p>
    </x-filament::section>
</x-filament-panels::page>
