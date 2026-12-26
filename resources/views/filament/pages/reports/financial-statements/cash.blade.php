{{--
  Statement of Cash Flows (indirect): Operating (net profit + adjustments), Investing, Financing, the net
  change, cash at the start and end; then the cash and bank accounts it agrees with.
--}}
@php
    $cf = $fs['cash_flow'];
    $op = $cf['sections']['operating'];
    $withPct = false;
    $asOf = false;
    $span = 1 + ($cmp ? 3 : 0);
@endphp
@include('filament.pages.reports.financial-statements.head', ['title' => 'Statement of Cash Flows'])
<div class="ej-fs-wrap">
    <table class="ej-fs-t">
        @include('filament.pages.reports.financial-statements.thead')
        <tbody>
            <tr class="sec"><td colspan="{{ $span + 1 }}">{{ $op['label'] }}</td></tr>
            @include('filament.pages.reports.financial-statements.row', ['line' => $op['net_profit'], 'label' => $op['net_profit']['amount'] < 0 ? 'Net Loss' : 'Net Profit'])
            <tr class="sub"><td colspan="{{ $span + 1 }}">{{ $op['adjustments_label'] }}:</td></tr>
            @forelse ($op['rows'] as $line)
                @include('filament.pages.reports.financial-statements.row', ['line' => $line, 'indent' => 'l2'])
            @empty
                <tr class="empty"><td colspan="{{ $span + 1 }}" style="padding-left: 2.75rem">None</td></tr>
            @endforelse
            @include('filament.pages.reports.financial-statements.row', ['line' => $op['adjustments_total'], 'kind' => 'sum', 'indent' => 'l1'])
            @include('filament.pages.reports.financial-statements.row', ['line' => $op['total'], 'kind' => 'sum'])

            @foreach (['investing', 'financing'] as $key)
                @php($section = $cf['sections'][$key])
                <tr class="sec"><td colspan="{{ $span + 1 }}">{{ $section['label'] }}</td></tr>
                @forelse ($section['rows'] as $line)
                    @include('filament.pages.reports.financial-statements.row', ['line' => $line])
                @empty
                    <tr class="empty"><td colspan="{{ $span + 1 }}">None</td></tr>
                @endforelse
                @include('filament.pages.reports.financial-statements.row', ['line' => $section['total'], 'kind' => 'sum'])
            @endforeach

            <tr><td colspan="{{ $span + 1 }}">&nbsp;</td></tr>
            @include('filament.pages.reports.financial-statements.row', ['line' => $cf['net_change'], 'kind' => 'sum',
                'label' => $cf['net_change']['amount'] < 0 ? 'Net cash decrease for period' : 'Net cash increase for period'])
            @include('filament.pages.reports.financial-statements.row', ['line' => $cf['cash_start'], 'kind' => 'sum'])
            @include('filament.pages.reports.financial-statements.row', ['line' => $cf['cash_end'], 'kind' => 'big'])
        </tbody>
    </table>
</div>

<div class="ej-fs-cash">
    <h3>
        Cash accounts
        @if ($cf['reconciled'])
            <x-filament::badge color="success" icon="heroicon-m-check-circle">Agrees with the cash and bank balances</x-filament::badge>
        @else
            <x-filament::badge color="danger" icon="heroicon-m-exclamation-triangle">Does not agree with the cash and bank balances — out by {{ $fmt($cf['difference']) }}</x-filament::badge>
        @endif
    </h3>
    <div class="ej-fs-wrap">
        <table class="ej-fs-t">
            <thead>
                <tr>
                    <th>Cash / bank account</th>
                    <th class="num">{{ $day($fs['from']) }} (start)</th>
                    <th class="num">{{ $day($fs['to']) }} (end)</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($cf['cash_accounts'] as $account)
                    @php($url = $link($account))
                    <tr class="line">
                        <td>@if ($url)<a href="{{ $url }}">{{ $account['label'] }}</a>@else{{ $account['label'] }}@endif</td>
                        <td class="{{ $cls($account['start']) }}">{{ $fmt($account['start']) }}</td>
                        <td class="{{ $cls($account['end']) }}">{{ $fmt($account['end']) }}</td>
                    </tr>
                @empty
                    <tr class="empty"><td colspan="3">No bank account has a balance in this period</td></tr>
                @endforelse
                <tr class="sum">
                    <td>Total cash</td>
                    <td class="{{ $cls($cf['cash_start']['amount']) }}">{{ $fmt($cf['cash_start']['amount']) }}</td>
                    <td class="{{ $cls($cf['cash_end_per_books']['amount']) }}">{{ $fmt($cf['cash_end_per_books']['amount']) }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>
