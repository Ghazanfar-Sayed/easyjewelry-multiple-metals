{{--
  Making P&L (App\Filament\Pages\Reports\GoldLedger\GoldMakingPnl): the statement — one row per
  making event kind and the total. Every figure is already formatted (EventPnlPage::report()).
--}}
<x-filament::section>
    <x-slot name="heading">Making statement</x-slot>
    <x-slot name="description">
        {{ $period }} &middot; making charged against the making the company paid for the same piece / weight.
    </x-slot>

    <div style="overflow-x: auto">
        <table class="ej-rt">
            <thead>
                <tr>
                    <th>Transaction</th>
                    <th class="num">Lines</th>
                    <th class="num">Gross g</th>
                    <th class="num">Making revenue</th>
                    <th class="num">Making cost</th>
                    <th class="num">Carried to new pieces</th>
                    <th class="num">Making P&amp;L</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($statement as $row)
                    <tr>
                        <td>{{ $row['label'] }}</td>
                        <td class="num">{{ $row['count'] }}</td>
                        <td class="num">{!! $row['gross'] !!}</td>
                        <td class="num">{!! $row['revenue'] !!}</td>
                        <td class="num">{!! $row['cost'] !!}</td>
                        <td class="num">{!! $row['carried'] !!}</td>
                        <td class="num {{ $row['tone'] }}">{!! $row['realized'] !!}</td>
                    </tr>
                @endforeach
                <tr class="ej-rt-total">
                    <td>Total</td>
                    <td class="num">{{ $totals['count'] }}</td>
                    <td class="num">{!! $totals['gross'] !!}</td>
                    <td class="num">{!! $totals['revenue'] !!}</td>
                    <td class="num">{!! $totals['cost'] !!}</td>
                    <td class="num">{!! $totals['carried'] !!}</td>
                    <td class="num {{ $totals['tone'] }}">{!! $totals['realized'] !!}</td>
                </tr>
            </tbody>
        </table>
    </div>

    <p class="ej-gl-note">
        Making cost is the acquired making of purchased jewellery (a barcode piece: its own layer; weight stock: FIFO by gross gram) &mdash;
        not a manufacturing profit. A metal revaluation re-states the live making rate of the stock but never this recorded cost.
        "Carried to new pieces" is the making of the pieces an exchange took out, carried into the pieces it brought in: it is not a loss.
        A line flagged "Cost estimated" had no making layer left and was costed at the item's last making cost.
    </p>
</x-filament::section>
