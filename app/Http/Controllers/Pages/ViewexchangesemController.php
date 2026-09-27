<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewexchangesem.php — "Metal Exchanges" list. */
class ViewexchangesemController extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = (int) cfg('weight_accuracy');

        $type = 3;

        $rows = [];
        foreach (branch_scope(DB::table('tbl_exchange_metal'), 'branch', $sessionbranch)->get() as $rowexchange) {
            $disabled = '';
            if (validateeditanddeletein($type, $rowexchange->id) == 1) {
                $disabled = 'disabled';
            }

            $rowmetalexchangedetailsout = DB::table('tbl_exchange_metal_details')
                ->where('type', 1)
                ->where('exchange_metal_id', $rowexchange->id)
                ->selectRaw('SUM(gweight) AS tgweightout, SUM(pweight) AS tpweightout')
                ->first();

            $rowmetalexchangedetailsin = DB::table('tbl_exchange_metal_details')
                ->where('type', 2)
                ->where('exchange_metal_id', $rowexchange->id)
                ->selectRaw('SUM(gweight) AS tgweightin, SUM(pweight) AS tpweightin')
                ->first();

            // Calculate Pure in/out Difference (In P.Weight - Out P.Weight)
            $tpweight_in = $rowmetalexchangedetailsin->tpweightin ?? 0;
            $tpweight_out = $rowmetalexchangedetailsout->tpweightout ?? 0;
            $pure_diff = $tpweight_in - $tpweight_out;

            // Format and apply full cell background and slightly bigger font styling
            $formatted_diff = number_format((float) $pure_diff, $weight_accuracy);
            $td_style = 'style="font-size: 1.1em; font-weight: bold;';
            if ($pure_diff < 0) {
                $td_style .= ' background-color: #f8d7da; color: red;"';
                $diff_content = $formatted_diff.' g';
            } elseif ($pure_diff > 0) {
                $td_style .= ' background-color: #d1ecf1; color: blue;"';
                $diff_content = '+'.$formatted_diff.' g';
            } else {
                $td_style .= ' background-color: #e2e3e5; color: #383d41;"';
                $diff_content = $formatted_diff.' g';
            }

            // Validate edited timestamp
            $edited_at = $rowexchange->edited_at ?? null;
            $has_edited = (! empty($edited_at) && $edited_at != '0000-00-00 00:00:00' && $edited_at != '0000-00-00');

            $rows[] = [
                'row' => $rowexchange,
                'disabled' => $disabled,
                'out' => $rowmetalexchangedetailsout,
                'in' => $rowmetalexchangedetailsin,
                'pure_diff' => $pure_diff,
                'td_style' => $td_style,
                'diff_content' => $diff_content,
                'edited_at' => $edited_at,
                'has_edited' => $has_edited,
                'status' => checkbarcodingstatusbyinid($type, $rowexchange->id),
            ];
        }

        return view('pages.viewexchangesem', [
            'rows' => $rows,
            'type' => $type,
            'weight_accuracy' => $weight_accuracy,
        ]);
    }
}
