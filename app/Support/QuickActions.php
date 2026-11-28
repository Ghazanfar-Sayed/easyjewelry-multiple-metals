<?php

namespace App\Support;

use App\Filament\Pages\DailyReport;
use App\Filament\Pages\Reports\ChartOfAccounts;
use App\Filament\Pages\Reports\PartyBalances;
use App\Filament\Pages\Reports\PurchaseReport;
use App\Filament\Resources\Accounts\AccountResource;
use App\Filament\Resources\BankTransfers\BankTransferResource;
use App\Filament\Resources\Bills\BillResource;
use App\Filament\Resources\ExchangeMetals\ExchangeMetalResource;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\FixMetals\FixMetalResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Items\ItemResource;
use App\Filament\Resources\Journals\JournalResource;
use App\Filament\Resources\MetalRevaluations\MetalRevaluationResource;
use App\Filament\Resources\Openings\OpeningResource;
use App\Filament\Resources\Parties\PartyResource;
use App\Filament\Resources\PurchaseReturns\PurchaseReturnResource;
use App\Filament\Resources\Reminders\ReminderResource;
use App\Filament\Resources\SalesReturns\SalesReturnResource;
use App\Filament\Resources\TransactionMetals\TransactionMetalResource;
use App\Filament\Resources\TransactionCurrencies\TransactionCurrencyResource;

/**
 * The "+ New" menu of the top bar and the three centers of the home page (QuickBooks Desktop's
 * home flowchart: Vendor, Customer and Bank Center), for BOTH UIs. One list, so the Classic navbar,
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
 * The centers also link to lists and reports (links()): a page checked by LegacyAccess::allows()
 * in Classic and by the page's or resource's canAccess() in the panel. A statement needs a party or
 * an account, so the centers reach statements through Party Balances and the bank accounts of the
 * Chart of Accounts, whose rows link to them.
 */
class QuickActions
{
    public const CLASSIC = 'classic';

    public const FILAMENT = 'filament';

    public const GROUPS = ['Customers', 'Suppliers', 'Money', 'Stock', 'Other'];

