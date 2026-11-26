{{--
  Account Center > Openings > Opening Balances (added after the port: App\Http\Controllers\Pages\OpeningbalancesController),
  the Classic twin of the Filament page App\Filament\Pages\Openings\OpeningBalances — same content, order, labels and
  empty states. $screen is that page object (figures, grids, post bars, permissions); every tab is on the page and
  switched in the browser, so what is typed on one tab stays while another is looked at.
  Look: public/css/ej-party-balances.css (tokens, direction chips) + ej-opening-balances.css (shared with the panel)
  + ej-opening-balances-classic.css (AdminLTE fit, dark = body.dark-mode).
--}}
@extends('layouts.app')

@use('App\Services\OpeningBalances', 'Register')
@use('App\Support\Legacy')
@use('App\Support\FormOnce')

@push('head')
  @foreach (['ej-party-balances.css', 'ej-opening-balances.css', 'ej-opening-balances-classic.css'] as $sheet)
  <link rel="stylesheet" href="{{ asset('css/'.$sheet) }}?v={{ @filemtime(public_path('css/'.$sheet)) }}">
  @endforeach
@endpush

@php
  $home = $svc->homeCurrency();
  $amt = $screen->amountAccuracy();
  $wt = $screen->weightAccuracy();
  $money = fn (float $v): string => $home.' '.number_format($v, $amt);
  $grams = fn (float $v): string => number_format($v, $wt).' g';
  $branches = $screen->branchOptions();
  $shareholders = $screen->shareholderOptions();
  $branchName = $branches[$screen->branch] ?? '';
  $gridTabs = ['accounts', 'customers', 'vendors', 'stock'];
  $t = $analysis['totals'];
  $a = $analysis;
  $summaryUrl = $reports[0]['url'] ?? null;
  $val = fn (array $inputs, $key, string $field): string => (string) ($inputs[$key][$field] ?? '');
  $postButton = fn (string $tab) => '<button type="button" class="btn btn-primary btn-sm ej-ob-postbtn" data-ob-post="'.$tab.'"'.($bars[$tab]['can'] ? '' : ' disabled').'><i class="fas fa-book-open mr-1" aria-hidden="true"></i>'.($tab === 'stock' ? 'Post opening stock' : 'Post opening balances').'</button>';
@endphp

