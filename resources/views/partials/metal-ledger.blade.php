{{--
  The Gold / Silver sheet of the Trial Balance (App\Services\MetalLedgerService), shared by the
  Classic page (pages/trialbalance) and the Filament one (filament/pages/reports/trial-balance):
  every record that moved the metal, oldest first, in pure grams, with the Physical pair (metal into /
  out of the company) and the Party pair (the parties' metal account) side by side, each with its
  running balance, in the frame of the currency sheet (partials/trial-balance). A third pair, the Purity
  Difference (App\Support\PurityDifference), only when a purchase has one.

  Expects: $ledger (MetalLedgerService::build()), $accuracy (weight accuracy) and $all (no dates
  at all — "All Transactions"). Each record links to its page, as the party statement does: the
  Classic page on the Classic sheet, the panel page on the panel's (App\Support\PanelLink::legacy()).
--}}
<style>
    .ej-ml-wrap { --ej-tb-line: #1f2937; --ej-tb-title: #fff2cc; --ej-tb-total: #bdd7ee; --ej-tb-muted: #6b7280; --ej-ml-neg: #b91c1c; --ej-ml-phys: rgba(234, 179, 8, .10); --ej-ml-party: rgba(59, 130, 246, .07); --ej-ml-purity: rgba(16, 185, 129, .08); width: 100%; overflow-x: auto; }
    .dark .ej-ml-wrap { --ej-tb-line: rgba(148, 163, 184, .45); --ej-tb-title: rgba(250, 204, 21, .16); --ej-tb-total: rgba(96, 165, 250, .22); --ej-tb-muted: #9ca3af; --ej-ml-neg: #fca5a5; --ej-ml-phys: rgba(250, 204, 21, .06); --ej-ml-party: rgba(96, 165, 250, .07); --ej-ml-purity: rgba(52, 211, 153, .07); }
    .ej-ml-wrap.ej-ml-other { --ej-tb-title: #e5e7eb; }
    .dark .ej-ml-wrap.ej-ml-other { --ej-tb-title: rgba(203, 213, 225, .14); }
    .ej-ml { width: 100%; border-collapse: collapse; color: inherit; font-size: .875rem; }
    .ej-ml th, .ej-ml td { border: 1px solid var(--ej-tb-line); padding: .4rem .5rem; vertical-align: middle; }
    .ej-ml tr.ej-ml-title th { background: var(--ej-tb-title); font-family: Cambria, Georgia, 'Times New Roman', serif; font-size: 1.9rem; font-weight: 400; text-align: center; padding: .35rem; }
    .ej-ml tr.ej-ml-sub th { font-weight: 400; font-size: 1.05rem; text-align: center; }
    .ej-ml tr.ej-ml-sub small { color: var(--ej-tb-muted); }
    .ej-ml tr.ej-ml-head th { font-weight: 700; text-align: center; white-space: nowrap; }
    .ej-ml .ej-ml-p { background: var(--ej-ml-phys); }
    .ej-ml .ej-ml-q { background: var(--ej-ml-party); }
    .ej-ml .ej-ml-r { background: var(--ej-ml-purity); }
    .ej-ml td.ej-ml-num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .ej-ml td.ej-ml-date { white-space: nowrap; }
    .ej-ml td a { color: inherit; text-decoration: none; }
    .ej-ml td a:hover { text-decoration: underline dotted; }
    .ej-ml .ej-ml-note { display: inline-block; margin-left: .4rem; font-size: .8rem; font-weight: 400; color: var(--ej-tb-muted); }
    .ej-ml .ej-ml-neg { color: var(--ej-ml-neg); }
    .ej-ml tr.ej-ml-bf td { font-style: italic; font-weight: 600; }
    .ej-ml tr.ej-ml-total td { background: var(--ej-tb-total); font-weight: 700; font-size: 1.1rem; }
    .ej-ml td.ej-ml-empty { text-align: center; color: var(--ej-tb-muted); padding: 1.25rem; }
    .ej-ml-foot { margin: .75rem 0 0; font-size: .8rem; color: var(--ej-tb-muted); }
    @media print {
        .ej-ml th, .ej-ml td { border-color: #000; }
    }
</style>

@php
    $grams = fn (?float $v): string => $v === null ? '' : number_format($v, $accuracy);
    $signed = fn (float $v): string => '<span class="'.(round($v, $accuracy) < 0 ? 'ej-ml-neg' : '').'">'.e(number_format($v, $accuracy)).'</span>';
    $day = fn (string $d): string => date('j M Y', strtotime($d));
    // Classic's page for Classic, the matching panel page when the sheet renders in the panel
    $link = fn (?array $link): ?string => $link === null ? null : \App\Support\PanelLink::legacy($link[0], $link[1]);
    $metal = strtolower($ledger['label']);
    // the difference of purity of what was bought: two more columns, only when there is one
    $purity = $ledger['purity_difference'];
    $columns = $purity['shown'] ? 13 : 11;

    if ($all) {
        $subtitle = 'All Transactions';
    } elseif ($ledger['from'] !== null) {
        $subtitle = $day($ledger['from']).' – '.$day($ledger['to']);
    } else {
        $subtitle = 'As of '.$day($ledger['to']);
    }

    // the party openings (undated) come first, then what the records before From add up to
    $bf = $ledger['brought_forward'];
    $bfPending = $ledger['from'] !== null || round($bf['physical'], $accuracy) != 0 || round($bf['party'], $accuracy) != 0 || round($purity['brought_forward'], $accuracy) != 0;
    $bfRow = fn (): string => '<tr class="ej-ml-bf"><td colspan="5">Balance brought forward'
        .($ledger['from'] !== null ? ' to '.e($day($ledger['from'])) : '').'</td>'
        .'<td colspan="2" class="ej-ml-num ej-ml-p"><span class="ej-ml-note">net '.e(number_format($bf['physical'], $accuracy)).'</span></td>'
        .'<td class="ej-ml-num ej-ml-p">'.$signed($ledger['brought_forward_balance']['physical']).'</td>'
        .'<td colspan="2" class="ej-ml-num ej-ml-q"><span class="ej-ml-note">net '.e(number_format($bf['party'], $accuracy)).'</span></td>'
        .'<td class="ej-ml-num ej-ml-q">'.$signed($ledger['brought_forward_balance']['party']).'</td>'
        .($purity['shown'] ? '<td class="ej-ml-num ej-ml-r"></td><td class="ej-ml-num ej-ml-r">'.e(number_format($purity['brought_forward_balance'], $accuracy)).'</td>' : '').'</tr>';
@endphp

<div class="ej-ml-wrap {{ $ledger['metal'] !== \App\Support\Metal::GOLD ? 'ej-ml-other' : '' }}">
    <table class="ej-ml">
        <thead>
            <tr class="ej-ml-title"><th colspan="{{ $columns }}">{{ $ledger['label'] }} Trial Balance</th></tr>
            <tr class="ej-ml-sub">
                <th colspan="{{ $columns }}">{{ $subtitle }} <small>&middot; pure grams</small>@if ($ledger['branch'] !== 'All branches') <small>&middot; {{ $ledger['branch'] }}</small>@endif</th>
            </tr>
            <tr class="ej-ml-head">
                <th colspan="5"></th>
                <th colspan="3" class="ej-ml-p">Physical {{ $metal }} <span class="ej-ml-note">into / out of the company</span></th>
                <th colspan="3" class="ej-ml-q">Party {{ $metal }} <span class="ej-ml-note">owed to / by parties</span></th>
                @if ($purity['shown'])
                    <th colspan="2" class="ej-ml-r">{{ \App\Support\PurityDifference::LABEL }} <span class="ej-ml-note">+ loss / &minus; gain</span></th>
                @endif
            </tr>
            <tr class="ej-ml-head">
                <th>Date</th>
                <th>Type</th>
                <th>No.</th>
                <th>Ref</th>
                <th>Party</th>
                <th class="ej-ml-p">In</th>
                <th class="ej-ml-p">Out</th>
                <th class="ej-ml-p">Balance</th>
                <th class="ej-ml-q">In</th>
                <th class="ej-ml-q">Out</th>
                <th class="ej-ml-q">Balance</th>
                @if ($purity['shown'])
                    <th class="ej-ml-r">Grams</th>
                    <th class="ej-ml-r">Balance</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @forelse ($ledger['rows'] as $row)
                @if ($bfPending && $row['kind'] !== 'opening')
                    {!! $bfRow() !!}
                    @php($bfPending = false)
                @endif
                @php($url = $link($row['link']))
                <tr>
                    <td class="ej-ml-date">{{ $row['date'] !== null ? date('d/m/Y', strtotime($row['date'])) : 'Opening' }}</td>
                    <td>@if ($url)<a href="{{ $url }}">{{ $row['type'] }}</a>@else{{ $row['type'] }}@endif</td>
                    <td>{{ $row['kind'] === 'opening' ? '' : $row['id'] }}</td>
                    <td>{{ $row['reference'] }}</td>
                    <td>{{ $row['party_name'] }}@if ($row['note'] !== '')<span class="ej-ml-note">{{ $row['note'] }}</span>@endif</td>
                    <td class="ej-ml-num ej-ml-p">{{ $grams($row['physical_in']) }}</td>
                    <td class="ej-ml-num ej-ml-p">{{ $grams($row['physical_out']) }}</td>
                    <td class="ej-ml-num ej-ml-p">{!! $signed($row['physical_balance']) !!}</td>
                    <td class="ej-ml-num ej-ml-q">{{ $grams($row['party_in']) }}</td>
                    <td class="ej-ml-num ej-ml-q">{{ $grams($row['party_out']) }}</td>
                    <td class="ej-ml-num ej-ml-q">{!! $signed($row['party_balance']) !!}</td>
                    @if ($purity['shown'])
                        <td class="ej-ml-num ej-ml-r">{{ round($row['purity'], $accuracy) != 0 ? $grams($row['purity']) : '' }}</td>
                        <td class="ej-ml-num ej-ml-r">{{ $grams($row['purity_balance']) }}</td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $columns }}" class="ej-ml-empty">No {{ $metal }} moved in this period.</td></tr>
            @endforelse

            @if ($bfPending)
                {!! $bfRow() !!}
            @endif
        </tbody>
        <tfoot>
            <tr class="ej-ml-total">
                <td colspan="5">Total</td>
                <td class="ej-ml-num">{{ $grams($ledger['totals']['physical_in']) }}</td>
                <td class="ej-ml-num">{{ $grams($ledger['totals']['physical_out']) }}</td>
                <td class="ej-ml-num">{!! $signed($ledger['closing']['physical']) !!}</td>
                <td class="ej-ml-num">{{ $grams($ledger['totals']['party_in']) }}</td>
                <td class="ej-ml-num">{{ $grams($ledger['totals']['party_out']) }}</td>
                <td class="ej-ml-num">{!! $signed($ledger['closing']['party']) !!}</td>
                @if ($purity['shown'])
                    <td class="ej-ml-num">{{ $grams($purity['total']) }}</td>
                    <td class="ej-ml-num">{{ $grams($purity['closing']) }}</td>
                @endif
            </tr>
        </tfoot>
    </table>

    <p class="ej-ml-foot">
        Pure grams of {{ $metal }}, up to {{ $day($ledger['to']) }}.
        <b>Physical</b>: {{ $metal }} that came into the company (purchases and sales returns, Fix or Unfix, metal received, the
        metal taken back on an exchange, a revaluation gain, a transfer in) or left it (sales and purchase returns, metal paid,
        exchanged out, a revaluation loss, a transfer out); the balance is in &minus; out over these rows. The stock's Metal Opening
        is not on this sheet.
        <b>Party</b>: the parties' {{ $metal }} account — In when a party gave metal or is owed it (Unfix purchases and sales
        returns, metal received, sell fixings and positions, the giving side of a P2P, credit openings), Out when it took metal or owes
        it. A Fix document is paid in money, so it moves the Physical pair only; a fixing or a position prices metal without moving it,
        so it moves the Party pair only. Party balance: positive, the company holds that much of the parties' {{ $metal }}; negative
        (red), the parties owe it to the company.
        @if ($purity['shown'])
            <b>Purity Difference</b>: a purchase comes into the stock at the item's standard purity, while the supplier is owed (Fix:
            was paid) the actual purity of the purchase; the grams between the two are a loss (+) when the metal was finer than the
            standard, a gain (&minus;) when it was not. A purchase return takes them back.
        @endif
        Party openings have no date and are always listed first; records dated before the From date are added up in "Balance brought
        forward" (the In / Out totals are of the rows listed). Each metal type (Settings &gt; Metal Types) has a sheet of its own: a
        record is on this sheet by the metal type of its items; a stand-alone fixing, a position and a party opening by the metal
        picked on its form.
    </p>
</div>
