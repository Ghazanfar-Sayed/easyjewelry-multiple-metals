<?php

namespace App\Support;

use App\Filament\Pages\BranchStock;
use App\Filament\Pages\DailyReport;
use App\Filament\Pages\FindTransactions;
use App\Filament\Pages\GeneralSettings;
use App\Filament\Pages\Reports\BalanceSheet;
use App\Filament\Pages\Reports\ChartOfAccounts;
use App\Filament\Pages\Reports\FixingReport;
use App\Filament\Pages\Reports\GeneralLedger;
use App\Filament\Pages\Reports\MakingCost;
use App\Filament\Pages\Reports\NonBarcodeStockByPurity;
use App\Filament\Pages\Reports\PartyBalances;
use App\Filament\Pages\Reports\ProfitAndLossSheet;
use App\Filament\Pages\Reports\PurchaseReport;
use App\Filament\Pages\Reports\SalesReport;
use App\Filament\Pages\Reports\StockAging;
use App\Filament\Pages\Reports\StockLedger;
use App\Filament\Pages\Reports\StockMovement;
use App\Filament\Pages\Reports\TradingProfitAndLoss;
use App\Filament\Pages\Reports\TrialBalance;
use App\Filament\Pages\Reports\VatReturn;
use App\Filament\Pages\TransferMetal;
use App\Filament\Resources\Accounts\AccountResource;
use App\Filament\Resources\BankTransfers\BankTransferResource;
use App\Filament\Resources\Barcodes\BarcodeResource;
use App\Filament\Resources\Bills\BillResource;
use App\Filament\Resources\ExchangeMetals\ExchangeMetalResource;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\FixMetals\FixMetalResource;
use App\Filament\Resources\Incomes\IncomeResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Items\ItemResource;
use App\Filament\Resources\Journals\JournalResource;
use App\Filament\Resources\MetalRevaluations\MetalRevaluationResource;
use App\Filament\Resources\MetalStocktakings\MetalStocktakingResource;
use App\Filament\Resources\Openings\OpeningResource;
use App\Filament\Resources\Parties\PartyResource;
use App\Filament\Resources\PurchaseFixings\PurchaseFixingResource;
use App\Filament\Resources\PurchaseReturns\PurchaseReturnResource;
use App\Filament\Resources\Reminders\ReminderResource;
use App\Filament\Resources\SalesReturns\SalesReturnResource;
use App\Filament\Resources\TransactionCurrencies\TransactionCurrencyResource;
use App\Filament\Resources\TransactionMetals\TransactionMetalResource;
use App\Http\Middleware\EnsureAllowedUrl;

/**
 * The "+ New" menu of the top bar and the six centers of the home page (QuickBooks Desktop's
 * home flowchart: Vendor, Customer and Bank Center, then Metal, Inventory and Company Center, the
 * last one QuickBooks' Company area: reports, VAT, settings), for BOTH UIs. One list, so the Classic navbar,
 * the panel topbar and the two home pages never drift apart.
 *
 * Every action names its Classic target — a page (checked like EnsureAllowedUrl does:
 * LegacyAccess::allows(page)) or a global modal (checked like Permissions::MODALS:
 * LegacyAccess::can(permission)) — and its Filament target, a resource page whose canAccess()
 * and canCreate() decide. An action the user may not use is left out; a group left empty is
 * dropped; the button itself hides when nothing is left.
 *
 * Mapped to the closest existing page (no create page of that name exists):
 *  - Receive payment / Pay supplier: the Enter Transaction form, with its type preset (?type=2 / 1);
 *  - Metal exchange (asked as "Currency exchange"): Exchange Metal, the only exchange document.
 * Left out (no create page of their own): Credit / Debit note (a credit note IS the sales return;
 * a debit note starts from an invoice), Supplier credit (applied inside a bill), Barcodes (made by
 * bills and metal openings).
 *
 * The centers also link to lists and reports (links()): in Classic a page checked like
 * EnsureAllowedUrl does (LegacyAccess::allows() of its legacy page, after EnsureAllowedUrl::ALIASES)
 * or a global modal checked by its permission; in the panel the page's or resource's canAccess(). A
 * statement needs a party or an account, so the centers reach statements through Party Balances and
 * the bank accounts of the Chart of Accounts, whose rows link to them.
 *
 * Left out of the Metal and Inventory Centers (not a page in both UIs): metal rates and a metal
 * ledger (no page of their own), barcode label printing (part of the Barcodes page in Classic, a
 * separate Print Labels page in the panel, reached from Barcodes). Branch Stock opens the user's own
 * branch, or the first branch for a user of every branch. The Company Center has no header link
 * (no report center page exists).
 */
