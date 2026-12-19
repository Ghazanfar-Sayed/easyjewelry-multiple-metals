<?php

namespace App\Filament\Pages\Reports\Support;

use App\Filament\Pages\Barcodes\BarcodeHistory;
use App\Filament\Pages\Reports\PartyStatement;
use App\Filament\Pages\Reports\Vat\VatRegisterPage;
use App\Models\PartyType;
use App\Services\PurchaseAnalysisService;
use App\Services\TradeAnalysis;
use App\Services\VatRegisterService;
use App\Support\Legacy;
use App\Support\MetalTabs;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * The tabs added after the port to a TabbedReportPage, drawn from a TradeAnalysis: the Sales
 * Report from SalesAnalysisService, the Purchase Report from PurchaseAnalysisService, with the same
 * figures as their classic pages (TradeAnalysisController).
 *
 *  - By Supplier  → one row per supplier, "Items" opens the Item Summary of that supplier;
 *  - By Purity    → one row per karat, "Items" opens the Item Summary of that karat;
 *  - By Month     → one row per month, compared with the month before and with the same days last
 *    year on the "Compare on" figure, filterable by supplier and karat; "Items" opens the Item
 *    Summary of that month;
 *  - Item Summary → one row per item, filterable by supplier and karat; "View" opens the page's
 *    existing By Item detail;
 *  - By Customer / Supplier Type → one row per party type, the button opens the per-party tab of
 *    that type (partyTab(); sales only);
 *  - Profit By Customer (sales) → per customer, making charged against the making cost of the
 *    pieces sold — the metal is not costed; filterable by party type, "View" opens the legacy party
 *    detail (partyDetail());
 *  - Expenses By Customer / Supplier → the expense cheques paid to those parties, "Statement"
 *    opens the party statement;
 *  - Stock By Supplier (purchases) → the stock on hand now by the party it came in from;
 *  - Fix / Unfix Invoices (Bills) → one row per document of that type; Over 55,000 → the documents worth
 *    at least the threshold (default AED 55,000) with the party's nationality, ID and residence
 *    and the cash received against them; "View" opens the document;
 *  - Fix / Unfix Barcodes (purchases) → one row per barcoded piece of a bill of that type with its
 *    supplier, filterable by In stock / Out of stock / All; "History" opens the barcode history;
 *  - Zero Rated / Tax Paid → the VAT registers of VatRegisterService (VatRegisterPage draws them);
 *  - Repeat Customers → the parties with at least N documents (default 2), filterable by
 *    nationality; By Nationality → one row per nationality, the button opens its customers.
 *
 * The page lists the tabs it shows in its TABS (with the legacy page that allows each) and hands
 * its getSubheading(), filterComponents() and table() to this trait when isAnalysisTab().
 *
 * Metal types: the page's metal tab bar (TabbedReportPage, HasMetalTabs, ?metal=) is read through
 * analysisMetal(). A metal tab sums only that metal's document lines (the TradeAnalysis ?int $metal)
 * and calls the metal value "Silver Value"; "All metals" (null) is money only — the gram columns
 * (TradeAnalysis::GRAM_FIGURES) are hidden — and equals the figures of before the metal types; "By
 * Purity" then names the metal of every karat row. The tabs of whole-document money that belongs to
 * no metal (HEADER_ONLY_TABS: Expenses, Zero Rated, Tax Paid, Over 55,000) list nothing on a metal tab
 * and say so; Fix / Unfix documents on a metal tab show the Net of that metal's lines instead of the
 * document's VAT and Amount.
 */
trait AnalysisTabs
{
    /** The tab keys this trait draws (their labels are the page's TABS). */
    public const ANALYSIS_TABS = [
        'supplier', 'purity', 'month', 'itemsummary', 'partytype', 'profit', 'expenses', 'stock',
        'fixinvoices', 'unfixinvoices', 'fixbarcodes', 'unfixbarcodes', 'zerorated', 'taxpaid', 'over55k', 'repeat', 'nationality',
    ];

    /** The VatRegisterService register a VAT tab draws. */
    private const VAT_TABS = ['zerorated' => 'zerorated', 'taxpaid' => 'sales'];

    /** The tabs of whole-document money (cheques, VAT, totals): no metal, listed on "All metals" only. */
    public const HEADER_ONLY_TABS = ['expenses', 'zerorated', 'taxpaid', 'over55k'];

    abstract protected function analysis(): TradeAnalysis;

