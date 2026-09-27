<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of enterloan.php — "Enter Loan" form (POST saveenterloan). */
class EnterloanController extends PageController
{
    public function index(Request $request)
    {
        // SHOW TABLE STATUS LIKE 'tbl_loan' → next auto-increment id
        $rowloanid = DB::select("SHOW TABLE STATUS LIKE 'tbl_loan'")[0] ?? null;
        $nextloanid = $rowloanid->Auto_increment ?? '';

        $itemoptions = $this->getavailableitemsforloan();

        return view('pages.enterloan', compact('nextloanid', 'itemoptions'));
    }

    public function store(Request $request)
    {
        if ($request->has('saveenterloan')) {
            try {
                DB::table('tbl_loan')->insert([
                    'loanrefnumber' => (string) $request->input('loanrefnumber', ''),
                    'date' => todbdate($request->input('date'), date('Y-m-d')),
                    'party' => (int) $request->input('party', 0),
                    'memo' => (string) $request->input('memo', ''),
                    'item_id' => (int) $request->input('item_id', 0),
                    'purity' => (float) $request->input('collateralpurity', 0),
                    'quantity' => (float) $request->input('collateralqty', 0),
                    'gweight' => (float) $request->input('collateralgweight', 0),
                    'pweight' => (float) $request->input('collateralpweight', 0),
                    'amount' => (float) $request->input('amount', 0),
                    'method' => (int) $request->input('method', 0),
                    'bank' => (int) $request->input('bank', 0),
                    'duration' => (int) $request->input('duration', 0),
                    'mir' => (float) $request->input('mir', 0),
                    'creator' => Legacy::userId(),
                ]);
            } catch (QueryException $e) {
                // legacy: print_r($insert->errorInfo())
                return swal_redirect('Please try again !', $e->getMessage());
            }

            return redirect('/viewloans');
        }

        return back();
    }

    /** Legacy local function getavailableitemsforloan($pdo): non-barcodeable items as "0<id>" options. */
    private function getavailableitemsforloan(): string
    {
        $output = '';

        foreach (DB::table('tbl_item')->where('barcodeable', 2)->get() as $rownonbarcode) {
            $output .= '<option  value="0'.$rownonbarcode->id.'">*'.$rownonbarcode->item_code.'*</option>';
        }

        return $output;
    }
}
