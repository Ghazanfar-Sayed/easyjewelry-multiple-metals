{{--
  "Reports > Profit & Loss Statement" (App\Filament\Pages\Reports\TradingProfitAndLoss):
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
        .ej-pnl-sum th, .ej-pnl-sum td { border: 1px solid rgba(100, 116, 139, .55) !important; }
        .ej-pnl-sum tr.ej-pnl-sum-title th { background: rgba(250, 204, 21, .55); color: inherit; text-align: center; font-size: 1.2rem; font-weight: 700; }
        .ej-pnl-sum td.ej-lbl { font-weight: 600; }
        .ej-pnl-sum tr.ej-pnl-sum-net td { font-weight: 700; font-size: 1.15rem; }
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
        {{-- only what left stock has a making cost of its own; the making of a purchase IS its cost --}}
        @php($cost = $side === 'sell')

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
                        @if ($cost)
                            <th class="num" title="The stock making of what went out; for reading only, not part of Total">Making Cost</th>
                        @endif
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
                            @if ($cost)
                                <td class="num">{{ $money($row['making_cost']) }}</td>
                            @endif
                            <td class="num">{{ $money($row['total']) }}</td>
                        </tr>
                    @endforeach
                    <tr class="ej-pnl-total">
                        <td colspan="2">Total Pure Fix</td>
                        <td class="num">{{ $gram($totals['pure']) }}</td>
                        <td class="num">{{ $money($totals['gold']) }}</td>
                        <td class="num">{{ $money($totals['making']) }}</td>
                        @if ($cost)
                            <td class="num">{{ $money($totals['making_cost']) }}</td>
                        @endif
                        <td class="num">{{ $money($totals['total']) }}</td>
                    </tr>
                    <tr class="ej-pnl-summary">
                        <td colspan="2">{{ $summary }}</td>
                        <td class="num">{{ $gram($totals['pure']) }}</td>
                        <td class="num" colspan="{{ $cost ? 4 : 3 }}">{{ $money($totals['total']) }} <b>{{ $abb }}</b></td>
                    </tr>
                </tbody>
            </table>

            <p class="ej-pnl-note" style="margin-top:.6rem">
                Unfixed pure weight ({{ $gram($totals['pure_unfixed']) }}, in red) is shown but not counted:
                only its making is earned, its metal is still an open position with the party until a Metal Fixing prices it.
                @if ($cost)
                    Making Cost is the making the company carried on what went out (a barcode's own making; for non-barcoded
                    items the item's current average stock making rate on the weight sold). It is for comparison with Making
                    and is not taken off Total: the making paid is already on the Purchase side.
                @endif
            </p>
        </x-filament::section>
    @endforeach

    {{-- the two sides side by side, and the making sold against its making cost --}}
    @php($ss = $pnl['sides_summary'])
    <x-filament::section>
        <table class="ej-rt ej-pnl ej-pnl-sum">
            <thead>
                <tr>
                    <th>&nbsp;</th>
                    <th class="num">Gram</th>
                    <th class="num">Amount</th>
                    <th class="num">Making Sales Amount</th>
                    <th class="num">Making Cost</th>
                    <th class="num">PnL</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="ej-lbl">Sales</td>
                    <td class="num">{{ $gram($ss['sales']['pure']) }}</td>
                    <td class="num">{{ $money($ss['sales']['amount']) }}</td>
                    <td class="num">{{ $money($ss['sales']['making']) }}</td>
                    <td class="num">{{ $money($ss['sales']['making_cost']) }}</td>
                    <td class="num">{{ $money($ss['sales']['pnl']) }}</td>
                </tr>
                <tr>
                    <td class="ej-lbl">Purchase</td>
                    <td class="num">{{ $gram($ss['purchase']['pure']) }}</td>
                    <td class="num">{{ $money($ss['purchase']['amount']) }}</td>
                    <td>&nbsp;</td>
                    <td>&nbsp;</td>
                    <td>&nbsp;</td>
                </tr>
                <tr class="ej-pnl-sum-net">
                    <td>&nbsp;</td>
                    <td class="num">{{ $gram($ss['difference']['pure']) }}</td>
                    <td class="num">{{ $money($ss['difference']['amount']) }}</td>
                    <td>&nbsp;</td>
                    <td>&nbsp;</td>
                    <td class="num">{{ $money($ss['difference']['pnl']) }}</td>
                </tr>
            </tbody>
        </table>

        <p class="ej-pnl-note" style="margin-top:.6rem">
            Gram and Amount are each side's Total Pure Fix and Total; the last line is purchase &minus; sales on the grams
            and sales &minus; purchase on the amount. PnL is the making sold less its making cost.
        </p>
    </x-filament::section>

    {{--
      The old "Result" section: the same figures as the Summary Report below, one per line with its
      arithmetic spelled out (metal margin and making margin separately, gross profit, the two stock
      results, expenses and net profit). The summary replaced it, so it is commented out rather than
      deleted — put it back by removing this comment.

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
                    <td>Metal Exchange gain &amp; loss
                        <span class="ej-pnl-note">(exchanges of the period: {{ $gram($pnl['metal_exchange']['pure_in']) }} in
                        &minus; {{ $gram($pnl['metal_exchange']['pure_out']) }} out = {{ $gram($pnl['metal_exchange']['pure']) }}, and the making with it)</span></td>
                    <td class="num">{{ $money($pnl['metal_exchange']['making']) }} <b>{{ $abb }}</b></td>
                </tr>
                <tr>
                    <td>Revaluation gain &amp; loss
                        <span class="ej-pnl-note">({{ $pnl['revaluation']['documents'] }} posted metal revaluation{{ $pnl['revaluation']['documents'] == 1 ? '' : 's' }}:
                        {{ $gram($pnl['revaluation']['pure']) }} of stock re-weighed)</span></td>
                    <td class="num">{{ $money($pnl['revaluation']['making']) }} <b>{{ $abb }}</b></td>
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
    </x-filament::section>
    --}}

    {{-- the business guidance sheet's own summary: every figure of the page on one grid --}}
    <x-filament::section>
        <table class="ej-rt ej-pnl ej-pnl-sum">
            <thead>
                <tr class="ej-pnl-sum-title"><th colspan="4">Summary Report Profit &amp; Loss</th></tr>
                <tr>
                    <th>&nbsp;</th>
                    <th class="num">Metal (g)</th>
                    <th class="num">Gold Amount</th>
                    <th class="num">Making Amount</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($pnl['summary']['rows'] as $row)
                    <tr>
                        <td class="ej-lbl" title="{{ $row['note'] }}">{{ $row['label'] }}</td>
                        <td class="num">@if ($row['metal'] === null)&nbsp;@else{{ $gram($row['metal']) }}@endif</td>
                        <td class="num">@if ($row['gold'] === null)&nbsp;@else{{ $money($row['gold']) }}@endif</td>
                        <td class="num">{{ $money($row['amount']) }}</td>
                    </tr>
                @endforeach
                <tr class="ej-pnl-sum-net">
                    <td class="ej-lbl">Net Profit</td>
                    <td colspan="3" style="text-align:center">{{ $money($pnl['summary']['net_profit']) }} <b>{{ $abb }}</b></td>
                </tr>
            </tbody>
        </table>

        <p class="ej-pnl-note" style="margin-top:.6rem">
            Sales and Purchase are the two sides above; Gross Profit is sales &minus; purchase on the two amount columns and
            purchase &minus; sales on the metal, because the metal the company bought and did not sell is what it still holds.
            Net Profit adds up the amount columns from Gross Profit down &mdash; expenses carry their minus sign, so the column
            sums to it. Expenses have no weight of their own: cheques and journals are money only.
        </p>

        <p class="ej-pnl-note" style="margin-top:.75rem">
            Every amount is VAT free and converted to {{ $abb }} with the document's own exchange rate.
            Item-level profit has its own reports: "Making PnL" for barcoded pieces and the FIFO block on the
            "Profit &amp; Loss" sheet for non-barcoded items.
        </p>

        @if ($pnl['position']['balanced'])
            <p style="margin-top:.75rem" class="ej-rt-pos">
                <b>Position balanced.</b> {{ $gram($pnl['position']['sell_pure']) }} of fixed metal went out and
                {{ $gram($pnl['position']['buy_pure']) }} came in, so the gross profit in the summary above is fully realised.
            </p>
        @else
            <p style="margin-top:.75rem" class="ej-rt-neg">
                <b>Open position: {{ $gram($pnl['position']['difference']) }}.</b>
                {{ $gram($pnl['position']['sell_pure']) }} of fixed metal went out against {{ $gram($pnl['position']['buy_pure']) }} in.
                The two "Total Pure Fix" figures only match once every open weight has been priced by a Metal Fixing,
                so part of the gross profit in the summary above is still an unrealised metal position rather than a trading result.
            </p>
        @endif

    </x-filament::section>
</x-filament-panels::page>
