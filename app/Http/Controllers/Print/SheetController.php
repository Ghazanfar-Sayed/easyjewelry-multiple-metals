<?php

namespace App\Http\Controllers\Print;

use App\Http\Controllers\Controller;
use App\Services\CorporateTaxService;
use App\Support\DebitNote;
use App\Support\Legacy;
use App\Support\Manual;
use Illuminate\Http\Request;

/**
 * Panel print sheets of pages whose Classic twin printed them (same view, same data, same checks):
 *
 *   /admin/print/tax-debit-note/{id}  Classic /debitnoteprint?id=     the FTA tax debit note issued on an invoice
 *                                    (not /admin/print/debit-note/{id}, the purchase-return note)
 *   /admin/print/corporate-tax?year=  Classic /corporatetaxprint?year=
 *   /admin/print/help                 Classic /help/print             the whole user manual
 *   /admin/print/auditor-guide        Classic /help/auditor           administrators
 *
 * The page permissions (viewinvoices, vatreport) are the route's EnsureLegacyPageAllowed middleware
 * (routes/filament-print.php); the rest is checked here like the Classic controller does.
 */
class SheetController extends Controller
{
    public function taxDebitNote(int $id)
    {
        $data = DebitNote::printData($id);
        validatepermission(Legacy::sessionBranch(), $data['note']->branch);

        return view('print.debit-note', $data);
    }

    public function corporateTax(Request $request)
    {
        return view('pages.corporatetaxprint', app(CorporateTaxService::class)->printData((int) $request->query('year')));
    }

    public function manual()
    {
        return view('pages.helpprint', ['title' => 'User manual', 'html' => Manual::wholeManual()]);
    }

    public function auditorGuide()
    {
        abort_unless(Legacy::role() === 1, 403);

        return view('pages.helpprint', ['title' => 'Auditor guide', 'html' => Manual::auditorGuide()]);
    }
}
