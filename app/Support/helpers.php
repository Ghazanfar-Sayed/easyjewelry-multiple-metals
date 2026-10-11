<?php

/**
 * Global helper functions: a faithful port of the legacy includes/features.php.
 *
 * Every function keeps its original name and argument order, except that the
 * leading `$pdo` argument has been dropped (Laravel's DB facade is used).
 * Example: fetchusername($pdo, $id)  ->  fetchusername($id)
 */

use App\Models\PartyType;
use App\Services\AccountOpeningAuditService;
use App\Services\BankTransferAuditService;
use App\Services\BillAuditService;
use App\Services\ChequeAuditService;
use App\Services\ExchangeMetalAuditService;
use App\Services\FixMetalAuditService;
use App\Services\InvoiceAuditService;
use App\Services\ItemAuditService;
use App\Services\JournalAuditService;
use App\Services\OpeningAuditService;
use App\Services\PartyOpeningAuditService;
use App\Services\PurchaseReturnAuditService;
use App\Services\SalesReturnAuditService;
use App\Services\ShopifyService;
use App\Services\TransactionCurrencyAuditService;
use App\Services\TransactionMetalAuditService;
use App\Services\SiteConfig;
use App\Support\Legacy;
use App\Support\PrintLocale;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

if (! function_exists('cfg')) {
    /** Read a value from tbl_config (or a derived legacy constant) by its old global name. */
    function cfg(string $key, mixed $default = null): mixed
    {
        return app(SiteConfig::class)->get($key, $default);
    }
}

if (! function_exists('legacy_vars')) {
    /** All variables the legacy header/config exposed — extract() them in a controller. */
    function legacy_vars(): array
    {
        return Legacy::vars();
    }
}

if (! function_exists('sessionbranch')) {
    /** "branch" when the user sees every branch, otherwise the branch id. */
    function sessionbranch(): int|string
    {
        return Legacy::sessionBranch();
    }
}

if (! function_exists('branch_scope')) {
    /** Apply a legacy branch/role sentinel to a query builder (see Legacy::scope). */
    function branch_scope($query, string $column, int|string|null $value)
    {
        return Legacy::scope($query, $column, $value);
    }
}

if (! function_exists('branch_sql')) {
    /** Raw "column = value" SQL honouring the legacy sentinel convention. */
    function branch_sql(string $column, int|string|null $value): string
    {
        return Legacy::sql($column, $value);
    }
}

if (! function_exists('todbdate')) {
    /** Legacy date normalisation: date("Y-m-d", strtotime(str_replace('/', '-', $d))). */
    function todbdate(?string $date, ?string $default = null): ?string
    {
        if ($date === null || trim($date) === '') {
            return $default;
        }
        $ts = strtotime(str_replace('/', '-', $date));

        return $ts === false ? $default : date('Y-m-d', $ts);
    }
}

if (! function_exists('swal_redirect')) {
    /** Redirect back and show a SweetAlert popup (legacy echoed a <script> with swal()). */
    function swal_redirect(string $title, string $text, string $icon = 'error', ?string $to = null)
    {
        $response = $to ? redirect($to) : back();

        return $response->with('swal', ['title' => $title, 'text' => $text, 'icon' => $icon]);
    }
}

if (! function_exists('fetchdp')) {
    function fetchdp(int|string|null $userid, int $type = 0): string
    {
        $user = DB::table('tbl_user')->where('userid', (int) $userid)->first();
        if ($user && file_exists(public_path('assets/userdp/'.$user->dppicid.'.jpeg'))) {
            return asset('assets/userdp/'.$user->dppicid.'.jpeg');
        }

        return asset('assets/userdp/User.jpeg');
    }
}

if (! function_exists('fetchsubaccountname')) {
    function fetchsubaccountname(int|string|null $subaccountid): ?string
    {
        return DB::table('tbl_subaccount')->where('id', (int) $subaccountid)->value('name');
    }
}

if (! function_exists('fetchitemcategoryname')) {
    /** Item category name, null for none (category_id NULL or 0). */
    function fetchitemcategoryname(int|string|null $categoryid): ?string
    {
        return (int) $categoryid > 0 ? DB::table('tbl_item_category')->where('id', (int) $categoryid)->value('name') : null;
    }
}

if (! function_exists('fetchpartytypename')) {
    /** Party type name (tbl_party_type), "Type <id>" for a code without a row. */
    function fetchpartytypename(int|string|null $typeid): string
    {
        return PartyType::name($typeid);
    }
}

if (! function_exists('fetchselectoption')) {
    function fetchselectoption(string $table, string $value, string $desc): string
    {
        $output = '';
        foreach (DB::table($table)->get() as $row) {
            $output .= '<option value="'.$row->$value.'">'.$row->$desc.'</option>';
        }

        return $output;
    }
}

