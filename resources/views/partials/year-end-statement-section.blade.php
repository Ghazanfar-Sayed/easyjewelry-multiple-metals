{{--
  One group of partials/year-end-statement: its heading row, a line per balance (linked to its
  statement where it has one) and its total. Uses the parent's $fmt, $cls and $link.

  Expects: $section (['label', 'rows', 'total']), $less (a figure taken off, "Less:" heading) and
  optionally $totalLabel.
--}}
<tr class="grp"><td colspan="2">{{ $less ? 'Less: ' : '' }}{{ $section['label'] }}</td></tr>
@forelse ($section['rows'] as $line)
    @php($url = $line['link'] ? $link($line) : null)
    <tr class="line">
        <td>
            @if ($url)<a href="{{ $url }}">{{ $line['label'] }}</a>@else{{ $line['label'] }}@endif
            @if ($line['note'] !== '')<span class="note">{{ $line['note'] }}</span>@endif
        </td>
        <td class="{{ $cls($line['amount']) }}">{{ $fmt($line['amount']) }}</td>
    </tr>
@empty
    <tr class="empty"><td colspan="2">None</td></tr>
@endforelse
<tr class="sum">
    <td>{{ $totalLabel ?? 'Total '.mb_strtolower($section['label']) }}</td>
    <td class="{{ $cls($section['total']) }}">{{ $fmt($section['total']) }}</td>
</tr>
