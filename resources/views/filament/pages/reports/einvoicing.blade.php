{{-- VAT Filing › E-Invoicing (App\Filament\Pages\Reports\EInvoicing): the off notice, the tiles (each filters
     the list by its status), then the filters and the register. Inline styles: no custom Tailwind build. --}}
<x-filament-panels::page>
    @if (! $enabled)
        <x-filament::section icon="heroicon-o-power" icon-color="warning">
            <x-slot name="heading">E-invoicing is off</x-slot>
            <p>E-invoicing is off — set the start date in
                <x-filament::link :href="$settingsUrl">General Settings › Tax</x-filament::link>.
                Documents dated on or after it with VAT come into this register.</p>
        </x-filament::section>
    @else
        <p style="font-size:.875rem;opacity:.75;margin:0">In the register from {{ date('d/m/Y', strtotime($startDate)) }}
            (<x-filament::link :href="$settingsUrl">General Settings › Tax</x-filament::link>).</p>
    @endif

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(11rem,1fr));gap:.75rem">
        @foreach ([
            [\App\Support\PostedDocument::DRAFT, 'Drafts', $tiles['draft'], '#6b7280'],
            [\App\Support\PostedDocument::DUE_SOON, 'Due soon', $tiles['due_soon'], '#d97706'],
            [\App\Support\PostedDocument::OVERDUE, 'Overdue', $tiles['overdue'], '#dc2626'],
            ['posted_month', 'Posted this month', $tiles['posted_this_month'], '#16a34a'],
        ] as [$key, $label, $count, $color])
            <button type="button" wire:click="showStatus('{{ $key }}')" data-tile="{{ $key }}"
                    style="text-align:left;border-radius:.75rem;padding:.85rem 1rem;cursor:pointer;background:transparent;
                           border:1px solid {{ $status === $key ? $color : 'rgba(127,127,127,.25)' }};box-shadow:{{ $status === $key ? '0 0 0 1px '.$color : 'none' }};border-left:5px solid {{ $color }}"
                    >
                <div style="font-size:.8rem;opacity:.75">{{ $label }}</div>
                <div style="font-size:1.6rem;font-weight:700;color:{{ $color }}">{{ $count }}</div>
            </button>
        @endforeach
    </div>

    {{ $this->content }}
</x-filament-panels::page>