if (! function_exists('fetchselectparty')) {
    function fetchselectparty(int|string|null $branch, int $addbranchname = 0, int|string|null $currency = 0, int $partytext = 0, int $partybal = 0): string
    {
        $amount_accuracy = cfg('amount_accuracy');
        $allBranches = ($branch === 0 || $branch === '0' || $branch === null || $branch === '' || ! is_numeric($branch));

        $query = DB::table('tbl_party');
        Legacy::scope($query, 'branch', $branch);
        Legacy::scope($query, 'currency', $currency);

        $output = '';
        foreach ($query->get() as $row) {
            $output .= '<option value="';
            if ($partytext == 1) {
                $output .= 'P-';
            }
            $output .= $row->id.'">';
            if ($partytext == 1) {
                $output .= 'Party > ';
            }
            $output .= $row->party_name.' '.$row->contact_number;

            if ($partybal == 1) {
                $output .= ' ('.number_format((float) fetchpartbal($row->id)[2], $amount_accuracy).' '.fetchcurrencyabb($row->currency).')';
            } else {
                $output .= ' ('.fetchcurrencyabb($row->currency).')';
            }

            if ($addbranchname == 1 && $allBranches) {
                $output .= ' ('.fetchbranchname($row->branch).')';
            }

            $output .= '</option>';
        }

        return $output;
    }
}

if (! function_exists('accounttypename')) {
    function accounttypename(int|string|null $type): string
    {
        return match ((int) $type) {
            1 => 'Bank',
            2 => 'Expense',
            3 => 'Sales Income',
            4 => 'Other Income',
            5 => 'Liability',
            6 => 'Current Asset',
            7 => 'Fix/Deposit Asset',
            8 => 'Long Term Liability',
            9 => 'Loan',
            10 => 'Opening Balance Equities',
            default => '',
        };
    }
}

if (! function_exists('fetchselectaccount')) {
    function fetchselectaccount(int|string|null $branch, int $type, int $addbranchname = 0, int|string|null $currency = 0): string
    {
        $allBranches = ($branch === 0 || $branch === '0' || $branch === null || $branch === '' || ! is_numeric($branch));

        $query = DB::table('tbl_account');
        if ($type == 1) {
            $query->whereNotIn('type', [2, 3, 4]);
        } else {
            $query->whereIn('type', [2, 3, 4]);
        }
        Legacy::scope($query, 'currency', $currency);
        Legacy::scope($query, 'branch', $branch);

        $output = '';
        foreach ($query->get() as $row) {
            $typeacc = accounttypename($row->type);
            $abb = fetchcurrencyabb($row->currency);
            $bal = number_format((float) fetchaccountbal($row->id)[1], 2);
            $path = ($row->type == $row->parentcategory)
                ? $typeacc.' > '.$row->name
                : $typeacc.' > '.fetchsubaccountname($row->parentcategory).' > '.$row->name;

            if ($addbranchname == 1 && $allBranches) {
                $output .= '<option value="'.$row->id.'" >'.$path.' ('.$bal.' '.$abb.') ('.fetchbranchname($row->branch).')</option>';
            } elseif ($addbranchname == 0) {
                $output .= '<option value="'.$row->id.'" >'.$path.' ('.$bal.' '.$abb.') </option>';
            }
        }

        return $output;
    }
}

if (! function_exists('fetchselectuser')) {
    function fetchselectuser(int|string|null $branch): string
    {
        $query = DB::table('tbl_user')->where('deleted', 0);
        Legacy::scope($query, 'branch', $branch);

        $output = '';
        foreach ($query->get() as $row) {
            $output .= '<option value="'.$row->userid.'">'.$row->username.'</option>';
        }

        return $output;
    }
}

if (! function_exists('fetchitemcode')) {
    function fetchitemcode(int|string|null $itemid): ?string
    {
        static $cache = [];
        $itemid = (int) $itemid;
        if (! array_key_exists($itemid, $cache)) {
            $cache[$itemid] = DB::table('tbl_item')->where('id', $itemid)->value('item_code');
        }

        return $cache[$itemid];
    }
}

if (! function_exists('fetchusername')) {
    function fetchusername(int|string|null $userid): ?string
    {
        return DB::table('tbl_user')->where('userid', (int) $userid)->value('username');
    }
}

if (! function_exists('fetchpartyname')) {
    function fetchpartyname(int|string|null $partyid): string
    {
        $row = DB::table('tbl_party')->where('id', (int) $partyid)->first();

        return $row ? $row->party_name.' '.$row->contact_number : ' ';
    }
}

if (! function_exists('fetchpartycurrency')) {
    function fetchpartycurrency(int|string|null $partyid): ?int
    {
        $v = DB::table('tbl_party')->where('id', (int) $partyid)->value('currency');

        return $v === null ? null : (int) $v;
    }
}

if (! function_exists('fetchschemename')) {
    function fetchschemename(int|string|null $schemeid): ?string
    {
        return DB::table('tbl_scheme')->where('id', (int) $schemeid)->value('name');
    }
}

