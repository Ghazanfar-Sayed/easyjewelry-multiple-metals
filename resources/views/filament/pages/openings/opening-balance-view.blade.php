{{-- Opening Balances > Posted openings > View (read-only). Expects $entry (App\Services\OpeningBalances entry), $page, $audit. --}}
@php
    $home = $page->service()->homeCurrency();
    $amt = $page->amountAccuracy();
    $wt = $page->weightAccuracy();
@endphp
<div class="ej-ob ej-pb">
    @if (! $entry)
        <p class="ej-ob-muted">This opening is not there any more (set to zero or deleted). Refresh the page.</p>
    @else
        @php
            $added = collect($audit)->filter(fn ($r) => $r['reference'] === $entry['reference'])->last();
            $facts = [
                'Type' => $entry['kind'] === 'metal' ? 'Opening stock (metal opening)' : ($entry['kind'] === 'account' ? 'Account opening' : ($entry['partner'] ? 'Shareholder\'s own opening' : 'Party opening')),
                'Reference' => $entry['reference'],
                'Date' => $entry['date'] ? date('d/m/Y', strtotime($entry['date'])) : '—',
                'Description' => $entry['description'],
                'Branch' => $entry['branch_name'] ?: '—',
                'Currency' => $entry['currency_abb'].($entry['rate'] != 1 ? ' · rate '.$entry['rate'] : ''),
                'Amount ('.$home.')' => $home.' '.number_format(abs($entry['base']), $amt).($entry['base'] > 0 ? ' Dr' : ($entry['base'] < 0 ? ' Cr' : '')),
                'Balanced against' => $entry['from_name'] !== '' ? $entry['from_name'] : ($entry['balanced_by'] === 'none' ? 'nobody (no money posted)' : 'Opening Balance Equity'),
                'Saved by' => $entry['editor_name'] ?: '—',
                'First recorded' => $added ? date('d/m/Y H:i', strtotime($added['at'])).' · '.($added['user'] ?: '—') : '—',
            ];
        @endphp
        <dl class="ej-ob-facts">
            @foreach ($facts as $label => $value)
                <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
            @endforeach
        </dl>
        @include('filament.pages.openings.opening-balance-lines', ['entry' => $entry, 'home' => $home, 'amt' => $amt, 'wt' => $wt])
    @endif
</div>
