{{-- FTA plan F16: voided documents (App\Filament\Pages\Reports\VoidedDocuments). --}}
<x-filament-panels::page>
    @php($accuracy = (int) cfg('amount_accuracy'))

    <x-filament::section>
        <div class="flex flex-wrap items-end gap-4 text-sm">
            <label><span class="block font-medium">Voided from</span>
                <input type="date" wire:model.live="fromdate" class="rounded-lg border-gray-300 text-sm dark:bg-gray-900"></label>
            <label><span class="block font-medium">To</span>
                <input type="date" wire:model.live="todate" class="rounded-lg border-gray-300 text-sm dark:bg-gray-900"></label>
            @if ($this->branches() !== [])
                <label><span class="block font-medium">Branch</span>
                    <select wire:model.live="branch" class="rounded-lg border-gray-300 text-sm dark:bg-gray-900">
                        <option value="">All</option>
                        @foreach ($this->branches() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                    </select></label>
            @endif
        </div>
    </x-filament::section>

    <x-filament::section>
        @include('partials.voided-documents', [
            'rows' => $this->rows(),
            'money' => fn (float $v): string => number_format($v, $accuracy),
        ])
    </x-filament::section>
</x-filament-panels::page>
