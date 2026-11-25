{{-- The Filament Party Statement (App\Filament\Pages\Reports\PartyStatement): the metal tabs of the
     party's branch (All metals | Gold | Silver …, Support\HasMetalTabs) above the ledger table. --}}
<x-filament-panels::page>
    @include('filament.pages.reports.metal-tabs')

    {{ $this->table }}
</x-filament-panels::page>
