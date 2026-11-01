{{--
  balancesheet.php: the partners table (with its <tfoot> totals), then the three
  single-figure blocks Sales, Inventory and Sales + Inventory.
--}}
<x-filament-panels::page>
    @include('filament.pages.reports.print')

    @php($totals = $this->report()['totals'])

    <x-filament::section>
        <x-slot name="heading">Capital (Partners &amp; Equities)</x-slot>

        {{ $this->table }}

        <table class="ej-rt" style="margin-top:.75rem">
            <tfoot>
                <tr>
                    {{-- the partners above are the breakdown of the Shareholders account --}}
                    <th>{{ \App\Models\Account::shareholdersLabel() }}</th>
                    <th class="num">{!! $totals['metal'] !!}</th>
                    <th class="num">{!! $totals['currency'] !!}</th>
                </tr>
            </tfoot>
        </table>
    </x-filament::section>

    @foreach ([['Sales', 'sales'], ['Inventory', 'inventory'], ['Sales + Inventory', 'salesplusinventory']] as [$heading, $key])
        <x-filament::section>
            <x-slot name="heading">{{ $heading }}</x-slot>

            <table class="ej-rt">
                <thead>
                    <tr><th class="num">Metal Weight</th></tr>
                </thead>
                <tbody>
                    <tr><td class="num">{!! $totals[$key] !!}</td></tr>
                </tbody>
            </table>
        </x-filament::section>
    @endforeach
</x-filament-panels::page>
