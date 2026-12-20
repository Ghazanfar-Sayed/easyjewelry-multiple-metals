<?php

namespace App\Support;

use App\Filament\Pages\Openings\AccountOpenings;
use App\Filament\Pages\Openings\PartyOpenings;
use App\Filament\Resources\BankTransfers\BankTransferResource;
use App\Filament\Resources\Bills\BillResource;
use App\Filament\Resources\ExchangeMetals\ExchangeMetalResource;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\FixMetals\FixMetalResource;
use App\Filament\Resources\Incomes\IncomeResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Journals\JournalResource;
use App\Filament\Resources\MetalRevaluations\MetalRevaluationResource;
use App\Filament\Resources\Openings\OpeningResource;
use App\Filament\Resources\Positions\PositionResource;
use App\Filament\Resources\PurchaseFixings\PurchaseFixingResource;
use App\Filament\Resources\PurchaseReturns\PurchaseReturnResource;
use App\Filament\Resources\SalesReturns\SalesReturnResource;
use App\Filament\Resources\TransactionCurrencies\TransactionCurrencyResource;
use App\Filament\Resources\TransactionMetals\TransactionMetalResource;
use Closure;
use Filament\Facades\Filament;

/**
 * Which UI a link is built for, when the code is shared by a Classic page and a Filament page
 * (a service, a Blade partial, a stored alert path): Classic keeps its root URLs (/accountstatement,
 * /editinvoice?id=…), the panel gets its /admin URLs so it keeps working with Classic switched off.
 *
 * A request belongs to the panel when its path is under /admin (every panel page, and the stand-alone
 * /admin/print/* sheets, which run outside the panel middleware) or when it is a Livewire update of a
 * panel page (X-Livewire, with the admin panel set up by Filament's persistent SetUpPanel middleware).
 * Code that already knows its UI (HomeDashboard, QuickActions) keeps passing it explicitly.
 * With the Classic UI switched off (App\Support\ClassicUi) every request is the panel's.
 */
class PanelLink
{
    public const PANEL = 'admin';

    /** Is this request served by (or for) the Filament panel? */
    public static function isPanel(): bool
    {
        $request = request();

        if ($request === null) {
            return false;
        }

        // the Classic UI switched off: everything is the panel's (home, sign-in, links of shared code)
        if ($request->is(self::PANEL, self::PANEL.'/*') || ! ClassicUi::enabled()) {
            return true;
        }

        return $request->hasHeader('X-Livewire') && Filament::getCurrentPanel()?->getId() === self::PANEL;
    }

    /**
     * The Classic path (made absolute with url()) or, on a panel request, the panel URL $filament
     * returns. $filament is only called for the panel, so a Classic page never builds a Filament URL.
     */
    public static function to(string $classic, Closure $filament): string
    {
        return self::isPanel() ? (string) $filament() : url($classic);
    }

    /** Where a signed-in user is sent "home": the panel dashboard on a panel request, else Classic '/'. */
    public static function home(): string
    {
        return self::isPanel() ? self::panelUrl() : url('/');
    }

    /** The panel's home URL (/admin). */
    public static function panelUrl(): string
    {
        return (string) Filament::getPanel(self::PANEL)->getUrl();
    }

    /**
     * A record link given as a Classic page and id (['editinvoice', 12], as the statements and the
     * Trial Balance metal sheet build them): /editinvoice?id=12 for Classic, the matching panel page
     * on a panel request (Classic's own URL when the panel has no page for it).
     */
    public static function legacy(string $page, int|string|null $id = null): string
    {
        $id = ($id === null || $id === '') ? null : (int) $id;

        if (self::isPanel() && ($url = self::panelPage($page, $id)) !== null) {
            return $url;
        }

        return url('/'.$page.($id !== null ? '?id='.$id : ''));
    }

    /**
     * The panel page of a Classic record page, or null when the panel has none. A fixing raised by a
     * bill / invoice / opening ($fixing given and DocumentFixing::owner() set) is never edited on its
     * own: its View page (its Edit action is off there, as Classic /editfixing → /viewfixing).
     */
    public static function panelPage(string $page, ?int $id = null, ?object $fixing = null): ?string
    {
        $record = fn (string $resource, string $name) => $id === null ? null : $resource::getUrl($name, ['record' => $id]);

        return match ($page) {
            'editinvoice' => $record(InvoiceResource::class, 'edit'),
            'editbillwholesale' => $record(BillResource::class, 'edit-wholesale'),
            'editsalesreturn' => $record(SalesReturnResource::class, 'edit'),
            'editpurchasereturn' => $record(PurchaseReturnResource::class, 'edit'),
            // no edit page in the panel: Edit is an action of the View page
            'edittransactionc' => $record(TransactionCurrencyResource::class, 'view'),
            'edittransactionm' => $record(TransactionMetalResource::class, 'view'),
            'editfixing' => $id === null ? null : ($fixing !== null && DocumentFixing::owner($fixing) !== null
                ? FixMetalResource::getUrl('view', ['record' => $id]) : FixMetalResource::editUrl($id)),
            // the Purchase Fixing voucher's edit / view pages
            'editpurchasefixing' => $record(PurchaseFixingResource::class, 'edit'),
            'viewpurchasefixing' => $record(PurchaseFixingResource::class, 'view'),
            'viewfixing' => $record(FixMetalResource::class, 'view'),
            'editjournal' => $record(JournalResource::class, 'edit'),
            'editexpense' => $record(ExpenseResource::class, 'edit'),
            'editincome' => $record(IncomeResource::class, 'edit'),
            'edittransferbt' => $id === null ? null : BankTransferResource::editUrl($id),
            'editopening' => $record(OpeningResource::class, 'edit'),
            'viewopening' => $record(OpeningResource::class, 'view'),
            'editexchangemetal' => $record(ExchangeMetalResource::class, 'edit'),
            'viewopeningsm' => OpeningResource::getUrl('index'),
            'partyopenings' => PartyOpenings::getUrl(),
            'accountopenings' => AccountOpenings::getUrl(),
            'viewpositions' => PositionResource::getUrl('index'),
            'closedpositions' => PositionResource::getUrl('closed'),
            'viewmetalrevaluations' => MetalRevaluationResource::getUrl('index'),
            default => null,
        };
    }
}
