{{--
  "Check purity accuracy" modal of BranchStock — legacy branch.php #purityAccuracyModal:
  one row per karat group with its purity (pweight / gweight) and OK / X against
  BranchController::EXPECTED_PURITY (another metal: its items' standard purity, "No standard"
  without one — BranchController::purityStatus()), plus the grand total.
--}}
@php
    $weightAccuracy = (int) cfg('weight_accuracy');
    $amountAccuracy = (int) cfg('amount_accuracy');
@endphp

<div style="overflow-x:auto">
    <table class="ej-rt">
        <thead>
            <tr>
                <th>Karat Group</th>
                <th class="num">Total Quantity</th>
                <th class="num">Total Gross Weight</th>
                <th class="num">Total Pure Weight</th>
                <th class="num">Total Making</th>
                <th class="num">Calculated Purity</th>
                <th>Accuracy Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($report['groups'] as $karat => $group)
                <tr>
                    <td><b>{{ $group['label'] }}</b></td>
                    <td class="num">{{ number_format((float) $group['quantity'], 0) }} Pc(s)</td>
                    <td class="num">{{ number_format((float) $group['gweight'], $weightAccuracy) }} g</td>
                    <td class="num">{{ number_format((float) $group['pweight'], $weightAccuracy) }} g</td>
                    <td class="num"><b>{{ number_format((float) $group['making'], $amountAccuracy) }}</b></td>
                    <td class="num"><b>{{ number_format((float) $group['purity'], 3) }}</b></td>
                    <td>
                        @if ($group['purity_ok'] === null)
                            <x-filament::badge color="gray">No standard</x-filament::badge>
                        @else
                            <x-filament::badge :color="$group['purity_ok'] ? 'success' : 'danger'" :icon="$group['purity_ok'] ? 'heroicon-o-check-circle' : 'heroicon-o-x-circle'">
                                {{ $group['purity_ok'] ? 'OK' : 'X' }}
                            </x-filament::badge>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7">No items to show.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <th class="num">Grand Total:</th>
                <th class="num">{{ number_format((float) $report['totals']['quantity'], 0) }} Pc(s)</th>
                <th class="num">{{ number_format((float) $report['totals']['gweight'], $weightAccuracy) }} g</th>
                <th class="num">{{ number_format((float) $report['totals']['pweight'], $weightAccuracy) }} g</th>
                <th class="num">{{ number_format((float) $report['totals']['making'], $amountAccuracy) }}</th>
                <th class="num">{{ number_format((float) $report['totals']['purity'], 3) }}</th>
                <th>-</th>
            </tr>
        </tfoot>
    </table>
</div>
