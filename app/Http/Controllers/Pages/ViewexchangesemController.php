<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\Metal;
use App\Support\MetalListing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of viewexchangesem.php — "Metal Exchanges" list.
 *
 * Added with the metal types (App\Support\MetalListing), when the branch trades more than one metal:
 * a Metal column (the metals of the exchange's lines' items), a Metal filter (?metal=<metal type id>:
 * the exchanges with a line of that metal, out / in weights and the pure difference that metal's part
 * only), and an exchange of several metals shows each metal with its own out / in weights and its own
 * pure in/out difference (never one difference of different metals). One metal: as before.
 */
class ViewexchangesemController extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = (int) cfg('weight_accuracy');

        $type = 3;

        // ?metal=<id>: the exchanges with a line of that metal (no column, no filter with one metal)
        $metals = MetalListing::options($sessionbranch);
        $metal = MetalListing::chosen($request->query('metal'), $metals);

        $query = branch_scope(DB::table('tbl_exchange_metal'), 'branch', $sessionbranch);
        if ($metal !== null) {
            $query->whereIn('id', Metal::whereItemMetal(DB::table('tbl_exchange_metal_details')->select('exchange_metal_id'), $metal));
        }
        $exchanges = $query->get();
        $permetal = $metals !== [] ? MetalListing::exchangeSums($exchanges->pluck('id')) : [];

        $rows = [];
        foreach ($exchanges as $rowexchange) {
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

            // several metals: the weights and the difference per metal; ?metal=: that metal's part
            $split = null;
            if ($metals !== []) {
                $lines = $permetal[(int) $rowexchange->id] ?? [];
                $pure_diff = MetalListing::sum($lines, 'diff', $metal);
                $split = [
                    'metal' => $metal !== null ? Metal::label($metal) : MetalListing::names($lines),
                    'out_g' => MetalListing::cell($lines, 'out_g', $weight_accuracy, $metal),
                    'in_g' => MetalListing::cell($lines, 'in_g', $weight_accuracy, $metal),
                    'out_p' => MetalListing::cell($lines, 'out_p', $weight_accuracy, $metal),
                    'in_p' => MetalListing::cell($lines, 'in_p', $weight_accuracy, $metal),
                    'diff' => $metal === null && count($lines) > 1 ? self::diffPerMetal($lines, $weight_accuracy) : null,
                ];
            }

            // Format and apply full cell background and slightly bigger font styling
            $formatted_diff = number_format((float) $pure_diff, $weight_accuracy);
            $td_style = 'style="font-size: 1.1em; font-weight: bold;';
            if ($split !== null && $split['diff'] !== null) {
                $td_style .= ' background-color: #e2e3e5; color: #383d41;"';
                $diff_content = '';
            } elseif ($pure_diff < 0) {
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
                'split' => $split,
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
            'metals' => $metals,
            'metal' => $metal,
        ]);
    }

    /** The pure in/out difference of each metal of an exchange, one line per metal, coloured like the legacy cell. */
    private static function diffPerMetal(array $lines, int $accuracy): string
    {
        $parts = [];
        foreach ($lines as $metal => $values) {
            $diff = (float) $values['diff'];
            $color = $diff < 0 ? 'red' : ($diff > 0 ? 'blue' : '#383d41');
            $parts[] = '<span style="white-space:nowrap;color:'.$color.'">'.e(Metal::label($metal)).' '
                .e(($diff > 0 ? '+' : '').number_format($diff, $accuracy).' g').'</span>';
        }

        return implode('<br>', $parts);
    }
}
