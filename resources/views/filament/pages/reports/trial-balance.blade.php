{{--
  "Reports > Trial Balance" (App\Filament\Pages\Reports\TrialBalance): the QuickBooks Dates
  filter, the Currency / Gold / Silver tabs, then the open sheet — the currency one shared with the
  Classic page (partials/trial-balance), or a metal's party account (partials/metal-ledger).
--}}
<x-filament-panels::page>
    @include('filament.pages.reports.print')

    {{ $this->content }}

    <x-filament::tabs class="ej-no-print">
        @foreach ($this->sheets() as $key => [$label])
            <x-filament::tabs.item :active="$this->sheet() === $key" wire:click="setSheet('{{ $key }}')">
                {{ $label }}
            </x-filament::tabs.item>
        @endforeach
    </x-filament::tabs>

    <x-filament::section>
        @if ($this->sheet() === 'currency')
            @include('partials.trial-balance', [
                'tb' => $this->report(),
                'accuracy' => \App\Filament\Pages\Reports\TrialBalance::amountAccuracy(),
                'all' => $this->isAll(),
                'link' => fn (array $row) => $this->link($row),
            ])
        @else
            @include('partials.metal-ledger', [
                'ledger' => $this->ledger(),
                'accuracy' => \App\Filament\Pages\Reports\TrialBalance::weightAccuracy(),
                'all' => $this->isAll(),
            ])
        @endif
    </x-filament::section>
</x-filament-panels::page>
