{{-- salesfixings1.php: the figure blocks above the fixing list, plus its footer totals. --}}
<x-filament-panels::page>
    @include('filament.pages.reports.print')
    {{-- one metal at a time (Support\HasMetalTabs): Gold | Silver | … --}}
    @include('filament.pages.reports.metal-tabs')

    @php
        $figures = $this->report()['figures'];
    @endphp

    <x-filament::section>
        <table class="ej-rt">
            <tbody>
                <tr>
                    <td style="width:50%"><b>Net Sales Unfixed ({{ $figures['base'] }})</b></td>
                    <td class="num">{!! $figures['unfixed'] !!}</td>
                </tr>
            </tbody>
        </table>

        <br>

        <table class="ej-rt">
            <thead>
                <tr>
                    <th class="num">Net Sales ({{ $figures['base'] }})</th>
                    <th class="num">Net Sales (g)</th>
                    <th class="num">Metal Rebought (g)</th>
                    <th class="num">PnL (g)</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="num">{!! $figures['netsales'] !!}</td>
                    <td class="num">{!! $figures['netsalesm'] !!}</td>
                    <td class="num">{!! $figures['rebought'] !!}</td>
                    <td class="num">{!! $figures['pnl'] !!}</td>
                </tr>
            </tbody>
        </table>
    </x-filament::section>

    {{ $this->content }}

    <x-filament::section>
        <x-slot name="heading">Totals</x-slot>

        <table class="ej-rt">
            <thead>
                <tr>
                    <th class="num">Quantity</th>
                    <th class="num">Amount</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="num">{!! $figures['totalquantity'] !!}</td>
                    <td class="num">{!! $figures['totalamount'] !!}</td>
                </tr>
            </tbody>
        </table>
    </x-filament::section>
</x-filament-panels::page>
