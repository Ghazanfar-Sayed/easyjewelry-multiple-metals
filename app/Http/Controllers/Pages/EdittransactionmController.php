<?php

namespace App\Http\Controllers\Pages;

use App\Services\GoldLedger\GoldLedger;
use App\Support\GoldLedger\SourceType;
use App\Support\Legacy;
use App\Support\MetalTransactionKind;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of edittransactionm.php — edit a metal (pay/receive or party-to-party) transaction. */
class EdittransactionmController extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $sessionbranch = Legacy::sessionBranch();
        $id = (int) $request->query('id');

        $rowedittransactionm = DB::table('tbl_transaction_metal_main')->where('id', $id)->first();
        abort_if($rowedittransactionm === null, 404);

        $branch = $rowedittransactionm->branch;

        validatepermission($sessionbranch, $branch);

        $details = DB::table('tbl_transaction_metal')->where('transaction_metal_id', $id)->get();

        // Legacy referenced $rowtransactionid->Auto_increment without ever defining it (empty value).
        $nexttransactionid = '';

        $availableitems = $this->getavailableitemsfortransaction();

        // The kind is fixed on edit; a P2P is shown as From Party -> To Party whatever type it was stored with.
        $kind = MetalTransactionKind::of($rowedittransactionm);
        [$formparty, $formtoparty] = MetalTransactionKind::partiesOf($rowedittransactionm);

        return view('pages.edittransactionm', compact('id', 'rowedittransactionm', 'branch', 'details', 'nexttransactionid', 'availableitems', 'kind', 'formparty', 'formtoparty'));
    }

    /** Legacy getavailableitemsfortransaction($pdo): every non-barcodeable item as <option>s (value prefixed with "0"). */
    private function getavailableitemsfortransaction(): string
    {
        $output = '';

        foreach (DB::table('tbl_item')->where('barcodeable', 2)->get() as $rownonbarcode) {
            $output .= '<option  value="0'.$rownonbarcode->id.'">*'.$rownonbarcode->item_code.'*</option>';
        }

        return $output;
    }

    public function store(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $id = (int) $request->query('id');

        if (! $request->has('saveedittransaction')) {
            return back();
        }

        // The kind is fixed on edit (taken from the stored voucher, never from the request); a P2P keeps
        // the orientation it was stored with.
        $stored = DB::table('tbl_transaction_metal_main')->where('id', $id)->first();
        abort_if($stored === null, 404);
        $parties = EntertransactionmController::postedParties($request, MetalTransactionKind::of($stored), (int) $stored->type);
        if (is_string($parties)) {
            return back()->with('swal', ['title' => 'Please try again !', 'text' => $parties, 'icon' => 'error']);
        }

        $userid = Legacy::userId();
        $date = todbdate($request->input('date'), '1970-01-01');
        $branch = (int) $request->input('edittransactionmbranch');
        $type = $parties['type'];
        $party = $parties['party'];
        $toparty = $parties['to_party'];
        $item_ids = (array) $request->input('item_id', []);
        $purities = (array) $request->input('productpurity', []);
        $qtys = (array) $request->input('productqty', []);
        $gweights = (array) $request->input('productgweight', []);
        $pweights = (array) $request->input('productpweight', []);

        DB::transaction(function () use ($request, $id, $userid, $date, $branch, $type, $party, $toparty, $item_ids, $purities, $qtys, $gweights, $pweights) {
            $before = captureTransactionMetalState($id);

            // Legacy reverted the stock of the FIRST detail row only (single fetch) before deleting all rows.
            $rowtransaction = DB::table('tbl_transaction_metal')->where('transaction_metal_id', $id)->first();

            // No `unitmaking` here on purpose: tbl_transaction_metal carries no making columns and
            // both directions stay inside one branch, so the only defensible rate is the one
            // already prevailing there — reversing leaves it exactly as it was. Both branches
            // below are UPDATEs of an existing row, so no new row needs a rate either.
            // A P2P never moved the stock (an older one keeps the effect it had), so nothing is reverted.
            if ($rowtransaction && MetalTransactionKind::movesStock($rowtransaction->to_party)) {
                if ((int) $rowtransaction->type == 1) {
                    DB::table('tbl_item_nonbarcode')
                        ->where('item_id', $rowtransaction->item_id)->where('branch', $rowtransaction->branch)
                        ->update([
                            'rem_qty' => DB::raw('rem_qty + '.(float) $rowtransaction->quantity),
                            'rem_gweight' => DB::raw('rem_gweight + '.(float) $rowtransaction->gweight),
                            'rem_pweight' => DB::raw('rem_pweight + '.(float) $rowtransaction->pweight),
                        ]);
                } elseif ((int) $rowtransaction->type == 2) {
                    DB::table('tbl_item_nonbarcode')
                        ->where('item_id', $rowtransaction->item_id)->where('branch', $rowtransaction->branch)
                        ->update([
                            'rem_qty' => DB::raw('rem_qty - '.(float) $rowtransaction->quantity),
                            'rem_gweight' => DB::raw('rem_gweight - '.(float) $rowtransaction->gweight),
                            'rem_pweight' => DB::raw('rem_pweight - '.(float) $rowtransaction->pweight),
                        ]);
                }
            }

            DB::table('tbl_transaction_metal')->where('transaction_metal_id', $id)->delete();

            DB::table('tbl_transaction_metal_main')->where('id', $id)->update([
                'transactionrefnumber' => (string) $request->input('transactionrefnumber'),
                'type' => $type,
                'date' => $date,
                'party' => $party,
                'to_party' => $toparty,
                'memo' => (string) $request->input('memo'),
                'metalozrate' => (float) $request->input('metalozrate', 0),
                'metalgrate' => (float) $request->input('metalgrate', 0),
                'metalexchangerate' => (float) $request->input('metalexchangerate', 0),
                'branch' => $branch,
            ]);

            $voucher_id = $id;

            for ($i = 0; $i < count($item_ids); $i++) {
                $item_id = (int) $item_ids[$i];
                $productqty = (float) ($qtys[$i] ?? 0);
                $productgweight = (float) ($gweights[$i] ?? 0);
                $productpweight = (float) ($pweights[$i] ?? 0);

                DB::table('tbl_transaction_metal')->insert([
                    'transaction_metal_id' => $voucher_id,
                    'transactionrefnumber' => (string) $request->input('transactionrefnumber'),
                    'type' => $type,
                    'metalozrate' => (float) $request->input('metalozrate', 0),
                    'metalgrate' => (float) $request->input('metalgrate', 0),
                    'metalexchangerate' => (float) $request->input('metalexchangerate', 0),
                    'date' => $date,
                    'party' => $party,
                    'to_party' => $toparty,
                    'memo' => (string) $request->input('memo'),
                    'item_id' => $item_id,
                    'purity' => (float) ($purities[$i] ?? 0),
                    'quantity' => $productqty,
                    'gweight' => $productgweight,
                    'pweight' => $productpweight,
                    'branch' => $branch,
                    'creator' => $userid,
                ]);

                // P2P: the metal goes from party to party and never passes through the branch.
                if (! MetalTransactionKind::movesStock($toparty)) {
                    continue;
                }

                $checkcount = DB::table('tbl_item_nonbarcode')->where('item_id', $item_id)->where('branch', $branch)->count();

                // Same rule as EntertransactionmController::store(): no making columns on the
                // source and a single branch, so an IN would blend a rate into itself (a no-op)
                // and neither UPDATE touches `unitmaking`; only a NEW row is given the prevailing
                // rate, so SUM(unitmaking * rem_gweight) keeps telling the truth.
                $rate = fetchnonbarcodemakingrate($item_id, $branch);

                if ($type == 1) {
                    if ($checkcount == 1) {
                        DB::table('tbl_item_nonbarcode')
                            ->where('item_id', $item_id)->where('branch', $branch)
                            ->update([
                                'rem_qty' => DB::raw('rem_qty - '.$productqty),
                                'rem_gweight' => DB::raw('rem_gweight - '.$productgweight),
                                'rem_pweight' => DB::raw('rem_pweight - '.$productpweight),
                            ]);
                    } else {
                        DB::table('tbl_item_nonbarcode')->insert([
                            'item_id' => $item_id,
                            'rem_qty' => -1 * $productqty,
                            'rem_gweight' => -1 * $productgweight,
                            'rem_pweight' => -1 * $productpweight,
                            'unitmaking' => $rate,
                            'branch' => $branch,
                        ]);
                    }
                } elseif ($type == 2) {
                    if ($checkcount == 1) {
                        DB::table('tbl_item_nonbarcode')
                            ->where('item_id', $item_id)->where('branch', $branch)
                            ->update([
                                'rem_qty' => DB::raw('rem_qty + '.$productqty),
                                'rem_gweight' => DB::raw('rem_gweight + '.$productgweight),
                                'rem_pweight' => DB::raw('rem_pweight + '.$productpweight),
                            ]);
                    } else {
                        DB::table('tbl_item_nonbarcode')->insert([
                            'item_id' => $item_id,
                            'rem_qty' => $productqty,
                            'rem_gweight' => $productgweight,
                            'rem_pweight' => $productpweight,
                            'unitmaking' => $rate,
                            'branch' => $branch,
                        ]);
                    }
                }
            }

            recordTransactionMetalAudit($id, 'Edited', $userid, $before);

            // PORT-ERA ADDITION: gold ledger (README "Gold ledger") — keep on re-port
            GoldLedger::sync(SourceType::VOUCHER, $id);
        });

        if ($toparty == 0) {
            return redirect('/voucherm?id='.$id);
        }

        return redirect('/viewtransactionsm');
    }
}
