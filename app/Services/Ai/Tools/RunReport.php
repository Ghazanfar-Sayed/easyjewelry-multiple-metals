<?php

namespace App\Services\Ai\Tools;

use App\Filament\Pages\BranchStock;
use App\Filament\Pages\DailyReport;
use App\Filament\Pages\Reports\AccountBalances;
use App\Filament\Pages\Reports\PartyBalances;
use App\Filament\Pages\Reports\StockAging;
use App\Services\Ai\ResultStore;
use App\Services\Ai\Tabular;
use App\Services\FifoProfitService;
use App\Services\MetalLedgerService;
use App\Services\PurchaseAnalysisService;
use App\Services\SalesAnalysisService;
use App\Services\StockLedgerService;
use App\Services\TradeAnalysis;
use App\Services\TradingProfitService;
use App\Services\TrialBalanceService;
use App\Services\VatRegisterService;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\MetalTabs;
use RuntimeException;

/**
 * The software's own reports, computed by the same services the report pages use, so the
 * accounting rules (Fix / Unfix, VAT-free amounts, base currency, FIFO) are applied exactly as on
 * screen. Every table of the report is saved as a result.
 *
 * Metal types: the reports that show grams (METAL_REPORTS) take an optional metal (a name or id of
 * Metal::options()). Given, the report is that metal's (its tab on the page). Not given, where more
 * than one metal applies the grams come back as one block per metal — never added across metals —
 * and a party / sales / purchase report's money once more on its own "All metals" block where the
 * page has that tab; a branch trading one metal gets the report exactly as before.
 */
class RunReport extends Tool
{
    /** report => what it is (the model reads this list) */
    public const REPORTS = [
        'profit_and_loss' => 'Profit & Loss Statement: sell / buy sides, gross and net profit, expenses, other income, exchange and revaluation gains',
        'fifo_profit' => 'FIFO profit of sold stock',
        'trial_balance' => 'trial balance of every account',
        'metal_ledger' => 'metal ledger: physical metal and the parties\' metal account, in / out / balance in pure grams, one block per metal (or only the metal given)',
        'party_balances' => 'metal and currency balance of every customer / supplier up to "to" (whole period)',
        'account_balances' => 'balance of every account in the period',
        'stock_aging' => 'barcoded pieces in stock and how long they have been in stock (today)',
        'branch_stock' => 'stock per item of ONE branch (today; branch required)',
        'stock_ledger' => 'stock opening / in / out / closing per item and barcode in the period (quantity, grams, value)',
        'sales_by_supplier' => 'sales by the supplier the piece came from', 'sales_by_purity' => 'sales by karat',
        'sales_by_item' => 'sales by item', 'sales_by_month' => 'sales per month', 'sales_by_party' => 'sales by customer',
        'sales_by_party_type' => 'sales by customer type', 'sales_by_nationality' => 'sales by customer nationality',
        'sales_by_document' => 'one row per sales invoice',
        'purchases_by_supplier' => 'purchases by supplier', 'purchases_by_purity' => 'purchases by karat',
        'purchases_by_item' => 'purchases by item', 'purchases_by_month' => 'purchases per month',
        'purchases_by_party' => 'purchases by supplier party', 'purchases_by_document' => 'one row per purchase bill',
        'stock_by_supplier' => 'stock in hand by supplier (today)',
        'vat_by_code' => 'VAT by VAT code', 'vat_zero_rated' => 'zero-rated sales', 'vat_expenses' => 'VAT on expenses',
        'daily_sales' => 'sales invoices list (daily report section)', 'daily_purchases' => 'purchase bills list',
        'daily_sales_returns' => 'sales returns list', 'daily_purchase_returns' => 'purchase returns list',
        'daily_received' => 'money received', 'daily_paid' => 'money paid', 'daily_cheques' => 'cheques / expenses',
        'daily_journals' => 'journals', 'daily_bank_transfers' => 'bank transfers', 'daily_exchanges' => 'metal exchanges',
        'daily_fixings' => 'metal fixings', 'daily_metal_transactions' => 'metal transactions',
        'daily_revaluations' => 'metal revaluations',
    ];

