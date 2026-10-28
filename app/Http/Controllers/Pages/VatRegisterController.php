<?php

namespace App\Http\Controllers\Pages;

use App\Filament\Pages\Reports\VatReport;
use App\Services\VatRegisterService;
use Illuminate\Http\Request;

/**
 * Added after the port: the classic pages of the VAT registers (VatRegisterService) —
 * vatreportsales, vatreportzerorated, vatreportpurchases, vatreportexpenses, vatreportpaid. Each
 * page controller names its register; the filters are the VAT Report's (?fromdate / ?todate, and
 * ?branch for a user who sees every branch).
 */
abstract class VatRegisterController extends PageController
{
    /** The VatRegisterService::REGISTERS key of the page. */
    abstract protected function register(): string;

    public function index(Request $request, VatRegisterService $registers)
    {
        $register = $this->register();
        $branch = VatReport::branchOf(['branch' => $request->query('branch')]);

        $report = $registers->report($register, $request->query('fromdate'), $request->query('todate'), $branch);

        $quarters = array_map(
            fn (array $quarter): array => [$quarter[0], date('d/m/Y', strtotime($quarter[1])), date('d/m/Y', strtotime($quarter[2]))],
            VatReport::quarters(),
        );

        return view('pages.vat-register', compact('register', 'report', 'quarters'));
    }

    /** The classic page of a register row's document (a VAT payment has none). */
    public static function documentUrl(string $kind, int $id): ?string
    {
        $page = match ($kind) {
            'invoice' => 'viewinvoice',
            'salesreturn' => 'viewsalesreturn',
            'bill' => 'viewbill',
            'purchasereturn' => 'viewpurchasereturn',
            'expense' => 'viewexpense',
            default => null,
        };

        return $page === null ? null : url('/'.$page.'?id='.$id);
    }
}
