<?php

namespace App\Http\Controllers\Pages;

use App\Filament\Pages\Reports\VatReport;
use App\Services\VatRegisterService;
use Illuminate\Http\Request;

/**
 * Added after the port: the classic pages of "VAT Reports", one per line of the VAT Report
 * (VatRegisterService) — vatreportsales, vatreportzerorated, vatreportsalesreturns,
 * vatreportpurchases, vatreportpurchasereturns, vatreportexpenses, vatreportpaid, vatreportreceived.
 * Each page controller names its register; the filters are the VAT Report's (?fromdate / ?todate,
 * and ?branch for a user who sees every branch), ?show=lines lists every line instead of every
 * document. Above the register: its totals, by month and by its breakdown column.
 */
abstract class VatRegisterController extends PageController
{
    /** The VatRegisterService::REGISTERS key of the page. */
    abstract protected function register(): string;

    public function index(Request $request, VatRegisterService $registers)
    {
        $register = $this->register();
        $branch = VatReport::branchOf(['branch' => $request->query('branch')]);

        $meta = VatRegisterService::REGISTERS[$register];
        [$from, $to] = [$request->query('fromdate'), $request->query('todate')];

        $report = $registers->report($register, $from, $to, $branch);
        $lines = $request->query('show') === 'lines' && isset($meta['lines']);
        $shown = $lines ? $registers->lines($register, $from, $to, $branch) : $report;

        $figures = array_keys($meta['figures']);
        $column = (string) array_key_first($meta['breakdown']);
        $summary = [
            'months' => $registers->byMonth($report['rows'], $figures),
            'breakdown' => $registers->breakdown(
                (isset($meta['text'][$column]) ? $report : ($lines ? $shown : $registers->lines($register, $from, $to, $branch)))['rows'],
                $column,
                $figures,
            ),
        ];

        $quarters = array_map(
            fn (array $quarter): array => [$quarter[0], date('d/m/Y', strtotime($quarter[1])), date('d/m/Y', strtotime($quarter[2]))],
            VatReport::quarters(),
        );

        return view('pages.vat-register', compact('register', 'meta', 'report', 'lines', 'shown', 'summary', 'quarters'));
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
