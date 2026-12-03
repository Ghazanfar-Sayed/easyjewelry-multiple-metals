{{--
  One row of a statement table. Expects $line and optionally $kind ('line' | 'sum' | 'big'), $indent
  (extra class: 'l1' | 'l2'), $label (overrides the line's label) and $withPct (P&L % columns).
--}}
@php
    $kind ??= 'line';
    $url = $kind === 'line' ? $link($line) : null;
    $text = $label ?? $line['label'];
@endphp
<tr class="{{ $kind }} {{ $indent ?? '' }}">
    <td>
        @if ($url)<a href="{{ $url }}">{{ $text }}</a>@else{{ $text }}@endif
        @if ($kind === 'line' && ($line['note'] ?? '') !== '')<span class="note">{{ $line['note'] }}</span>@endif
    </td>
    @include('filament.pages.reports.financial-statements.amounts', ['line' => $line, 'withPct' => $withPct ?? false])
</tr>
