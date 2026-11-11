{{-- FTA plan F14: the General Ledger (App\Filament\Pages\Reports\GeneralLedger). --}}
<x-filament-panels::page>
    @php($ledger = $this->ledger())
    @php($accuracy = (int) cfg('amount_accuracy'))

    <x-filament::section>
        <div class="flex flex-wrap items-end gap-4 text-sm">
            <label><span class="block font-medium">From</span>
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
            <label><span class="block font-medium">Account</span>
                <select wire:model.live="account" class="rounded-lg border-gray-300 text-sm dark:bg-gray-900">
                    <option value="">All accounts</option>
                    @foreach ($ledger['accounts'] as $a)<option value="{{ $a['id'] }}">{{ $a['id'] }} · {{ $a['name'] }}</option>@endforeach
                </select></label>
        </div>
    </x-filament::section>

    <x-filament::section>
        @include('partials.general-ledger', [
            'ledger' => $ledger,
            'money' => fn (float $v): string => number_format($v, $accuracy),
            'only' => $this->account,
        ])
    </x-filament::section>
</x-filament-panels::page>