if (! function_exists('fetchcurrencyabb')) {
    function fetchcurrencyabb(int|string|null $currencyid): ?string
    {
        return DB::table('tbl_currency')->where('id', (int) $currencyid)->value('currency_abbreviation');
    }
}

if (! function_exists('fetchcurrencyexchangerate')) {
    function fetchcurrencyexchangerate(int|string|null $currencyid): ?float
    {
        $v = DB::table('tbl_currency')->where('id', (int) $currencyid)->value('exchange_rate');

        return $v === null ? null : (float) $v;
    }
}

if (! function_exists('fetchbranchname')) {
    function fetchbranchname(int|string|null $branchid): ?string
    {
        return DB::table('tbl_branch')->where('id', (int) $branchid)->value('name');
    }
}

if (! function_exists('fetchaccountname')) {
    function fetchaccountname(int|string|null $accountid): ?string
    {
        return DB::table('tbl_account')->where('id', (int) $accountid)->value('name');
    }
}

if (! function_exists('fetchrolename')) {
    function fetchrolename(int|string|null $roleid): ?string
    {
        return DB::table('tbl_role')->where('id', (int) $roleid)->value('name');
    }
}

if (! function_exists('fetchlocationcode')) {
    function fetchlocationcode(int|string|null $locationid): ?string
    {
        return DB::table('tbl_location')->where('id', (int) $locationid)->value('code');
    }
}

if (! function_exists('fetchschemeparticipant')) {
    function fetchschemeparticipant(int|string|null $schemeid): int
    {
        return (int) DB::table('tbl_scheme_details')->where('scheme_id', (int) $schemeid)->distinct()->count('id');
    }
}

if (! function_exists('fetchschemecountid')) {
    function fetchschemecountid(int|string|null $schemedetailsid): ?int
    {
        $v = DB::table('tbl_scheme_details')->where('id', (int) $schemedetailsid)->value('count_id');

        return $v === null ? null : (int) $v;
    }
}

if (! function_exists('generatebarcode')) {
    function generatebarcode(int|string $subdetail_id): string
    {
        return sprintf('%06d', $subdetail_id);
    }
}

if (! function_exists('getavailableitems')) {
    function getavailableitems(int|string|null $branch, int $type = 0): string
    {
        $output = '';

        $query = DB::table('tbl_item_barcode')->where('gweight', '!=', 0)->where('available', 0)->where('layaway', 0)->where('soldtoshopify', 0);
        Legacy::scope($query, 'branch', $branch);
        foreach ($query->get() as $row) {
            $output .= '<option value="'.$row->id.'">'.$row->barcode.'</option>';
        }

        if ($type == 2) {
            return $output;
        }

        if ($type == 1) {
            foreach (DB::table('tbl_item')->where('barcodeable', 1)->get() as $row) {
                $output .= '<option  value="0'.$row->id.'">.'.$row->item_code.'.</option>';
            }
        }

        foreach (DB::table('tbl_item')->where('barcodeable', 2)->get() as $row) {
            $output .= '<option  value="00'.$row->id.'">*'.$row->item_code.'*</option>';
        }

        return $output;
    }
}

if (! function_exists('validatepermission')) {
    /** Redirect to the login/home page when a branch-restricted user opens another branch. */
    function validatepermission(int|string|null $sessionbranch, int|string|null $branch): void
    {
        if ($sessionbranch != 'branch' && (string) $sessionbranch !== (string) $branch) {
            throw new HttpResponseException(redirect('/'));
        }
    }
}

if (! function_exists('validatepermissionsettings')) {
    function validatepermissionsettings(int|string|null $branch): void
    {
        // Intentionally a no-op, exactly like the legacy implementation.
    }
}

if (! function_exists('validatedelete')) {
    /** True when any table in the schema has a row where $columnname = $data. */
    function validatedelete(string $columnname, mixed $data): bool
    {
        $tables = DB::table('INFORMATION_SCHEMA.COLUMNS')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('COLUMN_NAME', $columnname)
            ->orderBy('TABLE_NAME')
            ->pluck('TABLE_NAME');

        foreach ($tables as $table) {
            if (DB::table($table)->where($columnname, $data)->exists()) {
                return true;
            }
        }

        return false;
    }
}

if (! function_exists('validateeditanddeletein')) {
    function validateeditanddeletein(int|string $in_type, int|string $in_id): bool
    {
        return DB::table('tbl_item_barcode')
            ->where(fn ($q) => $q->where('available', 1)->orWhere('layaway', 1)->orWhere('soldtoshopify', 1))
            ->where('in_type', (int) $in_type)
            ->where('in_ref_id', (int) $in_id)
            ->exists();
    }
}

if (! function_exists('checkbarcodingstatusbyinid')) {
    function checkbarcodingstatusbyinid(int|string $in_type, int|string $in_id): string
    {
        $incomplete = DB::table('tbl_item_barcode')->where('gweight', 0)->where('in_type', (int) $in_type)->where('in_ref_id', (int) $in_id)->exists();

        return $incomplete ? '<span class="badge badge-danger">In-complete</span>' : '<span class="badge badge-success">Complete</span>';
    }
}

