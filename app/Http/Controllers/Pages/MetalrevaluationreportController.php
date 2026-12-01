<?php

namespace App\Http\Controllers\Pages;

use App\Services\MetalRevaluationWriter as W;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Step 8 — the printable detail report of one revaluation: which items changed and by how much.
 * Port-era feature, no legacy file.
 */
class MetalrevaluationreportController extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $id = (int) $request->query('id', 0);

        $row = DB::table('tbl_metal_revaluation')->where('id', $id)->first();

        if (! $row) {
            return redirect('/viewmetalrevaluations');
        }

        validatepermission(Legacy::sessionBranch(), (int) $row->branch);

        return view('pages.metalrevaluationreport', self::data($row));
    }

    /** The sheet's data — shared with the panel's /admin/print/metal-revaluation/{id} (Print\MetalRevaluationController). */
    public static function data(object $row): array
    {
        return [
            'row' => $row,
            'lines' => DB::table('tbl_metal_revaluation_details')->where('revaluation_id', $row->id)->orderBy('id')->get(),
            'posted' => (int) $row->status === W::STATUS_POSTED,
            'creator' => fetchusername($row->creator),
            'poster' => (int) $row->posted_by > 0 ? fetchusername($row->posted_by) : '',
            'branch_name' => fetchbranchname($row->branch),
            'weight_accuracy' => (int) cfg('weight_accuracy'),
            'amount_accuracy' => (int) cfg('amount_accuracy'),
        ];
    }
}
