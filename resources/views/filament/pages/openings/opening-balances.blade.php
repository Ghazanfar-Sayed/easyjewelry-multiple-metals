{{--
  Openings > Opening Balances (App\Filament\Pages\Openings\OpeningBalances): the QuickBooks Opening Balances
  screen over the openings the app already keeps. Figures: App\Services\OpeningBalances. Look:
  public/css/ej-party-balances.css (tokens, direction chips) + public/css/ej-opening-balances.css.
--}}
@php
    use App\Services\OpeningBalances as Register;
    use App\Support\Legacy;
    use Filament\Support\Icons\Heroicon;

    $svc = $this->service();
    $home = $svc->homeCurrency();
    $amt = $this->amountAccuracy();
    $wt = $this->weightAccuracy();
    $money = fn (float $v): string => $home.' '.number_format($v, $amt);
    $grams = fn (float $v): string => number_format($v, $wt).' g';
    $entries = $svc->entries();
    $branches = $this->branchOptions();
    $shareholders = $this->shareholderOptions();
    $branchName = $branches[$this->branch] ?? '';
    $css = fn (string $f) => asset('css/'.$f).'?v='.@filemtime(public_path('css/'.$f));
    $tabNames = $this::TABS;
    $tabNames['posted'] = 'Posted openings ('.count($entries).')';
@endphp

