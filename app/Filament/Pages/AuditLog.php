<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Reports\ReportPage;
use App\Services\AuditTrail;
use App\Support\Legacy;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * Company-wide audit log (classic /auditlog, AuditlogController), like QuickBooks'
 * Audit Log: every event of every per-document audit log (App\Services\AuditTrail)
 * filtered by date changed (Today by default), user, event type and action, with a
 * per event type / action count above the list. Admins only.
 */
class AuditLog extends ReportPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = null;

    protected static ?string $navigationLabel = 'Audit Log';

    protected static ?string $title = 'Audit Log';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'audit-log';

    protected string $view = 'filament.pages.reports.filtered-table-page';

    public static function canAccess(): bool
    {
        return Legacy::role() === 1;
    }

    public function mount(): void
    {
        $this->filters = ($this->filters ?? []) + ['period' => 'today'];

        parent::mount();
    }

    /** A new filter (or a summary count clicked) starts the list again at page 1. */
    public function updatedFilters(): void
    {
        $this->resetPage($this->getTablePaginationPageName());
    }

    protected function filterComponents(): array
    {
        return [
            Select::make('period')
                ->label('Date changed')
                ->options(AuditTrail::PERIODS)
                ->default('today')
                ->selectablePlaceholder(false),
            DatePicker::make('from')->label('From')->native(false)->displayFormat('d/m/Y')
                ->visible(fn (Get $get) => $get('period') === 'custom'),
            DatePicker::make('to')->label('To')->native(false)->displayFormat('d/m/Y')
                ->visible(fn (Get $get) => $get('period') === 'custom'),
            Select::make('user')
                ->label('User')
                ->placeholder('All users')
                ->options(fn () => DB::table('tbl_user')->orderBy('username')->pluck('username', 'userid')->all())
                ->searchable(),
            Select::make('type')
                ->label('Event type')
                ->placeholder('All')
                ->options(AuditTrail::sourceOptions()),
            Select::make('action')
                ->label('Action')
                ->placeholder('All')
                ->options(array_combine(AuditTrail::ACTIONS, AuditTrail::ACTIONS)),
            TextInput::make('search')
                ->label('Search')
                ->placeholder('Name, reference, change, #'),
        ];
    }

    /** Filters + summary grid + event list. */
    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                EmbeddedSchema::make('filtersForm'),
                Section::make(fn () => 'Summary — '.$this->rangeText())
                    ->compact()
                    ->schema([
                        View::make('filament.pages.audit-log-summary')
                            ->viewData(fn () => [
                                'counts' => AuditTrail::counts($this->auditQuery()),
                                'sources' => AuditTrail::sources(),
                                'actions' => AuditTrail::ACTIONS,
                            ]),
                    ]),
                EmbeddedTable::make(),
            ]);
    }

    /** @return array{0: string, 1: string} */
    protected function range(): array
    {
        return AuditTrail::range($this->filter('period'), $this->filter('from'), $this->filter('to'));
    }

    protected function rangeText(): string
    {
        [$from, $to] = $this->range();
        $label = AuditTrail::PERIODS[$this->filter('period')] ?? AuditTrail::PERIODS['today'];

        return $label.': '.($from === $to ? date('d/M/Y', strtotime($from)) : date('d/M/Y', strtotime($from)).' – '.date('d/M/Y', strtotime($to)));
    }

    protected function auditQuery(): Builder
    {
        [$from, $to] = $this->range();

        return AuditTrail::query($from, $to, [
            'sources' => array_filter([(string) $this->filter('type')]),
            'action' => (string) $this->filter('action'),
            'user' => (int) $this->filter('user'),
            'search' => (string) $this->filter('search'),
        ]);
    }

    /** FTA plan F17: every event of the filter as CSV (the panel's own /admin/download/audit-log). */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('csv')
                ->label('Export all (CSV)')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->url(fn (): string => route('admin.download.audit-log').'?'.http_build_query(array_filter([
                    'period' => $this->filter('period'), 'from' => $this->filter('from'), 'to' => $this->filter('to'),
                    'type' => $this->filter('type'), 'action' => $this->filter('action'), 'user' => $this->filter('user'),
                    'search' => $this->filter('search'),
                ]))),
            $this->exportAction(),
        ];
    }

    /** One event as a table record. */
    protected static function record(object $row): array
    {
        $p = AuditTrail::present($row);
        $docId = (int) $row->doc_id;

        return [
            'when' => date('d/M/Y H:i', strtotime((string) $row->event_at)),
            'user' => $p['user'],
            'action' => $p['action'],
            'event' => '<b>'.e($p['source']['noun'].' #'.$docId).'</b>'.($p['ref'] !== '' ? '<br><small>'.e($p['ref']).'</small>' : ''),
            'name' => $p['name'],
            'date' => $p['date'],
            'amount' => $p['amount'],
            'branch' => $p['branch'],
            'summary' => $p['summary'],
            'url' => $p['filamentUrl'],
            'docUrl' => $p['source']['filament']::urlForDocument($docId),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (int|string $page, int|string $recordsPerPage): LengthAwarePaginator|array {
                $query = $this->auditQuery();

                if ($recordsPerPage === 'all' || (int) $recordsPerPage < 1) {
                    $rows = [];
                    foreach ($query->limit(5000)->get() as $row) {
                        $rows[$row->source.'-'.$row->id] = static::record($row);
                    }

                    return $rows;
                }

                $paginator = $query->paginate((int) $recordsPerPage, ['*'], 'page', max(1, (int) $page));
                $rows = [];
                foreach ($paginator->items() as $row) {
                    $rows[$row->source.'-'.$row->id] = static::record($row);
                }

                return new LengthAwarePaginator($rows, $paginator->total(), $paginator->perPage(), $paginator->currentPage());
            })
            ->paginated([25, 50, 100, 'all'])
            ->defaultPaginationPageOption(50)
            ->striped()
            ->emptyStateHeading('Nothing was added, changed, deleted or printed in this period')
            ->columns([
                TextColumn::make('when')->label('Date changed'),
                TextColumn::make('user')->label('User'),
                TextColumn::make('action')->label('Action')->badge()
                    ->color(fn (string $state) => match (AuditTrail::actionColor($state)) {
                        'secondary' => 'gray',
                        default => AuditTrail::actionColor($state),
                    }),
                TextColumn::make('event')->label('Event')
                    ->html()
                    ->formatStateUsing(fn ($state) => new HtmlString((string) $state))
                    ->url(fn (array $record) => $record['docUrl'])
                    ->tooltip('Full history of this record'),
                TextColumn::make('name')->label('Name')->wrap(),
                TextColumn::make('date')->label('Date'),
                TextColumn::make('amount')->label('Amount')->alignEnd(),
                TextColumn::make('branch')->label('Branch'),
                TextColumn::make('summary')->label('What changed')->wrap()->limit(160)
                    ->tooltip(fn (array $record) => mb_strlen($record['summary']) > 160 ? $record['summary'] : null),
            ])
            ->recordActions([
                Action::make('history')
                    ->label('History')
                    ->icon(Heroicon::OutlinedClock)
                    ->color('info')
                    ->url(fn (array $record) => $record['url']),
            ]);
    }
}
