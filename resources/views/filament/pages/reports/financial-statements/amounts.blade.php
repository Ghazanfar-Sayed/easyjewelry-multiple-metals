{{-- The amount cells of one statement line: period [% of Income] [comparison [% of Income] Change % Change]. Expects $line, $withPct. --}}
@php($showPct = $pctOn && $withPct)
<td class="{{ $cls($line['amount'] ?? null) }}">{{ $fmt($line['amount'] ?? null) }}</td>
@if ($showPct)<td class="num pct">{{ $pctf($line['pct'] ?? null) }}</td>@endif
@if ($cmp)
    <td class="{{ $cls($line['compare'] ?? null) }}">{{ $fmt($line['compare'] ?? null) }}</td>
    @if ($showPct)<td class="num pct">{{ $pctf($line['compare_pct'] ?? null) }}</td>@endif
    <td class="{{ $cls($line['change'] ?? null) }}">{{ $fmt($line['change'] ?? null) }}</td>
    <td class="num pct">{{ $pctf($line['change_pct'] ?? null) }}</td>
@endif
