<?php

namespace App\Filament\Pages;

use App\Filament\Support\LegacyOptions;
use App\Services\Reports\ReportCatalog;
use App\Services\Reports\ReportFile;
use App\Services\Reports\ReportScheduler;
use App\Support\Legacy;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * "Report Schedules" (FTA plan F22, administrators): reports e-mailed weekly, monthly, quarterly or yearly
 * (App\Services\Reports\ReportScheduler), and any of them downloaded now for any period. The classic
 * /reportschedules does the same.
 */
class ReportSchedules extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Accountant';

    protected static ?string $navigationLabel = 'Report Schedules';

    protected static ?string $title = 'Report Schedules';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'report-schedules';

    protected string $view = 'filament.pages.reports.filtered-table-page';

    public static function canAccess(): bool
    {
        return Legacy::role() === 1;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    /** The fields of a schedule (new and edit). */
    private static function fields(): array
    {
        return [
            TextInput::make('name')->label('Name')->required()->maxLength(100),
            Select::make('report')->label('Report')->options(ReportCatalog::REPORTS)->required(),
            Select::make('frequency')->label('How often')->options(ReportScheduler::FREQUENCIES)->required()->default('monthly'),
            Select::make('format')->label('File')->options(ReportFile::FORMATS)->required()->default('xlsx'),
            Textarea::make('recipients')->label('Send to')->helperText('E-mail addresses, separated by commas (at most '.ReportScheduler::MAX_RECIPIENTS.').')->required()->rows(2),
            Select::make('branch')->label('Branch')->placeholder('All branches')->options(fn () => LegacyOptions::branches()),
            Toggle::make('active')->label('Active')->default(true),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('create')->label('New schedule')->icon(Heroicon::OutlinedPlus)
                ->schema(self::fields())
                ->action(function (array $data, Action $action): void {
                    [, $error] = ReportScheduler::save($data);
                    if ($error !== null) {
                        Notification::make()->danger()->title('Not saved')->body($error)->send();
                        $action->halt();
                    }
                    Notification::make()->success()->title('Schedule saved')->send();
                    $this->resetTable();
                }),
            Action::make('download')->label('Download a report now')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->schema([
                    Select::make('report')->label('Report')->options(ReportCatalog::REPORTS)->required(),
                    DatePicker::make('from')->label('From')->native(false)->displayFormat('d/m/Y')->required()->default(date('Y-m-01')),
                    DatePicker::make('to')->label('To')->native(false)->displayFormat('d/m/Y')->required()->default(date('Y-m-d')),
                    Select::make('branch')->label('Branch')->placeholder('All branches')->options(fn () => LegacyOptions::branches()),
                    Select::make('format')->label('File')->options(ReportFile::FORMATS)->required()->default('xlsx'),
                ])
                ->action(function (array $data) {
                    [$name, $type, $content] = app(ReportScheduler::class)->generate($data['report'], $data['from'], $data['to'], ((int) ($data['branch'] ?? 0)) ?: null, $data['format']);

                    return response()->streamDownload(fn () => print ($content), $name, ['Content-Type' => $type]);
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->description('Each schedule covers the last complete week, month, VAT quarter or year, is e-mailed to its recipients and kept on the server. A run that fails opens a system alert.')
            ->records(fn (): array => collect(ReportScheduler::list())->mapWithKeys(fn ($s) => [$s->id => (array) $s])->all())
            ->paginated(false)
            ->emptyStateHeading('No schedule yet')
            ->emptyStateDescription('Add one with "New schedule", or download a report now.')
            ->columns([
                TextColumn::make('name')->label('Schedule')->weight('medium')
                    ->description(fn (array $record) => ReportCatalog::label($record['report'])),
                TextColumn::make('frequency')->label('How often')->formatStateUsing(fn ($state) => ucfirst($state))
                    ->description(fn (array $record) => strtoupper($record['format']).($record['branch'] ? ' · '.(fetchbranchname($record['branch']) ?: 'branch '.$record['branch']) : '')),
                TextColumn::make('recipients')->label('Send to')->wrap(),
                TextColumn::make('next_run_at')->label('Next')->dateTime('d/m/Y H:i')
                    ->formatStateUsing(fn ($state, array $record) => $record['active'] ? date('d/m/Y H:i', strtotime((string) $state)) : 'paused'),
                TextColumn::make('last_status')->label('Last run')->badge()->placeholder('never')
                    ->formatStateUsing(fn ($state, array $record) => ($state === 'ok' ? 'sent' : 'failed').' '.date('d/m/Y', strtotime((string) $record['last_run_at'])))
                    ->color(fn ($state) => $state === 'ok' ? 'success' : 'danger')
                    ->tooltip(fn (array $record) => $record['last_message']),
            ])
            ->recordActions([
                Action::make('runNow')->label('Run now')->icon(Heroicon::OutlinedPaperAirplane)->color('gray')
                    ->requiresConfirmation()->modalDescription(fn (array $record) => 'The report of the last complete period is e-mailed to '.$record['recipients'].'.')
                    ->action(function (array $record): void {
                        $run = app(ReportScheduler::class)->run((object) $record, null, (int) Legacy::userId());
                        $run->status === 'ok'
                            ? Notification::make()->success()->title('Report sent')->body($run->period_from.' – '.$run->period_to.' to '.$run->sent_to)->send()
                            : Notification::make()->danger()->title('Report failed')->body((string) $run->message)->persistent()->send();
                        $this->resetTable();
                    }),
                Action::make('edit')->label('Edit')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
                    ->fillForm(fn (array $record) => $record + ['active' => (bool) $record['active']])
                    ->schema(self::fields())
                    ->action(function (array $record, array $data, Action $action): void {
                        [, $error] = ReportScheduler::save($data, (int) $record['id']);
                        if ($error !== null) {
                            Notification::make()->danger()->title('Not saved')->body($error)->send();
                            $action->halt();
                        }
                        $this->resetTable();
                    }),
                Action::make('delete')->label('Delete')->icon(Heroicon::OutlinedTrash)->color('danger')->requiresConfirmation()
                    ->action(function (array $record): void {
                        DB::table('tbl_report_schedule')->where('id', $record['id'])->delete();
                        $this->resetTable();
                    }),
            ]);
    }
}
