<?php

namespace App\Filament\Pages\Reports;

use App\Filament\Pages\Reports\Concerns\HasPropertyFilters;
use App\Filament\Pages\Reports\Support\ExportsReport;
use App\Filament\Resources\Parties\PartyResource;
use App\Filament\Resources\Parties\Schemas\PartyForm;
use App\Models\EInvoiceInbound;
use App\Models\EInvoiceRegisterRow;
use App\Models\Party;
use App\Services\EInvoice\EInvoiceExport;
use App\Services\EInvoice\Inbound\InboundMatcher;
use App\Services\EInvoice\Inbound\InboundSync;
use App\Support\EInvoiceReceivedUi;
use App\Support\EInvoiceUi;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\PostedDocument;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * "VAT Filing › Received e-invoices" (E-invoicing W3): the e-invoices suppliers sent through the e-invoicing provider
 * or that were uploaded as XML, the QuickBooks bank-feed way — tabs For review / Matched / Ignored and "Purchases
 * without a received e-invoice", tiles, the connection badge with Fetch now / Upload e-invoice XML / Test connection,
 * and per row Details (slide-over: seller, lines, totals, history, XML), Match (candidates with score + reasons;
 * differences to accept), Create (the create form of the target type, pre-filled), Create supplier, Set supplier,
 * Ignore, Restore, Unmatch. Open to VAT report users; every action needs einvoice_inbound (InboundMatcher::canManage).
 * The classic /einvoicereceived shows the same.
 */
class ReceivedEInvoices extends Page implements HasTable
{
    use ExportsReport;
    use HasPropertyFilters;
    use InteractsWithTable;

    protected static string|UnitEnum|null $navigationGroup = 'VAT Filing';

    protected static ?string $navigationLabel = 'Received e-invoices';

    protected static ?string $title = 'Received e-invoices';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'reports/received-e-invoices';

    protected string $view = 'filament.pages.reports.received-e-invoices';

    #[Url]
    public ?string $tab = null;

    #[Url]
    public ?string $kind = null;

    #[Url]
    public ?int $party = null;

    #[Url]
    public ?string $fromdate = null;

    #[Url]
    public ?string $todate = null;

    #[Url]
    public ?string $search = null;

    #[Url]
    public bool $unknown = false;

    #[Url]
    public bool $old = false;

