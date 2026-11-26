{{-- Opening Balances: the lines of one posted opening (expanded row, View window). Expects $entry, $home, $amt, $wt. --}}
@php
    $fmt = fn (float $v, int $d) => number_format($v, $d);
@endphp
@if ($entry['kind'] === 'metal')
    <table class="ej-ob-modal-table" style="margin-top:0">
        <thead><tr><th>Item</th><th>Metal</th><th style="text-align:right">Purity</th><th style="text-align:right">Qty</th><th style="text-align:right">Gross g</th><th style="text-align:right">Pure g</th><th style="text-align:right">Making / g</th><th style="text-align:right">Making ({{ $home }})</th></tr></thead>
        <tbody>
            @forelse ($entry['items'] as $line)
                <tr>
                    <td>{{ $line['item'] }}<span class="ej-ob-sub ej-ob-small ej-ob-muted" style="display:block">{{ $line['description'] }}</span></td>
                    <td>{{ $line['metal'] }}</td>
                    <td class="ej-ob-num" style="text-align:right">{{ rtrim(rtrim(number_format($line['purity'], 4, '.', ''), '0'), '.') }}</td>
                    <td class="ej-ob-num" style="text-align:right">{{ (int) $line['quantity'] }}</td>
                    <td class="ej-ob-num" style="text-align:right">{{ $fmt($line['gweight'], $wt) }}</td>
                    <td class="ej-ob-num" style="text-align:right">{{ $fmt($line['pweight'], $wt) }}</td>
                    <td class="ej-ob-num" style="text-align:right">{{ $fmt($line['unitmaking'], $amt) }}</td>
                    <td class="ej-ob-num" style="text-align:right">{{ $fmt($line['totalmaking'], $amt) }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="ej-ob-muted" style="text-align:center">No item lines are saved on this opening.</td></tr>
            @endforelse
        </tbody>
        @if (count($entry['metals']) > 0)
            <tfoot>
                @foreach ($entry['metals'] as $m)
                    <tr><td colspan="3">Total {{ $m['name'] }}</td><td class="ej-ob-num" style="text-align:right">{{ (int) $m['quantity'] }}</td><td class="ej-ob-num" style="text-align:right">{{ $fmt($m['gweight'], $wt) }}</td><td class="ej-ob-num" style="text-align:right">{{ $fmt($m['pweight'], $wt) }}</td><td></td><td class="ej-ob-num" style="text-align:right">{{ $fmt($m['making'], $amt) }}</td></tr>
                @endforeach
            </tfoot>
        @endif
    </table>
@endif

<table class="ej-ob-modal-table">
    <thead><tr><th>Account</th><th>Party / shareholder</th><th style="text-align:right">Debit ({{ $home }})</th><th style="text-align:right">Credit ({{ $home }})</th></tr></thead>
    <tbody>
        @forelse ($entry['lines'] as $line)
            <tr class="{{ $line['balancing'] ? 'ej-ob-balancing-line' : '' }}">
                <td>{{ $line['account'] }}</td><td>{{ $line['name'] ?: '—' }}</td>
                <td class="ej-ob-num" style="text-align:right">{{ $line['debit'] ? $fmt($line['debit'], $amt) : '' }}</td>
                <td class="ej-ob-num" style="text-align:right">{{ $line['credit'] ? $fmt($line['credit'], $amt) : '' }}</td>
            </tr>
        @empty
            <tr><td colspan="4" class="ej-ob-muted">No money posting{{ $entry['kind'] === 'metal' ? ' (no shareholder: the making is not in the Trial Balance)' : '' }}.</td></tr>
        @endforelse
        @if ($entry['metal'] !== null)
            <tr><td>Metal opening ({{ $entry['metal']['name'] }}, grams)</td><td>{{ $entry['name'] }}</td>
                <td class="ej-ob-num" style="text-align:right">{{ $entry['metal']['grams'] > 0 ? $fmt($entry['metal']['grams'], $wt).' g' : '' }}</td>
                <td class="ej-ob-num" style="text-align:right">{{ $entry['metal']['grams'] < 0 ? $fmt(-$entry['metal']['grams'], $wt).' g' : '' }}</td></tr>
        @endif
    </tbody>
    @if ($entry['lines'] !== [])
        <tfoot><tr><td colspan="2">Total</td><td class="ej-ob-num" style="text-align:right">{{ $fmt(array_sum(array_column($entry['lines'], 'debit')), $amt) }}</td><td class="ej-ob-num" style="text-align:right">{{ $fmt(array_sum(array_column($entry['lines'], 'credit')), $amt) }}</td></tr></tfoot>
    @endif
</table>
<p class="ej-ob-small ej-ob-muted" style="margin-top:8px">The grams are kept on the metal reports, per metal: the Trial Balance holds money only.</p>
