<?php

namespace App\Http\Controllers\Pages;

use App\Models\Account;
use App\Models\PartyType;
use App\Support\BalanceCache;
use App\Support\Legacy;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of assetsandliabilities.php — Openings / Assets / Liabilities / Capital / Company Balance report.
 *
 * Deviation: the partners were part of the Party Balance, so capital read as a liability. They are now
 * the Capital table, printed positive (Account::capital()), and the Company Balance total leaves them out.
 */
class AssetsandliabilitiesController extends PageController
{
    public function index(Request $request)
    {
        $amount_accuracy = (int) cfg('amount_accuracy');

        $id = $request->query('id');

        $getfromdate = $request->query('fromdate');
        $gettodate = $request->query('todate');

        $fromdate = todbdate($getfromdate, '1970-01-01');
        $todate = todbdate($gettodate, date('Y-m-d'));

        // every party / account balance of this page in a few grouped queries
        BalanceCache::warmParties($getfromdate);
        BalanceCache::warmAccounts($getfromdate, $gettodate);

        if (Legacy::branch() != 0) {
            $branch = Legacy::branch();
        } else {
            $getbranch = $request->query('branch');
            if ($getbranch === null || $getbranch === '' || (int) $getbranch == 0) {
                $branch = 'branch';
            } else {
                $branch = (int) $getbranch;
            }
        }

        // ---------------- Openings ----------------
        $openingrows = [];

        // Legacy: "select opening_balance, currency from tbl_party" — the column does not exist,
        // so the query failed silently and the total stayed 0. Keep that behaviour.
        $totalpartyopenings = 0;
        try {
            foreach (DB::table('tbl_party')->select('opening_balance', 'currency')->get() as $rowpartyopening) {
                $totalpartyopenings += (float) ($rowpartyopening->opening_balance ?? 0) * (float) fetchcurrencyexchangerate($rowpartyopening->currency);
            }
        } catch (QueryException) {
            $totalpartyopenings = 0;
        }

        $openingrows[] = [
            'type' => 'Parties',
            'id' => '-',
            'name' => '-',
            'balance' => number_format((float) $totalpartyopenings, $amount_accuracy).' <b>'.fetchcurrencyabb(1).'</b>',
            'view' => '<a type="button" class="btn btn-primary" href="'.url('/partyopenings').'"><i class="fas fa-eye"></i></a>',
        ];

        // Legacy: "select opening_balance, currency from tbl_account" — same non-existent column.
        $totalaccountopenings = 0;
        try {
            foreach (DB::table('tbl_account')->select('opening_balance', 'currency')->get() as $rowaccountopening) {
                $totalaccountopenings += (float) ($rowaccountopening->currency_opening_balance ?? 0) * (float) fetchcurrencyexchangerate($rowaccountopening->currency);
            }
        } catch (QueryException) {
            $totalaccountopenings = 0;
        }

        $openingrows[] = [
            'type' => 'Accounts',
            'id' => '-',
            'name' => '-',
            'balance' => number_format((float) $totalaccountopenings, $amount_accuracy).' <b>'.fetchcurrencyabb(1).'</b>',
            'view' => '<a type="button" class="btn btn-primary" href="'.url('/accountopenings').'"><i class="fas fa-eye"></i></a>',
        ];

        // Legacy: "select quantity, price from tbl_opening_details" — tbl_opening_details has no
        // "price" column either, so this also failed silently (total 0).
        $totalinventoryopenings = 0;
        try {
            foreach (DB::table('tbl_opening_details')->select('quantity', 'price')->get() as $rowinventoryopening) {
                $totalinventoryopenings += (float) $rowinventoryopening->quantity * (float) ($rowinventoryopening->price ?? 0);
            }
        } catch (QueryException) {
            $totalinventoryopenings = 0;
        }

        $openingrows[] = [
            'type' => 'Inventory',
            'id' => '-',
            'name' => '-',
            'balance' => number_format((float) $totalinventoryopenings, $amount_accuracy).' <b>'.fetchcurrencyabb(1).'</b>',
            'view' => '<a type="button" class="btn btn-primary" href="'.url('/viewinventoryopenings').'"><i class="fas fa-eye"></i></a>',
        ];

        $totalbalanceopening = 0;
        foreach (DB::table('tbl_account')->where('type', 10)->get() as $rowaccount) {
            $type = 'Opening Balance Equities';

            $balance = -1 * (float) (fetchaccountbal($rowaccount->id, $getfromdate, $gettodate)[1]);

            $totalbalanceopening = $totalbalanceopening + ($balance * (float) number_format((float) fetchcurrencyexchangerate($rowaccount->currency), $amount_accuracy));

            $openingrows[] = [
                'type' => $type,
                'id' => $rowaccount->id,
                'name' => $rowaccount->name.' ('.fetchcurrencyabb($rowaccount->currency).') ',
                'balance' => number_format($balance, $amount_accuracy).' <b>'.fetchcurrencyabb($rowaccount->currency).'</b>',
                'view' => '<a type="button" class="btn btn-primary" href="'.url('/accountstatement?id='.$rowaccount->id).'"><i class="fas fa-eye"></i></a>',
            ];
        }

        $totalopenings = $totalbalanceopening + $totalinventoryopenings + $totalaccountopenings + $totalpartyopenings;

        // ---------------- Assets ----------------
        $assetrows = [];
        $totalassets = 0;
        $totalbalance = 0;
        $type = '';

        foreach (DB::table('tbl_account')->get() as $rowaccount) {
            if ($rowaccount->type == 1) {
                $type = 'Bank';
                $validatecolname = 'bank_account';
            } elseif ($rowaccount->type == 2) {
                continue;
            } elseif ($rowaccount->type == 3) {
                continue;
            } elseif ($rowaccount->type == 4) {
                continue;
            } elseif ($rowaccount->type == 5) {
                $type = 'Liability';
            } elseif ($rowaccount->type == 6) {
                $type = 'Current Asset';
            } elseif ($rowaccount->type == 7) {
                $type = 'Fix/Deposit Asset';
            } elseif ($rowaccount->type == 8) {
                $type = 'Long Term Liability';
            } elseif ($rowaccount->type == 9) {
                $type = 'Loan';
            } elseif ($rowaccount->type == 10 || $rowaccount->type == Account::SHAREHOLDERS) {
                continue; // a Shareholders account is partners the Capital table already has
            }

            $balance = (float) fetchaccountbal($rowaccount->id, $getfromdate, $gettodate)[1];

            $totalbalance = $totalbalance + ($balance * (float) number_format((float) fetchcurrencyexchangerate($rowaccount->currency), $amount_accuracy));

            $assetrows[] = [
                'type' => $type,
                'id' => $rowaccount->id,
                'name' => $rowaccount->name.' ('.fetchcurrencyabb($rowaccount->currency).') ',
                'balance' => number_format($balance, $amount_accuracy).' <b>'.fetchcurrencyabb($rowaccount->currency).'</b>',
                'view' => '<a type="button" class="btn btn-primary" href="'.url('/accountstatement?id='.$rowaccount->id).'"><i class="fas fa-eye"></i></a>',
            ];
        }

        $totalassets += $totalbalance;

        // ---------------- Liabilities ----------------
        $liabilityrows = [];
        $totalliabilities = 0;

        $totalcurrencybalance = 0;

        foreach (DB::table('tbl_party')->whereNotIn('type', PartyType::partnerIds())->get() as $rowparty) {
            // Legacy called fetchpartbal($pdo,$id,$_GET['fromdate'],$_GET['todate']) but the helper only
            // accepts ($pdo,$id,$todate): the "fromdate" value was used as the to-date.
            $currencybalance = (float) fetchpartbal($rowparty->id, $getfromdate)[2];

            if ((int) $request->query('showzero', 0) == 1) {
                continue;
            }

            $totalcurrencybalance = $totalcurrencybalance + ($currencybalance * (float) number_format((float) fetchcurrencyexchangerate($rowparty->currency), $amount_accuracy));
        }

        $liabilityrows[] = [
            'type' => 'Party Balance',
            'id' => '-',
            'name' => 'Party Balance (AED)',
            'balance' => number_format((float) $totalcurrencybalance, $amount_accuracy).' <b>'.fetchcurrencyabb(1).'</b>',
            'view' => '<a type="button" class="btn btn-primary" href="'.url('/partybalances').'"><i class="fas fa-eye"></i></a>',
        ];

        $totalliabilities += $totalcurrencybalance;

        $totalbalance = 0;

        foreach (DB::table('tbl_account')->get() as $rowaccount) {
            if ($rowaccount->type == 1) {
                continue;
            } elseif ($rowaccount->type == 2) {
                $type = 'Expense';
                $validatecolname = 'expense_account';
            } elseif ($rowaccount->type == 3) {
                $type = 'Sales Income';
            } elseif ($rowaccount->type == 4) {
                $type = 'Other Income';
            } elseif ($rowaccount->type == 5) {
                continue;
            } elseif ($rowaccount->type == 6) {
                continue;
            } elseif ($rowaccount->type == 7) {
                continue;
            } elseif ($rowaccount->type == 8) {
                continue;
            } elseif ($rowaccount->type == 9) {
                continue;
            } elseif ($rowaccount->type == 10 || $rowaccount->type == Account::SHAREHOLDERS) {
                continue; // a Shareholders account is partners the Capital table already has
            }

            $balance = (float) fetchaccountbal($rowaccount->id, $getfromdate, $gettodate)[1];

            $totalbalance = $totalbalance + ($balance * (float) number_format((float) fetchcurrencyexchangerate($rowaccount->currency), $amount_accuracy));
        }

        //$totalliabilities -= $totalbalance;

        $vatbalance = 0;

        $range = [$fromdate, $todate];
        $bsql = branch_sql('branch', $branch);

        $rowsalesvatunfix = DB::selectOne('select sum( (totalmaking-subtotalmaking) * exchangerate) as stotal from tbl_invoice where (date between ? and ?) AND invoicetype=1 AND  '.$bsql, $range);
        $rowsalesvatfix = DB::selectOne('select sum( (total-subtotal) * exchangerate) as stotal from tbl_invoice where (date between ? and ?) AND invoicetype=2 AND  '.$bsql, $range);

        $vatbalance = $vatbalance + ((float) $rowsalesvatfix->stotal + (float) $rowsalesvatunfix->stotal);

        $rowsalesreturnvatunfix = DB::selectOne('select sum( (totalmaking-subtotalmaking) * exchangerate) as stotal from tbl_sales_return where (date between ? and ?) AND salesreturntype=1 AND  '.$bsql, $range);
        $rowsalesreturnvatfix = DB::selectOne('select sum( (total-subtotal) * exchangerate) as stotal from tbl_sales_return where (date between ? and ?) AND salesreturntype=2 AND  '.$bsql, $range);

        $vatbalance = $vatbalance - ((float) $rowsalesreturnvatfix->stotal + (float) $rowsalesreturnvatunfix->stotal);

        $rowpurchasevatunfix = DB::selectOne('select sum( (totalmaking-subtotalmaking) * exchangerate) as stotal from tbl_bill where (date between ? and ?)   AND billtax=1 AND billtype=1 AND  '.$bsql, $range);
        $rowpurchasevatfix = DB::selectOne('select sum( (total-subtotal) * exchangerate) as stotal from tbl_bill where (date between ? and ?) AND billtype=2  AND billtax=1 AND  '.$bsql, $range);

        $vatbalance = $vatbalance - ((float) $rowpurchasevatfix->stotal + (float) $rowpurchasevatunfix->stotal);

        $rowpurchasereturnvatunfix = DB::selectOne('select sum( (totalmaking-subtotalmaking) * exchangerate) as stotal from tbl_purchase_return where (date between ? and ?) AND purchasereturntype=1 AND  '.$bsql, $range);
        $rowpurchasereturnvatfix = DB::selectOne('select sum( (total-subtotal) * exchangerate) as stotal from tbl_purchase_return where (date between ? and ?) AND purchasereturntype=2 AND  '.$bsql, $range);

        $vatbalance = $vatbalance + ((float) $rowpurchasereturnvatfix->stotal + (float) $rowpurchasereturnvatunfix->stotal);

        $rowexpensevat = DB::selectOne('select sum((total-subtotal) * exchangerate) as stotal from tbl_expense_main where (date between ? and ?) AND   '.$bsql, $range);

        $vatbalance = $vatbalance - (float) $rowexpensevat->stotal;

        $rowvatpaid = DB::selectOne('select sum(amount) as stotal from tbl_transaction_currency where (date between ? and ?) AND type=1 AND party=0 AND currency=1 AND  '.$bsql, $range);

        $vatbalance = $vatbalance - (float) $rowvatpaid->stotal;

        $rowvatrecieved = DB::selectOne('select sum(amount) as stotal from tbl_transaction_currency where (date between ? and ?) AND type=2 AND party=0 AND currency=1 AND  '.$bsql, $range);

        $vatbalance = $vatbalance + (float) $rowvatrecieved->stotal;

        $liabilityrows[] = [
            'type' => 'Federal Tax Authority',
            'id' => '-',
            'name' => 'VAT Balance (AED)',
            'balance' => number_format((float) $vatbalance, $amount_accuracy).' <b>'.fetchcurrencyabb(1).'</b>',
            'view' => '<a type="button" class="btn btn-primary" href="'.url('/vatreport').'"><i class="fas fa-eye"></i></a>',
        ];

        $totalliabilities += $vatbalance;

        // ---------------- Capital ----------------
        $capitalrows = [];
        $totalcapital = 0;

        foreach (DB::table('tbl_party')->whereIn('type', PartyType::partnerIds())->get() as $rowparty) {
            // the same date as the Party Balance above
            $balance = Account::capital((float) fetchpartbal($rowparty->id, $getfromdate)[2]);

            $totalcapital = $totalcapital + ($balance * (float) number_format((float) fetchcurrencyexchangerate($rowparty->currency), $amount_accuracy));

            $capitalrows[] = [
                'type' => 'Capital',
                'id' => $rowparty->id,
                'name' => fetchbranchname($rowparty->branch).' : '.$rowparty->party_name.' ('.fetchcurrencyabb($rowparty->currency).') ',
                'balance' => number_format($balance, $amount_accuracy).' <b>'.fetchcurrencyabb($rowparty->currency).'</b>',
                'view' => '<a type="button" class="btn btn-primary" href="'.url('/partystatement?id='.$rowparty->id).'"><i class="fas fa-eye"></i></a>',
            ];
        }

        // ---------------- Company Balance ----------------
        $totalbalance = 0;

        foreach (DB::table('tbl_account')->where('type', 2)->get() as $rowaccount) {
            if ($rowaccount->type == 2) {
                $type = 'Expense';
                $validatecolname = 'expense_account';
            }

            $balance = (float) fetchaccountbal($rowaccount->id, $getfromdate, $gettodate)[1];

            $totalbalance = $totalbalance + ($balance * (float) number_format((float) fetchcurrencyexchangerate($rowaccount->currency), $amount_accuracy));
        }

        $totalexpenses = $totalbalance;

        return view('pages.assetsandliabilities', compact(
            'amount_accuracy', 'getfromdate', 'gettodate', 'branch',
            'openingrows', 'totalopenings',
            'assetrows', 'totalassets',
            'liabilityrows', 'totalliabilities',
            'capitalrows', 'totalcapital',
            'totalexpenses'
        ));
    }
}
