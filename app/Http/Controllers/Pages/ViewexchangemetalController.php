<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewexchangemetal.php — read-only view of a "Metal Exchange" (uses modals/modalentersubdetails). */
class ViewexchangemetalController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $id = (int) $request->query('id', 0);

        $roweditexchange = DB::table('tbl_exchange_metal')->where('id', $id)->first();

        $branch = (int) ($roweditexchange->branch ?? 0);

        validatepermission($sessionbranch, $branch);

        $entersubdetailstype = 33;

        $details = [];
        foreach (DB::table('tbl_exchange_metal_details')->where('exchange_metal_id', $id)->get() as $roweditexchangedetails) {
            $details[] = [
                'row' => $roweditexchangedetails,
                'item' => DB::table('tbl_item')->where('id', $roweditexchangedetails->item_id)->first(),
            ];
        }

        return view('pages.viewexchangemetal', [
            'id' => $id,
            'branch' => $branch,
            'pagebranch' => $branch, // the '*' view composer overwrites $branch with Legacy::branch(); the view restores it from this
            'entersubdetailstype' => $entersubdetailstype,
            'roweditexchange' => $roweditexchange,
            'details' => $details,
            'availableitems' => $this->getavailableitemseditexchange($branch, $id),
        ]);
    }

    /** Legacy getavailableitemseditexchange($pdo,$branch,$id). */
    private function getavailableitemseditexchange(int $branch, int $id): string
    {
        $output = '';

        foreach (DB::table('tbl_exchange_metal_details')->where('exchange_metal_id', $id)->get() as $roweditexchangedetails) {
            $rowitem = DB::table('tbl_item_barcode')->where('id', $roweditexchangedetails->item_details_id)->first();

            $output .= '<option value="'.($rowitem->id ?? '').'">'.($rowitem->barcode ?? '').'</option>';
        }

        $available = DB::table('tbl_item_barcode')
            ->where('gweight', '!=', 0)
            ->where('available', 0)
            ->where(function ($q) use ($id) {
                $q->where('in_type', '!=', 3)->orWhere('in_ref_id', '!=', $id);
            })
            ->where('branch', $branch)
            ->get();

        foreach ($available as $rowavailablebarcodes) {
            $output .= '<option value="'.$rowavailablebarcodes->id.'">'.$rowavailablebarcodes->barcode.'</option>';
        }

        foreach (DB::table('tbl_item')->where('barcodeable', 1)->get() as $rowbarcode) {
            $output .= '<option  value="0'.$rowbarcode->id.'">.'.$rowbarcode->item_code.'.</option>';
        }

        foreach (DB::table('tbl_item')->where('barcodeable', 2)->get() as $rownonbarcode) {
            $output .= '<option  value="00'.$rownonbarcode->id.'">*'.$rownonbarcode->item_code.'*</option>';
        }

        return $output;
    }
}