class QuickActions
{
    public const CLASSIC = 'classic';

    public const FILAMENT = 'filament';

    public const GROUPS = ['Customers', 'Suppliers', 'Money', 'Stock', 'Other'];

    /**
     * The home page: title, header link (a links() key: the center's main list, or null), the
     * workflow icons (joined by arrows when 'arrows'), the other icons below them; key (of
     * definitions() or links()) => label shown in that center.
     */
    public const CENTERS = [
        'vendors' => [
            'title' => 'Vendor Center', 'header' => 'bills', 'arrows' => true,
            'flow' => ['bill' => 'Enter Bill', 'pay' => 'Pay Supplier'],
            // the wholesale bill, the metal payment to a supplier (Metal Transaction preset to Pay) and the bills list
            'extras' => ['billwholesale' => 'Enter Bill Wholesale', 'paymetal' => 'Pay Supplier Metal', 'purchasereturn' => 'Purchase Return',
                'fixbills' => 'Fix / Unfix Bills', 'bills' => 'View Bills', 'suppliers' => 'Suppliers', 'supplierbalances' => 'Supplier Balances'],
        ],
        'customers' => [
            'title' => 'Customer Center', 'header' => 'customers', 'arrows' => true,
            'flow' => ['invoice' => 'Create Invoice', 'receive' => 'Receive Payment'],
            // fixing: a customer's metal fixed against money (the Metal Center's Fixing), a Fixing & Premium voucher, the fix / unfix
            // invoice report (the Vendor Center's Fix / Unfix Bills twin), the fixings and Fixing & Premium lists, the currency and metal transactions
            'extras' => ['invoicewholesale' => 'Wholesale Invoice', 'salesreturn' => 'Sales Return', 'fixing' => 'Fixing', 'purchasefixing' => 'Add Fixing with Premium',
                'fixinvoices' => 'Fix / Unfix Invoices', 'fixings' => 'View Fixing', 'purchasefixings' => 'View Fixing Premium',
                'currencytransactions' => 'View Currency Transactions', 'metaltransactions' => 'View Metal Transactions', 'party' => 'Add Party',
                'invoices' => 'View Invoices', 'customers' => 'Customers', 'partybalances' => 'Party Balances'],
        ],
        'banking' => [
            'title' => 'Bank Center', 'header' => 'chartofaccounts', 'arrows' => false,
            'flow' => ['expense' => 'Expense / Cheque', 'income' => 'CR/DR Income', 'transfer' => 'Transfer', 'journal' => 'Journal'],
            // the lists of the four documents above (the sidebar's View Transfers, View Cheques, View Income, View Journals)
            'extras' => ['viewtransfers' => 'View Transfers', 'viewcheques' => 'View Cheques', 'incomes' => 'View CR/DR Income', 'viewjournals' => 'View Journals',
                'account' => 'Add Account', 'viewaccounts' => 'View Accounts', 'bankaccounts' => 'Bank Accounts', 'chartofaccounts' => 'Chart of Accounts', 'dailyreport' => 'Daily Report'],
        ],
        // no arrows from here on: separate documents, not one leading to the next
        'metal' => [
            'title' => 'Metal Center', 'header' => 'fixings', 'arrows' => false,
            'flow' => ['opening' => 'Metal Opening', 'fixing' => 'Fixing', 'revaluation' => 'Revaluation'],
            'extras' => ['exchange' => 'Metal Exchange', 'fixings' => 'Fixings', 'fixingreport' => 'Fixing Report', 'metalposition' => 'Metal Position'],
        ],
        'inventory' => [
            'title' => 'Inventory Center', 'header' => 'items', 'arrows' => false,
            'flow' => ['item' => 'Add Item', 'transfermetal' => 'Transfer Metal', 'stocktaking' => 'Stocktaking'],
            'extras' => ['items' => 'Items', 'barcodes' => 'Barcodes', 'branchstock' => 'Branch Stock', 'stockledger' => 'Stock Ledger', 'stockmovement' => 'Stock Movement', 'stockaging' => 'Stock Aging',
                'stockbypurity' => 'Stock by Purity', 'makingcost' => 'Making Cost'],
        ],
        'company' => [
            'title' => 'Company Center', 'header' => null, 'arrows' => false,
            'flow' => ['pnl' => 'Profit & Loss', 'balancesheet' => 'Balance Sheet', 'vatreturn' => 'VAT Return'],
            'extras' => ['trialbalance' => 'Trial Balance', 'generalledger' => 'General Ledger', 'transactionsearch' => 'Find Transactions', 'reminder' => 'Add Reminder', 'settings' => 'Settings'],
        ],
    ];

