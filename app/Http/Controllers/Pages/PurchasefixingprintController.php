<?php

namespace App\Http\Controllers\Pages;

use App\Http\Controllers\Controller;
use App\Models\PurchaseFixing;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Classic /purchasefixingprint?id= — the A4 print of a Purchase Fixing voucher (print/purchase-fixing.blade.php,
 * the print/hedge-voucher conventions: print.layout, no CDN, pt()/pdate() labels). The permission is
 * purchase_fixing.print, checked here like every print sheet.
 */
class PurchasefixingprintController extends Controller
{
    public function index(Request $request)
    {
        $id = (int) $request->query('id');

        $rowfixing = DB::table('tbl_purchase_fixing')->where('id', $id)->first();
        if ($rowfixing === null) {
            throw new HttpResponseException(redirect('/'));
        }

        validatepermission(Legacy::sessionBranch(), $rowfixing->branch);

        abort_unless(LegacyAccess::can('purchase_fixing.print'), 403);

        return view('print.purchase-fixing', [
            'rowfixing' => $rowfixing,
            'rowparty' => DB::table('tbl_party')->where('id', $rowfixing->party)->first(),
            'rowbranch' => DB::table('tbl_branch')->where('id', $rowfixing->branch)->first(),
            'number' => PurchaseFixing::numberOf($rowfixing),
            'backUrl' => url('/viewpurchasefixing?id='.$id),
        ]);
    }
}
