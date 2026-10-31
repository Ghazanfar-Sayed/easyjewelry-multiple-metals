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

    {{-- added after the port: the sales and purchases per VAT code of the items --}}
    <x-filament::section>
        <x-slot name="heading">By VAT Code</x-slot>
        <x-slot name="description">Every line of the sales and purchases (VAT free, returns taken off) by the VAT code of its item; the VAT columns add up to VAT on Sales − VAT on Sales Return and VAT on Purchase − VAT on Purchase Return.</x-slot>

        @include('partials.vat-by-code-table', [
            'vatCodes' => $this->vatCodes(),
            'money' => fn (float $value): string => \App\Filament\Pages\Reports\VatReport::baseMoney($value),
            'tableClass' => 'ej-rt',
            'numClass' => 'num',
        ])
    </x-filament::section>
</x-filament-panels::page>
