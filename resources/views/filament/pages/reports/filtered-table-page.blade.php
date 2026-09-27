{{-- Report page built on App\Filament\Pages\Reports\ReportPage: filter schema + table. --}}
<x-filament-panels::page>
    @include('filament.pages.reports.print')

    {{ $this->content }}
</x-filament-panels::page>
