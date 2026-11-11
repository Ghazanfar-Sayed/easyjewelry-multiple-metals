{{-- FTA plan F15: the FTA Audit File (App\Filament\Pages\Reports\FtaAuditFile). --}}
<x-filament-panels::page>
    @php([$data, $problems] = $this->faf())
    @php($accuracy = (int) cfg('amount_accuracy'))

    <x-filament::section>
        <p class="mb-3 text-sm">The FTA Audit File (FAF, version {{ \App\Services\FafExportService::VERSION }}) is the CSV file the FTA asks for during a
            tax audit: company details, every purchase and supply line with its tax code, and the general ledger of the period.</p>
        <div class="flex flex-wrap items-end gap-4 text-sm">
            <label><span class="block font-medium">From</span>
                <input type="date" wire:model.live="fromdate" class="rounded-lg border-gray-300 text-sm dark:bg-gray-900"></label>
            <label><span class="block font-medium">To</span>
                <input type="date" wire:model.live="todate" class="rounded-lg border-gray-300 text-sm dark:bg-gray-900"></label>
        </div>
    </x-filament::section>

    <x-filament::section>
        @include('partials.faf-summary', [
            'data' => $data,
            'problems' => $problems,
            'money' => fn (float $v): string => number_format($v, $accuracy),
        ])
    </x-filament::section>
</x-filament-panels::page>
