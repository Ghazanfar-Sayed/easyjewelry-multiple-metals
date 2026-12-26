<?php

namespace App\Http\Controllers\Pages;

use App\Models\Account;
use App\Models\PartyType;
use App\Services\BalanceSheetDifference;
use App\Services\MetalPosition;
use App\Services\PartyBalanceService;
use App\Services\VatLedger;
use App\Support\BalanceCache;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\PostDatedCheque;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of balancesheet1.php — single-table balance sheet (Capital (Partners & Equities) / Stock & Liabilities / Difference).
 *
 * Added with the metal types: one gram column per metal, no metal tabs — Type | Gold Balance | Silver
 * Balance | … (every metal the branch shown trades, Metal::options(), Gold first) | Currency Balance. Each
 * metal column holds that metal's own pure grams only, never added across metals: partners and Party
 * Balance by PartyBalanceService::metalBalances(), Metal Stock by the metal of its items
 * (App\Services\MetalPosition::columns()). The totals and the Difference are per metal (that metal's grams
 * difference); Metal Stock Making and the money-only lines show 0 g in every metal column. A branch with
 * Gold only shows Gold Balance + Currency Balance. The Currency Balance column is unchanged; the
 * DataTables buttons export every column (the PDF landscape from three metals on).
 * Twin: Filament Reports\BalanceSheet.
 */
