{{-- FTA plan F17: the system audit log (App\Filament\Pages\SystemAuditLog). --}}
<x-filament-panels::page>
    @php($log = $this->log())

    <x-filament::section>
        <div class="flex flex-wrap items-end gap-4 text-sm">
            <label><span class="block font-medium">Date</span>
                <select wire:model.live="period" class="rounded-lg border-gray-300 text-sm dark:bg-gray-900">
                    @foreach ($this->periods() as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                </select></label>
            @if ($period === 'custom')
                <label><span class="block font-medium">From</span>
                    <input type="date" wire:model.live="from" class="rounded-lg border-gray-300 text-sm dark:bg-gray-900"></label>
                <label><span class="block font-medium">To</span>
                    <input type="date" wire:model.live="to" class="rounded-lg border-gray-300 text-sm dark:bg-gray-900"></label>
            @endif
            <label><span class="block font-medium">Area</span>
                <select wire:model.live="area" class="rounded-lg border-gray-300 text-sm dark:bg-gray-900">
                    <option value="">All areas</option>
                    @foreach ($this->areas() as $a)<option value="{{ $a }}">{{ $a }}</option>@endforeach
                </select></label>
            <label><span class="block font-medium">Action</span>
                <select wire:model.live="action" class="rounded-lg border-gray-300 text-sm dark:bg-gray-900">
                    <option value="">All actions</option>
                    @foreach ($this->actions() as $a)<option value="{{ $a }}">{{ $a }}</option>@endforeach
                </select></label>
            <label><span class="block font-medium">User</span>
                <select wire:model.live="user" class="rounded-lg border-gray-300 text-sm dark:bg-gray-900">
                    <option value="0">All users</option>
                    @foreach ($this->users() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </select></label>
            <label><span class="block font-medium">Search</span>
                <input type="text" wire:model.live.debounce.500ms="search" placeholder="Name, field, value" class="rounded-lg border-gray-300 text-sm dark:bg-gray-900"></label>
        </div>
    </x-filament::section>

    <x-filament::section>
        <p class="mb-2 text-sm text-gray-500">{{ number_format($log['total']) }} event(s){{ $log['total'] > \App\Filament\Pages\SystemAuditLog::MAX_ROWS ? ' — the first '.\App\Filament\Pages\SystemAuditLog::MAX_ROWS.' are shown, the CSV has them all' : '' }}.</p>
        @include('partials.system-audit-log', ['rows' => $log['rows']])
    </x-filament::section>
</x-filament-panels::page>
