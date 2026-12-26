{{--
  Account Center > Openings > Opening Balances (added after the port: App\Http\Controllers\Pages\OpeningbalancesController),
  the Classic twin of the Filament page App\Filament\Pages\Openings\OpeningBalances — same content, order, labels and
  empty states. $screen is that page object (figures, grids, post bars, permissions; classicLook(): its chips and post
  bars in Bootstrap classes); every tab is on the page and switched in the browser, so what is typed on one tab stays
  while another is looked at.
  Look: the app's standard AdminLTE / Bootstrap 4 only, as on Trial Balance / Party Openings / View Journals — cards,
  nav-tabs, small-boxes for the totals, callouts, table-bordered tables, badges, btn sizes, form-control inputs.
  No page stylesheet (one rule: the Posted openings Actions column stays in view while a narrow screen scrolls the
  table sideways); dark = AdminLTE body.dark-mode.
--}}
@extends('layouts.app')

@use('App\Services\OpeningBalances', 'Register')
@use('App\Support\Legacy')
@use('App\Support\FormOnce')

@php
  $home = $svc->homeCurrency();
  $amt = $screen->amountAccuracy();
  $wt = $screen->weightAccuracy();
  $money = fn (float $v): string => $home.' '.number_format($v, $amt);
  $grams = fn (float $v): string => number_format($v, $wt).' g';
  $branches = $screen->branchOptions();
  $shareholders = $screen->shareholderOptions();
  $branchName = $branches[$screen->branch] ?? '';
  $gridTabs = ['accounts', 'parties', 'stock'];
  $t = $analysis['totals'];
  $a = $analysis;
  $summaryUrl = $reports[0]['url'] ?? null;
  $val = fn (array $inputs, $key, string $field): string => (string) ($inputs[$key][$field] ?? '');
  $postButton = fn (string $tab) => '<button type="button" class="btn btn-primary" data-ob-post="'.$tab.'"'.($bars[$tab]['can'] ? '' : ' disabled').'><i class="fas fa-book-open mr-1" aria-hidden="true"></i>'.($tab === 'stock' ? 'Post opening stock' : 'Post opening balances').'</button>';
  // the post bar above and below each grid: an AdminLTE callout with the Post button on the right
  $postBar = fn (string $tab) => '<div class="callout callout-info d-flex flex-wrap align-items-center justify-content-between mb-3" style="gap:.5rem"><div data-ob-bar="'.$tab.'">'.$bars[$tab]['html'].'</div>'.$postButton($tab).'</div>';
  $empty = fn (string $text) => '<p class="text-muted text-center py-4 mb-0">'.e($text).'</p>';
@endphp

