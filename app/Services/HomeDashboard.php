<?php

namespace App\Services;

use App\Filament\Pages\BranchStock;
use App\Filament\Pages\DailyReport;
use App\Filament\Pages\Reports\AccountStatement;
use App\Filament\Pages\Reports\ChartOfAccounts;
use App\Filament\Pages\Reports\CorporateTax;
use App\Filament\Pages\SystemAlerts as SystemAlertsPage;
use App\Filament\Resources\Bills\BillResource;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Items\ItemResource;
use App\Filament\Resources\Reminders\ReminderResource;
use App\Filament\Resources\SalesReturns\SalesReturnResource;
use App\Filament\Resources\TransactionCurrencies\TransactionCurrencyResource;
use App\Models\Account;
use App\Support\BalanceCache;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\QuickActions;
use Illuminate\Support\Facades\DB;

/**
 * The Insights tab next to the home page of both UIs (QuickBooks Desktop's "Home Page | Insights"):
 * four widgets. The Classic /insights loads each widget over AJAX (Pages\HomeController::widget),
 * the panel's Insights page through lazy widgets (App\Filament\Widgets\Home);
 * both render the same partials (resources/views/home/widgets) from the arrays built here.
 *
 * Nothing here computes a balance or a stock figure of its own:
 *  - Cash & bank: fetchaccountbal() of every Bank and Cash account (Account::MONEY_TYPES), converted to the base currency exactly like the Balance Sheet's "Bank Balance"
 *    and "Cash Balance" lines (the rate rounded to amount_accuracy first);
 *  - Gold rate & stock: App\Services\MetalRates and BranchStock::build() (the stock page: barcodes
 *    available = 0, fetchavailabilitynonbarcodes() for the rest), branch by branch; with more than one
 *    metal traded it is "Metal rates & stock" (title()): a rate line and a stock row per metal, each
 *    valued by Metal::value() (Gold by its karat rate, any other metal by its own rate per pure gram),
 *    the values added up in money and the grams of different metals never;
 *  - Today's activity: the documents the Daily Report lists for today, with its totals (stored
 *    exchange rate; current rate for receipts / payments, as there);
 *  - Alerts & reminders: SystemAlerts, UpcomingReminders and CorporateTaxService.
 *
 * Branch rule of the reports: a user with a branch sees that branch only; a user of every branch
 * picks one, 0 meaning all.
 */
class HomeDashboard
{
    public const WIDGETS = [
        'cash' => 'Cash & bank',
        'stock' => 'Gold rate & stock',
        'activity' => "Today's activity",
        'alerts' => 'Alerts & reminders',
    ];

    /** How far ahead a reminder counts as due on the home page. */
    public const REMINDER_DAYS = 7;

    public const LATEST = 10;

    /**
     * The documents of "Today's activity": label, singular, table, amount column, Classic view page,
     * Filament resource, tbl_transaction_currency type.
     */
    private const DOCUMENTS = [
        'sales' => ['Sales invoices', 'Invoice', 'tbl_invoice', 'total', 'viewinvoice', InvoiceResource::class, null],
        'receipts' => ['Receipts from customers', 'Receipt', 'tbl_transaction_currency', 'amount', 'viewtransactionc', TransactionCurrencyResource::class, 2],
        'purchases' => ['Purchase bills', 'Bill', 'tbl_bill', 'total', 'viewbill', BillResource::class, null],
        'payments' => ['Payments to suppliers', 'Payment', 'tbl_transaction_currency', 'amount', 'viewtransactionc', TransactionCurrencyResource::class, 1],
        'expenses' => ['Expenses / cheques', 'Expense', 'tbl_expense_main', 'total', 'viewexpense', ExpenseResource::class, null],
        'salesreturns' => ['Sales returns', 'Sales return', 'tbl_sales_return', 'total', 'viewsalesreturn', SalesReturnResource::class, null],
    ];

    public function __construct(public readonly string $ui = QuickActions::CLASSIC) {}

    // ------------------------------------------------------------------ access

