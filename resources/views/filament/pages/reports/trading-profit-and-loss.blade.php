{{--
  "Reports > Profit & Loss Statement" (App\Filament\Pages\Reports\TradingProfitAndLoss):
  the two sides of the business guidance sheet — metal out, split into gold value and making,
  against the priced metal that came in — followed by the Gold Summary, the Making Summary and
  the revaluation, metal exchange and expenses section.
  Metal tabs (HasMetalTabs): "All metals" is money only (showGrams() false), a metal tab that metal's
  lines and grams; metalName() names the price and the summary ("Silver Price", "Metal Summary").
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
        .ej-pnl-sum td.ej-lbl { font-weight: 600; }
        .ej-pnl-sum tr.ej-pnl-sum-net td { font-weight: 700; font-size: 1.15rem; }
    </style>

    {{ $this->content }}

    @include('filament.pages.reports.metal-tabs')
    @php($showGrams = $this->showGrams())
    @php($metalName = $this->metalName())
    @if ($this->reportMetal() !== null)
        <p class="ej-pnl-note">{{ \App\Services\TradeReportMetal::NOTE }} Expenses and other income belong to no metal: they are on All metals only.</p>
    @elseif (! $showGrams)
        <p class="ej-pnl-note">All metals: money only. Open a metal tab for its grams.</p>
    @endif

    @php($pnl = $this->report())
    @php($w = \App\Filament\Pages\Reports\TradingProfitAndLoss::weightAccuracy())
    @php($a = \App\Filament\Pages\Reports\TradingProfitAndLoss::amountAccuracy())
    @php($abb = fetchcurrencyabb(1))
    @php($gram = fn ($v) => number_format((float) $v, $w).' g')
    @php($money = fn ($v) => number_format((float) $v, $a))

    @foreach ([['sell', 'Sales Summary', 'Metal and making that left the company'], ['buy', 'Purchase Summary', 'Priced metal that came in']] as [$side, $summary, $subtitle])
        @php($rows = $pnl[$side]['rows'])
        @php($totals = $pnl[$side]['totals'])
        {{-- the purchase side is priced metal only: no making, so no Total either (it would be the Metal Price again) --}}
        @php($sell = $side === 'sell')
        {{-- a Stones column only when the sales of the period carried stones (App\Support\Stones) --}}
        @php($stones = $sell && round((float) ($totals['stones'] ?? 0), $a) != 0)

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
                        @if ($showGrams)
                            <th class="num">Pure Amount</th>
                        @endif
                        <th class="num">{{ $metalName }} Price</th>
                        @if ($sell)
                            <th class="num">Making</th>
                            @if ($stones)
                                <th class="num">Stones</th>
                            @endif
                            <th class="num" title="The stock making of what went out; for reading only, not part of Total">Making Cost</th>
                            <th class="num">Total</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td>{{ $row['label'] }}</td>
                            <td>{{ $row['type'] }}</td>
                            @if ($showGrams)
                                <td class="num {{ $row['pure_counted'] ? '' : 'ej-pnl-unfixed' }}"
                                    title="{{ $row['pure_counted'] ? '' : 'Unfixed: this metal has no agreed price yet, so it is not part of Total Pure Fix' }}">
                                    {{ $gram($row['pure']) }}
                                </td>
                            @endif
                            <td class="num">{{ $money($row['gold']) }}</td>
                            @if ($sell)
                                <td class="num">{{ $money($row['making']) }}</td>
                                @if ($stones)
                                    <td class="num">{{ $money($row['stones'] ?? 0) }}</td>
                                @endif
                                <td class="num">{{ $money($row['making_cost']) }}</td>
                                <td class="num">{{ $money($row['total']) }}</td>
                            @endif
                        </tr>
                    @endforeach
                    {{-- on the purchase side it would repeat the Purchase Summary line below it --}}
                    @if ($sell)
                        <tr class="ej-pnl-total">
                            <td colspan="2">{{ $showGrams ? 'Total Pure Fix' : 'Total' }}</td>
                            @if ($showGrams)
                                <td class="num">{{ $gram($totals['pure']) }}</td>
                            @endif
                            <td class="num">{{ $money($totals['gold']) }}</td>
                            <td class="num">{{ $money($totals['making']) }}</td>
                            @if ($stones)
                                <td class="num">{{ $money($totals['stones']) }}</td>
                            @endif
                            <td class="num">{{ $money($totals['making_cost']) }}</td>
                            <td class="num">{{ $money($totals['total']) }}</td>
                        </tr>
                    @endif
                    <tr class="ej-pnl-summary">
                        <td colspan="2">{{ $summary }}</td>
                        @if ($showGrams)
                            <td class="num">{{ $gram($totals['pure']) }}</td>
                        @endif
                        <td class="num" colspan="{{ $sell ? ($stones ? 5 : 4) : 1 }}">{{ $money($totals['total']) }} <b>{{ $abb }}</b></td>
                    </tr>
                </tbody>
            </table>

            <p class="ej-pnl-note" style="margin-top:.6rem">
                @if ($sell)
                    @if ($showGrams)
                        Unfixed pure weight ({{ $gram($totals['pure_unfixed']) }}, in red) is shown but not counted:
                        only its making is earned, its metal is still an open position with the party until a Metal Fixing prices it.
                    @else
                        Unfix documents count only their making: their metal is still an open position with the party until a Metal Fixing prices it.
                    @endif
                    Making Cost is the making the company carried on what went out (a barcode's own making; for non-barcoded
                    items the item's current average stock making rate on the weight sold, or its last rate once it is sold out). It is for comparison with Making
                    and is not taken off Total.
                @else
                    Priced metal only: Unfix purchases and sales returns are left out, and the making on the Fix lines is not counted.
                @endif
            </p>
        </x-filament::section>
    @endforeach

    {{-- the two sides side by side: their priced gold, then the making on its own --}}
    @php($gs = $pnl['gold_summary'])
    <x-filament::section>
        <x-slot name="heading">{{ $metalName }} Summary</x-slot>

        <table class="ej-rt ej-pnl ej-pnl-sum">
            <thead>
                <tr>
                    <th>&nbsp;</th>
                    @if ($showGrams)
                        <th class="num">Gram</th>
                    @endif
                    <th class="num">Amount</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="ej-lbl">Sales</td>
                    @if ($showGrams)
                        <td class="num">{{ $gram($gs['sales']['pure']) }}</td>
                    @endif
                    <td class="num">{{ $money($gs['sales']['amount']) }}</td>
                </tr>
                <tr>
                    <td class="ej-lbl">Purchase</td>
                    @if ($showGrams)
                        <td class="num">{{ $gram($gs['purchase']['pure']) }}</td>
                    @endif
                    <td class="num">{{ $money($gs['purchase']['amount']) }}</td>
                </tr>
                <tr class="ej-pnl-sum-net">
                    <td>&nbsp;</td>
                    @if ($showGrams)
                        <td class="num">{{ $gram($gs['difference']['pure']) }}</td>
                    @endif
                    <td class="num">{{ $money($gs['difference']['amount']) }}</td>
                </tr>
            </tbody>
        </table>

        <p class="ej-pnl-note" style="margin-top:.6rem">
            @if ($showGrams)
                Gram and Amount are each side's fixed pure weight and metal value; the last line is purchase &minus; sales on the grams
                and sales &minus; purchase on the amount.
            @else
                Amount is each side's metal value; the last line is sales &minus; purchase. Each metal's grams, and whether its
                position is balanced, are on that metal's tab.
            @endif
        </p>

        @if (! $showGrams)
            {{-- grams of different metals are never added: the position is read per metal, on its tab --}}
        @elseif ($pnl['position']['balanced'])
            <p style="margin-top:.75rem" class="ej-rt-pos">
                <b>Position balanced.</b> {{ $gram($pnl['position']['sell_pure']) }} of fixed metal went out and
                {{ $gram($pnl['position']['buy_pure']) }} came in, so the gold difference above is fully realised.
            </p>
        @else
            <p style="margin-top:.75rem" class="ej-rt-neg">
                <b>Open position: {{ $gram($pnl['position']['difference']) }}.</b>
                {{ $gram($pnl['position']['sell_pure']) }} of fixed metal went out against {{ $gram($pnl['position']['buy_pure']) }} in.
                The fixed weights of the two sides only match once every open weight has been priced by a Metal Fixing,
                so part of the gold difference above is still an unrealised metal position rather than a trading result.
            </p>
        @endif
    </x-filament::section>

    @php($ms = $pnl['making_summary'])
    <x-filament::section>
        <x-slot name="heading">Making Summary</x-slot>

        <table class="ej-rt ej-pnl ej-pnl-sum">
            <thead>
                <tr>
                    <th class="num">Sell</th>
                    <th class="num">Cost</th>
                    <th class="num">Profit &amp; Loss</th>
                </tr>
            </thead>
            <tbody>
                <tr class="ej-pnl-sum-net">
                    <td class="num">{{ $money($ms['sell']) }}</td>
                    <td class="num">{{ $money($ms['cost']) }}</td>
                    <td class="num">{{ $money($ms['pnl']) }}</td>
                </tr>
            </tbody>
        </table>

        <p class="ej-pnl-note" style="margin-top:.6rem">
            Sell is the making charged on what went out (the Making total of the Sales Summary, Fix and Unfix); Cost is the
            making the company carried on it (its Making Cost total); Profit &amp; Loss is sell &minus; cost.
        </p>
    </x-filament::section>

    {{-- outside the two sides: the two stock results of the period and what it spent --}}
    <x-filament::section>
        <x-slot name="heading">Revaluation, Metal Exchange &amp; Expenses</x-slot>

        <table class="ej-rt ej-pnl ej-pnl-sum">
            <thead>
                <tr>
                    <th>&nbsp;</th>
                    @if ($showGrams)
                        <th class="num">Gram</th>
                    @endif
                    <th class="num">Amount</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="ej-lbl">Revaluation Gain &amp; Loss</td>
                    @if ($showGrams)
                        <td class="num">{{ $gram($pnl['revaluation']['pure']) }}</td>
                    @endif
                    <td class="num">{{ $money($pnl['revaluation']['making']) }}</td>
                </tr>
                <tr>
                    <td class="ej-lbl">Metal Exchange Gain &amp; Loss</td>
                    @if ($showGrams)
                        <td class="num">{{ $gram($pnl['metal_exchange']['pure']) }}</td>
                    @endif
                    <td class="num">{{ $money($pnl['metal_exchange']['making']) }}</td>
                </tr>
                {{-- metal bought at another purity than the item's standard one (App\Support\PurityDifference) --}}
                @if ($pnl['purity_difference']['documents'] > 0)
                    <tr>
                        <td class="ej-lbl">Purity Difference Gain &amp; Loss</td>
                        @if ($showGrams)
                            <td class="num">{{ $gram($pnl['purity_difference']['pure']) }}</td>
                        @endif
                        <td class="num">{{ $money($pnl['purity_difference']['amount']) }}</td>
                    </tr>
                @endif
                <tr>
                    <td class="ej-lbl">Total Expenses</td>
                    @if ($showGrams)
                        <td class="num">&nbsp;</td>
                    @endif
                    @if ($pnl['overheads_on_all'])
                        <td class="num ej-pnl-note">on All metals</td>
                    @else
                        <td class="num">{{ $money($pnl['expenses']) }}</td>
                    @endif
                </tr>
            </tbody>
        </table>

        <p class="ej-pnl-note" style="margin-top:.6rem">
            Revaluation is the posted metal revaluations of the period, their new pure weight and making less the old. Metal Exchange
            is the pure weight and making that came in less what went out on the exchanges of the period. On both, a positive figure
            is a gain and a negative one a loss. Total Expenses is the cheques and journals on Expense accounts in the period, VAT free;
            the opening balances of those accounts are not part of it.
            @if ($pnl['purity_difference']['documents'] > 0)
                Purity Difference is the metal bought at a purity above (loss) or below (gain) the item's standard purity, less what
                was returned: the purchases above are at the standard purity, as the stock is. An Unfix purchase counts in grams
                only, a Fix one also in money.
            @endif
        </p>

        <p class="ej-pnl-note" style="margin-top:.75rem">
            Every amount is VAT free and converted to {{ $abb }} with the document's own exchange rate.
            Non-barcoded item profit has its own report: the FIFO block on the "Profit &amp; Loss" sheet.
        </p>
    </x-filament::section>

    {{--
      The old "Result" section: one figure per line with its arithmetic spelled out (metal margin and
      making margin separately, gross profit, the two stock results, expenses and net profit). It is
      commented out rather than deleted — put it back by removing this comment.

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
                    <td>{{ $pnl['net_profit_label'] ?? 'Net Profit' }}</td>
                    <td class="num">{{ $money($pnl['net_profit']) }} <b>{{ $abb }}</b></td>
                </tr>
            </tbody>
        </table>
    </x-filament::section>
    --}}
</x-filament-panels::page>
