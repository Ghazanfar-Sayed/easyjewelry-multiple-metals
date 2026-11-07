{{-- IP Blocking (App\Filament\Pages\IpBlocking): your connection, the rules table, recent blocked attempts.
     The panel has no custom Tailwind build, so this view styles itself (ejipb-*). --}}
@php use App\Services\IpBlocking\Countries; @endphp
<x-filament-panels::page>
    <style>
        .ejipb-facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px 24px; margin: 0; font-size: .875rem; }
        .ejipb-facts dt { color: #6b7280; font-size: .75rem; margin-bottom: 2px; }
        .ejipb-facts dd { margin: 0; display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
        .ejipb-mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-weight: 600; }
        .ejipb-muted { color: #6b7280; }
        .ejipb-warn { color: #b45309; font-weight: 600; }
        .ejipb-note { margin: 14px 0 0; font-size: .75rem; line-height: 1.5; color: #6b7280; }
        .ejipb-note code, .ejipb-alert code { font-size: .75rem; }
        .ejipb-alert { font-size: .875rem; color: #b45309; }
        .ejipb-wrap { overflow-x: auto; }
        .ejipb-table { width: 100%; font-size: .8125rem; border-collapse: collapse; }
        .ejipb-table th { text-align: left; font-weight: 600; padding: 6px 12px 6px 0; border-bottom: 1px solid #e5e7eb; white-space: nowrap; }
        .ejipb-table td { padding: 6px 12px 6px 0; border-bottom: 1px solid #f3f4f6; vertical-align: middle; }
        .ejipb-table td.ejipb-end { text-align: right; padding-right: 0; }
        .ejipb-nowrap { white-space: nowrap; }
        .dark .ejipb-facts dt, .dark .ejipb-muted, .dark .ejipb-note { color: #9ca3af; }
        .dark .ejipb-warn, .dark .ejipb-alert { color: #fbbf24; }
        .dark .ejipb-table th { border-color: rgba(255,255,255,.1); }
        .dark .ejipb-table td { border-color: rgba(255,255,255,.05); }
    </style>

    @unless ($enabled)
        <x-filament::section>
            <p class="ejipb-alert">IP blocking is switched off on this server (<code>IP_BLOCKING_ENABLED=false</code> in .env): the rules are kept but not applied.</p>
        </x-filament::section>
    @endunless

    <x-filament::section heading="Your connection" collapsible>
        <dl class="ejipb-facts">
            <div><dt>Your IP</dt><dd class="ejipb-mono">{{ $myIp }}</dd></div>
            <div><dt>Country</dt><dd>
                @if ($myCountry === null) <span class="ejipb-warn">lookup failed</span>
                @elseif ($myCountry === '') <span class="ejipb-muted">private / local network</span>
                @else {{ $myCountry }} — {{ Countries::name($myCountry) }}
                @endif
            </dd></div>
            <div><dt>Result</dt><dd>
                <x-filament::badge :color="$myDecision->allowed ? 'success' : 'danger'">{{ $myDecision->allowed ? 'Allowed' : 'Blocked' }}</x-filament::badge>
                <span class="ejipb-muted">{{ $myDecision->reason }}</span>
            </dd></div>
        </dl>
        <p class="ejipb-note">
            A change that would block your own IP is refused. Locked out anyway (e.g. your IP changed)? Put your IP in
            <code>IP_BLOCKING_BYPASS</code> in .env, or run <code>php artisan ej:ip-blocking off</code>.
            Countries come from {{ $provider }}.
            @if ($allowOnly)
                <br><span class="ejipb-warn">Allow-only mode: visitors that match no Allow rule are refused.</span>
            @endif
        </p>
    </x-filament::section>

    {{ $this->table }}

    <x-filament::section heading="Recent blocked attempts" :description="$attempts->count().($attempts->count() === 100 ? '+' : '').' shown, newest first'" collapsible collapsed>
        @if ($attempts->isEmpty())
            <p class="ejipb-muted" style="font-size:.875rem">Nobody has been refused yet.</p>
        @else
            <div class="ejipb-wrap">
                <table class="ejipb-table">
                    <thead>
                        <tr><th>When</th><th>IP</th><th>Country</th><th>Reason</th><th>Page</th><th>Browser</th><th></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($attempts as $a)
                            <tr wire:key="attempt-{{ $a->id }}">
                                <td class="ejipb-nowrap">{{ \Illuminate\Support\Carbon::parse($a->created_at)->format('d-m-Y H:i:s') }}</td>
                                <td class="ejipb-mono">{{ $a->ip }}</td>
                                <td>{{ $a->country ? $a->country.' — '.Countries::name($a->country) : '' }}</td>
                                <td>{{ $a->reason }}</td>
                                <td>{{ $a->method }} {{ \Illuminate\Support\Str::limit($a->path, 40) }}</td>
                                <td class="ejipb-muted">{{ \Illuminate\Support\Str::limit($a->user_agent, 50) }}</td>
                                <td class="ejipb-end">
                                    @unless (in_array($a->ip, $blockedIps, true))
                                        <x-filament::button size="xs" color="danger" wire:click="blockIp(@js($a->ip))" wire:confirm="Block {{ $a->ip }}?">Block IP</x-filament::button>
                                    @endunless
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