    /**
     * key => [label, tile label, group, Font Awesome icon (Classic), Heroicon (Filament),
     *         classic: ['page' => legacy page, 'query' => extra query] | ['modal' => element id, 'can' => permission],
     *         filament: [resource class, resource page, url parameters]]
     *
     * @return array<string, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            // Customers
            'invoice' => self::def('Invoice', 'New Invoice', 'Customers', 'fas fa-file-invoice-dollar', 'heroicon-o-document-text',
                ['page' => 'createinvoice'], [InvoiceResource::class, 'create']),
            'receive' => self::def('Receive payment', 'Receive Payment', 'Customers', 'fas fa-hand-holding-usd', 'heroicon-o-arrow-down-tray',
                ['page' => 'entertransactionc', 'query' => ['type' => 2]],
                [TransactionCurrencyResource::class, 'index', ['action' => 'create', 'actionArguments' => ['type' => 2]]]),
            'salesreturn' => self::def('Sales return', 'Sales Return', 'Customers', 'fas fa-undo', 'heroicon-o-arrow-uturn-left',
                ['page' => 'entersalesreturn'], [SalesReturnResource::class, 'create']),

            // Suppliers
            'bill' => self::def('Bill', 'New Bill', 'Suppliers', 'fas fa-file-invoice', 'heroicon-o-clipboard-document-list',
                ['page' => 'enterbill'], [BillResource::class, 'create']),
            'pay' => self::def('Pay supplier', 'Pay Supplier', 'Suppliers', 'fas fa-money-check-alt', 'heroicon-o-arrow-up-tray',
                ['page' => 'entertransactionc', 'query' => ['type' => 1]],
                [TransactionCurrencyResource::class, 'index', ['action' => 'create', 'actionArguments' => ['type' => 1]]]),
            'purchasereturn' => self::def('Purchase return', 'Purchase Return', 'Suppliers', 'fas fa-reply', 'heroicon-o-arrow-uturn-right',
                ['page' => 'enterpurchasereturn'], [PurchaseReturnResource::class, 'create']),

            // Money
            'expense' => self::def('Expense / Cheque', 'Expense / Cheque', 'Money', 'fas fa-receipt', 'heroicon-o-banknotes',
                ['page' => 'enterexpense'], [ExpenseResource::class, 'create']),
            // Income Debit / Credit: a party debited or credited against income accounts (App\Support\IncomeDocument)
            'income' => self::def('Income Debit / Credit', 'Income Debit / Credit', 'Money', 'fas fa-file-invoice-dollar', 'heroicon-o-document-plus',
                ['page' => 'enterincome'], [IncomeResource::class, 'create']),
            'transfer' => self::def('Transfer', 'Transfer', 'Money', 'fas fa-exchange-alt', 'heroicon-o-arrows-right-left',
                ['page' => 'entertransferbt'], [BankTransferResource::class, 'index', ['action' => 'create']]),
            'journal' => self::def('Journal', 'Journal', 'Money', 'fas fa-book', 'heroicon-o-book-open',
                ['page' => 'enterjournal'], [JournalResource::class, 'create']),
            'exchange' => self::def('Metal exchange', 'Metal Exchange', 'Money', 'fas fa-sync-alt', 'heroicon-o-arrow-path',
                ['page' => 'exchangemetal'], [ExchangeMetalResource::class, 'create']),

            // Stock
            'opening' => self::def('Metal opening', 'Metal Opening', 'Stock', 'fas fa-box-open', 'heroicon-o-archive-box',
                ['page' => 'openmetal'], [OpeningResource::class, 'create']),
            'fixing' => self::def('Fixing', 'Fixing', 'Stock', 'fas fa-lock', 'heroicon-o-lock-closed',
                ['page' => 'fixmetal'], [FixMetalResource::class, 'index', ['action' => 'create']]),
            'revaluation' => self::def('Revaluation', 'Revaluation', 'Stock', 'fas fa-balance-scale', 'heroicon-o-scale',
                ['page' => 'metalrevaluation'], [MetalRevaluationResource::class, 'create']),

            // Other
            'party' => self::def('Party', 'Add Party', 'Other', 'fas fa-user-plus', 'heroicon-o-user-plus',
                ['modal' => 'addpartymodal', 'can' => 'party.create'], [PartyResource::class, 'create']),
            'account' => self::def('Account', 'Add Account', 'Other', 'fas fa-university', 'heroicon-o-building-library',
                ['modal' => 'addaccountmodal', 'can' => 'account.create'], [AccountResource::class, 'create']),
            'item' => self::def('Item', 'Add Item', 'Other', 'fas fa-gem', 'heroicon-o-cube',
                ['modal' => 'additemmodal', 'can' => 'item.create'], [ItemResource::class, 'create']),
            'reminder' => self::def('Reminder', 'Add Reminder', 'Other', 'fas fa-bell', 'heroicon-o-bell-alert',
                ['modal' => 'addremindermodal', 'can' => 'reminder.create'], [ReminderResource::class, 'create']),
        ];
    }

    /**
     * Lists, reports and other pages of the home page centers (not in "+ New"):
     * key => [label, Font Awesome icon, Heroicon,
     *         classic: ['page', 'query', 'allow' (legacy page; default: the page after EnsureAllowedUrl::ALIASES),
     *                   'allBranches' (also only for a user of every branch, like the sidebar)]
     *                  | ['modal' => element id, 'can' => permission],
     *         filament: [page or resource class, resource page (null for a page), url parameters], allow]
     *
     * @return array<string, array<string, mixed>>
     */
    public static function links(): array
    {
        $parties = fn (string $label, string $fa, string $hero) => self::link($label, $fa, $hero, ['page' => 'viewparties'], [PartyResource::class, 'index']);
        $balances = fn (string $label) => self::link($label, 'fas fa-balance-scale-left', 'heroicon-o-scale', ['page' => 'partybalances'], [PartyBalances::class]);

        return [
            'bills' => self::link('View Bills', 'fas fa-file-invoice', 'heroicon-o-clipboard-document-list', ['page' => 'viewbills'], [BillResource::class, 'index']),
            'suppliers' => $parties('Suppliers', 'fas fa-truck', 'heroicon-o-truck'),
            'customers' => $parties('Customers', 'fas fa-users', 'heroicon-o-users'),
            'supplierbalances' => $balances('Supplier Balances'),
            'partybalances' => $balances('Party Balances'),
            // Customer Center: the sidebar's Metal Sales > Create Invoice Wholesale and View Invoices, and its
            // Metal Transactions > View Transactions; the panel's wholesale page also needs the invoice list (its resource)
            'invoicewholesale' => self::link('Create Invoice Wholesale', 'fas fa-boxes', 'heroicon-o-inbox-stack',
                ['page' => 'createinvoicewholesale', 'query' => ['branch' => Legacy::branch()]], [InvoiceResource::class, 'create-wholesale'], 'createinvoicewholesale'),
            'invoices' => self::link('View Invoices', 'fas fa-folder-open', 'heroicon-o-folder-open', ['page' => 'viewinvoices'], [InvoiceResource::class, 'index']),
            'metaltransactions' => self::link('Metal Transactions', 'fas fa-coins', 'heroicon-o-circle-stack', ['page' => 'viewtransactionsm'], [TransactionMetalResource::class, 'index']),
            // Customer Center: the sidebar's Currency Transactions > View Transactions, and its Fixing > Fixing & Premium and
            // View Fixings & Premium (the panel's create page also needs the voucher list, its resource)
            'currencytransactions' => self::link('Currency Transactions', 'fas fa-money-bill-wave', 'heroicon-o-currency-dollar',
                ['page' => 'viewtransactionsc'], [TransactionCurrencyResource::class, 'index']),
            'purchasefixing' => self::link('Fixing & Premium', 'fas fa-percent', 'heroicon-o-receipt-percent',
                ['page' => 'purchasefixing', 'query' => ['branch' => Legacy::branch()]], [PurchaseFixingResource::class, 'create'], 'purchasefixing'),
            'purchasefixings' => self::link('View Fixings & Premium', 'fas fa-list-ol', 'heroicon-o-document-duplicate',
                ['page' => 'viewpurchasefixings'], [PurchaseFixingResource::class, 'index']),
            // Bank Center: the sidebar's Accounts > View Accounts (Add Account is the "+ New" action)
            'viewaccounts' => self::link('View Accounts', 'fas fa-list-ul', 'heroicon-o-list-bullet', ['page' => 'viewaccounts'], [AccountResource::class, 'index']),
            // Bank Center: the sidebar's Bank Transfers > View Transfers, Cheques > View Cheques, Journals > View Journals
            'viewtransfers' => self::link('View Transfers', 'fas fa-random', 'heroicon-o-arrows-up-down', ['page' => 'viewtransfersbt'], [BankTransferResource::class, 'index']),
            'viewcheques' => self::link('View Cheques', 'fas fa-money-check', 'heroicon-o-document-currency-dollar', ['page' => 'viewexpenses'], [ExpenseResource::class, 'index']),
            'incomes' => self::link('View CR/DR Income', 'fas fa-search-dollar', 'heroicon-o-document-magnifying-glass', ['page' => 'viewincomes'], [IncomeResource::class, 'index']),
            'viewjournals' => self::link('View Journals', 'fas fa-book-reader', 'heroicon-o-bookmark-square', ['page' => 'viewjournals'], [JournalResource::class, 'index']),
            // Vendor Center: the sidebar's Metal Purchase > Enter Bill Wholesale, and a metal payment to a supplier
            // (Metal Transactions, Enter Transaction with the type preset to Pay)
            'billwholesale' => self::link('Enter Bill Wholesale', 'fas fa-boxes', 'heroicon-o-inbox-stack',
                ['page' => 'enterbillwholesale', 'query' => ['branch' => Legacy::branch()]], [BillResource::class, 'create-wholesale'], 'enterbillwholesale'),
            'paymetal' => self::link('Pay Supplier Metal', 'fas fa-coins', 'heroicon-o-arrow-up-tray',
                ['page' => 'entertransactionm', 'query' => ['type' => 1]],
                [TransactionMetalResource::class, 'index', ['action' => 'create', 'actionArguments' => ['type' => 1]]], 'entertransactionm'),
            'fixbills' => self::link('Fix / Unfix Bills', 'fas fa-file-contract', 'heroicon-o-document-chart-bar',
                ['page' => 'purchasereportfixbills', 'allow' => 'purchasereportbyitem'], [PurchaseReport::class, null, ['tab' => 'fixinvoices']], 'purchasereportbyitem'),
            // Customer Center: the sales twin of Fix / Unfix Bills (Sales report, Fix Invoices tab)
            'fixinvoices' => self::link('Fix / Unfix Invoices', 'fas fa-file-contract', 'heroicon-o-document-chart-bar',
                ['page' => 'salesreportfixinvoices', 'allow' => 'salesreportbyitem'], [SalesReport::class, null, ['tab' => 'fixinvoices']], 'salesreportbyitem'),
            'chartofaccounts' => self::link('Chart of Accounts', 'fas fa-sitemap', 'heroicon-o-queue-list', ['page' => 'chartofaccounts'], [ChartOfAccounts::class]),
            'bankaccounts' => self::link('Bank Accounts', 'fas fa-university', 'heroicon-o-building-library',
                ['page' => 'chartofaccounts', 'query' => ['accounttype' => 1]], [ChartOfAccounts::class, null, ['filters' => ['accounttype' => '1']]]),
            'dailyreport' => self::link('Daily Report', 'fas fa-tachometer-alt', 'heroicon-o-presentation-chart-bar', ['page' => 'dailyreport'], [DailyReport::class]),

            // Metal Center
            'fixings' => self::link('Fixings', 'fas fa-list-alt', 'heroicon-o-list-bullet', ['page' => 'viewfixings'], [FixMetalResource::class, 'index']),
            'fixingreport' => self::link('Fixing Report', 'fas fa-file-alt', 'heroicon-o-chart-bar-square', ['page' => 'fixingreport'], [FixingReport::class]),
            'metalposition' => self::link('Metal Position', 'fas fa-coins', 'heroicon-o-circle-stack', ['page' => 'profitandlosssheet'], [ProfitAndLossSheet::class]),

            // Inventory Center
            'transfermetal' => self::link('Transfer Metal', 'fas fa-dolly', 'heroicon-o-arrow-right-circle',
                ['modal' => 'transfermetlamodal', 'can' => 'transfer_metal.create'], [TransferMetal::class]),
            'stocktaking' => self::link('New Stocktaking', 'fas fa-clipboard-check', 'heroicon-o-clipboard-document-check',
                ['page' => 'newstocktaking', 'query' => ['branch' => Legacy::branch()]], [MetalStocktakingResource::class, 'create']),
            'items' => self::link('Items', 'fas fa-th-list', 'heroicon-o-squares-2x2', ['page' => 'viewitems'], [ItemResource::class, 'index']),
            'barcodes' => self::link('Barcodes', 'fas fa-barcode', 'heroicon-o-qr-code', ['page' => 'viewbarcodes'], [BarcodeResource::class, 'index']),
            ...self::branchStock(),
            'stockledger' => self::link('Stock Ledger', 'fas fa-stream', 'heroicon-o-bars-3-bottom-left', ['page' => 'stockledger'], [StockLedger::class]),
            'stockmovement' => self::link('Stock Movement', 'fas fa-exchange-alt', 'heroicon-o-arrows-right-left', ['page' => 'stockmovement'], [StockMovement::class]),
            'stockaging' => self::link('Stock Aging', 'fas fa-hourglass-half', 'heroicon-o-clock', ['page' => 'stockaging'], [StockAging::class]),
            'stockbypurity' => self::link('Stock by Purity', 'fas fa-layer-group', 'heroicon-o-square-3-stack-3d',
                ['page' => 'nonbarcodestockbypurity', 'allow' => 'nonbarcodestockbypurity'], [NonBarcodeStockByPurity::class]),
            'makingcost' => self::link('Making Cost', 'fas fa-hammer', 'heroicon-o-wrench-screwdriver',
                ['page' => 'makingcostreport', 'allow' => 'makingcostreport'], [MakingCost::class]),

            // Company Center
            'pnl' => self::link('Profit & Loss', 'fas fa-chart-line', 'heroicon-o-chart-bar', ['page' => 'tradingprofitandloss'], [TradingProfitAndLoss::class]),
            'balancesheet' => self::link('Balance Sheet', 'fas fa-landmark', 'heroicon-o-building-office-2',
                ['page' => 'balancesheet1', 'allBranches' => true], [BalanceSheet::class]),
            'vatreturn' => self::link('VAT Return', 'fas fa-file-signature', 'heroicon-o-document-check', ['page' => 'vatreturn'], [VatReturn::class]),
            'trialbalance' => self::link('Trial Balance', 'fas fa-columns', 'heroicon-o-table-cells', ['page' => 'trialbalance'], [TrialBalance::class]),
            'generalledger' => self::link('General Ledger', 'fas fa-book-open', 'heroicon-o-rectangle-stack', ['page' => 'generalledger'], [GeneralLedger::class]),
            'transactionsearch' => self::link('Find Transactions', 'fas fa-search', 'heroicon-o-magnifying-glass', ['page' => 'transactionsearch'], [FindTransactions::class]),
            'settings' => self::link('Settings', 'fas fa-cogs', 'heroicon-o-cog-6-tooth', ['page' => 'generalset'], [GeneralSettings::class]),
        ];
    }

