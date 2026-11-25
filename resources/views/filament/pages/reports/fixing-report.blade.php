{{-- fixingreport.php: the metal tabs (one per metal, Support\HasMetalTabs), the list, then the legacy second table with the six totals of the open metal. --}}
<x-filament-panels::page>
    @include('filament.pages.reports.print')

    @include('filament.pages.reports.metal-tabs')

    {{ $this->content }}

    @php($totals = $this->report()['totals'])

    <x-filament::section>
        <x-slot name="heading">Totals</x-slot>

        <table class="ej-rt">
            <thead>
                <tr>
                    <th class="num">Buy (Currency to Metal) P.Weight</th>
                    <th class="num">Buy (Currency to Metal) Amount</th>
                    <th class="num">Sell (Metal to Currency) P.Weight</th>
                    <th class="num">Sell (Metal to Currency) Amount</th>
                    <th class="num">Remaining P.Weight</th>
                    <th class="num">Remaining Amount</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="num">{!! $totals['buypweight'] !!}</td>
                    <td class="num">{!! $totals['buyamount'] !!}</td>
                    <td class="num">{!! $totals['sellpweight'] !!}</td>
                    <td class="num">{!! $totals['sellamount'] !!}</td>
                    <td class="num">{!! $totals['remainingpweight'] !!}</td>
                    <td class="num">{!! $totals['remainingamount'] !!}</td>
                </tr>
            </tbody>
        </table>
    </x-filament::section>
</x-filament-panels::page>
