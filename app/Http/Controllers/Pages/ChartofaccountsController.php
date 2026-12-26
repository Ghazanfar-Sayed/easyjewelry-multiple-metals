<?php

namespace App\Http\Controllers\Pages;

use App\Models\Account;
use App\Models\PartyType;
use App\Services\TrialBalanceService;
use App\Services\VatLedger;
use App\Support\AccountCodes;
use App\Support\AccountTree;
use App\Support\BalanceCache;
use App\Support\PostDatedCheque;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of chartofaccounts.php — Chart of Accounts with per-type subtotals, VAT balance and grand total. */
class ChartofaccountsController extends PageController
{
    // Performance caching arrays (port of the legacy local cache maps)
    private array $ex_rate_cache = [];

    private array $curr_abb_cache = [];

    private array $sub_acc_cache = [];

    private array $party_bal_cache = [];

    private array $account_bal_cache = [];

    private function getCachedExchangeRate($currency_id): float
    {
        if (! isset($this->ex_rate_cache[$currency_id])) {
            $this->ex_rate_cache[$currency_id] = floatval(fetchcurrencyexchangerate($currency_id));
        }

        return $this->ex_rate_cache[$currency_id];
    }

    private function getCachedCurrencyAbb($currency_id): ?string
    {
        if (! isset($this->curr_abb_cache[$currency_id])) {
            $this->curr_abb_cache[$currency_id] = fetchcurrencyabb($currency_id);
        }

        return $this->curr_abb_cache[$currency_id];
    }

    private function getCachedSubAccountName($parent_id): ?string
    {
        if (! isset($this->sub_acc_cache[$parent_id])) {
            $this->sub_acc_cache[$parent_id] = fetchsubaccountname($parent_id);
        }

        return $this->sub_acc_cache[$parent_id];
    }

    /** sum() over a date range; a query on a non-existent column failed silently in the legacy app (0). */
    private function sumOrZero(string $sql, array $bindings): float
    {
        try {
            $row = DB::selectOne($sql, $bindings);

            return (float) ($row->stotal ?? 0);
        } catch (QueryException) {
            return 0.0;
        }
    }

