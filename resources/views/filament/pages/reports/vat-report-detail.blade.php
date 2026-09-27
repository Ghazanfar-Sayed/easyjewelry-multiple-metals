{{-- vatreportdetail.php: the document list, then the legacy <tfoot> (total | VAT balance). --}}
<x-filament-panels::page>
    @include('filament.pages.reports.print')

    {{ $this->content }}

    @php($report = $this->report())
    @php($accuracy = \App\Filament\Pages\Reports\ReportPage::amountAccuracy())
    @php($abb = fetchcurrencyabb(1))

    <x-filament::section>
        <x-slot name="heading">Totals</x-slot>

        <table class="ej-rt">
            <thead>
                <tr>
                    <th class="num">Total</th>
                    <th class="num">VAT Balance</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="num">{{ number_format($report['total'], $accuracy) }} <b>{{ $abb }}</b></td>
                    <td class="num">{{ number_format($report['vatbalance'], $accuracy) }} <b>{{ $abb }}</b></td>
                </tr>
            </tbody>
        </table>
    </x-filament::section>
</x-filament-panels::page>
