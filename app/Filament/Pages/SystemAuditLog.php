<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Reports\ReportPage;
use App\Services\AuditTrail;
use App\Services\ChangeLog;
use App\Support\Legacy;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * "System Audit Log" (FTA plan F17, admin only): changes to settings, parties, branches, users, roles,
 * VAT codes, currencies, accounts and VAT returns, logins and failed logins, and the FTA files handed
 * out (App\Services\ChangeLog). Built like its sibling App\Filament\Pages\AuditLog: a live filters form
 * above a paginated table. The CSV comes from the classic /systemauditlog.
 */
class SystemAuditLog extends ReportPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = null;

    protected static ?string $navigationLabel = 'System Audit Log';

    protected static ?string $title = 'System Audit Log';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'system-audit-log';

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

    /** A new filter starts the list again at page 1. */
    public function updatedFilters(): void
    {
        $this->resetPage($this->getTablePaginationPageName());
    }

    protected function filterComponents(): array
    {
        return [
            Select::make('period')
                ->label('Date')
                ->options(AuditTrail::PERIODS)
                ->default('today')
                ->selectablePlaceholder(false),
            DatePicker::make('from')->label('From')->native(false)->displayFormat('d/m/Y')
                ->visible(fn (Get $get) => $get('period') === 'custom'),
            DatePicker::make('to')->label('To')->native(false)->displayFormat('d/m/Y')
                ->visible(fn (Get $get) => $get('period') === 'custom'),
            Select::make('area')
                ->label('Area')
                ->placeholder('All areas')
                ->options(array_combine(ChangeLog::areas(), ChangeLog::areas())),
            Select::make('action')
                ->label('Action')
                ->placeholder('All actions')
                ->options(array_combine(ChangeLog::ACTIONS, ChangeLog::ACTIONS)),
            Select::make('user')
                ->label('User')
                ->placeholder('All users')
                ->options(fn () => DB::table('tbl_user')->orderBy('username')->pluck('username', 'userid')->all())
                ->searchable(),
            TextInput::make('search')
                ->label('Search')
                ->placeholder('Name, field, value')
                ->live(debounce: 500),
        ];
    }

    /** @return array{0: string, 1: string} */
    protected function range(): array
    {
        $period = (string) $this->filter('period');

        return AuditTrail::range(array_key_exists($period, AuditTrail::PERIODS) ? $period : 'today', $this->filter('from'), $this->filter('to'));
    }

    protected function logQuery(): Builder
    {
        [$from, $to] = $this->range();

        return ChangeLog::query($from, $to, [
            'area' => (string) $this->filter('area'),
            'action' => (string) $this->filter('action'),
            'user' => (int) $this->filter('user'),
            'search' => (string) $this->filter('search'),
        ]);
    }

    /** Every event of the filter as CSV (the panel's own /admin/download/system-audit-log). */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('csv')
                ->label('Export CSV')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->url(function (): string {
                    $custom = $this->filter('period') === 'custom';

                    return route('admin.download.system-audit-log').'?'.http_build_query(array_filter([
                        'period' => $this->filter('period'), 'from' => $custom ? $this->filter('from') : null, 'to' => $custom ? $this->filter('to') : null,
                        'area' => $this->filter('area'), 'action' => $this->filter('action'), 'user' => $this->filter('user'),
                        'search' => $this->filter('search'),
                    ]));
                }),
            $this->exportAction(),
        ];
    }

    /** One log row as a table record. */
    protected static function record(object $row): array
    {
        $recordId = (string) ($row->record_id ?? '');

        return [
            'time' => date('d/M/Y H:i:s', strtotime((string) $row->event_at)),
            'user' => $row->username ?? ($row->user_id ? '#'.$row->user_id : 'system'),
            'area' => (string) $row->area,
            'action' => (string) $row->action,
            'record' => (string) $row->label,
            'record_id' => $recordId !== '' && $row->area !== 'Login' ? '#'.$recordId : null,
            'summary' => (string) $row->summary,
            'ip' => (string) ($row->ip ?? ''),
            'via' => $row->via ? (string) $row->via : null,
        ];
    }

    public static function actionColor(string $action): string
    {
        return match ($action) {
            'Added' => 'success',
            'Edited' => 'warning',
            'Deleted', 'Failed login' => 'danger',
            'Exported', 'Uploaded' => 'info',
            'Restored' => 'danger',
            default => 'gray', // Login, Logout
        };
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (int|string $page, int|string $recordsPerPage): LengthAwarePaginator|array {
                $query = $this->logQuery();

                if ($recordsPerPage === 'all' || (int) $recordsPerPage < 1) {
                    $rows = [];
                    foreach ($query->limit(5000)->get() as $row) {
                        $rows[$row->id] = static::record($row);
                    }

                    return $rows;
                }

                $paginator = $query->paginate((int) $recordsPerPage, ['*'], 'page', max(1, (int) $page));
                $rows = [];
                foreach ($paginator->items() as $row) {
                    $rows[$row->id] = static::record($row);
                }

                return new LengthAwarePaginator($rows, $paginator->total(), $paginator->perPage(), $paginator->currentPage());
            })
            ->paginated([25, 50, 100, 'all'])
            ->defaultPaginationPageOption(50)
            ->striped()
            ->emptyStateHeading('Nothing was logged in this period')
            ->columns([
                TextColumn::make('time')->label('Time'),
                TextColumn::make('user')->label('User'),
                TextColumn::make('area')->label('Area'),
                TextColumn::make('action')->label('Action')->badge()
                    ->color(fn (string $state) => static::actionColor($state)),
                TextColumn::make('record')->label('Record')->wrap()
                    ->description(fn (array $record) => $record['record_id']),
                TextColumn::make('summary')->label('Changes')->wrap(),
                TextColumn::make('ip')->label('IP')
                    ->description(fn (array $record) => $record['via']),
            ]);
    }
}
