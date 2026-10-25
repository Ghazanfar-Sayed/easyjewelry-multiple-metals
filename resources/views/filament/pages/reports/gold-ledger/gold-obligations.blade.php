{{--
  Gold Obligations (App\Filament\Pages\Reports\GoldLedger\GoldObligations): the totals; the parties
  are the table underneath. Every figure is already formatted (GoldObligations::report()).
--}}
<div class="ej-gl-grid">
    <x-filament::section>
        <x-slot name="heading">Receivable</x-slot>
        <x-slot name="description">Parties owe the company {{ $metal }}.</x-slot>

        <p style="font-size: 1.35rem; font-weight: 700" class="ej-rt-pos">{!! $receivable !!}</p>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Payable</x-slot>
        <x-slot name="description">The company owes parties {{ $metal }}.</x-slot>

        <p style="font-size: 1.35rem; font-weight: 700" class="ej-rt-neg">{!! $payable !!}</p>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Scope</x-slot>

        <p class="ej-gl-note" style="margin-top: 0">
            Up to {{ $to }} &middot; {{ $branch }} (the party's branch) &middot; {{ $parties }} part{{ $parties === 1 ? 'y' : 'ies' }} with a balance.
            Pure grams of Unfix documents, settled FIFO by fixings, metal vouchers and returns. Hedge positions are not part of it.
        </p>
    </x-filament::section>
</div>
