{{--
  Shared body of companybalancesheet.php (CompanyBalanceSheet) and profitandlosssheet.php
  (ProfitAndLossSheet): the metal-rate block, the position table with its coloured <tfoot>
  totals and the "Company Balance Summary" / "Profit/Loss Summary" boxes.

  Those two boxes really are 0 on the legacy pages — the jQuery handler that should have
  filled them threw on $('#currencyvalue').val() (a <span> has no value) before it got
  there. See App\Filament\Pages\Reports\Support\LegacyMetalRates.
--}}
<x-filament-panels::page>
    @include('filament.pages.reports.print')

    {{ $this->content }}

    @php($totals = $this->report()['totals'])
    @php($rates = $this->valuation())
    @php($amount = \App\Filament\Pages\Reports\ReportPage::amountAccuracy())
    @php($weight = \App\Filament\Pages\Reports\ReportPage::weightAccuracy())

    <x-filament::section>
        <x-slot name="heading">Metal Rate</x-slot>

        <table class="ej-rt">
            <thead>
                <tr>
                    <th class="num">Rate (Ounce)</th>
                    <th class="num">Rate (g)</th>
                    <th class="num">Exchange Rate</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="num">{{ $rates['ozrate'] === null ? '' : number_format($rates['ozrate'], $rates['accuracy']) }} <b>$</b></td>
                    <td class="num">{{ $rates['grate'] === null ? '' : number_format($rates['grate'], $rates['accuracy']) }} <b>AED</b></td>
                    <td class="num">{{ number_format($rates['exchangerate'], $rates['accuracy']) }} <b>$/AED</b></td>
                </tr>
            </tbody>
        </table>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Totals</x-slot>

        <table class="ej-rt">
            <thead>
                <tr>
                    <th class="num">Metal Amount</th>
                    <th class="num">Currency Amount</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="num {{ $totals['metalclass'] }}">{!! $totals['metal'] !!}</td>
                    <td class="num {{ $totals['currencyclass'] }}">{!! $totals['currency'] !!}</td>
                </tr>
            </tbody>
        </table>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">{{ $this->summaryHeading() }}</x-slot>
        <x-slot name="description">
            Legacy quirk: both boxes stayed at 0 on the old page (a JavaScript error aborted the
            valuation before it was written).
        </x-slot>

        <table class="ej-rt">
            <thead>
                <tr>
                    <th class="num">Metal Value</th>
                    <th class="num">Currency Value</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="num">{{ number_format(0, $weight) }} <b>g</b></td>
                    <td class="num">{{ number_format(0, $amount) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                </tr>
            </tbody>
        </table>
    </x-filament::section>

    {{-- Profit/Loss Sheet only: FIFO gross profit of the non-barcoded items --}}
    @if (method_exists($this, 'fifo'))
        @include('filament.pages.reports.partials.fifo-profit', ['fifo' => $this->fifo()])
    @endif
</x-filament-panels::page>