if (! function_exists('checkbarcodingstatusbyitemid')) {
    function checkbarcodingstatusbyitemid(int|string $item_id): string
    {
        $incomplete = DB::table('tbl_item_barcode')->where('gweight', 0)->where('item_id', (int) $item_id)->exists();

        return $incomplete ? '<span class="badge badge-danger">In-complete</span>' : '<span class="badge badge-success">Complete</span>';
    }
}

if (! function_exists('fetchaccountbal')) {
    /** @return array{0:string,1:float,2:int,3:string} [name, balance, currency id, currency abbreviation] */
    function fetchaccountbal(int|string $accountid, ?string $fromdate = null, ?string $todate = null): array
    {
        $accountid = (int) $accountid;

        $opening = 0.0;
        if ($fromdate === null || $fromdate === '') {
            $opening = (float) DB::table('tbl_account')->where('id', $accountid)->sum('currency_opening_balance');
        }

        $fromdate = todbdate($fromdate, '1970-01-01');
        $todate = todbdate($todate, date('Y-m-d'));
        $range = [$fromdate, $todate];

        $account = DB::table('tbl_account')->where('id', $accountid)->first();

        $expense = (float) DB::table('tbl_expense')->whereBetween('date', $range)->where('expense_account', $accountid)->sum('total');
        $expenseout = (float) DB::table('tbl_expense')->whereBetween('date', $range)->where('bank_account', $accountid)->sum('total');
        $pay = (float) DB::table('tbl_transaction_currency')->whereBetween('date', $range)->where('type', 1)->where('bank_account', $accountid)->sum('amount');
        $receive = (float) DB::table('tbl_transaction_currency')->whereBetween('date', $range)->where('type', 2)->where('bank_account', $accountid)->sum('amount');
        $transferfrom = (float) DB::table('tbl_bank_transfer')->whereBetween('date', $range)->where('from_bank_account', $accountid)->sum('amount');
        $transferto = (float) DB::table('tbl_bank_transfer')->whereBetween('date', $range)->where('to_bank_account', $accountid)->sum('to_amount');
        $loan = (float) DB::table('tbl_loan')->whereBetween('date', $range)->where('bank', $accountid)->sum('amount');
        $loanrepayment = (float) DB::table('tbl_loan_repayment')->whereBetween('date', $range)->where('bank', $accountid)->sum('amount');
        $journalin = (float) DB::table('tbl_journal')->whereBetween('date', $range)->where('to_account', $accountid)->where('to_party', 0)->sum('amount');
        $journalout = (float) DB::table('tbl_journal')->whereBetween('date', $range)->where('from_account', $accountid)->where('from_party', 0)->sum('amount');

        $balance = $opening - $expense + $expenseout - $loan + $loanrepayment + ($receive - $pay) + ($transferto - $transferfrom) + ($journalin - $journalout);

        $currency = DB::table('tbl_currency')->where('id', $account->currency ?? 0)->first();

        return [
            $account->name ?? '',
            $balance,
            (int) ($currency->id ?? 0),
            $currency->currency_abbreviation ?? '',
        ];
    }
}