    /** May the user see this widget? The permission of the page it summarises, the same in both UIs. */
    public static function canSee(string $widget): bool
    {
        return match ($widget) {
            'cash' => LegacyAccess::allows('chartofaccounts'),
            'stock' => LegacyAccess::allows('branch'),
            'activity' => LegacyAccess::allows('dailyreport'),
            'alerts' => SystemAlerts::visible() || LegacyAccess::allows(['viewreminders', 'vatreport']),
            default => false,
        };
    }

    /**
     * The widgets the user may see, key => title (title(): the stock card names the metals of the
     * branch shown — $branch, else the one asked for on this request, as branch() reads it).
     *
     * @return array<string, string>
     */
    public static function visibleWidgets(?int $branch = null): array
    {
        $branch ??= self::branch(request()->query('branch'));
        $titles = [];

        foreach (array_keys(self::WIDGETS) as $key) {
            if (self::canSee($key)) {
                $titles[$key] = self::title($key, $branch);
            }
        }

        return $titles;
    }

    /** A widget's title: "Gold rate & stock" becomes "Metal rates & stock" when the branch shown trades more than Gold. */
    public static function title(string $widget, int $branch): string
    {
        if ($widget === 'stock' && self::tradedMetals($branch) !== [Metal::GOLD]) {
            return 'Metal rates & stock';
        }

        return self::WIDGETS[$widget];
    }

    /**
     * The metals the branch shown trades (Metal::forBranch()), Gold first; for all branches (0) the
     * metals of every branch the user sees.
     *
     * @return list<int>
     */
    public static function tradedMetals(int $branch): array
    {
        $ids = $branch !== 0 ? [$branch] : array_keys(self::branchOptions());
        $traded = [];
        foreach ($ids as $id) {
            foreach (Metal::forBranch((int) $id) ?? [] as $metal) {
                $traded[$metal] = true;
            }
        }

        // Metal::options() is Gold first, then by name
        $metals = array_values(array_filter(array_keys(Metal::options()), fn (int $metal) => isset($traded[$metal])));

        return $metals === [] ? [Metal::GOLD] : $metals;
    }

    /** Only a user of every branch picks one. */
    public static function canPickBranch(): bool
    {
        return Legacy::branch() === 0;
    }

    /** The branch the widgets show: the user's own, or the picked one (0 = all; unknown ids fall back to all). */
    public static function branch(int|string|null $requested): int
    {
        if (Legacy::branch() !== 0) {
            return Legacy::branch();
        }

        $requested = (int) $requested;

        return $requested > 0 && DB::table('tbl_branch')->where('id', $requested)->exists() ? $requested : 0;
    }

    /** @return array<int, string> id => name, for the picker */
    public static function branchOptions(): array
    {
        return Legacy::visibleBranches()->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
    }

    /** @return array<string, mixed> the data of one widget */
    public function data(string $widget, int $branch): array
    {
        return match ($widget) {
            'cash' => $this->cashAndBank($branch),
            'stock' => $this->goldAndStock($branch),
            'activity' => $this->todaysActivity($branch),
            'alerts' => $this->alerts(),
        };
    }

    // ------------------------------------------------------------------ Cash & bank

    /** @return array{accounts: array<int, array<string, mixed>>, total: float, base: string, allBranches: bool, chartUrl: ?string} */
    public function cashAndBank(int $branch): array
    {
        $amountAccuracy = self::amountAccuracy();
        // every balance in a few grouped queries (the Chart of Accounts / Balance Sheet do the same)
        BalanceCache::warmAccounts(null, null);

        $statement = LegacyAccess::allows('accountstatement');
        $accounts = [];
        $total = 0.0;

        $query = DB::table('tbl_account')->whereIn('type', Account::MONEY_TYPES)->orderBy('branch')->orderBy('name');
        foreach (branch_scope($query, 'branch', $branch ?: 'branch')->get() as $row) {
            $balance = (float) fetchaccountbal($row->id)[1];
            // Balance Sheet, "Bank Balance" / "Cash Balance": the rate rounded to amount_accuracy, then multiplied
            $base = $balance * (float) number_format((float) fetchcurrencyexchangerate($row->currency), $amountAccuracy);
            $total += $base;

            $accounts[] = [
                'id' => (int) $row->id,
                'name' => (string) $row->name,
                'branch' => (string) fetchbranchname($row->branch),
                'currency' => (string) fetchcurrencyabb($row->currency),
                'foreign' => (int) $row->currency !== 1,
                'balance' => $balance,
                'base' => $base,
                'url' => $statement ? $this->link('/accountstatement?id='.$row->id, fn () => AccountStatement::getUrl().'?account='.$row->id) : null,
            ];
        }

        return [
            'accounts' => $accounts,
            'total' => $total,
            'base' => (string) fetchcurrencyabb(1),
            'allBranches' => $branch === 0,
            'chartUrl' => $this->link('/chartofaccounts?accounttype='.Account::CHART_MONEY, fn () => ChartOfAccounts::getUrl(['filters' => ['accounttype' => Account::CHART_MONEY]])),
        ];
    }

