{{--
  Opening Balances: the lines of one posted opening (expanded row, View window). Expects $entry, $home, $amt, $wt and
  $classic (true on the Classic page: Bootstrap tables; else the panel's .ej-rt report tables, as the other panel reports).
--}}
@php
    $fmt = fn (float $v, int $d) => number_format($v, $d);
    $classic ??= false;
    $table = $classic ? 'table table-sm table-bordered mb-2' : 'ej-rt';
    $num = $classic ? 'text-right text-nowrap' : 'num';
    $muted = $classic ? 'text-muted' : 'fi-sc-text';
@endphp
<div @class(['ej-ob-stack' => ! $classic])>
@if ($entry['kind'] === 'metal')
    <table class="{{ $table }}">
        <thead><tr><th>Item</th><th>Metal</th><th class="{{ $num }}">Purity</th><th class="{{ $num }}">Qty</th><th class="{{ $num }}">Gross g</th><th class="{{ $num }}">Pure g</th><th class="{{ $num }}">Making / g</th><th class="{{ $num }}">Making ({{ $home }})</th></tr></thead>
        <tbody>
            @forelse ($entry['items'] as $line)
                <tr>
                    <td>{{ $line['item'] }}<br><span class="{{ $muted }}">{{ $line['description'] }}</span></td>
                    <td>{{ $line['metal'] }}</td>
                    <td class="{{ $num }}">{{ rtrim(rtrim(number_format($line['purity'], 4, '.', ''), '0'), '.') }}</td>
                    <td class="{{ $num }}">{{ (int) $line['quantity'] }}</td>
                    <td class="{{ $num }}">{{ $fmt($line['gweight'], $wt) }}</td>
                    <td class="{{ $num }}">{{ $fmt($line['pweight'], $wt) }}</td>
                    <td class="{{ $num }}">{{ $fmt($line['unitmaking'], $amt) }}</td>
                    <td class="{{ $num }}">{{ $fmt($line['totalmaking'], $amt) }}</td>
                </tr>
            @empty
                <tr><td colspan="8"><span class="{{ $muted }}">No item lines are saved on this opening.</span></td></tr>
            @endforelse
        </tbody>
        @if (count($entry['metals']) > 0)
            <tfoot>
                @foreach ($entry['metals'] as $m)
                    <tr><th colspan="3">Total {{ $m['name'] }}</th><th class="{{ $num }}">{{ (int) $m['quantity'] }}</th><th class="{{ $num }}">{{ $fmt($m['gweight'], $wt) }}</th><th class="{{ $num }}">{{ $fmt($m['pweight'], $wt) }}</th><th></th><th class="{{ $num }}">{{ $fmt($m['making'], $amt) }}</th></tr>
                @endforeach
            </tfoot>
        @endif
    </table>
@endif

<table class="{{ $table }}">
    <thead><tr><th>Account</th><th>Party / shareholder</th><th class="{{ $num }}">Debit ({{ $home }})</th><th class="{{ $num }}">Credit ({{ $home }})</th></tr></thead>
    <tbody>
        @forelse ($entry['lines'] as $line)
            <tr>
                <td>@if ($line['balancing'])<span class="{{ $muted }}">{{ $line['account'] }}</span>@else{{ $line['account'] }}@endif</td>
                <td>@if ($line['balancing'])<span class="{{ $muted }}">{{ $line['name'] ?: '—' }}</span>@else{{ $line['name'] ?: '—' }}@endif</td>
                <td class="{{ $num }}">{{ $line['debit'] ? $fmt($line['debit'], $amt) : '' }}</td>
                <td class="{{ $num }}">{{ $line['credit'] ? $fmt($line['credit'], $amt) : '' }}</td>
            </tr>
        @empty
            <tr><td colspan="4"><span class="{{ $muted }}">No money posting{{ $entry['kind'] === 'metal' ? ' (no shareholder: the making is not in the Trial Balance)' : '' }}.</span></td></tr>
        @endforelse
        @if ($entry['metal'] !== null)
            <tr><td>Metal opening ({{ $entry['metal']['name'] }}, grams)</td><td>{{ $entry['name'] }}</td>
                <td class="{{ $num }}">{{ $entry['metal']['grams'] > 0 ? $fmt($entry['metal']['grams'], $wt).' g' : '' }}</td>
                <td class="{{ $num }}">{{ $entry['metal']['grams'] < 0 ? $fmt(-$entry['metal']['grams'], $wt).' g' : '' }}</td></tr>
        @endif
    </tbody>
    @if ($entry['lines'] !== [])
        <tfoot><tr><th colspan="2">Total</th><th class="{{ $num }}">{{ $fmt(array_sum(array_column($entry['lines'], 'debit')), $amt) }}</th><th class="{{ $num }}">{{ $fmt(array_sum(array_column($entry['lines'], 'credit')), $amt) }}</th></tr></tfoot>
    @endif
</table>
<p class="{{ $classic ? 'text-muted small mb-0' : 'fi-sc-text' }}">The grams are kept on the metal reports, per metal: the Trial Balance holds money only.</p>
</div>