if (! function_exists('fetchpartbal')) {
    /**
     * @return array [name, unfix (pure weight) balance, fix (currency) balance, currency id, currency abb, exchange rate, unfix gross weight balance]
     */
    function fetchpartbal(int|string $partyid, ?string $todate = null): array
    {
        $partyid = (int) $partyid;
        $fromdate = '1970-01-01';
        $todate = todbdate($todate, date('Y-m-d'));
        $range = [$fromdate, $todate];
        $OZ = 31.1035;
        $AED = 3.674;

        $party = DB::table('tbl_party')->where('id', $partyid)->first();

        $unfixopening = (float) ($party->metal_opening_balance ?? 0);
        if ((int) ($party->metal_opening_creditdebit ?? 0) === 0) {
            $unfixopening = -1 * $unfixopening;
        }
        $fixopening = (float) ($party->currency_opening_balance ?? 0);
        if ((int) ($party->currency_opening_creditdebit ?? 0) === 0) {
            $fixopening = -1 * $fixopening;
        }

        $sum = function (string $table, string $column, array $where) use ($range) {
            $q = DB::table($table)->whereBetween('date', $range);
            foreach ($where as $col => $val) {
                $q->where($col, $val);
            }

            return (float) $q->sum($column);
        };

        $closedPositionSum = function (string $expr, int $type) use ($range, $partyid) {
            return (float) DB::table('tbl_closed_position as t1')
                ->join('tbl_position as t2', 't2.id', '=', 't1.positionid')
                ->whereBetween('t1.date', $range)
                ->where('t2.type', $type)
                ->where('t2.party', $partyid)
                ->selectRaw('sum('.$expr.') as s')
                ->value('s');
        };

        // ---- unfix (pure weight) balance ----
        $salesunfix = $sum('tbl_invoice', 'totalpweight', ['invoicetype' => 1, 'party' => $partyid]);
        $purchaseunfix = $sum('tbl_bill', 'totalpweight', ['billtype' => 1, 'party' => $partyid]);
        $salesreturnunfix = $sum('tbl_sales_return', 'totalpweight', ['salesreturntype' => 1, 'party' => $partyid]);
        $purchasereturnunfix = $sum('tbl_purchase_return', 'totalpweight', ['purchasereturntype' => 1, 'party' => $partyid]);
        $payunfix = $sum('tbl_transaction_metal', 'pweight', ['type' => 1, 'party' => $partyid]);
        $payunfix1 = $sum('tbl_transaction_metal', 'pweight', ['type' => 2, 'to_party' => $partyid]);
        $receiveunfix = $sum('tbl_transaction_metal', 'pweight', ['type' => 2, 'party' => $partyid]);
        $receiveunfix1 = $sum('tbl_transaction_metal', 'pweight', ['type' => 1, 'to_party' => $partyid]);
        $fixmetalunfix = $sum('tbl_fix_metal', 'pweight', ['type' => 0, 'party' => $partyid]);
        $positionunfix = $sum('tbl_position', 'quantity', ['type' => 1, 'party' => $partyid]);
        $fixmetalunfix1 = $sum('tbl_fix_metal', 'pweight', ['type' => 1, 'party' => $partyid]);
        $positionunfix1 = $closedPositionSum('t1.quantity', 1);
        $positionunfixsell = $sum('tbl_position', 'quantity', ['type' => 2, 'party' => $partyid]);
        $positionunfix1sell = $closedPositionSum('t1.quantity', 2);

        $unfix_balance = $unfixopening
            + ($salesunfix + $payunfix + $payunfix1 + $fixmetalunfix + $purchasereturnunfix + ($positionunfix * $OZ) + ($positionunfix1sell * $OZ))
            - ($purchaseunfix + $receiveunfix + $receiveunfix1 + $salesreturnunfix + $fixmetalunfix1 + ($positionunfix1 * $OZ) + ($positionunfixsell * $OZ));

        // ---- fix (currency) balance ----
        $salesmakingfix = $sum('tbl_invoice', 'totalmaking', ['invoicetype' => 1, 'party' => $partyid]);
        $salesfix = $sum('tbl_invoice', 'total', ['invoicetype' => 2, 'party' => $partyid]);
        $purchasefix = $sum('tbl_bill', 'total', ['billtype' => 2, 'party' => $partyid]);
        $purchasemakingfix = $sum('tbl_bill', 'totalmaking', ['billtype' => 1, 'party' => $partyid]);
        $salesreturnfix = $sum('tbl_sales_return', 'total', ['salesreturntype' => 2, 'party' => $partyid]);
        $salesreturnmakingfix = $sum('tbl_sales_return', 'totalmaking', ['salesreturntype' => 1, 'party' => $partyid]);
        $purchasereturnfix = $sum('tbl_purchase_return', 'total', ['purchasereturntype' => 2, 'party' => $partyid]);
        $purchasereturnmakingfix = $sum('tbl_purchase_return', 'totalmaking', ['purchasereturntype' => 1, 'party' => $partyid]);
        $payfix = $sum('tbl_transaction_currency', 'amount', ['type' => 1, 'party' => $partyid]);
        $receivefix = $sum('tbl_transaction_currency', 'amount', ['type' => 2, 'schemedetailsidpaid' => 0, 'party' => $partyid]);
        $fixmetalfix = $sum('tbl_fix_metal', 'amount', ['type' => 0, 'party' => $partyid]);
        $positionfix = (float) DB::table('tbl_position')->whereBetween('date', $range)->where('type', 1)->where('party', $partyid)->selectRaw('sum(quantity * metalozrate * 3.674) as s')->value('s');
        $fixmetalfix1 = $sum('tbl_fix_metal', 'amount', ['type' => 1, 'party' => $partyid]);
        $positionfix1 = $closedPositionSum('t1.quantity * t1.metalozrate * 3.674', 1);
        $positionfixsell = (float) DB::table('tbl_position')->whereBetween('date', $range)->where('type', 2)->where('party', $partyid)->selectRaw('sum(quantity * metalozrate * 3.674) as s')->value('s');
        $positionfix1sell = $closedPositionSum('t1.quantity * t1.metalozrate * 3.674', 2);

        $schemebalance = 0.0;
        $schemeReceipts = DB::table('tbl_transaction_currency')->whereBetween('date', $range)->where('type', 2)->where('schemedetailsidpaid', '!=', 0)->where('party', $partyid)->get();
        foreach ($schemeReceipts as $receipt) {
            $status = DB::table('tbl_scheme_details')->where('id', $receipt->schemedetailsidpaid)->value('status');
            if ((int) $status === 1) {
                $schemebalance += (float) $receipt->amount;
            }
        }

        $journalin = $sum('tbl_journal', 'amount', ['to_account' => $partyid, 'to_party' => 1]);
        $journalout = $sum('tbl_journal', 'amount', ['from_account' => $partyid, 'from_party' => 1]);

        $fix_balance = $fixopening
            + ($salesmakingfix + $salesfix + $payfix + $purchasereturnfix + $purchasereturnmakingfix + $fixmetalfix1 + $positionfix1 + $positionfixsell + $journalin)
            - ($purchasemakingfix + $purchasefix + $receivefix + $fixmetalfix + $positionfix + $positionfix1sell + $salesreturnfix + $salesreturnmakingfix + $schemebalance + $journalout);

        $currency = DB::table('tbl_currency')->where('id', $party->currency ?? 0)->first();

        // ---- unfix gross-weight balance ----
        $salesunfixg = $sum('tbl_invoice', 'totalgweight', ['invoicetype' => 1, 'party' => $partyid]);
        $purchaseunfixg = $sum('tbl_bill', 'totalgweight', ['billtype' => 1, 'party' => $partyid]);
        $salesreturnunfixg = $sum('tbl_sales_return', 'totalgweight', ['salesreturntype' => 1, 'party' => $partyid]);
        $purchasereturnunfixg = $sum('tbl_purchase_return', 'totalgweight', ['purchasereturntype' => 1, 'party' => $partyid]);
        $payunfixg = $sum('tbl_transaction_metal', 'gweight', ['type' => 1, 'party' => $partyid]);
        $payunfix1g = $sum('tbl_transaction_metal', 'gweight', ['type' => 2, 'to_party' => $partyid]);
        $receiveunfixg = $sum('tbl_transaction_metal', 'gweight', ['type' => 2, 'party' => $partyid]);
        $receiveunfix1g = $sum('tbl_transaction_metal', 'gweight', ['type' => 1, 'to_party' => $partyid]);
        // tbl_fix_metal has no gweight column; the legacy query failed silently
        // (PDO silent error mode) and contributed 0, so keep that behaviour.
        $fixmetalunfixg = 0.0;
        $fixmetalunfix1g = 0.0;

        $unfix_balance_g = $unfixopening
            + ($salesunfixg + $payunfixg + $payunfix1g + $fixmetalunfixg + $purchasereturnunfixg)
            - ($purchaseunfixg + $receiveunfixg + $receiveunfix1g + $salesreturnunfixg + $fixmetalunfix1g);

        return [
            $party->party_name ?? '',
            $unfix_balance,
            $fix_balance,
            (int) ($currency->id ?? 0),
            $currency->currency_abbreviation ?? '',
            (float) ($currency->exchange_rate ?? 0),
            $unfix_balance_g,
        ];
    }
}

