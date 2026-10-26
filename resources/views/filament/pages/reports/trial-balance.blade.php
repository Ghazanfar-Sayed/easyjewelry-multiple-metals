{{--
  "Reports > Trial Balance" (App\Filament\Pages\Reports\TrialBalance): the QuickBooks Dates
  filter, then the sheet shared with the Classic page (partials/trial-balance).
--}}
<x-filament-panels::page>
    @include('filament.pages.reports.print')

    {{ $this->content }}

    <x-filament::section>
        @include('partials.trial-balance', [
            'tb' => $this->report(),
            'accuracy' => \App\Filament\Pages\Reports\TrialBalance::amountAccuracy(),
            'all' => $this->isAll(),
            'link' => fn (array $row) => $this->link($row),
        ])
    </x-filament::section>
</x-filament-panels::page>
