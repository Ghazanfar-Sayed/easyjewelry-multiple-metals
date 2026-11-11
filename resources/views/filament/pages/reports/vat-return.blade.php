{{-- FTA plan F12: the VAT 201 return (App\Filament\Pages\Reports\VatReturn). --}}
<x-filament-panels::page>
    @php($return = $this->vatReturn())
    @php($saved = $this->saved())
    @php($accuracy = (int) cfg('amount_accuracy'))
    @php($money = fn (float $v): string => number_format($v, $accuracy))

    <x-filament::section>
        <div class="flex flex-wrap items-end gap-4">
            <label class="text-sm">
                <span class="block font-medium">Year</span>
                <select wire:model.live="year" class="rounded-lg border-gray-300 text-sm dark:bg-gray-900">
                    @foreach (range((int) date('Y') + 1, (int) date('Y') - 6) as $y)
                        <option value="{{ $y }}">{{ $y }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm">
                <span class="block font-medium">Tax period</span>
                <select wire:model.live="period" class="rounded-lg border-gray-300 text-sm dark:bg-gray-900">
                    @foreach ($this->periods() as $i => [$label, $from, $to])
                        <option value="{{ $i }}">{{ $label }} ({{ date('d/m/Y', strtotime($from)) }} – {{ date('d/m/Y', strtotime($to)) }})</option>
                    @endforeach
                </select>
            </label>
            <div class="text-sm">
                @if ($saved && $saved->status === 'filed')
                    <x-filament::badge color="success">Filed {{ date('d/m/Y', strtotime($saved->filed_on)) }} · {{ $saved->fta_reference }}</x-filament::badge>
                @elseif ($saved)
                    <x-filament::badge color="warning">Draft</x-filament::badge>
                @else
                    <x-filament::badge color="gray">Not saved</x-filament::badge>
                @endif
            </div>
        </div>
        <p class="mt-2 text-xs text-gray-500">The tax periods follow the VAT Report's setting. Click a box number to see the documents behind it.</p>
    </x-filament::section>

    @foreach ($return['warnings'] as $warning)
        <div class="rounded-lg bg-warning-50 p-3 text-sm text-warning-800 dark:bg-warning-950 dark:text-warning-200">{{ $warning }}</div>
    @endforeach

    <x-filament::section>
        @include('partials.vat-return-table', [
            'return' => $return,
            'editable' => ! ($saved && $saved->status === 'filed'),
            'input' => fn (string $name, float $value): string => 'wire:model.blur="manual.'.$name.'" class="rounded border-gray-300 text-sm dark:bg-gray-900"',
            'open' => fn (string $box): string => 'wire:click="open(\''.$box.'\')"',
            'money' => $money,
        ])
    </x-filament::section>

    @if ($this->openBox)
        <x-filament::section>
            <x-slot name="heading">Box {{ $this->openBox }} — {{ \App\Services\VatReturnService::BOXES[$this->openBox][0] }}</x-slot>
            @include('partials.vat-return-lines', ['lines' => $return['lines'][$this->openBox] ?? [], 'money' => $money])
        </x-filament::section>
    @endif
</x-filament-panels::page>
