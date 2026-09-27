<?php

namespace App\Filament\Pages\LoanDashboard;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;

/**
 * dashboardloan.php footers: total amount / balance of the open loans and the
 * total quantity / weights of the collateral held.
 */
class LoanTotals extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected ?string $heading = 'Open Loans';

    protected function getColumns(): int|array|null
    {
        return 5;
    }

    /** [total amount, total balance] — same loop as DashboardloanController. */
    public static function loanTotals(): array
    {
        $tamount = 0.0;
        $tamountbalance = 0.0;

        foreach (DB::table('tbl_loan')->where('status', 0)->get() as $rowloan) {
            $tpayment = (float) DB::table('tbl_loan_repayment')->where('loan_id', $rowloan->id)->sum('amount');
            $tamount += (float) $rowloan->amount;
            $tamountbalance += ((float) $rowloan->amount - $tpayment);
        }

        return [$tamount, $tamountbalance];
    }

    /** [quantity, gweight, pweight] over the collateral items shown on the dashboard. */
    public static function collateralTotals(): array
    {
        $row = DB::table('tbl_loan')
            ->where('status', 0)
            ->whereIn('item_id', CollateralItems::query()->select('tbl_item.id'))
            ->selectRaw('count(id) as tquantity, coalesce(sum(gweight), 0) as tgweight, coalesce(sum(pweight), 0) as tpweight')
            ->first();

        return [(float) ($row->tquantity ?? 0), (float) ($row->tgweight ?? 0), (float) ($row->tpweight ?? 0)];
    }

    protected function getStats(): array
    {
        $amountAccuracy = (int) cfg('amount_accuracy');
        $weightAccuracy = (int) cfg('weight_accuracy');
        $currency = (string) fetchcurrencyabb(1);

        [$tamount, $tamountbalance] = self::loanTotals();
        [$tquantity, $tgweight, $tpweight] = self::collateralTotals();

        return [
            Stat::make('Total Amount', number_format($tamount, $amountAccuracy).' '.$currency),
            Stat::make('Total Balance', number_format($tamountbalance, $amountAccuracy).' '.$currency),
            Stat::make('Collateral Quantity', number_format($tquantity, 0).' Pc(s)'),
            Stat::make('Collateral G.Weight', number_format($tgweight, $weightAccuracy).' g'),
            Stat::make('Collateral P.Weight', number_format($tpweight, $weightAccuracy).' g'),
        ];
    }
}
