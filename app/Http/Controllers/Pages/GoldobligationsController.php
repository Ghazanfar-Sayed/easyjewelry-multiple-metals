<?php

namespace App\Http\Controllers\Pages;

use App\Services\GoldLedger\Reports\ObligationService;
use Illuminate\Http\Request;

/**
 * Reports > Gold Ledger > Gold Obligations (/goldobligations) — PORT-ERA FEATURE, NO LEGACY FILE
 * (README "Gold ledger"; Filament twin App\Filament\Pages\Reports\GoldLedger\GoldObligations).
 *
 * The Unfix metal owed in pure grams, apart from priced inventory (ObligationService):
 *   + a party owes the company metal (an Unfix sale not yet fixed or paid in metal),
 *   − the company owes a party metal (an Unfix purchase not yet fixed or paid).
 *
 * Every movement is matched FIFO against the movements that settled it (fixings, metal vouchers,
 * returns), so each party shows which documents are still open and since when; "Movements" opens
 * them (/ajax/ajaxgoldledgermovements). Filters: as-of date, branch (the party's) and metal.
 */
class GoldobligationsController extends GoldLedgerReportController
{
    public function index(Request $request)
    {
        [$filters, $f] = $this->ledgerFilters($request, [], false);

        $report = app(ObligationService::class)->summary($filters);

        return view('pages.goldobligations', [
            'f' => $f,
            'report' => $report,
            'to' => $filters->to,
            'branches' => $this->branches(),
        ] + $this->common());
    }
}
