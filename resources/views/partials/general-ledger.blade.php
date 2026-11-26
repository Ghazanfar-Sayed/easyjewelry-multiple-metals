{{--
    FTA plan F14: the General Ledger (App\Services\TrialBalanceService::ledger()), shared by the panel
    (filament/pages/reports/general-ledger) and the classic page (pages/generalledger).
    $ledger, $money (fn float => string), optional $only (an account id: that account alone).

    Metal types: with the breakdown on ($ledger['metals'], more than one metal has an amount on the lines) the four
    metal accounts (Sales — Metal 4000 …) get a Metal column: the line's metal, or each metal's part of
    it ("Gold 700.00 · Silver 300.00") when the document has lines of more than one metal.
--}}
@php($shown = array_values(array_filter($ledger['accounts'], fn ($a) => empty($only) || $a['id'] === $only)))
<div class="general-ledger" style="font-size:.92em">
    <p style="margin:0 0 8px">
        {{ $ledger['from'] ? date('d/m/Y', strtotime($ledger['from'])) : __('From the beginning') }} – {{ date('d/m/Y', strtotime($ledger['to'])) }}
        · {{ $ledger['branch'] }}
        · {{ __('Debits') }} {{ $money($ledger['debit']) }} · {{ __('Credits') }} {{ $money($ledger['credit']) }}
        @unless ($ledger['balanced'])<b style="color:#c00"> · {{ __('Not balanced') }}</b>@endunless
    </p>
    @forelse ($shown as $account)
        @php($metalColumn = ! empty($ledger['metals']) && collect($account['lines'])->contains(fn ($l) => isset($l['metals'])))
        @php($heads = $metalColumn ? ['Date', 'Transaction', 'Source', 'Description', 'Name', 'Metal', 'Debit', 'Credit', 'Balance'] : ['Date', 'Transaction', 'Source', 'Description', 'Name', 'Debit', 'Credit', 'Balance'])
        <table style="width:100%;border-collapse:collapse;margin-bottom:14px">
            <thead>
                <tr><th colspan="{{ count($heads) }}" style="text-align:start;padding:6px;background:rgba(127,127,127,.12)">{{ $account['id'] }} · {{ $account['name'] }}</th></tr>
                <tr>
                    @foreach ($heads as $head)
                        <th style="text-align:{{ in_array($head, ['Debit', 'Credit', 'Balance'], true) ? 'end' : 'start' }};padding:4px 6px;border-bottom:1px solid #999">{{ __($head) }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                <tr style="font-style:italic">
                    <td colspan="{{ count($heads) - 1 }}" style="padding:3px 6px">{{ __('Balance at the start') }}</td>
                    <td style="padding:3px 6px;text-align:end">{{ $money($account['opening']) }}</td>
                </tr>
                @foreach ($account['lines'] as $line)
                    <tr style="border-bottom:1px solid rgba(127,127,127,.2)">
                        <td style="padding:3px 6px;white-space:nowrap">{{ $line['date'] ? date('d/m/Y', strtotime($line['date'])) : '—' }}</td>
                        <td style="padding:3px 6px;white-space:nowrap">{{ $line['transaction_id'] }}</td>
                        <td style="padding:3px 6px">{{ $line['source_type'] }}</td>
                        <td style="padding:3px 6px">{{ $line['description'] }}</td>
                        <td style="padding:3px 6px">{{ $line['name'] }}</td>
                        @if ($metalColumn)
                            @php($parts = $line['metals'] ?? [])
                            <td class="gl-metal" style="padding:3px 6px;white-space:nowrap">{{ count($parts) === 1 ? array_key_first($parts) : implode(' · ', array_map(fn ($name, $part) => $name.' '.$money($part), array_keys($parts), $parts)) }}</td>
                        @endif
                        <td style="padding:3px 6px;text-align:end">{{ $line['debit'] ? $money($line['debit']) : '' }}</td>
                        <td style="padding:3px 6px;text-align:end">{{ $line['credit'] ? $money($line['credit']) : '' }}</td>
                        <td style="padding:3px 6px;text-align:end">{{ $money($line['balance']) }}</td>
                    </tr>
                @endforeach
                <tr style="font-weight:bold">
                    <td colspan="{{ count($heads) - 3 }}" style="padding:4px 6px">{{ __('Total') }} {{ $account['name'] }}</td>
                    <td style="padding:4px 6px;text-align:end">{{ $money($account['debit']) }}</td>
                    <td style="padding:4px 6px;text-align:end">{{ $money($account['credit']) }}</td>
                    <td style="padding:4px 6px;text-align:end">{{ $money($account['closing']) }}</td>
                </tr>
            </tbody>
        </table>
    @empty
        <p style="opacity:.7">{{ __('Nothing was posted in this period.') }}</p>
    @endforelse
</div>
