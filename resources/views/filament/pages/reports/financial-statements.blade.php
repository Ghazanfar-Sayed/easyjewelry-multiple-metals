{{--
  "Reports > Financial Statements" (App\Filament\Pages\Reports\FinancialStatements): the filter, the
  Profit & Loss | Balance Sheet | Cash Flows | Changes in Equity tabs (?tab=), the status of the checks,
  then the open statement — or, with ?pack=1 ("Print all statements"), a cover page, a contents page and
  the four statements each on its own page.
--}}
<x-filament-panels::page>
    @include('filament.pages.reports.print')
    @include('filament.pages.reports.financial-statements.styles')

    <div class="ej-no-print">
        {{ $this->content }}
    </div>

    @php
        $fs = $this->statements();
        $tab = $this->currentTab();
        $accuracy = \App\Filament\Pages\Reports\FinancialStatements::amountAccuracy();
        // accountants' style: a negative figure in brackets
        $fmt = function (?float $v) use ($accuracy): string {
            if ($v === null || round($v, $accuracy) == 0) {
                return number_format(0, $accuracy);
            }

            return $v < 0 ? '('.number_format(-$v, $accuracy).')' : number_format($v, $accuracy);
        };
        $cls = fn (?float $v): string => ($v !== null && round($v, $accuracy) < 0) ? 'num neg' : 'num';
        $pctf = fn (?float $v): string => $v === null ? '' : number_format($v, 1).'%';
        $day = fn (?string $d): string => $d ? date('j M Y', strtotime($d)) : '';
        $link = fn (array $line): ?string => $this->link($line, $fs);
        $cmp = $fs['compare'] !== 'none' && $fs['compare_period'] !== null;
        $pctOn = (bool) $fs['percent_of_income'];
        $statements = \App\Filament\Pages\Reports\FinancialStatements::TABS;
        $tabs = \App\Filament\Pages\Reports\FinancialStatements::TAB_LABELS;
        $checks = $fs['checks'];
        $failed = array_keys(array_filter([
            'the trial balance does not balance' => ! $checks['trial_balance'],
            'the Balance Sheet does not balance' => ! $checks['balance_sheet'],
            'the cash flow does not agree with the cash and bank balances' => ! $checks['cash_flow'],
            'the closing equity does not agree with the Balance Sheet' => ! $checks['equity'],
        ]));
    @endphp

    @unless ($this->pack)
        <x-filament::tabs class="ej-no-print">
            {{-- loop variables named so they never reach the row partial's $label --}}
            @foreach ($tabs as $tabKey => $tabLabel)
                <x-filament::tabs.item :active="$tab === $tabKey" wire:click="$set('tab', '{{ $tabKey }}')">
                    {{ $tabLabel }}
                </x-filament::tabs.item>
            @endforeach
        </x-filament::tabs>
    @endunless

    <x-filament::section>
        <div class="ej-fs">
            @php
                $status = $checks['all']
                    ? '<strong>All statements agree.</strong> The trial balance and the Balance Sheet balance, the cash flow agrees with the cash and bank balances and the closing equity is the Balance Sheet\'s.'
                    : '<strong>Check the figures:</strong> '.e(implode('; ', $failed)).'.';
            @endphp

            @if ($this->pack)
                <div class="ej-fs-page ej-fs-cover">
                    <div class="ej-fs-company">{{ $fs['company'] }}</div>
                    @if (filled(cfg('trn')))<div class="ej-fs-muted">TRN {{ cfg('trn') }}</div>@endif
                    <div class="ej-fs-title">Financial Statements</div>
                    <div class="ej-fs-period">{{ $day($fs['from']) }} – {{ $day($fs['to']) }}</div>
                    <div class="ej-fs-muted">{{ $fs['branch'] }}</div>
                    @if ($cmp)<div class="ej-fs-muted">Compared with {{ mb_strtolower($fs['compare_label']) }}</div>@endif
                    <div class="ej-fs-muted" style="margin-top: 2rem">Prepared {{ $day(date('Y-m-d')) }}{{ auth()->user()?->username ? ' by '.auth()->user()->username : '' }}</div>
                </div>

                <div class="ej-fs-page">
                    <div class="ej-fs-contents">
                        <h2>Contents</h2>
                        <ol>
                            @foreach ($statements as $statementTitle)
                                <li><span>{{ $loop->iteration }}. {{ $statementTitle }}</span><span class="ej-fs-muted">page {{ $loop->iteration + 2 }}</span></li>
                            @endforeach
                        </ol>
                        <div class="ej-fs-status {{ $checks['all'] ? 'ok' : 'warn' }}" style="margin-top: 1.5rem">{!! $status !!}</div>
                    </div>
                </div>

                @foreach (array_keys($statements) as $statementKey)
                    <div class="ej-fs-page">
                        @include('filament.pages.reports.financial-statements.'.$statementKey)
                    </div>
                @endforeach
            @else
                <div class="ej-fs-status {{ $checks['all'] ? 'ok' : 'warn' }}">{!! $status !!}</div>
                @include('filament.pages.reports.financial-statements.'.$tab)
            @endif

            <div class="ej-fs-printed">Printed {{ date('d/m/Y H:i') }}{{ auth()->user()?->username ? ' by '.auth()->user()->username : '' }}</div>
        </div>
    </x-filament::section>
</x-filament-panels::page>
