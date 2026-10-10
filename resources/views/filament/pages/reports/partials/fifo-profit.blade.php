{{--
  FIFO gross profit of the non-barcoded items (App\Services\FifoProfitService), shown under the
  Profit/Loss Sheet. $fifo = FifoProfitService::summary().
--}}
@php($amount = \App\Filament\Pages\Reports\ReportPage::amountAccuracy())
@php($weight = \App\Filament\Pages\Reports\ReportPage::weightAccuracy())
@php($abb = fetchcurrencyabb(1))
@php($tone = fn (float $v) => abs($v) < 0.005 ? 'ej-rt-zero' : ($v < 0 ? 'ej-rt-neg' : 'ej-rt-pos'))
@php($money = fn (float $v) => number_format($v, $amount).' <b>'.e($abb).'</b>')
@php($grams = fn (float $v) => number_format($v, $weight).' <b>g</b>')
@php($pct = fn (?float $v) => $v === null ? '—' : number_format($v, 2).'%')

<x-filament::section>
    <x-slot name="heading">Non-barcoded items — FIFO gross profit</x-slot>
    <x-slot name="description">
        {{ date('d/m/Y', strtotime($fifo['from'])) }} – {{ date('d/m/Y', strtotime($fifo['to'])) }} · {{ $fifo['branch'] }}.
        Sales are excl. VAT; the cost of goods sold is the FIFO cost of the pure grams sold (oldest
        stock first). Metal exchanges and metal vouchers are settlements, not sales.
    </x-slot>

    <div style="overflow-x: auto">
        <table class="ej-rt">
            <thead>
                <tr>
                    <th class="num">Pure Weight Sold</th>
                    <th class="num">Sales</th>
                    <th class="num">Sales Returns</th>
                    <th class="num">Net Sales</th>
                    <th class="num">FIFO Cost of Goods Sold</th>
                    <th class="num">Gross Profit</th>
                    <th class="num">Margin</th>
                </tr>
            </thead>
            <tbody>
                <tr class="ej-rt-total">
                    <td class="num">{!! $grams($fifo['sold']) !!}</td>
                    <td class="num">{!! $money($fifo['sales']) !!}</td>
                    <td class="num">{!! $money($fifo['returns']) !!}</td>
                    <td class="num">{!! $money($fifo['net_sales']) !!}</td>
                    <td class="num">{!! $money($fifo['cogs']) !!}</td>
                    <td class="num {{ $tone($fifo['gross_profit']) }}">{!! $money($fifo['gross_profit']) !!}</td>
                    <td class="num {{ $tone($fifo['gross_profit']) }}">{{ $pct($fifo['margin']) }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    @if ($fifo['provisional'] > 0.0005)
        <p style="margin-top: .75rem; font-size: .875rem; color: #b45309">
            {{ number_format($fifo['provisional'], $weight) }} g of these sales are more than the stock recorded so far;
            their cost is provisional (last known cost per gram) until a purchase covers them.
        </p>
    @endif

    @if ($fifo['items'] !== [])
        <div style="overflow-x: auto; margin-top: 1rem">
            <table class="ej-rt">
                <thead>
                    <tr>
                        <th>Item Code</th>
                        <th>Description</th>
                        <th class="num">Pure Weight Sold</th>
                        <th class="num">Net Sales</th>
                        <th class="num">FIFO Cost</th>
                        <th class="num">Gross Profit</th>
                        <th class="num">Margin</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($fifo['items'] as $item)
                        <tr>
                            <td><b>{{ $item['item_code'] }}</b></td>
                            <td>{{ $item['description'] }}</td>
                            <td class="num">{!! $grams($item['sold']) !!}@if ($item['provisional'] > 0.0005) <span title="{{ number_format($item['provisional'], $weight) }} g provisional" style="color: #b45309">*</span>@endif</td>
                            <td class="num">{!! $money($item['sales']) !!}</td>
                            <td class="num">{!! $money($item['cogs']) !!}</td>
                            <td class="num {{ $tone($item['gross_profit']) }}">{!! $money($item['gross_profit']) !!}</td>
                            <td class="num {{ $tone($item['gross_profit']) }}">{{ $pct($item['margin']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-filament::section>

<x-filament::section collapsible collapsed>
    <x-slot name="heading">Non-barcoded stock at FIFO cost</x-slot>
    <x-slot name="description">
        All branches — every item is one cost pool, so branch transfers do not change its cost.
    </x-slot>

    <div style="overflow-x: auto">
        <table class="ej-rt">
            <thead>
                <tr>
                    <th></th>
                    <th class="num">Pure Weight</th>
                    <th class="num">Value</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($fifo['stock'] as $line)
                    <tr @class(['ej-rt-total' => in_array($line['sign'], ['', '='], true)])>
                        <td>{{ $line['sign'] }} {{ $line['label'] }}</td>
                        <td class="num">{!! $grams($line['pweight']) !!}</td>
                        <td class="num">{!! $money($line['value']) !!}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-filament::section>
