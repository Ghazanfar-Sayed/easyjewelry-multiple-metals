<x-filament-panels::page>
    @php
        $record = $this->getRecord();
        $changes = $this->getChanges();
        $diff = $this->getDiff();
        $twoColumn = $diff['twoColumn'];
        $lineFields = $this->getLineFields();
        $noun = $this->getService()::NOUN;
        $hasPayments = $this->getService()::HAS_PAYMENTS;
        $hasLines = $this->getService()::HAS_LINES;
    @endphp

    <style>
        /* Old value: rose. New value: green. Both bold. Dark mode keeps the hue, lowers the tint. */
        .audit-old { font-weight: 700; color: #b91c1c; background: #fef2f2; }
        .audit-new { font-weight: 700; color: #15803d; background: #f0fdf4; }
        .audit-removed { background: #fef2f2; }
        .audit-added { background: #f0fdf4; }
        .audit-strike { text-decoration: line-through; opacity: .75; }
        .dark .audit-old { color: #fca5a5; background: rgba(127, 29, 29, .35); }
        .dark .audit-new { color: #86efac; background: rgba(20, 83, 45, .35); }
        .dark .audit-removed { background: rgba(127, 29, 29, .25); }
        .dark .audit-added { background: rgba(20, 83, 45, .25); }
        .audit-table { width: 100%; font-size: .875rem; border-collapse: collapse; }
        .audit-table th, .audit-table td { padding: .4rem .6rem; border-bottom: 1px solid rgba(128,128,128,.2); vertical-align: top; }
        .audit-table th { text-align: left; font-weight: 600; opacity: .8; }
        .audit-table td.num, .audit-table th.num { text-align: right; white-space: nowrap; }
        .audit-legend span { display: inline-block; padding: .1rem .5rem; border-radius: .375rem; margin-right: .5rem; }
    </style>

    {{-- ------------------------------------------------ what changed --}}
    <x-filament::section>
        <x-slot name="heading">What changed</x-slot>
        <x-slot name="description">
            <span class="audit-legend">
                <span class="audit-old">old value</span>
                <span class="audit-new">new value</span>
            </span>
        </x-slot>

        @if (count($changes) === 0)
            <p class="text-sm opacity-75">
                {{ $record->summary ?: 'No field-level changes were recorded for this event.' }}
            </p>
        @else
            <table class="audit-table">
                <thead><tr><th style="width:30%">Field</th><th>Before</th><th>After</th></tr></thead>
                <tbody>
                @foreach ($changes as $change)
                    <tr>
                        <td>{{ $change['field'] ?? '' }}</td>
                        <td><span class="{{ ($change['before'] ?? '') !== '' ? 'audit-old' : '' }}">{{ $change['before'] ?? '' }}</span></td>
                        <td><span class="{{ ($change['after'] ?? '') !== '' ? 'audit-new' : '' }}">{{ $change['after'] ?? '' }}</span></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </x-filament::section>

    {{-- ------------------------------------------------ document state(s) --}}
    <x-filament::section>
        <x-slot name="heading">{{ $twoColumn ? $noun.' before and after' : $this->getSnapshotTitle() }}</x-slot>

        <table class="audit-table">
            <thead>
                <tr>
                    <th style="width:22%"></th>
                    @if ($twoColumn)
                        <th>Before</th><th>After</th>
                    @else
                        <th>Value</th>
                    @endif
                </tr>
            </thead>
            <tbody>
            @foreach ($diff['header'] as $row)
                <tr>
                    <th>{{ $row['label'] }}</th>
                    @if ($twoColumn)
                        <td><span class="{{ $row['changed'] ? 'audit-old' : '' }}">{{ $row['before'] }}</span></td>
                        <td><span class="{{ $row['changed'] ? 'audit-new' : '' }}">{{ $row['after'] }}</span></td>
                    @else
                        <td>{{ $row['after'] }}</td>
                    @endif
                </tr>
            @endforeach
            </tbody>
        </table>
    </x-filament::section>

    {{-- ------------------------------------------------ lines --}}
    @if ($hasLines)
    <x-filament::section>
        <x-slot name="heading">{{ $this->getService()::LINES_HEADING }}</x-slot>

        <table class="audit-table">
            <thead>
                <tr>
                    @if ($twoColumn)<th style="width:5rem">Change</th>@endif
                    <th>{{ $this->getService()::LINE_LABEL }}</th>
                    @foreach ($lineFields as $f)<th class="num">{{ $f['label'] }}</th>@endforeach
                </tr>
            </thead>
            <tbody>
            @forelse ($diff['lines'] as $line)
                @if ($twoColumn && $line['status'] === 'removed')
                    <tr class="audit-removed">
                        <td><x-filament::badge color="danger" size="sm">removed</x-filament::badge></td>
                        <td class="audit-strike">{{ $line['title'] }}</td>
                        @foreach ($lineFields as $f)<td class="num audit-strike">{{ $line['before'][$f['key']] }}</td>@endforeach
                    </tr>
                @elseif ($twoColumn && $line['status'] === 'added')
                    <tr class="audit-added">
                        <td><x-filament::badge color="success" size="sm">added</x-filament::badge></td>
                        <td class="audit-new">{{ $line['title'] }}</td>
                        @foreach ($lineFields as $f)<td class="num audit-new">{{ $line['after'][$f['key']] }}</td>@endforeach
                    </tr>
                @elseif ($twoColumn && $line['status'] === 'changed')
                    <tr>
                        <td><x-filament::badge color="warning" size="sm">changed</x-filament::badge></td>
                        <td>{{ $line['title'] }}</td>
                        @foreach ($lineFields as $f)
                            <td class="num">
                                @if (! empty($line['changed'][$f['key']]))
                                    <span class="audit-old">{{ $line['before'][$f['key']] }}</span>
                                    <br>
                                    <span class="audit-new">{{ $line['after'][$f['key']] }}</span>
                                @else
                                    {{ $line['after'][$f['key']] }}
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @else
                    <tr>
                        @if ($twoColumn)<td></td>@endif
                        <td>{{ $line['title'] }}</td>
                        @foreach ($lineFields as $f)<td class="num">{{ ($line['after'] ?? $line['before'])[$f['key']] }}</td>@endforeach
                    </tr>
                @endif
            @empty
                <tr><td colspan="{{ count($lineFields) + ($twoColumn ? 2 : 1) }}" class="opacity-75">{{ $this->getService()::NO_LINES_TEXT }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </x-filament::section>

    @endif

    {{-- ------------------------------------------------ payments (invoices only) --}}
    @if ($hasPayments)
    <x-filament::section>
        <x-slot name="heading">Payments</x-slot>

        <table class="audit-table">
            <thead>
                <tr>
                    @if ($twoColumn)<th style="width:5rem">Change</th>@endif
                    <th>Payment</th>
                    @if ($twoColumn)<th class="num">Before</th><th class="num">After</th>@else<th class="num">Amount</th>@endif
                </tr>
            </thead>
            <tbody>
            @forelse ($diff['payments'] as $p)
                <tr class="{{ $twoColumn && $p['status'] === 'removed' ? 'audit-removed' : ($twoColumn && $p['status'] === 'added' ? 'audit-added' : '') }}">
                    @if ($twoColumn)
                        <td>
                            @if ($p['status'] === 'removed')<x-filament::badge color="danger" size="sm">removed</x-filament::badge>
                            @elseif ($p['status'] === 'added')<x-filament::badge color="success" size="sm">added</x-filament::badge>
                            @elseif ($p['status'] === 'changed')<x-filament::badge color="warning" size="sm">changed</x-filament::badge>
                            @endif
                        </td>
                        <td class="{{ $p['status'] === 'removed' ? 'audit-strike' : '' }}">{{ $p['title'] }}</td>
                        <td class="num"><span class="{{ in_array($p['status'], ['changed', 'removed']) ? 'audit-old' : '' }}">{{ $p['before'] ?? '' }}</span></td>
                        <td class="num"><span class="{{ in_array($p['status'], ['changed', 'added']) ? 'audit-new' : '' }}">{{ $p['after'] ?? '' }}</span></td>
                    @else
                        <td>{{ $p['title'] }}</td>
                        <td class="num">{{ $p['after'] ?? $p['before'] }}</td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $twoColumn ? 4 : 2 }}" class="opacity-75">No payments recorded.</td></tr>
            @endforelse
            </tbody>
        </table>
    </x-filament::section>
    @endif
</x-filament-panels::page>
