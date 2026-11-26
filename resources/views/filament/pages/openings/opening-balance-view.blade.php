{{--
  Opening Balances > Posted openings > View (read-only). Expects $entry (App\Services\OpeningBalances entry), $page, $audit
  and $classic (true from the Classic page: a Bootstrap dl; else the panel's .ej-rt table).
--}}
@php
    $home = $page->service()->homeCurrency();
    $amt = $page->amountAccuracy();
    $wt = $page->weightAccuracy();
    $classic ??= false;
@endphp
<div @class(['ej-ob-stack' => ! $classic])>
    @if (! $entry)
        <p class="{{ $classic ? 'text-muted mb-0' : 'fi-sc-text' }}">This opening is not there any more (set to zero or deleted). Refresh the page.</p>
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
        @if ($classic)
            <dl class="row mb-3">
                @foreach ($facts as $label => $value)
                    <dt class="col-sm-4 col-lg-2">{{ $label }}</dt><dd class="col-sm-8 col-lg-4">{{ $value }}</dd>
                @endforeach
            </dl>
        @else
            <table class="ej-rt">
                <tbody>
                    @foreach (array_chunk($facts, 2, true) as $pair)
                        <tr>
                            @foreach ($pair as $label => $value)
                                <th>{{ $label }}</th><td>{{ $value }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        @include('filament.pages.openings.opening-balance-lines', ['entry' => $entry, 'home' => $home, 'amt' => $amt, 'wt' => $wt, 'classic' => $classic])
    @endif
</div>