    /**
     * The home page: title, header link (the center's main list), the workflow icons (joined by
     * arrows when 'arrows'), the other icons below them; key => label shown in that center.
     */
    public const CENTERS = [
        'vendors' => [
            'title' => 'Vendor Center', 'header' => 'bills', 'arrows' => true,
            'flow' => ['bill' => 'Enter Bill', 'pay' => 'Pay Supplier'],
            'extras' => ['purchasereturn' => 'Purchase Return', 'fixbills' => 'Fix / Unfix Bills', 'suppliers' => 'Suppliers', 'supplierbalances' => 'Supplier Balances'],
        ],
        'customers' => [
            'title' => 'Customer Center', 'header' => 'customers', 'arrows' => true,
            'flow' => ['invoice' => 'Create Invoice', 'receive' => 'Receive Payment'],
            'extras' => ['invoicewholesale' => 'Wholesale Invoice', 'salesreturn' => 'Sales Return', 'metaltransactions' => 'Metal Transactions',
                'party' => 'Add Party', 'invoices' => 'View Invoices', 'customers' => 'Customers', 'partybalances' => 'Party Balances'],
        ],
        'banking' => [
            'title' => 'Bank Center', 'header' => 'chartofaccounts', 'arrows' => false,
            'flow' => ['expense' => 'Expense / Cheque', 'transfer' => 'Transfer', 'journal' => 'Journal'],
            'extras' => ['account' => 'Add Account', 'viewaccounts' => 'View Accounts', 'bankaccounts' => 'Bank Accounts', 'chartofaccounts' => 'Chart of Accounts', 'dailyreport' => 'Daily Report'],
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
            'transfer' => self::def('Transfer', 'Transfer', 'Money', 'fas fa-exchange-alt', 'heroicon-o-arrows-right-left',
                ['page' => 'entertransferbt'], [BankTransferResource::class, 'create']),
            'journal' => self::def('Journal', 'Journal', 'Money', 'fas fa-book', 'heroicon-o-book-open',
                ['page' => 'enterjournal'], [JournalResource::class, 'create']),
            'exchange' => self::def('Metal exchange', 'Metal Exchange', 'Money', 'fas fa-sync-alt', 'heroicon-o-arrow-path',
                ['page' => 'exchangemetal'], [ExchangeMetalResource::class, 'create']),

            // Stock
            'opening' => self::def('Metal opening', 'Metal Opening', 'Stock', 'fas fa-box-open', 'heroicon-o-archive-box',
                ['page' => 'openmetal'], [OpeningResource::class, 'create']),
            'fixing' => self::def('Fixing', 'Fixing', 'Stock', 'fas fa-lock', 'heroicon-o-lock-closed',
                ['page' => 'fixmetal'], [FixMetalResource::class, 'create']),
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
     * Lists and reports of the home page centers (not in "+ New"):
     * key => [label, Font Awesome icon, Heroicon, classic: ['page', 'query', 'allow' (EnsureAllowedUrl alias)],
     *         filament: [page or resource class, resource page (null for a page), url parameters], allow]
     *
     * @return array<string, array<string, mixed>>
     */
    public static function links(): array
    {
        $parties = fn (string $label, string $fa, string $hero) => self::link($label, $fa, $hero, ['page' => 'viewparties'], [PartyResource::class, 'index']);
        $balances = fn (string $label) => self::link($label, 'fas fa-balance-scale-left', 'heroicon-o-scale', ['page' => 'partybalances'], [PartyBalances::class]);

        return [
            'bills' => self::link('Bills', 'fas fa-file-invoice', 'heroicon-o-clipboard-document-list', ['page' => 'viewbills'], [BillResource::class, 'index']),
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
            // Bank Center: the sidebar's Accounts > View Accounts (Add Account is the "+ New" action)
            'viewaccounts' => self::link('View Accounts', 'fas fa-list-ul', 'heroicon-o-list-bullet', ['page' => 'viewaccounts'], [AccountResource::class, 'index']),
            'fixbills' => self::link('Fix / Unfix Bills', 'fas fa-file-contract', 'heroicon-o-document-chart-bar',
                ['page' => 'purchasereportfixbills', 'allow' => 'purchasereportbyitem'], [PurchaseReport::class, null, ['tab' => 'fixinvoices']], 'purchasereportbyitem'),
            'chartofaccounts' => self::link('Chart of Accounts', 'fas fa-sitemap', 'heroicon-o-queue-list', ['page' => 'chartofaccounts'], [ChartOfAccounts::class]),
            'bankaccounts' => self::link('Bank Accounts', 'fas fa-university', 'heroicon-o-building-library',
                ['page' => 'chartofaccounts', 'query' => ['accounttype' => 1]], [ChartOfAccounts::class, null, ['filters' => ['accounttype' => '1']]]),
            'dailyreport' => self::link('Daily Report', 'fas fa-tachometer-alt', 'heroicon-o-presentation-chart-bar', ['page' => 'dailyreport'], [DailyReport::class]),
        ];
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
                'url' => $links[$center['header']]['url'] ?? null,
                'arrows' => $center['arrows'],
                'flow' => $flow,
                'extras' => $extras,
            ];
        }

        return $centers;
    }

    /** @return array<string, array{key: string, label: string, icon: string, url: string, modal: null}> */
    private static function linkItems(string $ui): array
    {
        $items = [];
        foreach (self::links() as $key => $def) {
            [$class, $page, $parameters] = $def['filament'] + [1 => null, 2 => []];
            $allowed = $ui === self::FILAMENT
                ? $class::canAccess() && ($def['allow'] === null || LegacyAccess::allows($def['allow']))
                : LegacyAccess::allows($def['classic']['allow'] ?? $def['classic']['page']);
            if (! $allowed) {
                continue;
            }

            $items[$key] = [
                'key' => $key,
                'label' => $def['label'],
                'icon' => $ui === self::FILAMENT ? $def['heroicon'] : $def['fa'],
                'url' => $ui === self::FILAMENT
                    ? ($page !== null ? $class::getUrl($page, $parameters) : $class::getUrl($parameters))
                    : url('/'.$def['classic']['page']).(isset($def['classic']['query']) ? '?'.http_build_query($def['classic']['query']) : ''),
                'modal' => null,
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
