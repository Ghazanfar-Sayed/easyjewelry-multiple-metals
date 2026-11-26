{{-- salesfixing2.php: the three figure blocks above the fixing list, plus its footer totals. --}}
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
                    <th class="num">Net Purchase ({{ $figures['base'] }})</th>
                    <th class="num">Net Purchase (g)</th>
                    <th class="num">Manual Metal Rebought (g)</th>
                    <th class="num">PnL (g)</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="num">{!! $figures['netsales'] !!}</td>
                    <td class="num">{!! $figures['netsalesm'] !!}</td>
                    <td class="num">{!! $figures['netpurchase'] !!}</td>
                    <td class="num">{!! $figures['netpurchasem'] !!}</td>
                    <td class="num">{!! $figures['rebought'] !!}</td>
                    <td class="num">{!! $figures['pnl'] !!}</td>
                </tr>
            </tbody>
        </table>

        <br>

        <table class="ej-rt">
            <thead>
                <tr>
                    <th class="num">Net Making Cost ({{ $figures['base'] }})</th>
                    <th class="num">Net Making Sold ({{ $figures['base'] }})</th>
                    <th class="num">Net Making PnL ({{ $figures['base'] }})</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="num">{!! $figures['makingcost'] !!}</td>
                    <td class="num">{!! $figures['makingsold'] !!}</td>
                    <td class="num">{!! $figures['makingpnl'] !!}</td>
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
