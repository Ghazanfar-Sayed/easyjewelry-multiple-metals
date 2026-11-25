{{--
  "Reports > Year-End Statement" (App\Filament\Pages\Reports\YearEndStatement): the Year / Branch
  filter, the metal tabs (none in the "Print all metals" pack), then the statement shared with the
  Classic page (partials/year-end-statement).
--}}
<x-filament-panels::page>
    @include('filament.pages.reports.print')

    <div class="ej-no-print">
        {{ $this->content }}
    </div>

    @unless ($this->full)
        @include('filament.pages.reports.metal-tabs')
    @endunless

    @php($ye = $this->statement())

    <x-filament::section>
        @include('partials.year-end-statement', [
            'ye' => $ye,
            'parts' => $ye['parts'],
            'accuracy' => \App\Filament\Pages\Reports\YearEndStatement::amountAccuracy(),
            'weight' => \App\Filament\Pages\Reports\YearEndStatement::weightAccuracy(),
            'printedBy' => auth()->user()?->username,
            'link' => fn (array $line) => $this->link($line, $ye),
        ])
    </x-filament::section>
</x-filament-panels::page>
