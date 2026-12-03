{{-- Column headings of a statement table. Expects $withPct and $asOf. --}}
@php
    $showPct = $pctOn && $withPct;
    $periodHead = function (array $p) use ($asOf, $day): string {
        return $asOf ? 'As of '.$day($p['to']) : $day($p['from']).' – '.$day($p['to']);
    };
@endphp
<thead>
    <tr>
        <th></th>
        <th class="num">{{ $cmp ? $periodHead($fs['period']) : $fs['currency'] }}</th>
        @if ($showPct)<th class="num pct">% of Income</th>@endif
        @if ($cmp)
            <th class="num">{{ $periodHead($fs['compare_period']) }}</th>
            @if ($showPct)<th class="num pct">% of Income</th>@endif
            <th class="num">Change</th>
            <th class="num pct">% Change</th>
        @endif
    </tr>
</thead>
