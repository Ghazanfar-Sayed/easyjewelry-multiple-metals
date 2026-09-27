<?php

namespace App\Http\Controllers\Pages;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewpositions.php — "Trading > View Positions" (open positions with live PnL). */
class ViewpositionsController extends PageController
{
    public function index(Request $request)
    {
        $amount_accuracy = (int) cfg('amount_accuracy');
        $exchange_rate_accuracy = (int) cfg('exchange_rate_accuracy');

        $rows = [];
        $totalopenlots = 0;
        $totalpnl = 0;

        foreach (DB::table('tbl_position')->get() as $rowposition) {
            $disabled = '';

            $rowclosedpostions = DB::table('tbl_closed_position')
                ->where('positionid', $rowposition->id)
                ->selectRaw('sum(quantity) as tquantity')
                ->first();

            // legacy compared the raw (possibly null) sum with the quantity
            $tquantity = $rowclosedpostions->tquantity ?? null;

            if ($tquantity == $rowposition->quantity) {
                continue;
            }

            if ($tquantity > 0) {
                $disabled = 'disabled';
            }

            $remaining = (float) $rowposition->quantity - (float) $tquantity;

            $pnl = (fetchactualgoldrate() - (float) $rowposition->metalozrate) * $remaining;

            $type = '';
            if ((int) $rowposition->type == 1) {
                $type = "<font color='green'>Buy (Long)</font>";
                $totalopenlots += $remaining;
            } elseif ((int) $rowposition->type == 2) {
                $type = "<font color='red'>Sell (Short)</font>";
                $pnl = $pnl * -1;
                $totalopenlots -= $remaining;
            }

            $totalpnl += $pnl * 3.674;

            if ($pnl > 0) {
                $pnlhtml = "<font color='green'>".number_format($pnl * 3.674, $amount_accuracy).' '.fetchcurrencyabb(1).'</font>';
            } elseif ($pnl < 0) {
                $pnlhtml = "<font color='red'>".number_format($pnl * 3.674, $amount_accuracy).' '.fetchcurrencyabb(1).'</font>';
            } else {
                $pnlhtml = number_format($pnl * 3.674, $amount_accuracy).' '.fetchcurrencyabb(1);
            }

            $rows[] = [
                'position' => $rowposition,
                'remaining' => $remaining,
                'type' => $type,
                'pnl' => $pnlhtml,
                'disabled' => $disabled,
            ];
        }

        return view('pages.viewpositions', compact('rows', 'totalopenlots', 'totalpnl', 'amount_accuracy', 'exchange_rate_accuracy'));
    }
}