    // ------------------------------------------------------------------ Gold rate & stock

    /**
     * The stock card. 'barcode' / 'nonbarcode' / 'total' / 'unpriced' are Gold's (the card of a branch
     * trading Gold only, exactly as before the metal types); 'metals' holds the same figures per metal
     * (every metal traded, plus any metal still holding stock there), 'value' the money of them all.
     *
     * @return array<string, mixed>
     */
    public function goldAndStock(int $branch): array
    {
        $rates = MetalRates::all();
        $empty = ['quantity' => 0.0, 'gweight' => 0.0, 'pweight' => 0.0, 'value' => 0.0];
        $names = Metal::options();

        $metals = [];
        $add = function (int $metal) use (&$metals, $empty, $names): void {
            $metals[$metal] ??= [
                'id' => $metal,
                'name' => $names[$metal] ?? Metal::label($metal),
                'gold' => $metal === Metal::GOLD,
                // any other metal: its base-currency price of one pure gram (0 = no rate set)
                'rate' => $metal === Metal::GOLD ? null : Metal::rate($metal),
                'barcode' => $empty,
                'nonbarcode' => $empty,
                'total' => $empty,
                // Gold only: grams at a karat without a rate
                'unpriced' => 0.0,
            ];
        };
        foreach (self::tradedMetals($branch) as $metal) {
            $add($metal);
        }

        $branches = $branch !== 0 ? [$branch => (string) fetchbranchname($branch)] : self::branchOptions();
        foreach (array_keys($branches) as $id) {
            // the stock page itself (branch.php / BranchStock), branch by branch, every metal
            foreach (BranchStock::build((int) $id, false)['groups'] as $group) {
                foreach ($group['rows'] as $row) {
                    $metal = (int) $row['metal'];
                    $add($metal);
                    $kind = $row['barcodeable'] === 1 ? 'barcode' : 'nonbarcode';

                    $metals[$metal][$kind]['quantity'] += $row['quantity'];
                    $metals[$metal][$kind]['gweight'] += $row['gweight'];
                    $metals[$metal][$kind]['pweight'] += $row['pweight'];
                    // Gold: a karat rate is the price of one gross gram at that karat (MetalRates);
                    // any other metal: its pure grams × its own rate
                    $metals[$metal][$kind]['value'] += Metal::value($metal, $row['gweight'], $row['pweight'], $row['karat']);
                    if ($metal === Metal::GOLD && MetalRates::for($row['karat']) <= 0) {
                        $metals[$metal]['unpriced'] += $row['gweight'];
                    }
                }
            }
        }

        // Gold first, then by name (Metal::options())
        $order = array_flip(array_keys($names));
        uksort($metals, fn (int $a, int $b) => ($order[$a] ?? PHP_INT_MAX) <=> ($order[$b] ?? PHP_INT_MAX));

        $value = 0.0;
        foreach ($metals as $metal => $figures) {
            foreach ($empty as $key => $zero) {
                $metals[$metal]['total'][$key] = $figures['barcode'][$key] + $figures['nonbarcode'][$key];
            }
            $value += $metals[$metal]['total']['value'];
        }

        $gold = $metals[Metal::GOLD] ?? null;
        $stock = ['barcode' => $gold['barcode'] ?? $empty, 'nonbarcode' => $gold['nonbarcode'] ?? $empty];
        $total = $gold['total'] ?? $empty;
        $unpriced = $gold['unpriced'] ?? 0.0;

        $links = [];
        if (LegacyAccess::allows('branch')) {
            foreach ($branches as $id => $name) {
                $links[] = ['label' => $name, 'url' => $this->link('/branch?branch='.$id, fn () => BranchStock::getUrl(['branch' => $id]))];
            }
        }
        if (LegacyAccess::allows('viewitems')) {
            $links[] = ['label' => 'Items', 'url' => $this->link('/viewitems', fn () => ItemResource::getUrl('index'))];
        }

        return [
            'rates' => array_filter($rates, fn ($r) => $r > 0),
            'primaryKarat' => MetalRates::PRIMARY_KARAT,
            'primaryRate' => MetalRates::for(MetalRates::PRIMARY_KARAT),
            'spot' => fetchactualgoldrate(),
            'base' => (string) fetchcurrencyabb(1),
            'barcode' => $stock['barcode'],
            'nonbarcode' => $stock['nonbarcode'],
            'total' => $total,
            'unpriced' => $unpriced,
            // per metal (Gold first) and the money of them all; goldOnly = the card as before the metal types
            'metals' => array_values($metals),
            'goldOnly' => array_keys($metals) === [Metal::GOLD],
            'value' => $value,
            'links' => $links,
        ];
    }

