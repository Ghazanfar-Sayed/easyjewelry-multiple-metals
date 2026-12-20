<?php

namespace App\Filament\Pages;

use App\Filament\Pages\DailyReport\BankTransfers;
use App\Filament\Pages\DailyReport\Cheques;
use App\Filament\Pages\DailyReport\Exchanges;
use App\Filament\Pages\DailyReport\Fixings;
use App\Filament\Pages\DailyReport\Incomes;
use App\Filament\Pages\DailyReport\Journals;
use App\Filament\Pages\DailyReport\MetalTransactions;
use App\Filament\Pages\DailyReport\Paid;
use App\Filament\Pages\DailyReport\PurchaseReturns;
use App\Filament\Pages\DailyReport\Purchases;
use App\Filament\Pages\DailyReport\Received;
use App\Filament\Pages\DailyReport\Revaluations;
use App\Filament\Pages\DailyReport\Sales;
use App\Filament\Pages\DailyReport\SalesReturns;
use App\Filament\Support\LegacyOptions;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Filament replacement for dailyreport.php / dashboard.php (the legacy
 * "Daily Report" sidebar link). One section per legacy table, in the legacy
 * order, each rendered by a TableWidget under app/Filament/Pages/DailyReport:
 *
 *   Sales, Received, Purchases, Paid, Sales Returns, Purchase Returns,
 *   Cheques, Journals, Bank Transfer, Exchanges, Metal Transactions, Fixings,
 *   and the port-era Metal Revaluations.
 *
 * The header form holds the legacy filters: a single date (?fromdate, which the
 * legacy page used as both from- and to-date) and — for users whose session
 * branch is 0 — the branch (?branch, 0/empty = every branch, the "branch"
 * sentinel of DailyreportController).
 *
 * @property-read Schema $filtersForm
 */
class DailyReport extends Page
{
    use HasFiltersForm;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartBar;

    protected static string|UnitEnum|null $navigationGroup = null;

    protected static ?string $navigationLabel = 'Daily Report';

    protected static ?string $title = 'Daily Report';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'daily-report';

    /**
     * The chosen date/branch live only as long as this page instance: HasFilters
     * declares the property with #[Url] (so the date went into ?filters[...] and a
     * browser refresh replayed it), and redeclaring it here without the attribute
     * keeps it out of the URL. A fresh load or refresh opens on today again.
     *
     * @var array<string, mixed>|null
     */
    public ?array $filters = null;

    /** The legacy sections, in the order dailyreport.php printed them. */
    public const SECTIONS = [
        Sales::class,
        Received::class,
        Purchases::class,
        Paid::class,
        SalesReturns::class,
        PurchaseReturns::class,
        Cheques::class,
        Incomes::class,
        Journals::class,
        BankTransfers::class,
        Exchanges::class,
        MetalTransactions::class,
        Fixings::class,
        Revaluations::class,
    ];

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('dailyreport');
    }

    /** Nor are the filters kept in the session (HasFilters' default), for the same reason. */
    public function persistsFiltersInSession(): bool
    {
        return false;
    }

    /**
     * Legacy date handling: no ?fromdate = today, otherwise
     * todbdate($_GET['fromdate']) used as both from- and to-date.
     *
     * @param  array<string, mixed>|null  $filters
     */
    public static function date(?array $filters): string
    {
        $value = $filters['fromdate'] ?? null;

        return todbdate(is_string($value) ? $value : null, date('Y-m-d')) ?? date('Y-m-d');
    }

    /**
     * Legacy branch handling: the session branch wins; a branch-0 user may pick
     * ?branch=, and 0/empty means "every branch" (the "branch" sentinel).
     *
     * @param  array<string, mixed>|null  $filters
     */
    public static function branch(?array $filters): int|string
    {
        if (Legacy::branch() != 0) {
            return Legacy::branch();
        }

        $value = $filters['branch'] ?? null;

        if ($value === null || $value === '' || (int) $value == 0) {
            return 'branch';
        }

        return (int) $value;
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(2)
                    ->schema([
                        DatePicker::make('fromdate')
                            ->label('Date')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->default(date('Y-m-d')),

                        Select::make('branch')
                            ->label('Branch')
                            ->options(fn () => [0 => 'All'] + LegacyOptions::branches())
                            ->default(0)
                            ->selectablePlaceholder(false)
                            // legacy: only a user whose session branch is 0 may pick
                            ->visible(fn () => Legacy::branch() === 0),
                    ]),
            ]);
    }

    public function getSubheading(): string
    {
        return date('d/M/Y', strtotime(self::date($this->filters)));
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                EmbeddedSchema::make('filtersForm'),
                $this->getSectionsContentComponent(),
            ]);
    }

    public function getSectionsContentComponent(): Component
    {
        return Grid::make(1)
            ->schema(fn (): array => $this->getWidgetsSchemaComponents(self::SECTIONS));
    }
}
