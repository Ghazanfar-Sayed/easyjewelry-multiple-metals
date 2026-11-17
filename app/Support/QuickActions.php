<?php

namespace App\Support;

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
use App\Filament\Resources\TransactionCurrencies\TransactionCurrencyResource;

/**
 * The "+ New" menu of the top bar and the quick-action tiles of the home page, for BOTH UIs
 * (QuickBooks' "+ New" button). One list, so the Classic navbar, the panel topbar and the two
 * home pages never drift apart.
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
 */
class QuickActions
{
    public const CLASSIC = 'classic';

    public const FILAMENT = 'filament';

    public const GROUPS = ['Customers', 'Suppliers', 'Money', 'Stock', 'Other'];

    /** The eight tiles of the home page, in order. */
    public const TILES = ['invoice', 'receive', 'bill', 'pay', 'expense', 'journal', 'party', 'item'];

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

    /** @return array<int, array<string, mixed>> the home page tiles the user may use */
    public static function tiles(string $ui): array
    {
        $items = self::items($ui);

        return array_values(array_filter(array_map(fn (string $key) => $items[$key] ?? null, self::TILES)));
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
