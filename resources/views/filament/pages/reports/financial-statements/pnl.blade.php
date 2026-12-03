{{-- Profit & Loss: Income, Cost of Sales, Gross Profit, Expenses, Other, Net Profit. --}}
@php
    $pnl = $fs['pnl'];
    $withPct = true;
    $asOf = false;
    $span = 1 + ($pctOn ? 1 : 0) + ($cmp ? 3 + ($pctOn ? 1 : 0) : 0);
    $hasSection = fn (array $s): bool => $s['rows'] !== [] || round($s['total']['amount'], $accuracy) != 0
        || ($cmp && round((float) $s['total']['compare'], $accuracy) != 0);
@endphp
@include('filament.pages.reports.financial-statements.head', ['title' => 'Profit & Loss'])
<div class="ej-fs-wrap">
    <table class="ej-fs-t">
        @include('filament.pages.reports.financial-statements.thead')
        <tbody>
            @foreach (['income', 'cost', 'gross_profit', 'expenses', 'other'] as $key)
                @if ($key === 'gross_profit')
                    @include('filament.pages.reports.financial-statements.row', ['line' => $pnl['gross_profit'], 'kind' => 'sum'])
                    @continue
                @endif
                @php($section = $pnl['sections'][$key])
                @if ($key === 'income' || $hasSection($section))
                    <tr class="sec"><td colspan="{{ $span + 1 }}">{{ $section['label'] }}</td></tr>
                    @forelse ($section['rows'] as $line)
                        @include('filament.pages.reports.financial-statements.row', ['line' => $line])
                    @empty
                        <tr class="empty"><td colspan="{{ $span + 1 }}">None</td></tr>
                    @endforelse
                    @include('filament.pages.reports.financial-statements.row', ['line' => $section['total'], 'kind' => 'sum'])
                @endif
            @endforeach
            @include('filament.pages.reports.financial-statements.row', [
                'line' => $pnl['net_profit'], 'kind' => 'big',
                'label' => $pnl['net_profit']['amount'] < 0 ? 'Net Loss' : 'Net Profit',
            ])
        </tbody>
    </table>
</div>