    /**
     * report => the report pages it mirrors: the user's role must be allowed one of them
     * (LegacyAccess::allows), so the assistant shows nobody a figure their own screens would not.
     */
    public const PAGES = [
        'profit_and_loss' => ['tradingprofitandloss'], 'fifo_profit' => ['profitandlosssheet'],
        'trial_balance' => ['trialbalance'], 'metal_ledger' => ['profitandlosssheet', 'trialbalance'],
        'party_balances' => ['partybalances'], 'account_balances' => ['accountbalances'],
        'stock_aging' => ['stockaging'], 'branch_stock' => ['branch'], 'stock_ledger' => ['stockledger'],
        'sales_by_supplier' => ['salesreportbysupplier'], 'sales_by_purity' => ['salesreportbypurity'],
        'sales_by_item' => ['salesreportbyitem'], 'sales_by_month' => ['salesreportbymonth'],
        'sales_by_party' => ['salesreportbyparty'], 'sales_by_party_type' => ['salesreportbycustomertype'],
        'sales_by_nationality' => ['salesreportbynationality'], 'sales_by_document' => ['salesreportbyparty', 'salesreportbybranch'],
        'purchases_by_supplier' => ['purchasereportbysupplier'], 'purchases_by_purity' => ['purchasereportbypurity'],
        'purchases_by_item' => ['purchasereportbyitem'], 'purchases_by_month' => ['purchasereportbymonth'],
        'purchases_by_party' => ['purchasereportbyparty'], 'purchases_by_document' => ['purchasereportbyparty', 'purchasereportbybranch'],
        'stock_by_supplier' => ['purchasereportbysupplier'],
        'vat_by_code' => ['vatreport'], 'vat_zero_rated' => ['vatreport'], 'vat_expenses' => ['vatreport'],
    ];

    /** The reports that show grams: they take the metal argument and never add grams of different metals. */
    public const METAL_REPORTS = [
        'metal_ledger', 'party_balances', 'stock_aging', 'branch_stock', 'stock_ledger',
        'sales_by_supplier', 'sales_by_purity', 'sales_by_item', 'sales_by_month', 'sales_by_party', 'sales_by_party_type',
        'sales_by_nationality', 'sales_by_document',
        'purchases_by_supplier', 'purchases_by_purity', 'purchases_by_item', 'purchases_by_month', 'purchases_by_party',
        'purchases_by_document', 'stock_by_supplier',
        'daily_sales', 'daily_purchases', 'daily_sales_returns', 'daily_purchase_returns', 'daily_exchanges',
        'daily_fixings', 'daily_metal_transactions', 'daily_revaluations',
    ];

    /** The sales / purchase reports whose page has an "All metals" tab (money only, no grams). */
    private const MONEY_TAB = [
        'sales_by_supplier', 'sales_by_purity', 'sales_by_item', 'sales_by_month', 'sales_by_party', 'sales_by_party_type',
        'sales_by_nationality', 'sales_by_document',
        'purchases_by_supplier', 'purchases_by_purity', 'purchases_by_item', 'purchases_by_month', 'purchases_by_party',
        'purchases_by_document', 'stock_by_supplier',
    ];

    /** Whether the current user may run $report (the daily-report sections need the daily report). */
    public static function allowed(string $report): bool
    {
        return LegacyAccess::allows(self::PAGES[$report] ?? (str_starts_with($report, 'daily_') ? ['dailyreport'] : ['__none__']));
    }

    private const DAILY = [
        'daily_sales' => 'Sales', 'daily_purchases' => 'Purchases', 'daily_sales_returns' => 'SalesReturns',
        'daily_purchase_returns' => 'PurchaseReturns', 'daily_received' => 'Received', 'daily_paid' => 'Paid',
        'daily_cheques' => 'Cheques', 'daily_journals' => 'Journals', 'daily_bank_transfers' => 'BankTransfers',
        'daily_exchanges' => 'Exchanges', 'daily_fixings' => 'Fixings', 'daily_metal_transactions' => 'MetalTransactions',
        'daily_revaluations' => 'Revaluations',
    ];

    public function name(): string
    {
        return 'run_report';
    }

    public function description(): string
    {
        $list = [];
        foreach (self::REPORTS as $name => $what) {
            $list[] = $name.': '.$what;
        }

        return 'Run one of the software\'s built-in reports (the same figures as the report pages). Prefer it to SQL for balances, profit, VAT and stock. Each table of the report is saved as a result id. Grams of different metals (Gold, Silver …) are never added together: without "metal", a report that shows grams returns one block per metal (named after it), and its money also once for all metals. Reports: '.implode('; ', $list).'.';
    }