    // ------------------------------------------------------------------ Today's activity

    /** @return array<string, mixed> */
    public function todaysActivity(int $branch, ?string $date = null): array
    {
        $date ??= date('Y-m-d');
        $scope = $branch ?: 'branch';
        $types = [];
        $latest = [];

        foreach (self::DOCUMENTS as $key => [$label, $singular, $table, $amount, $classicView, $resource, $tcType]) {
            $query = fn () => branch_scope(DB::table($table)->where('date', $date), 'branch', $scope)
                // a P2P currency transaction (to_party != 0) is neither a receipt nor a payment of the company
                ->when($tcType !== null, fn ($q) => $q->where('type', $tcType)->where('to_party', 0));

            if ($table === 'tbl_transaction_currency') {
                // Daily Report, Received / Paid: each amount at the currency's current rate
                $count = 0;
                $total = 0.0;
                foreach ($query()->groupBy('currency')->selectRaw('currency, COUNT(*) AS n, SUM(amount) AS amount')->get() as $row) {
                    $count += (int) $row->n;
                    $total += (float) $row->amount * (float) fetchcurrencyexchangerate($row->currency);
                }
            } else {
                // Daily Report: SUM(total × the document's own exchange rate)
                $sums = $query()->selectRaw("COUNT(*) AS n, SUM({$amount} * exchangerate) AS amount")->first();
                $count = (int) ($sums->n ?? 0);
                $total = (float) ($sums->amount ?? 0);
            }

            $types[$key] = ['label' => $label, 'count' => $count, 'total' => $total];

            if ($count === 0) {
                continue;
            }

            $canView = $this->ui === QuickActions::FILAMENT ? $resource::canAccess() : LegacyAccess::allows($classicView);
            foreach ($query()->orderByDesc('created_at')->orderByDesc('id')->limit(self::LATEST)
                ->get(['id', 'party', 'currency', $amount.' as amount', 'creator', 'created_at']) as $row) {
                $latest[] = [
                    'type' => $singular,
                    'key' => $key,
                    'number' => (int) $row->id,
                    'party' => $row->party,
                    'amount' => (float) $row->amount,
                    'currency' => (string) fetchcurrencyabb($row->currency),
                    'created_at' => (string) $row->created_at,
                    'creator' => $row->creator,
                    'url' => $canView ? $this->link('/'.$classicView.'?id='.$row->id, fn () => $resource::getUrl('view', ['record' => $row->id])) : null,
                ];
            }
        }

        usort($latest, fn ($a, $b) => [$b['created_at'], $b['number']] <=> [$a['created_at'], $a['number']]);
        $latest = array_slice($latest, 0, self::LATEST);

        $parties = fetchpartynames(array_filter(array_column($latest, 'party')));
        foreach ($latest as &$doc) {
            $doc['party'] = trim($parties[(int) $doc['party']] ?? '');
            $doc['user'] = (string) fetchusername($doc['creator']);
            $doc['time'] = $doc['created_at'] !== '' ? date('H:i', strtotime($doc['created_at'])) : '';
        }
        unset($doc);

        return [
            'date' => $date,
            'types' => $types,
            'latest' => $latest,
            'base' => (string) fetchcurrencyabb(1),
            'dailyUrl' => $this->link('/dailyreport'.($branch ? '?branch='.$branch : ''), fn () => DailyReport::getUrl()),
        ];
    }

