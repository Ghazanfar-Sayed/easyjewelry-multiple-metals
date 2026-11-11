{{-- FTA plan F12: the documents behind one box of the VAT return (both UIs). $lines, $money. --}}
@if ($lines === [])
    <p style="opacity:.7">{{ __('No document in this box for the period.') }}</p>
@else
    @php($parties = fetchpartynames(array_unique(array_column($lines, 'party'))))
    <table style="width:100%;border-collapse:collapse">
        <thead>
            <tr>
                <th style="text-align:start;padding:5px;border-bottom:2px solid #999">{{ __('Date') }}</th>
                <th style="text-align:start;padding:5px;border-bottom:2px solid #999">{{ __('Document') }}</th>
                <th style="text-align:start;padding:5px;border-bottom:2px solid #999">{{ __('Party') }}</th>
                <th style="text-align:start;padding:5px;border-bottom:2px solid #999">{{ __('Description') }}</th>
                <th style="text-align:center;padding:5px;border-bottom:2px solid #999">{{ __('Tax Code') }}</th>
                <th style="text-align:end;padding:5px;border-bottom:2px solid #999">{{ __('Amount (AED)') }}</th>
                <th style="text-align:end;padding:5px;border-bottom:2px solid #999">{{ __('VAT (AED)') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($lines as $line)
                <tr style="border-bottom:1px solid #ddd">
                    <td style="padding:4px 5px;white-space:nowrap">{{ date('d/m/Y', strtotime($line['date'])) }}</td>
                    <td style="padding:4px 5px;white-space:nowrap">{{ $line['document'] }}</td>
                    <td style="padding:4px 5px">{{ trim($parties[$line['party']] ?? '') }}</td>
                    <td style="padding:4px 5px">{{ $line['description'] }}</td>
                    <td style="padding:4px 5px;text-align:center">{{ $line['code'] }}</td>
                    <td style="padding:4px 5px;text-align:end">{{ $money($line['amount']) }}</td>
                    <td style="padding:4px 5px;text-align:end">{{ $money($line['vat']) }}</td>
                </tr>
            @endforeach
            <tr style="font-weight:bold">
                <td colspan="5" style="padding:5px;text-align:end">{{ __('Total') }}</td>
                <td style="padding:5px;text-align:end">{{ $money(array_sum(array_column($lines, 'amount'))) }}</td>
                <td style="padding:5px;text-align:end">{{ $money(array_sum(array_column($lines, 'vat'))) }}</td>
            </tr>
        </tbody>
    </table>
@endif