    protected function properties(): array
    {
        return [
            'report' => ['type' => 'string', 'enum' => array_keys(self::REPORTS)],
            ...self::periodProperties(),
            'karat' => ['type' => 'string', 'description' => 'filter for sales_by_item / *_by_month / stock_by_supplier, e.g. "22K"; "" = all'],
            'show_zero' => ['type' => 'boolean', 'description' => 'include zero balances / items (balances, branch_stock)'],
            'metal' => [
                'type' => 'string',
                'enum' => self::metalChoices(),
                'description' => 'only this metal (name or tbl_metal_type id: '.self::metalList().') for the reports that show grams ('.implode(', ', self::METAL_REPORTS).'); "" = every metal, one block per metal',
            ],
        ];
    }

    public function status(array $input): string
    {
        return 'Running the '.str_replace('_', ' ', (string) ($input['report'] ?? 'report')).' report…';
    }

    public function run(array $input, ToolContext $context): string
    {
        $report = (string) ($input['report'] ?? '');
        if (! isset(self::REPORTS[$report])) {
            throw new RuntimeException("Unknown report \"$report\".");
        }
        if (! self::allowed($report)) {
            throw new RuntimeException("This user's role may not open the $report report. Tell the user to ask an admin for that report page.");
        }
        [$from, $to] = $context->period($input['from'] ?? null, $input['to'] ?? null);
        $branch = $context->branch(isset($input['branch']) ? (int) $input['branch'] : null);
        $karat = isset($input['karat']) && $input['karat'] !== '' ? (string) $input['karat'] : null;
        $showZero = (bool) ($input['show_zero'] ?? false);
        $metal = in_array($report, self::METAL_REPORTS, true) ? self::metal($input['metal'] ?? null) : null;

        if ($report === 'branch_stock' && $branch === null) {
            throw new RuntimeException('branch_stock needs a branch id.');
        }

        $data = $this->build($report, $from, $to, $branch, $karat, $showZero, $metal);

        $tables = array_values(array_filter(Tabular::from($data), fn ($t) => $t['columns'] !== []));
        if ($tables === []) {
            return "The $report report has no data for $from to $to.";
        }

        $title = str_replace('_', ' ', ucfirst($report)).($metal !== null ? ' — '.Metal::label($metal) : '').' '.$from.' to '.$to.($branch !== null ? ' (branch '.fetchbranchname($branch).')' : '');
        $out = [];
        foreach (array_slice($tables, 0, 6) as $table) {
            $result = $context->results->put($title.' — '.$table['name'], 'report:'.$report, $table['columns'], array_slice($table['rows'], 0, (int) config('ai.limits.max_rows')), count($table['rows']) > (int) config('ai.limits.max_rows'));
            $out[] = ResultStore::preview($result, count($tables) > 2 ? 10 : null);
        }
        if (count($tables) > 6) {
            $out[] = (count($tables) - 6).' smaller tables of this report were left out.';
        }

        return implode("\n\n", $out);
    }

    /**
     * The report's data. A report that shows grams, without a metal and where more than one metal
     * applies: one block per metal (named after it), after the "All metals" money block where the page
     * has one; the daily sections already split their grams per metal on every row.
     */
    private function build(string $report, string $from, string $to, ?int $branch, ?string $karat, bool $showZero, ?int $metal): array
    {
        if (! in_array($report, self::METAL_REPORTS, true) || str_starts_with($report, 'daily_')) {
            return $this->one($report, $from, $to, $branch, $karat, $showZero, $metal);
        }

        if ($metal !== null) {
            return $this->one($report, $from, $to, $branch, $karat, $showZero, $metal);
        }

        $metals = Metal::options($branch ?? Legacy::sessionBranch());
        if (count($metals) < 2) {
            // one metal: the report as it always was (the metal ledger needs that metal)
            return $this->one($report, $from, $to, $branch, $karat, $showZero, $report === 'metal_ledger' ? (int) array_key_first($metals ?: [Metal::GOLD => '']) : null);
        }

        $blocks = [];
        if (in_array($report, self::MONEY_TAB, true) || $report === 'party_balances') {
            $blocks[MetalTabs::ALL_LABEL.' (money only)'] = self::block(self::withoutGrams($this->one($report, $from, $to, $branch, $karat, $showZero, null, all: true)));
        }
        foreach ($metals as $id => $name) {
            $data = $this->one($report, $from, $to, $branch, $karat, $showZero, $id);
            if ($report === 'metal_ledger' || ! self::isEmpty($data)) {
                $blocks[$name] = self::block($data);
            }
        }

        return $blocks;
    }

