<?php

namespace App\Http\Controllers\Pages;

use App\Models\Party;
use App\Models\PurchaseFixing;
use App\Services\PartyStatementMetals;
use App\Support\ChequePayment;
use App\Support\CurrencyTransactionKind;
use App\Support\Legacy;
use App\Support\MetalTabs;
use App\Support\PurchaseFixingPosting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of partystatement.php — party statement (gross + pure metal and currency ledger).
 * Partystatement1Controller (partystatement1.php) reuses the same ledger rows with a different layout.
 *
 * Added with the metal types: a tab per metal the PARTY's branch trades (?metal=, App\Support\MetalTabs),
 * "All metals" first and the default — the currency ledger only (the rows that move money, no gram
 * column) — and on a metal tab that metal's ledger in grams only: its opening, the rows that move that
 * metal with its pure weight, the running gram balance, its closing (App\Services\PartyStatementMetals,
 * the Filament page's code; no gross weight there, it is not split by metal; no money, it lives on
 * "All metals" only, so a currency voucher or a journal is not on a metal tab). With one metal there is no
 * tab bar and both pages are the legacy ledger, unchanged. The tabbed table is partials.partystatement-tab.
 */
class PartystatementController extends PageController
{
    public function index(Request $request)
    {
        $data = $this->statement($request);

        return view('pages.partystatement', $data);
    }

    /** Everything both statement pages need. */
    protected function statement(Request $request): array
    {
        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = (int) cfg('weight_accuracy');
        $amount_accuracy = (int) cfg('amount_accuracy');
        $rowconfig = cfg('rowconfig');
        $grams_per_ounce_rate_raw = (float) ($rowconfig->grams_per_ounce_rate ?? 0); // legacy used $rowconfig->grams_per_ounce_rate (un-multiplied)

        $id = (int) $request->query('id', 0);

        $rowparty = DB::table('tbl_party')->where('id', $id)->first();
        if (! $rowparty) {
            abort(404);
        }

        $branch = $rowparty->branch;
        validatepermission($sessionbranch, $branch);

        // the metals of the party's branch, whichever branch the user sees
        $metalTabs = MetalTabs::make($branch, $request->query('metal'), true);
        $tabmetal = $metalTabs->show() ? $metalTabs->metal() : null;

        $getfromdate = $request->query('fromdate');
        $gettodate = $request->query('todate');

        if ($getfromdate === null || $getfromdate === '') {
            $fromdate = '1970-01-01';
        } else {
            $fromdate = todbdate($getfromdate, '1970-01-01');
        }

        if ($gettodate === null || $gettodate === '') {
            $todate = date('Y-m-d');
        } else {
            $todate = todbdate($gettodate, date('Y-m-d'));
        }

        $range = [$fromdate, $todate];
        $currencyabb = fetchcurrencyabb($rowparty->currency);
        $partyname = fetchpartyname($rowparty->id);
        $branchname = fetchbranchname($rowparty->branch);
        $title = $branchname.' : '.$partyname.' ('.$currencyabb.')';

        // ---- opening balance ----
        // from the beginning, the openings this shareholder takes through their "From" get rows of
        // their own; with a From date they are in what was brought forward, like everything earlier
        $openingsfrom = collect();

        if ($getfromdate === null || $getfromdate === '') {
            $fetchbal = fetchpartbal($id, '01/01/1970');
            $openingsfrom = Party::openingsFrom([$id]);
            $fetchbal[1] += $openingsfrom->sum('metal');
            $fetchbal[2] += $openingsfrom->sum('money');
        } else {
            $fetchbal = fetchpartbal($id, date('d/m/Y', strtotime('-1 day', strtotime(str_replace('/', '-', $getfromdate)))));
        }

        $metal_debit = 0;
        $g_metal_debit = 0;
        $metal_credit = 0;
        $g_metal_credit = 0;
        $currency_debit = 0;
        $currency_credit = 0;

        if ($fetchbal[1] < 0) {
            $metal_credit = abs($fetchbal[1]);
            $g_metal_credit = abs($fetchbal[1]);
        } else {
            $metal_debit = abs($fetchbal[1]);
            $g_metal_debit = abs($fetchbal[1]);
        }
        $metal_balance = $fetchbal[1];

        if ($fetchbal[2] < 0) {
            $currency_credit = abs($fetchbal[2]);
        } else {
            $currency_debit = abs($fetchbal[2]);
        }
        $currency_balance = $fetchbal[2];

        $opening = compact('metal_debit', 'g_metal_debit', 'metal_credit', 'g_metal_credit', 'currency_debit', 'currency_credit', 'metal_balance', 'currency_balance');

        // by date and time: DataTables sorts on the date alone and keeps this order within a day
        $rows = sort_chronologically($this->ledgerRows($id, $range, $grams_per_ounce_rate_raw, $amount_accuracy, $openingsfrom, $tabmetal !== null));

        // ---- closing balance (tfoot) ----
        $balance = fetchpartbal($id, $gettodate);

        // ---- the open metal tab: the currency ledger, or one metal's ----
        $tab = null;
        if ($metalTabs->show() && $metalTabs->isAll()) {
            $tab = [
                'rows' => PartyStatementMetals::currencyRows((float) $currency_balance, $rows, $amount_accuracy),
                'closing_currency' => (float) $balance[2],
            ];
        } elseif ($tabmetal !== null) {
            // before the period: the rows already in the opening balance, to tell its metals apart
            $prior = [];
            if ($fromdate > '1970-01-01' && $getfromdate !== null && $getfromdate !== '') {
                $prior = $this->ledgerRows($id, ['1970-01-01', date('Y-m-d', strtotime($fromdate.' -1 day'))], $grams_per_ounce_rate_raw, $amount_accuracy, Party::openingsFrom([$id]), true);
            }
            $sections = PartyStatementMetals::sections($rowparty, [(float) $metal_balance, (float) $currency_balance], $rows, $prior, $weight_accuracy, $amount_accuracy);
            // grams only: money lives on the "All metals" tab
            $tab = PartyStatementMetals::gramSectionOf($sections, $tabmetal, $weight_accuracy, $amount_accuracy);
        }
        $tabtitle = $metalTabs->title($title);

        return compact(
            'id', 'rowparty', 'branch', 'fromdate', 'todate', 'getfromdate', 'gettodate',
            'weight_accuracy', 'amount_accuracy', 'currencyabb', 'partyname', 'branchname', 'title',
            'opening', 'rows', 'balance', 'metalTabs', 'tab', 'tabtitle'
        );
    }

