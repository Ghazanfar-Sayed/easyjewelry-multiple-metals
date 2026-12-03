{{-- Balance Sheet as of To: Assets; Liabilities and Equity (Liabilities, Equity); Total Liabilities and Equity. --}}
@php
    $bs = $fs['balance'];
    $withPct = false;
    $asOf = true;
    $span = 1 + ($cmp ? 3 : 0);
@endphp
@include('filament.pages.reports.financial-statements.head', ['title' => 'Balance Sheet'])
<div class="ej-fs-wrap">
    <table class="ej-fs-t">
        @include('filament.pages.reports.financial-statements.thead')
        <tbody>
            <tr class="sec"><td colspan="{{ $span + 1 }}">{{ $bs['groups']['assets']['label'] }}</td></tr>
            @forelse ($bs['groups']['assets']['rows'] as $line)
                @include('filament.pages.reports.financial-statements.row', ['line' => $line])
            @empty
                <tr class="empty"><td colspan="{{ $span + 1 }}">None</td></tr>
            @endforelse
            @include('filament.pages.reports.financial-statements.row', ['line' => $bs['groups']['assets']['total'], 'kind' => 'big'])

            <tr class="sec"><td colspan="{{ $span + 1 }}">Liabilities and Equity</td></tr>
            @foreach (['liabilities', 'equity'] as $key)
                @php($group = $bs['groups'][$key])
                <tr class="sub"><td colspan="{{ $span + 1 }}">{{ $group['label'] }}</td></tr>
                @forelse ($group['rows'] as $line)
                    @include('filament.pages.reports.financial-statements.row', ['line' => $line, 'indent' => 'l2'])
                @empty
                    <tr class="empty l2"><td colspan="{{ $span + 1 }}" style="padding-left: 2.75rem">None</td></tr>
                @endforelse
                @include('filament.pages.reports.financial-statements.row', ['line' => $group['total'], 'kind' => 'sum', 'indent' => 'l1'])
            @endforeach
            @include('filament.pages.reports.financial-statements.row', ['line' => $bs['liabilities_and_equity'], 'kind' => 'big'])
        </tbody>
    </table>
</div>
@unless ($bs['balanced'])
    <p class="ej-fs-warn">The Balance Sheet is out by {{ $fmt($bs['difference']) }} — Total Assets differ from Total Liabilities and Equity.</p>
@endunless