    /** One run of a report: of one metal, or (null) of every metal as the page's "All metals". */
    private function one(string $report, string $from, string $to, ?int $branch, ?string $karat, bool $showZero, ?int $metal, bool $all = false): array
    {
        $sales = fn () => new SalesAnalysisService;
        $purchases = fn () => new PurchaseAnalysisService;

        return match ($report) {
            'profit_and_loss' => (new TradingProfitService)->summary($from, $to, $branch),
            'fifo_profit' => (new FifoProfitService)->summary($from, $to, $branch),
            'trial_balance' => (new TrialBalanceService)->build($from, $to, $branch),
            'metal_ledger' => self::ledger((new MetalLedgerService)->build($metal ?? Metal::GOLD, $from, $to, $branch)),
            'party_balances' => PartyBalances::rows($to, $showZero, $metal !== null || $all
                ? MetalTabs::make(Legacy::sessionBranch(), $metal !== null ? MetalTabs::key($metal) : MetalTabs::ALL, true)
                : null),
            'account_balances' => AccountBalances::rows($from, $to, $showZero),
            'stock_aging' => StockAging::build($metal),
            'branch_stock' => BranchStock::build((int) $branch, $showZero, $metal),
            'stock_ledger' => self::stockLedger((new StockLedgerService)->summary($from, $to, $branch, ['metal' => $metal, 'karat' => $karat])),
            'sales_by_supplier' => $sales()->bySupplier($from, $to, $branch, $metal),
            'sales_by_purity' => $sales()->byPurity($from, $to, $branch, $metal),
            'sales_by_item' => $sales()->byItem($from, $to, $branch, null, $karat, $metal),
            'sales_by_month' => $sales()->byMonth($from, $to, $branch, null, $karat, metal: $metal),
            'sales_by_party' => $sales()->byParty($from, $to, $branch, metal: $metal),
            'sales_by_party_type' => $sales()->byPartyType($from, $to, $branch, $metal),
            'sales_by_nationality' => $sales()->byNationality($from, $to, $branch, $metal),
            'sales_by_document' => $sales()->byDocument($from, $to, $branch, metal: $metal),
            'purchases_by_supplier' => $purchases()->bySupplier($from, $to, $branch, $metal),
            'purchases_by_purity' => $purchases()->byPurity($from, $to, $branch, $metal),
            'purchases_by_item' => $purchases()->byItem($from, $to, $branch, null, $karat, $metal),
            'purchases_by_month' => $purchases()->byMonth($from, $to, $branch, null, $karat, metal: $metal),
            'purchases_by_party' => $purchases()->byParty($from, $to, $branch, metal: $metal),
            'purchases_by_document' => $purchases()->byDocument($from, $to, $branch, metal: $metal),
            'stock_by_supplier' => $purchases()->stockBySupplier($branch, $karat, $metal),
            'vat_by_code' => (new VatRegisterService)->byVatCode($from, $to, $branch),
            'vat_zero_rated' => (new VatRegisterService)->zeroRated($from, $to, $branch),
            'vat_expenses' => (new VatRegisterService)->expenses($from, $to, $branch),
            default => $this->daily($report, $from, $to, $branch, $metal),
        };
    }

    private function daily(string $report, string $from, string $to, ?int $branch, ?int $metal = null): array
    {
        $class = 'App\\Filament\\Pages\\DailyReport\\'.(self::DAILY[$report] ?? '');
        if (! class_exists($class)) {
            throw new RuntimeException("Unknown report \"$report\".");
        }

        return $class::rows([$from, $to], $branch ?? DailyReport::branch([]), $metal);
    }