    /**
     * The ledger rows, in the exact order the legacy page emitted them.
     * Each row: date, time, type, id, reference, g_metal_debit, metal_debit, g_metal_credit, metal_credit,
     * currency_debit, currency_credit, edit (HTML for the Edit cell, '' for none); with $withParts also
     * `parts`, the metals other than Gold each row moves (App\Services\PartyStatementMetals) — only a
     * metal tab needs them.
     */
    protected function ledgerRows(int $id, array $range, float $grams_per_ounce_rate_raw, int $amount_accuracy, iterable $openingsfrom = [], bool $withParts = false): array
    {
        $lineParts = fn (string $details, string $key, $docId, string $amountColumn): array => $withParts ? PartyStatementMetals::lineParts($details, $key, $docId, $amountColumn) : [];
        $singleParts = fn ($metal): array => $withParts ? PartyStatementMetals::singleMetalParts($metal) : [];

        $rows = [];

        $editbtn = function (string $page, $rid): string {
            return '<a type="button" href="'.url('/'.$page.'?id='.$rid).'"   class="btn btn-warning" target="_blank" style="width:100%"><i  style="color:#ffffff" class="fas fa-edit"></i></a>';
        };
        $editbtnjournal = function ($rid): string {
            return '<a href="'.url('/editjournal?id='.$rid).'"  class="btn btn-warning" target="_blank" style="width:100%"><i  style="color:#ffffff" class="fas fa-edit"></i></a>';
        };
        $add = function (array $r) use (&$rows) {
            $rows[] = array_merge([
                'g_metal_debit' => 0, 'metal_debit' => 0, 'g_metal_credit' => 0, 'metal_credit' => 0,
                'currency_debit' => 0, 'currency_credit' => 0, 'edit' => '', 'parts' => [],
            ], $r);
        };

        // Metal Sales
        foreach (DB::table('tbl_invoice')->whereBetween('date', $range)->where('party', $id)->get() as $rowinvoice) {
            $r = ['parts' => $lineParts('tbl_invoice_details', 'invoice_id', $rowinvoice->id, (int) $rowinvoice->invoicetype == 2 ? 'total' : 'totalmaking'), 'date' => $rowinvoice->date, 'time' => $rowinvoice->created_at, 'type' => 'Metal Sales', 'id' => $rowinvoice->id, 'reference' => $rowinvoice->invoicerefnumber, 'edit' => $editbtn('editinvoice', $rowinvoice->id)];
            if ((int) $rowinvoice->invoicetype == 1) {
                $r['metal_debit'] = (float) $rowinvoice->totalpweight;
                $r['g_metal_debit'] = (float) $rowinvoice->totalgweight;
                $r['currency_debit'] = (float) $rowinvoice->totalmaking;
            } elseif ((int) $rowinvoice->invoicetype == 2) {
                $r['currency_debit'] = (float) $rowinvoice->total;
            }
            $add($r);
        }

        // Metal Purchase
        foreach (DB::table('tbl_bill')->whereBetween('date', $range)->where('party', $id)->get() as $rowbill) {
            $r = ['parts' => $lineParts('tbl_bill_details', 'bill_id', $rowbill->id, (int) $rowbill->billtype == 2 ? 'total' : 'totalmaking'), 'date' => $rowbill->date, 'time' => $rowbill->created_at, 'type' => 'Metal Purchase', 'id' => $rowbill->id, 'reference' => $rowbill->billrefnumber, 'edit' => $editbtn('editbillwholesale', $rowbill->id)];
            if ((int) $rowbill->billtype == 1) {
                $r['metal_credit'] = (float) $rowbill->totalpweight;
                $r['g_metal_credit'] = (float) $rowbill->totalgweight;
                $r['currency_credit'] = (float) $rowbill->totalmaking;
            } elseif ((int) $rowbill->billtype == 2) {
                $r['currency_credit'] = (float) $rowbill->total;
            }
            $add($r);
        }

        // Purchase Fixing voucher: a Normal one owes the supplier its net amount in the voucher's
        // currency, like a Fix purchase bill (a Hedge voucher's fixing is listed with the fixings)
        foreach (DB::table('tbl_purchase_fixing')->whereBetween('date', $range)->where('party', $id)->where('fixing_type', 1)->get() as $rowpurchasefixing) {
            $add([
                'parts' => PartyStatementMetals::singleMetalParts($rowpurchasefixing->metal_type_id),
                'date' => $rowpurchasefixing->date,
                'time' => $rowpurchasefixing->created_at,
                'type' => 'Purchase Fixing',
                'id' => $rowpurchasefixing->id,
                'reference' => PurchaseFixing::number($rowpurchasefixing->id),
                'edit' => $editbtn('editpurchasefixing', $rowpurchasefixing->id),
                'currency_credit' => PurchaseFixingPosting::documentAmount($rowpurchasefixing->net_amount, $rowpurchasefixing->exchangerate),
            ]);
        }

        // Metal Sales Return
        foreach (DB::table('tbl_sales_return')->whereBetween('date', $range)->where('party', $id)->get() as $rowsalesreturn) {
            $r = ['parts' => $lineParts('tbl_sales_return_details', 'salesreturn_id', $rowsalesreturn->id, (int) $rowsalesreturn->salesreturntype == 2 ? 'total' : 'totalmaking'), 'date' => $rowsalesreturn->date, 'time' => $rowsalesreturn->created_at, 'type' => 'Metal Sales Return', 'id' => $rowsalesreturn->id, 'reference' => $rowsalesreturn->salesreturnrefnumber, 'edit' => $editbtn('editsalesreturn', $rowsalesreturn->id)];
            if ((int) $rowsalesreturn->salesreturntype == 1) {
                $r['metal_credit'] = (float) $rowsalesreturn->totalpweight;
                $r['g_metal_credit'] = (float) $rowsalesreturn->totalgweight;
                $r['currency_credit'] = (float) $rowsalesreturn->totalmaking;
            } elseif ((int) $rowsalesreturn->salesreturntype == 2) {
                $r['currency_credit'] = (float) $rowsalesreturn->total;
            }
            $add($r);
        }

        // Metal Purchase Return
        foreach (DB::table('tbl_purchase_return')->whereBetween('date', $range)->where('party', $id)->get() as $rowpurchasereturn) {
            $r = ['parts' => $lineParts('tbl_purchase_return_details', 'purchasereturn_id', $rowpurchasereturn->id, (int) $rowpurchasereturn->purchasereturntype == 2 ? 'total' : 'totalmaking'), 'date' => $rowpurchasereturn->date, 'time' => $rowpurchasereturn->created_at, 'type' => ' Metal Purchase Return', 'id' => $rowpurchasereturn->id, 'reference' => $rowpurchasereturn->purchasereturnrefnumber, 'edit' => $editbtn('editpurchasereturn', $rowpurchasereturn->id)];
            if ((int) $rowpurchasereturn->purchasereturntype == 1) {
                $r['metal_debit'] = (float) $rowpurchasereturn->totalpweight;
                $r['g_metal_debit'] = (float) $rowpurchasereturn->totalgweight;
                $r['currency_debit'] = (float) $rowpurchasereturn->totalmaking;
            } elseif ((int) $rowpurchasereturn->purchasereturntype == 2) {
                $r['currency_debit'] = (float) $rowpurchasereturn->total;
            }
            $add($r);
        }

        // Currency Transaction
        foreach (DB::table('tbl_transaction_currency')->whereBetween('date', $range)->where('party', $id)->get() as $rowcurrencytransaction) {
            $r = ['date' => $rowcurrencytransaction->date, 'time' => $rowcurrencytransaction->created_at, 'id' => $rowcurrencytransaction->id, 'reference' => $rowcurrencytransaction->transactionrefnumber, 'edit' => $editbtn('edittransactionc', $rowcurrencytransaction->id)];
            $type = '';
            if ((int) $rowcurrencytransaction->type == 1) {
                $r['currency_debit'] = (float) $rowcurrencytransaction->amount;
                $type = 'Pay';
            } elseif ((int) $rowcurrencytransaction->type == 2) {
                $r['currency_credit'] = (float) $rowcurrencytransaction->amount;
                $type = 'Receive';
            }
            $r['type'] = 'Currency Transaction ('.$type.')';
            $r['type1'] = 'Currency ('.$type.')'; // partystatement1 wording
            // P2P (App\Support\CurrencyTransactionKind): this party is the From side
            if (CurrencyTransactionKind::isP2p($rowcurrencytransaction)) {
                $r['type'] = $r['type1'] = (int) $rowcurrencytransaction->type == 1
                    ? 'P2P from '.fetchpartyname($rowcurrencytransaction->to_party)
                    : 'P2P to '.fetchpartyname($rowcurrencytransaction->to_party);
            }
            $add($r);
        }

        // P2P Currency Transaction (to_party): the To side, by to_amount (the To party's currency), the
        // mirror of `type` (a P2P is stored as type 2: the To party is paid)
        foreach (DB::table('tbl_transaction_currency')->whereBetween('date', $range)->where('to_party', $id)->where('to_party', '<>', 0)->get() as $rowcurrencytransaction) {
            $r = ['date' => $rowcurrencytransaction->date, 'time' => $rowcurrencytransaction->created_at, 'id' => $rowcurrencytransaction->id, 'reference' => $rowcurrencytransaction->transactionrefnumber, 'edit' => $editbtn('edittransactionc', $rowcurrencytransaction->id)];
            $toAmount = CurrencyTransactionKind::toAmountOf($rowcurrencytransaction);
            if ((int) $rowcurrencytransaction->type == 1) {
                $r['currency_credit'] = $toAmount;
                $r['type'] = 'P2P to '.fetchpartyname($rowcurrencytransaction->party);
            } else {
                $r['currency_debit'] = $toAmount;
                $r['type'] = 'P2P from '.fetchpartyname($rowcurrencytransaction->party);
            }
            $r['type1'] = $r['type'];
            $add($r);
        }

        // Metal Transaction (party)
        foreach (DB::table('tbl_transaction_metal_main')->whereBetween('date', $range)->where('party', $id)->get() as $rowmetaltransaction) {
            $detail = DB::table('tbl_transaction_metal')->whereBetween('date', $range)->where('transaction_metal_id', $rowmetaltransaction->id)
                ->selectRaw('sum(gweight) as tgweight, sum(pweight) as tpweight, min(created_at) as created_at')->first();

            $p2p = '';
            if ((int) $rowmetaltransaction->to_party != 0) {
                $p2p = 'P2P';
            }

            $r = ['parts' => $withParts ? PartyStatementMetals::transactionParts($rowmetaltransaction->id, $range) : [], 'date' => $rowmetaltransaction->date, 'time' => $detail->created_at ?? null, 'id' => $rowmetaltransaction->id, 'reference' => $rowmetaltransaction->transactionrefnumber, 'edit' => $editbtn('edittransactionm', $rowmetaltransaction->id)];
            $type = '';
            if ((int) $rowmetaltransaction->type == 1) {
                $r['metal_debit'] = (float) ($detail->tpweight ?? 0);
                $r['g_metal_debit'] = (float) ($detail->tgweight ?? 0);
                $type = 'Pay';
            } elseif ((int) $rowmetaltransaction->type == 2) {
                $r['metal_credit'] = (float) ($detail->tpweight ?? 0);
                $r['g_metal_credit'] = (float) ($detail->tgweight ?? 0);
                $type = 'Receive';
            }
            $r['type'] = trim($p2p.' Metal '.$type);
            $add($r);
        }

        // P2P Metal Transaction (to_party)
        foreach (DB::table('tbl_transaction_metal_main')->whereBetween('date', $range)->where('to_party', $id)->get() as $rowmetaltransaction) {
            $detail = DB::table('tbl_transaction_metal')->whereBetween('date', $range)->where('transaction_metal_id', $rowmetaltransaction->id)
                ->selectRaw('sum(gweight) as tgweight, sum(pweight) as tpweight, min(created_at) as created_at')->first();

            $r = ['parts' => $withParts ? PartyStatementMetals::transactionParts($rowmetaltransaction->id, $range) : [], 'date' => $rowmetaltransaction->date, 'time' => $detail->created_at ?? null, 'id' => $rowmetaltransaction->id, 'reference' => $rowmetaltransaction->transactionrefnumber, 'edit' => $editbtn('edittransactionm', $rowmetaltransaction->id)];
            $type = '';
            if ((int) $rowmetaltransaction->type == 1) {
                $r['metal_credit'] = (float) ($detail->tpweight ?? 0);
                $r['g_metal_credit'] = (float) ($detail->tgweight ?? 0);
                $type = 'Receive';
            } elseif ((int) $rowmetaltransaction->type == 2) {
                $r['metal_debit'] = (float) ($detail->tpweight ?? 0);
                $r['g_metal_debit'] = (float) ($detail->tgweight ?? 0);
                $type = 'Pay';
            }
            $r['type'] = 'P2P Metal '.$type;
            $add($r);
        }

        // Metal Fixing type 0 (buy: metal debit, currency credit)
        $fixings0 = DB::table('tbl_fix_metal')->whereBetween('date', $range)->where('type', 0)->where('party', $id)->get();
        $fixings1 = DB::table('tbl_fix_metal')->whereBetween('date', $range)->where('type', 1)->where('party', $id)->get();
        $fixingparts = $withParts ? PartyStatementMetals::fixingParts($fixings0->concat($fixings1)) : [];
        foreach ($fixings0 as $rowfixmetal) {
            $add([
                'parts' => $fixingparts[(int) $rowfixmetal->id] ?? [],
                'date' => $rowfixmetal->date, 'time' => $rowfixmetal->created_at, 'type' => 'Metal Fixing', 'id' => $rowfixmetal->id, 'reference' => fixing_reference($rowfixmetal), // its fixingrefnumber ("Bill #2"), else Fixing #id
                'metal_debit' => (float) $rowfixmetal->pweight,
                'g_metal_debit' => (float) ($rowfixmetal->gweight ?? 0),
                'currency_credit' => (float) $rowfixmetal->amount,
                'edit' => $editbtn('editfixing', $rowfixmetal->id),
            ]);
        }

        // Metal Fixing type 1 (sell: metal credit, currency debit)
        foreach ($fixings1 as $rowfixmetal) {
            $add([
                'parts' => $fixingparts[(int) $rowfixmetal->id] ?? [],
                'date' => $rowfixmetal->date, 'time' => $rowfixmetal->created_at, 'type' => 'Metal Fixing', 'id' => $rowfixmetal->id, 'reference' => fixing_reference($rowfixmetal), // its fixingrefnumber ("Bill #2"), else Fixing #id
                'metal_credit' => (float) $rowfixmetal->pweight,
                'g_metal_credit' => (float) ($rowfixmetal->gweight ?? 0),
                'currency_debit' => (float) $rowfixmetal->amount,
                'edit' => $editbtn('editfixing', $rowfixmetal->id),
            ]);
        }

        // Trading Buy (open position type 1)
        foreach (DB::table('tbl_position')->whereBetween('date', $range)->where('type', 1)->where('party', $id)->get() as $rowposition) {
            $add([
                'date' => $rowposition->date,
                'type' => 'Trading Buy '.$rowposition->quantity.' Ounce(s) @'.number_format((float) $rowposition->metalozrate, $amount_accuracy),
                'id' => $rowposition->id, 'reference' => $rowposition->reference,
                'parts' => $singleParts($rowposition->metal_type_id ?? null),
                'metal_debit' => (float) $rowposition->quantity * $grams_per_ounce_rate_raw,
                'g_metal_debit' => 0,
                'currency_credit' => (float) $rowposition->quantity * (float) $rowposition->metalozrate * 3.674,
            ]);
        }

        // Trading Sell (closed position of a type-1 position)
        $closed1 = DB::table('tbl_closed_position as t1')
            ->join('tbl_position as t2', 't2.id', '=', 't1.positionid')
            ->whereBetween('t1.date', $range)->where('t2.type', 1)->where('t2.party', $id)
            ->select('t1.id', 't1.date', 't1.metalozrate', 't1.reference', 't1.quantity', 't2.metal_type_id')->get();
        foreach ($closed1 as $rowposition) {
            $add([
                'date' => $rowposition->date,
                'type' => 'Trading Sell '.$rowposition->quantity.' Ounce(s) @'.number_format((float) $rowposition->metalozrate, $amount_accuracy),
                'id' => $rowposition->id, 'reference' => $rowposition->reference,
                'parts' => $singleParts($rowposition->metal_type_id ?? null),
                'metal_credit' => (float) $rowposition->quantity * $grams_per_ounce_rate_raw,
                'g_metal_credit' => 0,
                'currency_debit' => (float) $rowposition->quantity * (float) $rowposition->metalozrate * 3.674,
            ]);
        }

        // Trading Sell (open position type 2)
        foreach (DB::table('tbl_position')->whereBetween('date', $range)->where('type', 2)->where('party', $id)->get() as $rowposition) {
            $add([
                'date' => $rowposition->date,
                'type' => 'Trading Sell '.$rowposition->quantity.' Ounce(s) @'.number_format((float) $rowposition->metalozrate, $amount_accuracy),
                'id' => $rowposition->id, 'reference' => $rowposition->reference,
                'parts' => $singleParts($rowposition->metal_type_id ?? null),
                'metal_credit' => (float) $rowposition->quantity * $grams_per_ounce_rate_raw,
                'g_metal_credit' => 0,
                'currency_debit' => (float) $rowposition->quantity * (float) $rowposition->metalozrate * 3.674,
            ]);
        }

        // Trading Buy (closed position of a type-2 position)
        $closed2 = DB::table('tbl_closed_position as t1')
            ->join('tbl_position as t2', 't2.id', '=', 't1.positionid')
            ->whereBetween('t1.date', $range)->where('t2.type', 2)->where('t2.party', $id)
            ->select('t1.id', 't1.date', 't1.metalozrate', 't1.reference', 't1.quantity', 't2.metal_type_id')->get();
        foreach ($closed2 as $rowposition) {
            $add([
                'date' => $rowposition->date,
                'type' => 'Trading Buy '.$rowposition->quantity.' Ounce(s) @'.number_format((float) $rowposition->metalozrate, $amount_accuracy),
                'id' => $rowposition->id, 'reference' => $rowposition->reference,
                'parts' => $singleParts($rowposition->metal_type_id ?? null),
                'metal_debit' => (float) $rowposition->quantity * $grams_per_ounce_rate_raw,
                'g_metal_debit' => 0,
                'currency_credit' => (float) $rowposition->quantity * (float) $rowposition->metalozrate * 3.674,
            ]);
        }

        // Journal (From)
        foreach (DB::table('tbl_journal')->whereBetween('date', $range)->where('from_account', $id)->where('from_party', 1)->get() as $rowjournal) {
            $add([
                'date' => $rowjournal->date, 'time' => $rowjournal->created_at, 'type' => 'Journal (From)', 'id' => $rowjournal->id, 'reference' => $rowjournal->memo,
                'currency_credit' => (float) $rowjournal->amount,
                'edit' => $editbtnjournal($rowjournal->id),
            ]);
        }

        // Journal (To)
        foreach (DB::table('tbl_journal')->whereBetween('date', $range)->where('to_account', $id)->where('to_party', 1)->get() as $rowjournal) {
            $add([
                'date' => $rowjournal->date, 'time' => $rowjournal->created_at, 'type' => 'Journal (To)', 'id' => $rowjournal->id, 'reference' => $rowjournal->memo,
                'currency_debit' => (float) $rowjournal->amount,
                'edit' => $editbtnjournal($rowjournal->id),
            ]);
        }

        // Cheque bought on credit (Credit Party): owed to this party, no bank paid it
        foreach (ChequePayment::partyCredits($id, $range) as $rowcheque) {
            $add([
                'date' => $rowcheque->date, 'time' => $rowcheque->created_at, 'type' => 'Cheque (Credit Party)', 'id' => $rowcheque->id, 'reference' => $rowcheque->memo,
                'currency_credit' => (float) $rowcheque->total,
                'edit' => $editbtn('editexpense', $rowcheque->id),
            ]);
        }

        // Metal Opening: the stock came from this shareholder (its "From")
        foreach (Party::openingCredits($id, $range) as $rowopening) {
            $add([
                // a Fix opening owes money, no grams (App\Support\OpeningPricing)
                'parts' => $lineParts('tbl_opening_details', 'opening_id', $rowopening->id, $rowopening->amount_column),
                'date' => $rowopening->date, 'type' => (int) $rowopening->fix === 1 ? 'Metal Opening (Fix)' : 'Metal Opening', 'id' => $rowopening->id, 'reference' => '',
                'metal_credit' => (float) $rowopening->pweight,
                'g_metal_credit' => (float) $rowopening->gweight,
                'currency_credit' => (float) $rowopening->making,
                'edit' => $editbtn('editopening', $rowopening->id),
            ]);
        }

        // Party / Account Opening: this shareholder is in its "From", on the other side of it
        foreach ($openingsfrom as $opening) {
            $add([
                // a party's opening is in its own opening metal; an account has money only (Gold's)
                'parts' => $singleParts($opening->metal_type ?? null),
                'date' => null, 'type' => $opening->source === 'party' ? 'Party Opening' : 'Account Opening', 'id' => $opening->id, 'reference' => $opening->name,
                'metal_debit' => max(-$opening->metal, 0),
                'g_metal_debit' => max(-$opening->metal, 0),
                'metal_credit' => max($opening->metal, 0),
                'g_metal_credit' => max($opening->metal, 0),
                'currency_debit' => max(-$opening->money, 0),
                'currency_credit' => max($opening->money, 0),
                'edit' => $editbtn($opening->source === 'party' ? 'partyopenings' : 'accountopenings', $opening->id),
            ]);
        }

        return $rows;
    }
}