class Balancesheet1Controller extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = (int) cfg('weight_accuracy');
        $amount_accuracy = (int) cfg('amount_accuracy');

        $getfromdate = $request->query('fromdate');
        $gettodate = $request->query('todate');

        // every party / account balance of this page in a few grouped queries
        BalanceCache::warmParties($gettodate);
        BalanceCache::warmAccounts($getfromdate, $gettodate);

        // the gram columns: one per metal the branch shown trades, each holding that metal's own grams
        $metals = Metal::options($sessionbranch);
        $zero = MetalPosition::columns([], $metals);
        $capital = fn (array $grams): array => array_map(fn (float $v): float => Account::capital($v), $grams);

        // ---------------- Partners & Equities ----------------
        $partyrows = [];
        $totalmetalbalance = $zero;
        $totalcurrencybalance = 0;

        $partners = DB::table('tbl_party')->whereIn('type', PartyType::partnerIds())->get();
        $partnermetals = PartyBalanceService::metalBalances($partners->pluck('id'), $gettodate);

        foreach ($partners as $rowparty) {
            $metalbalance = MetalPosition::columns($partnermetals[(int) $rowparty->id] ?? [], $metals);
            $currencybalance = (float) fetchpartbal($rowparty->id, $gettodate)[2];

            $totalmetalbalance = MetalPosition::plus($totalmetalbalance, $metalbalance);
            $totalcurrencybalance = $totalcurrencybalance + ($currencybalance * (float) number_format((float) fetchcurrencyexchangerate($rowparty->currency), $amount_accuracy));

            $partyrows[] = [
                'party' => $rowparty,
                'metals' => $capital($metalbalance),
                'currencybalance' => Account::capital($currencybalance),
            ];
        }

        $tttmetalbalance = $totalmetalbalance;
        $tttcurrencybalance = $totalcurrencybalance;

        $pemetals = $capital($totalmetalbalance);
        $pecurrencybalance = Account::capital($totalcurrencybalance);

        // ---------------- Stock & Liabilities ----------------
        $tquantity = 0;
        $tgweight = 0;
        $tpweight = 0;
        $ttotalmetalbalance = $zero;
        $ttotalcurrencybalance = 0;

        $quantity = 0;
        $gweight = 0;
        $pweight = 0;
        $tnonbarcodemaking = 0.0;
        // the pure weight per metal of the items (Metal Stock)
        $stockmetals = [];

        foreach (DB::table('tbl_item')->get() as $rowitem) {
            if ($rowitem->barcodeable == 1) {
                $rowsubdetails = DB::table('tbl_item_barcode')
                    ->where('available', 0)
                    ->where('item_id', $rowitem->id)
                    ->selectRaw('sum(pweight) as tpweight, sum(gweight) as tgweight, count(id) as tquantity')
                    ->first();

                $quantity = (float) ($rowsubdetails->tquantity ?? 0);
                $gweight = (float) ($rowsubdetails->tgweight ?? 0);
                $pweight = (float) ($rowsubdetails->tpweight ?? 0);
            } elseif ($rowitem->barcodeable == 2) {
                [$quantity, $gweight, $pweight, $disabled] = fetchavailabilitynonbarcodes($rowitem->id, $sessionbranch);

                // Non-barcoded stock carries a making rate of its own now
                // (tbl_item_nonbarcode.unitmaking, set by purchases/openings and re-stated by a
                // metal revaluation), so it no longer contributes exactly zero making. The rate is
                // multiplied by the weight THIS REPORT uses, so the making and the weight beside
                // it come from the same figure. 0 until some document gives that stock a rate.
                // Twin: Filament Reports\BalanceSheet.
                $tnonbarcodemaking += fetchnonbarcodemakingrate($rowitem->id, $sessionbranch) * (float) $gweight;
            }

            $tquantity = $tquantity + $quantity;
            $tgweight = $tgweight + $gweight;
            $tpweight = $tpweight + $pweight;
            $itemmetal = Metal::normalise($rowitem->metal_type_id ?? null);
            $stockmetals[$itemmetal] = ($stockmetals[$itemmetal] ?? 0.0) + $pweight;
        }

        $stockgrams = MetalPosition::columns($stockmetals, $metals);
        $ttotalmetalbalance = MetalPosition::plus($ttotalmetalbalance, $stockgrams);

        $rowsubdetails = DB::table('tbl_item_barcode')->where('available', 0)->selectRaw('sum(unitmaking * gweight) as tmakingcost')->first();
        $tmakingcost = (float) ($rowsubdetails->tmakingcost ?? 0) + $tnonbarcodemaking;

        $ttotalcurrencybalance += $tmakingcost;

        // Party Balance (legacy types 1, 2, 5 — every type that is not a partner type)
        $partycurrencybalance = 0;
        $parties = DB::table('tbl_party')->whereIn('type', PartyType::regularIds())->orderBy('type', 'asc')->get();

        foreach ($parties as $rowparty) {
            $currencybalance = (float) fetchpartbal($rowparty->id, $gettodate)[2];

            $partycurrencybalance += ($currencybalance * (float) number_format((float) fetchcurrencyexchangerate($rowparty->currency), $amount_accuracy));
        }
        $partymetals = MetalPosition::columns(MetalPosition::partyBalances($parties->pluck('id'), $gettodate), $metals);
        $ttotalmetalbalance = MetalPosition::plus($ttotalmetalbalance, $partymetals);
        $ttotalcurrencybalance += $partycurrencybalance;

        // Account groups: Bank (1), Cash (12), Liability (5), Current Asset (6), Fix/Deposit Asset (7), Long Term Liability (8), Loan (9)
        $accountgroups = [];
        foreach ([Account::BANK => 'Bank', Account::CASH => 'Cash', 5 => 'Liability', 6 => 'Current Asset', 7 => 'Fix/Deposit Asset', 8 => 'Long Term Liability', 9 => 'Loan'] as $accounttype => $label) {
            $groupcurrencybalance = 0;
            foreach (DB::table('tbl_account')->where('type', $accounttype)->get() as $rowaccount) {
                $currencybalance = (float) fetchaccountbal($rowaccount->id, $getfromdate, $gettodate)[1];

                $groupcurrencybalance += ($currencybalance * (float) number_format((float) fetchcurrencyexchangerate($rowaccount->currency), $amount_accuracy));
            }
            $ttotalcurrencybalance += $groupcurrencybalance;

            $accountgroups[] = ['label' => $label, 'currencybalance' => $groupcurrencybalance];
        }

        // VAT Liability — FTA plan F11: the VAT Report's balance (App\Services\VatLedger) from the
        // beginning to the sheet's date, every branch, negated like the legacy block (which ignored
        // the date completely)
        $vatbalance = -1 * app(VatLedger::class)->balance(null, $gettodate);

        $ttotalcurrencybalance += $vatbalance;

        // post dated cheques issued: owed until the bank pays them on their cheque date (App\Support\PostDatedCheque)
        $postdated = -1 * PostDatedCheque::balance(null, $gettodate);
        $ttotalcurrencybalance += $postdated;

        $differencelines = app(BalanceSheetDifference::class)->lines($ttotalcurrencybalance + $tttcurrencybalance, $vatbalance, $gettodate);

        // the Difference per metal: that metal's grams only (the balances behind capital are the ledger's)
        $differencemetals = MetalPosition::plus($ttotalmetalbalance, $tttmetalbalance);

        return view('pages.balancesheet1', compact(
            'weight_accuracy', 'amount_accuracy', 'metals', 'zero',
            'partyrows', 'pemetals', 'pecurrencybalance',
            'stockgrams', 'tmakingcost',
            'partymetals', 'partycurrencybalance',
            'accountgroups', 'vatbalance', 'postdated',
            'ttotalmetalbalance', 'ttotalcurrencybalance',
            'tttmetalbalance', 'tttcurrencybalance',
            'differencemetals', 'differencelines'
        ));
    }
}
