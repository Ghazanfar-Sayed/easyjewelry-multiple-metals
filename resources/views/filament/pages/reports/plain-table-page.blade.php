{{-- Report page whose whole body is one Filament table (no filter schema); the metal tabs on top when the page has them (Support\HasMetalTabs). --}}
<x-filament-panels::page>
    @include('filament.pages.reports.print')

    @if (method_exists($this, 'metalTabs'))
        @include('filament.pages.reports.metal-tabs')
    @endif

    {{ $this->table }}
</x-filament-panels::page>
