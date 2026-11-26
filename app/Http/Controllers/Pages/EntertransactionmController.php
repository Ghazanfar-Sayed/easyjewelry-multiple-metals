<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\Metal;
use App\Support\MetalTransactionKind;
use App\Support\SaveAndNew;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of entertransactionm.php — enter a metal (pay/receive) transaction, or (?kind=p2p) a
 * party-to-party one (App\Support\MetalTransactionKind).
 */
class EntertransactionmController extends PageController
{
    public function index(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        $sessionbranch = Legacy::sessionBranch();
        $branch = (int) $request->query('branch', 0);

        validatepermission($sessionbranch, $branch);

        $rowtransactionid = DB::select("SHOW TABLE STATUS LIKE 'tbl_transaction_metal_main'")[0] ?? null;
        $nexttransactionid = $rowtransactionid->Auto_increment ?? '';

        $availableitems = $this->getavailableitemsfortransaction($branch);

        $kind = MetalTransactionKind::requested($request->query('kind'));

        return view('pages.entertransactionm', compact('branch', 'nexttransactionid', 'availableitems', 'kind'));
    }

    /**
     * Type / party / to_party of the posted voucher: a normal one has no to_party; a P2P posts
     * From Party (`party`) and To Party (`toparty`), which must be two different parties, and is
     * stored with MetalTransactionKind::p2pColumns() ($keepType: 2 for a new one, the stored type on edit).
     *
     * @return array{type: int, party: int, to_party: int}|string the columns, or the error to show
     */
    public static function postedParties(Request $request, string $kind, int $keepType = 2): array|string
    {
        $party = (int) $request->input('party');

        if ($kind !== MetalTransactionKind::P2P) {
            return ['type' => (int) $request->input('type'), 'party' => $party, 'to_party' => 0];
        }

        $toparty = (int) $request->input('toparty', 0);
        if ($party === 0 || $toparty === 0) {
            return 'Select both From Party and To Party.';
        }
        if ($party === $toparty) {
            return 'From Party and To Party must be different.';
        }

        return MetalTransactionKind::p2pColumns($party, $toparty, $keepType);
    }

    /** Legacy getavailableitemsfortransaction($pdo): every non-barcodeable item as <option>s (value prefixed with "0"). */
    private function getavailableitemsfortransaction(int|string|null $branch = null): string
    {
        $output = '';

        foreach (Metal::whereTraded(DB::table('tbl_item')->where('barcodeable', 2), $branch)->get() as $rownonbarcode) {
            $output .= '<option  value="0'.$rownonbarcode->id.'">*'.$rownonbarcode->item_code.'*</option>';
        }

        return $output;
    }

    public function store(Request $request)
    {
        DB::statement("SET time_zone = '+04:00'");

        if (! $request->has('saveentertransaction')) {
            return back();
        }

        $parties = self::postedParties($request, MetalTransactionKind::requested($request->input('kind')));
        if (is_string($parties)) {
            return redirect('/entertransactionm?branch='.(int) $request->input('entertransactionmbranch').'&kind='.MetalTransactionKind::P2P)
                ->with('swal', ['title' => 'Please try again !', 'text' => $parties, 'icon' => 'error']);
        }

        $userid = Legacy::userId();
        $date = todbdate($request->input('date'), '1970-01-01');
        $branch = (int) $request->input('entertransactionmbranch');
        $type = $parties['type'];
        $party = $parties['party'];
        $toparty = $parties['to_party'];
        $item_ids = (array) $request->input('item_id', []);
        $purities = (array) $request->input('productpurity', []);
        $qtys = (array) $request->input('productqty', []);
        $gweights = (array) $request->input('productgweight', []);
        $pweights = (array) $request->input('productpweight', []);

        $voucher_id = DB::transaction(function () use ($request, $userid, $date, $branch, $type, $party, $toparty, $item_ids, $purities, $qtys, $gweights, $pweights) {
            $voucher_id = DB::table('tbl_transaction_metal_main')->insertGetId([
                'transactionrefnumber' => (string) $request->input('transactionrefnumber'),
                'type' => $type,
                'metalozrate' => (float) $request->input('metalozrate', 0),
                'metalgrate' => (float) $request->input('metalgrate', 0),
                'metalexchangerate' => (float) $request->input('metalexchangerate', 0),
                'date' => $date,
                'party' => $party,
                'to_party' => $toparty,
                'memo' => (string) $request->input('memo'),
                'branch' => $branch,
                'creator' => $userid,
            ]);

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

                // tbl_transaction_metal carries no making columns, and both directions stay inside
                // one branch, so the only defensible rate is the one already prevailing there —
                // for an IN that is blending a rate into itself, a no-op, which is why neither
                // UPDATE below touches `unitmaking`. Only a NEW row needs the prevailing rate, so
                // that SUM(unitmaking * rem_gweight) keeps telling the truth.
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

            recordTransactionMetalAudit($voucher_id, 'Added', $userid);

            return $voucher_id;
        });

        // PORT-ERA ADDITION: Save & New — the same form again, empty (same branch and kind), with a notice
        // that links to the voucher (a P2P has none: to the list the legacy save went to).
        $saveAndNew = SaveAndNew::redirect(
            $request,
            '/entertransactionm?branch='.$branch.'&kind='.($toparty == 0 ? MetalTransactionKind::NORMAL : MetalTransactionKind::P2P),
            ($toparty == 0 ? 'Metal transaction' : 'P2P transaction').' #'.$voucher_id.' saved',
            $toparty == 0 ? '/voucherm?id='.$voucher_id : '/viewtransactionsm',
            $toparty == 0 ? 'View / Print' : 'View list',
        );
        if ($saveAndNew) {
            return $saveAndNew;
        }

        // Legacy redirected to voucherm.php?id=$id where $id was never defined; the new voucher id is used here.
        if ($toparty == 0) {
            return redirect('/voucherm?id='.$voucher_id);
        }

        return redirect('/viewtransactionsm');
    }
}
