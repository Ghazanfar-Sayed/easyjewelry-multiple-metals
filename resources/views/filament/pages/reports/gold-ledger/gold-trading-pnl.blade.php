{{--
  Gold Trading P&L (App\Filament\Pages\Reports\GoldLedger\GoldTradingPnl): the statement — one row
  per gold event kind and the total; the grams no priced gold covered stand apart, excluded.
  Every figure is already formatted (EventPnlPage::report()).
--}}
<x-filament::section>
    <x-slot name="heading">Gold trading statement</x-slot>
    <x-slot name="description">
        {{ $period }} &middot; priced gold only: pure grams at the agreed rate against their FIFO acquisition cost.
    </x-slot>

    <div style="overflow-x: auto">
        <table class="ej-rt">
            <thead>
                <tr>
                    <th>Transaction</th>
                    <th class="num">Lines</th>
                    <th class="num">Pure g</th>
                    <th class="num">Gold sales value</th>
                    <th class="num">FIFO cost</th>
                    <th class="num">Realised P&amp;L</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($statement as $row)
                    <tr>
                        <td>{{ $row['label'] }}</td>
                        <td class="num">{{ $row['count'] }}</td>
                        <td class="num">{!! $row['qty'] !!}</td>
                        <td class="num">{!! $row['revenue'] !!}</td>
                        <td class="num">{!! $row['cost'] !!}</td>
                        <td class="num {{ $row['tone'] }}">{!! $row['realized'] !!}</td>
                    </tr>
                @endforeach
                <tr class="ej-rt-total">
                    <td>Total</td>
                    <td class="num">{{ $totals['count'] }}</td>
                    <td class="num">{!! $totals['qty'] !!}</td>
                    <td class="num">{!! $totals['revenue'] !!}</td>
                    <td class="num">{!! $totals['cost'] !!}</td>
                    <td class="num {{ $totals['tone'] }}">{!! $totals['realized'] !!}</td>
                </tr>
                @if ($uncovered)
                    <tr class="ej-gl-memo">
                        <td colspan="2">Not covered by priced gold &mdash; excluded from the realised result</td>
                        <td class="num">{!! $uncovered['qty'] !!}</td>
                        <td class="num">{!! $uncovered['revenue'] !!}</td>
                        <td class="num" colspan="2">&nbsp;</td>
                    </tr>
                @endif
            </tbody>
        </table>
    </div>

    <p class="ej-gl-note">
        Fix sales: gold value of the line (excl. making and VAT) &minus; FIFO cost. Sell fixings: agreed amount &minus; FIFO cost.
        Fix purchase returns: supplier credit &minus; FIFO cost (the returned bill's own layers first). Fix sales returns:
        &minus; refund + the cost the sale took out. Cost adjustments: a priced purchase re-priced after its gold was sold.
        @if ($uncovered)
            The grams in the italic row were sold while no priced gold covered them (possible only in history, before go-live):
            their sales value is in "Gold sales value" but not in the realised result &mdash; see Ledger Reconciliation.
        @endif
    </p>
</x-filament::section>
