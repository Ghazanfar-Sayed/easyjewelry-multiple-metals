{{-- The Details slide-over of a received e-invoice (App\Filament\Pages\Reports\ReceivedEInvoices): the seller (or the
     customer of a self-billed document), the lines and totals, what it is matched to, the history and the XML. --}}
@php
  $UI = \App\Support\EInvoiceReceivedUi::class;
  $M = \App\Services\EInvoice\Inbound\InboundMatcher::class;
  $addr = $row->seller_address ?? [];
  $num = fn ($v, $d) => rtrim(rtrim(number_format((float) $v, $d, '.', ''), '0'), '.');
@endphp
<div class="ej-received-detail" style="display:flex;flex-direction:column;gap:1rem;font-size:.875rem">
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(16rem,1fr));gap:1rem">
        <div>
            <div style="font-size:.75rem;text-transform:uppercase;opacity:.6">{{ $M::isSales($row->doc_kind) ? 'Customer (issued it, self-billing)' : 'Supplier' }}</div>
            <div style="font-weight:600">{{ $row->seller_name }}
                @if ($row->party_id === null)<x-filament::badge color="danger" style="display:inline-flex">New {{ $M::partyWord($row->doc_kind) }}</x-filament::badge>@else<span style="opacity:.7"> = {{ $row->party_name }}</span>@endif</div>
            @if ($row->seller_trn)<div>TRN {{ $row->seller_trn }}</div>@endif
            @if ($row->seller_peppol_id)<div style="opacity:.7">Peppol ID {{ $row->seller_peppol_id }}</div>@endif
            <div style="opacity:.7">{{ implode(', ', array_filter([$addr['street'] ?? null, $addr['city'] ?? null, $addr['emirate'] ?? null, $addr['country'] ?? null])) }}</div>
        </div>
        <div>
            <div>Status: <x-filament::badge :color="$UI::STATUS_COLORS[$row->status][0] ?? 'gray'" style="display:inline-flex">{{ $M::STATUS_LABELS[$row->status] ?? $row->status }}</x-filament::badge></div>
            <div>Issue date {{ $UI::date($row->issue_date) }} · Due {{ $UI::date($row->due_date) ?: '—' }}</div>
            @if ($row->previous_number)<div>Credits invoice {{ $row->previous_number }}</div>@endif
            <div style="opacity:.7">Received {{ date('d/m/Y H:i', strtotime($row->received_at)) }} — {{ $row->source === 'upload' ? 'uploaded XML' : \App\Services\EInvoice\Provider\ProviderFactory::labelOf($row->provider) }}</div>
            @if ($row->status === 'ignored')<div>Ignored: {{ $row->ignore_reason }}</div>@endif
        </div>
    </div>

    @if ($matched)
        <div style="border-left:4px solid #16a34a;padding:.5rem .75rem;background:rgba(22,163,74,.08);border-radius:.25rem">
            Matched to <a href="{{ $matched['url'] }}" style="font-weight:600;text-decoration:underline">{{ $matched['type_label'] }} {{ $matched['number'] }}</a>
            on {{ date('d/m/Y H:i', strtotime((string) $row->matched_at)) }}.
            @if ($matched['posted'])<div style="opacity:.75">{{ $matched['number'] }} is posted for e-invoicing: the match can no longer be undone.</div>@endif
            @if ($row->match_differences !== [])<div style="opacity:.75">Differences accepted: @foreach ($row->match_differences as $diff){{ $diff['label'] }} {{ $diff['received'] }} vs {{ $diff['ours'] }}@if (! $loop->last), @endif @endforeach</div>@endif
        </div>
    @endif

    <table class="ej-received-lines" style="width:100%;border-collapse:collapse">
        <thead><tr style="border-bottom:1px solid rgba(127,127,127,.3)">
            <th style="text-align:left">Description</th><th style="text-align:right">Qty</th><th style="text-align:left">Unit</th>
            <th style="text-align:right">Unit price</th><th style="text-align:right">Net</th><th style="text-align:right">VAT %</th><th style="text-align:right">VAT</th></tr></thead>
        <tbody>
        @forelse ($row->lines as $line)
            <tr style="border-bottom:1px solid rgba(127,127,127,.12)">
                <td>{{ $line['description'] ?? '' }}</td>
                <td style="text-align:right">{{ $num($line['quantity'] ?? 0, 3) }}</td>
                <td>{{ $line['unit_code'] ?? '' }}</td>
                <td style="text-align:right">{{ $UI::money($line['unit_price'] ?? 0) }}</td>
                <td style="text-align:right">{{ $UI::money($line['net'] ?? 0) }}</td>
                <td style="text-align:right">{{ $line['vat_category'] ?? '' }} {{ $num($line['vat_rate'] ?? 0, 2) }}%</td>
                <td style="text-align:right">{{ $UI::money($line['vat'] ?? 0) }}</td>
            </tr>
        @empty
            <tr><td colspan="7" style="opacity:.6">No lines were sent.</td></tr>
        @endforelse
        </tbody>
        <tfoot>
            <tr><th colspan="4" style="text-align:right">Totals ({{ $row->currency }})</th><th style="text-align:right">{{ $UI::money($row->net) }}</th><th></th><th style="text-align:right">{{ $UI::money($row->vat) }}</th></tr>
            <tr><th colspan="6" style="text-align:right">Total</th><th style="text-align:right">{{ $UI::money($row->total) }}</th></tr>
        </tfoot>
    </table>

    @if ($row->xml_path)
        <div><x-filament::link :href="route('admin.download.received-e-invoice', $row->id)" icon="heroicon-o-code-bracket">Download XML</x-filament::link></div>
    @endif

    <div>
        <div style="font-weight:600;margin-bottom:.25rem">History</div>
        <ul class="ej-received-history" style="margin:0;padding-left:1rem;list-style:disc">
            @forelse ($events as $event)
                <li>{{ date('d/m/Y H:i', strtotime($event->created_at)) }} — {{ $event->text }}@if ($event->username) ({{ $event->username }})@endif
                    @if ($event->error)<span style="color:#dc2626"> {{ $event->error }}</span>@endif</li>
            @empty
                <li style="opacity:.6">Nothing yet.</li>
            @endforelse
        </ul>
    </div>
</div>