@section('content')
  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid">
        <h1>Opening Balances</h1>
        <p class="text-muted mb-0 ej-obc-subtitle">Opening balances for accounts, customers, vendors and stock (metal openings), with an audit log</p>
      </div>
    </section>

    <section class="content">
      <div class="container-fluid">
      <form id="ob-form" method="post" action="{{ url('/openingbalances') }}" autocomplete="off" class="ej-ob ej-pb ej-obc" data-preview="{{ url('/openingbalances') }}">
        @csrf
        {!! FormOnce::field() !!}
        <input type="hidden" name="tab" id="ob-tab" value="{{ $tab }}">
        <input type="hidden" name="do" value="post">
        <input type="hidden" name="post" id="ob-post" value="">
        <input type="hidden" name="closing_password" id="ob-closing" value="">

        {{-- Settings --}}
        <section class="ej-ob-card ej-ob-settings" aria-label="Opening balance settings">
          <label class="ej-ob-field">Branch
            <select class="ej-ob-select" name="branch" id="ob-branch" @disabled(count($branches) < 2) aria-label="Branch">
              @foreach ($branches as $id => $name)
                <option value="{{ $id }}" @selected((int) $id === (int) $screen->branch)>{{ $name }}</option>
              @endforeach
            </select>
            @if (count($branches) < 2)<input type="hidden" name="branch" value="{{ $screen->branch }}">@endif
          </label>
          <label class="ej-ob-field">Opening date
            <input type="date" class="ej-ob-input ej-ob-input--date" name="date" id="ob-date" value="{{ $screen->date }}" aria-label="Opening date">
            <span class="ej-ob-small ej-ob-muted">Kept as an account's "As of" and a metal opening's date.</span>
          </label>
          <div class="ej-ob-balancing">
            <p class="ej-ob-eyebrow">Balancing shareholder</p>
            @if ($shareholders !== [])
              <select class="ej-ob-select" name="shareholder" id="ob-shareholder" aria-label="Balancing shareholder">
                @foreach ($shareholders as $id => $name)
                  <option value="{{ $id }}" @selected((int) $id === (int) $screen->shareholder)>{{ $name }}</option>
                @endforeach
              </select>
            @else
              <p class="ej-ob-danger">{{ $branchName }} has no shareholder (a party of a partner type).</p>
            @endif
            <p class="ej-ob-small ej-ob-muted">Every opening balance is balanced against this shareholder, in {{ $branchName }}. A shareholder's own opening goes to Opening Balance Equity.</p>
          </div>
        </section>

        {{-- Tab bar --}}
        <div class="ej-ob-bar">
          <div role="tablist" aria-label="Opening balance sections" class="ej-ob-tabs">
            @foreach ($tabs as $id => $label)
              <button type="button" role="tab" class="ej-ob-tab" id="ob-tab-{{ $id }}" aria-controls="ob-pane-{{ $id }}" aria-selected="{{ $tab === $id ? 'true' : 'false' }}" data-ob-tab="{{ $id }}">{{ $label }}</button>
            @endforeach
          </div>
          <div class="ej-ob-tools">
            <label class="ej-ob-search" id="ob-search-box" @if (! in_array($tab, $gridTabs, true)) hidden @endif><span class="ej-pb-sr">Search</span>
              <i class="fas fa-search ej-ob-ico" aria-hidden="true"></i>
              <input type="search" class="ej-ob-input" id="ob-search" placeholder="Search…" value="{{ $screen->search }}" title="Type to narrow the rows; Enter searches every row">
            </label>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="ob-refresh"><i class="fas fa-sync-alt mr-1" aria-hidden="true"></i>Refresh</button>
          </div>
        </div>

        <section class="ej-ob-card ej-ob-panel">

        {{-- ============================================================ Dashboard --}}
        <div role="tabpanel" id="ob-pane-dashboard" aria-labelledby="ob-tab-dashboard" data-ob-pane="dashboard" @if ($tab !== 'dashboard') hidden @endif>
          @php
            $largestBar = max(1, ...array_map(fn ($c) => max($c['debit'], $c['credit']), $a['categories'] ?: [['debit' => 0, 'credit' => 0]]));
          @endphp
          <div class="ej-ob-dash">
            <div class="ej-ob-dash-head">
              <div>
                <h2 class="ej-ob-h2">Opening balances at a glance</h2>
                <p class="ej-ob-muted">
                  @if ($t['documents'] > 0)
                    {{ $t['documents'] }} posted {{ $t['documents'] === 1 ? 'opening' : 'openings' }}@if ($t['first_date']), dated {{ date('d/m/Y', strtotime($t['first_date'])) }}@if ($t['last_date'] !== $t['first_date']) to {{ date('d/m/Y', strtotime($t['last_date'])) }}@endif @endif · amounts in {{ $home }} at today's rates (as the Trial Balance values them), {{ Legacy::branch() === 0 ? 'every branch' : $branchName }}
                  @else
                    Nothing has been posted yet. Enter the opening amounts in the Accounts, Customers, Vendors and Stock tabs.
                  @endif
                </p>
              </div>
              @if ($summaryUrl)
                <a class="btn btn-outline-secondary" href="{{ $summaryUrl }}"><i class="far fa-file-alt mr-1" aria-hidden="true"></i>Summary report</a>
              @else
                <button type="button" class="btn btn-outline-secondary" disabled title="Your role may not open the opening balance reports"><i class="far fa-file-alt mr-1" aria-hidden="true"></i>Summary report</button>
              @endif
            </div>

            @if ($t['documents'] > 0)
              @php $warn = ! $t['clean'] || $t['no_shareholder'] > 0; @endphp
              <div role="status" class="ej-ob-banner {{ $warn ? 'ej-ob-banner--warn' : 'ej-ob-banner--ok' }}">
                <i class="fas {{ $warn ? 'fa-exclamation-triangle' : 'fa-check-circle' }} ej-ob-ico" aria-hidden="true"></i>
                <div>
                  @if ($t['balanced'])
                    <p>The openings balance: debits of <strong>{{ $money($t['debit']) }}</strong> less credits of <strong>{{ $money($t['credit']) }}</strong> equal the <strong>{{ $money($t['shareholders']) }}</strong> credited to the shareholders{{ round($t['equity'], $amt) != 0 ? ' and the '.$money($t['equity']).' in Opening Balance Equity' : '' }}.</p>
                  @else
                    <p>Debits less credits ({{ $money($t['net']) }}) do not equal the shareholders' side ({{ $money($t['shareholders']) }}). Check the Posted openings.</p>
                  @endif
                  @if ($warn)
                    <ul>
                      @if ($t['from_less']['count'] > 0)
                        <li>{{ $t['from_less']['count'] }} {{ $t['from_less']['count'] === 1 ? 'opening names' : 'openings name' }} no shareholder: {{ $money(abs($t['from_less']['amount'])) }} goes to Opening Balance Equity in the Trial Balance. Edit {{ $t['from_less']['count'] === 1 ? 'it' : 'them' }} to name one.</li>
                      @endif
                      @if ($t['other_party']['count'] > 0)
                        <li>{{ $t['other_party']['count'] }} {{ $t['other_party']['count'] === 1 ? 'opening is' : 'openings are' }} balanced against a party that is not a shareholder ({{ $money(abs($t['other_party']['amount'])) }}).</li>
                      @endif
                      @if ($t['no_shareholder'] > 0)
                        <li>{{ $t['no_shareholder'] }} metal {{ $t['no_shareholder'] === 1 ? 'opening has' : 'openings have' }} no shareholder: {{ $t['no_shareholder'] === 1 ? 'its' : 'their' }} making is not in the Trial Balance.</li>
                      @endif
                    </ul>
                  @endif
                  @if (round($t['own_capital'], $amt) != 0)
                    <p class="ej-ob-small">Shareholders' own openings ({{ $money(abs($t['own_capital'])) }}) are balanced against Opening Balance Equity, as in the Trial Balance.</p>
                  @endif
                </div>
              </div>
            @endif

            <section aria-label="Opening balance totals" class="ej-ob-tiles">
              @foreach ([
                ['emerald', 'fa-money-bill-wave', 'Opening debits', $money($t['debit']), 'Bank, customers, stock making and other assets', 'posted'],
                ['rose', 'fa-university', 'Opening credits', $money($t['credit']), 'Vendors, loans, liabilities', 'posted'],
                ['blue', 'fa-balance-scale', 'Shareholders\' side', $money($t['shareholders']), $t['documents'] ? ($t['clean'] ? 'Matches debits less credits' : 'Openings without a shareholder: see above') : 'The other side of every opening', 'posted'],
                ['violet', 'fa-users', 'Customers owed us', $money($t['receivable']), $t['customers'].' '.($t['customers'] === 1 ? 'party' : 'parties').' with a debit opening', 'customers'],
                ['amber', 'fa-truck', 'We owed vendors', $money($t['payable']), $t['vendors'].' '.($t['vendors'] === 1 ? 'party' : 'parties').' with a credit opening', 'vendors'],
                ['slate', 'fa-cube', 'Opening stock', $money($t['stock_making']), (int) $t['stock_pieces'].' pcs in '.$t['metal_openings'].' metal '.($t['metal_openings'] === 1 ? 'opening' : 'openings').' · making', 'stock'],
              ] as [$tone, $icon, $label, $value, $hint, $go])
                <button type="button" class="ej-ob-tile {{ $label === 'Shareholders\' side' && $t['documents'] && ! $t['clean'] ? 'ej-ob-tile--alert' : '' }}" data-ob-go="{{ $go }}" title="Open {{ $screen::TABS[$go] }}">
                  <span class="ej-ob-tile-top"><span class="ej-ob-tone ej-ob-tone--{{ $tone }}"><i class="fas {{ $icon }}" aria-hidden="true"></i></span><span class="ej-ob-tile-label">{{ $label }}</span></span>
                  <span class="ej-ob-tile-value">{{ $value }}</span>
                  <span class="ej-ob-tile-hint">{{ $hint }}</span>
                </button>
              @endforeach
            </section>

            @if ($a['stock_metals'] !== [] || $a['party_metals'] !== [])
              <section aria-label="Opening grams per metal" class="ej-ob-metals" role="list">
                @foreach (array_unique(array_merge(array_keys($a['stock_metals']), array_keys($a['party_metals']))) as $metal)
                  @php $s = $a['stock_metals'][$metal] ?? null; $pm = $a['party_metals'][$metal] ?? null; @endphp
                  <div class="ej-ob-metal" role="listitem">
                    <p class="ej-ob-eyebrow">{{ $s['name'] ?? $pm['name'] }}</p>
                    @if ($s)
                      <p class="ej-ob-metal-fig">{{ $grams($s['gweight']) }} <span class="ej-ob-small ej-ob-muted">gross in stock</span></p>
                      <p class="ej-ob-metal-row"><span class="ej-ob-muted">Pure</span><span class="ej-ob-num">{{ $grams($s['pweight']) }}</span></p>
                      <p class="ej-ob-metal-row"><span class="ej-ob-muted">Pieces · making</span><span class="ej-ob-num">{{ (int) $s['quantity'] }} · {{ $money($s['making']) }}</span></p>
                    @endif
                    @if ($pm)
                      @if ($pm['receive'] != 0)<p class="ej-ob-metal-row"><span class="ej-ob-muted">Parties owe us</span><span class="ej-ob-num ej-pb-amt--receive"><span class="ej-pb-num">{{ $grams($pm['receive']) }}</span></span></p>@endif
                      @if ($pm['pay'] != 0)<p class="ej-ob-metal-row"><span class="ej-ob-muted">We owe parties</span><span class="ej-ob-num ej-pb-amt--pay"><span class="ej-pb-num">{{ $grams($pm['pay']) }}</span></span></p>@endif
                    @endif
                  </div>
                @endforeach
              </section>
            @endif

            <div class="ej-ob-grid2">
              <section class="ej-ob-box" aria-label="Openings by kind of balance">
                <h3 class="ej-ob-h3">By kind of balance</h3>
                <p class="ej-ob-small ej-ob-muted">Debits in green, credits in red; the bars compare the kinds with each other. Stock is the making of the metal openings (their grams are above, per metal).</p>
                <div class="ej-ob-kinds">
                  @forelse ($a['categories'] as $c)
                    <div>
                      <div class="ej-ob-kind-row"><span class="ej-ob-name">{{ $c['label'] }}</span>
                        <span class="ej-ob-num ej-ob-muted">@if ($c['debit'])Dr {{ $money($c['debit']) }}@endif @if ($c['debit'] && $c['credit']) · @endif @if ($c['credit'])Cr {{ $money($c['credit']) }}@endif</span></div>
                      <div class="ej-ob-bars" aria-hidden="true">
                        @if ($c['debit'] > 0)<span class="ej-ob-bar-dr" style="width: {{ max(1.5, $c['debit'] / $largestBar * 100) }}%"></span>@endif
                        @if ($c['credit'] > 0)<span class="ej-ob-bar-cr" style="width: {{ max(1.5, $c['credit'] / $largestBar * 100) }}%"></span>@endif
                      </div>
                    </div>
                  @empty
                    <p class="ej-ob-empty">No openings posted yet.</p>
                  @endforelse
                </div>
              </section>
              <section class="ej-ob-box" aria-label="Largest opening balances">
                <h3 class="ej-ob-h3">Largest opening balances</h3>
                <p class="ej-ob-small ej-ob-muted">Accounts, customers and vendors, largest first. Check these against the old system.</p>
                <table class="ej-ob-list"><tbody>
                  @forelse ($a['largest'] as $row)
                    <tr><td><span class="ej-ob-name">{{ $row['name'] }}</span><span class="ej-ob-sub ej-ob-small ej-ob-muted" style="display:block">{{ $row['kind'] }}</span></td>
                      <td>{!! $screen->chip($row['net'], $amt, $home) !!}</td></tr>
                  @empty
                    <tr><td class="ej-ob-muted" style="text-align:center;padding:24px 0">No account, customer or vendor openings yet.</td></tr>
                  @endforelse
                </tbody></table>
              </section>
            </div>

            <div class="ej-ob-grid3">
              <section class="ej-ob-box" aria-label="Openings by branch"><h3 class="ej-ob-h3">By branch</h3>
                <table class="ej-ob-list"><tbody>
                  @forelse ($a['branches'] as $row)
                    <tr><td>{{ $row['name'] }}<span class="ej-ob-small ej-ob-muted" style="display:block">{{ $row['documents'] }} {{ $row['documents'] === 1 ? 'opening' : 'openings' }}</span></td><td>{{ $money($row['amount']) }}</td></tr>
                  @empty
                    <tr><td class="ej-ob-muted">—</td></tr>
                  @endforelse
                </tbody></table>
              </section>
              <section class="ej-ob-box" aria-label="Openings by currency"><h3 class="ej-ob-h3">By currency entered</h3>
                <table class="ej-ob-list"><tbody>
                  @forelse ($a['currencies'] as $row)
                    <tr><td>{{ $row['currency'] }}<span class="ej-ob-small ej-ob-muted" style="display:block">{{ $row['documents'] }} {{ $row['documents'] === 1 ? 'opening' : 'openings' }}</span></td><td>{{ $money($row['amount']) }}</td></tr>
                  @empty
                    <tr><td class="ej-ob-muted">—</td></tr>
                  @endforelse
                </tbody></table>
                <p class="ej-ob-small ej-ob-muted" style="margin-top:8px">{{ $home }} value of the openings entered in each currency (a metal opening: its making).</p>
              </section>
              <section class="ej-ob-box" aria-label="Recent changes">
                <div class="ej-ob-box-head"><h3 class="ej-ob-h3">Recent changes</h3><button type="button" class="ej-ob-ghost" data-ob-go="audit">Audit log</button></div>
                <ul class="ej-ob-recent">
                  @forelse ($a['recent'] as $row)
                    <li><span class="ej-ob-name">{{ $row['reference'] }}</span> <span class="ej-ob-muted">{{ $row['action'] }}</span>@if ($row['amount'] !== null)<span class="ej-ob-num"> · {{ $row['unit'] }} {{ number_format($row['amount'], $amt) }}</span>@endif
                      <span class="ej-ob-small ej-ob-muted" style="display:block">{{ $row['name'] }} · {{ $row['user'] ?: '—' }} · {{ date('d/m/Y H:i', strtotime($row['at'])) }}</span></li>
                  @empty
                    <li class="ej-ob-muted" style="text-align:center;padding:16px 0">No changes recorded yet.</li>
                  @endforelse
                </ul>
              </section>
            </div>

            @if ($a['shareholders'] !== [])
              <section class="ej-ob-box" aria-label="The shareholders' side">
                <h3 class="ej-ob-h3">The shareholders' side</h3>
                <p class="ej-ob-small ej-ob-muted">What the openings credit (or debit) to each shareholder named in their From.</p>
                <table class="ej-ob-list"><tbody>
                  @foreach ($a['shareholders'] as $row)
                    <tr><td><span class="ej-ob-name">{{ $row['name'] }}</span><span class="ej-ob-small ej-ob-muted" style="display:block">{{ $row['branch_name'] }} · {{ $row['openings'] }} {{ $row['openings'] === 1 ? 'opening' : 'openings' }}</span></td>
                      <td>{!! $screen->chip(-$row['net'], $amt, $home) !!}</td></tr>
                  @endforeach
                </tbody></table>
              </section>
            @endif

            <section aria-label="Opening balance reports" class="ej-ob-box">
              <div class="ej-ob-box-head">
                <div><h3 class="ej-ob-h3">Reports</h3><p class="ej-ob-small ej-ob-muted">Each opens with dates, search, totals, print and export. Each card opens its report.</p></div>
                <button type="button" class="ej-ob-ghost" data-ob-go="posted">Posted openings</button>
              </div>
              <div class="ej-ob-reports">
                @foreach ($reports as $r)
                  @if ($r['url'])
                    <a class="ej-ob-report" href="{{ $r['url'] }}"><span class="ej-ob-tone ej-ob-tone--blue"><i class="far fa-file-alt" aria-hidden="true"></i></span><span><span class="ej-ob-report-title">{{ $r['title'] }}</span><span class="ej-ob-small ej-ob-muted">{{ $r['description'] }}</span></span></a>
                  @else
                    <div class="ej-ob-report" aria-disabled="true" title="Your role may not open this report"><span class="ej-ob-tone ej-ob-tone--slate"><i class="far fa-file-alt" aria-hidden="true"></i></span><span><span class="ej-ob-report-title">{{ $r['title'] }}</span><span class="ej-ob-small ej-ob-muted">{{ $r['description'] }}</span></span></div>
                  @endif
                @endforeach
              </div>
            </section>
          </div>
        </div>

        {{-- ============================================================ Accounts --}}
        <div role="tabpanel" id="ob-pane-accounts" aria-labelledby="ob-tab-accounts" data-ob-pane="accounts" @if ($tab !== 'accounts') hidden @endif>
          @if (! $screen::canAccounts())
            <p class="ej-ob-empty">Account openings need the Account Openings page in your role.</p>
          @else
            <div class="ej-ob-post ej-ob-post--top"><div class="ej-ob-post-text" data-ob-bar="accounts">{!! $bars['accounts']['html'] !!}</div>{!! $postButton('accounts') !!}</div>
            <div class="ej-ob-scroll"><table class="ej-ob-table ej-ob-table--grid">
              <thead><tr><th>Account</th><th>Type</th><th>Currency</th><th class="ej-ob-right">Current opening</th><th class="ej-ob-right">Opening debit</th><th class="ej-ob-right">Opening credit</th></tr></thead>
              <tbody>
                @forelse ($accountRows as $row)
                  <tr data-ob-row data-search="{{ mb_strtolower($row['name'].' '.$row['code'].' '.$row['type'].' '.$row['currency']) }}">
                    <td><span class="ej-ob-name">{{ $row['name'] }}</span>@if ($row['code'] !== '')<span class="ej-ob-sub ej-ob-mono">{{ $row['code'] }}</span>@endif</td>
                    <td>{{ $row['type'] }}</td>
                    <td>{{ $row['currency'] }}</td>
                    <td class="ej-ob-right">{!! $screen->chip($row['current'], $amt, $row['currency']) !!}</td>
                    <td class="ej-ob-right"><input class="ej-ob-input ej-ob-input--amount" inputmode="decimal" placeholder="0.00" aria-label="Opening debit for {{ $row['name'] }}" name="accountInputs[{{ $row['key'] }}][debit]" value="{{ $val($screen->accountInputs, $row['key'], 'debit') }}" @disabled(! $screen::canPostAccounts())></td>
                    <td class="ej-ob-right"><input class="ej-ob-input ej-ob-input--amount" inputmode="decimal" placeholder="0.00" aria-label="Opening credit for {{ $row['name'] }}" name="accountInputs[{{ $row['key'] }}][credit]" value="{{ $val($screen->accountInputs, $row['key'], 'credit') }}" @disabled(! $screen::canPostAccounts())></td>
                  </tr>
                @empty
                  <tr><td colspan="6" class="ej-ob-empty">No accounts match.</td></tr>
                @endforelse
                <tr class="ej-obc-nomatch" hidden><td colspan="6" class="ej-ob-empty">No accounts match.</td></tr>
              </tbody>
            </table></div>
            <p class="ej-ob-note">Balance-sheet accounts only (Bank, assets, liabilities, loans) and any account that already has an opening: customer and vendor balances are entered by party, and stock by item. Assets and bank balances are normally debits; liabilities and loans are credits. A shareholder row is the partner's own opening, kept on the party. Each amount replaces the opening saved on the account, "As of" the Opening date, from the balancing shareholder — what Edit Account Opening saves.</p>
            <div class="ej-ob-post ej-ob-post--bottom"><div class="ej-ob-post-text" data-ob-bar="accounts">{!! $bars['accounts']['html'] !!}</div>{!! $postButton('accounts') !!}</div>
          @endif
        </div>

        {{-- ============================================================ Customers / Vendors --}}
        @foreach (['customers', 'vendors'] as $ptab)
          @php $customers = $ptab === 'customers'; @endphp
          <div role="tabpanel" id="ob-pane-{{ $ptab }}" aria-labelledby="ob-tab-{{ $ptab }}" data-ob-pane="{{ $ptab }}" @if ($tab !== $ptab) hidden @endif>
            @if (! $screen::canParties())
              <p class="ej-ob-empty">Party openings need the Party Openings page in your role.</p>
            @else
              @php $metalOptions = $screen->metalOptions(); @endphp
              <div class="ej-ob-post ej-ob-post--top"><div class="ej-ob-post-text" data-ob-bar="{{ $ptab }}">{!! $bars[$ptab]['html'] !!}</div>{!! $postButton($ptab) !!}</div>
              <div class="ej-ob-scroll"><table class="ej-ob-table ej-ob-table--grid">
                <thead><tr>
                  <th>{{ $customers ? 'Customer' : 'Vendor' }}</th><th>Branch</th><th>Currency</th><th class="ej-ob-right">Current opening</th>
                  <th class="ej-ob-right">{{ $customers ? 'Opening amount they owe you' : 'Opening amount you owe them' }}</th>
                  <th class="ej-ob-right">{{ $customers ? 'Metal they owe you' : 'Metal you owe them' }}</th>
                </tr></thead>
                <tbody>
                  @forelse ($parties['rows'] as $row)
                    @php $in = $screen->partyInputs[$ptab][$row['id']] ?? []; @endphp
                    <tr data-ob-row data-search="{{ mb_strtolower($row['name'].' '.$row['contact']) }}">
                      <td><span class="ej-ob-name">{{ $row['name'] }}</span><span class="ej-ob-sub">{{ $row['type'] }} · {{ $row['contact'] }}</span></td>
                      <td>{{ $branchName }}</td>
                      <td>{{ $row['currency'] }}</td>
                      <td class="ej-ob-right">
                        @if (round($row['money'], $amt) != 0 || round($row['grams'], $wt) == 0){!! $screen->chip($row['money'], $amt, $row['currency']) !!}@endif
                        @if (round($row['grams'], $wt) != 0)<div>{!! $screen->chip($row['grams'], $wt, 'g', $row['metal_name']) !!}</div>@endif
                      </td>
                      <td class="ej-ob-right"><input class="ej-ob-input ej-ob-input--amount" inputmode="decimal" placeholder="0.00" aria-label="Opening amount for {{ $row['name'] }}" name="partyInputs[{{ $ptab }}][{{ $row['id'] }}][money]" value="{{ $in['money'] ?? '' }}" @disabled(! $screen::canPostParties())></td>
                      <td class="ej-ob-right"><span class="ej-ob-pair">
                        <input class="ej-ob-input ej-ob-input--grams" inputmode="decimal" placeholder="0.000 g" aria-label="Metal opening in grams for {{ $row['name'] }}" name="partyInputs[{{ $ptab }}][{{ $row['id'] }}][metal]" id="ob-g-{{ $ptab }}-{{ $row['id'] }}" value="{{ $in['metal'] ?? '' }}" @disabled(! $screen::canPostParties())>
                        <select class="ej-ob-select ej-ob-select--metal" aria-label="Metal for {{ $row['name'] }}" name="partyInputs[{{ $ptab }}][{{ $row['id'] }}][metal_type]" data-ob-metal-for="ob-g-{{ $ptab }}-{{ $row['id'] }}" @disabled(! $screen::canPostParties())>
                          @foreach ($metalOptions as $id => $name)
                            <option value="{{ $id }}" @selected((string) $id === (string) ($in['metal_type'] ?? ''))>{{ $name }}</option>
                          @endforeach
                        </select>
                      </span></td>
                    </tr>
                  @empty
                    <tr><td colspan="6" class="ej-ob-empty">No {{ $customers ? 'customers' : 'vendors' }} match.</td></tr>
                  @endforelse
                  <tr class="ej-obc-nomatch" hidden><td colspan="6" class="ej-ob-empty">No {{ $customers ? 'customers' : 'vendors' }} match.</td></tr>
                </tbody>
              </table></div>
              <p class="ej-ob-note">
                @if ($parties['total'] > count($parties['rows']))<strong>Showing {{ count($parties['rows']) }} of {{ $parties['total'] }} parties — search to find the others.</strong> @endif
                {{ $customers
                    ? 'Debits the party and credits the balancing shareholder. Enter a negative amount for a party who has a credit with you.'
                    : 'Credits the party and debits the balancing shareholder. Enter a negative amount for a party who owes you.' }}
                Amounts are in the party's own currency; the metal is in grams of ONE metal per party (its metal opening). Each figure replaces the party's opening (a field left empty keeps it) — what Edit Party Opening saves.
                The app has no customer / vendor flag (a jeweller buys from and sells to the same party), so every party is on both tabs.
              </p>
              <div class="ej-ob-post ej-ob-post--bottom"><div class="ej-ob-post-text" data-ob-bar="{{ $ptab }}">{!! $bars[$ptab]['html'] !!}</div>{!! $postButton($ptab) !!}</div>
            @endif
          </div>
        @endforeach

        {{-- ============================================================ Stock --}}
        <div role="tabpanel" id="ob-pane-stock" aria-labelledby="ob-tab-stock" data-ob-pane="stock" @if ($tab !== 'stock') hidden @endif>
          @if (! $screen::canStock())
            <p class="ej-ob-empty">Opening stock is a metal opening (Open Metal), so it needs the right to enter Open Metal. Ask an administrator, or use Openings &gt; View Openings.</p>
          @else
            @php $typedBy = collect($typedStock['lines'])->keyBy('item_id'); @endphp
            @if ($stockPosted)
              <p class="ej-ob-alert ej-obc-posted" role="status">Opening stock posted as <strong>{{ $stockPosted['reference'] }}</strong>.@if ($stockPosted['print']) <a class="ej-ob-link" href="{{ $stockPosted['print'] }}"><i class="fas fa-print mr-1" aria-hidden="true"></i>Print tags</a>@endif</p>
            @endif
            {{-- Fix / Unfix, Hedge and the Rate (Ounce) of the opening stock, as on Open Metal (App\Support\OpeningPricing) --}}
            @php $fix = (int) $screen->stockType === \App\Support\OpeningPricing::FIX; @endphp
            <section class="ej-ob-card ej-ob-settings ej-obc-pricing" aria-label="Opening stock pricing">
              <label class="ej-ob-field">Type
                <select class="ej-ob-select" name="stockType" id="ob-stock-type" aria-label="Fix or Unfix">
                  @foreach (\App\Support\OpeningPricing::TYPES as $value => $label)
                    <option value="{{ $value }}" @selected((int) $value === (int) $screen->stockType)>{{ $label }}</option>
                  @endforeach
                </select>
                <span class="ej-ob-small ej-ob-muted" id="ob-stock-type-hint" data-fix="Fix: priced at the rate, the shareholder is owed money, no grams." data-unfix="Unfix: the shareholder is owed the grams and the making.">{{ $fix ? 'Fix: priced at the rate, the shareholder is owed money, no grams.' : 'Unfix: the shareholder is owed the grams and the making.' }}</span>
              </label>
              <label class="ej-ob-field" id="ob-stock-hedge-field" @if ($fix) hidden @endif>Hedge
                <select class="ej-ob-select" name="stockHedge" id="ob-stock-hedge" aria-label="Hedge">
                  @foreach (\App\Support\OpeningPricing::HEDGES as $value => $label)
                    <option value="{{ $value }}" @selected((int) $value === (int) $screen->stockHedge)>{{ $label }}</option>
                  @endforeach
                </select>
                <span class="ej-ob-small ej-ob-muted">Hedge: one fixing per metal fixes the grams into money.</span>
              </label>
              <div class="ej-obc-priced" id="ob-stock-priced" @if (! $screen->stockPriced()) hidden @endif>
                <label class="ej-ob-field">Rate (Ounce) $
                  <input class="ej-ob-input ej-ob-input--small" inputmode="decimal" name="stockRate" id="ob-stock-rate" value="{{ $screen->stockRate }}" aria-label="Rate (Ounce)">
                  <span class="ej-ob-small ej-ob-muted">Rate (g) AED <span id="ob-stock-rate-g">{{ $gramRate }}</span></span>
                </label>
                <label class="ej-ob-field">Karat Rates
                  <span><input type="hidden" name="stockKarat" value="0"><input type="checkbox" name="stockKarat" value="1" id="ob-stock-karat" @checked($screen->stockKarat) aria-label="Karat Rates">
                    <span id="ob-stock-karat-text" data-on="Gold lines at the Karat Rates" data-off="Manual: Gold lines from the Rate (Ounce)">{{ $screen->stockKarat ? 'Gold lines at the Karat Rates' : 'Manual: Gold lines from the Rate (Ounce)' }}</span></span>
                  <span class="ej-ob-small ej-ob-muted">Other metals at their Metal Types rate.</span>
                </label>
              </div>
            </section>
            <div class="ej-ob-post ej-ob-post--top"><div class="ej-ob-post-text" data-ob-bar="stock">{!! $bars['stock']['html'] !!}</div>{!! $postButton('stock') !!}</div>
            <div class="ej-ob-scroll"><table class="ej-ob-table" style="min-width: 1040px">
              <thead><tr>
                <th>Item</th><th class="ej-ob-right">In stock now</th><th class="ej-ob-right">Purity</th>
                <th class="ej-ob-right">Pieces (g each) / Qty</th><th class="ej-ob-right">Gross g</th><th class="ej-ob-right">Pure g</th>
                <th class="ej-ob-right">Making / g</th><th class="ej-ob-right">Total making</th>
              </tr></thead>
              <tbody>
                @forelse ($stockGroups as $metal => $group)
                  @php $gm = $typedStock['metals'][$metal] ?? null; @endphp
                  <tr class="ej-ob-group" data-ob-group><td colspan="8">{{ $group['name'] }} <span class="ej-ob-muted" style="font-weight:400">· {{ count($group['items']) }} {{ count($group['items']) === 1 ? 'item' : 'items' }}</span>
                    <span class="ej-pb-chip ej-pb-chip--receive" data-ob-chip="{{ $metal }}" @if (! $gm) hidden @endif>{{ $gm ? $grams($gm['gweight']).' · pure '.$grams($gm['pweight']) : '' }}</span></td></tr>
                  @foreach ($group['items'] as $item)
                    @php $line = $typedBy[$item['id']] ?? null; $in = $screen->stockInputs[$item['id']] ?? []; $n = 'stockInputs['.$item['id'].']'; @endphp
                    <tr data-ob-row data-search="{{ mb_strtolower($item['code'].' '.$item['description']) }}">
                      <td><span class="ej-ob-name">{{ $item['code'] }}</span><span class="ej-ob-sub">{{ $item['description'] }} · {{ $item['barcoded'] ? 'Barcoded pieces' : 'Non-barcode weight' }}</span></td>
                      <td class="ej-ob-right ej-ob-num ej-ob-muted">{{ $item['barcoded'] ? (int) $item['stock_qty'].' pcs · ' : '' }}{{ $grams($item['stock_g']) }}</td>
                      <td class="ej-ob-right"><input class="ej-ob-input ej-ob-input--small" inputmode="decimal" placeholder="{{ rtrim(rtrim(number_format($item['purity'], 4, '.', ''), '0'), '.') }}" aria-label="Purity of {{ $item['code'] }}" name="{{ $n }}[purity]" value="{{ $in['purity'] ?? '' }}"></td>
                      @if ($item['barcoded'])
                        <td class="ej-ob-right"><input class="ej-ob-input ej-ob-input--weights" placeholder="e.g. 5.2, 6.1" aria-label="Gross weight of each piece of {{ $item['code'] }}" name="{{ $n }}[weights]" value="{{ $in['weights'] ?? '' }}"></td>
                        <td class="ej-ob-right ej-ob-num" data-ob-cell="gweight-{{ $item['id'] }}">{{ $line ? $grams($line['gweight']) : '—' }}</td>
                      @else
                        <td class="ej-ob-right"><input class="ej-ob-input ej-ob-input--small" inputmode="numeric" placeholder="0" aria-label="Quantity of {{ $item['code'] }}" name="{{ $n }}[qty]" value="{{ $in['qty'] ?? '' }}"></td>
                        <td class="ej-ob-right"><input class="ej-ob-input ej-ob-input--grams" inputmode="decimal" placeholder="0.000" aria-label="Gross weight of {{ $item['code'] }}" name="{{ $n }}[gweight]" value="{{ $in['gweight'] ?? '' }}"></td>
                      @endif
                      <td class="ej-ob-right ej-ob-num" data-ob-cell="pweight-{{ $item['id'] }}">{{ $line ? $grams($line['pweight']) : '—' }}</td>
                      <td class="ej-ob-right"><input class="ej-ob-input ej-ob-input--small" inputmode="decimal" placeholder="0.00" aria-label="Making per gram of {{ $item['code'] }}" name="{{ $n }}[making]" value="{{ $in['making'] ?? '' }}"></td>
                      <td class="ej-ob-right ej-ob-num" data-ob-cell="making-{{ $item['id'] }}">{{ $line ? $money($line['totalmaking']) : '—' }}</td>
                    </tr>
                  @endforeach
                @empty
                  <tr><td colspan="8" class="ej-ob-empty">No items of the metals {{ $branchName }} trades{{ $screen->search !== '' ? ' match' : '' }}.</td></tr>
                @endforelse
                <tr class="ej-obc-nomatch" hidden><td colspan="8" class="ej-ob-empty">No items of the metals {{ $branchName }} trades match.</td></tr>
              </tbody>
            </table></div>
            <p class="ej-ob-note">Opening stock is a metal opening, grouped by metal: for a barcoded item type the gross weight of each piece (one barcode per piece); for a non-barcode item its gross weight (and quantity). Pure weight = gross × purity; total making = making per gram × gross. Posting saves ONE metal opening in {{ $branchName }} dated the Opening date, from the balancing shareholder, through Open Metal (its checks, the closing date and the branch's metals). Grams of different metals are never added up.</p>
            <div class="ej-ob-post ej-ob-post--bottom"><div class="ej-ob-post-text" data-ob-bar="stock">{!! $bars['stock']['html'] !!}</div>{!! $postButton('stock') !!}</div>
          @endif
        </div>

        {{-- ============================================================ Posted openings --}}
        <div role="tabpanel" id="ob-pane-posted" aria-labelledby="ob-tab-posted" data-ob-pane="posted" @if ($tab !== 'posted') hidden @endif>
          @if (Legacy::branch() === 0 && count($branches) > 1)
            <div class="ej-ob-filter"><label class="ej-ob-field">Branch
              <select class="ej-ob-select" id="ob-posted-branch" aria-label="Branch filter">
                <option value="">All branches</option>
                @foreach ($branches as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
              </select></label></div>
          @endif
          <div class="ej-ob-scroll"><table class="ej-ob-table" style="min-width: 960px" id="ob-posted">
            <thead><tr><th><span class="ej-pb-sr">Lines</span></th><th>Date</th><th>Reference</th><th>Description</th><th>Branch</th><th>Currency</th><th class="ej-ob-right">Amount ({{ $home }})</th><th class="ej-ob-right">Actions</th></tr></thead>
            <tbody>
              @forelse ($entries as $i => $e)
                @php $act = $posted[$e['reference']]; @endphp
                <tr data-ob-posted data-branch="{{ $e['branch'] }}">
                  <td style="width:1%"><button type="button" class="ej-ob-iconbtn" aria-expanded="false" aria-controls="ob-lines-{{ $i }}" aria-label="Show lines of {{ $e['reference'] }}" data-ob-toggle="ob-lines-{{ $i }}" data-ref="{{ $e['reference'] }}"><i class="fas fa-chevron-right" aria-hidden="true"></i></button></td>
                  <td class="ej-ob-num">{{ $e['date'] ? date('d/m/Y', strtotime($e['date'])) : '—' }}</td>
                  <td class="ej-ob-mono" style="font-weight:600;white-space:nowrap">{{ $e['reference'] }}</td>
                  <td>{{ $e['description'] }}
                    <span class="ej-ob-sub">{{ $e['type_label'] }}@if ($e['from_name'] !== '') · from {{ $e['from_name'] }}@elseif ($e['kind'] !== 'metal') · against Opening Balance Equity @endif
                      @if (in_array($e['balanced_by'], ['equity', 'none', 'party'], true) && ! $e['partner'])<span class="ej-ob-badge ej-ob-badge--warn">{{ $e['balanced_by'] === 'none' ? 'no shareholder' : ($e['balanced_by'] === 'party' ? 'From is not a shareholder' : 'no shareholder') }}</span>@endif
                      @if ($e['locked'])<span class="ej-ob-badge">locked</span>@endif</span></td>
                  <td>{{ $e['branch_name'] }}</td>
                  <td>{{ $e['currency_abb'] }}</td>
                  <td class="ej-ob-right">
                    @if ($e['base'] != 0){!! $screen->chip($e['base'], $amt, $home) !!}@elseif ($e['metal'] === null && $e['metals'] === [])<span class="ej-ob-none">—</span>@endif
                    @if ($e['metal'] !== null)<div>{!! $screen->chip($e['metal']['grams'], $wt, 'g', $e['metal']['name']) !!}</div>@endif
                    @if ($e['kind'] === 'metal' && $e['base'] == 0)<span class="ej-ob-small ej-ob-muted">{{ $money($e['amount']) }} making</span>@endif
                  </td>
                  <td class="ej-ob-right"><span class="ej-ob-actions">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-ob-view="{{ $e['reference'] }}"><i class="far fa-eye mr-1" aria-hidden="true"></i>View</button>
                    @if ($e['kind'] === 'party')
                      @if ($screen::canPostParties())
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-ob-edit-party="{{ $e['id'] }}"><i class="fas fa-edit mr-1" aria-hidden="true"></i>Edit</button>
                      @endif
                    @elseif ($e['kind'] === 'account')
                      @if ($screen::canPostAccounts())
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-ob-edit-account="{{ $e['id'] }}"><i class="fas fa-edit mr-1" aria-hidden="true"></i>Edit</button>
                      @endif
                    @elseif ($act['edit'])
                      <a class="btn btn-outline-secondary btn-sm" href="{{ $act['edit'] }}"><i class="fas fa-edit mr-1" aria-hidden="true"></i>Edit</a>
                    @else
                      <span class="d-inline-block" tabindex="0" title="{{ $act['editTip'] }}"><button type="button" class="btn btn-outline-secondary btn-sm" disabled style="pointer-events:none"><i class="fas fa-edit mr-1" aria-hidden="true"></i>Edit</button></span>
                    @endif
                    @if ($act['remove'])
                      <button type="button" class="btn btn-outline-danger btn-sm" data-ob-delete="{{ $e['reference'] }}" data-kind="{{ $e['kind'] }}" data-password="{{ $act['password'] ?? '' }}"><i class="fas fa-trash-alt mr-1" aria-hidden="true"></i>Delete</button>
                    @endif
                  </span></td>
                </tr>
                <tr class="ej-ob-detail" id="ob-lines-{{ $i }}" data-ob-detail hidden><td colspan="8">
                  @include('filament.pages.openings.opening-balance-lines', ['entry' => $e, 'home' => $home, 'amt' => $amt, 'wt' => $wt])
                </td></tr>
              @empty
                <tr><td colspan="8" class="ej-ob-empty">No opening balances have been posted yet.</td></tr>
              @endforelse
              <tr class="ej-obc-nomatch" hidden><td colspan="8" class="ej-ob-empty">No opening balances have been posted in this branch.</td></tr>
            </tbody>
          </table></div>
          <p class="ej-ob-note">View shows an opening in full. Edit opens the existing Edit Party Opening / Edit Account Opening window, or a metal opening's edit page (closed while it is locked or its pieces were sold). Delete sets a party or account opening to zero, or deletes a metal opening with its pieces; a reason is required. Every change is recorded in the audit log.</p>
        </div>

        {{-- ============================================================ Audit log --}}
        <div role="tabpanel" id="ob-pane-audit" aria-labelledby="ob-tab-audit" data-ob-pane="audit" @if ($tab !== 'audit') hidden @endif>
          <div class="ej-ob-scroll"><table class="ej-ob-table" style="min-width: 820px">
            <thead><tr><th>When</th><th>User</th><th>Area</th><th>Action</th><th>Reference</th><th class="ej-ob-right">Amount</th></tr></thead>
            <tbody>
              @forelse ($audit as $row)
                <tr>
                  <td class="ej-ob-num">{{ date('d/m/Y H:i', strtotime($row['at'])) }}</td>
                  <td>{{ $row['user'] ?: '—' }}</td>
                  <td>{{ $row['area'] }}</td>
                  <td>{{ $row['action'] }}<span class="ej-ob-sub" title="{{ $row['summary'] }}">{{ \Illuminate\Support\Str::limit($row['summary'], 90) }}</span></td>
                  <td><span class="ej-ob-mono">{{ $row['reference'] }}</span><span class="ej-ob-sub">{{ $row['name'] }}</span></td>
                  <td class="ej-ob-right ej-ob-num">@if ($row['amount'] !== null){{ $row['unit'] }} {{ number_format($row['amount'], $amt) }}@else — @endif
                    @if ($row['grams'] !== null)<span class="ej-ob-sub">pure {{ $grams($row['grams']) }}</span>@endif</td>
                </tr>
              @empty
                <tr><td colspan="6" class="ej-ob-empty">Nothing recorded yet. Every opening balance posted, changed or deleted is listed here with the user and time.</td></tr>
              @endforelse
            </tbody>
          </table></div>
        </div>

        </section>
      </form>
      </div>
    </section>
  </div>

  {{-- Post: one confirmation, as the panel's post action --}}
  <div class="modal fade" id="ob-confirm" tabindex="-1" role="dialog" aria-labelledby="ob-confirm-title" aria-hidden="true">
    <div class="modal-dialog" role="document">
      <div class="modal-content ej-obc-modal">
        <div class="modal-header">
          <h4 class="modal-title" id="ob-confirm-title"><i class="fas fa-book-open mr-2" aria-hidden="true"></i><span></span></h4>
          <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
        </div>
        <div class="modal-body">
          <p id="ob-confirm-text" class="mb-0"></p>
          @if ($closingPassword)
            <div class="form-group mt-3 mb-0" id="ob-confirm-password">
              <label for="ob-confirm-closing">Closing-date password</label>
              <input type="password" class="form-control" id="ob-confirm-closing" autocomplete="off">
              <small class="form-text text-muted">Only needed for a date in a closed period.</small>
            </div>
          @endif
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cancel</button>
          <button type="button" class="btn btn-primary" id="ob-confirm-go">Post</button>
        </div>
      </div>
    </div>
  </div>

  {{-- Posted openings > View --}}
  <div class="modal fade" id="ob-view" tabindex="-1" role="dialog" aria-labelledby="ob-view-title" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable" role="document">
      <div class="modal-content ej-obc-modal">
        <div class="modal-header">
          <div><h4 class="modal-title" id="ob-view-title">Opening</h4><p class="text-muted small mb-0">Read-only view of this posted opening balance.</p></div>
          <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
        </div>
        <div class="modal-body" id="ob-view-body"></div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Close</button></div>
      </div>
    </div>
  </div>

  {{-- Posted openings > Delete (reason required; a metal opening in a closed period: the closing-date password) --}}
  <div class="modal fade" id="ob-delete" tabindex="-1" role="dialog" aria-labelledby="ob-delete-title" aria-hidden="true">
    <div class="modal-dialog" role="document">
      <form method="post" action="{{ url('/openingbalances') }}" class="modal-content ej-obc-modal" id="ob-delete-form">
        @csrf
        {!! FormOnce::field() !!}
        <input type="hidden" name="do" value="delete">
        <input type="hidden" name="ref" value="">
        <input type="hidden" name="tab" value="posted">
        <input type="hidden" name="branch" value="{{ $screen->branch }}">
        <input type="hidden" name="date" value="{{ $screen->date }}">
        <input type="hidden" name="shareholder" value="{{ $screen->shareholder }}">
        <div class="modal-header">
          <h4 class="modal-title text-danger" id="ob-delete-title"><i class="fas fa-trash-alt mr-2" aria-hidden="true"></i><span>Delete opening?</span></h4>
          <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
        </div>
        <div class="modal-body">
          <p id="ob-delete-text"></p>
          <div class="form-group">
            <label for="ob-delete-reason">Reason <span class="text-danger">*</span></label>
            <textarea class="form-control" id="ob-delete-reason" name="reason" rows="2" maxlength="1000" required placeholder="Why this opening is being deleted"></textarea>
          </div>
          <div class="form-group mb-0" id="ob-delete-password" hidden>
            <label for="ob-delete-closing">Closing-date password <span class="text-danger">*</span></label>
            <input type="password" class="form-control" id="ob-delete-closing" name="closing_password" autocomplete="off">
            <small class="form-text text-muted" id="ob-delete-password-help"></small>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-danger">Delete opening</button>
        </div>
      </form>
    </div>
  </div>
@endsection

@push('scripts')
<script>
$(function () {
  var $form = $('#ob-form');
  var gridTabs = @json($gridTabs);
  var confirmText = @json(collect($bars)->map(fn ($b) => $b['confirm']));
  var pageUrl = @json(url('/openingbalances'));
  var timers = {};

  // ---------------------------------------------------------------- tabs
  function activeTab() { return $('#ob-tab').val(); }
  function setTab(tab) {
    $('[data-ob-pane]').each(function () { this.hidden = $(this).data('ob-pane') !== tab; });
    $('[data-ob-tab]').attr('aria-selected', function () { return $(this).data('ob-tab') === tab ? 'true' : 'false'; });
    $('#ob-tab').val(tab);
    $('#ob-search-box').prop('hidden', gridTabs.indexOf(tab) < 0);
    $('#ob-search').val('');
    filter('');
    try {
      var url = new URL(window.location.href);
      url.searchParams.set('tab', tab);
      url.searchParams.delete('search');
      window.history.replaceState(null, '', url.toString());
    } catch (e) {}
  }
  $(document).on('click', '[data-ob-tab]', function () { setTab($(this).data('ob-tab')); });
  $(document).on('click', '[data-ob-go]', function () { setTab($(this).data('ob-go')); window.scrollTo({ top: $('.ej-ob-bar').offset().top - 70, behavior: 'smooth' }); });
  $('[role=tablist]').on('keydown', '[role=tab]', function (e) {
    var $tabs = $('[data-ob-tab]'), i = $tabs.index(this);
    if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
      e.preventDefault();
      var $next = $tabs.eq((i + (e.key === 'ArrowRight' ? 1 : -1) + $tabs.length) % $tabs.length);
      $next.trigger('focus').trigger('click');
    }
  });

  // ---------------------------------------------------------------- what is typed
  function typed() {
    return $form.find('[data-ob-pane] table input').filter(function () { return $.trim(this.value) !== ''; }).length > 0;
  }
  function leave(url) {
    if (typed() && !window.confirm('What you typed is not posted yet and will be lost. Leave anyway?')) { return; }
    window.location.href = url;
  }
  function settingsUrl(extra) {
    var q = $.extend({ tab: activeTab(), branch: $('#ob-branch').val(), date: $('#ob-date').val(), shareholder: $('#ob-shareholder').val() || '' }, extra || {});
    return pageUrl + '?' + $.param(q);
  }
  $('#ob-branch').on('change', function () { leave(pageUrl + '?' + $.param({ tab: activeTab(), branch: this.value })); });
  $('#ob-refresh').on('click', function () { leave(settingsUrl({ search: $('#ob-search').val() })); });
  // Enter never posts: the post buttons ask first
  $form.on('keydown', 'input', function (e) {
    if (e.key === 'Enter') {
      e.preventDefault();
      if (this.id === 'ob-search') { leave(settingsUrl({ search: this.value })); }
    }
  });

  // ---------------------------------------------------------------- search (narrows the rows of the tab)
  function filter(text) {
    text = $.trim(text || '').toLowerCase();
    var $pane = $('[data-ob-pane="' + activeTab() + '"]');
    var shown = 0;
    $pane.find('tr[data-ob-row]').each(function () {
      var on = text === '' || String($(this).data('search')).indexOf(text) >= 0;
      this.hidden = !on;
      if (on) { shown++; }
    });
    $pane.find('tr[data-ob-group]').each(function () {
      var any = false;
      $(this).nextUntil('tr[data-ob-group]').filter('tr[data-ob-row]').each(function () { if (!this.hidden) { any = true; } });
      this.hidden = !any;
    });
    var rows = $pane.find('tr[data-ob-row]').length;
    $pane.find('tr.ej-obc-nomatch').prop('hidden', rows === 0 || shown > 0);
  }
  var searchTimer;
  $('#ob-search').on('input', function () { var v = this.value; clearTimeout(searchTimer); searchTimer = setTimeout(function () { filter(v); }, 200); });
  if ($('#ob-search').val()) { filter($('#ob-search').val()); }

  // ---------------------------------------------------------------- post bars (the panel's, refreshed while typing)
  function fields(tab) {
    var data = [
      { name: '_token', value: $form.find('input[name=_token]').val() },
      { name: 'do', value: 'preview' }, { name: 'preview', value: tab },
      { name: 'branch', value: $('#ob-branch').val() }, { name: 'date', value: $('#ob-date').val() },
      { name: 'shareholder', value: $('#ob-shareholder').val() || '' }
    ];
    $('[data-ob-pane="' + tab + '"]').find('input[name], select[name]').each(function () {
      if (this.type === 'checkbox' && !this.checked) { return; }
      if ($(this).data('ob-metal-for')) {
        var g = document.getElementById($(this).data('ob-metal-for'));
        if (!g || $.trim(g.value) === '') { return; }
      } else if ($.trim(this.value) === '') { return; }
      data.push({ name: this.name, value: this.value });
    });
    return data;
  }
  function preview(tab) {
    clearTimeout(timers[tab]);
    timers[tab] = setTimeout(function () {
      $.ajax({ url: pageUrl, method: 'post', data: $.param(fields(tab)), dataType: 'json' }).done(function (r) {
        $('[data-ob-bar="' + tab + '"]').html(r.html);
        $('[data-ob-post="' + tab + '"]').prop('disabled', !r.can);
        confirmText[tab] = r.confirm;
        if (tab === 'stock') {
          var $pane = $('[data-ob-pane=stock]');
          $pane.find('[data-ob-cell]').each(function () {
            var parts = String($(this).data('ob-cell')).split('-'), line = (r.lines || {})[parts[1]];
            $(this).text(line ? line[parts[0]] : '—');
          });
          if (r.rate_g !== undefined) { $('#ob-stock-rate-g').text(r.rate_g); }
          $pane.find('[data-ob-chip]').each(function () {
            var text = (r.metals || {})[$(this).data('ob-chip')];
            $(this).text(text || '').prop('hidden', !text);
          });
        }
      });
    }, 400);
  }
  $form.on('input change', '[data-ob-pane] input, [data-ob-pane] select', function () {
    var tab = $(this).closest('[data-ob-pane]').data('ob-pane');
    if (gridTabs.indexOf(tab) >= 0) { preview(tab); }
  });
  $('#ob-date, #ob-shareholder').on('change', function () { $.each(gridTabs, function (i, tab) { if ($('[data-ob-bar="' + tab + '"]').length) { preview(tab); } }); });

  // ---------------------------------------------------------------- Stock: Fix / Unfix, Hedge, Rate (Ounce), Karat Rates (as the panel shows them)
  function pricing() {
    var fix = $('#ob-stock-type').val() === @json((string) \App\Support\OpeningPricing::FIX);
    var hedged = $('#ob-stock-hedge').val() === @json((string) \App\Support\OpeningPricing::HEDGE);
    if (fix) { $('#ob-stock-hedge').val(@json((string) \App\Support\OpeningPricing::NO_HEDGE)); hedged = false; }
    $('#ob-stock-hedge-field').prop('hidden', fix);
    $('#ob-stock-priced').prop('hidden', !(fix || hedged));
    var $hint = $('#ob-stock-type-hint');
    $hint.text($hint.data(fix ? 'fix' : 'unfix'));
    var $k = $('#ob-stock-karat-text');
    $k.text($k.data($('#ob-stock-karat').is(':checked') ? 'on' : 'off'));
  }
  $('#ob-stock-type, #ob-stock-hedge, #ob-stock-karat').on('change', pricing);

  // ---------------------------------------------------------------- post (one confirmation, then the form, saved once)
  var posting = null;
  $(document).on('click', '[data-ob-post]', function () {
    posting = $(this).data('ob-post');
    var stock = posting === 'stock';
    $('#ob-confirm-title span').text(stock ? 'Post the opening stock?' : 'Post these opening balances?');
    $('#ob-confirm-text').text(confirmText[posting] || '');
    $('#ob-confirm-password').prop('hidden', !stock);
    $('#ob-confirm').modal('show');
  });
  $('#ob-confirm-go').on('click', function () {
    if (!posting || $form.data('ejSaving')) { return; }
    $form.data('ejSaving', true);
    $('#ob-post').val(posting);
    $('#ob-closing').val(posting === 'stock' ? ($('#ob-confirm-closing').val() || '') : '');
    // only what was typed is sent (a grid can have hundreds of empty fields)
    $form.find('[data-ob-pane] table input[name]').each(function () { if ($.trim(this.value) === '') { this.disabled = true; } });
    $form.find('[data-ob-pane] select[data-ob-metal-for]').each(function () {
      var g = document.getElementById($(this).data('ob-metal-for'));
      if (!g || g.disabled || $.trim(g.value) === '') { this.disabled = true; }
    });
    $('[data-ob-post], #ob-confirm-go').prop('disabled', true);
    $form[0].submit();
  });
  $(window).on('pageshow', function (e) {
    if (e.originalEvent && e.originalEvent.persisted) { window.location.reload(); }
  });

  // ---------------------------------------------------------------- posted openings
  $(document).on('click', '[data-ob-toggle]', function () {
    var row = document.getElementById($(this).data('ob-toggle'));
    var open = row.hidden;
    row.hidden = !open;
    $(this).attr('aria-expanded', open ? 'true' : 'false')
      .attr('aria-label', (open ? 'Hide' : 'Show') + ' lines of ' + $(this).data('ref'))
      .find('i').toggleClass('fa-chevron-right', !open).toggleClass('fa-chevron-down', open);
  });
  $('#ob-posted-branch').on('change', function () {
    var b = this.value, shown = 0;
    $('#ob-posted tr[data-ob-posted]').each(function () {
      var on = b === '' || String($(this).data('branch')) === b;
      this.hidden = !on;
      var detail = $(this).next('tr[data-ob-detail]')[0];
      if (!on && detail) { detail.hidden = true; $(this).find('[data-ob-toggle]').attr('aria-expanded', 'false').find('i').addClass('fa-chevron-right').removeClass('fa-chevron-down'); }
      if (on) { shown++; }
    });
    $('#ob-posted tr.ej-obc-nomatch').prop('hidden', b === '' || shown > 0 || $('#ob-posted tr[data-ob-posted]').length === 0);
  });

  $(document).on('click', '[data-ob-view]', function () {
    $('#ob-view-title').text('Opening ' + $(this).data('ob-view'));
    $('#ob-view-body').html('<p class="ej-ob-muted">Loading…</p>');
    $('#ob-view').modal('show');
    $.ajax({ url: pageUrl, data: { view: $(this).data('ob-view'), branch: $('#ob-branch').val() }, dataType: 'json' }).done(function (r) {
      $('#ob-view-title').text(r.title);
      $('#ob-view-body').html(r.html);
    }).fail(function () { $('#ob-view-body').html('<p class="ej-ob-danger">The opening could not be loaded. Refresh the page.</p>'); });
  });

  $(document).on('click', '[data-ob-delete]', function () {
    var ref = $(this).data('ob-delete'), metal = $(this).data('kind') === 'metal', password = $(this).data('password');
    var $d = $('#ob-delete-form');
    $d.find('input[name=ref]').val(ref);
    $d.find('textarea[name=reason]').val('');
    $('#ob-delete-title span').text('Delete ' + (metal ? 'opening stock ' : 'opening balance ') + ref + '?');
    $('#ob-delete-text').text(metal
      ? 'The metal opening is deleted with its pieces and weight, as on View Openings. The audit log keeps a record with your reason.'
      : 'The opening is set to zero (nothing else changes). The audit log keeps what it was, with your reason.');
    $('#ob-delete-password').prop('hidden', !password);
    $('#ob-delete-closing').val('').prop('required', !!password).prop('disabled', !password);
    $('#ob-delete-password-help').text(password || '');
    $('#ob-delete').modal('show');
  });
  $('#ob-delete-form').on('submit', function () {
    if ($(this).data('ejSaving')) { return false; }
    $(this).data('ejSaving', true);
    var $btn = $(this).find(':submit');
    setTimeout(function () { $btn.prop('disabled', true); }, 0);
  });

  // Edit = the existing Edit Party Opening / Edit Account Opening windows (as on Party / Account Openings)
  $(document).on('click', '[data-ob-edit-party]', function () {
    $.ajax({
      url: @json(url('/ajax/ajaxedit')), method: 'get', data: { id: $(this).data('ob-edit-party'), type: 5 },
      success: function (data) {
        $('#editpartyopeningid').val(data['id']);
        $('#partynameeditpartyopening').val(data['party_name']);
        AutoNumeric.getAutoNumericElement('#currencyopeningbalance').set(data['currency_opening_balance']);
        $('#currencypartyopening').val(data['currency']);
        $('.currency_abbchange_partyopening').html('<b>' + $('#currencypartyopening option:selected').text() + '</b>');
        AutoNumeric.getAutoNumericElement('#metalopeningbalance').set(data['metal_opening_balance']);
        $('#currencyopeningcreditdebitpartyopening').val(data['currency_opening_creditdebit']);
        $('#metalopeningcreditdebitpartyopening').val(data['metal_opening_creditdebit']);
        var metal = data['metal_opening_metal_type_id'] || {{ \App\Support\Metal::GOLD }};
        if (!$('#metalopeningmetalpartyopening option[value="' + metal + '"]').length) { metal = {{ \App\Support\Metal::GOLD }}; }
        $('#metalopeningmetalpartyopening').val(metal);
        var from = $('#openingfrompartyopening').empty().append('<option value="">Select Shareholder</option>');
        $.each(data['shareholders'], function (i, shareholder) { from.append($('<option>').val(shareholder.id).text(shareholder.name)); });
        $('#openingfromrowpartyopening').toggle(data['shareholders'].length > 0);
        from.val(data['openingfromdefault'] || '').data('needed', data['openingfromneeded']).trigger('openingfrom');
      }
    });
    $('#editpartyopeningmodal').modal({ backdrop: 'static', keyboard: false });
  });
  $(document).on('click', '[data-ob-edit-account]', function () {
    $.ajax({
      url: @json(url('/ajax/ajaxedit')), method: 'get', data: { id: $(this).data('ob-edit-account'), type: 13 },
      success: function (data) {
        $('#editaccountopeningid').val(data['id']);
        $('#nameeditaccountopening').val(data['name']);
        AutoNumeric.getAutoNumericElement('#currencyopeningbalance_ao').set(data['currency_opening_balance']);
        $('#currencyaccountopening_ao').val(data['currency']);
        $('.currency_abbchange_accountopening').html('<b>' + $('#currencyaccountopening_ao option:selected').text() + '</b>');
        var from = $('#openingfromaccountopening').empty().append('<option value="">Select Shareholder</option>');
        $.each(data['shareholders'], function (i, shareholder) { from.append($('<option>').val(shareholder.id).text(shareholder.name)); });
        $('#openingfromrowaccountopening').toggle(data['shareholders'].length > 0);
        from.val(data['openingfromdefault'] || '').data('needed', data['openingfromneeded']).trigger('openingfrom');
      }
    });
    $('#editaccountopeningmodal').modal({ backdrop: 'static', keyboard: false });
  });
});
</script>
@endpush
