<?php

namespace App\Http\Controllers\Pages;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of closedpositions.php — "Trading > Closed Positions" (realised PnL per closing). */
class ClosedpositionsController extends PageController
{
    public function index(Request $request)
    {
        $amount_accuracy = (int) cfg('amount_accuracy');
        $exchange_rate_accuracy = (int) cfg('exchange_rate_accuracy');

        $rows = [];
        $totalpnl = 0;

        foreach (DB::table('tbl_closed_position')->get() as $rowposition) {
            $rowmainposition = DB::table('tbl_position')->where('id', $rowposition->positionid)->first();

            // legacy tolerated a missing parent position (PHP notices, empty cells)
            if (! $rowmainposition) {
                $rowmainposition = (object) ['id' => null, 'date' => null, 'type' => null, 'party' => null, 'reference' => null, 'metalozrate' => 0];
            }

            $pnl = ((float) $rowposition->metalozrate - (float) $rowmainposition->metalozrate) * (float) $rowposition->quantity;

            $type = '';
            if ((int) $rowmainposition->type == 1) {
                $type = "<font color='green'> Buy (Long)</font>";
            } elseif ((int) $rowmainposition->type == 2) {
                $type = "<font color='red'>Sell (Short)</font>";
                $pnl = $pnl * -1;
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
                'closed' => $rowposition,
                'main' => $rowmainposition,
                'type' => $type,
                'pnl' => $pnlhtml,
            ];
        }

        return view('pages.closedpositions', compact('rows', 'totalpnl', 'amount_accuracy', 'exchange_rate_accuracy'));
    }
}
