{{-- companybalancesheetreport.php: the four VAT rows, then the legacy <tfoot> balance. --}}
<x-filament-panels::page>
    @include('filament.pages.reports.print')

    {{ $this->content }}

    <x-filament::section>
        <x-slot name="heading">{{ \App\Support\AccountCodes::vatPayableLabel(false, true) }}</x-slot>

        <table class="ej-rt">
            <tfoot>
                <tr>
                    <th>{{ \App\Support\AccountCodes::vatPayableLabel(false, true) }}</th>
                    <th class="num">{!! $this->report()['vatbalance'] !!}</th>
                </tr>
            </tfoot>
        </table>
    </x-filament::section>
</x-filament-panels::page>
