<?php

namespace App\Http\Controllers\Print;

use App\Models\PurchaseFixing;
use App\Support\Legacy;
use Illuminate\Support\Facades\DB;

/**
 * /admin/print/purchase-fixing/{id} — the A4 print of a Purchase Fixing voucher (the Classic
 * /purchasefixingprint; same print/purchase-fixing.blade.php). The panel's own print URL, so the
 * Filament View page never links to a Classic route.
 */
class PurchaseFixingController extends PrintController
{
    public function show(int $id)
    {
        $rowfixing = DB::table('tbl_purchase_fixing')->where('id', $id)->first();
        if (! $rowfixing) {
            abort(404);
        }

        validatepermission(Legacy::sessionBranch(), $rowfixing->branch);

        $this->guard('purchase_fixing.print', $rowfixing);

        return view('print.purchase-fixing', [
            'rowfixing' => $rowfixing,
            'rowparty' => DB::table('tbl_party')->where('id', $rowfixing->party)->first(),
            'rowbranch' => DB::table('tbl_branch')->where('id', $rowfixing->branch)->first(),
            'number' => PurchaseFixing::numberOf($rowfixing),
            'backUrl' => route('filament.admin.resources.purchase-fixings.view', ['record' => $id]),
        ]);
    }
}
