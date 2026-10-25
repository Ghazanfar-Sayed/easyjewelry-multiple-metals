<?php

namespace App\Filament\Pages\Reports\GoldLedger;

use App\Filament\Pages\Reports\ReportPage;
use App\Filament\Pages\Reports\Support\PaginatesRowArrays;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Resources\Bills\BillResource;
use App\Filament\Resources\ExchangeMetals\ExchangeMetalResource;
use App\Filament\Resources\FixMetals\FixMetalResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Openings\OpeningResource;
use App\Filament\Resources\Parties\PartyResource;
use App\Filament\Resources\PurchaseReturns\PurchaseReturnResource;
use App\Filament\Resources\SalesReturns\SalesReturnResource;
use App\Filament\Resources\TransactionMetals\TransactionMetalResource;
use App\Filament\Support\LegacyOptions;
use App\Services\GoldLedger\Reports\LedgerFilters;
use App\Support\GoldLedger\Dec;
use App\Support\GoldLedger\EventKind;
use App\Support\GoldLedger\ItemMetal;
use App\Support\GoldLedger\SourceType;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\ReportPeriod;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Base of the "Gold Ledger" report pages — port-era pages with no legacy file, the panel side of
 * the gold ledger (README "Gold ledger"). Every figure comes from App\Services\GoldLedger\Reports\*,
 * which read the posted ledger; the pages only pick the filters and format the result.
 *
 *  - filters: the live header form of ReportPage (?filters[...]); the Classic query keys of
 *    LedgerFilters::from() (?fromdate, ?todate, ?branch, ?item, ?karat, ?barcode, ?kind, ?metal,
 *    ?period) are accepted too, so a link from the Classic twin lands on the same view;
 *  - the period is the ReportPeriod preset list of the Profit & Loss Statement (From / To only on
 *    "Custom Date"); the branch picker only shows for a user who sees every branch (legacy rule),
 *    a branch user is always held to their own branch;
 *  - every quantity / amount arrives as a Brick\Math\BigDecimal and is turned into a float only to
 *    be printed (Dec::float() + the weight / amount accuracy of the settings) — never summed here;
 *  - the page content is: filters, the page's figure blocks (a Blade view), then the table.
 */
abstract class GoldLedgerPage extends ReportPage
{
    use PaginatesRowArrays;
    use PrintsReport;

    protected static string|UnitEnum|null $navigationGroup = 'Gold Ledger';

    protected string $view = 'filament.pages.reports.gold-ledger.page';

    /** The Classic / LedgerFilters query keys a link may carry instead of ?filters[...]. */
    protected const QUERY_KEYS = ['period', 'branch', 'item', 'karat', 'barcode', 'kind', 'metal', 'rate'];

    /** The labels of tbl_ledger_event.flags. */
    public const FLAG_LABELS = [
        'deemed' => 'Cost estimated',
        'uncovered' => 'Uncovered',
        'unlinked' => 'Return not linked',
    ];

    public const FLAG_HINTS = [
        'deemed' => 'No making layer was left: the cost is the item\'s last making cost (deemed)',
        'uncovered' => 'Sold while no priced gold covered these grams (history before go-live): excluded from the realised result',
        'unlinked' => 'The return could not be traced to its sale: re-entered at the refunded price',
    ];

    /** Per-request cache of the page's report, keyed by the filter state it was built for. */
    protected ?array $reportCache = null;

    protected ?string $reportKey = null;

    /** @var array<string, bool> resource => the user may open it (per request) */
    protected array $linkable = [];

    private static ?string $currency = null;

    /** The same audience as the other P&L pages (Position & Non-Barcoded Profit, P&L Statement). */
    public static function canAccess(): bool
    {
        return LegacyAccess::allows('profitandlosssheet');
    }

    public function mount(): void
    {
        $filters = is_array($this->filters) ? $this->filters : [];

        foreach (['fromdate', 'todate'] as $field) {
            $value = request()->query($field);
            if (! isset($filters[$field]) && is_string($value) && $value !== '') {
                $filters[$field] = todbdate($value, null);
            }
        }

        foreach (static::QUERY_KEYS as $field) {
            $value = request()->query($field);
            if (! isset($filters[$field]) && is_scalar($value) && (string) $value !== '') {
                $filters[$field] = (string) $value;
            }
        }

        if ($this->usesPeriod()) {
            // dates but no period (a Classic link, an old bookmark) is a custom range
            $filters['period'] = ReportPeriod::fromRequest(
                isset($filters['period']) ? (string) $filters['period'] : null,
                $filters['fromdate'] ?? null,
                $filters['todate'] ?? null,
            );
        }

        $this->filters = $filters + $this->defaultFilters();

        parent::mount();
    }