if (! function_exists('generaterandomnumber')) {
    function generaterandomnumber(int $length): int
    {
        return rand((int) pow(10, $length - 1), (int) pow(10, $length) - 1);
    }
}

if (! function_exists('fetchgoldrate')) {
    /** 22K g/AED metal rate converted back to USD per ounce. */
    function fetchgoldrate(): float
    {
        $rate = (float) DB::table('tbl_config')->where('id', 1)->value('metal_rate');

        return ($rate / 0.92 * 31.1035) / 3.674;
    }
}

if (! function_exists('fetchactualgoldrate')) {
    function fetchactualgoldrate(): float
    {
        return (float) DB::table('tbl_config')->where('id', 1)->value('actual_metal_rate');
    }
}

if (! function_exists('shopifyapicall')) {
    /** Paginated GET of a Shopify collection; returns (object) ['products' => [...]] like the legacy helper. */
    function shopifyapicall(string $query): object
    {
        return app(ShopifyService::class)->getAll($query);
    }
}

if (! function_exists('fetchavailabilitynonbarcodes')) {
    /** @return array{0:float,1:float,2:float,3:string} [quantity, gweight, pweight, "disabled"|""] */
    function fetchavailabilitynonbarcodes(int|string $itemid, int|string|null $sessionbranch): array
    {
        $itemid = (int) $itemid;
        $all = ($sessionbranch === 'branch' || $sessionbranch === null || $sessionbranch === '' || ! is_numeric($sessionbranch));

        $count = 0;
        $gweight = 0.0;
        $pweight = 0.0;
        $quantity = 0.0;

        $agg = function (string $table, array $where, ?string $branchColumn = 'branch') use ($itemid, $sessionbranch, $all) {
            $q = DB::table($table)->where('item_id', $itemid);
            foreach ($where as $col => $val) {
                $q->where($col, $val);
            }
            if ($branchColumn !== null && ! $all) {
                $q->where($branchColumn, (int) $sessionbranch);
            }

            return $q->selectRaw('count(id) as tcount, sum(gweight) as tgweight, sum(pweight) as tpweight, sum(quantity) as tquantity')->first();
        };

        $add = function ($row, int $sign) use (&$count, &$gweight, &$pweight, &$quantity) {
            $count += (int) ($row->tcount ?? 0);
            $gweight += $sign * (float) ($row->tgweight ?? 0);
            $pweight += $sign * (float) ($row->tpweight ?? 0);
            $quantity += $sign * (float) ($row->tquantity ?? 0);
        };

        $add($agg('tbl_opening_details', []), 1);
        $add($agg('tbl_bill_details', []), 1);
        $add($agg('tbl_sales_return_details', []), 1);
        $add($agg('tbl_exchange_metal_details', ['type' => 2]), 1);
        $add($agg('tbl_transaction_metal', ['to_party' => 0, 'type' => 2]), 1);

        $add($agg('tbl_purchase_return_details', []), -1);
        $add($agg('tbl_exchange_metal_details', ['type' => 1]), -1);
        $add($agg('tbl_invoice_details', []), -1);
        $add($agg('tbl_transaction_metal', ['to_party' => 0, 'type' => 1]), -1);

        $add($agg('tbl_transfer_metal', [], $all ? null : 'to_branch'), 1);
        $add($agg('tbl_transfer_metal', [], $all ? null : 'from_branch'), -1);

        return [$quantity, $gweight, $pweight, $count >= 1 ? 'disabled' : ''];
    }
}

