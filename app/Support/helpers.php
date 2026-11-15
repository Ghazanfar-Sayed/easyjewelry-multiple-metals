<?php

/**
 * Global helper functions: a faithful port of the legacy includes/features.php.
 *
 * Every function keeps its original name and argument order, except that the
 * leading `$pdo` argument has been dropped (Laravel's DB facade is used).
 * Example: fetchusername($pdo, $id)  ->  fetchusername($id)
 */

use App\Models\Account;
use App\Models\Party;
use App\Models\PartyType;
use App\Models\Salesman;
use App\Services\AccountOpeningAuditService;
use App\Services\BankTransferAuditService;
use App\Services\BillAuditService;
use App\Services\ChequeAuditService;
use App\Services\ExchangeMetalAuditService;
use App\Services\FixMetalAuditService;
use App\Services\InvoiceAuditService;
use App\Services\ItemAuditService;
use App\Services\JournalAuditService;
use App\Services\LocationChangeAuditService;
use App\Services\MetalRevaluationAuditService;
use App\Services\OpeningAuditService;
use App\Services\PartyOpeningAuditService;
use App\Services\PurchaseReturnAuditService;
use App\Services\SalesReturnAuditService;
use App\Services\ShopifyService;
use Illuminate\Support\Collection;
use App\Services\TransactionCurrencyAuditService;
use App\Services\TransactionMetalAuditService;
use App\Services\TransferMetalAuditService;
use App\Services\SiteConfig;
use App\Support\BalanceCache;
use App\Support\ChequePayment;
use App\Support\Legacy;
use App\Support\PrintLocale;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Cache;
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