    /**
     * Branch Stock needs a branch: the user's own, or the first one a user of every branch sees
     * (like the sidebar's Branches list); none when there is no branch.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function branchStock(): array
    {
        $branch = Legacy::branch() ?: (int) (Legacy::visibleBranches()->first()->id ?? 0);
        if ($branch === 0) {
            return [];
        }

        return ['branchstock' => self::link('Branch Stock', 'fas fa-warehouse', 'heroicon-o-building-storefront',
            ['page' => 'branch', 'query' => ['branch' => $branch]], [BranchStock::class, null, ['branch' => $branch]])];
    }

    /**
     * The home page centers the user may use: key => [title, url (header link or null), arrows,
     * flow => items, extras => items]; an icon the role may not open is left out, a center left
     * without icons is dropped.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function centers(string $ui): array
    {
        $actions = self::items($ui);
        $links = self::linkItems($ui);
        $pick = function (array $labels) use ($actions, $links): array {
            $out = [];
            foreach ($labels as $key => $label) {
                if ($item = $actions[$key] ?? $links[$key] ?? null) {
                    $out[] = ['label' => $label] + $item;
                }
            }

            return $out;
        };

        $centers = [];
        foreach (self::CENTERS as $key => $center) {
            $flow = $pick($center['flow']);
            $extras = $pick($center['extras']);
            if ($flow === [] && $extras === []) {
                continue;
            }

            $centers[$key] = [
                'title' => $center['title'],
                'url' => $center['header'] !== null ? ($links[$center['header']]['url'] ?? null) : null,
                'arrows' => $center['arrows'],
                'flow' => $flow,
                'extras' => $extras,
            ];
        }

        return $centers;
    }

    /** @return array<string, array{key: string, label: string, icon: string, url: ?string, modal: ?string}> */
    private static function linkItems(string $ui): array
    {
        $items = [];
        foreach (self::links() as $key => $def) {
            [$class, $page, $parameters] = $def['filament'] + [1 => null, 2 => []];
            $classic = $def['classic'];
            $modal = $ui === self::CLASSIC ? ($classic['modal'] ?? null) : null;
            $allowed = match (true) {
                $ui === self::FILAMENT => $class::canAccess() && ($def['allow'] === null || LegacyAccess::allows($def['allow'])),
                $modal !== null => LegacyAccess::can($classic['can']),
                default => LegacyAccess::allows($classic['allow'] ?? EnsureAllowedUrl::legacyPage($classic['page']))
                    && (empty($classic['allBranches']) || Legacy::branch() === 0),
            };
            if (! $allowed) {
                continue;
            }

            $items[$key] = [
                'key' => $key,
                'label' => $def['label'],
                'icon' => $ui === self::FILAMENT ? $def['heroicon'] : $def['fa'],
                'url' => match (true) {
                    $ui === self::FILAMENT => $page !== null ? $class::getUrl($page, $parameters) : $class::getUrl($parameters),
                    $modal !== null => null,
                    default => url('/'.$classic['page']).(isset($classic['query']) ? '?'.http_build_query($classic['query']) : ''),
                },
                'modal' => $modal,
            ];
        }

        return $items;
    }

