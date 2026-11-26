{{--
  The Trial Balance sheet (App\Services\TrialBalanceService), shared by the Classic page
  (pages/trialbalance) and the Filament one (filament/pages/reports/trial-balance): the QuickBooks
  layout — the title band, the period, the To date over Debit / Credit with the narrow spacer
  column QuickBooks leaves between them, one line per balance and the Total row.

  Expects: $tb (TrialBalanceService::build()), $accuracy (amount accuracy), $all (no dates at
  all — "All Transactions") and $link (fn (array $row): ?string, the drill-down of a line).

  Metal types: when more than one metal has an amount in the rows ($tb['metals']), it shows, under each of the four
  metal accounts, its "of which Gold / Silver …" rows (a row's 'metals') — italic and muted, not
  accounts and not in the totals; the Filament export leaves them out (TrialBalance::exportSheets()).
--}}
<style>
    .ej-tb-wrap { --ej-tb-line: #1f2937; --ej-tb-title: #fff2cc; --ej-tb-total: #bdd7ee; --ej-tb-muted: #6b7280; width: 100%; }
    .dark .ej-tb-wrap { --ej-tb-line: rgba(148, 163, 184, .45); --ej-tb-title: rgba(250, 204, 21, .16); --ej-tb-total: rgba(96, 165, 250, .22); --ej-tb-muted: #9ca3af; }
    .ej-tb { width: 100%; border-collapse: collapse; color: inherit; font-size: .95rem; }
    .ej-tb th, .ej-tb td { border: 1px solid var(--ej-tb-line); padding: .45rem .65rem; vertical-align: middle; }
    .ej-tb tr.ej-tb-title th { background: var(--ej-tb-title); font-family: Cambria, Georgia, 'Times New Roman', serif; font-size: 1.9rem; font-weight: 400; text-align: center; padding: .35rem; }
    .ej-tb tr.ej-tb-sub th { font-weight: 400; font-size: 1.05rem; text-align: center; }
    .ej-tb tr.ej-tb-sub small { color: var(--ej-tb-muted); }
    .ej-tb tr.ej-tb-head th { font-weight: 700; text-align: center; }
    .ej-tb td.ej-tb-name { font-weight: 600; }
    .ej-tb td.ej-tb-name a { color: inherit; text-decoration: none; }
    .ej-tb td.ej-tb-name a:hover { text-decoration: underline dotted; }
    .ej-tb .ej-tb-note { display: inline-block; margin-left: .5rem; font-weight: 400; font-size: .8rem; color: var(--ej-tb-muted); }
    .ej-tb tr.ej-tb-metal td { font-style: italic; font-weight: 400; font-size: .85rem; color: var(--ej-tb-muted); padding-top: .2rem; padding-bottom: .2rem; }
    .ej-tb tr.ej-tb-metal td.ej-tb-name { padding-left: 2rem; }
    .ej-tb td.ej-tb-num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .ej-tb .ej-tb-gap { width: 3%; padding: 0; }
    .ej-tb tr.ej-tb-total td { background: var(--ej-tb-total); font-weight: 700; font-size: 1.35rem; }
    .ej-tb td.ej-tb-empty { text-align: center; color: var(--ej-tb-muted); padding: 1.25rem; }
    .ej-tb-foot { margin: .75rem 0 0; font-size: .8rem; color: var(--ej-tb-muted); }
    .ej-tb-warn { margin: .75rem 0 0; color: #b91c1c; font-weight: 600; }
    .dark .ej-tb-warn { color: #fca5a5; }
    @media print {
        .ej-tb th, .ej-tb td { border-color: #000; }
    }
</style>

@php
    $fmt = fn (?float $v): string => $v === null ? '' : number_format($v, $accuracy);
    $day = fn (string $d): string => date('j M Y', strtotime($d));

    if ($all) {
        $subtitle = 'All Transactions';
    } elseif ($tb['from'] !== null) {
        $subtitle = $day($tb['from']).' – '.$day($tb['to']);
    } else {
        $subtitle = 'As of '.$day($tb['to']);
    }
@endphp

<div class="ej-tb-wrap">
    <table class="ej-tb">
        <colgroup>
            <col>
            <col style="width: 22%">
            <col style="width: 3%">
            <col style="width: 22%">
        </colgroup>
        <thead>
            <tr class="ej-tb-title"><th colspan="4">Trial Balance</th></tr>
            <tr class="ej-tb-sub">
                <th colspan="4">{{ $subtitle }}@if ($tb['branch'] !== 'All branches') <small>&middot; {{ $tb['branch'] }}</small>@endif</th>
            </tr>
            <tr class="ej-tb-head">
                <th></th>
                <th colspan="3">{{ date('d M y', strtotime($tb['to'])) }}</th>
            </tr>
            <tr class="ej-tb-head">
                <th></th>
                <th>Debit</th>
                <th class="ej-tb-gap"></th>
                <th>Credit</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($tb['rows'] as $row)
                @php($url = $link($row))
                <tr>
                    <td class="ej-tb-name">
                        {{-- FTA plan R1.4: QuickBooks "1010 · Cash" (App\Support\AccountCodes) --}}
                        @php($name = \App\Support\AccountCodes::label($row['code'] ?? null, $row['label']))
                        @if ($url)<a href="{{ $url }}">{{ $name }}</a>@else{{ $name }}@endif
                        @if ($row['note'] !== '')<span class="ej-tb-note">{{ $row['note'] }}</span>@endif
                    </td>
                    <td class="ej-tb-num">{{ $fmt($row['debit']) }}</td>
                    <td class="ej-tb-gap"></td>
                    <td class="ej-tb-num">{{ $fmt($row['credit']) }}</td>
                </tr>
                @foreach ($row['metals'] ?? [] as $part)
                    <tr class="ej-tb-metal" data-metal="{{ $part['metal'] }}">
                        <td class="ej-tb-name">of which {{ $part['label'] }}</td>
                        <td class="ej-tb-num">{{ $fmt($part['debit']) }}</td>
                        <td class="ej-tb-gap"></td>
                        <td class="ej-tb-num">{{ $fmt($part['credit']) }}</td>
                    </tr>
                @endforeach
            @empty
                <tr><td colspan="4" class="ej-tb-empty">No balances up to {{ $day($tb['to']) }}.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr class="ej-tb-total">
                <td>Total</td>
                <td class="ej-tb-num">{{ $fmt($tb['debit']) }}</td>
                <td class="ej-tb-gap"></td>
                <td class="ej-tb-num">{{ $fmt($tb['credit']) }}</td>
            </tr>
        </tfoot>
    </table>

    @unless ($tb['balanced'])
        <p class="ej-tb-warn">Out of balance by {{ number_format(abs($tb['difference']), $accuracy) }}.</p>
    @endunless

    <p class="ej-tb-foot">
        Amounts in {{ fetchcurrencyabb(1) }}. Balance-sheet lines are the balance as of {{ $day($tb['to']) }};
        income and expense lines are
        @if ($tb['from'] !== null)
            the movement from {{ $day($tb['from']) }} to {{ $day($tb['to']) }}, and what they added up to before
            {{ $day($tb['from']) }} is in Retained Earnings.
        @else
            everything up to {{ $day($tb['to']) }}.
        @endif
        Sales, purchases and expenses are VAT-free; VAT is on its own line. Metal weights are not part of a trial balance.
        @if (! empty($tb['metals']))
            The italic "of which" rows split the metal accounts by the metal of the document lines (what no
            line of another metal holds stays with Gold); they are not accounts and are not counted in the totals.
        @endif
    </p>
</div>
