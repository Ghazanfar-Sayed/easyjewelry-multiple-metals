<?php

namespace App\Http\Controllers\Print;

use App\Filament\Resources\MetalRevaluations\MetalRevaluationResource;
use App\Http\Controllers\Pages\MetalrevaluationreportController;
use App\Support\Legacy;
use Illuminate\Support\Facades\DB;

/**
 * /admin/print/metal-revaluation/{id} — the printable detail report of one metal revaluation
 * (port-era feature, no legacy file): the panel URL of the classic /metalrevaluationreport?id=.
 *
 * Same sheet and same figures: the data comes from Pages\MetalrevaluationreportController::data()
 * and the view is the classic pages.metalrevaluationreport (a stand-alone layouts.print sheet).
 * Same access as the classic page: the metal_revaluation.print permission (the classic route is
 * the "print" page of that permission) and the document's branch.
 */
class MetalRevaluationController extends PrintController
{
    public function show(int $id)
    {
        DB::statement("SET time_zone = '+04:00'");

        $row = DB::table('tbl_metal_revaluation')->where('id', $id)->first();
        abort_if($row === null, 404);

        abort_unless(MetalRevaluationResource::canPrint(), 403);

        validatepermission(Legacy::sessionBranch(), (int) $row->branch);

        return view('pages.metalrevaluationreport', MetalrevaluationreportController::data($row));
    }
}
