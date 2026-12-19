<?php

namespace App\Http\Controllers\Pages;

use App\Support\DocumentMetal;
use App\Support\Legacy;
use App\Support\PurchaseFixingHedge;
use App\Support\WeightUom;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Edit a Purchase Fixing voucher + save — EditfixingController applied to tbl_purchase_fixing.
 * Everything is recomputed on the server (PurchasefixingController::compute()); the payments are
 * replaced, like a document edit deletes and re-inserts its payments (the audit pairs them).
 */
class EditpurchasefixingController extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $id = (int) $request->query('id');

        $roweditpurchasefixing = DB::table('tbl_purchase_fixing')->where('id', $id)->first();

        $branch = $roweditpurchasefixing->branch ?? null;

        validatepermission(Legacy::sessionBranch(), $branch);

        return view('pages.editpurchasefixing', PurchasefixingController::formVars($branch, $roweditpurchasefixing) + [
            'id' => $id,
            'row' => $roweditpurchasefixing,
        ] + ['pagebranch' => $branch]);
    }

    public function store(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $id = (int) $request->query('id');

        $roweditpurchasefixing = DB::table('tbl_purchase_fixing')->where('id', $id)->first();
        $branch = $roweditpurchasefixing->branch ?? null;
        validatepermission(Legacy::sessionBranch(), $branch);

        if (! $request->has('saveeditpurchasefixing')) {
            return back();
        }

        $post = PurchasefixingController::readPost($request);

        if (! DocumentMetal::isValid($post['branch'], $post['metal'])) {
            return swal_redirect('Please try again !', 'This branch does not trade the metal chosen for this Fixing & Premium voucher. Please choose the metal again.')->withInput();
        }

        foreach ([$post['rate_uom'], $post['premium_uom']] as $uom) {
            if (! WeightUom::convertsToGrams($uom)) {
                return swal_redirect('Please try again !', 'The rate unit '.$uom.' has no gram conversion. Choose OZ, GMS, KG, TTB or CT.')->withInput();
            }
        }

        if ($post['party'] <= 0 || $post['weight'] <= 0 || $post['metal_rate_exch'] <= 0 || $post['premium_exch'] <= 0 || $post['exchangerate'] <= 0) {
            return swal_redirect('Please try again !', 'Supplier, a positive weight and positive exchange rates are required.')->withInput();
        }

        if (($stoneError = PurchasefixingController::stoneError($post)) !== null) {
            return swal_redirect('Please try again !', $stoneError)->withInput();
        }

        $userid = Legacy::userId();
        $computed = PurchasefixingController::compute($post);

        DB::transaction(function () use ($id, $post, $computed, $userid) {
            $before = capturePurchaseFixingState($id);

            // the number stays: the id of the row is the voucher's number
            DB::table('tbl_purchase_fixing')->where('id', $id)->update(PurchasefixingController::row($id, $post, $computed, $userid));

            // an edit deletes and re-inserts the document's payments under new ids
            DB::table('tbl_transaction_currency')->where('purchasefixingidpaid', $id)->delete();
            PurchasefixingController::insertPayments($id, $post, $computed, $userid);

            // and its fixing is deleted and re-inserted too (App\Support\PurchaseFixingHedge; none for Normal)
            PurchaseFixingHedge::replace($id, $post, $computed, $userid);

            recordPurchaseFixingAudit($id, 'Edited', $userid, $before);
        });

        return redirect('/viewpurchasefixings');
    }
}
