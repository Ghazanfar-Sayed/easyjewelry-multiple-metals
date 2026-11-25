{{--
  Shared body of companybalancesheet.php (CompanyBalanceSheet) and profitandlosssheet.php
  (ProfitAndLossSheet): the metal-rate block, the position table with its coloured <tfoot>
  totals and the "Company Balance Summary" / "Profit/Loss Summary" boxes.

  Those two boxes really are 0 on the legacy pages — the jQuery handler that should have
  filled them threw on $('#currencyvalue').val() (a <span> has no value) before it got
  there. See App\Filament\Pages\Reports\Support\LegacyMetalRates.

  Metal types: a tab per metal (Support\HasMetalTabs). A metal tab shows that metal's grams, its rate
  box and the Metal Value of its total; "All metals" shows the Metal Value of every metal (no grams),
  the rate of each metal and no legacy summary boxes (they were grams).
--}}
<x-filament-panels::page>
    @include('filament.pages.reports.print')

    @include('filament.pages.reports.metal-tabs')

    {{ $this->content }}

    @php($totals = $this->report()['totals'])
    @php($rates = $this->valuation())
    @php($amount = \App\Filament\Pages\Reports\ReportPage::amountAccuracy())
    @php($weight = \App\Filament\Pages\Reports\ReportPage::weightAccuracy())

    @if ($totals['all'] ?? false)
    <x-filament::section>
        <x-slot name="heading">Metal Rates</x-slot>
        <x-slot name="description">Each metal is valued at its own rate per pure gram; the Metal Value adds those values up.</x-slot>

        <table class="ej-rt">
            <thead>
                <tr>
                    <th>Metal</th>
                    <th class="num">Rate (Ounce)</th>
                    <th class="num">Rate (g)</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rates['metals'] ?? [] as $name => $metalRates)
                    <tr>
                        <td>{{ $name }}</td>
                        <td class="num">{{ $metalRates['ozrate'] === null ? '' : number_format($metalRates['ozrate'], $metalRates['accuracy']) }} <b>$</b></td>
                        <td class="num">{{ $metalRates['grate'] === null ? '' : number_format($metalRates['grate'], $metalRates['accuracy']) }} <b>{{ fetchcurrencyabb(1) }}</b></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </x-filament::section>
    @else
    <x-filament::section>
        <x-slot name="heading">{{ $this->metalTabs()->show() ? 'Metal Rate — '.$this->metalTabs()->label() : 'Metal Rate' }}</x-slot>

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
    @endif

    <x-filament::section>
        <x-slot name="heading">Totals</x-slot>

        <table class="ej-rt">
            <thead>
                <tr>
                    <th class="num">{{ ($totals['all'] ?? false) ? 'Metal Value' : 'Metal Amount' }}</th>
                    @unless ($totals['all'] ?? false)
                        <th class="num">Metal Value</th>
                    @endunless
                    <th class="num">Currency Amount</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="num {{ $totals['metalclass'] }}">{!! $totals['metal'] !!}</td>
                    @unless ($totals['all'] ?? false)
                        <td class="num {{ $totals['valueclass'] }}">{!! $totals['value'] !!}</td>
                    @endunless
                    <td class="num {{ $totals['currencyclass'] }}">{!! $totals['currency'] !!}</td>
                </tr>
            </tbody>
        </table>
    </x-filament::section>

    @unless ($totals['all'] ?? false)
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
    @endunless

    {{-- Profit/Loss Sheet only: FIFO gross profit of the non-barcoded items --}}
    @if (method_exists($this, 'fifo'))
        @include('filament.pages.reports.partials.fifo-profit', ['fifo' => $this->fifo()])
    @endif
</x-filament-panels::page>