    /**
     * The metal argument as a metal type id: a name (any case) or an id of Metal::options(); null
     * for none / "".
     */
    public static function metal(mixed $value): ?int
    {
        if ($value === null || $value === '' || $value === 0 || $value === '0') {
            return null;
        }

        foreach (Metal::options() as $id => $name) {
            if ((is_numeric($value) && (int) $value === $id) || (is_string($value) && mb_strtolower(trim($value)) === mb_strtolower($name))) {
                return $id;
            }
        }

        throw new RuntimeException('Unknown metal "'.$value.'". Metals: '.self::metalList().'.');
    }

    /** @return list<string> every metal's name and id, for the tool schema's enum */
    private static function metalChoices(): array
    {
        $choices = [''];
        foreach (Metal::options() as $id => $name) {
            $choices[] = $name;
            $choices[] = (string) $id;
        }

        return array_values(array_unique($choices));
    }

    private static function metalList(): string
    {
        $list = [];
        foreach (Metal::options() as $id => $name) {
            $list[] = $name.' = '.$id;
        }

        return implode(', ', $list);
    }

    /** A metal ledger without the internals the model does not need (links, raw sides). */
    private static function ledger(array $ledger): array
    {
        $ledger['rows'] = array_map(fn (array $row) => [
            'date' => $row['date'] ?? 'opening',
            'type' => $row['type'],
            'number' => $row['kind'] === 'opening' ? null : $row['id'],
            'reference' => $row['reference'],
            'party' => $row['party_name'],
            'note' => $row['note'],
            'metal_in_g' => $row['physical_in'], 'metal_out_g' => $row['physical_out'], 'metal_balance_g' => $row['physical_balance'],
            'party_in_g' => $row['party_in'], 'party_out_g' => $row['party_out'], 'party_balance_g' => $row['party_balance'],
        ] + ($ledger['purity_difference']['shown'] ? ['purity_difference_g' => $row['purity']] : []), $ledger['rows']);
        unset($ledger['metal']);

        return $ledger;
    }

    /** The stock ledger's rows flattened (opening / in / out / closing of each figure as columns). */
    private static function stockLedger(array $summary): array
    {
        $rows = [];
        foreach ($summary['rows'] as $row) {
            $flat = ['item_code' => $row['item_code'], 'karat' => $row['karat'], 'barcode' => $row['barcode'], 'description' => $row['description'], 'status' => $row['status']];
            foreach (['opening', 'in', 'out', 'closing'] as $bucket) {
                foreach (StockLedgerService::METRICS as $metric) {
                    $flat[$bucket.'_'.$metric] = round((float) ($row[$bucket][$metric] ?? 0), 3);
                }
            }
            $rows[] = $flat;
        }

        $totals = [];
        foreach (['opening', 'in', 'out', 'closing'] as $bucket) {
            foreach (StockLedgerService::METRICS as $metric) {
                $totals[$bucket.'_'.$metric] = round((float) ($summary['totals']['all'][$bucket][$metric] ?? 0), 3);
            }
        }

        return ['branch' => $summary['branch'], 'rows' => $rows, 'totals' => $totals];
    }

    /** The "All metals" block: the money of a report, its gram figures left out (they would mix metals). */
    private static function withoutGrams(mixed $data): mixed
    {
        if (! is_array($data)) {
            return $data;
        }

        $out = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && (in_array($key, TradeAnalysis::GRAM_FIGURES, true) || $key === 'metal')) {
                continue;
            }
            $out[$key] = self::withoutGrams($value);
        }

        return $out;
    }

    /**
     * A metal's block: its scalar figures (label, period …) under "about", so Tabular reads the blocks
     * as sections named after their metal, not as the rows of one table.
     */
    private static function block(array $data): array
    {
        if (array_is_list($data)) {
            return $data;
        }

        $about = array_filter($data, fn ($v) => is_scalar($v) || $v === null);

        return $about === [] ? $data : ['about' => $about] + array_diff_key($data, $about);
    }

    /** A report run without anything in it (no rows / groups). */
    private static function isEmpty(array $data): bool
    {
        if ($data === []) {
            return true;
        }
        foreach (['rows', 'groups'] as $key) {
            if (array_key_exists($key, $data)) {
                return $data[$key] === [];
            }
        }

        return array_is_list($data) && array_filter($data, fn ($row) => ! ($row['_total'] ?? false)) === [];
    }
}
