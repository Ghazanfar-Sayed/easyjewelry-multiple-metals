{{-- vatreport.php: the eight VAT rows, then the four summary boxes of the legacy page. --}}
<x-filament-panels::page>
    @include('filament.pages.reports.print')

    {{ $this->content }}

    @php($report = $this->report())

    <x-filament::section>
        <x-slot name="heading">Summary</x-slot>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($report['boxes'] as [$label, $value, $color])
                <div class="rounded-xl p-4 ring-1 ring-gray-950/5 dark:ring-white/10">
                    <p class="text-sm font-medium text-gray-500 dark:text-gray-400">{{ $label }}</p>
                    <p @class([
                        'mt-1 text-2xl font-bold',
                        'text-info-600 dark:text-info-400' => $color === 'info',
                        'text-success-600 dark:text-success-400' => $color === 'success',
                        'text-warning-600 dark:text-warning-400' => $color === 'warning',
                        'text-danger-600 dark:text-danger-400' => $color === 'danger',
                    ])>{{ $value }}</p>
                </div>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-panels::page>
