<?php

namespace App\Http\Controllers\Pages;

use App\Services\MetalRevaluationWriter as W;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** "Metal Revaluations" list — port-era feature, no legacy file. */
class ViewmetalrevaluationsController extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $sessionbranch = Legacy::sessionBranch();

        $rows = [];

        $query = branch_scope(DB::table('tbl_metal_revaluation'), 'branch', $sessionbranch);

        foreach ($query->orderByDesc('id')->get() as $row) {
            $rows[] = [
                'row' => $row,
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
            'weight_accuracy' => (int) cfg('weight_accuracy'),
            'amount_accuracy' => (int) cfg('amount_accuracy'),
        ]);
    }
}
