<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Barcodes\BarcodeHistory;
use App\Filament\Pages\Reports\ReportPage;
use App\Filament\Pages\Reports\Support\PaginatesRowArrays;
use App\Filament\Pages\Reports\Support\PrintsReport;
use App\Filament\Resources\BankTransfers\BankTransferResource;
use App\Filament\Resources\Barcodes\Support\BarcodeDocuments;
use App\Filament\Resources\Bills\Support\BillWriter;
use App\Filament\Resources\ExchangeMetals\ExchangeMetalResource;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\FixMetals\FixMetalResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Journals\JournalResource;
use App\Filament\Resources\Layaways\LayawayResource;
use App\Filament\Resources\Loans\LoanResource;
use App\Filament\Resources\Openings\OpeningResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Parties\PartyResource;
use App\Filament\Resources\Positions\PositionResource;
use App\Filament\Resources\PurchaseReturns\PurchaseReturnResource;
use App\Filament\Resources\SalesReturns\SalesReturnResource;
use App\Filament\Resources\Schemes\SchemeResource;
// Sales Fixing switched off 2026-12-05 (user request) — un-comment to bring it back
// use App\Filament\Resources\SoldMetalFixings\SoldMetalFixingResource;
use App\Filament\Resources\TransactionCurrencies\TransactionCurrencyResource;
use App\Filament\Resources\TransactionMetals\TransactionMetalResource;
use App\Filament\Resources\TransferMetals\TransferMetalResource;
use App\Filament\Support\LegacyOptions;
use App\Services\TransactionSearch;
use App\Support\IncomeLedger;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\ReportPeriod;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * Added after the port — "Transaction Search": a party's whole history, or every document carrying
 * an amount or a weight, across all transaction tables (App\Services\TransactionSearch, shared with
 * the classic /transactionsearch page). Opened from the Search group of the sidebar, from the
 * History action of the parties (?party=) and from the Party Statement.
 *
 * The amount / gram inputs search on blur, not on every keystroke: the report filter form is live
 * and each search scans every document table.
 */
class FindTransactions extends ReportPage
{
    use PaginatesRowArrays;
    use PrintsReport;

    // Report Center > Accountant (AdminPanelProvider::CENTERS); Barcode Search sits with the barcodes
    protected static string|UnitEnum|null $navigationGroup = 'Accountant';

    protected static ?string $navigationLabel = 'Transaction Search';

    protected static ?int $navigationSort = 5;

    protected static ?string $title = 'Transaction Search';

    protected static ?string $slug = 'transaction-search';

    protected string $view = 'filament.pages.transaction-search';