    /** The By Item detail page an Item Summary row opens. */
    abstract protected static function analysisItemDetail(): string;

    /** The legacy By Party detail page a Profit / Repeat Customers row opens. */
    abstract protected static function partyDetail(): string;

    /** The per-party tab a party-type row opens ('profit'), or null for none. */
    abstract protected static function partyTab(): ?string;

    public function isAnalysisTab(): bool
    {
        return in_array($this->currentTab(), self::ANALYSIS_TABS, true);
    }

    /** The metal the open metal tab sums: null = every line ("All metals", or one metal and no tab bar). */
    protected function analysisMetal(): ?int
    {
        return $this->metalTabs()->show() ? $this->metalId() : null;
    }

    /** The title of the metal value: "Silver Value" on a metal tab, "Metal Value" otherwise. */
    protected function metalValueLabel(): string
    {
        return $this->analysisMetal() !== null ? $this->metalTabs()->label().' Value' : 'Metal Value';
    }

    /** A tab of whole-document money opened on a metal tab: it lists nothing. */
    protected function headerOnlyOnMetal(): bool
    {
        return in_array($this->currentTab(), self::HEADER_ONLY_TABS, true) && $this->analysisMetal() !== null;
    }

    /**
     * The note under the metal tab bar (TabbedReportPage): on a tab of whole-document money opened on
     * a metal tab, that it lists nothing; otherwise the page's own ("only this metal's lines …").
     */
    public function metalTabNote(): ?string
    {
        if ($this->isAnalysisTab() && $this->headerOnlyOnMetal()) {
            return 'These amounts (cheques, VAT, whole '.$this->analysis()::DOCUMENT.' totals) belong to no metal: they are listed on All metals only.';
        }

        return parent::metalTabNote();
    }

    /** "All metals" in the subheading: money only (the metal tabs carry the page's note instead). */
    protected function metalNote(): ?string
    {
        return $this->isAllMetals() ? 'All metals: money only, open a metal tab for its grams' : null;
    }

    protected function analysisSubheading(): string
    {
        $analysis = $this->analysis();
        $tab = $this->currentTab();
        $title = $analysis::NOUN.' Report '.static::TABS[$tab][0];
        $money = strtolower($analysis::NET_LABEL).', VAT free, metal value on Fix '.$analysis::DOCUMENT.'s only';
        $onMetal = $this->analysisMetal() !== null;

        return implode(' — ', array_filter([...match ($tab) {
            'supplier', 'purity', 'partytype' => [$title, $money],
            'month' => [$title, 'compared on '.$analysis::measures()[$this->measure()], ...$this->narrowedTo()],
            'profit' => [$title, 'making charged − making cost of the pieces sold; the metal is not costed', ...$this->narrowedTo()],
            'expenses' => [$title, 'cheques on Expense accounts paid to '.strtolower($analysis::ROLE).'s, VAT free'],
            'stock' => [$title, 'on hand now, by the party each piece came in from', ...$this->narrowedTo()],
            'fixinvoices' => [$title, 'one row per Fix '.$analysis::DOCUMENT.', its metal priced at the agreed rate'.($onMetal ? '' : '; Amount = its total with VAT')],
            'unfixinvoices' => [$title, 'one row per Unfix '.$analysis::DOCUMENT.': only the making is charged, the weight stays open'.($onMetal ? '' : '; Amount = its making with VAT')],
            'zerorated', 'taxpaid' => [$title, VatRegisterService::REGISTERS[self::VAT_TABS[$tab]]['note']],
            'fixbarcodes', 'unfixbarcodes' => [$title, 'one row per barcoded piece of a '.($tab === 'fixbarcodes' ? 'Fix' : 'Unfix').' bill with its supplier; a transferred piece is shown where it is now', PurchaseAnalysisService::AVAILABILITY[$this->availability()]],
            'over55k' => [$title, $analysis::DOCUMENT.'s of '.fetchcurrencyabb(1).' '.number_format($this->threshold()).' or more (the cash-transaction reporting threshold for dealers in precious metals and stones), with the cash received against them'],
            'repeat' => [$title, ...$this->narrowedTo()],
            'nationality' => [$title, $money],
            default => [$title, ...$this->narrowedTo()],
        }, $this->metalNote()]));
    }

