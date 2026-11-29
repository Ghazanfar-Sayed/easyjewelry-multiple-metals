<?php

namespace App\Http\Controllers\Pages;

use App\Http\Controllers\Controller;
use App\Support\HedgeFixingVoucher;
use App\Support\Legacy;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;

/**
 * Classic /fixinghedgevoucher?source=fixing|invoice|bill|opening&id= — the Sales / Purchase Fixing
 * Hedge Voucher (port-era, no legacy file). Same builder and sheet as the panel's
 * /admin/print/hedge-voucher/{source}/{id}; only the Back link differs. Not behind allowed.url: the
 * permission is the print permission of the source (fix_metal / invoice / bill / opening .print),
 * checked here like every print sheet.
 */
class FixinghedgevoucherController extends Controller
{
    public function index(Request $request)
    {
        $source = (string) $request->query('source', 'fixing');
        $id = (int) $request->query('id');

        $data = HedgeFixingVoucher::validSource($source) ? HedgeFixingVoucher::build($source, $id) : null;
        if ($data === null) {
            throw new HttpResponseException(redirect('/'));
        }

        validatepermission(Legacy::sessionBranch(), $data['first']->branch);

        if (! HedgeFixingVoucher::allowed($source, $data['owner'])) {
            throw new HttpResponseException(redirect('/'));
        }

        return view('print.fixing-hedge-voucher', $data + [
            'backUrl' => url(match ($source) {
                'invoice' => '/viewinvoice?id='.$id,
                'bill' => '/viewbill?id='.$id,
                'opening' => '/viewopening?id='.$id,
                default => '/viewfixing?id='.$id,
            }),
        ]);
    }
}
