{{--
  Statement of Changes in Equity: a row per movement (start, profit, contributions, other, end), a column
  per part of equity; with a comparison the other period's total and the change.
--}}
@php
    $eq = $fs['equity'];
    $columns = $eq['columns'];
@endphp
@include('filament.pages.reports.financial-statements.head', ['title' => 'Statement of Changes in Equity', 'asOf' => false])
<div class="ej-fs-wrap">
    <table class="ej-fs-t">
        <thead>
            <tr>
                <th></th>
                @foreach ($columns as $column)
                    <th class="num">{{ $column }}</th>
                @endforeach
                @if ($cmp)
                    <th class="num">Total Equity {{ $day($fs['compare_period']['from']) }} – {{ $day($fs['compare_period']['to']) }}</th>
                    <th class="num">Change</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($eq['rows'] as $row)
                @php($kind = match ($row['key']) { 'start' => 'sum', 'end' => 'big', default => 'line' })
                <tr class="{{ $kind }}">
                    <td>
                        {{ $row['label'] }}
                        @if (($row['note'] ?? '') !== '')<span class="note">{{ $row['note'] }}</span>@endif
                    </td>
                    @foreach (array_keys($columns) as $column)
                        <td class="{{ $cls($row[$column] ?? null) }}">{{ $fmt($row[$column] ?? null) }}</td>
                    @endforeach
                    @if ($cmp)
                        <td class="{{ $cls($row['compare']) }}">{{ $fmt($row['compare']) }}</td>
                        <td class="{{ $cls($row['change']) }}">{{ $fmt($row['change']) }}</td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@unless ($fs['checks']['equity'])
    <p class="ej-fs-warn">The closing equity does not agree with the Balance Sheet's Total Equity.</p>
@endunless