    /** @return array<Component> */
    protected function analysisFilters(): array
    {
        $tab = $this->currentTab();

        $karat = Select::make('karat')
            ->label('Karat')
            ->placeholder('All karats')
            ->options(fn () => $this->analysis()->karatOptions($this->analysisMetal()));

        // the stock is what is on hand now: no dates
        if ($tab === 'stock') {
            return [$karat];
        }

        $components = [
            self::fromDatePicker()->helperText($tab === 'month' ? 'Empty = the last 12 months.' : 'Empty = 1970-01-01, like the legacy page.'),
            self::toDatePicker()->helperText('Empty = today.'),
        ];

        if (in_array($tab, ['fixbarcodes', 'unfixbarcodes'], true)) {
            $components[] = Select::make('available')
                ->label('Stock')
                ->placeholder('In stock')
                ->options(PurchaseAnalysisService::AVAILABILITY);
        }

        if ($tab === 'over55k') {
            $components[] = TextInput::make('threshold')
                ->label('At least ('.fetchcurrencyabb(1).')')
                ->numeric()
                ->minValue(0)
                ->placeholder('55,000');
        }

        if ($tab === 'repeat') {
            $components[] = TextInput::make('mininvoices')
                ->label('At least … '.$this->analysis()::DOCUMENT.'s')
                ->integer()
                ->minValue(1)
                ->placeholder('2');
            $components[] = Select::make('nationality')
                ->label('Nationality')
                ->placeholder('All nationalities')
                ->searchable()
                ->options(fn () => $this->analysis()->nationalityOptions());
        }

        if ($tab === 'profit') {
            $components[] = Select::make('type')
                ->label($this->analysis()::ROLE.' Type')
                ->placeholder('All types')
                ->options(fn () => PartyType::options());
        }

        if ($tab === 'month') {
            // "All metals" never compares grams of different metals
            $measures = array_diff_key($this->analysis()::measures(), $this->isAllMetals() ? array_flip(TradeAnalysis::GRAM_FIGURES) : []);
            $components[] = Select::make('measure')
                ->label('Compare on')
                ->placeholder($measures['net'])
                ->options(array_slice($measures, 1));
        }

        if (in_array($tab, ['month', 'itemsummary'], true)) {
            $components[] = Select::make('supplier')
                ->label('Supplier')
                ->placeholder('All suppliers')
                ->searchable()
                ->options(fn () => $this->analysis()->supplierOptions());
            $components[] = $karat;
        }

        return $components;
    }

