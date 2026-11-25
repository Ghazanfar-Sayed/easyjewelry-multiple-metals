<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Barcodes\BarcodeHistory;
use App\Filament\Pages\Reports\Support\HasMetalTabs;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Pages\Support\PaginatesArrayRecords;
use App\Filament\Resources\TransactionMetals\TransactionMetalResource;
use App\Filament\Support\LegacyOptions;
use App\Services\StockLedgerService;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\ReportPeriod;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ColumnGroup;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Added after the port — "Reports > Stock Ledger" (App\Services\StockLedgerService, shared with
 * the classic /stockledger): QuickBooks' Inventory Valuation Summary and Detail for the jewelry
 * stock. The summary has one line per barcode and per non-barcoded item (opening, in, out,
 * closing in quantity, weights and value); a line opens its detail (?barcode= / ?detail_item=),
 * the dated movements with a running balance, and each movement opens its document.
 *
 * The date filter is the preset list of App\Support\ReportPeriod (opens on the current month);
 * the branch picker only shows for a user who sees every branch.
 *
 * Added with the metal types: a tab per metal the branch shown trades (?metal=, Support\HasMetalTabs),
 * "All metals" first (the default). A metal tab is the report of that metal's items (its item and karat
 * lists too), titled "Stock Ledger — Silver"; "All metals" shows quantities and values only, no gram
 * column. Each item is valued at the rate of its own metal (StockLedgerService). The detail of a line
 * has no tab bar but keeps ?metal= for the way back.
 */
class StockLedger extends ReportPage
{
    use HasMetalTabs;
    use PaginatesArrayRecords;
    use PrintsReport;

    protected static ?string $navigationLabel = 'Stock Ledger';

    protected static ?string $title = 'Stock Ledger';

    protected static string|UnitEnum|null $navigationGroup = 'Stock & Metal';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'reports/stock-ledger';

    protected string $view = 'filament.pages.reports.stock-ledger';

    /** movement direction => Filament colour */
    public const TONES = ['in' => 'success', 'out' => 'danger', 'adjust' => 'warning'];

    #[Url(as: 'detail_item')]
    public ?int $detailItem = null;

    #[Url(as: 'barcode')]
    public ?string $barcode = null;

    protected ?StockLedgerService $service = null;

    protected ?array $report = null;

    protected ?array $detail = null;

