{{-- Summary grid of App\Filament\Pages\AuditLog: events per event type and action; a count narrows the list to it. --}}
@php($total = array_sum(array_map('array_sum', $counts)))
@if ($total === 0)
    <p style="opacity: .7">Nothing was added, changed, deleted or printed in this period.</p>
@else
    <div style="overflow-x: auto">
        <table style="width: 100%; border-collapse: collapse; font-size: .875rem">
            <thead>
                <tr style="text-align: left; border-bottom: 1px solid rgba(127,127,127,.3)">
                    <th style="padding: .35rem .5rem">Event type</th>
                    @foreach ($actions as $action)
                        <th style="padding: .35rem .5rem; text-align: right">{{ $action }}</th>
                    @endforeach
                    <th style="padding: .35rem .5rem; text-align: right">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($counts as $key => $byAction)
                    <tr style="border-bottom: 1px solid rgba(127,127,127,.15)">
                        <td style="padding: .35rem .5rem">
                            <a href="#" wire:click.prevent="$set('filters.type', @js($key)); $set('filters.action', null)" style="text-decoration: underline">{{ $sources[$key]['label'] }}</a>
                        </td>
                        @foreach ($actions as $action)
                            <td style="padding: .35rem .5rem; text-align: right">
                                @if (! empty($byAction[$action]))
                                    <a href="#" wire:click.prevent="$set('filters.type', @js($key)); $set('filters.action', @js($action))">
                                        <x-filament::badge :color="match ($action) { 'Added' => 'success', 'Edited' => 'warning', 'Deleted' => 'danger', default => 'info' }" style="display: inline-flex">{{ $byAction[$action] }}</x-filament::badge>
                                    </a>
                                @endif
                            </td>
                        @endforeach
                        <td style="padding: .35rem .5rem; text-align: right"><b>{{ array_sum($byAction) }}</b></td>
                    </tr>
                @endforeach
                <tr>
                    <td style="padding: .35rem .5rem"><b>All</b></td>
                    @foreach ($actions as $action)
                        <td style="padding: .35rem .5rem; text-align: right"><b>{{ array_sum(array_map(fn ($c) => $c[$action] ?? 0, $counts)) ?: '' }}</b></td>
                    @endforeach
                    <td style="padding: .35rem .5rem; text-align: right"><b>{{ $total }}</b></td>
                </tr>
            </tbody>
        </table>
    </div>
@endif