    protected function analysisTable(Table $table): Table
    {
        $tab = $this->currentTab();

        $role = $this->analysis()::ROLE;
        $link = fn (string $label, $icon): Action => Action::make('link')
            ->label($label)
            ->icon($icon)
            ->color('primary')
            ->url(fn (array $record): ?string => $record['_link'] ?? null)
            ->visible(fn (array $record): bool => filled($record['_link'] ?? null));

        $onMetal = $this->analysisMetal() !== null;
        $allMetals = $this->isAllMetals();

        return $table
            ->records(fn (): array => $this->headerOnlyOnMetal() ? [] : match ($tab) {
                'supplier' => $this->supplierRows(),
                'purity' => $this->purityRows(),
                'month' => $this->monthRows(),
                'partytype' => $this->partyTypeRows(),
                'profit' => $this->partySummaryRows(),
                'expenses' => $this->expenseRows(),
                'stock' => $this->stockRows(),
                'fixinvoices', 'unfixinvoices', 'over55k' => $this->documentRows(),
                'fixbarcodes', 'unfixbarcodes' => $this->barcodeRows(),
                'zerorated', 'taxpaid' => VatRegisterPage::registerRows(self::VAT_TABS[$tab], $this->dateFilter('fromdate'), $this->dateFilter('todate'), Legacy::sessionBranch()),
                'repeat' => $this->partySummaryRows(),
                'nationality' => $this->nationalityRows(),
                default => $this->itemSummaryRows(),
            })
            ->paginated(false)
            ->striped()
            ->columns(match ($tab) {
                'supplier' => [self::cell('label', 'Supplier')->wrap(), ...$this->analysisColumns()],
                // "All metals": the metal of each karat row instead of the purity moved (a gram ratio)
                'purity' => $allMetals
                    ? [self::cell('metal_label', 'Metal'), self::cell('label', 'Karat'), ...$this->analysisColumns()]
                    : [self::cell('label', 'Karat'), self::cell('purity', 'Purity')->alignEnd(), ...$this->analysisColumns()],
                'month' => [
                    self::cell('label', 'Month'),
                    ...array_filter($this->analysisColumns(), fn (TextColumn $column): bool => ! in_array($column->getName(), ['making_per_g', 'share'], true)),
                    self::changeCell('previous_change', 'vs Prev. Month'),
                    self::cell('last_year', 'Last Year')->alignEnd(),
                    self::changeCell('last_year_change', 'vs Last Year'),
                ],
                'partytype' => [
                    self::cell('label', $role.' Type'),
                    self::cell('parties', $role.'s')->alignEnd(),
                    ...$this->figureColumns(['qty', 'gweight', 'pweight', 'gold', 'making', 'net', 'share']),
                ],
                'profit' => [
                    self::cell('label', $role)->wrap(),
                    self::cell('type', 'Type'),
                    self::cell('documents', ucfirst($this->analysis()::DOCUMENT).'s')->alignEnd(),
                    ...$this->figureColumns(['qty', 'gweight', 'pweight', 'gold', 'making', 'making_cost']),
                    self::signedCell('making_profit', 'Making Profit')->alignEnd(),
                    self::cell('margin', 'Margin')->alignEnd(),
                ],
                'expenses' => [
                    self::cell('label', $role)->wrap(),
                    self::cell('type', 'Type'),
                    ...$this->figureColumns(['cheques', 'amount', 'vat', 'total', 'share']),
                ],
                'stock' => [
                    self::cell('label', 'Supplier')->wrap(),
                    self::cell('type', 'Type'),
                    // the share is of the pure weight: none on "All metals"
                    ...$this->figureColumns($allMetals ? ['qty', 'making_cost'] : ['qty', 'gweight', 'pweight', 'making_cost', 'cost_per_g', 'share']),
                ],
                'fixbarcodes', 'unfixbarcodes' => [
                    self::cell('date', 'Date & Time'),
                    self::cell('document', ucfirst($this->analysis()::DOCUMENT)),
                    self::cell('label', $role)->wrap(),
                    self::cell('type', 'Type'),
                    self::cell('barcode', 'Barcode'),
                    self::cell('item_code', 'Item Code'),
                    self::cell('karat', 'Karat'),
                    self::cell('purity', 'Purity')->alignEnd(),
                    // one piece per row, nothing summed: its weights stay on "All metals"
                    ...$this->figureColumns(['gweight', 'pweight', 'unitmaking', 'making'], keepGrams: true),
                    self::cell('location', 'Location'),
                    self::cell('branch', 'Branch'),
                    self::cell('available', 'Available'),
                    self::cell('out', 'Out'),
                ],
                'fixinvoices', 'unfixinvoices' => [
                    self::cell('date', 'Date & Time'),
                    self::cell('document', ucfirst($this->analysis()::DOCUMENT)),
                    self::cell('label', $role)->wrap(),
                    // a metal tab: that metal's lines, so their Net instead of the document's VAT and Amount
                    ...$this->figureColumns(match (true) {
                        $tab === 'fixinvoices' && $onMetal => ['qty', 'gweight', 'pweight', 'gold', 'making', 'net'],
                        $tab === 'fixinvoices' => ['qty', 'gweight', 'pweight', 'gold', 'making', 'vat', 'value'],
                        $onMetal => ['qty', 'gweight', 'pweight', 'making'],
                        default => ['qty', 'gweight', 'pweight', 'making', 'vat', 'value'],
                    }),
                ],
                'over55k' => [
                    self::cell('date', 'Date & Time'),
                    self::cell('document', ucfirst($this->analysis()::DOCUMENT)),
                    self::cell('label', $role)->wrap(),
                    self::cell('nationality', 'Nationality'),
                    self::cell('pid', 'ID / Passport No.'),
                    self::cell('residence', 'Residence'),
                    self::cell('fix', 'Fix / Unfix'),
                    ...$this->figureColumns(['value', 'cash', 'received']),
                ],
                'zerorated', 'taxpaid' => VatRegisterPage::registerColumns(self::VAT_TABS[$tab]),
                'repeat' => [
                    self::cell('label', $role)->wrap(),
                    self::cell('nationality', 'Nationality'),
                    self::cell('type', 'Type'),
                    ...$this->figureColumns(['documents']),
                    self::cell('first', 'First'),
                    self::cell('last', 'Last'),
                    ...$this->figureColumns(['qty', 'gweight', 'net', 'average']),
                ],
                'nationality' => [
                    self::cell('label', 'Nationality'),
                    ...$this->figureColumns(['parties', 'documents', 'qty', 'gweight', 'pweight', 'gold', 'making', 'net', 'share']),
                ],
                default => [
                    self::cell('label', 'Item Code'),
                    self::cell('description', 'Item Description')->wrap(),
                    self::cell('karat', 'Karat'),
                    ...$this->analysisColumns(),
                ],
            })
            ->recordActions(match ($tab) {
                'itemsummary' => [$this->viewAction(static::analysisItemDetail())],
                'profit', 'repeat' => [$this->viewAction(static::partyDetail())],
                'partytype', 'nationality' => [$link($role.'s', Heroicon::OutlinedUserGroup)],
                'fixinvoices', 'unfixinvoices', 'over55k' => [$link('View', Heroicon::OutlinedEye)],
                'fixbarcodes', 'unfixbarcodes' => [$link('History', Heroicon::OutlinedClock)],
                'zerorated', 'taxpaid' => [VatRegisterPage::documentAction()],
                'expenses' => [$link('Statement', Heroicon::OutlinedDocumentText)],
                'stock' => [],
                default => [$link('Items', Heroicon::OutlinedListBullet)],
            });
    }

