{{-- Report page whose whole body is one Filament table (no filter schema). --}}
<x-filament-panels::page>
    @include('filament.pages.reports.print')

    {{ $this->table }}
</x-filament-panels::page>
