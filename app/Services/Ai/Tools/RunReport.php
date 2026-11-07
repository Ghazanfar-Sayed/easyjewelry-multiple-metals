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
use App\Services\TradingProfitService;
use App\Services\TrialBalanceService;
use App\Services\VatRegisterService;
use App\Support\LegacyAccess;
use RuntimeException;

/**
 * The software's own reports, computed by the same services the report pages use, so the
 * accounting rules (Fix / Unfix, VAT-free amounts, base currency, FIFO) are applied exactly as on
 * screen. Every table of the report is saved as a result.
 */
class RunReport extends Tool
{
    /** report => what it is (the model reads this list) */
    public const REPORTS = [
        'profit_and_loss' => 'Profit & Loss Statement: sell / buy sides, gross and net profit, expenses, other income, exchange and revaluation gains',
        'fifo_profit' => 'FIFO profit of sold stock',
        'trial_balance' => 'trial balance of every account',
        'metal_ledger' => 'metal (gold) ledger: in / out / balance by sheet',
        'party_balances' => 'metal and currency balance of every customer / supplier up to "to" (whole period)',
        'account_balances' => 'balance of every account in the period',
        'stock_aging' => 'barcoded pieces in stock and how long they have been in stock (today)',
        'branch_stock' => 'stock per item of ONE branch (today; branch required)',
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
        'stock_aging' => ['stockaging'], 'branch_stock' => ['branch'],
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

        return 'Run one of the software\'s built-in reports (the same figures as the report pages). Prefer it to SQL for balances, profit, VAT and stock. Each table of the report is saved as a result id. Reports: '.implode('; ', $list).'.';
    }

    protected function properties(): array
    {
        return [
            'report' => ['type' => 'string', 'enum' => array_keys(self::REPORTS)],
            ...self::periodProperties(),
            'karat' => ['type' => 'string', 'description' => 'filter for sales_by_item / *_by_month / stock_by_supplier, e.g. "22K"; "" = all'],
            'show_zero' => ['type' => 'boolean', 'description' => 'include zero balances / items (balances, branch_stock)'],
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

        $sales = fn () => new SalesAnalysisService;
        $purchases = fn () => new PurchaseAnalysisService;

        $data = match ($report) {
            'profit_and_loss' => (new TradingProfitService)->summary($from, $to, $branch),
            'fifo_profit' => (new FifoProfitService)->summary($from, $to, $branch),
            'trial_balance' => (new TrialBalanceService)->build($from, $to, $branch),
            'metal_ledger' => (new MetalLedgerService)->build(\App\Support\Metal::GOLD, $from, $to, $branch),
            'party_balances' => PartyBalances::rows($to, $showZero),
            'account_balances' => AccountBalances::rows($from, $to, $showZero),
            'stock_aging' => StockAging::build(),
            'branch_stock' => $branch !== null ? BranchStock::build($branch, $showZero) : throw new RuntimeException('branch_stock needs a branch id.'),
            'sales_by_supplier' => $sales()->bySupplier($from, $to, $branch),
            'sales_by_purity' => $sales()->byPurity($from, $to, $branch),
            'sales_by_item' => $sales()->byItem($from, $to, $branch, null, $karat),
            'sales_by_month' => $sales()->byMonth($from, $to, $branch, null, $karat),
            'sales_by_party' => $sales()->byParty($from, $to, $branch),
            'sales_by_party_type' => $sales()->byPartyType($from, $to, $branch),
            'sales_by_nationality' => $sales()->byNationality($from, $to, $branch),
            'sales_by_document' => $sales()->byDocument($from, $to, $branch),
            'purchases_by_supplier' => $purchases()->bySupplier($from, $to, $branch),
            'purchases_by_purity' => $purchases()->byPurity($from, $to, $branch),
            'purchases_by_item' => $purchases()->byItem($from, $to, $branch, null, $karat),
            'purchases_by_month' => $purchases()->byMonth($from, $to, $branch, null, $karat),
            'purchases_by_party' => $purchases()->byParty($from, $to, $branch),
            'purchases_by_document' => $purchases()->byDocument($from, $to, $branch),
            'stock_by_supplier' => $purchases()->stockBySupplier($branch, $karat),
            'vat_by_code' => (new VatRegisterService)->byVatCode($from, $to, $branch),
            'vat_zero_rated' => (new VatRegisterService)->zeroRated($from, $to, $branch),
            'vat_expenses' => (new VatRegisterService)->expenses($from, $to, $branch),
            default => $this->daily($report, $from, $to, $branch),
        };

        $tables = array_values(array_filter(Tabular::from($data), fn ($t) => $t['columns'] !== []));
        if ($tables === []) {
            return "The $report report has no data for $from to $to.";
        }

        $title = str_replace('_', ' ', ucfirst($report)).' '.$from.' to '.$to.($branch !== null ? ' (branch '.fetchbranchname($branch).')' : '');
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

    private function daily(string $report, string $from, string $to, ?int $branch): array
    {
        $class = 'App\\Filament\\Pages\\DailyReport\\'.(self::DAILY[$report] ?? '');
        if (! class_exists($class)) {
            throw new RuntimeException("Unknown report \"$report\".");
        }

        return $class::rows([$from, $to], $branch ?? DailyReport::branch([]));
    }
}