    public function index(Request $request)
    {
        $amount_accuracy = (int) cfg('amount_accuracy');

        $id = $request->query('id', '');

        // Check if showzero parameter is active (1 = showing zero accounts only, default = hiding zero balances)
        $show_zero = $request->query('showzero') !== null && $request->query('showzero') == 1 ? true : false;

        $getfromdate = $request->query('fromdate');
        $gettodate = $request->query('todate');

        $fromdate = todbdate($getfromdate, '1970-01-01');
        $todate = todbdate($gettodate, date('Y-m-d'));

        // one section of the report, or all of them when the type is empty or unknown
        $account_types = Account::chartTypeOptions();
        $account_type = is_string($request->query('accounttype')) ? $request->query('accounttype') : '';
        $filtered = array_key_exists($account_type, $account_types);
        $show_party = ! $filtered || $account_type === Account::CHART_PARTY;
        $show_vat = ! $filtered || $account_type === Account::CHART_VAT;
        $chart_types = $filtered ? Account::chartTypes($account_type) : null;
        $show_accounts = $chart_types !== [];

        // every party / account balance of this page in a few grouped queries
        // no From date: the whole balance up to the To date, openings included (the legacy page read
        // from 1970-01-01, so accounts lost their openings and parties stopped at theirs)
        $accountfrom = todbdate($getfromdate);
        $partydate = $accountfrom ?? $todate;

        if ($show_party) {
            BalanceCache::warmParties($partydate);
        }
        if ($show_accounts) {
            BalanceCache::warmAccounts($accountfrom, $todate);
        }

        // Build query params to preserve date filters on toggle
        $queryParams = [];
        if ($getfromdate !== null && $getfromdate !== '') {
            $queryParams['fromdate'] = $getfromdate;
        }
        if ($gettodate !== null && $gettodate !== '') {
            $queryParams['todate'] = $gettodate;
        }
        if ($filtered) {
            $queryParams['accounttype'] = $account_type;
        }

        if ($show_zero) {
            $queryParams['showzero'] = 0;
        } else {
            $queryParams['showzero'] = 1;
        }
        $targetUrl = url('/chartofaccounts').'?'.http_build_query($queryParams);

        $rows = [];
        $grandtotal = 0;
        $totalcurrencybalance = 0;

        // the partner parties are the Shareholders account below
        foreach ($show_party ? DB::table('tbl_party')->whereNotIn('type', PartyType::partnerIds())->get() : [] as $rowparty) {
            if (! isset($this->party_bal_cache[$rowparty->id])) {
                // Legacy called fetchpartbal($pdo,$id,$fromdate,$todate); the helper only takes a to-date,
                // so the from-date acted as the to-date.
                $this->party_bal_cache[$rowparty->id] = (float) fetchpartbal($rowparty->id, $partydate)[2];
            }
            $currencybalance = $this->party_bal_cache[$rowparty->id];

            if ($show_zero && floatval($currencybalance) != 0) {
                continue;
            }
            if (! $show_zero && floatval($currencybalance) == 0) {
                continue;
            }

            $totalcurrencybalance += ($currencybalance * $this->getCachedExchangeRate($rowparty->currency));
        }

        // Party Balance Section Output
        $show_party_section = $show_zero ? (floatval($totalcurrencybalance) == 0) : (floatval($totalcurrencybalance) != 0);
        if ($show_party && $show_party_section) {
            $grandtotal += $totalcurrencybalance;
            $party_red = ($totalcurrencybalance < 0) ? 'text-red' : '';
            $base_curr_abb = $this->getCachedCurrencyAbb(1);
            $rows[] = '<tr>
                    <td><b>Party Balance</b></td>
                    <td>-</td>
                    <td><b>-</b></td>
                    <td>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;Party Balance (AED)</td>
                    <td>-</td>
                    <td class="'.$party_red.'">'.number_format($totalcurrencybalance, $amount_accuracy).' <b>'.$base_curr_abb.'</b></td>
                    <td align="center"><a type="button" class="btn btn-primary btn-sm" href="'.url('/partybalances').'"><i class="fas fa-eye"></i></a></td>
                  </tr>';
            $rows[] = '<tr class="subtotal-row">
                    <td><b>Party Balance</b></td>
                    <td>-</td>
                    <td>-</td>
                    <td><i class="fas fa-calculator mr-2"></i>Total Party Balance</td>
                    <td>-</td>
                    <td class="subtotal-balance '.$party_red.'">'.number_format($totalcurrencybalance, $amount_accuracy).' '.$base_curr_abb.'</td>
                    <td></td>
                  </tr>';
        }

        $currenttype = null;
        $type_total = 0;
        $type = null;

        $accounts = collect($show_accounts ? fetchaccountsbylastmovement($accountfrom, $todate, $chart_types) : [])
            ->reject(fn ($rowaccount) => (int) $rowaccount->type == 10);

        // the ledger balance; capital prints as capital
        $balance_of = function (object $rowaccount) use ($accountfrom, $todate): float {
            $iscapital = (int) $rowaccount->type === Account::SHAREHOLDERS;
            if (! isset($this->account_bal_cache[$rowaccount->id])) {
                $this->account_bal_cache[$rowaccount->id] = (float) fetchaccountbal($rowaccount->id, $iscapital ? null : $accountfrom, $todate)[1];
            }

            // capital and Premium & Discount credit-positive
            return Account::shownBalance($rowaccount, $this->account_bal_cache[$rowaccount->id]);
        };

        // QuickBooks: each sub-account under its parent, then "Total <parent>" (App\Support\AccountTree)
        $entries = AccountTree::rows(
            $accounts,
            fn (object $rowaccount) => $show_zero ? $balance_of($rowaccount) == 0 : $balance_of($rowaccount) != 0,
            fn (object $rowaccount) => $balance_of($rowaccount) * $this->getCachedExchangeRate($rowaccount->currency),
            ! $show_zero,
        );

        foreach ($entries as $entry) {
            $rowaccount = $entry['account'];
            $pad = AccountTree::indent($entry['depth']);

            if ($entry['kind'] === 'total') {
                $parent_red = ($entry['total'] < 0) ? 'text-red' : '';
                $rows[] = '<tr class="subtotal-row">
                      <td><b>'.$type.'</b></td>
                      <td>-</td>
                      <td>-</td>
                      <td><span style="'.$pad.'"><b>Total '.e(Account::fullName($rowaccount->id)).'</b></span></td>
                      <td>-</td>
                      <td class="subtotal-balance '.$parent_red.'">'.number_format($entry['total'], $amount_accuracy).' '.$this->getCachedCurrencyAbb(1).'</td>
                      <td></td>
                    </tr>';

                continue;
            }

            if ($rowaccount->type == 1) {
                $type = 'Bank';
            } elseif ($rowaccount->type == Account::CASH) {
                $type = 'Cash';
            } elseif ($rowaccount->type == 2) {
                $type = 'Expense';
            } elseif ($rowaccount->type == 3) {
                $type = 'Sales Income';
            } elseif ($rowaccount->type == 4) {
                $type = 'Other Income';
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
            } elseif ($rowaccount->type == 10) {
                continue;
            } elseif ((int) $rowaccount->type === Account::SHAREHOLDERS) {
                $type = accounttypename($rowaccount->type);
            }

            $balance = $balance_of($rowaccount);

            // the grand total of what the company has and owes leaves capital out
            $iscapital = (int) $rowaccount->type === Account::SHAREHOLDERS;

            $converted_balance = $balance * $this->getCachedExchangeRate($rowaccount->currency);

            // Output section total when account type changes
            if ($currenttype !== null && $currenttype !== $type && ($show_zero || $type_total != 0)) {
                $subtotal_red = ($type_total < 0) ? 'text-red' : '';
                $base_curr_abb = $this->getCachedCurrencyAbb(1);
                $rows[] = '<tr class="subtotal-row">
                      <td><b>'.$currenttype.'</b></td>
                      <td>-</td>
                      <td>-</td>
                      <td><i class="fas fa-calculator mr-2"></i>Total '.$currenttype.'</td>
                      <td>-</td>
                      <td class="subtotal-balance '.$subtotal_red.'">'.number_format($type_total, $amount_accuracy).' '.$base_curr_abb.'</td>
                      <td></td>
                    </tr>';
                $type_total = 0;
            }

            $currenttype = $type;
            $type_total += $converted_balance;
            if (! $iscapital) {
                // the grand total adds the ledger's sign (Premium & Discount prints sell − buy, the total does not)
                $grandtotal += Account::isPremiumDiscount($rowaccount) ? Account::capital($converted_balance) : $converted_balance;
            }

            $balance_red = ($balance < 0) ? 'text-red' : '';
            $acc_curr_abb = $this->getCachedCurrencyAbb($rowaccount->currency);

            $html = '<tr>
                    <td><b>'.$type.'</b></td>';

            // FTA plan R1.4: QuickBooks "1010 · Cash" (a Shareholders account: the system number)
            $code = (int) $rowaccount->type === Account::SHAREHOLDERS ? AccountCodes::system('shareholders') : ($rowaccount->code ?? null);
            $codeprefix = AccountCodes::normalize($code) !== null ? '<b>'.e($code).'</b> &middot; ' : '';

            if ($rowaccount->type == $rowaccount->parentcategory) {
                $html .= '<td>-</td>';
                $html .= '<td><b>'.$rowaccount->id.'</b></td>';
                // the Shareholders accounts share one name, one per branch
                $html .= '<td><span style="'.$pad.'">&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;'.$codeprefix.((int) $rowaccount->type === Account::SHAREHOLDERS ? fetchbranchname($rowaccount->branch).' : ' : '').$rowaccount->name.' ('.$acc_curr_abb.') </span></td>';
            } else {
                $parent_name = $this->getCachedSubAccountName($rowaccount->parentcategory);
                $html .= '<td><b>'.$parent_name.'</b></td>';
                $html .= '<td><b>'.$rowaccount->id.'</b></td>';
                $html .= '<td><span style="'.$pad.'">&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;'.$codeprefix.$rowaccount->name.' ('.$acc_curr_abb.') </span></td>';
            }

            $html .= '<td>'.($rowaccount->lastmovement ?: '-').'</td>';
            $html .= '<td class="'.$balance_red.'">'.number_format($balance, $amount_accuracy).' <b>'.$acc_curr_abb.'</b></td>
                    <td align="center"><a type="button" class="btn btn-primary btn-sm" href="'.url('/accountstatement?id='.$rowaccount->id).'"><i class="fas fa-eye"></i></a></td>
                  </tr>';

            $rows[] = $html;
        }

        // Output final account section total
        if ($currenttype !== null) {
            $subtotal_red = ($type_total < 0) ? 'text-red' : '';
            $base_curr_abb = $this->getCachedCurrencyAbb(1);
            $rows[] = '<tr class="subtotal-row">
                    <td><b>'.$currenttype.'</b></td>
                    <td>-</td>
                    <td>-</td>
                    <td><i class="fas fa-calculator mr-2"></i>Total '.$currenttype.'</td>
                    <td>-</td>
                    <td class="subtotal-balance '.$subtotal_red.'">'.number_format($type_total, $amount_accuracy).' '.$base_curr_abb.'</td>
                    <td></td>
                  </tr>';
        }

        $vatbalance = 0;

        // FTA plan F11: the VAT Report's balance (App\Services\VatLedger), negative while VAT is due
        // (the chart's liability sign). Four of the legacy queries read "exchange_rate", a column these
        // tables do not have, so only expenses and VAT payments ever counted.
        if ($show_vat) {
            $vatbalance = -1 * app(VatLedger::class)->balance($fromdate, $todate);
        }

        // Federal Tax Authority Section Output
        $show_vat_section = $show_zero ? (floatval($vatbalance) == 0) : (floatval($vatbalance) != 0);
        if ($show_vat && $show_vat_section) {
            $grandtotal += $vatbalance;
            $vat_red = ($vatbalance < 0) ? 'text-red' : '';
            $base_curr_abb = $this->getCachedCurrencyAbb(1);
            $rows[] = '<tr>
                    <td><b>Federal Tax Authority</b></td>
                    <td>-</td>
                    <td><b>-</b></td>
                    <td>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<b>'.e((string) AccountCodes::system('vat')).'</b> &middot; '.e(TrialBalanceService::SYSTEM['vat'][0]).'</td>
                    <td>-</td>
                    <td class="'.$vat_red.'">'.number_format($vatbalance, $amount_accuracy).' <b>'.$base_curr_abb.'</b></td>
                    <td align="center"><a type="button" class="btn btn-primary btn-sm" href="'.url('/vatreport').'"><i class="fas fa-eye"></i></a></td>
                  </tr>';
            $rows[] = '<tr class="subtotal-row">
                    <td><b>Federal Tax Authority</b></td>
                    <td>-</td>
                    <td>-</td>
                    <td><i class="fas fa-calculator mr-2"></i>Total '.e(TrialBalanceService::SYSTEM['vat'][0]).'</td>
                    <td>-</td>
                    <td class="subtotal-balance '.$vat_red.'">'.number_format($vatbalance, $amount_accuracy).' '.$base_curr_abb.'</td>
                    <td></td>
                  </tr>';
        }

        // post dated cheques issued: owed until the bank pays them on their cheque date (App\Support\PostDatedCheque)
        $postdated = $filtered ? 0.0 : -1 * PostDatedCheque::balance($fromdate, $todate);
        if (round($postdated, $amount_accuracy) != 0) {
            $grandtotal += $postdated;
            $rows[] = '<tr>
                    <td><b>'.e(PostDatedCheque::label(false)).'</b></td>
                    <td>-</td>
                    <td><b>-</b></td>
                    <td>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;'.e(PostDatedCheque::label()).'</td>
                    <td>-</td>
                    <td class="'.($postdated < 0 ? 'text-red' : '').'">'.number_format($postdated, $amount_accuracy).' <b>'.$this->getCachedCurrencyAbb(1).'</b></td>
                    <td align="center"><a type="button" class="btn btn-primary btn-sm" href="'.url('/postdatedtransactions').'"><i class="fas fa-eye"></i></a></td>
                  </tr>';
        }

        // Grand Total Output: one section has its own total, this one would not be the grand total of the business
        if (! $filtered) {
            $grandtotal_red = ($grandtotal < 0) ? 'text-red' : '';
            $base_curr_abb = $this->getCachedCurrencyAbb(1);
            $rows[] = '<tr class="grandtotal-row">
                  <td><b>Grand Total</b></td>
                  <td>-</td>
                  <td>-</td>
                  <td><i class="fas fa-coins mr-2"></i>GRAND TOTAL (without capital)</td>
                  <td>-</td>
                  <td class="grandtotal-balance '.$grandtotal_red.'">'.number_format($grandtotal, $amount_accuracy).' '.$base_curr_abb.'</td>
                  <td></td>
                </tr>';
        }

        $showzeroVal = $request->query('showzero') !== null ? $request->query('showzero') : '';

        return view('pages.chartofaccounts', compact(
            'amount_accuracy', 'getfromdate', 'gettodate', 'show_zero', 'targetUrl', 'rows', 'showzeroVal',
            'account_types', 'account_type'
        ));
    }
}