    /**
     * The columns of the named figures (keys of TradeAnalysis::FIGURE_UNITS); on "All metals" without
     * the gram figures, unless $keepGrams (a list of single pieces, nothing summed).
     *
     * @param  array<int, string>  $names
     * @return array<TextColumn>
     */
    protected function figureColumns(array $names, bool $keepGrams = false): array
    {
        $labels = ['qty' => $this->currentTab() === 'stock' ? 'Pieces' : 'Quantity', 'gold' => $this->metalValueLabel()] + $this->analysis()::figureLabels();

        if (! $keepGrams && $this->isAllMetals()) {
            $names = array_diff($names, TradeAnalysis::GRAM_FIGURES);
        }
        $names = $this->analysis()->withStones(array_values($names));

        return array_values(array_map(fn (string $name): TextColumn => self::cell($name, $labels[$name])->alignEnd(), $names));
    }

    /** The figures every TradeAnalysis report ends with. @return array<TextColumn> */
    protected function analysisColumns(): array
    {
        return $this->figureColumns(['qty', 'gweight', 'pweight', 'gold', 'making', 'making_per_g', 'net', 'share']);
    }

    /** @return array<array<string, mixed>> */
    public function supplierRows(): array
    {
        $report = $this->analysis()->bySupplier($this->fromDate(), $this->toDate(), Legacy::sessionBranch(), $this->analysisMetal());

        return $this->analysisRows($report, fn (array $row): array => [
            '_link' => $this->itemSummaryUrl(['supplier' => $row['id']]),
            'label' => self::partyLabel($row),
        ]);
    }

    /** @return array<array<string, mixed>> */
    public function purityRows(): array
    {
        $report = $this->analysis()->byPurity($this->fromDate(), $this->toDate(), Legacy::sessionBranch(), $this->analysisMetal());
        $allMetals = $this->isAllMetals();

        return $this->analysisRows($report, fn (array $row): array => [
            // from "All metals" the Items open on the row's own metal tab
            '_link' => $this->itemSummaryUrl(['karat' => $row['id']], $allMetals ? MetalTabs::key($row['metal']) : null),
            'metal_label' => e($row['metal_label']),
            'label' => self::bold(e($row['label'])),
            'purity' => number_format($row['purity'], 3),
        ]);
    }

    /** @return array<array<string, mixed>> */
    public function itemSummaryRows(): array
    {
        $supplier = $this->filter('supplier');
        $karat = $this->filter('karat');

        $report = $this->analysis()->byItem(
            $this->fromDate(),
            $this->toDate(),
            Legacy::sessionBranch(),
            filled($supplier) ? (int) $supplier : null,
            filled($karat) ? (string) $karat : null,
            $this->analysisMetal(),
        );

        return $this->analysisRows($report, fn (array $row): array => [
            '_detail' => $row['id'] ?: null,
            'label' => self::bold(e($row['label'])),
            'description' => e($row['description']),
            'karat' => e($row['karat']),
        ]);
    }

    /** @return array<array<string, mixed>> */
    public function partyTypeRows(): array
    {
        $report = $this->analysis()->byPartyType($this->fromDate(), $this->toDate(), Legacy::sessionBranch(), $this->analysisMetal());

        return $this->analysisRows($report, fn (array $row): array => [
            '_link' => static::partyTab() !== null && isset(static::tabDefinitions()[static::partyTab()]) ? $this->tabUrl(static::partyTab(), ['type' => $row['id']]) : null,
            'label' => self::bold(e($row['label'])),
        ]);
    }

