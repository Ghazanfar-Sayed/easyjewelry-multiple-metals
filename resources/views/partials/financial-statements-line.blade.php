{{--
  One row of a statement in partials/financial-statements: the label (indented, linked to its
  statement where the line has a drill-down) and a cell per amount column. Uses the parent's
  $cols, $fmt, $cls, $pctf and $link.

  Expects: $line (a FinancialStatementsService line), $kind ('line' an account, 'sum' a subtotal with
  a rule above its figures, 'big' a final total with a double underline, 'plain' a bold line without
  rules), $indent (0, 1, 2) and optionally $fsLabel (instead of the line's own).
--}}
@php
    $url = ($kind === 'line' && ! empty($line['link'])) ? $link($line) : null;
    $text = $fsLabel ?? $line['label'];
@endphp
<tr class="{{ $kind }}">
    <td class="lbl" style="padding-left: {{ 0.55 + $indent * 1.25 }}rem">
        @if ($url)<a href="{{ $url }}">{{ $text }}</a>@else{{ $text }}@endif
        @if (($line['note'] ?? '') !== '')<span class="note">{{ $line['note'] }}</span>@endif
    </td>
    @foreach ($cols as $col)
        @if (in_array($col, ['pct', 'compare_pct', 'change_pct'], true))
            <td class="{{ $cls($line[$col] ?? null) }} pct">{{ $pctf($line[$col] ?? null) }}</td>
        @else
            <td class="{{ $cls($line[$col] ?? null) }}">{{ $fmt($line[$col] ?? null) }}</td>
        @endif
    @endforeach
</tr>