if (! function_exists('validatedeleteparty')) {
    function validatedeleteparty(int|string $partyid): bool
    {
        $partyid = (int) $partyid;

        if (DB::table('tbl_transaction_currency')->where('party', $partyid)->exists()) {
            return true;
        }

        $checks = [
            ['tbl_invoice', 'party'], ['tbl_bill', 'party'], ['tbl_scheme_details', 'party'], ['tbl_order', 'party'],
            ['tbl_layaway', 'party'], ['tbl_sales_return', 'party'], ['tbl_purchase_return', 'party'],
            ['tbl_transaction_metal_main', 'party'], ['tbl_transaction_metal_main', 'to_party'], ['tbl_loan', 'party'],
            ['tbl_expense_main', 'party'], ['tbl_fix_metal', 'party'], ['tbl_journal', 'to_party'], ['tbl_journal', 'from_party'],
            ['tbl_sold_metal_fixing', 'party'], ['tbl_position', 'party'],
        ];
        foreach ($checks as [$table, $column]) {
            if (DB::table($table)->where($column, $partyid)->exists()) {
                return true;
            }
        }

        return false;
    }
}

if (! function_exists('captureInvoiceState')) {
    function captureInvoiceState(int|string $invoiceId): ?array
    {
        return InvoiceAuditService::captureInvoiceState($invoiceId);
    }
}

if (! function_exists('recordInvoiceAudit')) {
    function recordInvoiceAudit(int|string $invoiceId, string $action, int|string $userId, ?array $before = null): void
    {
        InvoiceAuditService::recordInvoiceAudit($invoiceId, $action, $userId, $before);
    }
}

if (! function_exists('captureSalesReturnState')) {
    function captureSalesReturnState(int|string $salesreturnId): ?array
    {
        return SalesReturnAuditService::captureState($salesreturnId);
    }
}

if (! function_exists('recordSalesReturnAudit')) {
    function recordSalesReturnAudit(int|string $salesreturnId, string $action, int|string $userId, ?array $before = null): void
    {
        SalesReturnAuditService::record($salesreturnId, $action, $userId, $before);
    }
}

if (! function_exists('capturePurchaseReturnState')) {
    function capturePurchaseReturnState(int|string $purchasereturnId): ?array
    {
        return PurchaseReturnAuditService::captureState($purchasereturnId);
    }
}

if (! function_exists('recordPurchaseReturnAudit')) {
    function recordPurchaseReturnAudit(int|string $purchasereturnId, string $action, int|string $userId, ?array $before = null): void
    {
        PurchaseReturnAuditService::record($purchasereturnId, $action, $userId, $before);
    }
}

if (! function_exists('captureBillState')) {
    function captureBillState(int|string $billId): ?array
    {
        return BillAuditService::captureState($billId);
    }
}

if (! function_exists('recordBillAudit')) {
    function recordBillAudit(int|string $billId, string $action, int|string $userId, ?array $before = null): void
    {
        BillAuditService::record($billId, $action, $userId, $before);
    }
}

if (! function_exists('captureExchangeMetalState')) {
    function captureExchangeMetalState(int|string $exchangeId): ?array
    {
        return ExchangeMetalAuditService::captureState($exchangeId);
    }
}

if (! function_exists('recordExchangeMetalAudit')) {
    function recordExchangeMetalAudit(int|string $exchangeId, string $action, int|string $userId, ?array $before = null): void
    {
        ExchangeMetalAuditService::record($exchangeId, $action, $userId, $before);
    }
}

if (! function_exists('captureItemState')) {
    function captureItemState(int|string $itemId): ?array
    {
        return ItemAuditService::captureState($itemId);
    }
}