@section('content')
  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-12">
            <h1>Opening Balances</h1>
            <p class="text-muted mb-0">Opening balances for accounts, parties and stock (metal openings), with an audit log</p>
          </div>
        </div>
      </div>
    </section>

    <section class="content">
      <div class="container-fluid">
      <form id="ob-form" method="post" action="{{ url('/openingbalances') }}" autocomplete="off" data-preview="{{ url('/openingbalances') }}">
        @csrf
        {!! FormOnce::field() !!}
        <input type="hidden" name="tab" id="ob-tab" value="{{ $tab }}">
        <input type="hidden" name="do" value="post">
        <input type="hidden" name="post" id="ob-post" value="">
        <input type="hidden" name="closing_password" id="ob-closing" value="">

        {{-- Settings --}}
        <div class="card card-primary card-outline" aria-label="Opening balance settings">
          <div class="card-body pb-0">
            <div class="row">
              <div class="col-md-3 form-group">
                <label for="ob-branch">Branch</label>
                <select class="form-control" name="branch" id="ob-branch" @disabled(count($branches) < 2) aria-label="Branch">
                  @foreach ($branches as $id => $name)
                    <option value="{{ $id }}" @selected((int) $id === (int) $screen->branch)>{{ $name }}</option>
                  @endforeach
                </select>
                @if (count($branches) < 2)<input type="hidden" name="branch" value="{{ $screen->branch }}">@endif
              </div>
              <div class="col-md-3 form-group">
                <label for="ob-date">Opening date</label>
                <input type="date" class="form-control" name="date" id="ob-date" value="{{ $screen->date }}" aria-label="Opening date">
                <small class="form-text text-muted">Kept as an account's "As of" and a metal opening's date.</small>
              </div>
              <div class="col-md-6 form-group">
                <label for="ob-shareholder">Balancing shareholder</label>
                @if ($shareholders !== [])
                  <select class="form-control" name="shareholder" id="ob-shareholder" aria-label="Balancing shareholder">
                    @foreach ($shareholders as $id => $name)
                      <option value="{{ $id }}" @selected((int) $id === (int) $screen->shareholder)>{{ $name }}</option>
                    @endforeach
                  </select>
                @else
                  <p class="text-danger font-weight-bold mb-0">{{ $branchName }} has no shareholder (a party of a partner type).</p>
                @endif
                <small class="form-text text-muted">Every opening balance is balanced against this shareholder, in {{ $branchName }}. A shareholder's own opening goes to Opening Balance Equity.</small>
              </div>
            </div>
          </div>
        </div>

        <div class="card">
          <div class="card-body">

        {{-- Tabs (AdminLTE nav-tabs, as Trial Balance's sheets), with the search and Refresh on the right --}}
        <ul class="nav nav-tabs mb-3" id="ob-tabs" role="tablist" aria-label="Opening balance sections">
          @foreach ($tabs as $id => $label)
            <li class="nav-item"><a href="{{ url('/openingbalances').'?'.http_build_query(['tab' => $id, 'branch' => $screen->branch]) }}" role="tab" @class(['nav-link', 'active' => $tab === $id]) id="ob-tab-{{ $id }}" aria-controls="ob-pane-{{ $id }}" aria-selected="{{ $tab === $id ? 'true' : 'false' }}" data-ob-tab="{{ $id }}">{{ $label }}</a></li>
          @endforeach
          <li class="nav-item ml-auto d-flex align-items-center pb-1" style="gap:.5rem">
            <div class="input-group input-group-sm" id="ob-search-box" style="width:14rem" @if (! in_array($tab, $gridTabs, true)) hidden @endif>
              <div class="input-group-prepend"><span class="input-group-text"><i class="fas fa-search" aria-hidden="true"></i></span></div>
              <input type="search" class="form-control" id="ob-search" placeholder="Search…" aria-label="Search" value="{{ $screen->search }}" title="Type to narrow the rows; Enter searches every row">
            </div>
            <button type="button" class="btn btn-default btn-sm" id="ob-refresh"><i class="fas fa-sync-alt mr-1" aria-hidden="true"></i>Refresh</button>
          </li>
        </ul>

        {{-- ============================================================ Dashboard --}}
        <div role="tabpanel" id="ob-pane-dashboard" aria-labelledby="ob-tab-dashboard" data-ob-pane="dashboard" @if ($tab !== 'dashboard') hidden @endif>
          @php
            $largestBar = max(1, ...array_map(fn ($c) => max($c['debit'], $c['credit']), $a['categories'] ?: [['debit' => 0, 'credit' => 0]]));
            $alert = $t['documents'] && ! $t['clean'];
          @endphp
          <div class="d-flex flex-wrap align-items-start justify-content-between mb-3" style="gap:.5rem">
            <div>
              <h5 class="mb-1">Opening balances at a glance</h5>
              <p class="text-muted mb-0">
                @if ($t['documents'] > 0)
                  {{ $t['documents'] }} posted {{ $t['documents'] === 1 ? 'opening' : 'openings' }}@if ($t['first_date']), dated {{ date('d/m/Y', strtotime($t['first_date'])) }}@if ($t['last_date'] !== $t['first_date']) to {{ date('d/m/Y', strtotime($t['last_date'])) }}@endif @endif · amounts in {{ $home }} at today's rates (as the Trial Balance values them), {{ Legacy::branch() === 0 ? 'every branch' : $branchName }}
                @else
                  Nothing has been posted yet. Enter the opening amounts in the Accounts, Parties and Stock tabs.
                @endif
              </p>
            </div>
            @if ($summaryUrl)
              <a class="btn btn-default" href="{{ $summaryUrl }}"><i class="far fa-file-alt mr-1" aria-hidden="true"></i>Summary report</a>
            @else
              <button type="button" class="btn btn-default" disabled title="Your role may not open the opening balance reports"><i class="far fa-file-alt mr-1" aria-hidden="true"></i>Summary report</button>
            @endif
          </div>

          @if ($t['documents'] > 0)
            @php $warn = ! $t['clean'] || $t['no_shareholder'] > 0; @endphp
            <div role="status" class="callout {{ $warn ? 'callout-warning' : 'callout-success' }}">
              <p class="mb-0"><i class="fas {{ $warn ? 'fa-exclamation-triangle text-warning' : 'fa-check-circle text-success' }} mr-1" aria-hidden="true"></i>
                @if ($t['balanced'])
                  The openings balance: debits of <strong>{{ $money($t['debit']) }}</strong> less credits of <strong>{{ $money($t['credit']) }}</strong> equal the <strong>{{ $money($t['shareholders']) }}</strong> credited to the shareholders{{ round($t['equity'], $amt) != 0 ? ' and the '.$money($t['equity']).' in Opening Balance Equity' : '' }}.
                @else
                  Debits less credits ({{ $money($t['net']) }}) do not equal the shareholders' side ({{ $money($t['shareholders']) }}). Check the Posted openings.
                @endif
              </p>
              @if ($warn)
                <ul class="mb-0 mt-1">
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
                <p class="small mb-0 mt-1">Shareholders' own openings ({{ $money(abs($t['own_capital'])) }}) are balanced against Opening Balance Equity, as in the Trial Balance.</p>
              @endif
            </div>
          @endif

          {{-- the totals: AdminLTE small-boxes, as View Journals / VAT Report; each opens its tab --}}
          <div class="row" aria-label="Opening balance totals">
            @foreach ([
              ['bg-success', 'fa-money-bill-wave', 'Opening debits', $money($t['debit']), 'Bank, parties who owe us, stock making and other assets', 'posted'],
              ['bg-danger', 'fa-university', 'Opening credits', $money($t['credit']), 'Parties we owe, loans, liabilities', 'posted'],
              [$alert ? 'bg-warning' : 'bg-info', 'fa-balance-scale', 'Shareholders\' side', $money($t['shareholders']), $t['documents'] ? ($t['clean'] ? 'Matches debits less credits' : 'Openings without a shareholder: see above') : 'The other side of every opening', 'posted'],
              ['bg-primary', 'fa-users', 'Parties owe us', $money($t['receivable']), $t['receivable_parties'].' '.($t['receivable_parties'] === 1 ? 'party' : 'parties').' with a debit opening', 'parties'],
              ['bg-orange', 'fa-truck', 'We owe parties', $money($t['payable']), $t['payable_parties'].' '.($t['payable_parties'] === 1 ? 'party' : 'parties').' with a credit opening', 'parties'],
              ['bg-secondary', 'fa-cube', 'Opening stock', $money($t['stock_making']), (int) $t['stock_pieces'].' pcs in '.$t['metal_openings'].' metal '.($t['metal_openings'] === 1 ? 'opening' : 'openings').' · making', 'stock'],
            ] as [$color, $icon, $label, $value, $hint, $go])
              <div class="col-xl-4 col-md-6">
                <div class="small-box {{ $color }}">
                  <div class="inner"><h4>{{ $value }}</h4><p class="mb-0">{{ $label }}</p></div>
                  <div class="icon"><i class="fas {{ $icon }}" aria-hidden="true"></i></div>
                  <a href="#" class="small-box-footer" data-ob-go="{{ $go }}" title="Open {{ $screen::TABS[$go] }}">{{ $hint }} <i class="fas fa-arrow-circle-right" aria-hidden="true"></i></a>
                </div>
              </div>
            @endforeach
          </div>

          @if ($a['stock_metals'] !== [] || $a['party_metals'] !== [])
            <div class="table-responsive mb-3" aria-label="Opening grams per metal">
              <table class="table table-bordered table-sm mb-0">
                <thead><tr><th>Metal</th><th class="text-right">Gross in stock</th><th class="text-right">Pure</th><th class="text-right">Pieces · making</th><th class="text-right">Parties owe us</th><th class="text-right">We owe parties</th></tr></thead>
                <tbody>
                  @foreach (array_unique(array_merge(array_keys($a['stock_metals']), array_keys($a['party_metals']))) as $metal)
                    @php $s = $a['stock_metals'][$metal] ?? null; $pm = $a['party_metals'][$metal] ?? null; @endphp
                    <tr>
                      <td><b>{{ $s['name'] ?? $pm['name'] }}</b></td>
                      <td class="text-right">{{ $s ? $grams($s['gweight']) : '—' }}</td>
                      <td class="text-right">{{ $s ? $grams($s['pweight']) : '—' }}</td>
                      <td class="text-right">{{ $s ? (int) $s['quantity'].' · '.$money($s['making']) : '—' }}</td>
                      <td class="text-right">@if ($pm && $pm['receive'] != 0)<span class="text-success">{{ $grams($pm['receive']) }}</span>@else — @endif</td>
                      <td class="text-right">@if ($pm && $pm['pay'] != 0)<span class="text-danger">{{ $grams($pm['pay']) }}</span>@else — @endif</td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          @endif

          <div class="row">
            <div class="col-xl-6">
              <div class="card card-outline card-secondary" aria-label="Openings by kind of balance">
                <div class="card-header"><h3 class="card-title">By kind of balance</h3></div>
                <div class="card-body">
                  <p class="text-muted small">Debits in green, credits in red; the bars compare the kinds with each other. Stock is the making of the metal openings (their grams are above, per metal).</p>
                  @forelse ($a['categories'] as $c)
                    <div class="mb-3">
                      <div class="d-flex flex-wrap justify-content-between"><span>{{ $c['label'] }}</span>
                        <span class="text-muted text-nowrap">@if ($c['debit'])Dr {{ $money($c['debit']) }}@endif @if ($c['debit'] && $c['credit']) · @endif @if ($c['credit'])Cr {{ $money($c['credit']) }}@endif</span></div>
                      <div class="progress progress-sm" aria-hidden="true">
                        @if ($c['debit'] > 0)<div class="progress-bar bg-success" style="width: {{ max(1.5, $c['debit'] / $largestBar * 100) }}%"></div>@endif
                        @if ($c['credit'] > 0)<div class="progress-bar bg-danger" style="width: {{ max(1.5, $c['credit'] / $largestBar * 100) }}%"></div>@endif
                      </div>
                    </div>
                  @empty
                    {!! $empty('No openings posted yet.') !!}
                  @endforelse
                </div>
              </div>
            </div>
            <div class="col-xl-6">
              <div class="card card-outline card-secondary" aria-label="Largest opening balances">
                <div class="card-header"><h3 class="card-title">Largest opening balances</h3></div>
                <div class="card-body">
                  <p class="text-muted small">Accounts and parties, largest first. Check these against the old system.</p>
                  <table class="table table-sm mb-0"><tbody>
                    @forelse ($a['largest'] as $row)
                      <tr><td>{{ $row['name'] }}<small class="d-block text-muted">{{ $row['kind'] }}</small></td>
                        <td class="text-right">{!! $screen->chip($row['net'], $amt, $home) !!}</td></tr>
                    @empty
                      <tr><td class="text-muted text-center py-4">No account or party openings yet.</td></tr>
                    @endforelse
                  </tbody></table>
                </div>
              </div>
            </div>
          </div>

          <div class="row">
            <div class="col-xl-4 col-md-6">
              <div class="card card-outline card-secondary" aria-label="Openings by branch">
                <div class="card-header"><h3 class="card-title">By branch</h3></div>
                <div class="card-body">
                  <table class="table table-sm mb-0"><tbody>
                    @forelse ($a['branches'] as $row)
                      <tr><td>{{ $row['name'] }}<small class="d-block text-muted">{{ $row['documents'] }} {{ $row['documents'] === 1 ? 'opening' : 'openings' }}</small></td><td class="text-right text-nowrap">{{ $money($row['amount']) }}</td></tr>
                    @empty
                      <tr><td class="text-muted">—</td></tr>
                    @endforelse
                  </tbody></table>
                </div>
              </div>
            </div>
            <div class="col-xl-4 col-md-6">
              <div class="card card-outline card-secondary" aria-label="Openings by currency">
                <div class="card-header"><h3 class="card-title">By currency entered</h3></div>
                <div class="card-body">
                  <table class="table table-sm"><tbody>
                    @forelse ($a['currencies'] as $row)
                      <tr><td>{{ $row['currency'] }}<small class="d-block text-muted">{{ $row['documents'] }} {{ $row['documents'] === 1 ? 'opening' : 'openings' }}</small></td><td class="text-right text-nowrap">{{ $money($row['amount']) }}</td></tr>
                    @empty
                      <tr><td class="text-muted">—</td></tr>
                    @endforelse
                  </tbody></table>
                  <p class="text-muted small mb-0">{{ $home }} value of the openings entered in each currency (a metal opening: its making).</p>
                </div>
              </div>
            </div>
            <div class="col-xl-4">
              <div class="card card-outline card-secondary" aria-label="Recent changes">
                <div class="card-header"><h3 class="card-title">Recent changes</h3>
                  <div class="card-tools"><button type="button" class="btn btn-tool" data-ob-go="audit">Audit log</button></div></div>
                <div class="card-body">
                  <table class="table table-sm mb-0"><tbody>
                    @forelse ($a['recent'] as $row)
                      <tr><td><b>{{ $row['reference'] }}</b> <span class="text-muted">{{ $row['action'] }}</span>@if ($row['amount'] !== null) · {{ $row['unit'] }} {{ number_format($row['amount'], $amt) }}@endif
                        <small class="d-block text-muted">{{ $row['name'] }} · {{ $row['user'] ?: '—' }} · {{ date('d/m/Y H:i', strtotime($row['at'])) }}</small></td></tr>
                    @empty
                      <tr><td class="text-muted text-center py-3">No changes recorded yet.</td></tr>
                    @endforelse
                  </tbody></table>
                </div>
              </div>
            </div>
          </div>

          @if ($a['shareholders'] !== [])
            <div class="card card-outline card-secondary" aria-label="The shareholders' side">
              <div class="card-header"><h3 class="card-title">The shareholders' side</h3></div>
              <div class="card-body">
                <p class="text-muted small">What the openings credit (or debit) to each shareholder named in their From.</p>
                <table class="table table-sm mb-0"><tbody>
                  @foreach ($a['shareholders'] as $row)
                    <tr><td>{{ $row['name'] }}<small class="d-block text-muted">{{ $row['branch_name'] }} · {{ $row['openings'] }} {{ $row['openings'] === 1 ? 'opening' : 'openings' }}</small></td>
                      <td class="text-right">{!! $screen->chip(-$row['net'], $amt, $home) !!}</td></tr>
                  @endforeach
                </tbody></table>
              </div>
            </div>
          @endif

          <div class="card card-outline card-secondary mb-0" aria-label="Opening balance reports">
            <div class="card-header"><h3 class="card-title">Reports</h3>
              <div class="card-tools"><button type="button" class="btn btn-tool" data-ob-go="posted">Posted openings</button></div></div>
            <div class="card-body">
              <p class="text-muted small">Each opens with dates, search, totals, print and export. Each card opens its report.</p>
              <div class="list-group">
                @foreach ($reports as $r)
                  @if ($r['url'])
                    <div class="list-group-item"><a href="{{ $r['url'] }}"><i class="far fa-file-alt mr-2" aria-hidden="true"></i><b>{{ $r['title'] }}</b></a> <small class="text-muted">— {{ $r['description'] }}</small></div>
                  @else
                    <span class="list-group-item disabled" aria-disabled="true" title="Your role may not open this report"><i class="far fa-file-alt mr-2" aria-hidden="true"></i><b>{{ $r['title'] }}</b> <small class="text-muted">— {{ $r['description'] }}</small></span>
                  @endif
                @endforeach
              </div>
            </div>
          </div>
        </div>

        {{-- ============================================================ Accounts --}}
        <div role="tabpanel" id="ob-pane-accounts" aria-labelledby="ob-tab-accounts" data-ob-pane="accounts" @if ($tab !== 'accounts') hidden @endif>
          @if (! $screen::canAccounts())
            {!! $empty('Account openings need the Account Openings page in your role.') !!}
          @else
            {!! $postBar('accounts') !!}
            <div class="table-responsive"><table class="table table-bordered table-sm table-hover" style="min-width: 860px">
              <thead><tr><th>Account</th><th>Type</th><th>Currency</th><th class="text-right">Current opening</th><th class="text-right">Opening debit</th><th class="text-right">Opening credit</th></tr></thead>
              <tbody>
                @forelse ($accountRows as $row)
                  <tr data-ob-row data-search="{{ mb_strtolower($row['name'].' '.$row['code'].' '.$row['type'].' '.$row['currency']) }}">
                    <td>{{ $row['name'] }}@if ($row['code'] !== '')<small class="d-block text-muted">{{ $row['code'] }}</small>@endif</td>
                    <td>{{ $row['type'] }}</td>
                    <td>{{ $row['currency'] }}</td>
                    <td class="text-right">{!! $screen->chip($row['current'], $amt, $row['currency']) !!}</td>
                    <td style="width:10rem"><input class="form-control form-control-sm text-right" inputmode="decimal" placeholder="0.00" aria-label="Opening debit for {{ $row['name'] }}" name="accountInputs[{{ $row['key'] }}][debit]" value="{{ $val($screen->accountInputs, $row['key'], 'debit') }}" @disabled(! $screen::canPostAccounts())></td>
                    <td style="width:10rem"><input class="form-control form-control-sm text-right" inputmode="decimal" placeholder="0.00" aria-label="Opening credit for {{ $row['name'] }}" name="accountInputs[{{ $row['key'] }}][credit]" value="{{ $val($screen->accountInputs, $row['key'], 'credit') }}" @disabled(! $screen::canPostAccounts())></td>
                  </tr>
                @empty
                  <tr><td colspan="6" class="text-muted text-center py-4">No accounts match.</td></tr>
                @endforelse
                <tr data-ob-nomatch hidden><td colspan="6" class="text-muted text-center py-4">No accounts match.</td></tr>
              </tbody>
            </table></div>
            <p class="text-muted small">Balance-sheet accounts only (Bank, Cash, assets, liabilities, loans) and any account that already has an opening: party balances are entered on the Parties tab, and stock by item. Assets and bank balances are normally debits; liabilities and loans are credits. A shareholder row is the partner's own opening, kept on the party. Each amount replaces the opening saved on the account, "As of" the Opening date, from the balancing shareholder — what Edit Account Opening saves.</p>
            {!! $postBar('accounts') !!}
          @endif
        </div>

        {{-- ============================================================ Parties --}}
        <div role="tabpanel" id="ob-pane-parties" aria-labelledby="ob-tab-parties" data-ob-pane="parties" @if ($tab !== 'parties') hidden @endif>
          @if (! $screen::canParties())
            {!! $empty('Party openings need the Party Openings page in your role.') !!}
          @else
            @php $metalOptions = $screen->metalOptions(); $off = ! $screen::canPostParties(); @endphp
            {!! $postBar('parties') !!}
            <div class="table-responsive"><table class="table table-bordered table-sm table-hover" style="min-width: 1180px">
              <thead><tr>
                <th>Party</th><th>Party type</th><th>Branch</th><th>Currency</th><th class="text-right">Current opening</th>
                <th class="text-right">Owes us</th><th class="text-right">We owe</th>
                <th class="text-right">Metal owes us</th><th class="text-right">Metal we owe</th><th>Metal</th>
              </tr></thead>
              <tbody>
                @forelse ($parties['rows'] as $row)
                  @php
                    $in = $screen->partyInputs[$row['id']] ?? [];
                    $fields = [
                      'debit' => ['0.00', 'Opening amount '.$row['name'].' owes us'],
                      'credit' => ['0.00', 'Opening amount we owe '.$row['name']],
                      'metal_debit' => ['0.000 g', 'Metal in grams '.$row['name'].' owes us'],
                      'metal_credit' => ['0.000 g', 'Metal in grams we owe '.$row['name']],
                    ];
                  @endphp
                  <tr data-ob-row data-search="{{ mb_strtolower($row['name'].' '.$row['contact'].' '.$row['type']) }}">
                    <td>{{ $row['name'] }}@if ($row['contact'] !== '')<small class="d-block text-muted">{{ $row['contact'] }}</small>@endif</td>
                    <td>{{ $row['type'] }}</td>
                    <td>{{ $branchName }}</td>
                    <td>{{ $row['currency'] }}</td>
                    <td class="text-right">
                      @if (round($row['money'], $amt) != 0 || round($row['grams'], $wt) == 0){!! $screen->chip($row['money'], $amt, $row['currency']) !!}@endif
                      @if (round($row['grams'], $wt) != 0)<div>{!! $screen->chip($row['grams'], $wt, 'g', $row['metal_name']) !!}</div>@endif
                    </td>
                    @foreach ($fields as $field => [$placeholder, $label])
                      <td style="width:8.5rem"><input class="form-control form-control-sm text-right" inputmode="decimal" placeholder="{{ $placeholder }}" aria-label="{{ $label }}" name="partyInputs[{{ $row['id'] }}][{{ $field }}]" @if (str_starts_with($field, 'metal_')) id="ob-g-{{ $field }}-{{ $row['id'] }}" @endif value="{{ $in[$field] ?? '' }}" @disabled($off)></td>
                    @endforeach
                    <td style="width:8rem">
                      <select class="custom-select custom-select-sm" aria-label="Metal for {{ $row['name'] }}" name="partyInputs[{{ $row['id'] }}][metal_type]" data-ob-metal-for="ob-g-metal_debit-{{ $row['id'] }} ob-g-metal_credit-{{ $row['id'] }}" @disabled($off)>
                        @foreach ($metalOptions as $id => $name)
                          <option value="{{ $id }}" @selected((string) $id === (string) ($in['metal_type'] ?? ''))>{{ $name }}</option>
                        @endforeach
                      </select>
                    </td>
                  </tr>
                @empty
                  <tr><td colspan="10" class="text-muted text-center py-4">No parties match.</td></tr>
                @endforelse
                <tr data-ob-nomatch hidden><td colspan="10" class="text-muted text-center py-4">No parties match.</td></tr>
              </tbody>
            </table></div>
            <p class="text-muted small">
              @if ($parties['total'] > count($parties['rows']))<strong>Showing {{ count($parties['rows']) }} of {{ $parties['total'] }} parties — search to find the others.</strong> @endif
              Every party of every party type is here (the app has no customer / vendor flag: a jeweller buys from and sells to the same party). "Owes us" debits the party and credits the balancing shareholder; "We owe" credits the party and debits the shareholder.
              Amounts are in the party's own currency; the metal is in grams of ONE metal per party (its metal opening). Each figure replaces the party's opening (a pair left empty keeps it; 0 clears it) — what Edit Party Opening saves.
            </p>
            {!! $postBar('parties') !!}
          @endif
        </div>

        {{-- ============================================================ Stock --}}
        <div role="tabpanel" id="ob-pane-stock" aria-labelledby="ob-tab-stock" data-ob-pane="stock" @if ($tab !== 'stock') hidden @endif>
          @if (! $screen::canStock())
            {!! $empty('Opening stock is a metal opening (Open Metal), so it needs the right to enter Open Metal. Ask an administrator, or use Openings > View Openings.') !!}
          @else
            @php $typedBy = collect($typedStock['lines'])->keyBy('item_id'); @endphp
            @if ($stockPosted)
              <div class="callout callout-success" role="status">Opening stock posted as <strong>{{ $stockPosted['reference'] }}</strong>.@if ($stockPosted['print']) <a href="{{ $stockPosted['print'] }}"><i class="fas fa-print mr-1" aria-hidden="true"></i>Print tags</a>@endif</div>
            @endif
            {{-- Fix / Unfix, Hedge and the Rate (Ounce) of the opening stock, as on Open Metal (App\Support\OpeningPricing) --}}
            @php $fix = (int) $screen->stockType === \App\Support\OpeningPricing::FIX; @endphp
            <div class="row" aria-label="Opening stock pricing">
              <div class="col-md-3 form-group">
                <label for="ob-stock-type">Type</label>
                <select class="form-control" name="stockType" id="ob-stock-type" aria-label="Fix or Unfix">
                  @foreach (\App\Support\OpeningPricing::TYPES as $value => $label)
                    <option value="{{ $value }}" @selected((int) $value === (int) $screen->stockType)>{{ $label }}</option>
                  @endforeach
                </select>
                <small class="form-text text-muted" id="ob-stock-type-hint" data-fix="Fix: priced at the rate, the shareholder is owed money, no grams." data-unfix="Unfix: the shareholder is owed the grams and the making.">{{ $fix ? 'Fix: priced at the rate, the shareholder is owed money, no grams.' : 'Unfix: the shareholder is owed the grams and the making.' }}</small>
              </div>
              <div class="col-md-3 form-group" id="ob-stock-hedge-field" @if ($fix) hidden @endif>
                <label for="ob-stock-hedge">Hedge</label>
                <select class="form-control" name="stockHedge" id="ob-stock-hedge" aria-label="Hedge">
                  @foreach (\App\Support\OpeningPricing::HEDGES as $value => $label)
                    <option value="{{ $value }}" @selected((int) $value === (int) $screen->stockHedge)>{{ $label }}</option>
                  @endforeach
                </select>
                <small class="form-text text-muted">Hedge: one fixing per metal fixes the grams into money.</small>
              </div>
              <div class="col-md-6" id="ob-stock-priced" @if (! $screen->stockPriced()) hidden @endif>
                <div class="row">
                  <div class="col-sm-6 form-group">
                    <label for="ob-stock-rate">Rate (Ounce) $</label>
                    <input class="form-control text-right" inputmode="decimal" name="stockRate" id="ob-stock-rate" value="{{ $screen->stockRate }}" aria-label="Rate (Ounce)">
                    <small class="form-text text-muted">Rate (g) AED <span id="ob-stock-rate-g">{{ $gramRate }}</span></small>
                  </div>
                  <div class="col-sm-6 form-group">
                    <small class="form-text text-muted mt-4">Gold at this rate per pure gram; other metals at their Metal Types rate.</small>
                  </div>
                </div>
              </div>
            </div>
            {!! $postBar('stock') !!}
            <div class="table-responsive"><table class="table table-bordered table-sm table-hover" style="min-width: 1040px">
              <thead><tr>
                <th>Item</th><th class="text-right">In stock now</th><th class="text-right">Purity</th>
                <th class="text-right">Pieces (g each) / Qty</th><th class="text-right">Gross g</th><th class="text-right">Pure g</th>
                <th class="text-right">Making / g</th><th class="text-right">Total making</th>
              </tr></thead>
              <tbody>
                @forelse ($stockGroups as $metal => $group)
                  @php $gm = $typedStock['metals'][$metal] ?? null; @endphp
                  <tr class="table-active" data-ob-group><td colspan="8"><b>{{ $group['name'] }}</b> <span class="text-muted">· {{ count($group['items']) }} {{ count($group['items']) === 1 ? 'item' : 'items' }}</span>
                    <span class="badge badge-success ml-2" data-ob-chip="{{ $metal }}" @if (! $gm) hidden @endif>{{ $gm ? $grams($gm['gweight']).' · pure '.$grams($gm['pweight']) : '' }}</span></td></tr>
                  @foreach ($group['items'] as $item)
                    @php $line = $typedBy[$item['id']] ?? null; $in = $screen->stockInputs[$item['id']] ?? []; $n = 'stockInputs['.$item['id'].']'; @endphp
                    <tr data-ob-row data-search="{{ mb_strtolower($item['code'].' '.$item['description']) }}">
                      <td><b>{{ $item['code'] }}</b><small class="d-block text-muted">{{ $item['description'] }} · {{ $item['barcoded'] ? 'Barcoded pieces' : 'Non-barcode weight' }}</small></td>
                      <td class="text-right text-muted text-nowrap">{{ $item['barcoded'] ? (int) $item['stock_qty'].' pcs · ' : '' }}{{ $grams($item['stock_g']) }}</td>
                      <td style="width:6rem"><input class="form-control form-control-sm text-right" inputmode="decimal" placeholder="{{ rtrim(rtrim(number_format($item['purity'], 4, '.', ''), '0'), '.') }}" aria-label="Purity of {{ $item['code'] }}" name="{{ $n }}[purity]" value="{{ $in['purity'] ?? '' }}"></td>
                      @if ($item['barcoded'])
                        <td style="width:12rem"><input class="form-control form-control-sm" placeholder="e.g. 5.2, 6.1" aria-label="Gross weight of each piece of {{ $item['code'] }}" name="{{ $n }}[weights]" value="{{ $in['weights'] ?? '' }}"></td>
                        <td class="text-right text-nowrap" data-ob-cell="gweight-{{ $item['id'] }}">{{ $line ? $grams($line['gweight']) : '—' }}</td>
                      @else
                        <td style="width:12rem"><input class="form-control form-control-sm text-right" inputmode="numeric" placeholder="0" aria-label="Quantity of {{ $item['code'] }}" name="{{ $n }}[qty]" value="{{ $in['qty'] ?? '' }}"></td>
                        <td style="width:8rem"><input class="form-control form-control-sm text-right" inputmode="decimal" placeholder="0.000" aria-label="Gross weight of {{ $item['code'] }}" name="{{ $n }}[gweight]" value="{{ $in['gweight'] ?? '' }}"></td>
                      @endif
                      <td class="text-right text-nowrap" data-ob-cell="pweight-{{ $item['id'] }}">{{ $line ? $grams($line['pweight']) : '—' }}</td>
                      <td style="width:7rem"><input class="form-control form-control-sm text-right" inputmode="decimal" placeholder="0.00" aria-label="Making per gram of {{ $item['code'] }}" name="{{ $n }}[making]" value="{{ $in['making'] ?? '' }}"></td>
                      <td class="text-right text-nowrap" data-ob-cell="making-{{ $item['id'] }}">{{ $line ? $money($line['totalmaking']) : '—' }}</td>
                    </tr>
                  @endforeach
                @empty
                  <tr><td colspan="8" class="text-muted text-center py-4">No items of the metals {{ $branchName }} trades{{ $screen->search !== '' ? ' match' : '' }}.</td></tr>
                @endforelse
                <tr data-ob-nomatch hidden><td colspan="8" class="text-muted text-center py-4">No items of the metals {{ $branchName }} trades match.</td></tr>
              </tbody>
            </table></div>
            <p class="text-muted small">Opening stock is a metal opening, grouped by metal: for a barcoded item type the gross weight of each piece (one barcode per piece); for a non-barcode item its gross weight (and quantity). Pure weight = gross × purity; total making = making per gram × gross. Posting saves ONE metal opening in {{ $branchName }} dated the Opening date, from the balancing shareholder, through Open Metal (its checks, the closing date and the branch's metals). Grams of different metals are never added up.</p>
            {!! $postBar('stock') !!}
          @endif
        </div>

        {{-- ============================================================ Posted openings --}}
        <div role="tabpanel" id="ob-pane-posted" aria-labelledby="ob-tab-posted" data-ob-pane="posted" @if ($tab !== 'posted') hidden @endif>
          @if (Legacy::branch() === 0 && count($branches) > 1)
            <div class="d-flex justify-content-end mb-3">
              <div class="input-group" style="width:18rem">
                <div class="input-group-prepend"><label class="input-group-text mb-0" for="ob-posted-branch"><b>Branch</b></label></div>
                <select class="form-control" id="ob-posted-branch" aria-label="Branch filter">
                  <option value="">All branches</option>
                  @foreach ($branches as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </select>
              </div>
            </div>
          @endif
          <div class="table-responsive"><table class="table table-bordered table-sm table-hover" style="min-width: 960px" id="ob-posted">
            <thead><tr><th><span class="sr-only">Lines</span></th><th>Date</th><th>Reference</th><th>Description</th><th>Branch</th><th>Currency</th><th class="text-right">Amount ({{ $home }})</th><th class="text-right ob-actions">Actions</th></tr></thead>
            <tbody>
              @forelse ($entries as $i => $e)
                @php $act = $posted[$e['reference']]; @endphp
                <tr data-ob-posted data-branch="{{ $e['branch'] }}">
                  <td style="width:1%"><button type="button" class="btn btn-default btn-xs" aria-expanded="false" aria-controls="ob-lines-{{ $i }}" aria-label="Show lines of {{ $e['reference'] }}" data-ob-toggle="ob-lines-{{ $i }}" data-ref="{{ $e['reference'] }}"><i class="fas fa-chevron-right" aria-hidden="true"></i></button></td>
                  <td class="text-nowrap">{{ $e['date'] ? date('d/m/Y', strtotime($e['date'])) : '—' }}</td>
                  <td class="text-nowrap"><b>{{ $e['reference'] }}</b></td>
                  <td>{{ $e['description'] }}
                    <small class="d-block text-muted">{{ $e['type_label'] }}@if ($e['from_name'] !== '') · from {{ $e['from_name'] }}@elseif ($e['kind'] !== 'metal') · against Opening Balance Equity @endif
                      @if (in_array($e['balanced_by'], ['equity', 'none', 'party'], true) && ! $e['partner'])<span class="badge badge-warning">{{ $e['balanced_by'] === 'none' ? 'no shareholder' : ($e['balanced_by'] === 'party' ? 'From is not a shareholder' : 'no shareholder') }}</span>@endif
                      @if ($e['locked'])<span class="badge badge-secondary"><i class="fas fa-lock" aria-hidden="true"></i> locked</span>@endif</small></td>
                  <td>{{ $e['branch_name'] }}</td>
                  <td>{{ $e['currency_abb'] }}</td>
                  <td class="text-right">
                    @if ($e['base'] != 0){!! $screen->chip($e['base'], $amt, $home) !!}@elseif ($e['metal'] === null && $e['metals'] === [])<span class="text-muted">—</span>@endif
                    @if ($e['metal'] !== null)<div>{!! $screen->chip($e['metal']['grams'], $wt, 'g', $e['metal']['name']) !!}</div>@endif
                    @if ($e['kind'] === 'metal' && $e['base'] == 0)<small class="d-block text-muted">{{ $money($e['amount']) }} making</small>@endif
                  </td>
                  <td class="text-right text-nowrap ob-actions">
                    <button type="button" class="btn btn-primary btn-sm" data-ob-view="{{ $e['reference'] }}"><i class="far fa-eye mr-1" aria-hidden="true"></i>View</button>
                    @if ($e['kind'] === 'party')
                      @if ($screen::canPostParties())
                        <button type="button" class="btn btn-warning btn-sm" data-ob-edit-party="{{ $e['id'] }}"><i class="fas fa-edit mr-1" aria-hidden="true"></i>Edit</button>
                      @endif
                    @elseif ($e['kind'] === 'account')
                      @if ($screen::canPostAccounts())
                        <button type="button" class="btn btn-warning btn-sm" data-ob-edit-account="{{ $e['id'] }}"><i class="fas fa-edit mr-1" aria-hidden="true"></i>Edit</button>
                      @endif
                    @elseif ($act['edit'])
                      <a class="btn btn-warning btn-sm" href="{{ $act['edit'] }}"><i class="fas fa-edit mr-1" aria-hidden="true"></i>Edit</a>
                    @else
                      <span class="d-inline-block" tabindex="0" title="{{ $act['editTip'] }}"><button type="button" class="btn btn-warning btn-sm" disabled style="pointer-events:none"><i class="fas fa-edit mr-1" aria-hidden="true"></i>Edit</button></span>
                    @endif
                    @if ($act['remove'] && $act['block'] === null)
                      <button type="button" class="btn btn-danger btn-sm" data-ob-delete="{{ $e['reference'] }}" data-kind="{{ $e['kind'] }}" data-password="{{ $act['password'] ?? '' }}"><i class="fas fa-trash-alt mr-1" aria-hidden="true"></i>Delete</button>
                    @elseif ($act['remove'])
                      {{-- cannot be deleted now: the button stays, disabled, with why (hover / focus) --}}
                      <span class="d-inline-block" tabindex="0" title="{{ $act['block'] }}" aria-label="Delete {{ $e['reference'] }}: {{ $act['block'] }}"><button type="button" class="btn btn-danger btn-sm" disabled style="pointer-events:none"><i class="fas fa-trash-alt mr-1" aria-hidden="true"></i>Delete</button></span>
                    @endif
                  </td>
                </tr>
                <tr id="ob-lines-{{ $i }}" data-ob-detail hidden><td colspan="8" class="bg-light">
                  @include('filament.pages.openings.opening-balance-lines', ['entry' => $e, 'home' => $home, 'amt' => $amt, 'wt' => $wt, 'classic' => true])
                </td></tr>
              @empty
                <tr><td colspan="8" class="text-muted text-center py-4">No opening balances have been posted yet.</td></tr>
              @endforelse
              <tr data-ob-nomatch hidden><td colspan="8" class="text-muted text-center py-4">No opening balances have been posted in this branch.</td></tr>
            </tbody>
          </table></div>
          <p class="text-muted small mb-0">View shows an opening in full. Edit opens the existing Edit Party Opening / Edit Account Opening window, or a metal opening's edit page (closed while it is locked or its pieces were sold). Delete sets a party or account opening to zero, or deletes a metal opening with its pieces; a reason is required. A greyed-out Delete says why when you point at it (locked stock, pieces already sold, a closed period, or another user has it open). Every change is recorded in the audit log.</p>
        </div>

        {{-- ============================================================ Audit log --}}
        <div role="tabpanel" id="ob-pane-audit" aria-labelledby="ob-tab-audit" data-ob-pane="audit" @if ($tab !== 'audit') hidden @endif>
          <div class="table-responsive"><table class="table table-bordered table-sm table-hover mb-0" style="min-width: 820px">
            <thead><tr><th>When</th><th>User</th><th>Area</th><th>Action</th><th>Reference</th><th class="text-right">Amount</th></tr></thead>
            <tbody>
              @forelse ($audit as $row)
                <tr>
                  <td class="text-nowrap">{{ date('d/m/Y H:i', strtotime($row['at'])) }}</td>
                  <td>{{ $row['user'] ?: '—' }}</td>
                  <td>{{ $row['area'] }}</td>
                  <td>{{ $row['action'] }}<small class="d-block text-muted" title="{{ $row['summary'] }}">{{ \Illuminate\Support\Str::limit($row['summary'], 90) }}</small></td>
                  <td><b>{{ $row['reference'] }}</b><small class="d-block text-muted">{{ $row['name'] }}</small></td>
                  <td class="text-right text-nowrap">@if ($row['amount'] !== null){{ $row['unit'] }} {{ number_format($row['amount'], $amt) }}@else — @endif
                    @if ($row['grams'] !== null)<small class="d-block text-muted">pure {{ $grams($row['grams']) }}</small>@endif</td>
                </tr>
              @empty
                <tr><td colspan="6" class="text-muted text-center py-4">Nothing recorded yet. Every opening balance posted, changed or deleted is listed here with the user and time.</td></tr>
              @endforelse
            </tbody>
          </table></div>
        </div>

          </div>
          <!-- /.card-body -->
        </div>
        <!-- /.card -->
      </form>
      </div>
    </section>
  </div>

  {{-- Post: one confirmation, as the panel's post action --}}
  <div class="modal fade" id="ob-confirm" tabindex="-1" role="dialog" aria-labelledby="ob-confirm-title" aria-hidden="true">
    <div class="modal-dialog" role="document">
      <div class="modal-content">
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
          <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
          <button type="button" class="btn btn-primary" id="ob-confirm-go">Post</button>
        </div>
      </div>
    </div>
  </div>

  {{-- Posted openings > View --}}
  <div class="modal fade" id="ob-view" tabindex="-1" role="dialog" aria-labelledby="ob-view-title" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable" role="document">
      <div class="modal-content">
        <div class="modal-header">
          <div><h4 class="modal-title" id="ob-view-title">Opening</h4><p class="text-muted small mb-0">Read-only view of this posted opening balance.</p></div>
          <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
        </div>
        <div class="modal-body" id="ob-view-body"></div>
        <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Close</button></div>
      </div>
    </div>
  </div>

  {{-- Posted openings > Delete (reason required; a metal opening in a closed period: the closing-date password) --}}
  <div class="modal fade" id="ob-delete" tabindex="-1" role="dialog" aria-labelledby="ob-delete-title" aria-hidden="true">
    <div class="modal-dialog" role="document">
      <form method="post" action="{{ url('/openingbalances') }}" class="modal-content" id="ob-delete-form">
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
          <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-danger">Delete opening</button>
        </div>
      </form>
    </div>
  </div>
@endsection

@push('head')
<style>
  #ob-posted .ob-actions { position: sticky; right: 0; z-index: 1; background: #fff; box-shadow: -8px 0 8px -8px rgba(0, 0, 0, .25); }
  body.dark-mode #ob-posted .ob-actions { background: #343a40; }
</style>
@endpush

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
    $('[data-ob-tab]').attr('aria-selected', function () { return $(this).data('ob-tab') === tab ? 'true' : 'false'; })
      .toggleClass('active', false).filter('[data-ob-tab="' + tab + '"]').addClass('active');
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
  $(document).on('click', '[data-ob-tab]', function (e) { e.preventDefault(); setTab($(this).data('ob-tab')); });
  $(document).on('click', '[data-ob-go]', function (e) { e.preventDefault(); setTab($(this).data('ob-go')); window.scrollTo({ top: $('#ob-tabs').offset().top - 70, behavior: 'smooth' }); });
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
    $pane.find('tr[data-ob-nomatch]').prop('hidden', rows === 0 || shown > 0);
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
        if (!metalTyped(this, false)) { return; }
      } else if ($.trim(this.value) === '') { return; }
      data.push({ name: this.name, value: this.value });
    });
    return data;
  }
  // a Metal select is sent only with the grams it is for (data-ob-metal-for: the ids of its gram inputs)
  function metalTyped(select, sending) {
    return String($(select).data('ob-metal-for')).split(' ').some(function (id) {
      var g = document.getElementById(id);
      return g && !(sending && g.disabled) && $.trim(g.value) !== '';
    });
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

  // ---------------------------------------------------------------- Stock: Fix / Unfix, Hedge, Rate (Ounce) (as the panel shows them)
  function pricing() {
    var fix = $('#ob-stock-type').val() === @json((string) \App\Support\OpeningPricing::FIX);
    var hedged = $('#ob-stock-hedge').val() === @json((string) \App\Support\OpeningPricing::HEDGE);
    if (fix) { $('#ob-stock-hedge').val(@json((string) \App\Support\OpeningPricing::NO_HEDGE)); hedged = false; }
    $('#ob-stock-hedge-field').prop('hidden', fix);
    $('#ob-stock-priced').prop('hidden', !(fix || hedged));
    var $hint = $('#ob-stock-type-hint');
    $hint.text($hint.data(fix ? 'fix' : 'unfix'));
  }
  $('#ob-stock-type, #ob-stock-hedge').on('change', pricing);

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
      if (!metalTyped(this, true)) { this.disabled = true; }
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
    $('#ob-posted tr[data-ob-nomatch]').prop('hidden', b === '' || shown > 0 || $('#ob-posted tr[data-ob-posted]').length === 0);
  });

  $(document).on('click', '[data-ob-view]', function () {
    $('#ob-view-title').text('Opening ' + $(this).data('ob-view'));
    $('#ob-view-body').html('<p class="text-muted mb-0">Loading…</p>');
    $('#ob-view').modal('show');
    $.ajax({ url: pageUrl, data: { view: $(this).data('ob-view'), branch: $('#ob-branch').val() }, dataType: 'json' }).done(function (r) {
      $('#ob-view-title').text(r.title);
      $('#ob-view-body').html(r.html);
    }).fail(function () { $('#ob-view-body').html('<p class="text-danger mb-0">The opening could not be loaded. Refresh the page.</p>'); });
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