    /** @return array<string, mixed> */
    private static function link(string $label, string $fa, string $heroicon, array $classic, array $filament, ?string $allow = null): array
    {
        return compact('label', 'fa', 'heroicon', 'classic', 'filament', 'allow');
    }

    /**
     * The actions the logged-in user may use in that UI, in menu order.
     *
     * @return array<string, array{key: string, label: string, tile: string, group: string, icon: string, url: ?string, modal: ?string}>
     */
    public static function items(string $ui): array
    {
        $items = [];
        foreach (self::definitions() as $key => $def) {
            if (! self::allowed($def, $ui)) {
                continue;
            }

            $items[$key] = [
                'key' => $key,
                'label' => $def['label'],
                'tile' => $def['tile'],
                'group' => $def['group'],
                'icon' => $ui === self::FILAMENT ? $def['heroicon'] : $def['fa'],
                'url' => self::url($def, $ui),
                'modal' => $ui === self::CLASSIC ? ($def['classic']['modal'] ?? null) : null,
            ];
        }

        return $items;
    }

    /**
     * The "+ New" menu: group => its allowed actions; empty groups are not returned.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public static function menu(string $ui): array
    {
        $menu = [];
        foreach (self::items($ui) as $item) {
            $menu[$item['group']][] = $item;
        }

        return array_filter(array_replace(array_fill_keys(self::GROUPS, []), $menu));
    }

    /** @param  array<string, mixed>  $def */
    private static function allowed(array $def, string $ui): bool
    {
        if ($ui === self::FILAMENT) {
            [$resource] = $def['filament'];

            return $resource::canAccess() && $resource::canCreate();
        }

        $classic = $def['classic'];

        return isset($classic['modal'])
            ? LegacyAccess::can($classic['can'])
            : LegacyAccess::allows($classic['page']);
    }

    /** @param  array<string, mixed>  $def */
    private static function url(array $def, string $ui): ?string
    {
        if ($ui === self::FILAMENT) {
            [$resource, $page, $parameters] = $def['filament'] + [2 => []];

            return $resource::getUrl($page, $parameters);
        }

        $classic = $def['classic'];
        if (isset($classic['modal'])) {
            return null;
        }

        // like the sidebar's create links ($branchgetid)
        return url('/'.$classic['page']).'?'.http_build_query(['branch' => Legacy::branch()] + ($classic['query'] ?? []));
    }

    /** @return array<string, mixed> */
    private static function def(string $label, string $tile, string $group, string $fa, string $heroicon, array $classic, array $filament): array
    {
        return compact('label', 'tile', 'group', 'fa', 'heroicon', 'classic', 'filament');
    }
}