    /** Candidates of this request, by received id. */
    protected array $candidateMemo = [];

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('vatreport');
    }

    public function mount(): void
    {
        $this->tab = isset(EInvoiceReceivedUi::TABS[$this->tab ?? '']) ? $this->tab : InboundMatcher::STATUS_NEW;
        InboundSync::recogniseUnknown(); // a party added since is recognised by its TRN
    }

    public function getSubheading(): ?string
    {
        return 'E-invoices your suppliers sent through the e-invoicing provider (or that you uploaded). Match each one to your bill, expense or return, create it from the e-invoice, or ignore it.';
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['kind', 'party', 'fromdate', 'todate', 'search', 'unknown', 'old'], true)) {
            $this->resetPage($this->getTablePaginationPageName());
        }
    }

    /** A tab (or a tile) shows its list: the table is built again for its columns. */
    public function setTab(string $tab, bool $old = false, bool $unknown = false): void
    {
        $this->tab = isset(EInvoiceReceivedUi::TABS[$tab]) ? $tab : InboundMatcher::STATUS_NEW;
        $this->old = $old;
        $this->unknown = $unknown;
        if ($this->tab === EInvoiceReceivedUi::WAITING_TAB) {
            $this->kind = null;
        }
        $this->resetTable();
    }

    public static function canManage(): bool
    {
        return InboundMatcher::canManage();
    }

    protected function listFilters(): array
    {
        return EInvoiceReceivedUi::filters([
            'tab' => $this->tab, 'kind' => $this->kind, 'party' => $this->party, 'from' => $this->fromdate, 'to' => $this->todate,
            'search' => $this->search, 'unknown' => $this->unknown, 'old' => $this->old,
        ]);
    }

    protected function waitingFilters(): array
    {
        return array_filter(['from' => $this->fromdate, 'to' => $this->todate, 'party' => $this->party, 'search' => $this->search]);
    }

    protected function getViewData(): array
    {
        return [
            'connection' => EInvoiceReceivedUi::connection(),
            'tiles' => InboundMatcher::tiles(),
            'settingsUrl' => EInvoiceReceivedUi::settingsUrl(true),
        ];
    }

    // ---- header -----------------------------------------------------------------------------------

    protected function getHeaderActions(): array
    {
        return [
            Action::make('fetchNow')->label('Fetch now')->icon(Heroicon::OutlinedArrowPath)
                ->visible(fn () => self::canManage())
                ->action(function (): void {
                    $r = EInvoiceReceivedUi::fetch(true);
                    $this->notify($r['title'], $r['text'], $r['icon']);
                    $this->resetTable();
                }),
            Action::make('uploadXml')->label('Upload e-invoice XML')->icon(Heroicon::OutlinedArrowUpTray)->color('gray')
                ->visible(fn () => self::canManage())
                ->modalHeading('Upload e-invoice XML')
                ->modalDescription('A PINT-AE (UBL) invoice or credit note a supplier e-mailed you, addressed to your TRN. Up to '
                    .round((int) config('einvoice.inbound.max_xml_bytes', 5 * 1024 * 1024) / 1048576, 1).' MB.')
                ->schema([
                    FileUpload::make('xml')->label('XML file')->required()->storeFiles(false)
                        ->acceptedFileTypes(['application/xml', 'text/xml', 'text/plain'])
                        ->maxSize((int) round((int) config('einvoice.inbound.max_xml_bytes', 5 * 1024 * 1024) / 1024)),
                ])
                ->modalSubmitActionLabel('Upload')
                ->action(function (array $data): void {
                    $file = is_array($data['xml'] ?? null) ? reset($data['xml']) : ($data['xml'] ?? null);
                    if ($file === null || $file === false) {
                        $this->notify('Not uploaded', 'Choose the e-invoice XML file.', 'error');

                        return;
                    }
                    $r = EInvoiceReceivedUi::upload($file, (int) Legacy::userId());
                    $this->notify($r['title'], $r['text'], $r['icon']);
                    $this->resetTable();
                }),
            Action::make('testConnection')->label('Test connection')->icon(Heroicon::OutlinedSignal)->color('gray')
                ->visible(fn () => self::canManage())
                ->action(function (): void {
                    $r = EInvoiceReceivedUi::testConnection();
                    $this->notify($r['title'], $r['text'], $r['icon']);
                }),
            $this->exportAction(),
        ];
    }

    // the Export button: Excel / CSV of every row of the tab and its filters, the same file as the classic page

    protected function exportFormats(): array
    {
        return EInvoiceExport::FORMATS;
    }

    protected function exportSheets(): array
    {
        return [EInvoiceExport::received((string) $this->tab, $this->getFilteredSortedTableQuery()->toBase()->get(), $this->shownTableColumns())];
    }

    protected function exportPeriod(): string
    {
        return EInvoiceExport::receivedPeriod((string) $this->tab, $this->fromdate, $this->todate);
    }

    private function notify(string $title, string $text, string $icon): void
    {
        Notification::make()->title($title)->body($text)
            ->status(match ($icon) {
                'success' => 'success', 'warning' => 'warning', 'info' => 'info', default => 'danger'
            })
            ->send();
    }

    // ---- filters + table ----------------------------------------------------------------------------

    protected function filterComponents(): array
    {
        $parties = fn () => DB::table('tbl_einvoice_inbound as i')->join('tbl_party as p', 'p.id', '=', 'i.party_id')
            ->distinct()->orderBy('p.party_name')->pluck('p.party_name', 'p.id')->all();

        return [
            Select::make('kind')->label('Kind')->placeholder('All kinds')->options(EInvoiceReceivedUi::KIND_LABELS)
                ->visible(fn () => $this->tab !== EInvoiceReceivedUi::WAITING_TAB),
            Select::make('party')->label('Supplier')->placeholder('All')->searchable()->options($parties),
            TextInput::make('search')->label('Search')->placeholder('Number, supplier or TRN')->live(debounce: 500),
            DatePicker::make('fromdate')->label('From')->native(false)->displayFormat('d/m/Y'),
            DatePicker::make('todate')->label('To')->native(false)->displayFormat('d/m/Y'),
            Toggle::make('unknown')->label('Unknown suppliers only')->inline(false)
                ->visible(fn () => $this->tab === InboundMatcher::STATUS_NEW),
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
        return $this->tab === EInvoiceReceivedUi::WAITING_TAB ? $this->waitingTable($table) : $this->receivedTable($table);
    }

    protected function receivedTable(Table $table): Table
    {
        $money = fn ($v): string => EInvoiceReceivedUi::money($v);
        $tab = $this->tab ?? InboundMatcher::STATUS_NEW;

        return $table
            ->query(fn (): Builder => EInvoiceInbound::received($this->listFilters()))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('received_at')->orderByDesc('id'))
            ->paginated([25, 50, 100])
            ->defaultPaginationPageOption(50)
            ->striped()
            ->emptyStateHeading($tab === InboundMatcher::STATUS_NEW ? 'Nothing to review' : 'No received e-invoice here')
            ->emptyStateDescription($tab === InboundMatcher::STATUS_NEW ? 'Every received e-invoice is matched or ignored. Fetch now to look for new ones.' : null)
            // every column can be hidden or shown from the table's Columns menu; the Export has the columns shown
            ->columns([
                TextColumn::make('received_at')->label('Received')->toggleable()->dateTime('d/m/Y H:i')->sortable()
                    ->description(fn (Model $r) => $r->source === 'upload' ? 'Uploaded' : 'Provider'),
                TextColumn::make('doc_kind')->label('Kind')->toggleable()->formatStateUsing(fn (?string $state) => EInvoiceReceivedUi::kindLabel($state))
                    ->description(fn (Model $r) => InboundMatcher::isSales($r->doc_kind) ? 'from a customer' : null),
                TextColumn::make('seller_name')->label('From')->toggleable()->wrap()->searchable(false)
                    ->state(fn (Model $r) => $r->party_name ?: $r->seller_name)
                    ->description(fn (Model $r) => $r->seller_trn ? 'TRN '.$r->seller_trn : null)
                    ->badge(fn (Model $r) => $r->party_id === null)->color(fn (Model $r) => $r->party_id === null ? 'danger' : null)
                    ->tooltip(fn (Model $r) => $r->party_id === null ? 'New '.InboundMatcher::partyWord($r->doc_kind).': not in your parties yet' : null),
                TextColumn::make('number')->label('Their number')->toggleable()->weight(FontWeight::Bold)->sortable(),
                TextColumn::make('issue_date')->label('Issue date')->toggleable()->date('d/m/Y')->sortable(),
                TextColumn::make('due_date')->label('Due date')->toggleable()->date('d/m/Y'),
                TextColumn::make('currency')->label('Currency')->toggleable(),
                TextColumn::make('net')->label('Net')->toggleable()->alignEnd()->formatStateUsing(fn ($state) => $money($state)),
                TextColumn::make('vat')->label('VAT')->toggleable()->alignEnd()->formatStateUsing(fn ($state) => $money($state)),
                TextColumn::make('total')->label('Total')->toggleable()->alignEnd()->formatStateUsing(fn ($state) => $money($state))->sortable(),
                TextColumn::make('best')->label(match ($tab) {
                    InboundMatcher::STATUS_MATCHED => 'Matched to', InboundMatcher::STATUS_IGNORED => 'Reason', default => 'Best match'
                })->toggleable()
                    ->state(function (Model $r) use ($tab): string {
                        if ($tab === InboundMatcher::STATUS_MATCHED) {
                            return EInvoiceReceivedUi::matchedDoc($r, true)['number'] ?? '';
                        }
                        if ($tab === InboundMatcher::STATUS_IGNORED) {
                            return (string) $r->ignore_reason;
                        }
                        $best = EInvoiceReceivedUi::bestMatch($r);

                        return $best ? $best['number'].' · '.$best['score'].'%' : 'No match';
                    })
                    ->badge(fn () => $tab === InboundMatcher::STATUS_NEW)
                    ->color(function (Model $r) use ($tab): ?string {
                        if ($tab !== InboundMatcher::STATUS_NEW) {
                            return null;
                        }
                        $best = EInvoiceReceivedUi::bestMatch($r);

                        return $best ? EInvoiceReceivedUi::scoreColor($best['score'])[0] : 'gray';
                    })
                    ->tooltip(fn (Model $r) => $tab === InboundMatcher::STATUS_NEW && ($best = EInvoiceReceivedUi::bestMatch($r)) ? implode(' • ', $best['reasons']) : null)
                    ->url(fn (Model $r) => $tab === InboundMatcher::STATUS_MATCHED ? (EInvoiceReceivedUi::matchedDoc($r, true)['url'] ?? null) : null),
            ])
            ->recordActions([
                $this->matchAction(),
                $this->createAction(),
                $this->detailsAction(),
                ActionGroup::make([
                    $this->createPartyAction(),
                    $this->setPartyAction(),
                    $this->ignoreAction(),
                    $this->restoreAction(),
                    $this->unmatchAction(),
                    Action::make('downloadXml')->label('Download XML')->icon(Heroicon::OutlinedCodeBracket)
                        ->visible(fn (Model $r) => $r->xml_path !== null)
                        ->url(fn (Model $r) => route('admin.download.received-e-invoice', $r->id)),
                ]),
            ]);
    }

    protected function waitingTable(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => EInvoiceRegisterRow::withoutReceived($this->waitingFilters()))
            ->defaultSort(fn (Builder $query) => $query->orderBy('issue_date')->orderBy('doc_number'))
            ->paginated([25, 50, 100])
            ->defaultPaginationPageOption(50)
            ->striped()
            ->heading('Purchases without a received e-invoice')
            ->description('Bills, expenses and purchase returns with VAT dated from the e-invoicing start date that the supplier issues (no self-billing) and no received e-invoice is matched to. Input VAT needs a valid tax invoice.')
            ->emptyStateHeading(fn () => PostedDocument::startDate() === null ? 'E-invoicing is off' : 'Every purchase has its supplier\'s e-invoice')
            // every column can be hidden or shown from the table's Columns menu; the Export has the columns shown
            ->columns([
                TextColumn::make('doc_type')->label('Type')->toggleable()->formatStateUsing(fn (?string $state) => PostedDocument::LABELS[$state] ?? $state),
                TextColumn::make('doc_number')->label('Number')->toggleable()->weight(FontWeight::Bold)
                    ->url(fn (Model $r) => EInvoiceUi::viewUrl($r->doc_type, (int) $r->doc_id, true)),
                TextColumn::make('issue_date')->label('Date')->toggleable()->date('d/m/Y')->sortable(),
                TextColumn::make('party_name')->label('Supplier')->toggleable()->wrap()
                    ->description(fn (Model $r) => ($r->party_trn ?? '') !== '' ? 'TRN '.$r->party_trn : null),
                TextColumn::make('net')->label('Net')->toggleable()->alignEnd()->formatStateUsing(fn ($state) => EInvoiceReceivedUi::money($state)),
                TextColumn::make('vat')->label('VAT')->toggleable()->alignEnd()->formatStateUsing(fn ($state) => EInvoiceReceivedUi::money($state)),
                TextColumn::make('total')->label('Total')->toggleable()->alignEnd()->formatStateUsing(fn ($state) => EInvoiceReceivedUi::money($state))->sortable(),
                TextColumn::make('days_waiting')->label('Days waiting')->toggleable()
                    ->state(fn (Model $r) => (int) floor((time() - strtotime((string) $r->issue_date)) / 86400))
                    ->color(fn ($state) => (int) $state > InboundMatcher::OLD_DAYS ? 'warning' : null),
            ])
            ->recordActions([
                Action::make('view')->label('View')->icon(Heroicon::OutlinedEye)->color('gray')
                    ->url(fn (Model $r) => EInvoiceUi::viewUrl($r->doc_type, (int) $r->doc_id, true)),
            ]);
    }

    // ---- row actions --------------------------------------------------------------------------------

    protected function candidatesOf(Model $r): array
    {
        return $this->candidateMemo[(int) $r->id] ??= InboundMatcher::candidates((int) $r->id);
    }

    protected function detailsAction(): Action
    {
        return Action::make('details')->label('Details')->icon(Heroicon::OutlinedEye)->color('gray')
            ->slideOver()->modalWidth(Width::FourExtraLarge)
            ->modalHeading(fn (Model $r) => EInvoiceReceivedUi::kindLabel($r->doc_kind).' '.$r->number)
            ->modalContent(fn (Model $r) => view('filament.pages.reports.received-e-invoice-detail', [
                'row' => InboundMatcher::row((int) $r->id),
                'matched' => EInvoiceReceivedUi::matchedDoc($r, true),
                'events' => EInvoiceReceivedUi::events((int) $r->id),
            ]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close');
    }

    protected function matchAction(): Action
    {
        $differences = function (Model $r, ?string $doc): array {
            foreach ($this->candidatesOf($r) as $c) {
                if ($doc === $c['type'].':'.$c['id']) {
                    return $c['differences'];
                }
            }

            return [];
        };

        return Action::make('match')->label('Match')->icon(Heroicon::OutlinedLink)->color('success')->button()
            ->visible(fn (Model $r) => $r->status === InboundMatcher::STATUS_NEW && self::canManage() && EInvoiceReceivedUi::bestMatch($r) !== null)
            ->modalHeading(fn (Model $r) => 'Match '.EInvoiceReceivedUi::kindLabel($r->doc_kind).' '.$r->number)
            ->modalDescription(fn (Model $r) => ($r->party_name ?: $r->seller_name).', '.EInvoiceReceivedUi::date($r->issue_date).', total '.EInvoiceReceivedUi::money($r->total).' '.$r->currency)
            ->modalWidth(Width::FourExtraLarge)
            ->fillForm(fn (Model $r) => ['doc' => ($b = EInvoiceReceivedUi::bestMatch($r)) ? $b['type'].':'.$b['id'] : null])
            ->schema(fn (Model $r) => [
                Select::make('doc')->label('Your document')->required()->live()
                    ->options(collect($this->candidatesOf($r))->mapWithKeys(fn ($c) => [$c['type'].':'.$c['id'] => $c['type_label'].' '.$c['number']
                        .' — '.EInvoiceReceivedUi::date($c['date']).' — '.EInvoiceReceivedUi::money($c['total']).' '.$c['currency']
                        .' — '.$c['score'].'% ('.implode(', ', $c['reasons']).')'.($c['posted'] ? ' — posted' : '')])->all()),
                Placeholder::make('differences')->label('Differences')
                    ->visible(fn (Get $get) => $differences($r, $get('doc')) !== [])
                    ->content(fn (Get $get) => self::differencesTable($differences($r, $get('doc')))),
                Checkbox::make('accept')->label('I accept these differences')
                    ->visible(fn (Get $get) => $differences($r, $get('doc')) !== []),
            ])
            ->modalSubmitActionLabel('Match')
            ->action(function (array $data, Model $r, Action $action): void {
                [$type, $id] = explode(':', (string) $data['doc']) + [null, null];
                $result = InboundMatcher::match((int) $r->id, (string) $type, (int) $id, (int) Legacy::userId(), (bool) ($data['accept'] ?? false));
                if ($result['needs_confirmation']) {
                    $this->notify('Check the differences', 'Tick "I accept these differences" to match them.', 'warning');
                    $action->halt();
                }
                $this->notify($result['ok'] ? 'Matched' : 'Not matched', $result['message'], $result['ok'] ? 'success' : 'error');
                if (! $result['ok']) {
                    $action->halt();
                }
                $this->resetTable();
            });
    }

    /** The differences as a small table (received / ours / difference). */
    public static function differencesTable(array $differences): HtmlString
    {
        return new HtmlString(Blade::render(<<<'BLADE'
            <table class="ej-received-differences" style="width:100%;font-size:.875rem">
              <thead><tr><th style="text-align:left"></th><th style="text-align:right">Received</th><th style="text-align:right">Ours</th><th style="text-align:right">Difference</th></tr></thead>
              <tbody>
              @foreach ($differences as $d)
                <tr><td>{{ $d['label'] }}</td>
                  <td style="text-align:right">{{ $d['field'] === 'date' ? \App\Support\EInvoiceReceivedUi::date($d['received']) : (is_numeric($d['received']) ? \App\Support\EInvoiceReceivedUi::money($d['received']) : $d['received']) }}</td>
                  <td style="text-align:right">{{ $d['field'] === 'date' ? \App\Support\EInvoiceReceivedUi::date($d['ours']) : (is_numeric($d['ours']) ? \App\Support\EInvoiceReceivedUi::money($d['ours']) : $d['ours']) }}</td>
                  <td style="text-align:right">{{ $d['difference'] === null ? '' : ($d['field'] === 'date' ? $d['difference'].' days' : \App\Support\EInvoiceReceivedUi::money($d['difference'])) }}</td></tr>
              @endforeach
              </tbody>
            </table>
            BLADE, ['differences' => $differences]));
    }

    protected function createAction(): Action
    {
        return Action::make('createFrom')->label('Add')->icon(Heroicon::OutlinedPlus)->color('primary')->button()
            ->visible(fn (Model $r) => $r->status === InboundMatcher::STATUS_NEW && self::canManage())
            ->modalHeading(fn (Model $r) => 'Create from '.EInvoiceReceivedUi::kindLabel($r->doc_kind).' '.$r->number)
            ->modalDescription(fn (Model $r) => 'The form opens with the header filled in from the e-invoice; you enter the lines. Saving links it.'
                .($r->party_id === null ? ' The '.InboundMatcher::partyWord($r->doc_kind).' is not in your parties yet: use "Create '.InboundMatcher::partyWord($r->doc_kind).'" first.' : ''))
            ->schema(fn (Model $r) => [
                Select::make('target')->label('Create as')->required()
                    ->options(collect(EInvoiceReceivedUi::createOptions((int) $r->id, true))->pluck('label', 'url')->all())
                    ->default(EInvoiceReceivedUi::createOptions((int) $r->id, true)[0]['url'] ?? null),
            ])
            ->modalSubmitActionLabel('Open the form')
            ->action(fn (array $data) => $this->redirect((string) $data['target']));
    }

    protected function createPartyAction(): Action
    {
        $branch = fn (): int => (int) (Legacy::branch() ?: DB::table('tbl_branch')->orderBy('id')->value('id'));

        return Action::make('createParty')
            ->label(fn (Model $r) => 'Create '.InboundMatcher::partyWord($r->doc_kind))
            ->icon(Heroicon::OutlinedUserPlus)
            ->visible(fn (Model $r) => $r->status === InboundMatcher::STATUS_NEW && $r->party_id === null && self::canManage() && PartyResource::permits('create'))
            ->modalHeading(fn (Model $r) => 'Add '.InboundMatcher::partyWord($r->doc_kind).' from the e-invoice')
            ->modalWidth(Width::FourExtraLarge)
            ->schema(fn (Schema $schema) => PartyForm::configure($schema->model(Party::class)->operation('create'), $branch()))
            ->fillForm(function (Model $r) use ($branch): array {
                $p = InboundMatcher::prefill((int) $r->id)['new_party'] ?? [];

                return array_filter([
                    'party_name' => $p['party_name'] ?? null, 'type' => $p['type'] ?? 2, 'trn' => $p['trn'] ?? null, 'address' => $p['address'] ?? null,
                    'city' => $p['city'] ?? null, 'emirate' => $p['emirate'] ?? null, 'country' => $p['country'] ?? 'AE',
                    'vat_registered' => (bool) ($p['vat_registered'] ?? false), 'branch' => $branch(),
                    'currency' => (int) DB::table('tbl_currency')->where('primary_currency', 1)->value('id') ?: null,
                ], fn ($v) => $v !== null && $v !== '');
            })
            ->action(function (array $data, Model $r, Schema $schema) use ($branch): void {
                $created = Party::createInBranches(PartyResource::columnsToAdd($data), [$branch()]);
                if ($created === []) {
                    throw ValidationException::withMessages([$schema->getStatePath().'.contact_number' => 'Duplicate Party']);
                }
                $result = InboundMatcher::setParty((int) $r->id, (int) reset($created), (int) Legacy::userId());
                InboundSync::recogniseUnknown();
                $this->notify($result['ok'] ? 'Party added' : 'Party added, not set', $result['message'], $result['ok'] ? 'success' : 'warning');
                $this->resetTable();
            });
    }

    protected function setPartyAction(): Action
    {
        return Action::make('setParty')
            ->label(fn (Model $r) => 'Set '.InboundMatcher::partyWord($r->doc_kind))
            ->icon(Heroicon::OutlinedUser)
            ->visible(fn (Model $r) => $r->status === InboundMatcher::STATUS_NEW && self::canManage())
            ->schema([
                Select::make('party')->label('Party')->required()->searchable()->options(fn () => EInvoiceReceivedUi::parties()),
            ])
            ->fillForm(fn (Model $r) => ['party' => $r->party_id])
            ->action(function (array $data, Model $r): void {
                $result = InboundMatcher::setParty((int) $r->id, (int) $data['party'], (int) Legacy::userId());
                $this->notify($result['ok'] ? 'Saved' : 'Not saved', $result['message'], $result['ok'] ? 'success' : 'error');
                $this->resetTable();
            });
    }

    protected function ignoreAction(): Action
    {
        return Action::make('ignore')->label('Ignore')->icon(Heroicon::OutlinedEyeSlash)->color('gray')
            ->visible(fn (Model $r) => $r->status === InboundMatcher::STATUS_NEW && self::canManage())
            ->modalHeading(fn (Model $r) => 'Ignore '.$r->number)
            ->schema([
                Select::make('reason')->label('Reason')->required()->options(array_combine(InboundMatcher::IGNORE_REASONS, InboundMatcher::IGNORE_REASONS)),
                TextInput::make('note')->label('Note')->maxLength(200),
            ])
            ->modalSubmitActionLabel('Ignore')
            ->action(function (array $data, Model $r): void {
                $text = trim((string) $data['reason'].(trim((string) ($data['note'] ?? '')) !== '' ? ' — '.trim((string) $data['note']) : ''));
                $result = InboundMatcher::ignore((int) $r->id, $text, (int) Legacy::userId());
                $this->notify($result['ok'] ? 'Ignored' : 'Not ignored', $result['message'], $result['ok'] ? 'success' : 'error');
                $this->resetTable();
            });
    }

    protected function restoreAction(): Action
    {
        return Action::make('restore')->label('Restore to For review')->icon(Heroicon::OutlinedArrowUturnLeft)
            ->visible(fn (Model $r) => $r->status === InboundMatcher::STATUS_IGNORED && self::canManage())
            ->requiresConfirmation()
            ->action(function (Model $r): void {
                $result = InboundMatcher::restore((int) $r->id, (int) Legacy::userId());
                $this->notify($result['ok'] ? 'Restored' : 'Not restored', $result['message'], $result['ok'] ? 'success' : 'error');
                $this->resetTable();
            });
    }

    protected function unmatchAction(): Action
    {
        return Action::make('unmatch')->label('Unmatch')->icon(Heroicon::OutlinedLinkSlash)->color('danger')
            ->visible(fn (Model $r) => $r->status === InboundMatcher::STATUS_MATCHED && self::canManage())
            ->requiresConfirmation()
            ->modalDescription(fn (Model $r) => 'The e-invoice goes back to For review. Not possible once your document is posted for e-invoicing.')
            ->action(function (Model $r): void {
                $result = InboundMatcher::unmatch((int) $r->id, (int) Legacy::userId());
                $this->notify($result['ok'] ? 'Unmatched' : 'Not unmatched', $result['message'], $result['ok'] ? 'success' : 'error');
                $this->resetTable();
            });
    }
}
