<?php

namespace App\Http\Controllers\Pages;

use App\Services\OpeningPieceEditor;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\MetalDocumentSplit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of viewopeningsm.php — list of metal openings with per-karat totals.
 *
 * Added with the metal types (App\Support\MetalDocumentSplit): for a branch that trades more than one
 * metal, a Metal column, a Metal filter (?metal=<metal type id>) and the footer totals per metal; the
 * "Totals by karat" table is grouped by metal, then karat / fineness, built from the data.
 */
class ViewopeningsmController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = (int) cfg('weight_accuracy');
        $amount_accuracy = (int) cfg('amount_accuracy');

        $type = 4;

        // ?metal=<id>: the openings holding a line of that metal, their weights that metal's part only
        $metals = Metal::options($sessionbranch);
        $showmetals = MetalDocumentSplit::shown($sessionbranch);
        $metal = $showmetals ? MetalDocumentSplit::pick($request->query('metal'), $sessionbranch) : null;

        $rows = [];
        $totalquantiy = 0;
        $totalgweight = 0;
        $totalpweight = 0;
        $totalmaking = 0;

        $query = branch_scope(DB::table('tbl_opening'), 'branch', $sessionbranch);
        if ($metal !== null) {
            $query->whereIn('id', MetalDocumentSplit::documentsWith('tbl_opening_details', 'opening_id', $metal));
        }
        $openings = $query->get();

        // the lines of each opening per metal (quantity, weights, making) — for the Metal column, the
        // filtered weights and the footer totals per metal
        $split = $showmetals
            ? MetalDocumentSplit::sums('tbl_opening_details', 'opening_id', ['quantity', 'gweight', 'pweight', 'totalmaking'], $openings->pluck('id'))
            : [];

        foreach ($openings as $rowopening) {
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
                'metals' => $split[(int) $rowopening->id] ?? [],
                // a metal chosen: that metal's part; several metals and none chosen: each metal on its own
                'part' => $metal !== null ? ($split[(int) $rowopening->id][$metal] ?? array_fill_keys(['quantity', 'gweight', 'pweight', 'totalmaking'], 0)) : null,
                'splitrow' => $metal === null && count($split[(int) $rowopening->id] ?? []) > 1,
                'disabled' => $disabled,
                'editdisabled' => $editdisabled,
                'status' => checkbarcodingstatusbyinid($type, $rowopening->id),
                'creator' => fetchusername($rowopening->creator),
                'branchname' => fetchbranchname($rowopening->branch),
            ];
        }

        // "Totals by karat": grouped by metal, then by the item's karat / fineness (from the data)
        $karat_totals = MetalDocumentSplit::karatTotals('tbl_opening_details', 'opening_id', $openings->pluck('id'), $metal);
        // one metal: the single "Total" line as before
        $karat_total = reset($karat_totals) ?: ['gweight' => 0, 'making' => 0];

        // the footer: one line per metal (grams of different metals are never added)
        $metaltotals = $showmetals ? MetalDocumentSplit::totals($split, $metal) : [];

        return view('pages.viewopeningsm', compact(
            'rows', 'type', 'karat_totals', 'karat_total', 'totalquantiy', 'totalgweight', 'totalpweight', 'totalmaking',
            'weight_accuracy', 'amount_accuracy', 'metals', 'metal', 'showmetals', 'metaltotals'
        ));
    }
}