    /** Profit By Customer / Repeat Customers. @return array<array<string, mixed>> */
    public function partySummaryRows(): array
    {
        $type = $this->filter('type');

        $repeat = $this->currentTab() === 'repeat';
        $nationality = $this->filter('nationality');

        $report = $this->analysis()->byParty(
            $this->fromDate(),
            $this->toDate(),
            Legacy::sessionBranch(),
            ! $repeat && filled($type) ? (int) $type : null,
            match ($this->currentTab()) {
                'profit' => 'making_profit',
                'repeat' => 'documents',
                default => 'net',
            },
            $repeat ? $this->minInvoices() : 0,
            $repeat && filled($nationality) ? (string) $nationality : null,
            $this->analysisMetal(),
        );

        return $this->analysisRows($report, fn (array $row): array => [
            '_detail' => $row['id'] ?: null,
            'label' => self::partyLabel($row),
            'type' => e($row['type']),
            'nationality' => e($row['nationality']),
            'first' => e(date('d/m/Y', strtotime($row['first']))),
            'last' => e(date('d/m/Y', strtotime($row['last']))),
            'making_profit_negative' => $row['making_profit'] < 0,
        ]);
    }

    /** @return array<array<string, mixed>> */
    public function expenseRows(): array
    {
        $report = $this->analysis()->expensesByParty($this->fromDate(), $this->toDate(), Legacy::sessionBranch());
        $dates = array_filter(['fromdate' => $this->dateFilter('fromdate'), 'todate' => $this->dateFilter('todate')]);

        return $this->analysisRows($report, fn (array $row): array => [
            '_link' => PartyStatement::canAccess()
                ? PartyStatement::getUrl().'?'.http_build_query(['party' => $row['id']] + array_map(fn ($date) => todbdate($date), $dates))
                : null,
            'label' => self::partyLabel($row),
            'type' => e($row['type']),
        ]);
    }

    /** Only on the purchase side (PurchaseAnalysisService::stockBySupplier()). @return array<array<string, mixed>> */
    public function stockRows(): array
    {
        $karat = $this->filter('karat');
        $report = $this->analysis()->stockBySupplier(Legacy::sessionBranch(), filled($karat) ? (string) $karat : null, $this->analysisMetal());

        return $this->analysisRows($report, fn (array $row): array => [
            'label' => self::partyLabel($row),
            'type' => e($row['type']),
        ]);
    }

    /** Fix Barcodes / Unfix Barcodes (purchases only; no totals row). @return array<array<string, mixed>> */
    public function barcodeRows(): array
    {
        $analysis = $this->analysis();
        if (! $analysis instanceof PurchaseAnalysisService) {
            return [];
        }

        $report = $analysis->barcodesByBill(
            $this->fromDate(),
            $this->toDate(),
            Legacy::sessionBranch(),
            $this->currentTab() === 'fixbarcodes' ? 2 : 1,
            $this->availability(),
            $this->analysisMetal(),
        );
        $allMetals = $this->isAllMetals();

        return array_map(fn (array $row): array => [
            '_link' => BarcodeHistory::getUrl(['barcode' => $row['barcode']]),
            'date' => e(report_datetime($row['date'], $row['created_at'] ?: null)),
            'document' => '<a href="'.e(self::billUrl($row['bill'])).'" target="_blank" class="text-primary-600 underline">'.self::bold(e($row['document'])).'</a>',
            'label' => $row['party'] > 0 ? e($row['label']) : '<i>'.e($row['label']).'</i>',
            'type' => e($row['type']),
            'barcode' => self::bold(e($row['barcode'])),
            'item_code' => e($row['item_code']),
            'karat' => e(($allMetals ? $row['metal_label'].' ' : '').$row['karat']),
            'purity' => number_format($row['purity'], 3),
            'location' => e($row['location']),
            'branch' => e($row['branch']),
            'available' => $row['available'] ? '<b style="color:#16a34a">YES</b>' : '<b style="color:#dc2626">NO</b>',
            'out' => e($row['out']),
        ] + self::formatFigures($row), $report['rows']);
    }

    /** The Stock filter of Fix / Unfix Barcodes: a PurchaseAnalysisService::AVAILABILITY key, In stock when empty. */
    protected function availability(): string
    {
        $value = (string) $this->filter('available');

        return array_key_exists($value, PurchaseAnalysisService::AVAILABILITY) ? $value : 'stock';
    }

