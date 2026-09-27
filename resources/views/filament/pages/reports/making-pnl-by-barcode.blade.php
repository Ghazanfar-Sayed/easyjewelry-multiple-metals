{{-- makingpnlbybarcode.php: the list, then the legacy <tfoot> totals. --}}
<x-filament-panels::page>
    @include('filament.pages.reports.print')

    {{ $this->content }}

    @php($totals = $this->report()['totals'])

    <x-filament::section>
        <x-slot name="heading">Totals</x-slot>

        <table class="ej-rt">
            <thead>
                <tr>
                    <th class="num">Quantity</th>
                    <th class="num">G.Weight</th>
                    <th class="num">P.Weight</th>
                    <th class="num">Cost</th>
                    <th class="num">Price</th>
                    <th class="num">PnL</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="num">{!! $totals['qty'] !!}</td>
                    <td class="num">{!! $totals['gweight'] !!}</td>
                    <td class="num">{!! $totals['pweight'] !!}</td>
                    <td class="num">{!! $totals['cost'] !!}</td>
                    <td class="num">{!! $totals['price'] !!}</td>
                    <td class="num">{!! $totals['pnl'] !!}</td>
                </tr>
            </tbody>
        </table>
    </x-filament::section>
</x-filament-panels::page>
