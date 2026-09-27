<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewlocations.php — inventory locations with quantities/weights (?showzero=1). */
class ViewlocationsController extends PageController
{
    public function index(Request $request)
    {
        return view('pages.viewlocations', $this->buildData($request));
    }

    /** Shared with viewlocations1.php (identical legacy file). */
    protected function buildData(Request $request): array
    {
        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = (int) cfg('weight_accuracy');
        $amount_accuracy = (int) cfg('amount_accuracy');

        $showzero = $request->query('showzero');
        $showzeroflag = ($showzero == 0 || $showzero == '') ? 0 : 1;

        $rows = [];

        foreach (DB::table('tbl_location')->get() as $rowlocation) {
            $rowlastcheck = DB::table('tbl_location_check')
                ->select('date', 'remarks')
                ->where('location_id', $rowlocation->id)
                ->orderByDesc('id')
                ->first();

            $lastcheckdate = '<td> - ';

            if ($rowlastcheck) {
                $lastcheckdate = '<td data-sort="'.strtotime((string) $rowlastcheck->date).'"><font color="red"><b>'.date('d/M/Y  H:i:s', strtotime((string) $rowlastcheck->date)).'<b></font><b>  '.e($rowlastcheck->remarks).'</b>';
            }
            $lastcheckdate .= '<a type="button" class="btn btn-primary btn-sm" href="'.url('/viewchecksbylocation?id='.$rowlocation->id).'" style="float:right"><i class="fas fa-eye"></i></a></td>';

            $disabled = '';

            $rowdisabledelete = DB::table('tbl_item_barcode')->where('location', $rowlocation->id)->selectRaw('count(id) as tquantity')->first();

            if (($rowdisabledelete->tquantity ?? 0) > 0) {
                $disabled = 'disabled';
            }

            $sub = DB::table('tbl_item_barcode');
            branch_scope($sub, 'branch', $sessionbranch);
            $rowsubdetails = $sub->where('available', 0)->where('location', $rowlocation->id)
                ->selectRaw('sum(gweight) as tgweight, count(id) as tquantity')->first();

            $quantity = (float) ($rowsubdetails->tquantity ?? 0);
            $gweight = (float) ($rowsubdetails->tgweight ?? 0);

            // Check for zero balances and skip if needed
            if (($showzero == 0 || $showzero == '') &&
                (float) number_format($quantity, $amount_accuracy) == 0 &&
                (float) number_format($gweight, $weight_accuracy) == 0) {
                continue;
            }

            $rows[] = [
                'location' => $rowlocation,
                'lastcheckdate' => $lastcheckdate,
                'disabled' => $disabled,
                'quantity' => $quantity,
                'gweight' => $gweight,
            ];
        }

        $sub = DB::table('tbl_item_barcode');
        branch_scope($sub, 'branch', $sessionbranch);
        $rowsubdetails = $sub->where('available', 0)->where('location', 0)
            ->selectRaw('sum(gweight) as tgweight, count(id) as tquantity')->first();

        $unspecifiedquantity = (float) ($rowsubdetails->tquantity ?? 0);
        // legacy added $rowlocation->weight of the exhausted cursor (false → 0)
        $unspecifiedgweight = 0 + (float) ($rowsubdetails->tgweight ?? 0);

        return compact('rows', 'showzeroflag', 'weight_accuracy', 'unspecifiedquantity', 'unspecifiedgweight');
    }
}
