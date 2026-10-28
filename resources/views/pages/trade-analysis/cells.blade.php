{{-- The cells of the figures $names of a TradeAnalysis report: $head = true prints their titles
     ($analysis::figureLabels(), overridden by $labels), otherwise the figures of $row (a report row or its
     totals), each printed by its TradeAnalysis::FIGURE_UNITS unit. A negative Making Profit is red. --}}
@if (! empty($head))
@php
    $titles = ($labels ?? []) + $analysis::figureLabels();
@endphp
@foreach ($names as $name)
                    <th>{{ $titles[$name] }}</th>
@endforeach
@else
@foreach ($names as $name)
@php
    $value = (float) ($row[$name] ?? 0);
    $printed = match (\App\Services\TradeAnalysis::FIGURE_UNITS[$name]) {
        'pieces' => number_format($value, 0).' <b>PC(s)</b>',
        'count' => number_format($value, 0),
        'g' => number_format($value, $weight_accuracy).' <b>g</b>',
        'money' => number_format($value, $amount_accuracy).' <b>'.e(fetchcurrencyabb(1)).'</b>',
        'per_g' => number_format($value, $amount_accuracy).' <b>'.e(fetchcurrencyabb(1)).'/g</b>',
        'percent' => number_format($value * 100, 1).' %',
    };
@endphp
                    <td data-sort="{{ $value }}" @class(['text-danger' => $name === 'making_profit' && $value < 0])>{!! $printed !!}</td>
@endforeach
@endif