    protected ?array $check = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows(['stockledger', 'viewitems']);
    }

    /** Accepts the classic ?period / ?fromdate / ?todate / ?branch / ?kind … as well as ?filters[...]. */
    public function mount(): void
    {
        if (blank($this->filters)) {
            $hide = request()->query('hide');
            $this->filters = array_filter([
                'period' => request()->query('period'),
                'fromdate' => todbdate(request()->query('fromdate'), null),
                'todate' => todbdate(request()->query('todate'), null),
                'branch' => ((int) request()->query('branch', 0)) ?: null,
                'kind' => request()->query('kind'),
                'item' => ((int) request()->query('item', 0)) ?: null,
                'karat' => request()->query('karat'),
                'search' => request()->query('search'),
                'hide_inactive' => $hide === null ? null : (bool) (int) $hide,
            ], fn ($value) => $value !== null && $value !== '');
        }

        $this->filters['period'] = ReportPeriod::fromRequest(
            $this->filters['period'] ?? null,
            $this->filters['fromdate'] ?? null,
            $this->filters['todate'] ?? null,
        );
        $this->filters['hide_inactive'] = (bool) ($this->filters['hide_inactive'] ?? true);

        parent::mount();
    }

    public function isDetail(): bool
    {
        return filled($this->barcode) || (int) $this->detailItem > 0;
    }

    /** Money matters here: "All metals" (quantities and values only) comes first. */
    protected function metalTabsWithAll(): bool
    {
        return true;
    }

    /** The tabs are the metals of the branch shown (every metal for all branches). */
    protected function metalTabsBranch(): int|string|null
    {
        return $this->branchId() ?? 0;
    }

    /** Whether the weight columns show: not on "All metals" (grams of different metals are never added). */
    public function showGrams(): bool
    {
        return ! $this->metalTabs()->isAll();
    }

    /** The metal tabs (summary only) above the filter bar and the list. */
    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                View::make('filament.pages.reports.report-tabs')
                    ->viewData(fn (): array => ['tabs' => $this->metalTabLinks()])
                    ->visible(fn (): bool => ! $this->isDetail() && $this->metalTabs()->show()),
                EmbeddedSchema::make('filtersForm'),
                EmbeddedTable::make(),
            ]);
    }

    public function getTitle(): string|Htmlable
    {
        if (! $this->isDetail()) {
            return $this->metalTabs()->title('Stock Ledger');
        }

        $detail = $this->detail();

        return 'Stock Ledger — '.($detail === null ? 'no movements' : ($detail['barcode'] ?? $detail['item_code']));
    }

    public function getSubheading(): ?string
    {
        return $this->isDetail()
            ? 'Every movement of the period with the running balance; a line opens its document.'
            : 'Opening, in, out and closing stock of every barcode and non-barcoded item, in quantity, weight and value. A line opens its movements.';
    }

    protected function getHeaderActions(): array
    {
        $actions = [];

        if ($this->isDetail()) {
            $actions[] = Action::make('summary')
                ->label('Stock Ledger')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('gray')
                ->url(fn (): string => $this->summaryUrl());

            if (filled($this->barcode)) {
                $actions[] = Action::make('history')
                    ->label('Barcode History')
                    ->icon(Heroicon::OutlinedClock)
                    ->color('gray')
                    ->url(fn (): string => BarcodeHistory::getUrl(['barcode' => $this->barcode]), shouldOpenInNewTab: true);
            }
        }

        $actions[] = $this->printAction();
        $actions[] = $this->exportAction();

        return $actions;
    }

    protected function extraPrintQuery(): array
    {
        return ['detail_item' => $this->detailItem, 'barcode' => $this->barcode];
    }

    protected function filterComponents(): array
    {
        $summaryOnly = fn (): bool => ! $this->isDetail();

        $components = [
            Select::make('period')
                ->label('Date')
                ->options(ReportPeriod::PERIODS)
                ->default(ReportPeriod::DEFAULT)
                ->selectablePlaceholder(false),
            self::fromDatePicker()->visible(fn (Get $get) => ReportPeriod::isCustom($get('period'))),
            self::toDatePicker()->visible(fn (Get $get) => ReportPeriod::isCustom($get('period'))),
        ];

        // the branch picker only appears for a user who sees every branch (legacy rule)
        if ((int) Legacy::branch() === 0) {
            $components[] = Select::make('branch')
                ->label('Branch')
                ->options(fn () => LegacyOptions::branches())
                ->placeholder('All');
        }

        return array_merge($components, [
            Select::make('kind')
                ->label('Kind')
                ->options(['barcoded' => 'Barcoded', 'nonbarcoded' => 'Non-barcoded'])
                ->placeholder('Both')
                ->visible($summaryOnly),
            Select::make('item')
                ->label('Item')
                ->options(fn () => Metal::whereMetal(DB::table('tbl_item'), $this->metalId())->whereIn('barcodeable', [1, 2])->orderBy('item_code')->pluck('item_code', 'id')->all())
                ->searchable()
                ->placeholder('Every item')
                ->visible($summaryOnly),
            Select::make('karat')
                ->label('Karat')
                ->options(fn () => Metal::whereMetal(DB::table('tbl_item'), $this->metalId())->whereIn('barcodeable', [1, 2])->where('karat', '<>', '')->distinct()->orderBy('karat')->pluck('karat', 'karat')->all())
                ->placeholder('Every karat')
                ->visible($summaryOnly),
            TextInput::make('search')
                ->label('Search')
                ->placeholder('Barcode, item code or description')
                ->live(debounce: 500)
                ->visible($summaryOnly),
            Toggle::make('hide_inactive')
                ->label('Hide lines with no movement and no stock')
                ->default(true)
                ->inline(false)
                ->visible($summaryOnly),
        ]);
    }

    // ------------------------------------------------------------------ data

    protected function service(): StockLedgerService
    {
        return $this->service ??= app(StockLedgerService::class);
    }

    /** @return array{0: ?string, 1: ?string} */
    public function period(): array
    {
        return ReportPeriod::range(
            $this->filter('period'),
            is_string($this->filter('fromdate')) ? $this->filter('fromdate') : null,
            is_string($this->filter('todate')) ? $this->filter('todate') : null,
        );
    }

    public function branchId(): ?int
    {
        return StockLedgerService::branchFor($this->filter('branch'));
    }

    protected function options(): array
    {
        return [
            'kind' => $this->filter('kind'),
            'item' => $this->filter('item'),
            'karat' => $this->filter('karat'),
            'search' => $this->filter('search'),
            'hide_inactive' => (bool) ($this->filter('hide_inactive') ?? true),
            'metal' => $this->metalId(),
        ];
    }

    public function report(): array
    {
        [$from, $to] = $this->period();

        return $this->report ??= $this->service()->summary($from, $to, $this->branchId(), $this->options());
    }

    public function detail(): ?array
    {
        if (! $this->isDetail()) {
            return null;
        }

        [$from, $to] = $this->period();

        return $this->detail ??= $this->service()->detail(
            filled($this->barcode) ? null : (int) $this->detailItem,
            filled($this->barcode) ? (string) $this->barcode : null,
            $from,
            $to,
            $this->branchId(),
        );
    }

    public function stockCheck(): array
    {
        return $this->check ??= $this->service()->stockCheck($this->branchId(), $this->options());
    }

    /** The page URL with the current filters and metal tab (+ a detail target). */
    public function pageUrl(array $target = []): string
    {
        $filters = array_filter($this->filters ?? [], fn ($value) => $value !== null && $value !== '' && $value !== []);
        $tabs = $this->metalTabs();

        return static::getUrl().'?'.http_build_query(array_filter(['filters' => $filters, 'metal' => $tabs->show() ? $tabs->current : null] + $target));
    }

    public function summaryUrl(): string
    {
        return $this->pageUrl();
    }

    public function rowUrl(array $row): string
    {
        return $row['kind'] === 'barcoded'
            ? $this->pageUrl(['barcode' => $row['barcode']])
            : $this->pageUrl(['detail_item' => $row['item_id']]);
    }

    /** The Filament page of a movement's document (the classic one where the resource has none). */
    public static function documentUrl(array $line): ?string
    {
        if (($line['doc'] ?? null) === null) {
            return null;
        }

        if ($line['doc'] === 'voucher') {
            return (int) $line['doc_id'] > 0 ? TransactionMetalResource::getUrl('view', ['record' => (int) $line['doc_id']]) : null;
        }

        return BarcodeHistory::documentUrl($line) ?? StockLedgerService::classicUrl($line);
    }

    // ------------------------------------------------------------------ formatting

    public static function qty(float|int|null $value): string
    {
        return number_format((float) $value, 0);
    }

    public static function grams(float|int|null $value): string
    {
        return number_format((float) $value, self::weightAccuracy());
    }

    public static function value(float|int|null $value): string
    {
        return number_format((float) $value, self::amountAccuracy());
    }

    /** A summary / detail row with every bucket flattened to "<bucket>_<metric>" for the table columns. */
    protected static function flatten(array $row, array $buckets): array
    {
        foreach ($buckets as $bucket) {
            foreach (StockLedgerService::METRICS as $metric) {
                $row[$bucket.'_'.$metric] = $row[$bucket][$metric] ?? 0.0;
            }
        }

        return $row;
    }

    /** @return list<array<string, mixed>> */
    public function detailRecords(): array
    {
        $detail = $this->detail();
        if ($detail === null) {
            return [];
        }

        $edge = fn (string $label, array $balance, string $date) => self::flatten([
            '_edge' => true, 'label' => $label, 'direction' => 'edge', 'date_display' => $date, 'document' => '', 'reference' => '',
            'party' => '', 'branch_name' => '', 'barcode' => '', 'doc' => null, 'doc_id' => 0, 'note' => '', 'deemed' => false,
            'change' => StockLedgerService::blankBucket(), 'balance' => $balance,
        ], ['change', 'balance']);

        $records = ['opening' => $edge('Opening balance', $detail['opening'], $detail['from'] ? date('d/M/Y', strtotime($detail['from'])) : '')];

        foreach ($detail['lines'] as $i => $line) {
            $line['change'] = ['qty' => $line['qty'], 'gweight' => $line['gweight'], 'pweight' => $line['pweight'], 'value' => $line['value']];
            $records['l'.$i] = self::flatten($line + ['_edge' => false], ['change', 'balance']);
        }

        $records['closing'] = $edge('Closing balance', $detail['closing'], $detail['to'] ? date('d/M/Y', strtotime($detail['to'])) : '');

        return $records;
    }

    // ------------------------------------------------------------------ table

    public function table(Table $table): Table
    {
        return $this->isDetail() ? $this->detailTable($table) : $this->summaryTable($table);
    }

    protected function summaryTable(Table $table): Table
    {
        // "All metals" has no weight column: grams of different metals are never added (worked out
        // when drawn, so a branch picked in the filters that trades one metal shows them again)
        $grams = fn (): bool => $this->showGrams();
        $group = fn (string $bucket, string $label, bool $gweightVisible) => ColumnGroup::make($label, [
            TextColumn::make($bucket.'_qty')->label('Qty')->alignEnd()->formatStateUsing(fn ($state) => self::qty($state)),
            TextColumn::make($bucket.'_gweight')->label('G.Wt')->alignEnd()->formatStateUsing(fn ($state) => self::grams($state))
                ->toggleable(isToggledHiddenByDefault: ! $gweightVisible)
                ->visible($grams),
            TextColumn::make($bucket.'_pweight')->label('P.Wt')->alignEnd()->formatStateUsing(fn ($state) => self::grams($state))
                ->visible($grams),
            TextColumn::make($bucket.'_value')->label('Value')->alignEnd()->formatStateUsing(fn ($state) => self::value($state))
                ->weight($bucket === 'closing' ? 'bold' : null)
                ->suffix(fn (array $record) => $record['deemed'] ? ' ≈' : '')
                ->tooltip(fn (array $record) => $record['deemed'] ? 'Part of this value is deemed: no price on the document' : null),
        ])->alignCenter();

        return $table
            ->records(fn (int|string $page, int|string $recordsPerPage) => $this->paginateArray(
                // keyed by line ("b:<barcode>" / "i:<item id>") so a record keeps its key across pages
                array_column(array_map(fn (array $row) => self::flatten($row, ['opening', 'in', 'out', 'closing']), $this->report()['rows']), null, 'key'),
                $page,
                $recordsPerPage,
            ))
            ->paginated([25, 50, 100, 'all'])
            ->defaultPaginationPageOption(50)
            ->striped()
            ->recordUrl(fn (array $record): string => $this->rowUrl($record))
            ->emptyStateHeading('No stock in this period')
            ->columns([
                TextColumn::make('item_code')->label('Item')->weight('bold')
                    ->description(fn (array $record) => $record['description'] !== '' ? $record['description'] : null),
                TextColumn::make('barcode')->label('Barcode')->placeholder('—')->color('primary'),
                TextColumn::make('kind')->label('Kind')->badge()
                    ->formatStateUsing(fn (string $state) => $state === 'barcoded' ? 'Barcoded' : 'Non-barcoded')
                    ->color(fn (string $state) => $state === 'barcoded' ? 'info' : 'gray'),
                TextColumn::make('status')->label('Status')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                $group('opening', 'Opening', false),
                $group('in', 'In', false),
                $group('out', 'Out', false),
                $group('closing', 'Closing', true),
            ]);
    }

    protected function detailTable(Table $table): Table
    {
        $showBarcode = ($this->detail()['barcoded'] ?? false) && blank($this->barcode);

        $group = fn (string $bucket, string $label) => ColumnGroup::make($label, [
            TextColumn::make($bucket.'_qty')->label('Qty')->alignEnd()
                ->formatStateUsing(fn ($state, array $record) => $bucket === 'change' && $record['_edge'] ? '' : self::qty($state)),
            TextColumn::make($bucket.'_gweight')->label('G.Wt')->alignEnd()
                ->formatStateUsing(fn ($state, array $record) => $bucket === 'change' && $record['_edge'] ? '' : self::grams($state)),
            TextColumn::make($bucket.'_pweight')->label('P.Wt')->alignEnd()
                ->formatStateUsing(fn ($state, array $record) => $bucket === 'change' && $record['_edge'] ? '' : self::grams($state)),
            TextColumn::make($bucket.'_value')->label('Value')->alignEnd()
                ->formatStateUsing(fn ($state, array $record) => $bucket === 'change' && $record['_edge'] ? '' : self::value($state))
                ->weight($bucket === 'balance' ? 'bold' : null),
        ])->alignCenter();

        return $table
            ->records(fn (): array => $this->detailRecords())
            ->paginated(false)
            ->striped()
            ->recordClasses(fn (array $record): ?string => $record['_edge'] ? 'ej-sl-edge' : null)
            ->emptyStateHeading('No movements of this line in your branch')
            ->columns([
                TextColumn::make('date_display')->label('Date')->weight('bold')->color('danger'),
                TextColumn::make('label')->label('Transaction')
                    ->badge(fn (array $record) => ! $record['_edge'])
                    ->weight(fn (array $record) => $record['_edge'] ? 'bold' : null)
                    ->color(fn (array $record) => self::TONES[$record['direction']] ?? null)
                    ->description(fn (array $record) => $record['note'] !== '' ? $record['note'] : null),
                TextColumn::make('document')->label('Document')
                    ->description(fn (array $record) => $record['reference'] !== '' ? $record['reference'] : null)
                    ->url(fn (array $record): ?string => $record['_edge'] ? null : self::documentUrl($record), shouldOpenInNewTab: true)
                    ->color(fn (array $record) => ! $record['_edge'] && self::documentUrl($record) ? 'primary' : null),
                TextColumn::make('barcode')->label('Barcode')->visible($showBarcode)
                    ->url(fn (array $record): ?string => $record['_edge'] || $record['barcode'] === '' ? null : $this->pageUrl(['barcode' => $record['barcode']]))
                    ->color('primary'),
                TextColumn::make('party')->label('Party')->wrap(),
                TextColumn::make('branch_name')->label('Branch'),
                $group('change', 'Change'),
                $group('balance', 'Balance'),
            ]);
    }
}