    /** criteria + search() of the applied filters, built once per request. */
    protected ?array $result = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows(['transactionsearch', 'viewparties']);
    }

    /** Accepts the classic ?party= (the History buttons) as well as ?filters[...]. */
    public function mount(): void
    {
        // kept a string, the way ?filters[party]= arrives
        if (blank($this->filters) && (int) request()->query('party', 0) > 0) {
            $this->filters = ['party' => (string) (int) request()->query('party')];
        }

        parent::mount();
    }

    public function getSubheading(): ?string
    {
        return 'A party\'s whole history, or every document carrying an amount or a weight. Amounts are matched as printed, in the document\'s own currency.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportCsv')
                ->label('Export CSV')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn () => $this->exportCsv()),
            $this->printAction(),
            $this->exportAction(),
        ];
    }

    protected function filterComponents(): array
    {
        return [
            self::partySelect(),
            TextInput::make('amount')->label('Amount')->placeholder('e.g. 2,500')->live(onBlur: true),
            TextInput::make('amount_margin')->label('± Amount')->placeholder('exact')->live(onBlur: true),
            Select::make('period')
                ->label('Date')
                ->options(ReportPeriod::PERIODS)
                ->placeholder('Automatic (This Year for an amount or grams, All for a party)'),
            TextInput::make('grams')->label('Grams')->placeholder('e.g. 9.871')->live(onBlur: true),
            TextInput::make('grams_margin')->label('± Grams')->placeholder('exact')->live(onBlur: true),
            Select::make('kind')->label('Weights')->options(TransactionSearch::WEIGHT_KINDS)->placeholder('Gross and pure'),
            DatePicker::make('fromdate')->label('From')->native(false)->displayFormat('d/m/Y')
                ->visible(fn (Get $get) => ReportPeriod::isCustom($get('period'))),
            DatePicker::make('todate')->label('To')->native(false)->displayFormat('d/m/Y')
                ->visible(fn (Get $get) => ReportPeriod::isCustom($get('period'))),
            Select::make('types')
                ->label('Document types')
                ->multiple()
                ->placeholder('All')
                ->options(fn () => TransactionSearch::types()),
            // only a user who sees every branch may pick one (legacy rule)
            Select::make('branch')
                ->label('Branch')
                ->options(fn () => LegacyOptions::branches())
                ->placeholder('All')
                ->visible(fn () => Legacy::branch() === 0),
        ];
    }

    /** The party filter: the parties of the user's branch, searched by name or contact number. */
    public static function partySelect(): Select
    {
        return Select::make('party')
            ->label('Party')
            ->placeholder('Any party')
            ->searchable()
            ->getSearchResultsUsing(fn (string $search) => self::partyQuery()
                ->where(fn ($q) => $q->where('party_name', 'like', '%'.$search.'%')->orWhere('contact_number', 'like', '%'.$search.'%'))
                ->orderBy('party_name')->limit(50)->get()
                ->mapWithKeys(fn ($row) => [$row->id => trim($row->party_name.' '.$row->contact_number)])->all())
            ->getOptionLabelUsing(function ($value) {
                $row = self::partyQuery()->where('id', (int) $value)->first();

                return $row ? trim($row->party_name.' '.$row->contact_number) : null;
            });
    }

    /** The report filter form, with a Reset button under the filters (QuickBooks' Find has one). */
    public function filtersForm(Schema $schema): Schema
    {
        return parent::filtersForm($schema)->components([
            Section::make()
                ->columns(['default' => 1, 'md' => 3])
                ->schema($this->filterComponents())
                ->footerActions([$this->resetFiltersAction()]),
        ]);
    }

    public function resetFiltersAction(): Action
    {
        return Action::make('resetFilters')
            ->label('Reset')
            ->tooltip('Clear every filter and the results')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('gray')
            ->action(fn () => $this->resetFilters());
    }

    /**
     * Every filter back to what a fresh visit shows, the results with them. The filters live in the
     * URL only (?filters[...], or ?party= from the History buttons), never in the session, so the page
     * is reopened on its clean URL: a reload after a Reset cannot bring the old filters back.
     */
    public function resetFilters(): void
    {
        $this->filters = null;
        $this->filtersForm->fill();
        $this->result = null;
        $this->resetPage($this->getTablePaginationPageName());

        $this->redirect(static::getUrl());
    }

    /** The filter form only: the summary and the table follow it in the view. */
    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedSchema::make('filtersForm')]);
    }

    protected static function partyQuery()
    {
        return branch_scope(DB::table('tbl_party'), 'branch', Legacy::sessionBranch());
    }

    /** @return array{criteria: array<string, mixed>, rows: array<int, object>, truncated: bool} */
    public function result(): array
    {
        if ($this->result !== null) {
            return $this->result;
        }

        $criteria = TransactionSearch::criteria($this->filters ?? []);

        return $this->result = ['criteria' => $criteria] + app(TransactionSearch::class)->search($criteria);
    }

    /** The party summary above the history (a party chosen and found). */
    public function partySummary(): ?array
    {
        $result = $this->result();

        return $result['criteria']['party'] > 0
            ? app(TransactionSearch::class)->partySummary($result['criteria']['party'], $result['rows'])
            : null;
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function ($page, $recordsPerPage) {
                $paginator = $this->paginateRows($this->result()['rows'], $page, $recordsPerPage);

                // names, references and figures are read for the shown page only
                return new LengthAwarePaginator(
                    app(TransactionSearch::class)->present($paginator->items()),
                    $paginator->total(),
                    $paginator->perPage(),
                    $paginator->currentPage(),
                    ['pageName' => $this->getTablePaginationPageName()],
                );
            })
            ->paginated(self::PAGE_OPTIONS)
            ->defaultPaginationPageOption(self::DEFAULT_PAGE_OPTION)
            ->striped()
            ->emptyStateHeading(fn () => $this->result()['criteria']['ready'] ? 'Nothing found' : 'Choose a party, or enter an amount or grams')
            ->emptyStateDescription(fn () => $this->result()['criteria']['ready'] ? 'Try another date range, a margin, or more document types.' : null)
            ->columns([
                TextColumn::make('date_display')->label('Date')->weight('bold')->color('danger'),
                TextColumn::make('type')->label('Transaction')->badge()->color(fn (array $record) => $record['color']),
                TextColumn::make('document')
                    ->label('Document')
                    ->weight('bold')
                    ->description(fn (array $record) => $record['reference'] !== '' ? $record['reference'] : null)
                    ->url(fn (array $record) => self::documentUrl($record), shouldOpenInNewTab: true)
                    ->color(fn (array $record) => self::documentUrl($record) ? 'primary' : null),
                TextColumn::make('party')->label('Party')->wrap(),
                TextColumn::make('branch')->label('Branch')->weight('bold'),
                TextColumn::make('matched')->label('Matched')->wrap()
                    ->visible(fn () => $this->result()['criteria']['amount'] !== null || $this->result()['criteria']['grams'] !== null),
                TextColumn::make('figure')->label('Figure')->wrap(),
                TextColumn::make('note')->label('Note')->wrap()->limit(60),
                TextColumn::make('user')->label('User'),
            ]);
    }

    /** The Filament page of a result row, or its classic page when the resource has none. */
    public static function documentUrl(array $row): ?string
    {
        $doc = (int) $row['doc_id'];
        $link = (int) $row['link_id'];
        $page = fn (string $resource, string $name, array $parameters) => array_key_exists($name, $resource::getPages())
            ? $resource::getUrl($name, $parameters)
            : TransactionSearch::classicUrl($row);

        return match ($row['src']) {
            'invoice' => $page(InvoiceResource::class, 'view', ['record' => $doc]),
            'bill' => BarcodeDocuments::inUrl(BillWriter::IN_TYPE, $doc),
            'sales_return' => $page(SalesReturnResource::class, 'view', ['record' => $doc]),
            'purchase_return' => $page(PurchaseReturnResource::class, 'view', ['record' => $doc]),
            'currency_txn' => $page(TransactionCurrencyResource::class, 'view', ['record' => $doc]),
            'metal_txn' => $page(TransactionMetalResource::class, 'view', ['record' => $doc]),
            'fixing' => $page(FixMetalResource::class, 'view', ['record' => $doc]),
            // Sales Fixing switched off 2026-12-05 (user request) — un-comment to bring it back
            // 'sold_fixing' => $page(SoldMetalFixingResource::class, 'index', []),
            'cheque' => $page(ExpenseResource::class, 'view', ['record' => $doc]),
            'income' => IncomeLedger::panelUrl($doc),
            'journal' => $page(JournalResource::class, 'view', ['record' => $doc]),
            'exchange' => $page(ExchangeMetalResource::class, 'view', ['record' => $doc]),
            'opening' => $page(OpeningResource::class, 'view', ['record' => $doc]),
            'bank_transfer' => $page(BankTransferResource::class, 'view', ['record' => $doc]),
            'metal_transfer' => $page(TransferMetalResource::class, 'index', []),
            'layaway' => $page(LayawayResource::class, 'payments', ['record' => $doc]),
            'loan', 'loan_repayment' => $page(LoanResource::class, 'repayments', ['record' => $link]),
            'scheme' => $page(SchemeResource::class, 'participants', ['record' => $doc]),
            'scheme_member' => $page(SchemeResource::class, 'participant', ['record' => $link, 'participant' => $doc]),
            'order' => $page(OrderResource::class, 'edit', ['record' => $doc]),
            'position' => $page(PositionResource::class, 'index', []),
            'closed_position' => $page(PositionResource::class, 'closed', []),
            'barcode' => BarcodeHistory::getUrl(['id' => $doc]),
            default => null,
        };
    }

    public function partyEditUrl(int $party): ?string
    {
        return PartyResource::canAccess() ? PartyResource::getUrl('edit', ['record' => $party]) : null;
    }

    /** Every found row (up to TransactionSearch::MAX_ROWS) as CSV. */
    public function exportCsv(): StreamedResponse
    {
        $rows = app(TransactionSearch::class)->present($this->result()['rows']);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'Transaction', 'Document', 'Reference', 'Party', 'Branch', 'Matched', 'Figure', 'Note', 'User']);
            foreach ($rows as $row) {
                fputcsv($out, [$row['date_display'], $row['type'], $row['document'], $row['reference'], $row['party'], $row['branch'], $row['matched'], $row['figure'], $row['note'], $row['user']]);
            }
            fclose($out);
        }, 'transactions-'.date('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }
}