if (! function_exists('recordItemAudit')) {
    function recordItemAudit(int|string $itemId, string $action, int|string $userId, ?array $before = null): void
    {
        ItemAuditService::record($itemId, $action, $userId, $before);
    }
}

if (! function_exists('captureFixMetalState')) {
    function captureFixMetalState(int|string $fixId): ?array
    {
        return FixMetalAuditService::captureState($fixId);
    }
}

if (! function_exists('recordFixMetalAudit')) {
    function recordFixMetalAudit(int|string $fixId, string $action, int|string $userId, ?array $before = null): void
    {
        FixMetalAuditService::record($fixId, $action, $userId, $before);
    }
}

if (! function_exists('captureTransactionMetalState')) {
    function captureTransactionMetalState(int|string $voucherId): ?array
    {
        return TransactionMetalAuditService::captureState($voucherId);
    }
}

if (! function_exists('recordTransactionMetalAudit')) {
    function recordTransactionMetalAudit(int|string $voucherId, string $action, int|string $userId, ?array $before = null): void
    {
        TransactionMetalAuditService::record($voucherId, $action, $userId, $before);
    }
}

if (! function_exists('captureTransactionCurrencyState')) {
    function captureTransactionCurrencyState(int|string $voucherId): ?array
    {
        return TransactionCurrencyAuditService::captureState($voucherId);
    }
}

if (! function_exists('recordTransactionCurrencyAudit')) {
    function recordTransactionCurrencyAudit(int|string $voucherId, string $action, int|string $userId, ?array $before = null): void
    {
        TransactionCurrencyAuditService::record($voucherId, $action, $userId, $before);
    }
}

if (! function_exists('captureBankTransferState')) {
    function captureBankTransferState(int|string $transferId): ?array
    {
        return BankTransferAuditService::captureState($transferId);
    }
}

if (! function_exists('recordBankTransferAudit')) {
    function recordBankTransferAudit(int|string $transferId, string $action, int|string $userId, ?array $before = null): void
    {
        BankTransferAuditService::record($transferId, $action, $userId, $before);
    }
}

if (! function_exists('captureChequeState')) {
    function captureChequeState(int|string $chequeId): ?array
    {
        return ChequeAuditService::captureState($chequeId);
    }
}

if (! function_exists('recordChequeAudit')) {
    function recordChequeAudit(int|string $chequeId, string $action, int|string $userId, ?array $before = null): void
    {
        ChequeAuditService::record($chequeId, $action, $userId, $before);
    }
}

if (! function_exists('captureJournalState')) {
    function captureJournalState(int|string $journalId): ?array
    {
        return JournalAuditService::captureState($journalId);
    }
}

if (! function_exists('recordJournalAudit')) {
    function recordJournalAudit(int|string $journalId, string $action, int|string $userId, ?array $before = null): void
    {
        JournalAuditService::record($journalId, $action, $userId, $before);
    }
}

if (! function_exists('captureOpeningState')) {
    function captureOpeningState(int|string $openingId): ?array
    {
        return OpeningAuditService::captureState($openingId);
    }
}

if (! function_exists('recordOpeningAudit')) {
    function recordOpeningAudit(int|string $openingId, string $action, int|string $userId, ?array $before = null): void
    {
        OpeningAuditService::record($openingId, $action, $userId, $before);
    }
}

if (! function_exists('capturePartyOpeningState')) {
    function capturePartyOpeningState(int|string $partyId): ?array
    {
        return PartyOpeningAuditService::captureState($partyId);
    }
}

if (! function_exists('recordPartyOpeningAudit')) {
    function recordPartyOpeningAudit(int|string $partyId, string $action, int|string $userId, ?array $before = null): void
    {
        PartyOpeningAuditService::record($partyId, $action, $userId, $before);
    }
}

if (! function_exists('captureAccountOpeningState')) {
    function captureAccountOpeningState(int|string $accountId): ?array
    {
        return AccountOpeningAuditService::captureState($accountId);
    }
}

if (! function_exists('recordAccountOpeningAudit')) {
    function recordAccountOpeningAudit(int|string $accountId, string $action, int|string $userId, ?array $before = null): void
    {
        AccountOpeningAuditService::record($accountId, $action, $userId, $before);
    }
}

if (! function_exists('attachment_type_folder')) {
    /** Map the legacy attachmenttype id (1..7) to its folder name. */
    function attachment_type_folder(int|string|null $type): ?string
    {
        return config('legacy.attachment_types')[(int) $type] ?? null;
    }
}

if (! function_exists('pt')) {
    /** A printed label in the print language of Settings > General (App\Support\PrintLocale::text()). */
    function pt(string $text, array $replace = []): string
    {
        return PrintLocale::text($text, $replace);
    }
}

if (! function_exists('pdate')) {
    /** A printed date: date($format, ...) in English, the Solar Hijri Y/m/d in Persian (PrintLocale::date()). */
    function pdate(mixed $value, string $format = 'd/M/Y'): string
    {
        return PrintLocale::date($value, $format);
    }
}