    // ------------------------------------------------------------------ Alerts & reminders

    /** @return array{items: array<int, array<string, mixed>>} */
    public function alerts(): array
    {
        $items = [];

        // open system alerts (administrators): VAT return due, backups, closing date, audit file
        if (SystemAlerts::visible()) {
            foreach (SystemAlerts::list() as $alert) {
                if ($alert->resolved_at !== null || $alert->dismissed_at !== null) {
                    continue;
                }
                $items[] = [
                    'kind' => 'alert',
                    'level' => in_array($alert->level, ['danger', 'warning'], true) ? $alert->level : 'info',
                    'title' => (string) $alert->title,
                    'detail' => (string) $alert->message,
                    'url' => $alert->url ? SystemAlerts::link($alert->url, $this->ui === QuickActions::FILAMENT) : $this->link('/systemalerts', fn () => SystemAlertsPage::getUrl()),
                ];
            }
        }

        // the last ended Corporate Tax year without a posted provision
        if (LegacyAccess::allows('vatreport')) {
            $ct = app(CorporateTaxService::class);
            $year = $ct->currentYear() - 1;
            $row = $ct->find($year);
            if ($row === null || $row->posted_at === null) {
                [$from, $to] = $ct->period($year);
                $items[] = [
                    'kind' => 'tax',
                    'level' => 'warning',
                    'title' => 'Corporate Tax '.$year.': provision not posted',
                    'detail' => 'Period '.date('d/m/Y', strtotime($from)).' – '.date('d/m/Y', strtotime($to)).($row === null ? ', not worked out yet' : ', draft saved'),
                    'url' => $this->link(CorporateTaxService::lockUrl($year), fn () => CorporateTax::getUrl(['year' => $year])),
                ];
            }
        }

        // reminders due today or within the next days (company-wide, like the navbar's)
        if (LegacyAccess::allows('viewreminders')) {
            $url = $this->link('/viewreminders', fn () => ReminderResource::getUrl('index'));
            foreach (UpcomingReminders::all() as $reminder) {
                $days = $reminder->urgent ? 0 : (int) $reminder->days;
                if ($days > self::REMINDER_DAYS) {
                    break;
                }
                $items[] = [
                    'kind' => 'reminder',
                    'level' => $reminder->urgent ? 'danger' : 'info',
                    'title' => $reminder->memo,
                    'detail' => ($reminder->urgent ? 'Due today' : 'Due in '.$reminder->days).' · '.$reminder->date,
                    'url' => $url,
                ];
            }
        }

        return ['items' => $items];
    }

    // ------------------------------------------------------------------ formatting

    public static function amount(float|int|null $value): string
    {
        return number_format((float) $value, self::amountAccuracy());
    }

    public static function weight(float|int|null $value): string
    {
        return number_format((float) $value, (int) cfg('weight_accuracy', 3));
    }

    public static function rate(float|int|null $value): string
    {
        return number_format((float) $value, (int) cfg('exchange_rate_accuracy', 4));
    }

    public static function amountAccuracy(): int
    {
        return (int) cfg('amount_accuracy', 2);
    }

    /** The Classic path, or the panel URL when this dashboard renders in the panel. */
    private function link(string $classic, callable $filament): string
    {
        return $this->ui === QuickActions::FILAMENT ? (string) $filament() : url($classic);
    }
}
