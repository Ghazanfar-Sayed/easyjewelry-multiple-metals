{{--
  The Year-End Statement (App\Services\YearEndStatementService), shared by the Classic page
  (pages/yearendstatement) and the Filament one (filament/pages/reports/year-end-statement): the
  heading with the year and whether the closing date locks it, the key figures, then Profit & Loss,
  Balance Sheet, Trading Summary and the metal, and the signature lines. Laid out for A4 portrait.

  $parts lists what is shown, one after another (the full print: 'all', then every metal):
    null   a branch with one metal (no tab bar): the whole statement as before the metal types —
           1. P&L, 2. Balance Sheet, 3. Trading Summary (every line), 4. that metal in pure g;
    'all'  the "All metals" tab: 1. P&L, 2. Balance Sheet, 3. the trading money by metal (no grams);
    <id>   a metal's tab, "Year-End Statement — Silver": 1. its Trading Summary, 2. its pure grams.

  Expects: $ye (YearEndStatementService::build()), $accuracy (amount accuracy), $weight (weight
  accuracy), $link (fn (array $line): ?string, the drill-down of a line), $printedBy (user name) and
  optionally $parts (default [null]).
--}}
<style>
    .ej-ye { --ej-ye-line: #d1d5db; --ej-ye-strong: #111827; --ej-ye-muted: #6b7280; --ej-ye-band: #f3f4f6; --ej-ye-total: #e5edf6;
             --ej-ye-ok-bg: #ecfdf5; --ej-ye-ok: #065f46; --ej-ye-warn-bg: #fffbeb; --ej-ye-warn: #92400e; --ej-ye-neg: #b91c1c;
             color: inherit; font-size: .925rem; max-width: 60rem; margin: 0 auto; }
    .dark .ej-ye { --ej-ye-line: rgba(148, 163, 184, .3); --ej-ye-strong: #f3f4f6; --ej-ye-muted: #9ca3af; --ej-ye-band: rgba(148, 163, 184, .12);
                   --ej-ye-total: rgba(96, 165, 250, .16); --ej-ye-ok-bg: rgba(16, 185, 129, .14); --ej-ye-ok: #6ee7b7;
                   --ej-ye-warn-bg: rgba(245, 158, 11, .14); --ej-ye-warn: #fcd34d; --ej-ye-neg: #fca5a5; }
    .ej-ye-head { text-align: center; margin-bottom: 1rem; }
    .ej-ye-company { font-size: 1.05rem; font-weight: 600; letter-spacing: .02em; }
    .ej-ye-trn { font-size: .8rem; color: var(--ej-ye-muted); }
    .ej-ye-title { font-family: Cambria, Georgia, 'Times New Roman', serif; font-size: 1.9rem; margin: .35rem 0 .1rem; color: var(--ej-ye-strong); }
    .ej-ye-period { font-size: 1rem; }
    .ej-ye-period small { color: var(--ej-ye-muted); }
    .ej-ye-status { border-radius: .375rem; padding: .55rem .8rem; margin: 0 0 1rem; font-size: .875rem; }
    .ej-ye-status.ok { background: var(--ej-ye-ok-bg); color: var(--ej-ye-ok); }
    .ej-ye-status.warn { background: var(--ej-ye-warn-bg); color: var(--ej-ye-warn); }
    .ej-ye-keys { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .5rem; margin-bottom: 1.25rem; }
    .ej-ye-key { border: 1px solid var(--ej-ye-line); border-radius: .375rem; padding: .5rem .65rem; }
    .ej-ye-key span { display: block; font-size: .75rem; color: var(--ej-ye-muted); text-transform: uppercase; letter-spacing: .04em; }
    .ej-ye-key strong { display: block; font-size: 1.1rem; font-variant-numeric: tabular-nums; margin-top: .1rem; }
    .ej-ye-sec { margin-bottom: 1.4rem; break-inside: avoid; page-break-inside: avoid; }
    .ej-ye-sec h3 { font-size: 1.05rem; font-weight: 700; margin: 0 0 .1rem; color: var(--ej-ye-strong); }
    .ej-ye-sec .ej-ye-sub { font-size: .8rem; color: var(--ej-ye-muted); margin: 0 0 .45rem; }
    .ej-ye-t { width: 100%; border-collapse: collapse; }
    .ej-ye-t th, .ej-ye-t td { padding: .3rem .55rem; border-bottom: 1px solid var(--ej-ye-line); vertical-align: top; }
    .ej-ye-t thead th { font-size: .78rem; text-transform: uppercase; letter-spacing: .04em; color: var(--ej-ye-muted); font-weight: 600; text-align: left; }
    .ej-ye-t .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; width: 11rem; }
    .ej-ye-t tr.grp td { background: var(--ej-ye-band); font-weight: 700; }
    .ej-ye-t tr.line td:first-child { padding-left: 1.4rem; }
    .ej-ye-t tr.line a { color: inherit; text-decoration: none; }
    .ej-ye-t tr.line a:hover { text-decoration: underline dotted; }
    .ej-ye-t .note { margin-left: .45rem; font-size: .78rem; color: var(--ej-ye-muted); }
    .ej-ye-t tr.sum td { font-weight: 700; }
    .ej-ye-t tr.sum td.num { border-top: 1px solid var(--ej-ye-strong); }
    .ej-ye-t tr.big td { background: var(--ej-ye-total); font-weight: 700; font-size: 1.05rem; border-bottom: 3px double var(--ej-ye-strong); }
    .ej-ye-t tr.empty td { color: var(--ej-ye-muted); padding-left: 1.4rem; font-style: italic; }
    .ej-ye .neg { color: var(--ej-ye-neg); }
    .ej-ye-two { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
    .ej-ye-warn { color: var(--ej-ye-neg); font-weight: 600; margin: .4rem 0 0; font-size: .875rem; }
    .ej-ye-foot { font-size: .78rem; color: var(--ej-ye-muted); margin: .3rem 0 0; }
    .ej-ye-sign { display: grid; grid-template-columns: repeat(3, 1fr); gap: 2rem; margin-top: 3rem; break-inside: avoid; page-break-inside: avoid; }
    .ej-ye-sign div { border-top: 1px solid var(--ej-ye-strong); padding-top: .3rem; font-size: .8rem; color: var(--ej-ye-muted); }
    .ej-ye-part + .ej-ye-part { margin-top: 2.5rem; padding-top: 1.5rem; border-top: 2px solid var(--ej-ye-line); }
    .ej-ye-printed { margin-top: 1.25rem; font-size: .75rem; color: var(--ej-ye-muted); text-align: right; }
    @media (max-width: 640px) {
        .ej-ye-keys { grid-template-columns: 1fr 1fr; }
        .ej-ye-two { grid-template-columns: 1fr; }
        .ej-ye-t .num { width: auto; }
        .ej-ye-sign { gap: 1rem; }
    }
    @media print {
        @page { size: A4 portrait; margin: 14mm 12mm; }
        .ej-ye { font-size: 10.5pt; max-width: none; color: #000; }
        .ej-ye .neg { color: #000; }
        .ej-ye-t tr.grp td, .ej-ye-t tr.big td, .ej-ye-status { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .ej-ye-t tr.line a { text-decoration: none !important; }
        .ej-ye-bs { break-before: page; page-break-before: always; }
        .ej-ye-part + .ej-ye-part { break-before: page; page-break-before: always; border-top: 0; margin-top: 0; padding-top: 0; }
    }
</style>

@php
    // accountants' style: a negative figure in brackets
    $fmt = function (?float $v, ?int $dp = null) use ($accuracy): string {
        $dp ??= $accuracy;
        if ($v === null || round($v, $dp) == 0) {
            return number_format(0, $dp);
        }

        return $v < 0 ? '('.number_format(-$v, $dp).')' : number_format($v, $dp);
    };
    $cls = fn (?float $v, ?int $dp = null): string => ($v !== null && round($v, $dp ?? $accuracy) < 0) ? 'num neg' : 'num';
    $g = fn (?float $v): string => $fmt($v, $weight);
    $gc = fn (?float $v): string => $cls($v, $weight);
    $day = fn (?string $d): string => $d ? date('j M Y', strtotime($d)) : '';

    $currency = fetchcurrencyabb(1);
    $pnl = $ye['pnl'];
    $bs = $ye['balance'];
    $status = $ye['status'];
    $groups = $bs['groups'];
    $label = \App\Services\YearEndStatementService::label($ye['year_end'], $ye['year']);
    $parts ??= [null];
    $blocks = compact('fmt', 'cls', 'g', 'gc', 'currency');
@endphp

<div class="ej-ye">
@foreach ($parts as $part)
    @php
        // the metal of the part: its own tab, or the one metal of a branch without tabs
        $isMetal = is_int($part);
        $m = match (true) {
            $part === 'all' => null,
            $isMetal => $ye['metals'][$part] ?? null,
            default => $ye['metals'] === [] ? null : reset($ye['metals']),
        };
        $mName = $m['name'] ?? 'Gold';
        $mLower = mb_strtolower($mName);
        $sheet = $m['sheet'] ?? null;
        // without tabs the trading summary is every line, as before the metal types
        $t = $isMetal ? $m['trading'] : $ye['trading'];
    @endphp
    <div class="ej-ye-part">
    <div class="ej-ye-head">
        <div class="ej-ye-company">{{ cfg('company_name') }}</div>
        @if (filled(cfg('trn')))<div class="ej-ye-trn">TRN {{ cfg('trn') }}</div>@endif
        <div class="ej-ye-title">Year-End Statement{{ $isMetal ? ' — '.$mName : '' }}</div>
        <div class="ej-ye-period">
            Financial year {{ $label }} &mdash; {{ $status['in_progress'] ? 'ending' : 'ended' }} {{ $day($ye['to']) }}
            <br><small>{{ $day($ye['from']) }} – {{ $day($ye['to']) }} &middot; {{ $ye['branch'] }} &middot; {{ $isMetal ? 'weights in pure g, ' : '' }}amounts in {{ $currency }}</small>
        </div>
    </div>

    @if ($loop->first)
        @if ($status['in_progress'])
            <div class="ej-ye-status warn">
                <strong>Year in progress.</strong> The figures are up to today and will change until the year is over.
            </div>
        @elseif ($status['closed'])
            <div class="ej-ye-status ok">
                <strong>Books closed.</strong> The closing date locks everything up to {{ $day($status['closed_up_to']) }}:
                this year can only be changed with the closing-date password.
            </div>
        @else
            <div class="ej-ye-status warn">
                <strong>Year not closed.</strong> Documents dated in this year can still be added, edited or deleted, so these
                figures can change. To lock it, set the closing date in Settings &rsaquo; General{{ $status['password_set'] ? '' : ' and a closing-date password' }}.
            </div>
        @endif
    @endif

    @if ($isMetal)
        {{-- a metal's tab: its trading and its grams, never added to another metal's -------------- --}}
        <div class="ej-ye-keys">
            <div class="ej-ye-key"><span>Own {{ $mLower }} (pure g)</span><strong class="{{ $sheet['own'] < 0 ? 'neg' : '' }}">{{ $g($sheet['own']) }}</strong></div>
            <div class="ej-ye-key"><span>Physical {{ $mLower }} (pure g)</span><strong class="{{ $sheet['sides']['physical']['closing'] < 0 ? 'neg' : '' }}">{{ $g($sheet['sides']['physical']['closing']) }}</strong></div>
            <div class="ej-ye-key"><span>Parties' {{ $mLower }} (pure g)</span><strong class="{{ $sheet['sides']['party']['closing'] < 0 ? 'neg' : '' }}">{{ $g($sheet['sides']['party']['closing']) }}</strong></div>
            <div class="ej-ye-key"><span>{{ $mName }} margin</span><strong class="{{ $t['gold']['difference']['amount'] < 0 ? 'neg' : '' }}">{{ $fmt($t['gold']['difference']['amount']) }}</strong></div>
        </div>

        <div class="ej-ye-sec">
            <h3>1. Trading Summary</h3>
            <p class="ej-ye-sub">As on the Profit &amp; Loss Statement, {{ $mLower }} lines only: priced (Fix) {{ $mLower }} in against out, and the making charged against its cost. The two results are shown side by side and are not added together.</p>
            @include('partials.year-end-statement-trading', $blocks + ['t' => $t, 'mName' => $mName, 'mLower' => $mLower])
        </div>

        <div class="ej-ye-sec">
            <h3>2. {{ $mName }}</h3>
            @include('partials.year-end-statement-metal', $blocks + ['sheet' => $sheet, 'mName' => $mName, 'mLower' => $mLower, 'to' => $ye['to']])
            @php($stockMoved = $sheet['sides']['physical']['closing'] - $sheet['sides']['physical']['opening'])
            <p class="ej-ye-foot">
                The books carry no closing-stock entry: {{ $mLower }} bought and not yet sold lowers the year's profit (All metals),
                and {{ $mLower }} sold from earlier stock raises it.
                @if (round($stockMoved, $weight) != 0)
                    Physical {{ $mLower }} {{ $stockMoved > 0 ? 'grew' : 'fell' }} by {{ $g(abs($stockMoved)) }} pure g this year.
                @endif
            </p>
        </div>
    @else
        <div class="ej-ye-keys">
            <div class="ej-ye-key"><span>{{ $pnl['net_profit'] < 0 ? 'Net loss' : 'Net profit' }}</span><strong class="{{ $pnl['net_profit'] < 0 ? 'neg' : '' }}">{{ $fmt($pnl['net_profit']) }}</strong></div>
            <div class="ej-ye-key"><span>Total assets</span><strong>{{ $fmt($groups['assets']['total']) }}</strong></div>
            <div class="ej-ye-key"><span>Total liabilities</span><strong>{{ $fmt($groups['liabilities']['total']) }}</strong></div>
            @if ($sheet)
                <div class="ej-ye-key"><span>Own {{ $mLower }} (pure g)</span><strong class="{{ $sheet['own'] < 0 ? 'neg' : '' }}">{{ $g($sheet['own']) }}</strong></div>
            @else
                {{-- All metals: no grams --}}
                <div class="ej-ye-key"><span>Net assets</span><strong class="{{ $bs['net_assets'] < 0 ? 'neg' : '' }}">{{ $fmt($bs['net_assets']) }}</strong></div>
            @endif
        </div>

        {{-- 1. Profit & Loss -------------------------------------------------------------------- --}}
        <div class="ej-ye-sec ej-ye-pnl">
            <h3>1. Profit &amp; Loss</h3>
            <p class="ej-ye-sub">{{ $day($ye['from']) }} – {{ $day($ye['to']) }}. Sales, purchases and expenses are VAT-free.</p>
            <table class="ej-ye-t">
                <thead><tr><th></th><th class="num">{{ $currency }}</th></tr></thead>
                <tbody>
                    @foreach (['income', 'cost'] as $key)
                        @include('partials.year-end-statement-section', ['section' => $pnl['sections'][$key], 'less' => $key === 'cost'])
                    @endforeach
                    <tr class="sum"><td>Gross profit</td><td class="{{ $cls($pnl['gross_profit']) }}">{{ $fmt($pnl['gross_profit']) }}</td></tr>
                    @include('partials.year-end-statement-section', ['section' => $pnl['sections']['expenses'], 'less' => true])
                    @include('partials.year-end-statement-section', ['section' => $pnl['sections']['other'], 'less' => false])
                    <tr class="big">
                        <td>{{ $pnl['net_profit'] < 0 ? 'Net loss for the year' : 'Net profit for the year' }}</td>
                        <td class="{{ $cls($pnl['net_profit']) }}">{{ $fmt($pnl['net_profit']) }}</td>
                    </tr>
                </tbody>
            </table>
            @if ($sheet)
                @php($stockMoved = $sheet['sides']['physical']['closing'] - $sheet['sides']['physical']['opening'])
                <p class="ej-ye-foot">
                    Purchases are counted in full in the year they are made; the books carry no closing-stock entry. {{ $mName }} bought
                    and not yet sold therefore lowers this year's profit, and {{ $mLower }} sold from earlier stock raises it.
                    @if (round($stockMoved, $weight) != 0)
                        Physical {{ $mLower }} {{ $stockMoved > 0 ? 'grew' : 'fell' }} by {{ $g(abs($stockMoved)) }} pure g this year (see 4. {{ $mName }}).
                    @endif
                </p>
            @else
                <p class="ej-ye-foot">
                    Purchases are counted in full in the year they are made; the books carry no closing-stock entry. Metal bought
                    and not yet sold therefore lowers this year's profit, and metal sold from earlier stock raises it. Each metal's
                    grams are on its own tab.
                </p>
            @endif
        </div>

        {{-- 2. Balance Sheet -------------------------------------------------------------------- --}}
        <div class="ej-ye-sec ej-ye-bs">
            <h3>2. Balance Sheet</h3>
            <p class="ej-ye-sub">As at {{ $day($ye['to']) }}. The profit of earlier years is in Retained Earnings.</p>
            <table class="ej-ye-t">
                <thead><tr><th></th><th class="num">{{ $currency }}</th></tr></thead>
                <tbody>
                    @include('partials.year-end-statement-section', ['section' => $groups['assets'], 'less' => false, 'totalLabel' => 'Total assets'])
                    @include('partials.year-end-statement-section', ['section' => $groups['liabilities'], 'less' => false, 'totalLabel' => 'Total liabilities'])
                    <tr class="big"><td>Net assets</td><td class="{{ $cls($bs['net_assets']) }}">{{ $fmt($bs['net_assets']) }}</td></tr>
                    @include('partials.year-end-statement-section', ['section' => $groups['equity'], 'less' => false, 'totalLabel' => 'Total equity'])
                    <tr class="big">
                        <td>Total liabilities and equity</td>
                        <td class="{{ $cls($groups['liabilities']['total'] + $groups['equity']['total']) }}">{{ $fmt($groups['liabilities']['total'] + $groups['equity']['total']) }}</td>
                    </tr>
                </tbody>
            </table>
            @unless ($bs['balanced'])
                <p class="ej-ye-warn">Out of balance by {{ number_format(abs($bs['difference']), $accuracy) }} — see the Trial Balance for the same dates.</p>
            @endunless
        </div>

        {{-- 3. Trading summary ------------------------------------------------------------------ --}}
        @if ($part === 'all')
            {{-- All metals: money only, a line per metal (grams of different metals are never added) --}}
            <div class="ej-ye-sec ej-ye-by-metal">
                <h3>3. Trading Summary</h3>
                <p class="ej-ye-sub">As on the Profit &amp; Loss Statement, in {{ $currency }}: each metal's priced (Fix) metal sold against bought, and the making charged against its cost. The grams are on each metal's tab.</p>
                <table class="ej-ye-t">
                    <thead><tr><th>Metal (Fix)</th><th class="num">Sold</th><th class="num">Bought</th><th class="num">Metal margin</th><th class="num">Making profit</th></tr></thead>
                    <tbody>
                        @foreach ($ye['metals'] as $row)
                            <tr>
                                <td>{{ $row['name'] }}</td>
                                <td class="num">{{ $fmt($row['trading']['gold']['sales']['amount']) }}</td>
                                <td class="num">{{ $fmt($row['trading']['gold']['purchase']['amount']) }}</td>
                                <td class="{{ $cls($row['trading']['gold']['difference']['amount']) }}">{{ $fmt($row['trading']['gold']['difference']['amount']) }}</td>
                                <td class="{{ $cls($row['trading']['making']['pnl']) }}">{{ $fmt($row['trading']['making']['pnl']) }}</td>
                            </tr>
                        @endforeach
                        <tr class="sum">
                            <td>All metals</td>
                            <td class="num">{{ $fmt($t['gold']['sales']['amount']) }}</td>
                            <td class="num">{{ $fmt($t['gold']['purchase']['amount']) }}</td>
                            <td class="{{ $cls($t['gold']['difference']['amount']) }}">{{ $fmt($t['gold']['difference']['amount']) }}</td>
                            <td class="{{ $cls($t['making']['pnl']) }}">{{ $fmt($t['making']['pnl']) }}</td>
                        </tr>
                    </tbody>
                </table>
                <p class="ej-ye-foot">
                    Metal margin is sold − bought, making profit the making charged ({{ $fmt($t['making']['sell']) }}) − its cost
                    ({{ $fmt($t['making']['cost']) }}); the two are not added together.
                </p>
            </div>
        @else
            <div class="ej-ye-sec">
                <h3>3. Trading Summary</h3>
                <p class="ej-ye-sub">As on the Profit &amp; Loss Statement: priced (Fix) {{ $mLower }} in against out, and the making charged against its cost. The two results are shown side by side and are not added together.</p>
                @include('partials.year-end-statement-trading', $blocks + ['t' => $t, 'mName' => $mName, 'mLower' => $mLower])
            </div>

            {{-- 4. the metal ---------------------------------------------------------------------- --}}
            @if ($sheet)
                <div class="ej-ye-sec">
                    <h3>4. {{ $mName }}</h3>
                    @include('partials.year-end-statement-metal', $blocks + ['sheet' => $sheet, 'mName' => $mName, 'mLower' => $mLower, 'to' => $ye['to']])
                </div>
            @endif
        @endif
    @endif
    </div>
@endforeach

    <div class="ej-ye-sign">
        <div>Prepared by</div>
        <div>Checked by</div>
        <div>Approved by</div>
    </div>

    <div class="ej-ye-printed">Printed {{ date('j M Y, H:i') }}@if (filled($printedBy ?? null)) by {{ $printedBy }}@endif</div>
</div>
