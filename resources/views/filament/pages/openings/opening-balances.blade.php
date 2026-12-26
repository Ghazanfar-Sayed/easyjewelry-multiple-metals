{{--
  Openings > Opening Balances (App\Filament\Pages\Openings\OpeningBalances): the QuickBooks Opening Balances
  screen over the openings the app already keeps. Figures: App\Services\OpeningBalances.
  Look: the panel's standard components only, as on Trial Balance / Branch Stock / the VAT reports — x-filament::section,
  x-filament::tabs, Filament stats, x-filament::callout, badges, buttons and inputs, and the .ej-rt report tables of
  filament.pages.reports.print (which also gives the print rules). public/css/ej-opening-balances.css only lays out
  (gaps, scroll, input widths, the kind bars).
--}}
@php
    use App\Support\Legacy;
    use Filament\Schemas\Components\Section;
    use Filament\Schemas\Schema;
    use Filament\Schemas\View\Components\TextComponent;
    use Filament\Support\Icons\Heroicon;
    use Filament\Support\View\ComponentAttributeBag;
    use Filament\Widgets\StatsOverviewWidget\Stat;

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
    // Filament's responsive grid (fi-grid) and text colours, as the schema components render them
    $grid = fn (array $columns) => (new ComponentAttributeBag)->grid($columns)->class(['ej-ob-grid']);
    $span = fn (array $columns) => (new ComponentAttributeBag)->gridColumn($columns);
    $tone = fn (string $color) => (new ComponentAttributeBag)->color(TextComponent::class, $color)->class(['fi-sc-text']);
    $gridTab = ! in_array($this->tab, ['dashboard', 'posted', 'audit'], true);
@endphp