if (! function_exists('stampurl')) {
    /**
     * URL of the stamp the STAMP button prints: the one uploaded in Settings > General
     * (assets/logo/<stamppicid>.png) for every branch, else the legacy bundled image
     * assets/<$stamppath>.png ("logo" / "logo1", picked per branch by the controllers).
     * The file's modified time rides along as ?v=, so a replaced stamp is not served from a browser or
     * CDN cache (images are cached for 7 days).
     */
    function stampurl(string $stamppath): string
    {
        $stamppicid = cfg('stamppicid');
        $path = 'assets/'.$stamppath.'.png';

        if (! empty($stamppicid) && is_file(public_path('assets/logo/'.$stamppicid.'.png'))) {
            $path = 'assets/logo/'.$stamppicid.'.png';
        }

        $modified = @filemtime(public_path($path));

        return asset($path).($modified ? '?v='.$modified : '');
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

if (! function_exists('chronological_order')) {
    /**
     * The order of a report's rows: oldest first, by date, then by the time the document was entered
     * (`date` is a plain DATE, the time of day is in created_at), then by id. $prefix is the alias
     * of the table ("t1."). Only for a table that has created_at.
     */
    function chronological_order($query, string $prefix = '')
    {
        return $query->orderBy($prefix.'date')->orderBy($prefix.'created_at')->orderBy($prefix.'id');
    }
}

if (! function_exists('sort_chronologically')) {
    /**
     * chronological_order() for rows gathered from several tables: by their 'date', then their
     * 'time' (the created_at of a table that has one; a row without one leads its day). A row
     * without a date leads, and rows that tie stay in the order they were gathered.
     */
    function sort_chronologically(array $rows): array
    {
        usort($rows, fn (array $a, array $b) => [(string) ($a['date'] ?? ''), (string) ($a['time'] ?? '')]
            <=> [(string) ($b['date'] ?? ''), (string) ($b['time'] ?? '')]);

        return $rows;
    }
}

if (! function_exists('report_datetime')) {
    /**
     * The Date & Time cell of a report in chronological_order(): the document's date and the time it
     * was entered (created_at), "02/Nov/2026 10:34 AM", so the order of a day's rows shows. The date
     * alone when there is no time.
     */
    function report_datetime(mixed $date, mixed $createdAt = null): string
    {
        $day = date('d/M/Y', strtotime((string) $date));
        $time = $createdAt ? strtotime((string) $createdAt) : false;

        return $time !== false && $time > 0 ? $day.' '.date('h:i A', $time) : $day;
    }
}

if (! function_exists('report_row_is_zero')) {
    /**
     * Whether a report row would print nothing but zeros: every figure rounds to 0 at the accuracy
     * it is printed with, so the residue of a float sum does not keep a row on the page.
     */
    function report_row_is_zero(array $weights, array $amounts): bool
    {
        $printsZero = fn (array $figures, int $accuracy): bool => array_filter($figures, fn ($figure) => round((float) $figure, $accuracy) != 0) === [];

        return $printsZero($weights, (int) cfg('weight_accuracy')) && $printsZero($amounts, (int) cfg('amount_accuracy'));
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
        // cached per request: account pickers and reports call it once per account
        static $cache = [];
        $subaccountid = (int) $subaccountid;
        if (! array_key_exists($subaccountid, $cache)) {
            $cache[$subaccountid] = DB::table('tbl_subaccount')->where('id', $subaccountid)->value('name');
        }

        return $cache[$subaccountid];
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
            Account::SHAREHOLDERS => "Shareholders' Equity",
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
            $query->whereNotIn('type', [2, 3, 4, Account::SHAREHOLDERS]);
        } else {
            $query->whereIn('type', [2, 3, 4]);
        }
        Legacy::scope($query, 'currency', $currency);
        Legacy::scope($query, 'branch', $branch);

        $output = '';
        $rows = $query->get();
        // every listed balance in one grouped query per table instead of ~13 queries per account
        $balances = fetchaccountbals($rows->pluck('id'));
        foreach ($rows as $row) {
            $typeacc = accounttypename($row->type);
            $abb = fetchcurrencyabb($row->currency);
            $bal = number_format((float) $balances[(int) $row->id][1], 2);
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

if (! function_exists('salesmanoptions')) {
    /**
     * Invoice "Salesman" choices (both UIs) as [id => name]: the active salesmen (tbl_salesman) of
     * the branch plus the all-branch ones. $current (the saved salesman of an invoice) is always kept.
     */
    function salesmanoptions(int|string|null $branch, int|string|null $current = null): array
    {
        return Salesman::options($branch, $current);
    }
}

if (! function_exists('fetchselectsalesman')) {
    /** <option>s of salesmanoptions() for the classic invoice pages, $current selected. */
    function fetchselectsalesman(int|string|null $branch, int|string|null $current = null): string
    {
        $output = '';
        foreach (salesmanoptions($branch, $current) as $id => $name) {
            $selected = $current && (int) $id === (int) $current ? ' selected' : '';
            $output .= '<option value="'.(int) $id.'"'.$selected.'>'.e($name).'</option>';
        }

        return $output;
    }
}

if (! function_exists('defaultsalesman')) {
    /** Salesman pre-selected on a new invoice (the one with the logged-in user's e-mail), or null. */
    function defaultsalesman(int|string|null $branch): ?int
    {
        return Salesman::defaultFor($branch);
    }
}

if (! function_exists('fetchsalesmanname')) {
    /** Name of an invoice's salesman (tbl_salesman), null when there is none. */
    function fetchsalesmanname(int|string|null $salesmanid): ?string
    {
        return Salesman::name($salesmanid);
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

if (! function_exists('fetchpartynames')) {
    /**
     * fetchpartyname() for many parties in one query (reports that list a party per row).
     *
     * @param  iterable<int|string|null>  $partyids
     * @return array<int, string> party id => name; ids without a party map to ' ' like fetchpartyname()
     */
    function fetchpartynames(iterable $partyids): array
    {
        $names = [];
        foreach ($partyids as $id) {
            $names[(int) $id] = ' ';
        }
        foreach (array_chunk(array_keys($names), 1000) as $chunk) {
            foreach (DB::table('tbl_party')->whereIn('id', $chunk)->get(['id', 'party_name', 'contact_number']) as $row) {
                $names[(int) $row->id] = $row->party_name.' '.$row->contact_number;
            }
        }

        return $names;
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
        // cached per request: the Classic layout's modals call it once per party / barcode
        static $cache = [];
        $currencyid = (int) $currencyid;
        if (! array_key_exists($currencyid, $cache)) {
            $cache[$currencyid] = DB::table('tbl_currency')->where('id', $currencyid)->value('currency_abbreviation');
        }

        return $cache[$currencyid];
    }
}

if (! function_exists('fetchcurrencyexchangerate')) {
    function fetchcurrencyexchangerate(int|string|null $currencyid): ?float
    {
        // cached per request: the balance reports call it once per party / account
        static $cache = [];
        $currencyid = (int) $currencyid;
        if (! array_key_exists($currencyid, $cache)) {
            $v = DB::table('tbl_currency')->where('id', $currencyid)->value('exchange_rate');
            $cache[$currencyid] = $v === null ? null : (float) $v;
        }

        return $cache[$currencyid];
    }
}

if (! function_exists('fetchbranchname')) {
    function fetchbranchname(int|string|null $branchid): ?string
    {
        // cached per request: the Classic layout's modals call it once per party / barcode
        static $cache = [];
        $branchid = (int) $branchid;
        if (! array_key_exists($branchid, $cache)) {
            $cache[$branchid] = DB::table('tbl_branch')->where('id', $branchid)->value('name');
        }

        return $cache[$branchid];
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
        // cached per request: the Classic layout's modals call it once per party / barcode
        static $cache = [];
        $locationid = (int) $locationid;
        if (! array_key_exists($locationid, $cache)) {
            $cache[$locationid] = DB::table('tbl_location')->where('id', $locationid)->value('code');
        }

        return $cache[$locationid];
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

if (! function_exists('validatedeletebranch')) {
    /**
     * validatedelete('branch', $id), except that neither a default shareholder nothing was posted
     * to nor the Shareholders account keeps the branch in use: every branch gets both, and they are
     * removed with the branch.
     */
    function validatedeletebranch(int|string $branchid): bool
    {
        return branchusage($branchid, true) !== [];
    }
}

if (! function_exists('branchusage')) {
    /**
     * What keeps a branch in use, as "Salesman" => 1, "Invoice" => 3: every table with a `branch` column
     * that has a real record of it. Not counted: the untouched default shareholder and the Shareholders
     * account (they go with the branch), history (the *_audit logs, kept after a document is deleted),
     * AI chats and drafts, the party backup, and non-barcode stock rows that hold nothing (a deleted
     * invoice or bill leaves its item's row at zero). With $firstOnly it stops at the first table found.
     *
     * @return array<string, int>
     */
    function branchusage(int|string $branchid, bool $firstOnly = false): array
    {
        $shareholder = Party::untouchedShareholder($branchid);
        $history = ['tbl_ai_conversation', 'tbl_ai_draft', 'tbl_party_backup'];

        $tables = DB::table('INFORMATION_SCHEMA.COLUMNS')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('COLUMN_NAME', 'branch')
            ->orderBy('TABLE_NAME')
            ->pluck('TABLE_NAME');

        $usage = [];

        foreach ($tables as $table) {
            if (str_ends_with($table, '_audit') || in_array($table, $history, true)) {
                continue;
            }

            $query = DB::table($table)->where('branch', $branchid);

            if ($table === 'tbl_party' && $shareholder) {
                $query->where('id', '<>', $shareholder);
            }

            // every branch has a Shareholders account; it holds nothing and goes with the branch
            if ($table === 'tbl_account') {
                $query->where('type', '<>', Account::SHAREHOLDERS);
            }

            if ($table === 'tbl_item_nonbarcode') {
                $query->where(fn ($q) => $q->where('rem_qty', '<>', 0)->orWhere('rem_gweight', '<>', 0)->orWhere('rem_pweight', '<>', 0));
            }

            if ($firstOnly ? $query->exists() : ($count = $query->count())) {
                $usage[ucfirst(str_replace('_', ' ', preg_replace('/^tbl_/', '', $table)))] = $firstOnly ? 1 : $count;

                if ($firstOnly) {
                    break;
                }
            }
        }

        return $usage;
    }
}

if (! function_exists('branchusagetext')) {
    /** branchusage() as one line for the Delete button: "In use: Salesman (1), Invoice (3)". */
    function branchusagetext(int|string $branchid): ?string
    {
        $usage = branchusage($branchid);

        return $usage === [] ? null : 'In use, cannot be deleted: '
            .implode(', ', array_map(fn ($name, $count) => "$name ($count)", array_keys($usage), $usage));
    }
}

if (! function_exists('validateeditanddeletein')) {
    function validateeditanddeletein(int|string $in_type, int|string $in_id): bool
    {
        // in_type 4 = metal opening: one holding tagged stock stays as it is
        if ((int) $in_type === 4 && DB::table('tbl_opening')->where('id', (int) $in_id)->value('locked')) {
            return true;
        }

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
        return BalanceCache::account((int) $accountid, $fromdate, $todate)
            ?? fetchaccountbals([(int) $accountid], $fromdate, $todate)[(int) $accountid];
    }
}

if (! function_exists('fetchaccountbals')) {
    /**
     * fetchaccountbal() for many accounts at once: the same sums, but one grouped query per
     * table instead of ~13 queries per account.
     *
     * @param  iterable<int|string>  $accountids
     * @return array<int, array{0:string,1:float,2:int,3:string}> account id => fetchaccountbal() result
     */
    function fetchaccountbals(iterable $accountids, ?string $fromdate = null, ?string $todate = null): array
    {
        $ids = [];
        foreach ($accountids as $id) {
            $ids[(int) $id] = (int) $id;
        }
        $ids = array_values($ids);

        // the opening balance only counts when no from-date is given
        $withOpening = ($fromdate === null || $fromdate === '');
        $range = [todbdate($fromdate, '1970-01-01'), todbdate($todate, date('Y-m-d'))];

        // per-account sums: [account id => [alias => float]]
        $sums = [];
        $collect = function (string $table, string $accountColumn, array $exprs, ?callable $extra = null) use (&$sums, $ids, $range) {
            $select = [$accountColumn.' as aid'];
            foreach ($exprs as $alias => $expr) {
                $select[] = 'sum('.$expr.') as '.$alias;
            }
            foreach (array_chunk($ids, 1000) as $chunk) {
                $q = DB::table($table)->whereBetween('date', $range)->whereIn($accountColumn, $chunk);
                if ($extra) {
                    $extra($q);
                }
                foreach ($q->selectRaw(implode(', ', $select))->groupBy($accountColumn)->get() as $row) {
                    foreach ($exprs as $alias => $expr) {
                        $sums[(int) $row->aid][$alias] = (float) $row->{$alias};
                    }
                }
            }
        };

        $collect('tbl_expense', 'expense_account', ['expense' => 'total']);
        $collect('tbl_expense', 'bank_account', ['expenseout' => 'total']);
        $collect('tbl_transaction_currency', 'bank_account', [
            'pay' => 'case when type = 1 then amount end',
            'receive' => 'case when type = 2 then amount end',
        ]);
        $collect('tbl_bank_transfer', 'from_bank_account', ['transferfrom' => 'amount']);
        $collect('tbl_bank_transfer', 'to_bank_account', ['transferto' => 'to_amount']);
        $collect('tbl_loan', 'bank', ['loan' => 'amount']);
        $collect('tbl_loan_repayment', 'bank', ['loanrepayment' => 'amount']);
        $collect('tbl_journal', 'to_account', ['journalin' => 'amount'], fn ($q) => $q->where('to_party', 0));
        $collect('tbl_journal', 'from_account', ['journalout' => 'amount'], fn ($q) => $q->where('from_party', 0));

        $accounts = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (DB::table('tbl_account')->whereIn('id', $chunk)->get() as $account) {
                $accounts[(int) $account->id] = $account;
            }
        }
        $currencies = DB::table('tbl_currency')->get()->keyBy('id');

        $result = [];
        foreach ($ids as $accountid) {
            $account = $accounts[$accountid] ?? null;
            $v = fn (string $alias): float => $sums[$accountid][$alias] ?? 0.0;

            $opening = $withOpening ? (float) ($account->currency_opening_balance ?? 0) : 0.0;

            $balance = $opening - $v('expense') + $v('expenseout') - $v('loan') + $v('loanrepayment')
                + ($v('receive') - $v('pay')) + ($v('transferto') - $v('transferfrom')) + ($v('journalin') - $v('journalout'));

            // a Shareholders account holds nothing itself: it is the total of its branch's partners
            if ((int) ($account->type ?? 0) === Account::SHAREHOLDERS) {
                $balance = fetchshareholdersbal($account->branch, $fromdate, $todate);
            }

            $currency = $currencies[(int) ($account->currency ?? 0)] ?? null;

            $result[$accountid] = [
                $account->name ?? '',
                $balance,
                (int) ($currency->id ?? 0),
                $currency->currency_abbreviation ?? '',
            ];
        }

        return $result;
    }
}

if (! function_exists('fetchaccountsbylastmovement')) {
    /**
     * The accounts in type order, the most recently moved first within a type, each carrying
     * `lastmovement`: when it last moved, as d/m/Y plus h:i A where that is known ('' if never).
     *
     * It reads the documents of fetchaccountbals() over the same range, so the date always belongs
     * to a figure in the balance. Expenses and loans store a date only, and a document entered after
     * its own date shows no time, as its entry time would belong to another day. An account with
     * nothing but its opening shows the day the opening was entered, while a from-date has not left
     * that opening out. A Shareholders account holds no documents of its own, so it shows nothing.
     */
    function fetchaccountsbylastmovement(?string $fromdate = null, ?string $todate = null, ?int $type = null): Collection
    {
        $accounts = DB::table('tbl_account')->when($type !== null, fn ($q) => $q->where('type', $type))->orderBy('id')->get();
        $range = [todbdate($fromdate, '1970-01-01'), todbdate($todate, date('Y-m-d'))];
        $ids = $accounts->pluck('id')->all();

        $sameday = "concat(date, ' ', ifnull(if(date(created_at) = date, time(created_at), null), ''))";
        $dateonly = "concat(date, ' ')";

        $latest = [];
        foreach ([
            ['tbl_expense', 'expense_account', $dateonly, null],
            ['tbl_expense', 'bank_account', $dateonly, null],
            ['tbl_transaction_currency', 'bank_account', $sameday, null],
            ['tbl_bank_transfer', 'from_bank_account', $sameday, null],
            ['tbl_bank_transfer', 'to_bank_account', $sameday, null],
            ['tbl_loan', 'bank', $dateonly, null],
            ['tbl_loan_repayment', 'bank', $dateonly, null],
            ['tbl_journal', 'to_account', $sameday, 'to_party'],
            ['tbl_journal', 'from_account', $sameday, 'from_party'],
        ] as [$table, $column, $moment, $noparty]) {
            foreach (array_chunk($ids, 1000) as $chunk) {
                $rows = DB::table($table)->whereBetween('date', $range)->whereIn($column, $chunk)
                    ->when($noparty, fn ($q) => $q->where($noparty, 0))
                    ->selectRaw($column.' as aid, max('.$moment.') as moment')->groupBy($column)->get();

                foreach ($rows as $row) {
                    $latest[(int) $row->aid] = max($latest[(int) $row->aid] ?? '', (string) $row->moment);
                }
            }
        }

        $withOpening = ($fromdate === null || $fromdate === '');

        foreach ($accounts as $account) {
            $moment = $latest[(int) $account->id] ?? '';
            $opening = (string) $account->opening_edit_date;

            if ($moment === '' && $withOpening && (float) $account->currency_opening_balance != 0 && ! str_starts_with($opening, '0000-00-00')) {
                $moment = $opening.' ';
            }

            if ((int) $account->type === Account::SHAREHOLDERS) {
                $moment = '';
            }

            $account->movedat = $moment;
            $account->lastmovement = $moment === '' ? '' : date(strlen(trim($moment)) > 10 ? 'd/m/Y h:i A' : 'd/m/Y', strtotime(trim($moment)));
        }

        return $accounts->sort(fn ($a, $b) => [(int) $a->type, $b->movedat, (int) $a->id] <=> [(int) $b->type, $a->movedat, (int) $b->id])->values();
    }
}

if (! function_exists('fetchshareholdersbal')) {
    /**
     * The balance of a Shareholders account: the money of the partner parties of the branch, in the
     * base currency. Like any account, a from-date leaves the opening out and gives what moved since.
     */
    function fetchshareholdersbal(int|string $branch, ?string $fromdate = null, ?string $todate = null): float
    {
        $parties = DB::table('tbl_party')->where('branch', (int) $branch)->whereIn('type', PartyType::partnerIds())->get(['id', 'currency']);
        if ($parties->isEmpty()) {
            return 0.0;
        }

        $ids = $parties->pluck('id');
        $rates = DB::table('tbl_currency')->pluck('exchange_rate', 'id');
        $now = fetchpartbals($ids, todbdate($todate, date('Y-m-d')));
        $before = ($fromdate === null || $fromdate === '')
            ? []
            : fetchpartbals($ids, date('Y-m-d', (int) strtotime('-1 day', (int) strtotime((string) todbdate($fromdate, '1970-01-01')))));

        $total = 0.0;
        foreach ($parties as $party) {
            $money = (float) $now[(int) $party->id][2] - (float) ($before[(int) $party->id][2] ?? 0);
            $total += $money * (float) ($rates[(int) $party->currency] ?? 1);
        }

        return $total;
    }
}

if (! function_exists('fetchpartbal')) {
    /**
     * @return array [name, unfix (pure weight) balance, fix (currency) balance, currency id, currency abb, exchange rate, unfix gross weight balance]
     */
    function fetchpartbal(int|string $partyid, ?string $todate = null): array
    {
        return BalanceCache::party((int) $partyid, $todate)
            ?? fetchpartbals([(int) $partyid], $todate)[(int) $partyid];
    }
}

if (! function_exists('fetchpartbals')) {
    /**
     * fetchpartbal() for many parties at once: the same sums, but one grouped query per table
     * instead of ~50 queries per party (Party Balances / balance sheets loop over every party).
     *
     * @param  iterable<int|string>  $partyids
     * @return array<int, array> party id => fetchpartbal() result
     */
    function fetchpartbals(iterable $partyids, ?string $todate = null): array
    {
        $ids = [];
        foreach ($partyids as $id) {
            $ids[(int) $id] = (int) $id;
        }
        $ids = array_values($ids);
        $range = ['1970-01-01', todbdate($todate, date('Y-m-d'))];
        $OZ = 31.1035;

        // per-party sums: [party id => [alias => float]]
        $sums = [];
        $collect = function (string $table, string $partyColumn, array $exprs, ?callable $extra = null, string $dateColumn = 'date') use (&$sums, $ids, $range) {
            $select = [$partyColumn.' as pid'];
            foreach ($exprs as $alias => $expr) {
                $select[] = 'sum('.$expr.') as '.$alias;
            }
            foreach (array_chunk($ids, 1000) as $chunk) {
                $q = DB::table($table)->whereBetween($dateColumn, $range)->whereIn($partyColumn, $chunk);
                if ($extra) {
                    $extra($q);
                }
                foreach ($q->selectRaw(implode(', ', $select))->groupBy($partyColumn)->get() as $row) {
                    foreach ($exprs as $alias => $expr) {
                        $sums[(int) $row->pid][$alias] = (float) $row->{$alias};
                    }
                }
            }
        };

        $collect('tbl_invoice', 'party', [
            'salesunfix' => 'case when invoicetype = 1 then totalpweight end',
            'salesunfixg' => 'case when invoicetype = 1 then totalgweight end',
            'salesmakingfix' => 'case when invoicetype = 1 then totalmaking end',
            'salesfix' => 'case when invoicetype = 2 then total end',
        ]);
        $collect('tbl_bill', 'party', [
            'purchaseunfix' => 'case when billtype = 1 then totalpweight end',
            'purchaseunfixg' => 'case when billtype = 1 then totalgweight end',
            'purchasemakingfix' => 'case when billtype = 1 then totalmaking end',
            'purchasefix' => 'case when billtype = 2 then total end',
        ]);
        $collect('tbl_sales_return', 'party', [
            'salesreturnunfix' => 'case when salesreturntype = 1 then totalpweight end',
            'salesreturnunfixg' => 'case when salesreturntype = 1 then totalgweight end',
            'salesreturnmakingfix' => 'case when salesreturntype = 1 then totalmaking end',
            'salesreturnfix' => 'case when salesreturntype = 2 then total end',
        ]);
        $collect('tbl_purchase_return', 'party', [
            'purchasereturnunfix' => 'case when purchasereturntype = 1 then totalpweight end',
            'purchasereturnunfixg' => 'case when purchasereturntype = 1 then totalgweight end',
            'purchasereturnmakingfix' => 'case when purchasereturntype = 1 then totalmaking end',
            'purchasereturnfix' => 'case when purchasereturntype = 2 then total end',
        ]);
        $collect('tbl_transaction_metal', 'party', [
            'payunfix' => 'case when type = 1 then pweight end',
            'payunfixg' => 'case when type = 1 then gweight end',
            'receiveunfix' => 'case when type = 2 then pweight end',
            'receiveunfixg' => 'case when type = 2 then gweight end',
        ]);
        $collect('tbl_transaction_metal', 'to_party', [
            'payunfix1' => 'case when type = 2 then pweight end',
            'payunfix1g' => 'case when type = 2 then gweight end',
            'receiveunfix1' => 'case when type = 1 then pweight end',
            'receiveunfix1g' => 'case when type = 1 then gweight end',
        ]);
        $collect('tbl_fix_metal', 'party', [
            'fixmetalunfix' => 'case when type = 0 then pweight end',
            'fixmetalunfix1' => 'case when type = 1 then pweight end',
            'fixmetalfix' => 'case when type = 0 then amount end',
            'fixmetalfix1' => 'case when type = 1 then amount end',
        ]);
        $collect('tbl_position', 'party', [
            'positionunfix' => 'case when type = 1 then quantity end',
            'positionunfixsell' => 'case when type = 2 then quantity end',
            'positionfix' => 'case when type = 1 then quantity * metalozrate * 3.674 end',
            'positionfixsell' => 'case when type = 2 then quantity * metalozrate * 3.674 end',
        ]);
        $collect('tbl_closed_position as t1', 't2.party', [
            'positionunfix1' => 'case when t2.type = 1 then t1.quantity end',
            'positionunfix1sell' => 'case when t2.type = 2 then t1.quantity end',
            'positionfix1' => 'case when t2.type = 1 then t1.quantity * t1.metalozrate * 3.674 end',
            'positionfix1sell' => 'case when t2.type = 2 then t1.quantity * t1.metalozrate * 3.674 end',
        ], fn ($q) => $q->join('tbl_position as t2', 't2.id', '=', 't1.positionid'), 't1.date');
        // scheme receipts only count once their tbl_scheme_details row has status 1
        $collect('tbl_transaction_currency as tc', 'tc.party', [
            'payfix' => 'case when tc.type = 1 then tc.amount end',
            'receivefix' => 'case when tc.type = 2 and tc.schemedetailsidpaid = 0 then tc.amount end',
            'schemebalance' => 'case when tc.type = 2 and tc.schemedetailsidpaid != 0 and sd.status = 1 then tc.amount end',
        ], fn ($q) => $q->leftJoin('tbl_scheme_details as sd', 'sd.id', '=', 'tc.schemedetailsidpaid'), 'tc.date');
        $collect('tbl_journal', 'to_account', ['journalin' => 'amount'], fn ($q) => $q->where('to_party', 1));
        // a Credit Party cheque (App\Support\ChequePayment) is owed to its party, like a Fix purchase bill
        $collect('tbl_expense', 'party', ['chequecredit' => 'case when payment_mode = '.ChequePayment::CREDIT_PARTY.' then total end']);
        $collect('tbl_journal', 'from_account', ['journalout' => 'amount'], fn ($q) => $q->where('from_party', 1));
        // a metal opening credits the shareholder in its "From" with what it brought in
        $collect('tbl_opening_details as od', 'o.from_party', [
            'openingunfix' => 'od.pweight',
            'openingunfixg' => 'od.gweight',
            'openingfix' => 'od.totalmaking',
        ], fn ($q) => $q->join('tbl_opening as o', 'o.id', '=', 'od.opening_id'), 'o.date');

        // a party or account opening takes the shareholder in its "From" the other way
        $openingsfrom = [];
        foreach (Party::openingsFrom($ids) as $opening) {
            $openingsfrom[$opening->shareholder]['metal'] = ($openingsfrom[$opening->shareholder]['metal'] ?? 0.0) + $opening->metal;
            $openingsfrom[$opening->shareholder]['money'] = ($openingsfrom[$opening->shareholder]['money'] ?? 0.0) + $opening->money;
        }

        $parties = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (DB::table('tbl_party')->whereIn('id', $chunk)->get() as $party) {
                $parties[(int) $party->id] = $party;
            }
        }
        $currencies = DB::table('tbl_currency')->get()->keyBy('id');

        $result = [];
        foreach ($ids as $partyid) {
            $party = $parties[$partyid] ?? null;
            $v = fn (string $alias): float => $sums[$partyid][$alias] ?? 0.0;

            $unfixopening = (float) ($party->metal_opening_balance ?? 0);
            if ((int) ($party->metal_opening_creditdebit ?? 0) === 0) {
                $unfixopening = -1 * $unfixopening;
            }
            $fixopening = (float) ($party->currency_opening_balance ?? 0);
            if ((int) ($party->currency_opening_creditdebit ?? 0) === 0) {
                $fixopening = -1 * $fixopening;
            }
            $unfixopening -= $openingsfrom[$partyid]['metal'] ?? 0.0;
            $fixopening -= $openingsfrom[$partyid]['money'] ?? 0.0;

            // ---- unfix (pure weight) balance ----
            $unfix_balance = $unfixopening
                + ($v('salesunfix') + $v('payunfix') + $v('payunfix1') + $v('fixmetalunfix') + $v('purchasereturnunfix') + ($v('positionunfix') * $OZ) + ($v('positionunfix1sell') * $OZ))
                - ($v('purchaseunfix') + $v('receiveunfix') + $v('receiveunfix1') + $v('salesreturnunfix') + $v('fixmetalunfix1') + ($v('positionunfix1') * $OZ) + ($v('positionunfixsell') * $OZ) + $v('openingunfix'));

            // ---- fix (currency) balance ----
            $fix_balance = $fixopening
                + ($v('salesmakingfix') + $v('salesfix') + $v('payfix') + $v('purchasereturnfix') + $v('purchasereturnmakingfix') + $v('fixmetalfix1') + $v('positionfix1') + $v('positionfixsell') + $v('journalin'))
                - ($v('purchasemakingfix') + $v('purchasefix') + $v('receivefix') + $v('fixmetalfix') + $v('positionfix') + $v('positionfix1sell') + $v('salesreturnfix') + $v('salesreturnmakingfix') + $v('schemebalance') + $v('journalout') + $v('openingfix') + $v('chequecredit'));

            // ---- unfix gross-weight balance ----
            // tbl_fix_metal has no gweight column; the legacy query failed silently
            // (PDO silent error mode) and contributed 0, so it is left out here.
            $unfix_balance_g = $unfixopening
                + ($v('salesunfixg') + $v('payunfixg') + $v('payunfix1g') + $v('purchasereturnunfixg'))
                - ($v('purchaseunfixg') + $v('receiveunfixg') + $v('receiveunfix1g') + $v('salesreturnunfixg') + $v('openingunfixg'));

            $currency = $currencies[(int) ($party->currency ?? 0)] ?? null;

            $result[$partyid] = [
                $party->party_name ?? '',
                $unfix_balance,
                $fix_balance,
                (int) ($currency->id ?? 0),
                $currency->currency_abbreviation ?? '',
                (float) ($currency->exchange_rate ?? 0),
                $unfix_balance_g,
            ];
        }

        return $result;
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

if (! function_exists('shopifyskuhandles')) {
    /**
     * SKU (first variant) => product handle of every Shopify product, for the "View" links of the
     * Sold Out by Vendor report. Fetching the whole catalogue page by page took several seconds
     * per report load, so the index is cached for 10 minutes.
     *
     * @return array<string, string>
     */
    function shopifyskuhandles(): array
    {
        return Cache::remember('shopify:sku-handles', 600, function (): array {
            $skuIndex = [];
            foreach (shopifyapicall('products.json')->products as $product) {
                $sku = trim((string) ($product->variants[0]->sku ?? '')); // Ensure no spaces
                if (! empty($sku)) {
                    $skuIndex[$sku] = (string) ($product->handle ?? '');
                }
            }

            return $skuIndex;
        });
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

        // A POSTED metal revaluation, the twelfth source — and the only one that is a DIFFERENCE
        // rather than a movement. Without it a re-weigh of non-barcoded stock would be invisible
        // here (it writes only the tbl_item_nonbarcode balance, which this helper never reads),
        // so every report built on this helper would keep showing the pre-revaluation weight
        // while the making beside it moved. Additive like the other eleven, and it cannot
        // double-count: nothing else that feeds this helper reads that table. Covered by
        // idx_metal_revaluation_details_item (item_id, branch). Barcoded lines are excluded —
        // those write tbl_item_barcode, which the barcoded half of every report reads directly.
        $revaluation = DB::table('tbl_metal_revaluation_details as d')
            ->join('tbl_metal_revaluation as r', 'r.id', '=', 'd.revaluation_id')
            ->where('d.item_id', $itemid)
            ->where('d.barcodeable', 2)
            ->where('r.status', 2);

        if (! $all) {
            $revaluation->where('d.branch', (int) $sessionbranch);
        }

        $revalued = $revaluation->selectRaw(
            'COALESCE(SUM(d.new_gweight - d.old_gweight), 0) AS tgweight,
             COALESCE(SUM(d.new_pweight - d.old_pweight), 0) AS tpweight,
             0 AS tquantity, 0 AS tcount'
        )->first();

        $add($revalued, 1);

        return [$quantity, $gweight, $pweight, $count >= 1 ? 'disabled' : ''];
    }
}

if (! function_exists('fetchnonbarcodemakingrate')) {
    /**
     * The making rate per gross gram of the non-barcoded stock of one item
     * (`tbl_item_nonbarcode.unitmaking`).
     *
     * An item + branch may hold several signed-delta balance rows, so this is the weighted average
     * SUM(unitmaking * rem_gweight) / SUM(rem_gweight) rather than "the first row's rate": an
     * average can never disagree with the SUM(unitmaking * rem_gweight) every report derives. It
     * equals the single stored rate whenever every row carries it, which is the post-condition
     * App\Services\MetalRevaluationWriter::post() guarantees.
     *
     * 0 when nothing is on hand, or when no document has yet given this stock a rate — which is
     * the figure every report printed for non-barcoded making before this column existed.
     *
     * Same branch sentinel as fetchavailabilitynonbarcodes(): 'branch' / null / '' / non-numeric
     * means every branch.
     */
    function fetchnonbarcodemakingrate(int|string $itemid, int|string|null $sessionbranch): float
    {
        $all = ($sessionbranch === 'branch' || $sessionbranch === null || $sessionbranch === '' || ! is_numeric($sessionbranch));

        $query = DB::table('tbl_item_nonbarcode')->where('item_id', (int) $itemid);

        if (! $all) {
            $query->where('branch', (int) $sessionbranch);
        }

        $row = $query->selectRaw('COALESCE(SUM(unitmaking * rem_gweight), 0) AS making,
                                  COALESCE(SUM(rem_gweight), 0) AS g')->first();

        $gweight = (float) ($row->g ?? 0);

        // No stock on hand means no rate — and a NEGATIVE aggregate weight (possible while
        // signed-delta rows are outstanding) would flip the sign of a perfectly good rate, so it
        // is treated the same way. A making rate is never negative either: the revaluation writer
        // refuses a typed negative rate and bulkRate() clamps at 0, so a document line carrying a
        // negative making must not be able to turn stock making negative through this helper
        // (there is real data with unitmaking = -496 on a purchase line). Both cases report 0,
        // which is exactly the figure every report showed before this column existed.
        if ($gweight <= 0.0) {
            return 0.0;
        }

        return max(0.0, (float) $row->making / $gweight);
    }
}

if (! function_exists('nonbarcode_blend_rate')) {
    /**
     * Blend an incoming making rate into the stored rate of non-barcoded stock, for a stock IN.
     *
     * Weight is additive, a rate is not: stock arriving at a different making charge has to be
     * blended into what is already on hand, so `tbl_item_nonbarcode.unitmaking` is a moving
     * average of the making VALUE (which IS additive) over the weight:
     *
     *     (unitmaking * rem_gweight + inGweight * inUnitmaking) / (rem_gweight + inGweight)
     *
     * This runs as its OWN statement, BEFORE the caller's `rem_* += delta` update — the same house
     * rule that re-derives barcoded `pweight` with a second statement
     * (MetalRevaluationWriter::post(), PrintBatch::save()). It has to be separate, and it has to be
     * first: MySQL evaluates UPDATE assignments left to right, so folding this into the caller's
     * array would make the result depend on whether `unitmaking` happens to be listed before
     * `rem_gweight` — a silent valuation error with no symptom. Keeping it a statement of its own
     * leaves every existing stock-movement statement in the app byte-identical.
     *
     * A stock OUT does not call this at all: stock leaves at the prevailing rate, so the rate is
     * simply left alone. Undoing a stock OUT (editing or deleting a sale or a purchase return)
     * does not call it either: the grams come back at the rate they left at. Blending in the
     * line's own making would book a price agreed with the party (a sale's making charge) as
     * the stock's cost. The INSERT branch of the legacy signed-delta rule does not call it either
     * — there is no row to blend with, so the new row carries the incoming rate for an IN, or
     * fetchnonbarcodemakingrate() for an OUT.
     *
     * Known approximation: reversing a stock IN (an edit or a delete) is applied as an OUT, so it
     * removes value at the current average rather than un-weighting the original contribution.
     * Un-weighting is not recoverable once other stock has arrived, and the legacy delta rule has
     * the same property for weight.
     */
    function nonbarcode_blend_rate(int|string $itemid, int|string $branch, float $inGweight, float $inUnitmaking): void
    {
        if ($inGweight == 0.0) {
            return;
        }

        // GREATEST(0, ...) because a making rate is never negative: the revaluation writer refuses
        // a typed negative rate and bulkRate() clamps the same way, and there is real data with
        // unitmaking = -496 on a purchase line. The denominator test is <= 0, not = 0: a
        // non-positive total weight would otherwise flip the sign of the blended rate.
        DB::table('tbl_item_nonbarcode')
            ->where('item_id', (int) $itemid)
            ->where('branch', (int) $branch)
            ->update(['unitmaking' => DB::raw('CASE WHEN (rem_gweight + ('.$inGweight.')) <= 0 THEN 0
                ELSE GREATEST(0, (unitmaking * rem_gweight + ('.($inGweight * $inUnitmaking).'))
                     / (rem_gweight + ('.$inGweight.'))) END')]);
    }
}

if (! function_exists('validatedeleteparty')) {
    function validatedeleteparty(int|string $partyid): bool
    {
        // a default shareholder can be edited but never deleted
        return (bool) DB::table('tbl_party')->where('id', (int) $partyid)->value('is_system') || partyhasrecords($partyid);
    }
}

if (! function_exists('partyhasrecords')) {
    /** The party is named on a document. */
    function partyhasrecords(int|string $partyid): bool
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
            ['tbl_sold_metal_fixing', 'party'], ['tbl_position', 'party'], ['tbl_opening', 'from_party'],
            ['tbl_party', 'opening_from_party'], ['tbl_account', 'opening_from_party'],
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

if (! function_exists('captureMetalRevaluationState')) {
    function captureMetalRevaluationState(int|string $revaluationId): ?array
    {
        return MetalRevaluationAuditService::captureState($revaluationId);
    }
}

if (! function_exists('recordMetalRevaluationAudit')) {
    function recordMetalRevaluationAudit(int|string $revaluationId, string $action, int|string $userId, ?array $before = null): void
    {
        MetalRevaluationAuditService::record($revaluationId, $action, $userId, $before);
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

if (! function_exists('captureTransferMetalState')) {
    function captureTransferMetalState(int|string $transferId): ?array
    {
        return TransferMetalAuditService::captureState($transferId);
    }
}

if (! function_exists('recordTransferMetalAudit')) {
    function recordTransferMetalAudit(int|string $transferId, string $action, int|string $userId, ?array $before = null): void
    {
        TransferMetalAuditService::record($transferId, $action, $userId, $before);
    }
}

if (! function_exists('captureLocationChangeState')) {
    function captureLocationChangeState(int|string $batch): ?array
    {
        return LocationChangeAuditService::captureState($batch);
    }
}

if (! function_exists('recordLocationChangeAudit')) {
    function recordLocationChangeAudit(int|string $batch, string $action, int|string $userId, ?array $before = null): void
    {
        LocationChangeAuditService::record($batch, $action, $userId, $before);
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