    /** Fix Invoices / Unfix Invoices / Over 55,000. @return array<array<string, mixed>> */
    public function documentRows(): array
    {
        $tab = $this->currentTab();

        $report = $this->analysis()->byDocument(
            $this->fromDate(),
            $this->toDate(),
            Legacy::sessionBranch(),
            match ($tab) {
                'fixinvoices' => 2,
                'unfixinvoices' => 1,
                default => null,
            },
            $tab === 'over55k' ? $this->threshold() : null,
            $this->analysisMetal(),
        );

        return $this->analysisRows($report, fn (array $row): array => [
            '_link' => $this->analysis()::DOCUMENT === 'invoice' ? self::invoiceUrl($row['id']) : self::billUrl($row['id']),
            'date' => e(report_datetime($row['date'], $row['created_at'] ?? null)),
            'document' => self::bold(e($row['document'])),
            'label' => $row['party'] > 0 ? e($row['label']) : '<i>'.e($row['label']).'</i>',
            'nationality' => e($row['nationality']),
            'pid' => e($row['pid']),
            'residence' => e($row['residence']),
            'fix' => e($row['fix']),
        ]);
    }

    /** @return array<array<string, mixed>> */
    public function nationalityRows(): array
    {
        $report = $this->analysis()->byNationality($this->fromDate(), $this->toDate(), Legacy::sessionBranch(), $this->analysisMetal());

        return $this->analysisRows($report, fn (array $row): array => [
            '_link' => $row['id'] !== '' && isset(static::tabDefinitions()['repeat'])
                ? $this->tabUrl('repeat', ['nationality' => $row['id'], 'mininvoices' => 1])
                : null,
            'label' => $row['id'] !== '' ? self::bold(e($row['label'])) : '<i>'.e($row['label']).'</i>',
        ]);
    }

    /** The Over 55,000 threshold: the filter, AED 55,000 when empty. */
    protected function threshold(): float
    {
        $value = $this->filter('threshold');

        return is_numeric($value) && (float) $value > 0 ? (float) $value : 55000.0;
    }

    /** Repeat Customers: at least this many documents, 2 when empty. */
    protected function minInvoices(): int
    {
        $value = $this->filter('mininvoices');

        return is_numeric($value) && (int) $value >= 1 ? (int) $value : 2;
    }

    /** A party in bold, a row that is no party (no supplier, no party on the document) in italics. */
    protected static function partyLabel(array $row): string
    {
        return $row['id'] > 0 ? self::bold(e($row['label'])) : '<i>'.e($row['label']).'</i>';
    }

    /** @return array<array<string, mixed>> */
    public function monthRows(): array
    {
        $narrow = array_filter(['supplier' => $this->filter('supplier'), 'karat' => $this->filter('karat')], 'filled');

        $report = $this->analysis()->byMonth(
            $this->dateFilter('fromdate'),
            $this->dateFilter('todate'),
            Legacy::sessionBranch(),
            isset($narrow['supplier']) ? (int) $narrow['supplier'] : null,
            isset($narrow['karat']) ? (string) $narrow['karat'] : null,
            $this->measure(),
            $this->analysisMetal(),
        );

        if ($report['rows'] === []) {
            return [];
        }

        $rows = [];
        foreach ($report['rows'] as $row) {
            $rows[] = [
                '_link' => $this->itemSummaryUrl(['fromdate' => $row['from'], 'todate' => $row['to']] + $narrow),
                'label' => self::bold(e($row['label'])),
                '_previous_change' => $row['previous_change'] <=> 0,
                'previous_change' => TradeAnalysis::changeLabel($row['previous_change'], $row[$report['measure']]),
            ] + self::comparison($report['measure'], $row) + self::formatFigures($row);
        }

        $totals = $report['totals'];
        $rows[] = array_map(fn ($value) => is_string($value) ? self::bold($value) : $value, [
            'label' => 'Grand Total:',
            'previous_change' => '',
        ] + self::comparison($report['measure'], $totals) + self::formatFigures($totals));

        return $rows;
    }

    /** The Last Year cells of a By Month row: $measure a year earlier and the change since. */
    protected static function comparison(string $measure, array $row): array
    {
        return [
            'last_year' => match ($measure) {
                'qty' => number_format($row['last_year'], 0).' <b>PC(s)</b>',
                'gweight', 'pweight' => self::weight($row['last_year']),
                default => self::baseMoney($row['last_year']),
            },
            '_last_year_change' => $row['last_year_change'] <=> 0,
            'last_year_change' => TradeAnalysis::changeLabel($row['last_year_change'], $row[$measure]),
        ];
    }