<x-filament-panels::page>
    @include('filament.pages.reports.print')
    <link rel="stylesheet" href="{{ $css('ej-opening-balances.css') }}">

    {{-- Settings --}}
    <x-filament::section aria-label="Opening balance settings">
        <div {{ $grid(['default' => 1, 'md' => 2, 'xl' => 4]) }}>
            <x-filament-forms::field-wrapper label="Branch" id="ob-branch" :has-errors="false">
                <x-filament::input.wrapper :disabled="count($branches) < 2">
                    <x-filament::input.select id="ob-branch" wire:model.live="branch" :disabled="count($branches) < 2" aria-label="Branch">
                        @foreach ($branches as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </x-filament-forms::field-wrapper>

            <x-filament-forms::field-wrapper label="Opening date" id="ob-date" :has-errors="false">
                <x-filament::input.wrapper>
                    <x-filament::input type="date" id="ob-date" wire:model.live="date" aria-label="Opening date" />
                </x-filament::input.wrapper>
                <span class="fi-sc-text">Kept as an account's "As of" and a metal opening's date.</span>
            </x-filament-forms::field-wrapper>

            <div {{ $span(['default' => 1, 'md' => 2, 'xl' => 2]) }}>
                <x-filament-forms::field-wrapper label="Balancing shareholder" id="ob-shareholder" :has-errors="false">
                    @if ($shareholders !== [])
                        <x-filament::input.wrapper>
                            <x-filament::input.select id="ob-shareholder" wire:model.live="shareholder" aria-label="Balancing shareholder">
                                @foreach ($shareholders as $id => $name)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                    @else
                        <span {{ $tone('danger') }}>{{ $branchName }} has no shareholder (a party of a partner type).</span>
                    @endif
                    <span class="fi-sc-text">Every opening balance is balanced against this shareholder, in {{ $branchName }}. A shareholder's own opening goes to Opening Balance Equity.</span>
                </x-filament-forms::field-wrapper>
            </div>
        </div>
    </x-filament::section>

    {{-- Tabs --}}
    <x-filament::tabs aria-label="Opening balance sections">
        @foreach ($tabNames as $id => $label)
            <x-filament::tabs.item :active="$this->tab === $id" wire:click="setTab('{{ $id }}')">{{ $label }}</x-filament::tabs.item>
        @endforeach
    </x-filament::tabs>

    @php
        if ($this->tab === 'dashboard') {
            $audit = $svc->audit();
            $a = $svc->analysis($entries, $audit);
            $t = $a['totals'];
            $reports = $this->reports();
            $summaryUrl = $reports[0]['url'] ?? null;
            $heading = 'Opening balances at a glance';
            $description = $t['documents'] > 0
                ? $t['documents'].' posted '.($t['documents'] === 1 ? 'opening' : 'openings')
                    .($t['first_date'] ? ', dated '.date('d/m/Y', strtotime($t['first_date'])).($t['last_date'] !== $t['first_date'] ? ' to '.date('d/m/Y', strtotime($t['last_date'])) : '') : '')
                    .' · amounts in '.$home.' at today\'s rates (as the Trial Balance values them), '.(Legacy::branch() === 0 ? 'every branch' : $branchName)
                : 'Nothing has been posted yet. Enter the opening amounts in the Accounts, Parties and Stock tabs.';
        } else {
            $heading = $tabNames[$this->tab];
            $description = null;
        }
    @endphp

    <x-filament::section :heading="$heading" :description="$description" role="tabpanel" aria-label="{{ $this::TABS[$this->tab] }}">
        <x-slot name="afterHeader">
            <div class="ej-ob-tools">
                @if ($gridTab)
                    <x-filament::input.wrapper :prefix-icon="Heroicon::OutlinedMagnifyingGlass">
                        <x-filament::input type="search" placeholder="Search…" aria-label="Search" wire:model.live.debounce.300ms="search" />
                    </x-filament::input.wrapper>
                @endif
                @if ($this->tab === 'posted' && Legacy::branch() === 0 && count($branches) > 1)
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="postedBranch" aria-label="Branch filter">
                            <option value="">All branches</option>
                            @foreach ($branches as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                @endif
                @if ($this->tab === 'dashboard')
                    @if ($summaryUrl)
                        <x-filament::button color="gray" :icon="Heroicon::OutlinedDocumentChartBar" tag="a" :href="$summaryUrl">Summary report</x-filament::button>
                    @else
                        <x-filament::button color="gray" :icon="Heroicon::OutlinedDocumentChartBar" disabled tooltip="The opening balance reports come in a later phase">Summary report</x-filament::button>
                    @endif
                @endif
                <x-filament::button color="gray" :icon="Heroicon::OutlinedArrowPath" wire:click="$refresh">Refresh</x-filament::button>
            </div>
        </x-slot>

        {{-- ============================================================ Dashboard --}}
        @if ($this->tab === 'dashboard')
            @php
                $largestBar = max(1, ...array_map(fn ($c) => max($c['debit'], $c['credit']), $a['categories'] ?: [['debit' => 0, 'credit' => 0]]));
                $alert = $t['documents'] && ! $t['clean'];
                $tiles = [
                    ['success', Heroicon::OutlinedBanknotes, 'Opening debits', $money($t['debit']), 'Bank, parties who owe us, stock making and other assets', 'posted'],
                    ['danger', Heroicon::OutlinedBuildingLibrary, 'Opening credits', $money($t['credit']), 'Parties we owe, loans, liabilities', 'posted'],
                    [$alert ? 'warning' : 'info', Heroicon::OutlinedScale, 'Shareholders\' side', $money($t['shareholders']), $t['documents'] ? ($t['clean'] ? 'Matches debits less credits' : 'Openings without a shareholder: see above') : 'The other side of every opening', 'posted'],
                    ['success', Heroicon::OutlinedUsers, 'Parties owe us', $money($t['receivable']), $t['receivable_parties'].' '.($t['receivable_parties'] === 1 ? 'party' : 'parties').' with a debit opening', 'parties'],
                    ['danger', Heroicon::OutlinedTruck, 'We owe parties', $money($t['payable']), $t['payable_parties'].' '.($t['payable_parties'] === 1 ? 'party' : 'parties').' with a credit opening', 'parties'],
                    ['gray', Heroicon::OutlinedCube, 'Opening stock', $money($t['stock_making']), (int) $t['stock_pieces'].' pcs in '.$t['metal_openings'].' metal '.($t['metal_openings'] === 1 ? 'opening' : 'openings').' · making', 'stock'],
                ];
                $stats = Schema::make($this)->components([
                    Section::make()
                        ->schema(array_map(fn (array $tile) => Stat::make($tile[2], $tile[3])
                            ->icon($tile[1])
                            ->description($tile[4])
                            ->descriptionIcon($tile[0] === 'warning' ? Heroicon::OutlinedExclamationTriangle : null)
                            ->color($tile[0])
                            ->extraAttributes([
                                'wire:click' => "setTab('".$tile[5]."')",
                                'role' => 'button',
                                'tabindex' => '0',
                                'title' => 'Open '.$this::TABS[$tile[5]],
                                'class' => 'ej-ob-tile',
                            ]), $tiles))
                        ->columns(['default' => 1, 'sm' => 2, 'lg' => 3, '2xl' => 6])
                        ->contained(false)
                        ->gridContainer(),
                ]);
            @endphp
            <div class="ej-ob-stack">
                @if ($t['documents'] > 0)
                    @php $warn = ! $t['clean'] || $t['no_shareholder'] > 0; @endphp
                    <x-filament::callout role="status" :color="$warn ? 'warning' : 'success'" :icon="$warn ? Heroicon::OutlinedExclamationTriangle : Heroicon::OutlinedCheckCircle">
                        <x-slot name="description">
                            @if ($t['balanced'])
                                The openings balance: debits of <strong>{{ $money($t['debit']) }}</strong> less credits of <strong>{{ $money($t['credit']) }}</strong> equal the <strong>{{ $money($t['shareholders']) }}</strong> credited to the shareholders{{ round($t['equity'], $amt) != 0 ? ' and the '.$money($t['equity']).' in Opening Balance Equity' : '' }}.
                            @else
                                Debits less credits ({{ $money($t['net']) }}) do not equal the shareholders' side ({{ $money($t['shareholders']) }}). Check the Posted openings.
                            @endif
                        </x-slot>
                        @if ($warn || round($t['own_capital'], $amt) != 0)
                            <x-slot name="footer"><div class="fi-callout-description">
                            @if ($warn)
                                <ul>
                                    @if ($t['from_less']['count'] > 0)
                                        <li>· {{ $t['from_less']['count'] }} {{ $t['from_less']['count'] === 1 ? 'opening names' : 'openings name' }} no shareholder: {{ $money(abs($t['from_less']['amount'])) }} goes to Opening Balance Equity in the Trial Balance. Edit {{ $t['from_less']['count'] === 1 ? 'it' : 'them' }} to name one.</li>
                                    @endif
                                    @if ($t['other_party']['count'] > 0)
                                        <li>· {{ $t['other_party']['count'] }} {{ $t['other_party']['count'] === 1 ? 'opening is' : 'openings are' }} balanced against a party that is not a shareholder ({{ $money(abs($t['other_party']['amount'])) }}).</li>
                                    @endif
                                    @if ($t['no_shareholder'] > 0)
                                        <li>· {{ $t['no_shareholder'] }} metal {{ $t['no_shareholder'] === 1 ? 'opening has' : 'openings have' }} no shareholder: {{ $t['no_shareholder'] === 1 ? 'its' : 'their' }} making is not in the Trial Balance.</li>
                                    @endif
                                </ul>
                            @endif
                            @if (round($t['own_capital'], $amt) != 0)
                                <p>Shareholders' own openings ({{ $money(abs($t['own_capital'])) }}) are balanced against Opening Balance Equity, as in the Trial Balance.</p>
                            @endif
                            </div></x-slot>
                        @endif
                    </x-filament::callout>
                @endif

                <div aria-label="Opening balance totals" class="fi-wi-stats-overview">{{ $stats }}</div>

                @if ($a['stock_metals'] !== [] || $a['party_metals'] !== [])
                    <div class="ej-ob-scroll" aria-label="Opening grams per metal">
                        <table class="ej-rt">
                            <thead><tr><th>Metal</th><th class="num">Gross in stock</th><th class="num">Pure</th><th class="num">Pieces · making</th><th class="num">Parties owe us</th><th class="num">We owe parties</th></tr></thead>
                            <tbody>
                                @foreach (array_unique(array_merge(array_keys($a['stock_metals']), array_keys($a['party_metals']))) as $metal)
                                    @php $s = $a['stock_metals'][$metal] ?? null; $p = $a['party_metals'][$metal] ?? null; @endphp
                                    <tr>
                                        <td><b>{{ $s['name'] ?? $p['name'] }}</b></td>
                                        <td class="num">{{ $s ? $grams($s['gweight']) : '—' }}</td>
                                        <td class="num">{{ $s ? $grams($s['pweight']) : '—' }}</td>
                                        <td class="num">{{ $s ? (int) $s['quantity'].' · '.$money($s['making']) : '—' }}</td>
                                        <td class="num">@if ($p && $p['receive'] != 0)<span {{ $tone('success') }}>{{ $grams($p['receive']) }}</span>@else — @endif</td>
                                        <td class="num">@if ($p && $p['pay'] != 0)<span {{ $tone('danger') }}>{{ $grams($p['pay']) }}</span>@else — @endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                <div {{ $grid(['default' => 1, 'xl' => 2]) }}>
                    <x-filament::section heading="By kind of balance" description="Debits in green, credits in red; the bars compare the kinds with each other. Stock is the making of the metal openings (their grams are above, per metal)." secondary aria-label="Openings by kind of balance">
                        <div class="ej-ob-stack">
                            @forelse ($a['categories'] as $c)
                                <div>
                                    <div class="ej-ob-pair" style="justify-content: space-between"><span>{{ $c['label'] }}</span>
                                        <span class="fi-sc-text">@if ($c['debit'])Dr {{ $money($c['debit']) }}@endif @if ($c['debit'] && $c['credit']) · @endif @if ($c['credit'])Cr {{ $money($c['credit']) }}@endif</span></div>
                                    <div class="ej-ob-bars" aria-hidden="true">
                                        @if ($c['debit'] > 0)<span class="ej-ob-bar-dr" style="width: {{ max(1.5, $c['debit'] / $largestBar * 100) }}%"></span>@endif
                                        @if ($c['credit'] > 0)<span class="ej-ob-bar-cr" style="width: {{ max(1.5, $c['credit'] / $largestBar * 100) }}%"></span>@endif
                                    </div>
                                </div>
                            @empty
                                <span class="fi-sc-text">No openings posted yet.</span>
                            @endforelse
                        </div>
                    </x-filament::section>
                    <x-filament::section heading="Largest opening balances" description="Accounts and parties, largest first. Check these against the old system." secondary aria-label="Largest opening balances">
                        <table class="ej-rt"><tbody>
                            @forelse ($a['largest'] as $row)
                                <tr><td>{{ $row['name'] }}<br><span class="fi-sc-text">{{ $row['kind'] }}</span></td>
                                    <td class="num">{!! $this->chip($row['net'], $amt, $home) !!}</td></tr>
                            @empty
                                <tr><td><span class="fi-sc-text">No account or party openings yet.</span></td></tr>
                            @endforelse
                        </tbody></table>
                    </x-filament::section>
                </div>

                <div {{ $grid(['default' => 1, 'md' => 2, 'xl' => 3]) }}>
                    <x-filament::section heading="By branch" secondary aria-label="Openings by branch">
                        <table class="ej-rt"><tbody>
                            @forelse ($a['branches'] as $row)
                                <tr><td>{{ $row['name'] }}<br><span class="fi-sc-text">{{ $row['documents'] }} {{ $row['documents'] === 1 ? 'opening' : 'openings' }}</span></td><td class="num">{{ $money($row['amount']) }}</td></tr>
                            @empty
                                <tr><td>—</td></tr>
                            @endforelse
                        </tbody></table>
                    </x-filament::section>
                    <x-filament::section heading="By currency entered" :description="$home.' value of the openings entered in each currency (a metal opening: its making).'" secondary aria-label="Openings by currency">
                        <table class="ej-rt"><tbody>
                            @forelse ($a['currencies'] as $row)
                                <tr><td>{{ $row['currency'] }}<br><span class="fi-sc-text">{{ $row['documents'] }} {{ $row['documents'] === 1 ? 'opening' : 'openings' }}</span></td><td class="num">{{ $money($row['amount']) }}</td></tr>
                            @empty
                                <tr><td>—</td></tr>
                            @endforelse
                        </tbody></table>
                    </x-filament::section>
                    <x-filament::section heading="Recent changes" secondary aria-label="Recent changes">
                        <x-slot name="afterHeader">
                            <x-filament::link tag="button" wire:click="setTab('audit')">Audit log</x-filament::link>
                        </x-slot>
                        <table class="ej-rt"><tbody>
                            @forelse ($a['recent'] as $row)
                                <tr><td><b>{{ $row['reference'] }}</b> {{ $row['action'] }}@if ($row['amount'] !== null) · {{ $row['unit'] }} {{ number_format($row['amount'], $amt) }}@endif
                                    <br><span class="fi-sc-text">{{ $row['name'] }} · {{ $row['user'] ?: '—' }} · {{ date('d/m/Y H:i', strtotime($row['at'])) }}</span></td></tr>
                            @empty
                                <tr><td><span class="fi-sc-text">No changes recorded yet.</span></td></tr>
                            @endforelse
                        </tbody></table>
                    </x-filament::section>
                </div>

                @if ($a['shareholders'] !== [])
                    <x-filament::section heading="The shareholders' side" description="What the openings credit (or debit) to each shareholder named in their From." secondary aria-label="The shareholders' side">
                        <table class="ej-rt"><tbody>
                            @foreach ($a['shareholders'] as $row)
                                <tr><td>{{ $row['name'] }}<br><span class="fi-sc-text">{{ $row['branch_name'] }} · {{ $row['openings'] }} {{ $row['openings'] === 1 ? 'opening' : 'openings' }}</span></td>
                                    <td class="num">{!! $this->chip(-$row['net'], $amt, $home) !!}</td></tr>
                            @endforeach
                        </tbody></table>
                    </x-filament::section>
                @endif

                <x-filament::section heading="Reports" description="Each opens with dates, search, totals, print and export. Each card opens its report." secondary aria-label="Opening balance reports">
                    <x-slot name="afterHeader">
                        <x-filament::link tag="button" wire:click="setTab('posted')">Posted openings</x-filament::link>
                    </x-slot>
                    <table class="ej-rt"><tbody>
                        @foreach ($reports as $r)
                            <tr>
                                <td>
                                    @if ($r['url'])
                                        <x-filament::link :href="$r['url']" :icon="Heroicon::OutlinedDocumentChartBar">{{ $r['title'] }}</x-filament::link>
                                    @else
                                        <span title="Comes in a later phase">{{ $r['title'] }}</span>
                                    @endif
                                </td>
                                <td><span class="fi-sc-text">{{ $r['description'] }}@unless ($r['url']) · <em>soon</em>@endunless</span></td>
                            </tr>
                        @endforeach
                    </tbody></table>
                </x-filament::section>
            </div>
        @endif

        {{-- ============================================================ Accounts --}}
        @if ($this->tab === 'accounts')
            @if (! $this::canAccounts())
                <span class="fi-sc-text">Account openings need the Account Openings page in your role.</span>
            @else
                @php $rows = $this->accountRows(); $off = ! $this::canPostAccounts(); @endphp
                <div class="ej-ob-stack">
                    <x-filament::callout color="info"><x-slot name="footer"><div>{{ $this->postBarHtml('accounts') }}</div></x-slot><x-slot name="controls">{{ ($this->postAction)(['tab' => 'accounts']) }}</x-slot></x-filament::callout>
                    <div class="ej-ob-scroll"><table class="ej-rt">
                        <thead><tr><th>Account</th><th>Type</th><th>Currency</th><th class="num">Current opening</th><th class="num">Opening debit</th><th class="num">Opening credit</th></tr></thead>
                        <tbody>
                            @forelse ($rows as $row)
                                <tr wire:key="acc-{{ $row['key'] }}">
                                    <td>{{ $row['name'] }}@if ($row['code'] !== '')<br><span class="fi-sc-text">{{ $row['code'] }}</span>@endif</td>
                                    <td>{{ $row['type'] }}</td>
                                    <td>{{ $row['currency'] }}</td>
                                    <td class="num">{!! $this->chip($row['current'], $amt, $row['currency']) !!}</td>
                                    <td class="num"><div @class(['fi-input-wrp', 'fi-disabled' => $off])><div class="fi-input-wrp-content-ctn"><input class="fi-input" inputmode="decimal" placeholder="0.00" aria-label="Opening debit for {{ $row['name'] }}" wire:model.live.debounce.400ms="accountInputs.{{ $row['key'] }}.debit" @disabled($off)></div></div></td>
                                    <td class="num"><div @class(['fi-input-wrp', 'fi-disabled' => $off])><div class="fi-input-wrp-content-ctn"><input class="fi-input" inputmode="decimal" placeholder="0.00" aria-label="Opening credit for {{ $row['name'] }}" wire:model.live.debounce.400ms="accountInputs.{{ $row['key'] }}.credit" @disabled($off)></div></div></td>
                                </tr>
                            @empty
                                <tr><td colspan="6">No accounts match.</td></tr>
                            @endforelse
                        </tbody>
                    </table></div>
                    <span class="fi-sc-text">Balance-sheet accounts only (Bank, Cash, assets, liabilities, loans) and any account that already has an opening: party balances are entered on the Parties tab, and stock by item. Assets and bank balances are normally debits; liabilities and loans are credits. A shareholder row is the partner's own opening, kept on the party. Each amount replaces the opening saved on the account, "As of" the Opening date, from the balancing shareholder — what Edit Account Opening saves.</span>
                    <x-filament::callout color="info"><x-slot name="footer"><div>{{ $this->postBarHtml('accounts') }}</div></x-slot><x-slot name="controls">{{ ($this->postAction)(['tab' => 'accounts']) }}</x-slot></x-filament::callout>
                </div>
            @endif
        @endif

        {{-- ============================================================ Parties --}}
        @if ($this->tab === 'parties')
            @if (! $this::canParties())
                <span class="fi-sc-text">Party openings need the Party Openings page in your role.</span>
            @else
                @php $parties = $this->partyRows(); $metalOptions = $this->metalOptions(); $off = ! $this::canPostParties(); @endphp
                <div class="ej-ob-stack">
                    <x-filament::callout color="info"><x-slot name="footer"><div>{{ $this->postBarHtml('parties') }}</div></x-slot><x-slot name="controls">{{ ($this->postAction)(['tab' => 'parties']) }}</x-slot></x-filament::callout>
                    <div class="ej-ob-scroll"><table class="ej-rt">
                        <thead><tr>
                            <th>Party</th><th>Party type</th><th>Branch</th><th>Currency</th><th class="num">Current opening</th>
                            <th class="num">Owes us</th><th class="num">We owe</th>
                            <th class="num">Metal owes us</th><th class="num">Metal we owe</th><th>Metal</th>
                        </tr></thead>
                        <tbody>
                            @forelse ($parties['rows'] as $row)
                                @php
                                    $fields = [
                                        'debit' => ['0.00', 'Opening amount '.$row['name'].' owes us'],
                                        'credit' => ['0.00', 'Opening amount we owe '.$row['name']],
                                        'metal_debit' => ['0.000 g', 'Metal in grams '.$row['name'].' owes us'],
                                        'metal_credit' => ['0.000 g', 'Metal in grams we owe '.$row['name']],
                                    ];
                                @endphp
                                <tr wire:key="parties-{{ $row['id'] }}">
                                    <td>{{ $row['name'] }}@if ($row['contact'] !== '')<br><span class="fi-sc-text">{{ $row['contact'] }}</span>@endif</td>
                                    <td>{{ $row['type'] }}</td>
                                    <td>{{ $branchName }}</td>
                                    <td>{{ $row['currency'] }}</td>
                                    <td class="num">
                                        @if (round($row['money'], $amt) != 0 || round($row['grams'], $wt) == 0){!! $this->chip($row['money'], $amt, $row['currency']) !!}@endif
                                        @if (round($row['grams'], $wt) != 0)<div>{!! $this->chip($row['grams'], $wt, 'g', $row['metal_name']) !!}</div>@endif
                                    </td>
                                    @foreach ($fields as $field => [$placeholder, $label])
                                        <td class="num"><div @class(['fi-input-wrp', 'fi-disabled' => $off])><div class="fi-input-wrp-content-ctn"><input class="fi-input" inputmode="decimal" placeholder="{{ $placeholder }}" aria-label="{{ $label }}" wire:model.live.debounce.400ms="partyInputs.{{ $row['id'] }}.{{ $field }}" @disabled($off)></div></div></td>
                                    @endforeach
                                    <td><div @class(['fi-input-wrp', 'fi-disabled' => $off])><div class="fi-input-wrp-content-ctn"><select class="fi-select-input" aria-label="Metal for {{ $row['name'] }}" wire:model.live="partyInputs.{{ $row['id'] }}.metal_type" @disabled($off)>
                                        @foreach ($metalOptions as $id => $name)
                                            <option value="{{ $id }}">{{ $name }}</option>
                                        @endforeach
                                    </select></div></div></td>
                                </tr>
                            @empty
                                <tr><td colspan="10">No parties match.</td></tr>
                            @endforelse
                        </tbody>
                    </table></div>
                    <span class="fi-sc-text">
                        @if ($parties['total'] > count($parties['rows']))<strong>Showing {{ count($parties['rows']) }} of {{ $parties['total'] }} parties — search to find the others.</strong> @endif
                        Every party of every party type is here (the app has no customer / vendor flag: a jeweller buys from and sells to the same party). "Owes us" debits the party and credits the balancing shareholder; "We owe" credits the party and debits the shareholder.
                        Amounts are in the party's own currency; the metal is in grams of ONE metal per party (its metal opening). Each figure replaces the party's opening (a pair left empty keeps it; 0 clears it) — what Edit Party Opening saves.
                    </span>
                    <x-filament::callout color="info"><x-slot name="footer"><div>{{ $this->postBarHtml('parties') }}</div></x-slot><x-slot name="controls">{{ ($this->postAction)(['tab' => 'parties']) }}</x-slot></x-filament::callout>
                </div>
            @endif
        @endif

        {{-- ============================================================ Stock --}}
        @if ($this->tab === 'stock')
            @if (! $this::canStock())
                <span class="fi-sc-text">Opening stock is a metal opening (Open Metal), so it needs the right to enter Open Metal. Ask an administrator, or use Openings &gt; View Openings.</span>
            @else
                @php $groups = $this->stockGroups(); $typedStock = $this->typedStock(); $typedBy = collect($typedStock['lines'])->keyBy('item_id'); $fix = (int) $this->stockType === \App\Support\OpeningPricing::FIX; @endphp
                <div class="ej-ob-stack">
                    {{-- Fix / Unfix, Hedge and the Rate (Ounce) of the opening stock, as on Open Metal (App\Support\OpeningPricing) --}}
                    <x-filament::section secondary compact aria-label="Opening stock pricing">
                        <div {{ $grid(['default' => 1, 'sm' => 2, 'xl' => 4]) }}>
                            <x-filament-forms::field-wrapper label="Type" id="ob-stock-type" :has-errors="false">
                                <x-filament::input.wrapper>
                                    <x-filament::input.select id="ob-stock-type" wire:model.live="stockType" aria-label="Fix or Unfix">
                                        @foreach (\App\Support\OpeningPricing::TYPES as $value => $label)
                                            <option value="{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </x-filament::input.select>
                                </x-filament::input.wrapper>
                                <span class="fi-sc-text">{{ $fix ? 'Fix: priced at the rate, the shareholder is owed money, no grams.' : 'Unfix: the shareholder is owed the grams and the making.' }}</span>
                            </x-filament-forms::field-wrapper>
                            @if (! $fix)
                                <x-filament-forms::field-wrapper label="Hedge" id="ob-stock-hedge" :has-errors="false">
                                    <x-filament::input.wrapper>
                                        <x-filament::input.select id="ob-stock-hedge" wire:model.live="stockHedge" aria-label="Hedge">
                                            @foreach (\App\Support\OpeningPricing::HEDGES as $value => $label)
                                                <option value="{{ $value }}">{{ $label }}</option>
                                            @endforeach
                                        </x-filament::input.select>
                                    </x-filament::input.wrapper>
                                    <span class="fi-sc-text">Hedge: one fixing per metal fixes the grams into money.</span>
                                </x-filament-forms::field-wrapper>
                            @endif
                            @if ($this->stockPriced())
                                <x-filament-forms::field-wrapper label="Rate (Ounce) $" id="ob-stock-rate" :has-errors="false">
                                    <x-filament::input.wrapper>
                                        <x-filament::input id="ob-stock-rate" inputmode="decimal" wire:model.live.debounce.500ms="stockRate" aria-label="Rate (Ounce)" />
                                    </x-filament::input.wrapper>
                                    <span class="fi-sc-text">Rate (g) AED {{ number_format(\App\Filament\Support\BillMath::gramRateFromOzRate($this->stockRate, cfg('usd_aed_rate')), (int) cfg('exchange_rate_accuracy', 4)) }}</span>
                                    <span class="fi-sc-text">Gold at this rate per pure gram; other metals at their Metal Types rate.</span>
                                </x-filament-forms::field-wrapper>
                            @endif
                        </div>
                    </x-filament::section>
                    <x-filament::callout color="info"><x-slot name="footer"><div>{{ $this->postBarHtml('stock') }}</div></x-slot><x-slot name="controls">{{ ($this->postAction)(['tab' => 'stock']) }}</x-slot></x-filament::callout>
                    <div class="ej-ob-scroll"><table class="ej-rt" style="min-width: 1040px">
                        <thead><tr>
                            <th>Item</th><th class="num">In stock now</th><th class="num">Purity</th>
                            <th class="num">Pieces (g each) / Qty</th><th class="num">Gross g</th><th class="num">Pure g</th>
                            <th class="num">Making / g</th><th class="num">Total making</th>
                        </tr></thead>
                        <tbody>
                            @forelse ($groups as $metal => $group)
                                @php $gm = $typedStock['metals'][$metal] ?? null; @endphp
                                <tr class="ej-rt-section" wire:key="metal-{{ $metal }}"><td colspan="8">{{ $group['name'] }} <span class="fi-sc-text">· {{ count($group['items']) }} {{ count($group['items']) === 1 ? 'item' : 'items' }}</span>
                                    @if ($gm)<x-filament::badge color="success" size="sm" style="display:inline-flex">{{ $grams($gm['gweight']) }} · pure {{ $grams($gm['pweight']) }}</x-filament::badge>@endif</td></tr>
                                @foreach ($group['items'] as $item)
                                    @php $line = $typedBy[$item['id']] ?? null; @endphp
                                    <tr wire:key="stock-{{ $item['id'] }}">
                                        <td><b>{{ $item['code'] }}</b><br><span class="fi-sc-text">{{ $item['description'] }} · {{ $item['barcoded'] ? 'Barcoded pieces' : 'Non-barcode weight' }}</span></td>
                                        <td class="num"><span class="fi-sc-text">{{ $item['barcoded'] ? (int) $item['stock_qty'].' pcs · ' : '' }}{{ $grams($item['stock_g']) }}</span></td>
                                        <td class="num"><div class="fi-input-wrp"><div class="fi-input-wrp-content-ctn"><input class="fi-input" inputmode="decimal" placeholder="{{ rtrim(rtrim(number_format($item['purity'], 4, '.', ''), '0'), '.') }}" aria-label="Purity of {{ $item['code'] }}" wire:model.live.debounce.400ms="stockInputs.{{ $item['id'] }}.purity"></div></div></td>
                                        @if ($item['barcoded'])
                                            <td class="num"><div class="fi-input-wrp ej-ob-wide"><div class="fi-input-wrp-content-ctn"><input class="fi-input" placeholder="e.g. 5.2, 6.1" aria-label="Gross weight of each piece of {{ $item['code'] }}" wire:model.live.debounce.500ms="stockInputs.{{ $item['id'] }}.weights"></div></div></td>
                                            <td class="num">{{ $line ? $grams($line['gweight']) : '—' }}</td>
                                        @else
                                            <td class="num"><div class="fi-input-wrp"><div class="fi-input-wrp-content-ctn"><input class="fi-input" inputmode="numeric" placeholder="0" aria-label="Quantity of {{ $item['code'] }}" wire:model.live.debounce.400ms="stockInputs.{{ $item['id'] }}.qty"></div></div></td>
                                            <td class="num"><div class="fi-input-wrp"><div class="fi-input-wrp-content-ctn"><input class="fi-input" inputmode="decimal" placeholder="0.000" aria-label="Gross weight of {{ $item['code'] }}" wire:model.live.debounce.400ms="stockInputs.{{ $item['id'] }}.gweight"></div></div></td>
                                        @endif
                                        <td class="num">{{ $line ? $grams($line['pweight']) : '—' }}</td>
                                        <td class="num"><div class="fi-input-wrp"><div class="fi-input-wrp-content-ctn"><input class="fi-input" inputmode="decimal" placeholder="0.00" aria-label="Making per gram of {{ $item['code'] }}" wire:model.live.debounce.400ms="stockInputs.{{ $item['id'] }}.making"></div></div></td>
                                        <td class="num">{{ $line ? $money($line['totalmaking']) : '—' }}</td>
                                    </tr>
                                @endforeach
                            @empty
                                <tr><td colspan="8">No items of the metals {{ $branchName }} trades{{ $this->search !== '' ? ' match' : '' }}.</td></tr>
                            @endforelse
                        </tbody>
                    </table></div>
                    <span class="fi-sc-text">Opening stock is a metal opening, grouped by metal: for a barcoded item type the gross weight of each piece (one barcode per piece); for a non-barcode item its gross weight (and quantity). Pure weight = gross × purity; total making = making per gram × gross. Posting saves ONE metal opening in {{ $branchName }} dated the Opening date, from the balancing shareholder, through Open Metal (its checks, the closing date and the branch's metals). Grams of different metals are never added up.</span>
                    <x-filament::callout color="info"><x-slot name="footer"><div>{{ $this->postBarHtml('stock') }}</div></x-slot><x-slot name="controls">{{ ($this->postAction)(['tab' => 'stock']) }}</x-slot></x-filament::callout>
                </div>
            @endif
        @endif

        {{-- ============================================================ Posted openings --}}
        @if ($this->tab === 'posted')
            @php $posted = $this->postedEntries(); @endphp
            <div class="ej-ob-stack">
                <div class="ej-ob-scroll"><table class="ej-rt" style="min-width: 960px">
                    <thead><tr><th><span class="fi-sr-only">Lines</span></th><th>Date</th><th>Reference</th><th>Description</th><th>Branch</th><th>Currency</th><th class="num">Amount ({{ $home }})</th><th class="num ej-ob-actions">Actions</th></tr></thead>
                    <tbody>
                        @forelse ($posted as $e)
                            @php $open = $this->expanded === $e['reference']; @endphp
                            <tr wire:key="posted-{{ $e['reference'] }}">
                                <td style="width:1%"><x-filament::icon-button color="gray" :icon="$open ? Heroicon::OutlinedChevronDown : Heroicon::OutlinedChevronRight" aria-expanded="{{ $open ? 'true' : 'false' }}" :label="($open ? 'Hide' : 'Show').' lines of '.$e['reference']" wire:click="toggle('{{ $e['reference'] }}')" /></td>
                                <td style="white-space:nowrap">{{ $e['date'] ? date('d/m/Y', strtotime($e['date'])) : '—' }}</td>
                                <td style="white-space:nowrap"><b>{{ $e['reference'] }}</b></td>
                                <td>{{ $e['description'] }}
                                    <br><span class="fi-sc-text">{{ $e['type_label'] }}@if ($e['from_name'] !== '') · from {{ $e['from_name'] }}@elseif ($e['kind'] !== 'metal') · against Opening Balance Equity @endif</span>
                                    @if (in_array($e['balanced_by'], ['equity', 'none', 'party'], true) && ! $e['partner'])<x-filament::badge color="warning" size="sm" style="display:inline-flex">{{ $e['balanced_by'] === 'none' ? 'no shareholder' : ($e['balanced_by'] === 'party' ? 'From is not a shareholder' : 'no shareholder') }}</x-filament::badge>@endif
                                    @if ($e['locked'])<x-filament::badge color="gray" size="sm" style="display:inline-flex">locked</x-filament::badge>@endif</td>
                                <td>{{ $e['branch_name'] }}</td>
                                <td>{{ $e['currency_abb'] }}</td>
                                <td class="num">
                                    @if ($e['base'] != 0){!! $this->chip($e['base'], $amt, $home) !!}@elseif ($e['metal'] === null && $e['metals'] === [])<span class="fi-sc-text">—</span>@endif
                                    @if ($e['metal'] !== null)<div>{!! $this->chip($e['metal']['grams'], $wt, 'g', $e['metal']['name']) !!}</div>@endif
                                    @if ($e['kind'] === 'metal' && $e['base'] == 0)<span class="fi-sc-text">{{ $money($e['amount']) }} making</span>@endif
                                </td>
                                <td class="num ej-ob-actions"><div class="ej-ob-tools" style="justify-content:flex-end; flex-wrap:nowrap">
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
                                        @php $removeBlock = $this->removeBlock($e); @endphp
                                        @if ($removeBlock === null)
                                            {{ ($this->removeOpeningAction)(['ref' => $e['reference']]) }}
                                        @else
                                            {{-- cannot be deleted now: the button stays, disabled, with why (hover / focus) --}}
                                            <x-filament::button size="sm" color="danger" outlined :icon="Heroicon::OutlinedTrash" disabled :tooltip="$removeBlock" aria-label="Delete {{ $e['reference'] }}: {{ $removeBlock }}">Delete</x-filament::button>
                                        @endif
                                    @endif
                                </div></td>
                            </tr>
                            @if ($open)
                                <tr wire:key="posted-{{ $e['reference'] }}-lines"><td colspan="8">
                                    @include('filament.pages.openings.opening-balance-lines', ['entry' => $e, 'home' => $home, 'amt' => $amt, 'wt' => $wt])
                                </td></tr>
                            @endif
                        @empty
                            <tr><td colspan="8">{{ $this->postedBranch !== '' ? 'No opening balances have been posted in this branch.' : 'No opening balances have been posted yet.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table></div>
                <span class="fi-sc-text">View shows an opening in full. Edit opens the existing Edit Party Opening / Edit Account Opening window, or a metal opening's edit page (closed while it is locked or its pieces were sold). Delete sets a party or account opening to zero, or deletes a metal opening with its pieces; a reason is required. A greyed-out Delete says why when you point at it (locked stock, pieces already sold, a closed period, or another user has it open). Every change is recorded in the audit log.</span>
            </div>
        @endif

        {{-- ============================================================ Audit log --}}
        @if ($this->tab === 'audit')
            @php $audit = $svc->audit(); @endphp
            <div class="ej-ob-scroll"><table class="ej-rt" style="min-width: 820px">
                <thead><tr><th>When</th><th>User</th><th>Area</th><th>Action</th><th>Reference</th><th class="num">Amount</th></tr></thead>
                <tbody>
                    @forelse ($audit as $row)
                        <tr wire:key="audit-{{ $row['key'] }}">
                            <td style="white-space:nowrap">{{ date('d/m/Y H:i', strtotime($row['at'])) }}</td>
                            <td>{{ $row['user'] ?: '—' }}</td>
                            <td>{{ $row['area'] }}</td>
                            <td>{{ $row['action'] }}<br><span class="fi-sc-text" title="{{ $row['summary'] }}">{{ \Illuminate\Support\Str::limit($row['summary'], 90) }}</span></td>
                            <td><b>{{ $row['reference'] }}</b><br><span class="fi-sc-text">{{ $row['name'] }}</span></td>
                            <td class="num">@if ($row['amount'] !== null){{ $row['unit'] }} {{ number_format($row['amount'], $amt) }}@else — @endif
                                @if ($row['grams'] !== null)<br><span class="fi-sc-text">pure {{ $grams($row['grams']) }}</span>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="6">Nothing recorded yet. Every opening balance posted, changed or deleted is listed here with the user and time.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