    /** Values the form starts with when the request does not carry them. */
    protected function defaultFilters(): array
    {
        return ['branch' => 0, 'metal' => ItemMetal::GOLD];
    }

    /** False for the pages that have no period (valuation, obligations, reconciliation). */
    protected function usesPeriod(): bool
    {
        return true;
    }

    /** A new filter starts the list again at page 1. */
    public function updatedFilters(): void
    {
        $this->resetPage($this->getTablePaginationPageName());
    }

    protected function getHeaderActions(): array
    {
        return [$this->printAction()];
    }

    /** Filters, the page's figure blocks, then the table. */
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('filtersForm'),
            View::make('filament.pages.reports.gold-ledger.'.$this->blocksView())
                ->viewData(fn (): array => $this->blocks()),
            EmbeddedTable::make(),
        ]);
    }

    /** The Blade view (resources/views/filament/pages/reports/gold-ledger/<name>) of the figure blocks. */
    abstract protected function blocksView(): string;

    /** @return array<string, mixed> the data of the figure blocks, already formatted for display */
    abstract protected function blocks(): array;

    /** The report of the current filter state, built once per request (and again when a filter changes). */
    protected function cached(callable $build): array
    {
        $key = md5(json_encode($this->filters));

        if ($this->reportCache === null || $this->reportKey !== $key) {
            $this->reportCache = $build();
            $this->reportKey = $key;
        }

        return $this->reportCache;
    }

    protected function forgetReport(): void
    {
        $this->reportCache = null;
        $this->reportKey = null;
    }

    // ---------------------------------------------------------------- filters

    /** The LedgerFilters of the current filter state (a branch user is held to their own branch). */
    public function ledgerFilters(): LedgerFilters
    {
        if ($this->usesPeriod()) {
            [$from, $to] = ReportPeriod::range(
                $this->filter('period'),
                is_string($this->filter('fromdate')) ? $this->filter('fromdate') : null,
                is_string($this->filter('todate')) ? $this->filter('todate') : null,
            );
        } else {
            $from = null;
            $to = is_string($this->filter('todate')) ? $this->filter('todate') : null;
        }

        return LedgerFilters::from([
            'fromdate' => $from,
            'todate' => $to,
            'branch' => Legacy::branch() !== 0 ? Legacy::branch() : $this->filter('branch'),
            'item' => $this->filter('item'),
            'karat' => $this->filter('karat'),
            'barcode' => $this->filter('barcode'),
            'kind' => $this->filter('kind'),
            'metal' => $this->filter('metal') ?? ItemMetal::GOLD,
        ]);
    }

    public static function branchLabel(?int $branch): string
    {
        return $branch === null ? 'All branches' : (string) (LegacyOptions::branches()[$branch] ?? 'Branch #'.$branch);
    }

    /** The filter state as ?filters[...] for a link to another Gold Ledger page. */
    protected function linkFilters(array $keys = ['period', 'fromdate', 'todate', 'branch', 'metal']): array
    {
        return array_filter(
            array_intersect_key($this->filters ?? [], array_flip($keys)),
            fn ($value) => $value !== null && $value !== '',
        );
    }

    /** @return array<Component> the ReportPeriod preset + the custom From / To boxes */
    protected static function periodComponents(): array
    {
        return [
            Select::make('period')
                ->label('Date')
                ->options(ReportPeriod::PERIODS)
                ->default(ReportPeriod::DEFAULT)
                ->selectablePlaceholder(false),
            self::fromDatePicker()->visible(fn (Get $get) => ReportPeriod::isCustom($get('period'))),
            self::toDatePicker()->visible(fn (Get $get) => ReportPeriod::isCustom($get('period'))),
        ];
    }

    protected static function branchSelect(): Select
    {
        return Select::make('branch')
            ->label('Branch')
            ->options(fn () => [0 => 'All'] + LegacyOptions::branches())
            ->default(0)
            ->selectablePlaceholder(false)
            ->visible(fn () => Legacy::branch() === 0);
    }

    protected static function itemSelect(): Select
    {
        return Select::make('item')
            ->label('Item')
            ->placeholder('All items')
            ->searchable()
            ->getSearchResultsUsing(fn (string $search): array => DB::table('tbl_item')
                ->where(fn ($q) => $q->where('item_code', 'like', '%'.$search.'%')->orWhere('description', 'like', '%'.$search.'%'))
                ->orderBy('item_code')->limit(50)->pluck('item_code', 'id')->all())
            ->getOptionLabelUsing(fn ($value): ?string => DB::table('tbl_item')->where('id', (int) $value)->value('item_code'));
    }

    protected static function karatSelect(): Select
    {
        return Select::make('karat')
            ->label('Karat')
            ->placeholder('All karats')
            ->options(fn (): array => DB::table('tbl_item')->whereNotNull('karat')->where('karat', '!=', '')
                ->distinct()->orderBy('karat')->pluck('karat', 'karat')->all());
    }

    protected static function barcodeInput(): TextInput
    {
        return TextInput::make('barcode')
            ->label('Barcode')
            ->placeholder('Any barcode')
            ->live(onBlur: true);
    }

    /** @param  list<int>  $kinds  EventKind::GOLD or EventKind::MAKING */
    protected static function kindSelect(array $kinds): Select
    {
        return Select::make('kind')
            ->label('Transaction type')
            ->placeholder('All types')
            ->options(array_combine($kinds, array_map(fn (int $kind) => EventKind::label($kind), $kinds)));
    }

    protected static function metalSelect(): Select
    {
        return Select::make('metal')
            ->label('Metal')
            ->options(array_intersect_key(ItemMetal::OPTIONS, array_flip(ItemMetal::PRICED)))
            ->default(ItemMetal::GOLD)
            ->selectablePlaceholder(false);
    }

    // ------------------------------------------------------------- formatting

    public static function currency(): string
    {
        return self::$currency ??= (string) fetchcurrencyabb(1);
    }

    /** "1,234.567 <b>g</b>" */
    public static function grams(mixed $value): string
    {
        return self::amount(Dec::float($value), self::weightAccuracy(), 'g');
    }

    /** "1,234.56 <b>AED</b>" (base currency) */
    public static function cash(mixed $value): string
    {
        return self::amount(Dec::float($value), self::amountAccuracy(), self::currency());
    }

    /** "120.00 <b>AED/g</b>"; an empty cell when there is no rate (nothing to divide by). */
    public static function perGram(mixed $value): string
    {
        return $value === null ? '' : self::amount(Dec::float($value), self::amountAccuracy(), self::currency().'/g');
    }

    /** 0.916, 0.750, 0.9167 — at least three decimals, never a rounded-away digit. */
    public static function purity(mixed $value): string
    {
        [$int, $fraction] = explode('.', number_format(Dec::float($value), 6, '.', ''));

        return $int.'.'.str_pad(rtrim($fraction, '0'), 3, '0');
    }

    public static function negative(mixed $value): bool
    {
        return Dec::float($value) < -0.0000005;
    }

    /** The ej-rt colour class of a result: green above 0, red below. */
    public static function tone(mixed $value): string
    {
        $float = Dec::float($value);

        return abs($float) < 0.0000005 ? 'ej-rt-zero' : ($float < 0 ? 'ej-rt-neg' : 'ej-rt-pos');
    }

    public static function dmy(?string $date): string
    {
        return blank($date) || str_starts_with((string) $date, '0000') ? '' : date('d/m/Y', strtotime((string) $date));
    }

    /** @param  list<string>  $flags */
    public static function flagLabels(array $flags): array
    {
        return array_values(array_map(fn (string $flag) => self::FLAG_LABELS[$flag] ?? $flag, $flags));
    }

    // ------------------------------------------------------------------ links

    /**
     * The panel page of a ledger source document (the view page where a resource exists), or null
     * when there is none or the user may not open it.
     */
    public function documentUrl(string $type, int $id): ?string
    {
        if ($id <= 0) {
            return null;
        }

        [$resource, $page] = match ($type) {
            SourceType::INVOICE => [InvoiceResource::class, 'view'],
            SourceType::BILL => [BillResource::class, 'view'],
            SourceType::SALES_RETURN => [SalesReturnResource::class, 'view'],
            SourceType::PURCHASE_RETURN => [PurchaseReturnResource::class, 'view'],
            SourceType::FIXING => [FixMetalResource::class, 'view'],
            SourceType::EXCHANGE => [ExchangeMetalResource::class, 'view'],
            SourceType::VOUCHER => [TransactionMetalResource::class, 'view'],
            SourceType::OPENING => [OpeningResource::class, 'view'],
            SourceType::PARTY_OPENING => [PartyResource::class, 'edit'],
            default => [null, null],
        };

        if ($resource === null || ! ($this->linkable[$resource] ??= $resource::canAccess())) {
            return null;
        }

        return $resource::getUrl($page, ['record' => $id]);
    }
}