    /** A change column: green when up, red when down (the row carries "_<name>" = 1 / -1). */
    protected static function changeCell(string $name, string $label): TextColumn
    {
        return self::cell($name, $label)
            ->alignEnd()
            ->color(fn (array $record): ?string => match ($record['_'.$name] ?? 0) {
                1 => 'success',
                -1 => 'danger',
                default => null,
            });
    }

    /** The By Month figure to compare on (a TradeAnalysis::measures() key; never grams on "All metals"). */
    protected function measure(): string
    {
        $measure = (string) $this->filter('measure');

        return isset(TradeAnalysis::measures()[$measure]) && ! ($this->isAllMetals() && in_array($measure, TradeAnalysis::GRAM_FIGURES, true)) ? $measure : 'net';
    }

    /** The raw date filter, so the service applies its own default to an empty one. */
    protected function dateFilter(string $name): ?string
    {
        $value = $this->filter($name);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /** "Supplier: …" / "Karat: …" / "Type: …" of the tab's filters. @return array<string> */
    protected function narrowedTo(): array
    {
        $tab = $this->currentTab();
        $type = $this->filter('type');

        return array_filter([
            in_array($tab, ['month', 'itemsummary'], true) && filled($this->filter('supplier'))
                ? 'Supplier: '.$this->analysis()->supplierLabel((int) $this->filter('supplier')) : null,
            in_array($tab, ['month', 'itemsummary', 'stock'], true) && filled($this->filter('karat'))
                ? 'Karat: '.$this->filter('karat') : null,
            $tab === 'profit' && filled($type)
                ? 'Type: '.((int) $type > 0 ? PartyType::name($type) : 'No type') : null,
            $tab === 'repeat' ? 'at least '.$this->minInvoices().' '.$this->analysis()::DOCUMENT.'s' : null,
            $tab === 'repeat' && filled($this->filter('nationality')) ? 'Nationality: '.$this->filter('nationality') : null,
        ]);
    }

    /**
     * The report rows with their figures formatted, $cells adding the leading columns, and the
     * totals row last.
     *
     * @param  array{rows: array<int, array<string, mixed>>, totals: array<string, float>}  $report
     * @return array<array<string, mixed>>
     */
    protected function analysisRows(array $report, callable $cells): array
    {
        $rows = [];
        foreach ($report['rows'] as $row) {
            $rows[] = $cells($row) + self::formatFigures($row);
        }

        $totals = $report['totals'];
        $rows[] = ['label' => self::bold('Grand Total:'), 'making_profit_negative' => ($totals['making_profit'] ?? 0) < 0]
            + array_map(fn (string $value): string => self::bold($value), self::formatFigures($totals));

        return $rows;
    }

    /**
     * Every figure of $row that TradeAnalysis::FIGURE_UNITS knows, printed.
     *
     * @return array<string, string>
     */
    protected static function formatFigures(array $row): array
    {
        $printed = [];
        foreach (array_intersect_key($row, TradeAnalysis::FIGURE_UNITS) as $name => $value) {
            $printed[$name] = match (TradeAnalysis::FIGURE_UNITS[$name]) {
                'pieces' => number_format((float) $value, 0).' <b>PC(s)</b>',
                'count' => number_format((float) $value, 0),
                'g' => self::weight($value),
                'money' => self::baseMoney($value),
                'per_g' => self::amount($value, self::amountAccuracy(), fetchcurrencyabb(1).'/g'),
                'percent' => number_format((float) $value * 100, 1).' %',
            };
        }

        return $printed;
    }

    /** The Item Summary tab narrowed by $filters (a supplier, a karat, a month's dates), on the same dates otherwise. */
    protected function itemSummaryUrl(array $filters, ?string $metal = null): string
    {
        return $this->tabUrl('itemsummary', $filters, $metal);
    }

    /** Another tab of this page with $filters, on the same dates and metal tab (or $metal, a MetalTabs key) otherwise. */
    protected function tabUrl(string $tab, array $filters, ?string $metal = null): string
    {
        $query = $this->filterQuery();
        $dates = array_intersect_key($query['filters'] ?? [], array_flip(['fromdate', 'todate']));
        $metal ??= $query['metal'] ?? null;

        return self::getUrl().'?'.http_build_query(['tab' => $tab, 'filters' => array_merge($dates, $filters)] + ($metal !== null ? ['metal' => $metal] : []));
    }
}
