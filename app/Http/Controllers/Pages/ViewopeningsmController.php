<?php

namespace App\Http\Controllers\Pages;

use App\Services\OpeningPieceEditor;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewopeningsm.php — list of metal openings with per-karat totals. */
class ViewopeningsmController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = (int) cfg('weight_accuracy');
        $amount_accuracy = (int) cfg('amount_accuracy');

        $type = 4;

        $karat_totals = [
            '14' => ['gweight' => 0, 'ptotalmaking' => 0],
            '18' => ['gweight' => 0, 'ptotalmaking' => 0],
            '21' => ['gweight' => 0, 'ptotalmaking' => 0],
            '22' => ['gweight' => 0, 'ptotalmaking' => 0],
            '24-995' => ['gweight' => 0, 'ptotalmaking' => 0],
            '24-999' => ['gweight' => 0, 'ptotalmaking' => 0],
            '24-9999' => ['gweight' => 0, 'ptotalmaking' => 0],
        ];

        $rows = [];
        $totalquantiy = 0;
        $totalgweight = 0;
        $totalpweight = 0;
        $totalmaking = 0;

        $openings = branch_scope(DB::table('tbl_opening'), 'branch', $sessionbranch)->get();

        foreach ($openings as $rowopening) {
            // Step 1: Get all opening details for this opening
            $opening_details = DB::table('tbl_opening_details')->where('opening_id', $rowopening->id)->get();

            foreach ($opening_details as $rowopeningdetail) {
                // Step 2: Get the item for this opening detail
                $rowitem = DB::table('tbl_item')->where('id', $rowopeningdetail->item_id)->first();

                if ($rowitem) {
                    $karat = trim((string) $rowitem->karat);

                    if (array_key_exists($karat, $karat_totals)) {
                        $karat_totals[$karat]['gweight'] += floatval($rowopeningdetail->gweight);
                        $karat_totals[$karat]['ptotalmaking'] += floatval($rowopeningdetail->totalmaking);
                    }
                }
            }

            $disabled = '';

            if (validateeditanddeletein($type, $rowopening->id) == 1) {
                $disabled = 'disabled';
            }

            // a locked opening: an administrator still corrects its in-stock pieces (delete stays off)
            $editdisabled = $disabled !== '' && ! (! empty($rowopening->locked) && OpeningPieceEditor::allowed($rowopening)) ? 'disabled' : '';

            $totalquantiy += $rowopening->totalquantity;
            $totalgweight += $rowopening->totalgweight;
            $totalpweight += $rowopening->totalpweight;
            $totalmaking += $rowopening->totalmaking;

            $rows[] = [
                'opening' => $rowopening,
                'disabled' => $disabled,
                'editdisabled' => $editdisabled,
                'status' => checkbarcodingstatusbyinid($type, $rowopening->id),
                'creator' => fetchusername($rowopening->creator),
                'branchname' => fetchbranchname($rowopening->branch),
            ];
        }

        return view('pages.viewopeningsm', compact(
            'rows', 'type', 'karat_totals', 'totalquantiy', 'totalgweight', 'totalpweight', 'totalmaking',
            'weight_accuracy', 'amount_accuracy'
        ));
    }
}
