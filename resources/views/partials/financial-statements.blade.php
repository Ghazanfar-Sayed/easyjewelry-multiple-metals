{{--
  The Financial Statements (App\Services\FinancialStatementsService::build()), QuickBooks style:
  company, statement title and period centred at the top, section headings, indented lines, bold
  totals with a rule above and a double underline under the final total. Used by the Classic page
  (pages/financialstatements); free of Classic routes so a panel page can include it too.

  Expects: $fs (the service's array), $accuracy (amount accuracy), $link (fn (array $line): ?string,
  the drill-down of a line), $show (statement keys to render, any of pnl / balance / cashflow /
  equity, in that order), optionally $pack (true: cover page + contents first, every statement on
  its own printed page) and $printedBy (user name).
--}}
<style>
    .ej-fs { --ej-fs-line: #d1d5db; --ej-fs-strong: #111827; --ej-fs-muted: #6b7280; --ej-fs-band: #f3f4f6;
             --ej-fs-ok-bg: #ecfdf5; --ej-fs-ok: #065f46; --ej-fs-warn-bg: #fef2f2; --ej-fs-warn: #991b1b; --ej-fs-neg: #b91c1c;
             color: inherit; font-size: .925rem; max-width: 72rem; margin: 0 auto; }
    .dark .ej-fs { --ej-fs-line: rgba(148, 163, 184, .3); --ej-fs-strong: #f3f4f6; --ej-fs-muted: #9ca3af; --ej-fs-band: rgba(148, 163, 184, .12);
                   --ej-fs-ok-bg: rgba(16, 185, 129, .14); --ej-fs-ok: #6ee7b7; --ej-fs-warn-bg: rgba(239, 68, 68, .14); --ej-fs-warn: #fca5a5; --ej-fs-neg: #fca5a5; }
    .ej-fs-head { text-align: center; margin-bottom: 1rem; }
    .ej-fs-company { font-size: 1.05rem; font-weight: 600; letter-spacing: .02em; }
    .ej-fs-title { font-size: 1.5rem; font-weight: 700; margin: .2rem 0 .1rem; color: var(--ej-fs-strong); }
    .ej-fs-period { font-size: 1rem; }
    .ej-fs-period small { display: block; color: var(--ej-fs-muted); }
    .ej-fs-checks { display: flex; flex-wrap: wrap; gap: .4rem 1.25rem; border-radius: .375rem; padding: .5rem .8rem; margin: 0 0 1rem; font-size: .875rem; }
    .ej-fs-checks.ok { background: var(--ej-fs-ok-bg); color: var(--ej-fs-ok); }
    .ej-fs-checks.warn { background: var(--ej-fs-warn-bg); color: var(--ej-fs-warn); }
    .ej-fs-t { width: 100%; border-collapse: collapse; }
    .ej-fs-t th, .ej-fs-t td { padding: .28rem .55rem; vertical-align: top; }
    .ej-fs-t thead th { font-size: .78rem; text-transform: uppercase; letter-spacing: .03em; color: var(--ej-fs-muted); font-weight: 600;
                        text-align: right; border-bottom: 1px solid var(--ej-fs-strong); white-space: nowrap; }
    .ej-fs-t thead th:first-child { text-align: left; }
    .ej-fs-t .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; width: 9.5rem; }
    .ej-fs-t .num.pct { width: 6.5rem; }
    .ej-fs-t tr.grp td { font-weight: 700; padding-top: .6rem; }
    .ej-fs-t tr.line a { color: inherit; text-decoration: none; }
    .ej-fs-t tr.line a:hover { text-decoration: underline dotted; }
    .ej-fs-t .note { margin-left: .45rem; font-size: .78rem; color: var(--ej-fs-muted); }
    .ej-fs-t tr.sum td, .ej-fs-t tr.big td, .ej-fs-t tr.plain td { font-weight: 700; }
    .ej-fs-t tr.sum td.num { border-top: 1px solid var(--ej-fs-strong); }
    .ej-fs-t tr.big td.num { border-top: 1px solid var(--ej-fs-strong); border-bottom: 3px double var(--ej-fs-strong); }
    .ej-fs-t tr.big td { padding-top: .45rem; }
    .ej-fs-t tr.empty td { color: var(--ej-fs-muted); font-style: italic; }
    .ej-fs .neg { color: var(--ej-fs-neg); }
    .ej-fs-sub { font-size: .95rem; font-weight: 700; margin: 1.5rem 0 .3rem; color: var(--ej-fs-strong); }
    .ej-fs-small { max-width: 36rem; }
    .ej-fs-recon { margin: .6rem 0 0; font-weight: 600; }
    .ej-fs-recon.ok { color: var(--ej-fs-ok); }
    .ej-fs-recon.bad { color: var(--ej-fs-neg); }
    .ej-fs-warn { color: var(--ej-fs-neg); font-weight: 600; margin: .4rem 0 0; font-size: .875rem; }
    .ej-fs-foot { font-size: .78rem; color: var(--ej-fs-muted); margin: .5rem 0 0; }
    .ej-fs-page + .ej-fs-page { margin-top: 2.5rem; padding-top: 1.5rem; border-top: 2px solid var(--ej-fs-line); }
    .ej-fs-cover { text-align: center; padding: 6rem 1rem; }
    .ej-fs-cover .ej-fs-company { font-size: 1.6rem; }
    .ej-fs-cover .ej-fs-title { font-size: 2.2rem; margin: 1.5rem 0 .5rem; }
    .ej-fs-cover p { margin: .25rem 0; font-size: 1.05rem; }
    .ej-fs-cover .ej-fs-prepared { margin-top: 3rem; color: var(--ej-fs-muted); font-size: .9rem; }
    .ej-fs-contents { max-width: 36rem; margin: 0 auto; }
    .ej-fs-contents h2 { font-size: 1.4rem; font-weight: 700; text-align: center; margin: 1rem 0 1.5rem; }
    .ej-fs-contents ol { padding-left: 1.25rem; }
    .ej-fs-contents li { margin-bottom: .75rem; font-size: 1.05rem; }
    .ej-fs-contents li small { display: block; color: var(--ej-fs-muted); font-size: .85rem; }
    .ej-fs-printed { margin-top: 1.25rem; font-size: .75rem; color: var(--ej-fs-muted); text-align: right; }
    @media (max-width: 640px) {
        .ej-fs-t .num { width: auto; }
    }
    @media print {
        @page { size: A4 portrait; margin: 14mm 12mm; }
        .ej-fs { font-size: 10pt; max-width: none; color: #000; }
        .ej-fs .neg { color: #000; }
        .ej-fs-checks { display: none !important; }
        .ej-fs-t tr.line a { text-decoration: none !important; }
        .ej-fs-page + .ej-fs-page { break-before: page; page-break-before: always; border-top: 0; margin-top: 0; padding-top: 0; }
        .ej-fs-cover { padding: 30vh 0 0; }
    }
</style>

@php
    // accountants' style: a negative figure in brackets
    $fmt = function (?float $v) use ($accuracy): string {
        if ($v === null) {
            return '';
        }
        if (round($v, $accuracy) == 0) {
            return number_format(0, $accuracy);
        }

        return $v < 0 ? '('.number_format(-$v, $accuracy).')' : number_format($v, $accuracy);
    };
    $pctf = fn (?float $v): string => $v === null ? '' : ($v < 0 ? '('.number_format(-$v, 1).'%)' : number_format($v, 1).'%');
    $cls = fn (?float $v): string => ($v !== null && round($v, $accuracy) < 0) ? 'num neg' : 'num';
    $long = fn (string $d): string => date('j F Y', strtotime($d));
    $range = fn (array $p): string => $long($p['from']).' – '.$long($p['to']);

    $pack ??= false;
    $titles = [
        'pnl' => ['Profit & Loss', 'Income and expenses of the period'],
        'balance' => ['Balance Sheet', 'Assets, liabilities and equity at the end of the period'],
        'cashflow' => ['Statement of Cash Flows', 'Where the cash came from and went to (indirect method)'],
        'equity' => ['Statement of Changes in Equity', 'Shareholders, opening balance equity and retained earnings'],
    ];

    $comparing = $fs['compare_period'] !== null;
    $pctOn = (bool) $fs['percent_of_income'];
    $cp = $fs['compare_period'];

    // the amount columns of a statement and their headings
    $short = fn (string $d): string => date('j M Y', strtotime($d));
    $columns = function (string $statement) use ($comparing, $pctOn, $fs, $cp, $short): array {
        $balance = $statement === 'balance';
        $head = fn (array $p): string => $balance ? $short($p['to']) : $short($p['from']).' – '.$short($p['to']);
        $withPct = $pctOn && $statement === 'pnl';

        $cols = ['amount' => $head($fs['period'])];
        if ($withPct) {
            $cols['pct'] = '% of Income';
        }
        if ($comparing) {
            $cols['compare'] = $head($cp);
            if ($withPct) {
                $cols['compare_pct'] = '% of Income';
            }
            $cols['change'] = 'Change';
            $cols['change_pct'] = '% Change';
        }

        return $cols;
    };

    $checkLabels = [
        'trial_balance' => 'Trial balance balanced',
        'balance_sheet' => 'Balance sheet balanced',
        'cash_flow' => 'Cash reconciled',
        'equity' => 'Equity agrees',
    ];

    // a section is shown when it has a line or a figure (Income always)
    $hasFigures = fn (array $section): bool => $section['rows'] !== []
        || round((float) $section['total']['amount'], $accuracy) != 0
        || round((float) ($section['total']['compare'] ?? 0), $accuracy) != 0;
@endphp

<div class="ej-fs">

    <div class="ej-fs-checks {{ $fs['checks']['all'] ? 'ok' : 'warn' }}">
        @foreach ($checkLabels as $key => $text)
            <span><i class="fas {{ $fs['checks'][$key] ? 'fa-check-circle' : 'fa-times-circle' }}"></i> {{ $text }}{{ $fs['checks'][$key] ? '' : ' — no' }}</span>
        @endforeach
    </div>

    @if ($pack)
        <div class="ej-fs-page ej-fs-cover">
            <div class="ej-fs-company">{{ $fs['company'] }}</div>
            @if (filled(cfg('trn')))<p>TRN {{ cfg('trn') }}</p>@endif
            <div class="ej-fs-title">Financial Statements</div>
            <p>{{ $range($fs['period']) }}</p>
            <p>{{ $fs['branch'] }}</p>
            @if ($comparing)<p>Compared with {{ mb_strtolower($fs['compare_label']) }}: {{ $range($cp) }}</p>@endif
            <p>Amounts in {{ $fs['currency'] }}</p>
            <div class="ej-fs-prepared">Prepared {{ date('j F Y') }}@if (filled($printedBy ?? null)) by {{ $printedBy }}@endif</div>
        </div>

        <div class="ej-fs-page ej-fs-contents">
            <div class="ej-fs-head">
                <div class="ej-fs-company">{{ $fs['company'] }}</div>
            </div>
            <h2>Contents</h2>
            <ol>
                @foreach ($show as $key)
                    <li>{{ $titles[$key][0] }}<small>{{ $titles[$key][1] }}</small></li>
                @endforeach
            </ol>
        </div>
    @endif

    @foreach ($show as $statement)
        @php
            $headings = $columns($statement);
            $cols = array_keys($headings);
            $ctx = compact('cols', 'fmt', 'cls', 'pctf', 'link');
            $span = count($cols) + 1;
        @endphp
        <div class="ej-fs-page ej-fs-{{ $statement }}">
            <div class="ej-fs-head">
                <div class="ej-fs-company">{{ $fs['company'] }}</div>
                <div class="ej-fs-title">{{ $titles[$statement][0] }}</div>
                <div class="ej-fs-period">
                    {{ $statement === 'balance' ? 'As of '.$long($fs['to']) : $range($fs['period']) }}
                    <small>{{ $fs['branch'] }} &middot; amounts in {{ $fs['currency'] }}@if ($comparing) &middot; compared with {{ mb_strtolower($fs['compare_label']) }}@endif</small>
                </div>
            </div>

            @if ($statement === 'equity')
                {{-- a matrix: the equity columns across, start / profit / contributions / other / end down --}}
                @foreach (array_filter([[$fs['equity'], $fs['period']], $comparing ? [$fs['comparison']['equity'], $cp] : null]) as [$eq, $p])
                    @if (! $loop->first)
                        <div class="ej-fs-sub">Comparison: {{ $range($p) }}</div>
                    @endif
                    <div class="table-responsive">
                    <table class="ej-fs-t">
                        <thead>
                            <tr>
                                <th></th>
                                @foreach ($eq['columns'] as $label)
                                    <th class="num">{{ $label }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($eq['rows'] as $row)
                                @php
                                    $kind = match ($row['key']) { 'start' => 'plain', 'end' => 'big', default => 'line' };
                                @endphp
                                <tr class="{{ $kind }}">
                                    <td style="padding-left: {{ $kind === 'line' ? '1.8rem' : '.55rem' }}">{{ $row['label'] }}</td>
                                    @foreach (array_keys($eq['columns']) as $column)
                                        <td class="{{ $cls($row[$column]) }}">{{ $fmt($row[$column]) }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    </div>
                @endforeach
                <p class="ej-fs-foot">
                    The closing Total Equity is the Balance Sheet's equity at {{ $long($fs['to']) }}.
                    Retained Earnings at the start is the profit of everything before {{ $long($fs['from']) }}.
                </p>
            @else
                <div class="table-responsive">
                <table class="ej-fs-t">
                    <thead>
                        <tr>
                            <th></th>
                            @foreach ($headings as $text)
                                <th class="num">{{ $text }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @if ($statement === 'pnl')
                            @php($pnl = $fs['pnl'])
                            @foreach (['income', 'cost', 'expenses', 'other'] as $key)
                                @php($section = $pnl['sections'][$key])
                                @if ($key === 'income' || $hasFigures($section))
                                    <tr class="grp"><td colspan="{{ $span }}">{{ $section['label'] }}</td></tr>
                                    @forelse ($section['rows'] as $line)
                                        @include('partials.financial-statements-line', $ctx + ['line' => $line, 'kind' => 'line', 'indent' => 1])
                                    @empty
                                        <tr class="empty"><td colspan="{{ $span }}" style="padding-left:1.8rem">None</td></tr>
                                    @endforelse
                                    @include('partials.financial-statements-line', $ctx + ['line' => $section['total'], 'kind' => 'sum', 'indent' => 0])
                                @endif
                                @if ($key === 'cost')
                                    @include('partials.financial-statements-line', $ctx + ['line' => $pnl['gross_profit'], 'kind' => 'sum', 'indent' => 0])
                                @endif
                            @endforeach
                            @include('partials.financial-statements-line', $ctx + [
                                'line' => $pnl['net_profit'], 'kind' => 'big', 'indent' => 0,
                                'fsLabel' => $pnl['net_profit']['amount'] < 0 ? 'Net Loss' : 'Net Profit',
                            ])

                        @elseif ($statement === 'balance')
                            @php($bs = $fs['balance'])
                            @foreach (['assets', 'liabilities', 'equity'] as $key)
                                @php($group = $bs['groups'][$key])
                                @if ($key === 'liabilities')
                                    <tr class="grp"><td colspan="{{ $span }}">Liabilities and Equity</td></tr>
                                @endif
                                <tr class="grp"><td colspan="{{ $span }}" style="padding-left: {{ $key === 'assets' ? '.55rem' : '1.8rem' }}">{{ $group['label'] }}</td></tr>
                                @forelse ($group['rows'] as $line)
                                    @include('partials.financial-statements-line', $ctx + ['line' => $line, 'kind' => 'line', 'indent' => $key === 'assets' ? 1 : 2])
                                @empty
                                    <tr class="empty"><td colspan="{{ $span }}" style="padding-left:{{ $key === 'assets' ? '1.8rem' : '3.05rem' }}">None</td></tr>
                                @endforelse
                                @include('partials.financial-statements-line', $ctx + ['line' => $group['total'], 'kind' => $key === 'assets' ? 'big' : 'sum', 'indent' => $key === 'assets' ? 0 : 1])
                            @endforeach
                            @include('partials.financial-statements-line', $ctx + ['line' => $bs['liabilities_and_equity'], 'kind' => 'big', 'indent' => 0])

                        @else
                            @php($cf = $fs['cash_flow'])
                            @php($op = $cf['sections']['operating'])
                            <tr class="grp"><td colspan="{{ $span }}">{{ $op['label'] }}</td></tr>
                            @include('partials.financial-statements-line', $ctx + ['line' => $op['net_profit'], 'kind' => 'plain', 'indent' => 1])
                            <tr class="grp"><td colspan="{{ $span }}" style="padding-left:1.8rem;font-weight:600">{{ $op['adjustments_label'] }}</td></tr>
                            @forelse ($op['rows'] as $line)
                                @include('partials.financial-statements-line', $ctx + ['line' => $line, 'kind' => 'line', 'indent' => 2])
                            @empty
                                <tr class="empty"><td colspan="{{ $span }}" style="padding-left:3.05rem">None</td></tr>
                            @endforelse
                            @include('partials.financial-statements-line', $ctx + ['line' => $op['adjustments_total'], 'kind' => 'sum', 'indent' => 1])
                            @include('partials.financial-statements-line', $ctx + ['line' => $op['total'], 'kind' => 'sum', 'indent' => 0])
                            @foreach (['investing', 'financing'] as $key)
                                @php($section = $cf['sections'][$key])
                                <tr class="grp"><td colspan="{{ $span }}">{{ $section['label'] }}</td></tr>
                                @forelse ($section['rows'] as $line)
                                    @include('partials.financial-statements-line', $ctx + ['line' => $line, 'kind' => 'line', 'indent' => 1])
                                @empty
                                    <tr class="empty"><td colspan="{{ $span }}" style="padding-left:1.8rem">None</td></tr>
                                @endforelse
                                @include('partials.financial-statements-line', $ctx + ['line' => $section['total'], 'kind' => 'sum', 'indent' => 0])
                            @endforeach
                            @include('partials.financial-statements-line', $ctx + ['line' => $cf['net_change'], 'kind' => 'sum', 'indent' => 0])
                            @include('partials.financial-statements-line', $ctx + ['line' => $cf['cash_start'], 'kind' => 'plain', 'indent' => 0])
                            @include('partials.financial-statements-line', $ctx + ['line' => $cf['cash_end'], 'kind' => 'big', 'indent' => 0])
                        @endif
                    </tbody>
                </table>
                </div>

                @if ($statement === 'balance' && ! $fs['balance']['balanced'])
                    <p class="ej-fs-warn">Out of balance by {{ number_format(abs($fs['balance']['difference']), $accuracy) }} — see the Trial Balance for the same dates.</p>
                @endif

                @if ($statement === 'cashflow')
                    <div class="ej-fs-sub">Cash accounts</div>
                    <div class="table-responsive">
                    <table class="ej-fs-t ej-fs-small">
                        <thead>
                            <tr>
                                <th>Cash / bank account</th>
                                <th class="num">{{ $long(date('Y-m-d', strtotime($fs['from'].' -1 day'))) }}</th>
                                <th class="num">{{ $long($fs['to']) }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($cf['cash_accounts'] as $account)
                                @php($url = $account['link'] ? $link($account) : null)
                                <tr class="line">
                                    <td>@if ($url)<a href="{{ $url }}">{{ $account['label'] }}</a>@else{{ $account['label'] }}@endif</td>
                                    <td class="{{ $cls($account['start']) }}">{{ $fmt($account['start']) }}</td>
                                    <td class="{{ $cls($account['end']) }}">{{ $fmt($account['end']) }}</td>
                                </tr>
                            @empty
                                <tr class="empty"><td colspan="3">No bank account has a balance</td></tr>
                            @endforelse
                            <tr class="sum">
                                <td>Total</td>
                                <td class="{{ $cls($cf['cash_start']['amount']) }}">{{ $fmt($cf['cash_start']['amount']) }}</td>
                                <td class="{{ $cls($cf['cash_end_per_books']['amount']) }}">{{ $fmt($cf['cash_end_per_books']['amount']) }}</td>
                            </tr>
                        </tbody>
                    </table>
                    </div>
                    @if ($cf['reconciled'])
                        <p class="ej-fs-recon ok"><i class="fas fa-check-circle"></i> Agrees with the cash and bank balances</p>
                    @else
                        <p class="ej-fs-recon bad"><i class="fas fa-times-circle"></i> Does not agree with the cash and bank balances: difference {{ $fmt($cf['difference']) }}</p>
                    @endif
                @endif

                @if ($statement === 'pnl')
                    <p class="ej-fs-foot">Sales, purchases and expenses are VAT-free. Purchases are counted in full in the period they are made; the books carry no closing-stock entry.</p>
                @endif
            @endif

            <div class="ej-fs-printed">Printed {{ date('j M Y, H:i') }}@if (filled($printedBy ?? null)) by {{ $printedBy }}@endif</div>
        </div>
    @endforeach
</div>
