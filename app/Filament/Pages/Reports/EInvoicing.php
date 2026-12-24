<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Concerns\HasPropertyFilters;
use App\Filament\Pages\Reports\Support\ExportsReport;
use App\Filament\Support\EInvoiceActions;
use App\Filament\Support\LegacyOptions;
use App\Models\EInvoiceRegisterRow;
use App\Services\EInvoice\DocumentSender;
use App\Services\EInvoice\EInvoiceExport;
use App\Services\EInvoice\PostingService;
use App\Support\EInvoiceReceivedUi;
use App\Support\EInvoiceUi;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\PostedDocument;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * "VAT Filing › E-Invoicing" (e-invoicing register B2): the invoices, debit notes, bills, expenses, credit
 * notes and debit notes in the register (App\Services\EInvoice\PostingService::registerQuery), drafts to
 * post within 13 days of their date and posted documents — tiles, filters, View / Edit (drafts) / Post per
 * row and "Post selected". Open to VAT report users; posting needs einvoice_post. The classic /einvoicing
 * shows the same.
 */
class EInvoicing extends Page implements HasTable
{
    use ExportsReport;
    use HasPropertyFilters;
    use InteractsWithTable;

    protected static string|UnitEnum|null $navigationGroup = 'VAT Filing';

    protected static ?string $navigationLabel = 'E-Invoicing';

    protected static ?string $title = 'E-Invoicing';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'reports/e-invoicing';

    protected string $view = 'filament.pages.reports.einvoicing';

    #[Url]
    public ?string $direction = null;

    #[Url]
    public ?string $type = null;

    #[Url]
    public ?string $status = null;

    #[Url]
    public ?string $fromdate = null;

    #[Url]
    public ?string $todate = null;

    #[Url]
    public ?int $party = null;

    #[Url]
    public ?int $branch = null;

