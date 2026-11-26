{{--
  branch.php: the item list of one branch, partitioned by karat with a subtotal per
  karat and a grand total (with Total Making and the purity of every karat group). The legacy page was a plain bordered table with
  PHP-built group rows (DataTables ordering was off), so a plain table is the
  faithful shape here too. A branch trading more than one metal gets a tab per metal
  (HasMetalTabs): each tab is that metal's items only, grouped by karat / fineness.
--}}
<x-filament-panels::page>
    @include('filament.pages.reports.print')
    @include('filament.pages.reports.metal-tabs')

    @php
        $report = $this->report();
        $weightAccuracy = (int) cfg('weight_accuracy');
        $amountAccuracy = (int) cfg('amount_accuracy');
    @endphp

    <x-filament::section>
        <x-slot name="heading">{{ $this->metalTabs()->title((string) ($this->branchRow()->name ?? 'Branch')) }}</x-slot>
        <x-slot name="description">
            {{ $this->isShowZero() ? 'Showing only items with no stock.' : 'Showing only items that hold stock.' }}
        </x-slot>

        <div style="overflow-x:auto">
            <table class="ej-rt">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Karat</th>
                        <th>Item Code</th>
                        <th>Description</th>
                        <th class="num">Total Quantity</th>
                        <th class="num">Total G.Weight</th>
                        <th class="num">Total P.Weight</th>
                        <th class="num">Total Making</th>
                        <th>Barcoding Status</th>
                        <th>View</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($report['groups'] as $karat => $group)
                        <tr class="ej-rt-section">
                            <td colspan="10">{{ $group['label'] }}</td>
                        </tr>

                        @foreach ($group['rows'] as $row)
                            <tr>
                                <td><b>{{ $row['id'] }}</b></td>
                                <td>{{ $row['karat'] }}</td>
                                <td>{{ $row['item_code'] }}</td>
                                <td>{{ $row['description'] }}</td>
                                <td class="num">{{ number_format($row['quantity'], 0) }} <b>Pc(s)</b></td>
                                <td class="num">{{ number_format($row['gweight'], $weightAccuracy) }} <b>g</b></td>
                                <td class="num">{{ number_format($row['pweight'], $weightAccuracy) }} <b>g</b></td>
                                <td class="num" style="font-weight:800;white-space:nowrap">{{ number_format($row['making'], $amountAccuracy) }}</td>
                                <td class="{{ $row['status'] === 'Complete' ? 'ej-rt-pos' : 'ej-rt-neg' }}">{{ $row['status'] }}</td>
                                <td>
                                    @if ($row['view_url'])
                                        <a class="fi-link" href="{{ $row['view_url'] }}">View</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach

                        <tr class="ej-rt-total">
                            <td colspan="4" class="num">Total for {{ $group['label'] }}:</td>
                            <td class="num">{{ number_format((float) $group['quantity'], 0) }} Pc(s)</td>
                            <td class="num">{{ number_format((float) $group['gweight'], $weightAccuracy) }} g</td>
                            <td class="num">{{ number_format((float) $group['pweight'], $weightAccuracy) }} g · Purity: {{ number_format((float) $group['purity'], 3) }}</td>
                            <td class="num" style="white-space:nowrap">{{ number_format((float) $group['making'], $amountAccuracy) }}</td>
                            <td colspan="2"></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10">No items to show.</td>
                        </tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="4" class="num">Grand Total:</th>
                        <th class="num">{{ number_format((float) $report['totals']['quantity'], 0) }} Pc(s)</th>
                        <th class="num">{{ number_format((float) $report['totals']['gweight'], $weightAccuracy) }} g</th>
                        <th class="num">{{ number_format((float) $report['totals']['pweight'], $weightAccuracy) }} g · Purity: {{ number_format((float) $report['totals']['purity'], 3) }}</th>
                        <th class="num" style="white-space:nowrap">{{ number_format((float) $report['totals']['making'], $amountAccuracy) }}</th>
                        <th></th>
                        <th></th>
                    </tr>
                </tfoot>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