<x-filament-panels::page>
    <link rel="stylesheet" href="{{ $css('ej-party-balances.css') }}">
    <link rel="stylesheet" href="{{ $css('ej-opening-balances.css') }}">

    <div class="ej-ob ej-pb">
        {{-- Settings --}}
        <section class="ej-ob-card ej-ob-settings" aria-label="Opening balance settings">
            <label class="ej-ob-field">Branch
                <select class="ej-ob-select" wire:model.live="branch" @disabled(count($branches) < 2) aria-label="Branch">
                    @foreach ($branches as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="ej-ob-field">Opening date
                <input type="date" class="ej-ob-input ej-ob-input--date" wire:model.live="date" aria-label="Opening date">
                <span class="ej-ob-small ej-ob-muted">Kept as an account's "As of" and a metal opening's date.</span>
            </label>
            <div class="ej-ob-balancing">
                <p class="ej-ob-eyebrow">Balancing shareholder</p>
                @if ($shareholders !== [])
                    <select class="ej-ob-select" wire:model.live="shareholder" aria-label="Balancing shareholder">
                        @foreach ($shareholders as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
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
                @foreach ($tabNames as $id => $label)
                    <button type="button" role="tab" class="ej-ob-tab" aria-selected="{{ $this->tab === $id ? 'true' : 'false' }}" wire:click="setTab('{{ $id }}')">{{ $label }}</button>
                @endforeach
            </div>
            <div class="ej-ob-tools">
                @if (! in_array($this->tab, ['dashboard', 'posted', 'audit'], true))
                    <label class="ej-ob-search"><span class="ej-pb-sr">Search</span>
                        <x-filament::icon :icon="Heroicon::OutlinedMagnifyingGlass" class="ej-ob-ico" />
                        <input type="search" class="ej-ob-input" placeholder="Search…" wire:model.live.debounce.300ms="search">
                    </label>
                @endif
                <x-filament::button color="gray" outlined size="sm" :icon="Heroicon::OutlinedArrowPath" wire:click="$refresh">Refresh</x-filament::button>
            </div>
        </div>

        <section class="ej-ob-card ej-ob-panel" role="tabpanel" aria-label="{{ $this::TABS[$this->tab] }}">

        {{-- ============================================================ Dashboard --}}
        @if ($this->tab === 'dashboard')
            @php
                $audit = $svc->audit();
                $a = $svc->analysis($entries, $audit);
                $t = $a['totals'];
                $largestBar = max(1, ...array_map(fn ($c) => max($c['debit'], $c['credit']), $a['categories'] ?: [['debit' => 0, 'credit' => 0]]));
                $reports = $this->reports();
                $summaryUrl = $reports[0]['url'] ?? null;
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
                        <x-filament::button color="gray" outlined :icon="Heroicon::OutlinedDocumentChartBar" tag="a" :href="$summaryUrl">Summary report</x-filament::button>
                    @else
                        <x-filament::button color="gray" outlined :icon="Heroicon::OutlinedDocumentChartBar" disabled tooltip="The opening balance reports come in a later phase">Summary report</x-filament::button>
                    @endif
                </div>

                @if ($t['documents'] > 0)
                    @php $warn = ! $t['clean'] || $t['no_shareholder'] > 0; @endphp
                    <div role="status" class="ej-ob-banner {{ $warn ? 'ej-ob-banner--warn' : 'ej-ob-banner--ok' }}">
                        <x-filament::icon :icon="$warn ? Heroicon::OutlinedExclamationTriangle : Heroicon::OutlinedCheckCircle" class="ej-ob-ico" />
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
                        ['emerald', Heroicon::OutlinedBanknotes, 'Opening debits', $money($t['debit']), 'Bank, customers, stock making and other assets', 'posted'],
                        ['rose', Heroicon::OutlinedBuildingLibrary, 'Opening credits', $money($t['credit']), 'Vendors, loans, liabilities', 'posted'],
                        ['blue', Heroicon::OutlinedScale, 'Shareholders\' side', $money($t['shareholders']), $t['documents'] ? ($t['clean'] ? 'Matches debits less credits' : 'Openings without a shareholder: see above') : 'The other side of every opening', 'posted'],
                        ['violet', Heroicon::OutlinedUsers, 'Customers owed us', $money($t['receivable']), $t['customers'].' '.($t['customers'] === 1 ? 'party' : 'parties').' with a debit opening', 'customers'],
                        ['amber', Heroicon::OutlinedTruck, 'We owed vendors', $money($t['payable']), $t['vendors'].' '.($t['vendors'] === 1 ? 'party' : 'parties').' with a credit opening', 'vendors'],
                        ['slate', Heroicon::OutlinedCube, 'Opening stock', $money($t['stock_making']), (int) $t['stock_pieces'].' pcs in '.$t['metal_openings'].' metal '.($t['metal_openings'] === 1 ? 'opening' : 'openings').' · making', 'stock'],
                    ] as [$tone, $icon, $label, $value, $hint, $go])
                        <button type="button" class="ej-ob-tile {{ $label === 'Shareholders\' side' && $t['documents'] && ! $t['clean'] ? 'ej-ob-tile--alert' : '' }}" wire:click="setTab('{{ $go }}')" title="Open {{ $this::TABS[$go] }}">
                            <span class="ej-ob-tile-top"><span class="ej-ob-tone ej-ob-tone--{{ $tone }}"><x-filament::icon :icon="$icon" class="ej-ob-ico" /></span><span class="ej-ob-tile-label">{{ $label }}</span></span>
                            <span class="ej-ob-tile-value">{{ $value }}</span>
                            <span class="ej-ob-tile-hint">{{ $hint }}</span>
                        </button>
                    @endforeach
                </section>

                @if ($a['stock_metals'] !== [] || $a['party_metals'] !== [])
                    <section aria-label="Opening grams per metal" class="ej-ob-metals" role="list">
                        @foreach (array_unique(array_merge(array_keys($a['stock_metals']), array_keys($a['party_metals']))) as $metal)
                            @php $s = $a['stock_metals'][$metal] ?? null; $p = $a['party_metals'][$metal] ?? null; @endphp
                            <div class="ej-ob-metal" role="listitem">
                                <p class="ej-ob-eyebrow">{{ $s['name'] ?? $p['name'] }}</p>
                                @if ($s)
                                    <p class="ej-ob-metal-fig">{{ $grams($s['gweight']) }} <span class="ej-ob-small ej-ob-muted">gross in stock</span></p>
                                    <p class="ej-ob-metal-row"><span class="ej-ob-muted">Pure</span><span class="ej-ob-num">{{ $grams($s['pweight']) }}</span></p>
                                    <p class="ej-ob-metal-row"><span class="ej-ob-muted">Pieces · making</span><span class="ej-ob-num">{{ (int) $s['quantity'] }} · {{ $money($s['making']) }}</span></p>
                                @endif
                                @if ($p)
                                    @if ($p['receive'] != 0)<p class="ej-ob-metal-row"><span class="ej-ob-muted">Parties owe us</span><span class="ej-ob-num ej-pb-amt--receive"><span class="ej-pb-num">{{ $grams($p['receive']) }}</span></span></p>@endif
                                    @if ($p['pay'] != 0)<p class="ej-ob-metal-row"><span class="ej-ob-muted">We owe parties</span><span class="ej-ob-num ej-pb-amt--pay"><span class="ej-pb-num">{{ $grams($p['pay']) }}</span></span></p>@endif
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
                                    <td>{!! $this->chip($row['net'], $amt, $home) !!}</td></tr>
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
                        <div class="ej-ob-box-head"><h3 class="ej-ob-h3">Recent changes</h3><button type="button" class="ej-ob-ghost" wire:click="setTab('audit')">Audit log</button></div>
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
                                    <td>{!! $this->chip(-$row['net'], $amt, $home) !!}</td></tr>
                            @endforeach
                        </tbody></table>
                    </section>
                @endif

                <section aria-label="Opening balance reports" class="ej-ob-box">
                    <div class="ej-ob-box-head">
                        <div><h3 class="ej-ob-h3">Reports</h3><p class="ej-ob-small ej-ob-muted">Each opens with dates, search, totals, print and export. Each card opens its report.</p></div>
                        <button type="button" class="ej-ob-ghost" wire:click="setTab('posted')">Posted openings</button>
                    </div>
                    <div class="ej-ob-reports">
                        @foreach ($reports as $r)
                            @if ($r['url'])
                                <a class="ej-ob-report" href="{{ $r['url'] }}"><span class="ej-ob-tone ej-ob-tone--blue"><x-filament::icon :icon="Heroicon::OutlinedDocumentChartBar" class="ej-ob-ico" /></span><span><span class="ej-ob-report-title">{{ $r['title'] }}</span><span class="ej-ob-small ej-ob-muted">{{ $r['description'] }}</span></span></a>
                            @else
                                <div class="ej-ob-report" aria-disabled="true" title="Comes in a later phase"><span class="ej-ob-tone ej-ob-tone--slate"><x-filament::icon :icon="Heroicon::OutlinedDocumentChartBar" class="ej-ob-ico" /></span><span><span class="ej-ob-report-title">{{ $r['title'] }}</span><span class="ej-ob-small ej-ob-muted">{{ $r['description'] }} · <em>soon</em></span></span></div>
                            @endif
                        @endforeach
                    </div>
                </section>
            </div>
        @endif

        {{-- ============================================================ Accounts --}}
        @if ($this->tab === 'accounts')
            @if (! $this::canAccounts())
                <p class="ej-ob-empty">Account openings need the Account Openings page in your role.</p>
            @else
                @php $rows = $this->accountRows(); @endphp
                <div class="ej-ob-post ej-ob-post--top"><div class="ej-ob-post-text">{{ $this->postBarHtml('accounts') }}</div>{{ ($this->postAction)(['tab' => 'accounts']) }}</div>
                <div class="ej-ob-scroll"><table class="ej-ob-table ej-ob-table--grid">
                    <thead><tr><th>Account</th><th>Type</th><th>Currency</th><th class="ej-ob-right">Current opening</th><th class="ej-ob-right">Opening debit</th><th class="ej-ob-right">Opening credit</th></tr></thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr wire:key="acc-{{ $row['key'] }}">
                                <td><span class="ej-ob-name">{{ $row['name'] }}</span>@if ($row['code'] !== '')<span class="ej-ob-sub ej-ob-mono">{{ $row['code'] }}</span>@endif</td>
                                <td>{{ $row['type'] }}</td>
                                <td>{{ $row['currency'] }}</td>
                                <td class="ej-ob-right">{!! $this->chip($row['current'], $amt, $row['currency']) !!}</td>
                                <td class="ej-ob-right"><input class="ej-ob-input ej-ob-input--amount" inputmode="decimal" placeholder="0.00" aria-label="Opening debit for {{ $row['name'] }}" wire:model.live.debounce.400ms="accountInputs.{{ $row['key'] }}.debit" @disabled(! $this::canPostAccounts())></td>
                                <td class="ej-ob-right"><input class="ej-ob-input ej-ob-input--amount" inputmode="decimal" placeholder="0.00" aria-label="Opening credit for {{ $row['name'] }}" wire:model.live.debounce.400ms="accountInputs.{{ $row['key'] }}.credit" @disabled(! $this::canPostAccounts())></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="ej-ob-empty">No accounts match.</td></tr>
                        @endforelse
                    </tbody>
                </table></div>
                <p class="ej-ob-note">Balance-sheet accounts only (Bank, assets, liabilities, loans) and any account that already has an opening: customer and vendor balances are entered by party, and stock by item. Assets and bank balances are normally debits; liabilities and loans are credits. A shareholder row is the partner's own opening, kept on the party. Each amount replaces the opening saved on the account, "As of" the Opening date, from the balancing shareholder — what Edit Account Opening saves.</p>
                <div class="ej-ob-post ej-ob-post--bottom"><div class="ej-ob-post-text">{{ $this->postBarHtml('accounts') }}</div>{{ ($this->postAction)(['tab' => 'accounts']) }}</div>
            @endif
        @endif

        {{-- ============================================================ Customers / Vendors --}}
        @if (in_array($this->tab, ['customers', 'vendors'], true))
            @php $customers = $this->tab === 'customers'; $tab = $this->tab; @endphp
            @if (! $this::canParties())
                <p class="ej-ob-empty">Party openings need the Party Openings page in your role.</p>
            @else
                @php $grid = $this->partyRows(); $metalOptions = $this->metalOptions(); @endphp
                <div class="ej-ob-post ej-ob-post--top"><div class="ej-ob-post-text">{{ $this->postBarHtml($tab) }}</div>{{ ($this->postAction)(['tab' => $tab]) }}</div>
                <div class="ej-ob-scroll"><table class="ej-ob-table ej-ob-table--grid">
                    <thead><tr>
                        <th>{{ $customers ? 'Customer' : 'Vendor' }}</th><th>Branch</th><th>Currency</th><th class="ej-ob-right">Current opening</th>
                        <th class="ej-ob-right">{{ $customers ? 'Opening amount they owe you' : 'Opening amount you owe them' }}</th>
                        <th class="ej-ob-right">{{ $customers ? 'Metal they owe you' : 'Metal you owe them' }}</th>
                    </tr></thead>
                    <tbody>
                        @forelse ($grid['rows'] as $row)
                            <tr wire:key="{{ $tab }}-{{ $row['id'] }}">
                                <td><span class="ej-ob-name">{{ $row['name'] }}</span><span class="ej-ob-sub">{{ $row['type'] }} · {{ $row['contact'] }}</span></td>
                                <td>{{ $branchName }}</td>
                                <td>{{ $row['currency'] }}</td>
                                <td class="ej-ob-right">
                                    @if (round($row['money'], $amt) != 0 || round($row['grams'], $wt) == 0){!! $this->chip($row['money'], $amt, $row['currency']) !!}@endif
                                    @if (round($row['grams'], $wt) != 0)<div>{!! $this->chip($row['grams'], $wt, 'g', $row['metal_name']) !!}</div>@endif
                                </td>
                                <td class="ej-ob-right"><input class="ej-ob-input ej-ob-input--amount" inputmode="decimal" placeholder="0.00" aria-label="Opening amount for {{ $row['name'] }}" wire:model.live.debounce.400ms="partyInputs.{{ $tab }}.{{ $row['id'] }}.money" @disabled(! $this::canPostParties())></td>
                                <td class="ej-ob-right"><span class="ej-ob-pair">
                                    <input class="ej-ob-input ej-ob-input--grams" inputmode="decimal" placeholder="0.000 g" aria-label="Metal opening in grams for {{ $row['name'] }}" wire:model.live.debounce.400ms="partyInputs.{{ $tab }}.{{ $row['id'] }}.metal" @disabled(! $this::canPostParties())>
                                    <select class="ej-ob-select ej-ob-select--metal" aria-label="Metal for {{ $row['name'] }}" wire:model.live="partyInputs.{{ $tab }}.{{ $row['id'] }}.metal_type" @disabled(! $this::canPostParties())>
                                        @foreach ($metalOptions as $id => $name)
                                            <option value="{{ $id }}">{{ $name }}</option>
                                        @endforeach
                                    </select>
                                </span></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="ej-ob-empty">No {{ $customers ? 'customers' : 'vendors' }} match.</td></tr>
                        @endforelse
                    </tbody>
                </table></div>
                <p class="ej-ob-note">
                    @if ($grid['total'] > count($grid['rows']))<strong>Showing {{ count($grid['rows']) }} of {{ $grid['total'] }} parties — search to find the others.</strong> @endif
                    {{ $customers
                        ? 'Debits the party and credits the balancing shareholder. Enter a negative amount for a party who has a credit with you.'
                        : 'Credits the party and debits the balancing shareholder. Enter a negative amount for a party who owes you.' }}
                    Amounts are in the party's own currency; the metal is in grams of ONE metal per party (its metal opening). Each figure replaces the party's opening (a field left empty keeps it) — what Edit Party Opening saves.
                    The app has no customer / vendor flag (a jeweller buys from and sells to the same party), so every party is on both tabs.
                </p>
                <div class="ej-ob-post ej-ob-post--bottom"><div class="ej-ob-post-text">{{ $this->postBarHtml($tab) }}</div>{{ ($this->postAction)(['tab' => $tab]) }}</div>
            @endif
        @endif

        {{-- ============================================================ Stock --}}
        @if ($this->tab === 'stock')
            @if (! $this::canStock())
                <p class="ej-ob-empty">Opening stock is a metal opening (Open Metal), so it needs the right to enter Open Metal. Ask an administrator, or use Openings &gt; View Openings.</p>
            @else
                @php $groups = $this->stockGroups(); $typedStock = $this->typedStock(); $typedBy = collect($typedStock['lines'])->keyBy('item_id'); @endphp
                {{-- Fix / Unfix, Hedge and the Rate (Ounce) of the opening stock, as on Open Metal (App\Support\OpeningPricing) --}}
                <section class="ej-ob-card ej-ob-settings" aria-label="Opening stock pricing">
                    <label class="ej-ob-field">Type
                        <select class="ej-ob-select" wire:model.live="stockType" aria-label="Fix or Unfix">
                            @foreach (\App\Support\OpeningPricing::TYPES as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <span class="ej-ob-small ej-ob-muted">{{ (int) $this->stockType === \App\Support\OpeningPricing::FIX ? 'Fix: priced at the rate, the shareholder is owed money, no grams.' : 'Unfix: the shareholder is owed the grams and the making.' }}</span>
                    </label>
                    @if ((int) $this->stockType !== \App\Support\OpeningPricing::FIX)
                        <label class="ej-ob-field">Hedge
                            <select class="ej-ob-select" wire:model.live="stockHedge" aria-label="Hedge">
                                @foreach (\App\Support\OpeningPricing::HEDGES as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            <span class="ej-ob-small ej-ob-muted">Hedge: one fixing per metal fixes the grams into money.</span>
                        </label>
                    @endif
                    @if ($this->stockPriced())
                        <label class="ej-ob-field">Rate (Ounce) $
                            <input class="ej-ob-input ej-ob-input--small" inputmode="decimal" wire:model.live.debounce.500ms="stockRate" aria-label="Rate (Ounce)">
                            <span class="ej-ob-small ej-ob-muted">Rate (g) AED {{ number_format(\App\Filament\Support\BillMath::gramRateFromOzRate($this->stockRate, cfg('usd_aed_rate')), (int) cfg('exchange_rate_accuracy', 4)) }}</span>
                        </label>
                        <label class="ej-ob-field">Karat Rates
                            <span><input type="checkbox" wire:model.live="stockKarat" aria-label="Karat Rates"> {{ $this->stockKarat ? 'Gold lines at the Karat Rates' : 'Manual: Gold lines from the Rate (Ounce)' }}</span>
                            <span class="ej-ob-small ej-ob-muted">Other metals at their Metal Types rate.</span>
                        </label>
                    @endif
                </section>
                <div class="ej-ob-post ej-ob-post--top"><div class="ej-ob-post-text">{{ $this->postBarHtml('stock') }}</div>{{ ($this->postAction)(['tab' => 'stock']) }}</div>
                <div class="ej-ob-scroll"><table class="ej-ob-table" style="min-width: 1040px">
                    <thead><tr>
                        <th>Item</th><th class="ej-ob-right">In stock now</th><th class="ej-ob-right">Purity</th>
                        <th class="ej-ob-right">Pieces (g each) / Qty</th><th class="ej-ob-right">Gross g</th><th class="ej-ob-right">Pure g</th>
                        <th class="ej-ob-right">Making / g</th><th class="ej-ob-right">Total making</th>
                    </tr></thead>
                    <tbody>
                        @forelse ($groups as $metal => $group)
                            @php $gm = $typedStock['metals'][$metal] ?? null; @endphp
                            <tr class="ej-ob-group" wire:key="metal-{{ $metal }}"><td colspan="8">{{ $group['name'] }} <span class="ej-ob-muted" style="font-weight:400">· {{ count($group['items']) }} {{ count($group['items']) === 1 ? 'item' : 'items' }}</span>
                                @if ($gm)<span class="ej-pb-chip ej-pb-chip--receive">{{ $grams($gm['gweight']) }} · pure {{ $grams($gm['pweight']) }}</span>@endif</td></tr>
                            @foreach ($group['items'] as $item)
                                @php $line = $typedBy[$item['id']] ?? null; @endphp
                                <tr wire:key="stock-{{ $item['id'] }}">
                                    <td><span class="ej-ob-name">{{ $item['code'] }}</span><span class="ej-ob-sub">{{ $item['description'] }} · {{ $item['barcoded'] ? 'Barcoded pieces' : 'Non-barcode weight' }}</span></td>
                                    <td class="ej-ob-right ej-ob-num ej-ob-muted">{{ $item['barcoded'] ? (int) $item['stock_qty'].' pcs · ' : '' }}{{ $grams($item['stock_g']) }}</td>
                                    <td class="ej-ob-right"><input class="ej-ob-input ej-ob-input--small" inputmode="decimal" placeholder="{{ rtrim(rtrim(number_format($item['purity'], 4, '.', ''), '0'), '.') }}" aria-label="Purity of {{ $item['code'] }}" wire:model.live.debounce.400ms="stockInputs.{{ $item['id'] }}.purity"></td>
                                    @if ($item['barcoded'])
                                        <td class="ej-ob-right"><input class="ej-ob-input ej-ob-input--weights" placeholder="e.g. 5.2, 6.1" aria-label="Gross weight of each piece of {{ $item['code'] }}" wire:model.live.debounce.500ms="stockInputs.{{ $item['id'] }}.weights"></td>
                                        <td class="ej-ob-right ej-ob-num">{{ $line ? $grams($line['gweight']) : '—' }}</td>
                                    @else
                                        <td class="ej-ob-right"><input class="ej-ob-input ej-ob-input--small" inputmode="numeric" placeholder="0" aria-label="Quantity of {{ $item['code'] }}" wire:model.live.debounce.400ms="stockInputs.{{ $item['id'] }}.qty"></td>
                                        <td class="ej-ob-right"><input class="ej-ob-input ej-ob-input--grams" inputmode="decimal" placeholder="0.000" aria-label="Gross weight of {{ $item['code'] }}" wire:model.live.debounce.400ms="stockInputs.{{ $item['id'] }}.gweight"></td>
                                    @endif
                                    <td class="ej-ob-right ej-ob-num">{{ $line ? $grams($line['pweight']) : '—' }}</td>
                                    <td class="ej-ob-right"><input class="ej-ob-input ej-ob-input--small" inputmode="decimal" placeholder="0.00" aria-label="Making per gram of {{ $item['code'] }}" wire:model.live.debounce.400ms="stockInputs.{{ $item['id'] }}.making"></td>
                                    <td class="ej-ob-right ej-ob-num">{{ $line ? $money($line['totalmaking']) : '—' }}</td>
                                </tr>
                            @endforeach
                        @empty
                            <tr><td colspan="8" class="ej-ob-empty">No items of the metals {{ $branchName }} trades{{ $this->search !== '' ? ' match' : '' }}.</td></tr>
                        @endforelse
                    </tbody>
                </table></div>
                <p class="ej-ob-note">Opening stock is a metal opening, grouped by metal: for a barcoded item type the gross weight of each piece (one barcode per piece); for a non-barcode item its gross weight (and quantity). Pure weight = gross × purity; total making = making per gram × gross. Posting saves ONE metal opening in {{ $branchName }} dated the Opening date, from the balancing shareholder, through Open Metal (its checks, the closing date and the branch's metals). Grams of different metals are never added up.</p>
                <div class="ej-ob-post ej-ob-post--bottom"><div class="ej-ob-post-text">{{ $this->postBarHtml('stock') }}</div>{{ ($this->postAction)(['tab' => 'stock']) }}</div>
            @endif
        @endif

        {{-- ============================================================ Posted openings --}}
        @if ($this->tab === 'posted')
            @php $posted = $this->postedEntries(); @endphp
            @if (Legacy::branch() === 0 && count($branches) > 1)
                <div class="ej-ob-filter"><label class="ej-ob-field">Branch
                    <select class="ej-ob-select" wire:model.live="postedBranch" aria-label="Branch filter">
                        <option value="">All branches</option>
                        @foreach ($branches as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                    </select></label></div>
            @endif
            <div class="ej-ob-scroll"><table class="ej-ob-table" style="min-width: 960px">
                <thead><tr><th><span class="ej-pb-sr">Lines</span></th><th>Date</th><th>Reference</th><th>Description</th><th>Branch</th><th>Currency</th><th class="ej-ob-right">Amount ({{ $home }})</th><th class="ej-ob-right">Actions</th></tr></thead>
                <tbody>
                    @forelse ($posted as $e)
                        @php $open = $this->expanded === $e['reference']; @endphp
                        <tr wire:key="posted-{{ $e['reference'] }}">
                            <td style="width:1%"><button type="button" class="ej-ob-iconbtn" aria-expanded="{{ $open ? 'true' : 'false' }}" aria-label="{{ $open ? 'Hide' : 'Show' }} lines of {{ $e['reference'] }}" wire:click="toggle('{{ $e['reference'] }}')"><x-filament::icon :icon="$open ? Heroicon::OutlinedChevronDown : Heroicon::OutlinedChevronRight" class="ej-ob-ico" /></button></td>
                            <td class="ej-ob-num">{{ $e['date'] ? date('d/m/Y', strtotime($e['date'])) : '—' }}</td>
                            <td class="ej-ob-mono" style="font-weight:600;white-space:nowrap">{{ $e['reference'] }}</td>
                            <td>{{ $e['description'] }}
                                <span class="ej-ob-sub">{{ $e['type_label'] }}@if ($e['from_name'] !== '') · from {{ $e['from_name'] }}@elseif ($e['kind'] !== 'metal') · against Opening Balance Equity @endif
                                    @if (in_array($e['balanced_by'], ['equity', 'none', 'party'], true) && ! $e['partner'])<span class="ej-ob-badge ej-ob-badge--warn">{{ $e['balanced_by'] === 'none' ? 'no shareholder' : ($e['balanced_by'] === 'party' ? 'From is not a shareholder' : 'no shareholder') }}</span>@endif
                                    @if ($e['locked'])<span class="ej-ob-badge">locked</span>@endif</span></td>
                            <td>{{ $e['branch_name'] }}</td>
                            <td>{{ $e['currency_abb'] }}</td>
                            <td class="ej-ob-right">
                                @if ($e['base'] != 0){!! $this->chip($e['base'], $amt, $home) !!}@elseif ($e['metal'] === null && $e['metals'] === [])<span class="ej-ob-none">—</span>@endif
                                @if ($e['metal'] !== null)<div>{!! $this->chip($e['metal']['grams'], $wt, 'g', $e['metal']['name']) !!}</div>@endif
                                @if ($e['kind'] === 'metal' && $e['base'] == 0)<span class="ej-ob-small ej-ob-muted">{{ $money($e['amount']) }} making</span>@endif
                            </td>
                            <td class="ej-ob-right"><span class="ej-ob-actions">
                                {{ ($this->viewOpeningAction)(['ref' => $e['reference']]) }}
                                @if ($e['kind'] === 'party')
                                    {{ ($this->editPartyOpeningAction)(['id' => $e['id']]) }}
                                @elseif ($e['kind'] === 'account')
                                    {{ ($this->editAccountOpeningAction)(['id' => $e['id']]) }}
                                @else
                                    @php $editUrl = $this->metalEditUrl($e['id']); @endphp
                                    @if ($editUrl)
                                        <x-filament::button size="sm" color="gray" :icon="Heroicon::OutlinedPencilSquare" tag="a" :href="$editUrl">Edit</x-filament::button>
                                    @else
                                        <x-filament::button size="sm" color="gray" :icon="Heroicon::OutlinedPencilSquare" disabled :tooltip="$this->metalLockedTip($e['id']) ?? 'You may not edit metal openings'">Edit</x-filament::button>
                                    @endif
                                @endif
                                @if ($this->canRemove($e))
                                    {{ ($this->removeOpeningAction)(['ref' => $e['reference']]) }}
                                @endif
                            </span></td>
                        </tr>
                        @if ($open)
                            <tr class="ej-ob-detail" wire:key="posted-{{ $e['reference'] }}-lines"><td colspan="8">
                                @include('filament.pages.openings.opening-balance-lines', ['entry' => $e, 'home' => $home, 'amt' => $amt, 'wt' => $wt])
                            </td></tr>
                        @endif
                    @empty
                        <tr><td colspan="8" class="ej-ob-empty">{{ $this->postedBranch !== '' ? 'No opening balances have been posted in this branch.' : 'No opening balances have been posted yet.' }}</td></tr>
                    @endforelse
                </tbody>
            </table></div>
            <p class="ej-ob-note">View shows an opening in full. Edit opens the existing Edit Party Opening / Edit Account Opening window, or a metal opening's edit page (closed while it is locked or its pieces were sold). Delete sets a party or account opening to zero, or deletes a metal opening with its pieces; a reason is required. Every change is recorded in the audit log.</p>
        @endif

        {{-- ============================================================ Audit log --}}
        @if ($this->tab === 'audit')
            @php $audit = $svc->audit(); @endphp
            <div class="ej-ob-scroll"><table class="ej-ob-table" style="min-width: 820px">
                <thead><tr><th>When</th><th>User</th><th>Area</th><th>Action</th><th>Reference</th><th class="ej-ob-right">Amount</th></tr></thead>
                <tbody>
                    @forelse ($audit as $row)
                        <tr wire:key="audit-{{ $row['key'] }}">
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
        @endif
        </section>
    </div>

</x-filament-panels::page>
