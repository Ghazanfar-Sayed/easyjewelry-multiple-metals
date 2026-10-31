{{--
    VAT Reports (App\Filament\Pages\Reports\Vat\VatRegisterPage): the totals of the register, and the
    register added up by month and by each of its breakdown columns (Fix / Unfix, VAT Code, …).
    $summary = VatRegisterPage::summary().
--}}
@php
    $money = $summary['money'];
    $labels = $summary['figures'];
    $net = $summary['totals']['net'];
@endphp

<x-filament::section>
    <x-slot name="heading">Summary</x-slot>
    <x-slot name="description">
        {{ $summary['period'] }} &mdash; {{ $summary['branch'] }}@if ($summary['line']) &mdash; adds up to <b>{{ $summary['line'] }}</b> on the VAT Report @endif
    </x-slot>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl p-4 ring-1 ring-gray-950/5 dark:ring-white/10">
            <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Documents</p>
            <p class="mt-1 text-2xl font-bold text-info-600 dark:text-info-400">{{ number_format($summary['count']) }}</p>
        </div>
        @foreach ($labels as $name => $label)
            <div class="rounded-xl p-4 ring-1 ring-gray-950/5 dark:ring-white/10">
                <p class="text-sm font-medium text-gray-500 dark:text-gray-400">{{ $label }}@if ($summary['returns']) (net of returns)@endif</p>
                <p @class([
                    'mt-1 text-2xl font-bold',
                    'text-success-600 dark:text-success-400' => $name === 'vat' || $name === 'amount',
                    'text-warning-600 dark:text-warning-400' => $name === 'total',
                    'text-primary-600 dark:text-primary-400' => ! in_array($name, ['vat', 'amount', 'total'], true),
                ])>{!! $money($net[$name]) !!}</p>
            </div>
        @endforeach
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        @foreach ([['By Month', 'Month', $summary['months']], ...array_map(fn ($title, $groups) => ['By '.$title, $title, $groups], array_keys($summary['breakdowns']), $summary['breakdowns'])] as [$heading, $first, $groups])
            <div>
                <h3 class="mb-2 text-sm font-semibold text-gray-950 dark:text-white">{{ $heading }}</h3>
                <table class="ej-rt">
                    <thead>
                        <tr>
                            <th>{{ $first }}</th>
                            <th class="num">Documents</th>
                            @foreach ($labels as $label)
                                <th class="num">{{ $label }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($groups as $group)
                            <tr>
                                <td>{{ $group['label'] }}</td>
                                <td class="num">{{ number_format($group['count']) }}</td>
                                @foreach (array_keys($labels) as $name)
                                    <td class="num">{!! $money($group[$name]) !!}</td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="{{ 2 + count($labels) }}">Nothing in this period.</td></tr>
                        @endforelse
                    </tbody>
                    @if (count($groups) > 1)
                        <tfoot>
                            <tr>
                                <td><b>Total</b></td>
                                <td class="num"><b>{{ number_format($summary['count']) }}</b></td>
                                @foreach (array_keys($labels) as $name)
                                    <td class="num"><b>{!! $money($net[$name]) !!}</b></td>
                                @endforeach
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        @endforeach
    </div>
</x-filament::section>
