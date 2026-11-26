<?php

namespace App\Http\Controllers\Pages;

use App\Services\MetalRevaluationWriter as W;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\MetalDocumentSplit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * "Metal Revaluations" list — port-era feature, no legacy file.
 *
 * Added with the metal types (App\Support\MetalDocumentSplit), for a branch that trades more than one
 * metal: a Metal column (a revaluation of several metals shows each with its new gross weight, and its
 * weight columns per metal) and a Metal filter (?metal=<metal type id>: the revaluations holding that
 * metal, their weights and amount difference that metal's part only).
 */
class ViewmetalrevaluationsController extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $sessionbranch = Legacy::sessionBranch();

        $rows = [];

        $query = branch_scope(DB::table('tbl_metal_revaluation'), 'branch', $sessionbranch);

        $metals = Metal::options($sessionbranch);
        $showmetals = MetalDocumentSplit::shown($sessionbranch);
        $metal = $showmetals ? MetalDocumentSplit::pick($request->query('metal'), $sessionbranch) : null;
        if ($metal !== null) {
            $query->whereIn('id', MetalDocumentSplit::documentsWith('tbl_metal_revaluation_details', 'revaluation_id', $metal));
        }
        $revaluations = $query->orderByDesc('id')->get();

        // each revaluation's lines per metal: the Metal column and the weights per metal
        $split = $showmetals
            ? MetalDocumentSplit::sums('tbl_metal_revaluation_details', 'revaluation_id', ['old_gweight', 'new_gweight', 'weight_difference', 'amount_difference'], $revaluations->pluck('id'))
            : [];

        // one grouped count for the whole list, so the "Kinds" column costs no query per row
        $kinds = DB::table('tbl_metal_revaluation_details')
            ->selectRaw('revaluation_id,
                         SUM(barcodeable = '.W::KIND_BARCODE.') AS barcodes,
                         SUM(barcodeable = '.W::KIND_NONBARCODE.') AS nonbarcodes')
            ->groupBy('revaluation_id')
            ->get()
            ->keyBy('revaluation_id');

        foreach ($revaluations as $row) {
            $kind = $kinds->get($row->id);

            $rows[] = [
                'row' => $row,
                'metals' => $split[(int) $row->id] ?? [],
                // a metal chosen: that metal's part; several metals and none chosen: each metal on its own
                'part' => $metal !== null ? ($split[(int) $row->id][$metal] ?? array_fill_keys(['old_gweight', 'new_gweight', 'weight_difference', 'amount_difference'], 0)) : null,
                'splitrow' => $metal === null && count($split[(int) $row->id] ?? []) > 1,
                'kinds' => match (true) {
                    ! $kind => '',
                    (int) $kind->barcodes > 0 && (int) $kind->nonbarcodes > 0 => 'Mixed',
                    (int) $kind->nonbarcodes > 0 => 'Non-barcodes',
                    default => 'Barcodes',
                },
                // a posted revaluation is immutable: it is corrected by entering a new one
                'disabled' => (int) $row->status === W::STATUS_POSTED ? 'disabled' : '',
                'posted' => (int) $row->status === W::STATUS_POSTED,
                'creator' => fetchusername($row->creator),
                'poster' => (int) $row->posted_by > 0 ? fetchusername($row->posted_by) : '',
                'branch_name' => fetchbranchname($row->branch),
            ];
        }

        return view('pages.viewmetalrevaluations', [
            'rows' => $rows,
            'metals' => $metals,
            'metal' => $metal,
            'showmetals' => $showmetals,
            'weight_accuracy' => (int) cfg('weight_accuracy'),
            'amount_accuracy' => (int) cfg('amount_accuracy'),
        ]);
    }
}
