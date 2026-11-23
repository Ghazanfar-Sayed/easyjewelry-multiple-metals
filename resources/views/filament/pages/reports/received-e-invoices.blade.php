{{-- VAT Filing › Received e-invoices (App\Filament\Pages\Reports\ReceivedEInvoices): the connection badge, the tiles
     and tabs (each shows its list), then the filters and the table. Inline styles: no custom Tailwind build. --}}
<x-filament-panels::page>
    <div class="ej-received-connection" style="display:flex;flex-wrap:wrap;gap:.75rem;align-items:center;font-size:.875rem">
        <span style="display:inline-flex;gap:.35rem;align-items:center"><x-filament::icon icon="heroicon-o-signal" style="width:1rem;height:1rem"/> <strong>{{ $connection['label'] }}</strong></span>
        <x-filament::badge :color="$connection['mode_color']" class="ej-received-mode" data-mode="{{ $connection['mode'] }}">{{ $connection['mode_label'] }}</x-filament::badge>
        <span style="opacity:.75">Taxpayer ID: {{ $connection['taxpayer_id'] ?? '—' }}</span>
        <span style="opacity:.75">Last fetched: {{ $connection['last_sync_text'] }}</span>
        @unless ($connection['configured'])
            <x-filament::link :href="$settingsUrl">Set up in General Settings › Tax › E-invoicing</x-filament::link>
        @endunless
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(10rem,1fr));gap:.75rem">
        @foreach ([
            ['for_review', 'For review', '#0284c7', 'new', false, false],
            ['matched', 'Matched', '#16a34a', 'matched', false, false],
            ['ignored', 'Ignored', '#6b7280', 'ignored', false, false],
            ['unmatched_old', 'Waiting > '.\App\Services\EInvoice\Inbound\InboundMatcher::OLD_DAYS.' days', '#d97706', 'new', true, false],
            ['unknown_suppliers', 'Unknown suppliers', '#dc2626', 'new', false, true],
            ['without_received', 'Purchases without a received e-invoice', '#374151', 'waiting', false, false],
        ] as [$key, $label, $color, $tileTab, $tileOld, $tileUnknown])
            @php $active = $tab === $tileTab && $old === $tileOld && $unknown === $tileUnknown; @endphp
            <button type="button" wire:click="setTab('{{ $tileTab }}', {{ $tileOld ? 'true' : 'false' }}, {{ $tileUnknown ? 'true' : 'false' }})" data-tile="{{ $key }}"
                    style="text-align:left;border-radius:.75rem;padding:.85rem 1rem;cursor:pointer;background:transparent;
                           border:1px solid {{ $active ? $color : 'rgba(127,127,127,.25)' }};box-shadow:{{ $active ? '0 0 0 1px '.$color : 'none' }};border-left:5px solid {{ $color }}">
                <div style="font-size:.8rem;opacity:.75">{{ $label }}</div>
                <div style="font-size:1.6rem;font-weight:700;color:{{ $color }}">{{ $tiles[$key] }}</div>
            </button>
        @endforeach
    </div>

    <x-filament::tabs>
        @foreach (\App\Support\EInvoiceReceivedUi::TABS as $key => $label)
            <x-filament::tabs.item :active="$tab === $key" wire:click="setTab('{{ $key }}')"
                :badge="['new' => $tiles['for_review'], 'matched' => $tiles['matched'], 'ignored' => $tiles['ignored'], 'waiting' => $tiles['without_received']][$key]">
                {{ $label }}
            </x-filament::tabs.item>
        @endforeach
    </x-filament::tabs>

    {{ $this->content }}
</x-filament-panels::page>
