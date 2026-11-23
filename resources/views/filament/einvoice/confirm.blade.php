{{-- E-invoicing register (B2): the documents a Post confirmation names (App\Filament\Support\EInvoiceActions):
     number, type, party, date, VAT, total (several: a list and the totals), the permanent-posting warning
     and the refusals known in advance (a filed VAT period, a closed period without a password set).
     Inline styles: the panel has no custom Tailwind build. --}}
@php($docs = $confirmation['docs'])
<div style="display:flex;flex-direction:column;gap:.75rem">
    @if ($docs === [])
        <p style="color:var(--danger-600,#dc2626)">Nothing to post: the selection holds no draft in the register.</p>
    @else
        <div style="overflow-x:auto">
            <table style="width:100%;border-collapse:collapse;font-size:.875rem">
                <thead>
                    <tr style="text-align:left;border-bottom:1px solid rgba(127,127,127,.3)">
                        <th style="padding:.35rem .5rem">Number</th>
                        <th style="padding:.35rem .5rem">Type</th>
                        <th style="padding:.35rem .5rem">Party</th>
                        <th style="padding:.35rem .5rem">Date</th>
                        <th style="padding:.35rem .5rem;text-align:right">VAT</th>
                        <th style="padding:.35rem .5rem;text-align:right">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($docs as $doc)
                        <tr style="border-bottom:1px solid rgba(127,127,127,.15)">
                            <td style="padding:.35rem .5rem;font-weight:600;white-space:nowrap">{{ $doc['number'] }}</td>
                            <td style="padding:.35rem .5rem;white-space:nowrap">{{ $doc['type'] }}</td>
                            <td style="padding:.35rem .5rem">{{ $doc['party'] }}</td>
                            <td style="padding:.35rem .5rem;white-space:nowrap">{{ $doc['date'] }}</td>
                            <td style="padding:.35rem .5rem;text-align:right;white-space:nowrap">{{ $doc['vat'] }}</td>
                            <td style="padding:.35rem .5rem;text-align:right;white-space:nowrap">{{ $doc['total'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
                @if (count($docs) > 1)
                    <tfoot>
                        <tr style="font-weight:700">
                            <td colspan="4" style="padding:.35rem .5rem">{{ count($docs) }} documents</td>
                            <td style="padding:.35rem .5rem;text-align:right">{{ $confirmation['vat'] }}</td>
                            <td style="padding:.35rem .5rem;text-align:right">{{ $confirmation['total'] }}</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    @endif

    <p style="color:#dc2626;font-weight:700;margin:0">{{ $warning }}</p>

    @php($refused = array_merge($confirmation['filed'], $confirmation['needs_password'] ? [] : array_values(array_filter($docs, fn ($d) => $d['closed']))))
    @if ($refused !== [])
        <div style="border:1px solid #fca5a5;background:rgba(239,68,68,.08);border-radius:.5rem;padding:.6rem .75rem;font-size:.875rem;color:#b91c1c">
            @foreach ($refused as $doc)
                <div><strong>{{ $doc['number'] }}</strong>: {{ $doc['closing_message'] }}</div>
            @endforeach
            @if (count($refused) < count($docs))
                <div><em>These will be refused; the others are posted.</em></div>
            @endif
        </div>
    @endif
</div>
