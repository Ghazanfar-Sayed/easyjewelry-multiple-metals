{{-- AI Audit Log (port-era) — App\Filament\Pages\AiAudit, same rows as the classic /aiaudit. --}}
<x-filament-panels::page>
    <link rel="stylesheet" href="{{ asset('assets/css/ai-chat.css') }}?v={{ @filemtime(public_path('assets/css/ai-chat.css')) }}">
    <div class="ejau">
        @if ($chat)
            <x-filament::section>
                Transcript of chat #{{ $chat->id }} “{{ $chat->title }}”{{ $chat->deleted_at ? ' — deleted by its user on '.substr($chat->deleted_at, 0, 16) : '' }} ·
                <a href="{{ \App\Filament\Pages\AiAudit::getUrl() }}" class="ejau-link">back to all events</a>
            </x-filament::section>
        @else
            <x-filament::section>
                <div class="ejau-filters">
                    <label>From<x-filament::input.wrapper><x-filament::input type="date" wire:model.live="fromdate" /></x-filament::input.wrapper></label>
                    <label>To<x-filament::input.wrapper><x-filament::input type="date" wire:model.live="todate" /></x-filament::input.wrapper></label>
                    <label>User<x-filament::input.wrapper><x-filament::input.select wire:model.live="user"><option value="">All users</option>@foreach ($users as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</x-filament::input.select></x-filament::input.wrapper></label>
                    <label>Event<x-filament::input.wrapper><x-filament::input.select wire:model.live="event"><option value="">All events</option>@foreach (\App\Services\Ai\AiAudit::EVENTS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</x-filament::input.select></x-filament::input.wrapper></label>
                    <label>Result<x-filament::input.wrapper><x-filament::input.select wire:model.live="outcome"><option value="">All</option>@foreach (['ok', 'flagged', 'refused', 'blocked', 'error'] as $o)<option value="{{ $o }}">{{ $o }}</option>@endforeach</x-filament::input.select></x-filament::input.wrapper></label>
                </div>
            </x-filament::section>
        @endif

        <x-filament::section>
            @include('ai.partials.audit-table', ['rows' => $rows, 'conversationUrl' => fn (int $id) => \App\Filament\Pages\AiAudit::getUrl(['conversation' => $id])])
            <div style="margin-top:12px"><x-filament::pagination :paginator="$rows" /></div>
        </x-filament::section>
        <p class="ejau-note">The audit trail is append-only: the application never changes or deletes it. A chat a user deletes is only hidden from them; its transcript stays here.</p>
    </div>
</x-filament-panels::page>
