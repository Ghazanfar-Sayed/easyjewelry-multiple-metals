<?php

namespace App\Http\Controllers\Pages;

use App\Services\GoldLedger\GoldLedger;
use App\Support\GoldLedger\SourceType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of updateopening.php — a stand-alone one-off script (config/main.php only, no header/auth)
 * that rewrote the party opening balances from a hard-coded list and produced no output.
 * WARNING: like the legacy script, simply opening /updateopening performs the updates.
 */
class UpdateopeningController extends PageController
{
    public function index(Request $request)
    {
        $string = "1,1275.121,67230.15
2,485.875,21.77
3,214.855,477619.3
4,0,2
5,-1.997,-730.73
6,447.375,4785.48
7,0,43.51
8,0.012,273.06
9,0,0
10,0,0
12,5.723,3561.7
13,0.02,770
14,6.173,1.3
15,0,762
16,-0.727,996.46
17,0,-1553.43
18,3.147,88.29
19,1.481,-3.03
20,0.79,0.92
21,0.619,75.12
22,0.17,490
23,0.69,173.5
24,0.86,0
25,0,0
26,351.99,-1.79
27,-0.026,0.44
32,24.69,8135.75
33,0.2,74
34,0.16,0.77
35,-0.03,917.36
36,-0.038,4108.52
37,0,0
38,88.552,74.77
39,0.363,1030.37
40,69.193,88.78
41,-0.003,1766.21
43,-0.028,0.2";

        foreach (preg_split("/((\r?\n)|(\r\n?))/", $string) as $line) {
            $party = explode(',', $line);

            $currency_creditdebit = 1;
            if ((float) ($party[2] ?? 0) < 0) {
                $currency_creditdebit = 0;
            }
            $metal_creditdebit = 1;
            if ((float) ($party[1] ?? 0) < 0) {
                $metal_creditdebit = 0;
            }

            // PORT-ERA ADDITION: gold ledger — keep on re-port (one transaction per party, for the
            // ledger; the legacy updates ran on their own)
            DB::transaction(function () use ($party, $currency_creditdebit, $metal_creditdebit) {
                // every run rewrites real opening balances: log each change under the user who opened the URL
                $before = capturePartyOpeningState((int) ($party[0] ?? 0));

                DB::table('tbl_party')->where('id', (int) ($party[0] ?? 0))->update([
                    'opening_editor' => 1,
                    'opening_edit_date' => '2023-01-03',
                    'metal_opening_balance' => abs((float) ($party[1] ?? 0)),
                    'currency_opening_balance' => abs((float) ($party[2] ?? 0)),
                    'currency_opening_creditdebit' => $currency_creditdebit,
                    'metal_opening_creditdebit' => $metal_creditdebit,
                ]);
                recordPartyOpeningAudit((int) ($party[0] ?? 0), 'Edited', \App\Support\Legacy::userId(), $before);

                GoldLedger::sync(SourceType::PARTY_OPENING, (int) ($party[0] ?? 0)); // PORT-ERA ADDITION: gold ledger — keep on re-port
            });
        }

        // The legacy script printed nothing.
        return view('pages.updateopening');
    }
}
