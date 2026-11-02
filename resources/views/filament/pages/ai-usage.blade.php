{{-- AI Usage & Cost (port-era) — App\Filament\Pages\AiUsage, same figures as the classic /aiusage.
     Styled by the .ejau rules of public/assets/css/ai-chat.css (the panel has no custom Tailwind build). --}}
<x-filament-panels::page>
    <link rel="stylesheet" href="{{ asset('assets/css/ai-chat.css') }}?v={{ @filemtime(public_path('assets/css/ai-chat.css')) }}">
    @php($t = $usage['totals'])
    @php($b = $usage['budget'])
    @php($maxDay = max(array_column($usage['days'], 'cost') ?: [0]))

    <div class="ejau">
        <x-filament::section>
            <div class="ejau-filters">
                <label>From
                    <x-filament::input.wrapper><x-filament::input type="date" wire:model.live="fromdate" /></x-filament::input.wrapper>
                </label>
                <label>To
                    <x-filament::input.wrapper><x-filament::input type="date" wire:model.live="todate" /></x-filament::input.wrapper>
                </label>
                @if ($usage['user_options'] !== [])
                    <label>User
                        <x-filament::input.wrapper>
                            <x-filament::input.select wire:model.live="user">
                                <option value="">All users</option>
                                @foreach ($usage['user_options'] as $id => $name)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                    </label>
                @endif
            </div>
        </x-filament::section>

        <div class="ejau-tiles">
            @foreach ([
                ['Cost', '$'.number_format($t['cost'], 2)],
                ['Questions', number_format($t['questions'])],
                ['Average per question', '$'.number_format($t['per_question'], 4)],
                ['Cache hit rate', $t['cache_hit'].'%'],
            ] as [$label, $value])
                <x-filament::section>
                    <div class="ejau-label">{{ $label }}</div>
                    <div class="ejau-value">{{ $value }}</div>
                </x-filament::section>
            @endforeach
        </div>

        <x-filament::section heading="This month against the budgets">
            @foreach ([['Your spending', $b['user_month'], $b['user_cap']], ['Company spending', $b['company_month'], $b['company_cap']]] as [$label, $spent, $cap])
                @php($pct = $cap > 0 ? min(100, round(100 * $spent / $cap)) : 0)
                <div class="ejau-budget">
                    <div class="ejau-row"><span>{{ $label }}</span><span class="ejau-num">${{ number_format($spent, 2) }} {{ $cap > 0 ? 'of $'.number_format($cap, 2) : '(no limit)' }}</span></div>
                    @if ($cap > 0)
                        <div class="ejau-track"><div class="ejau-fill {{ $pct >= 80 ? 'warn' : '' }}" style="width: {{ $pct }}%"></div></div>
                    @endif
                </div>
            @endforeach
            <p class="ejau-note">At 100% new questions are refused until next month, or until an admin raises the limit in Settings › General › AI Assistant.</p>
        </x-filament::section>

        <x-filament::section heading="Cost per day">
            @if ($usage['days'] === [])
                <p class="ejau-note">No usage in this period.</p>
            @else
                <div class="ejau-chart" role="img" aria-label="Cost per day">
                    @foreach ($usage['days'] as $day)
                        <div style="height: {{ $maxDay > 0 ? max(2, round(100 * $day['cost'] / $maxDay)) : 2 }}%" title="{{ $day['day'] }}: ${{ number_format($day['cost'], 4) }} ({{ $day['calls'] }} calls)"></div>
                    @endforeach
                </div>
                <div class="ejau-row ejau-note"><span>{{ $usage['days'][0]['day'] }}</span><span>{{ end($usage['days'])['day'] }}</span></div>
            @endif
        </x-filament::section>

        <div class="ejau-two">
            <x-filament::section heading="By user">
                <table class="ejau-table">
                    <thead><tr><th>User</th><th class="ejau-num">Model calls</th><th class="ejau-num">Cost</th></tr></thead>
                    <tbody>
                        @forelse ($usage['users'] as $row)
                            <tr><td>{{ $row['user'] }}</td><td class="ejau-num">{{ number_format($row['calls']) }}</td><td class="ejau-num">${{ number_format($row['cost'], 4) }}</td></tr>
                        @empty
                            <tr><td colspan="3" class="ejau-note">No usage in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </x-filament::section>
            <x-filament::section heading="By model">
                <table class="ejau-table">
                    <thead><tr><th>Model</th><th class="ejau-num">Calls</th><th class="ejau-num">Cache hit</th><th class="ejau-num">Cost</th></tr></thead>
                    <tbody>
                        @forelse ($usage['models'] as $row)
                            <tr><td>{{ $row['model'] }}</td><td class="ejau-num">{{ number_format($row['calls']) }}</td><td class="ejau-num">{{ $row['cache_hit'] }}%</td><td class="ejau-num">${{ number_format($row['cost'], 4) }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="ejau-note">No usage in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </x-filament::section>
        </div>

        <x-filament::section heading="Most expensive questions">
            <div style="overflow-x:auto">
                <table class="ejau-table">
                    <thead><tr><th>When</th><th>User</th><th>Question</th><th class="ejau-num">Calls</th><th class="ejau-num">Cost</th></tr></thead>
                    <tbody>
                        @forelse ($usage['top'] as $row)
                            <tr><td style="white-space:nowrap">{{ substr($row['at'], 0, 16) }}</td><td>{{ $row['user'] }}</td><td dir="auto">{{ $row['question'] }}</td><td class="ejau-num">{{ $row['calls'] }}</td><td class="ejau-num">${{ number_format($row['cost'], 4) }}</td></tr>
                        @empty
                            <tr><td colspan="5" class="ejau-note">No questions in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>

        <x-filament::section heading="Tokens">
            <div class="ejau-tokens">
                <div><b class="ejau-num">{{ number_format($t['input']) }}</b><span>new input</span></div>
                <div><b class="ejau-num">{{ number_format($t['cache_read']) }}</b><span>read from cache</span></div>
                <div><b class="ejau-num">{{ number_format($t['cache_write']) }}</b><span>written to cache</span></div>
                <div><b class="ejau-num">{{ number_format($t['output']) }}</b><span>output (incl. thinking)</span></div>
            </div>
            <p class="ejau-note">The rules, the table index and the privacy &amp; policy are cached for an hour, so a question asked after the first one of the hour re-reads them at a small fraction of the price. A higher cache hit rate means lower cost.</p>
        </x-filament::section>
    </div>
</x-filament-panels::page>