    #[Url]
    public ?string $search = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('vatreport');
    }

    public function mount(): void
    {
        $this->status = $this->status ?: EInvoiceUi::DEFAULT_STATUS;
        EInvoiceUi::stampRange($this->fromdate, $this->todate);
    }

    public function getSubheading(): ?string
    {
        return 'Tax documents to post within '.PostedDocument::DEADLINE_DAYS.' days of their date. Posted documents are final and ready to send to the FTA.';
    }

    /** A new filter starts the list again at page 1; a new date range gets its tax codes stamped. */
    public function updated(string $property): void
    {
        if (in_array($property, ['direction', 'type', 'status', 'fromdate', 'todate', 'party', 'branch', 'search'], true)) {
            $this->resetPage($this->getTablePaginationPageName());
        }
        if (in_array($property, ['fromdate', 'todate'], true)) {
            EInvoiceUi::stampRange($this->fromdate, $this->todate);
        }
        // a Type outside the new Direction is cleared
        if ($property === 'direction' && $this->type !== null && ! isset(EInvoiceUi::typeOptions($this->direction)[$this->type])) {
            $this->type = null;
        }
    }

    /** A tile filters the list by its status. */
    public function showStatus(string $status): void
    {
        $this->status = isset(EInvoiceUi::STATUS_FILTERS[$status]) ? $status : EInvoiceUi::DEFAULT_STATUS;
        $this->resetPage($this->getTablePaginationPageName());
    }

    public function filters(): array
    {
        return EInvoiceUi::filters([
            'direction' => $this->direction, 'type' => $this->type, 'status' => $this->status, 'from' => $this->fromdate, 'to' => $this->todate,
            'party' => $this->party, 'branch' => $this->branch, 'search' => $this->search,
        ]);
    }

    /** @return array{draft: int, due_soon: int, overdue: int, posted_this_month: int} */
    public function tiles(): array
    {
        return EInvoiceUi::tiles($this->filters());
    }

    protected function getViewData(): array
    {
        return [
            'enabled' => PostedDocument::enabled(),
            'startDate' => PostedDocument::startDate(),
            'settingsUrl' => EInvoiceUi::settingsUrl(true),
            'tiles' => $this->tiles(),
        ];
    }

    // ---- export (Excel / CSV of every row of the filters, the same file as the classic page) -------------

    protected function getHeaderActions(): array
    {
        return [$this->exportAction()];
    }

    protected function exportFormats(): array
    {
        return EInvoiceExport::FORMATS;
    }

    protected function exportSheets(): array
    {
        return [EInvoiceExport::register($this->getFilteredSortedTableQuery()->toBase()->get(), $this->shownTableColumns())];
    }

    protected function exportPeriod(): string
    {
        return EInvoiceExport::registerPeriod($this->fromdate, $this->todate, $this->status);
    }

    protected function filterComponents(): array
    {
        return [
            // e-invoicing W0: sales (we issue) / purchases (self-billed or received)
            Select::make('direction')->label('Direction')->placeholder('Sales and purchases')->options(EInvoiceUi::DIRECTIONS),
            Select::make('type')->label('Type')->placeholder('All types')->options(fn () => EInvoiceUi::typeOptions($this->direction)),
            Select::make('status')->label('Status')->options(EInvoiceUi::STATUS_FILTERS)->selectablePlaceholder(false),
            TextInput::make('search')->label('Search')->placeholder('Number, party or TRN')->live(debounce: 500),
            DatePicker::make('fromdate')->label('From')->native(false)->displayFormat('d/m/Y'),
            DatePicker::make('todate')->label('To')->native(false)->displayFormat('d/m/Y'),
            Select::make('party')->label('Party')->placeholder('All parties')->searchable()
                ->options(fn () => EInvoiceUi::parties($this->filters())),
            Select::make('branch')->label('Branch')->placeholder('All')
                ->options(fn () => Legacy::branch() == 0 ? LegacyOptions::branches() : [])
                ->visible(fn () => Legacy::branch() == 0),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('filtersForm'),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        $money = fn ($v): string => number_format((float) $v, (int) cfg('amount_accuracy'));
        $branches = null;

        return $table
            ->query(function (): Builder {
                $filters = $this->filters();
                $postedMonth = (bool) $filters['posted_month'];
                unset($filters['posted_month']);

                return EInvoiceRegisterRow::register($filters)
                    ->when($postedMonth, fn ($q) => $q->where('posted_at', '>=', date('Y-m-01 00:00:00')));
            })
            ->defaultSort(fn (Builder $query) => $query->orderBy('deadline')->orderBy('doc_number'))
            ->paginated([25, 50, 100])
            ->defaultPaginationPageOption(50)
            ->striped()
            ->emptyStateHeading(fn () => $this->status === EInvoiceUi::DEFAULT_STATUS ? 'Nothing to post' : 'No document matches these filters')
            ->emptyStateDescription(fn () => PostedDocument::enabled() ? null : 'E-invoicing is off — set the start date in General Settings › Tax.')
            ->checkIfRecordIsSelectableUsing(fn (Model $record): bool => EInvoiceUi::isDraft((object) $record->getAttributes()))
            // every column can be hidden or shown from the table's Columns menu (as View Invoices); the Export has the columns shown
            ->columns([
                TextColumn::make('doc_type')->label('Type')->toggleable()
                    ->formatStateUsing(fn (?string $state) => PostedDocument::LABELS[$state] ?? $state),
                TextColumn::make('doc_number')->label('Number')->toggleable()->weight(FontWeight::Bold)->sortable()
                    ->url(fn (Model $record) => EInvoiceUi::viewUrl($record->doc_type, (int) $record->doc_id, true)),
                TextColumn::make('issue_date')->label('Issue date')->toggleable()->date('d/m/Y')->sortable(),
                TextColumn::make('deadline')->label('Deadline')->toggleable()->date('d/m/Y')->sortable(),
                TextColumn::make('days_left')->label('Days left')->toggleable()->sortable()
                    ->state(fn (Model $record) => EInvoiceUi::isDraft((object) $record->getAttributes()) ? EInvoiceUi::daysLeftText((int) $record->days_left) : '—')
                    ->color(fn (Model $record) => ! EInvoiceUi::isDraft((object) $record->getAttributes()) ? 'gray'
                        : ((int) $record->days_left < 0 ? 'danger' : ((int) $record->days_left <= PostedDocument::DUE_SOON_DAYS ? 'warning' : null)))
                    ->weight(fn (Model $record) => EInvoiceUi::isDraft((object) $record->getAttributes()) && (int) $record->days_left <= PostedDocument::DUE_SOON_DAYS ? FontWeight::Bold : null),
                TextColumn::make('party_name')->label('Party')->toggleable()->wrap()->sortable()
                    ->description(fn (Model $record) => ($record->party_trn ?? '') !== '' ? 'TRN '.$record->party_trn : null),
                // when the customer pays (the e-invoice's due date) and who sold it; the Deadline is the last day to post
                TextColumn::make('terms_days')->label('Payment terms')->toggleable()
                    ->formatStateUsing(fn ($state): string => EInvoiceUi::termsText($state))->placeholder('—'),
                TextColumn::make('due_date')->label('Due date')->toggleable()->date('d/m/Y')->sortable()->placeholder('—')
                    ->tooltip('When the payment is due, on the e-invoice. The Deadline is the last day to post the document.'),
                TextColumn::make('salesman_name')->label('Salesman')->toggleable()->placeholder('—'),
                // what it is for: the items with their gross weight, an expense's memo
                TextColumn::make('description')->label('Description')->toggleable()->wrap()->listWithLineBreaks()
                    ->extraCellAttributes(['style' => 'min-width: 14rem'])
                    ->state(function (Model $record, self $livewire): array {
                        EInvoiceUi::loadItems($livewire->getTableRecords());

                        return EInvoiceUi::itemTexts($record->doc_type, (int) $record->doc_id, EInvoiceUi::ITEMS_SHOWN);
                    })
                    ->tooltip(fn (Model $record): ?string => count($all = EInvoiceUi::itemTexts($record->doc_type, (int) $record->doc_id)) > EInvoiceUi::ITEMS_SHOWN
                        ? implode("\n", $all) : null),
                TextColumn::make('net')->label('Net')->toggleable()->alignEnd()->formatStateUsing(fn ($state) => $money($state)),
                // part of Net: the gold is usually VAT-free, so the VAT is worked out on this
                TextColumn::make('making')->label('Making')->toggleable()->alignEnd()->sortable()
                    ->formatStateUsing(fn ($state) => $money($state))->placeholder('—'),
                TextColumn::make('vat')->label('VAT')->toggleable()->alignEnd()->formatStateUsing(fn ($state) => $money($state))->sortable()
                    ->description(fn (Model $record): ?string => EInvoiceUi::vatBaseText($record->vat_base) ?: null),
                TextColumn::make('total')->label('Total')->toggleable()->alignEnd()->formatStateUsing(fn ($state) => $money($state))->sortable(),
                TextColumn::make('branch')->label('Branch')->toggleable(isToggledHiddenByDefault: true)
                    ->formatStateUsing(function ($state) use (&$branches): string {
                        $branches ??= LegacyOptions::branches();

                        return (string) ($branches[(int) $state] ?? '');
                    }),
                TextColumn::make('status')->label('Status')->toggleable()->badge()
                    ->formatStateUsing(fn (Model $record) => EInvoiceUi::pill((object) $record->getAttributes())[0])
                    ->color(fn (?string $state) => PostedDocument::STATUS_COLORS[$state] ?? 'gray')
                    ->tooltip(fn (Model $record) => EInvoiceUi::pill((object) $record->getAttributes())[2]),
                TextColumn::make('posted_by_name')->label('Posted')->toggleable()
                    ->description(fn (Model $record) => $record->posted_at ? $record->posted_at->format('d/m/Y H:i') : null),
                // posted after its deadline: how late, and the reason given
                TextColumn::make('late_days')->label('Days late')->toggleable(isToggledHiddenByDefault: true)->wrap()
                    ->state(fn (Model $record): ?string => (int) $record->late_days > 0 ? (int) $record->late_days.' day'.((int) $record->late_days === 1 ? '' : 's') : null)
                    ->placeholder('—')->color('danger')
                    ->description(fn (Model $record): ?string => ($record->late_reason ?? '') !== '' ? (string) $record->late_reason : null),
                // e-invoicing W0: what the document goes out as, and what keeps a draft from being sent
                TextColumn::make('sent_as')->label('Sent as')->toggleable()->wrap()
                    ->state(fn (Model $record): string => EInvoiceUi::sending($record->doc_type, (int) $record->doc_id)['label'])
                    ->color(fn (Model $record): ?string => EInvoiceUi::sending($record->doc_type, (int) $record->doc_id)['target'] === null ? 'gray' : null)
                    ->description(fn (Model $record): ?HtmlString => ($parts = array_filter([
                        // e-invoicing W3: received from the supplier — its e-invoice matched (✓ received, green) or still waiting (amber)
                        ($cell = EInvoiceUi::sending($record->doc_type, (int) $record->doc_id)['target'] === null
                            ? EInvoiceReceivedUi::registerCell($record->doc_type, (int) $record->doc_id) : null) === null ? null
                            : '<span class="'.($cell === 'waiting' ? 'ej-einvoice-waiting' : 'ej-einvoice-received').'" style="font-weight:600;color:'
                                .($cell === 'waiting' ? 'rgb(217 119 6)' : 'rgb(22 163 74)').'">'.e($cell).'</span>',
                        self::notReady($record) === [] ? null : e('⚠ Not ready ('.count(self::notReady($record)).')'),
                        ($note = EInvoiceUi::sending($record->doc_type, (int) $record->doc_id)['note']) ? e($note) : null,
                    ])) === [] ? null : new HtmlString(implode(' · ', $parts)))
                    ->tooltip(fn (Model $record): ?string => self::notReady($record) === [] ? null : implode("\n", self::notReady($record))),
                TextColumn::make('fta_status')->label('FTA')->toggleable()
                    ->formatStateUsing(fn (?string $state) => $state ? (EInvoiceUi::FTA_LABELS[$state] ?? $state) : '')
                    ->badge()->color(fn (?string $state): string => match ($state) {
                        DocumentSender::FAILED, DocumentSender::CANCELLED => 'danger',
                        DocumentSender::GENERATED => 'success',
                        default => 'info',
                    })
                    // why the last try to send it failed
                    ->wrap()->description(fn (Model $record): ?string => ($record->asp_error ?? '') !== '' ? (string) $record->asp_error : null),
            ])
            ->recordActions([
                Action::make('view')->label('View')->icon(Heroicon::OutlinedEye)->color('gray')
                    ->url(fn (Model $record) => EInvoiceUi::viewUrl($record->doc_type, (int) $record->doc_id, true)),
                Action::make('edit')->label('Edit')->icon(Heroicon::OutlinedPencilSquare)->color('warning')
                    ->url(fn (Model $record) => EInvoiceUi::editUrl($record->doc_type, (int) $record->doc_id, true))
                    ->visible(fn (Model $record) => EInvoiceUi::isDraft((object) $record->getAttributes())
                        && EInvoiceUi::editUrl($record->doc_type, (int) $record->doc_id, true) !== null),
                EInvoiceActions::registerRowAction(),
                EInvoiceActions::aspAction(),
            ])
            ->toolbarActions([
                EInvoiceActions::bulkAction(),
            ]);
    }

    /** The readiness messages of a draft row (empty for posted rows, ready drafts and documents not sent). */
    protected static function notReady(Model $record): array
    {
        return EInvoiceUi::isDraft((object) $record->getAttributes())
            ? EInvoiceUi::sending($record->doc_type, (int) $record->doc_id)['messages']
            : [];
    }

    public static function canPost(): bool
    {
        return PostingService::canPost();
    }
}
