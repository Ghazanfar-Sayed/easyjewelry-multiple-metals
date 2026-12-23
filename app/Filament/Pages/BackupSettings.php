<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Support\HasReadableWidth;
use App\Filament\Support\FormGrid;
use App\Services\BackupService;
use App\Services\Reports\ReportScheduler;
use App\Services\SiteConfig;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Slider;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\InteractsWithFormActions;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;
use UnitEnum;

/**
 * Filament replacement for generalbac.php ("Settings > Backup"): shows
 * tbl_backup.last_backup, edits tbl_config.backup_email / backup_frequency
 * (GeneralbacController::store()), downloads through /admin/download/backup (the
 * panel twin of the classic /downloadbackupnow, same BackupController) and can
 * e-mail a backup right away through App\Services\BackupService.
 *
 * @property-read Schema $form
 */
class BackupSettings extends Page implements HasTable
{
    use HasReadableWidth;
    use InteractsWithFormActions;
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Backup';

    protected static ?string $title = 'Backup Settings';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'backup-settings';

    protected string $view = 'filament.pages.backup-settings';

    /**
     * @var array<string, mixed> | null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('generalbac');
    }

    public function mount(): void
    {
        $this->fillForm();
    }

    protected function fillForm(): void
    {
        $r = app(SiteConfig::class)->refresh();

        $this->form->fill([
            'last_backup' => (string) (DB::table('tbl_backup')->where('id', 1)->value('last_backup') ?? ''),
            'backup_email' => preg_split('/[,;\s]+/', (string) ($r->backup_email ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [],
            'backup_frequency' => (int) ($r->backup_frequency ?? 24),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Form::make([
                    Section::make('Backup')
                        ->gridContainer()
                        ->columns(FormGrid::COLUMNS)
                        ->schema([
                            TextInput::make('last_backup')
                                ->label('Last Backup Sent On')
                                ->readOnly()
                                ->dehydrated(false),
                            TagsInput::make('backup_email')
                                ->label('Emails')
                                ->placeholder('Add an email')
                                ->helperText('The backup is e-mailed to each address (at most '.ReportScheduler::MAX_RECIPIENTS.'). Type one and press Enter to add it.')
                                ->splitKeys(['Tab', ',', ';', ' '])
                                ->nestedRecursiveRules(['email'])
                                ->rules(['max:'.ReportScheduler::MAX_RECIPIENTS])
                                ->required(),
                            Slider::make('backup_frequency')
                                ->label('Every (Hours)')
                                ->range(1, 24)
                                ->step(1)
                                ->tooltips()
                                ->required()
                                ->columnSpan(FormGrid::WIDE),
                        ]),
                ])
                    ->id('form')
                    ->livewireSubmitHandler('save')
                    ->footer([
                        Actions::make($this->getFormActions())->key('form-actions'),
                    ]),
            ])
            ->statePath('data');
    }

    /** GeneralbacController::store() (savebackupemail). */
    public function save(): void
    {
        $data = $this->form->getState();
        [$emails, $error] = BackupService::emailList(implode(',', (array) ($data['backup_email'] ?? [])));
        if ($error !== null) {
            Notification::make()->danger()->title('Not saved')->body($error)->send();

            return;
        }

        DB::table('tbl_config')->where('id', 1)->update([
            'backup_email' => $emails,
            'backup_frequency' => (int) ($data['backup_frequency'] ?? 24),
        ]);

        app(SiteConfig::class)->refresh();

        Notification::make()->success()->title('Backup settings saved')->send();

        $this->fillForm();
    }

    /**
     * @return array<Action>
     */
    public function getFormActions(): array
    {
        return [
            Action::make('save')
                ->label('Save')
                ->submit('save')
                ->keyBindings(['mod+s']),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            // FTA plan F20: an encrypted backup made now and downloaded
            Action::make('download')
                ->label('Download a backup now')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('warning')
                ->url(route('admin.download.backup')),
            Action::make('sendNow')
                ->label('Back up now')
                ->icon(Heroicon::OutlinedCircleStack)
                ->color('primary')
                ->requiresConfirmation()
                ->modalHeading('Back up now?')
                ->modalDescription(fn (): string => 'An encrypted backup is made and kept on the server'.((string) cfg('backup_email') !== '' ? ', and e-mailed to '.cfg('backup_email') : '').'.')
                ->action(function (): void {
                    $service = app(BackupService::class);
                    try {
                        $made = $service->sendNow();
                    } catch (Throwable $e) {
                        report($e);
                        $made = false;
                    }
                    match (true) {
                        ! $made => Notification::make()->danger()->title('Backup failed')->body('See storage/logs/laravel.log.')->send(),
                        $service->mailError() !== null => Notification::make()->warning()->title('Backup made, e-mail failed')->body($service->mailFailedText())->persistent()->send(),
                        default => Notification::make()->success()->title('Backup made')->send(),
                    };
                    $this->fillForm();
                    $this->resetTable();
                }),
            // FTA plan F20: a backup file from this site or another one running this app, checked and added
            // to the list as "uploaded" (BackupService::import()); it is restored from the list
            Action::make('upload')
                ->label('Upload a backup')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->color('gray')
                ->visible(fn (): bool => Legacy::role() === 1)
                ->modalHeading('Upload a backup')
                ->modalDescription('A backup file (.ejbk) downloaded earlier from this site or from another site running Easy Jewelry. It is checked (header, decryption, structure, that it is a backup of this app and not of a newer version) and added to the list; nothing is restored until you press Restore on it.')
                ->schema([
                    FileUpload::make('file')
                        ->label('Backup file')
                        ->required()
                        ->storeFiles(false)
                        ->maxSize(intdiv(BackupService::uploadLimit(), 1024))
                        ->helperText('Largest file: '.BackupService::uploadLimitText().'.'),
                    TextInput::make('key')
                        ->label('Backup key (only for a backup made on another server)')
                        ->password()
                        ->revealable()
                        ->autocomplete('new-password')
                        ->helperText('That server\'s BACKUP_KEY, or its APP_KEY when BACKUP_KEY is blank. It is used only to open this file: never stored or logged.'),
                ])
                ->modalSubmitActionLabel('Upload and check')
                ->action(function (array $data, Action $action): void {
                    if (Legacy::role() !== 1) {
                        Notification::make()->danger()->title('Only an administrator can upload a backup')->send();
                        $action->halt();
                    }
                    $file = is_array($data['file'] ?? null) ? reset($data['file']) : ($data['file'] ?? null);
                    if (! $file instanceof TemporaryUploadedFile) {
                        Notification::make()->danger()->title('Backup not accepted')->body('Choose a backup file (.ejbk) to upload.')->send();
                        $action->halt();
                    }
                    try {
                        $result = app(BackupService::class)->import((string) $file->getRealPath(), $file->getClientOriginalName(), $data['key'] ?? null, (int) Legacy::userId());
                        $b = $result['backup'];
                        Notification::make()->success()->title('Backup uploaded')
                            ->body($b->original_name.' was checked and added to the list: '.$b->tables.' tables, '.number_format((int) $b->rows).' rows'
                                .($b->made_at ? ', made '.date('d/m/Y H:i', strtotime((string) $b->made_at)) : '').'. '
                                .implode(' ', $result['notes']).' To bring its data back, press Restore on it.')
                            ->persistent()->send();
                    } catch (Throwable $e) {
                        Notification::make()->danger()->title('Backup not accepted')->body($e->getMessage())->persistent()->send();
                    } finally {
                        $file->delete();
                    }
                    $this->resetTable();
                }),
            Action::make('archive')
                ->label('Archive a year')
                ->icon(Heroicon::OutlinedArchiveBox)
                ->color('gray')
                ->visible(fn (): bool => Legacy::role() === 1)
                ->modalDescription('Keeps the year\'s FTA Audit File, its filed VAT return files and a backup read-only on the server, for the five years the FTA can ask for them.')
                ->schema([
                    Select::make('year')->label('Year')->required()
                        ->options(fn () => array_combine($years = BackupService::archivableYears(), $years)),
                ])
                ->action(function (array $data): void {
                    try {
                        $result = app(BackupService::class)->archive((int) $data['year'], (int) Legacy::userId());
                        Notification::make()->success()->title('Year '.$data['year'].' archived')
                            ->body(count($result['files']).' file(s) kept.'.($result['notes'] ? ' '.implode(' ', $result['notes']) : ''))->persistent()->send();
                    } catch (Throwable $e) {
                        Notification::make()->danger()->title('Not archived')->body($e->getMessage())->persistent()->send();
                    }
                    $this->resetTable();
                }),
        ];
    }

    /** FTA plan F20: the register of backups (App\Services\BackupService), newest first. */
    public function table(Table $table): Table
    {
        $service = app(BackupService::class);

        return $table
            ->heading('Backups')
            ->description('Every backup is encrypted. Daily backups are kept '.(int) config('backup.keep_daily_days').' days, the first of each month '.(int) config('backup.keep_monthly_months').' months; manual, uploaded, pre-restore and archive backups are kept.')
            ->records(fn (): array => collect($service->list())->mapWithKeys(fn ($b) => [$b->id => (array) $b])->all())
            ->paginated([25, 50, 100])
            ->columns([
                TextColumn::make('created_at')->label('Made')->dateTime('d/m/Y H:i')
                    ->description(fn (array $record) => $record['username'] ?? ($record['created_by'] ? '#'.$record['created_by'] : 'scheduled')),
                TextColumn::make('kind')->label('Kind')->badge()
                    ->formatStateUsing(fn ($state, array $record) => $state === 'archive' ? 'archive '.$record['year'] : $state)
                    ->description(fn (array $record) => ($record['original_name'] ?? null)
                        ? $record['original_name'].(($record['made_at'] ?? null) ? ' · made '.date('d/m/Y H:i', strtotime((string) $record['made_at'])) : '') : null)
                    ->color(fn ($state) => match ($state) {
                        'archive' => 'info', 'prerestore' => 'warning', 'manual' => 'gray', 'uploaded' => 'primary', default => 'success',
                    }),
                TextColumn::make('size')->label('Size')->formatStateUsing(fn ($state) => number_format((int) $state / 1024).' KB')
                    ->description(fn (array $record) => number_format((int) $record['rows']).' rows · '.(int) $record['tables'].' tables'),
                TextColumn::make('verify_status')->label('Verified')->badge()->placeholder('not yet')
                    ->formatStateUsing(fn ($state, array $record) => ($state === 'ok' ? 'OK' : 'FAILED').' '.date('d/m/Y', strtotime((string) $record['verified_at'])))
                    ->color(fn ($state) => $state === 'ok' ? 'success' : 'danger')
                    ->tooltip(fn (array $record) => $record['verify_message']),
                TextColumn::make('removed_at')->label('Status')->placeholder('kept')
                    ->formatStateUsing(fn ($state) => 'removed '.date('d/m/Y', strtotime((string) $state)))
                    ->description(fn (array $record) => $record['restored_at'] ? 'restored '.date('d/m/Y H:i', strtotime((string) $record['restored_at'])) : null),
            ])
            ->recordActions([
                Action::make('get')->label('Download')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                    ->url(fn (array $record) => route('admin.download.backup', ['id' => $record['id']]))
                    ->visible(fn (array $record) => $record['removed_at'] === null),
                Action::make('verify')->label('Verify')->icon(Heroicon::OutlinedShieldCheck)->color('gray')
                    ->visible(fn (array $record) => $record['removed_at'] === null)
                    ->action(function (array $record) use ($service): void {
                        [$ok, $message] = $service->verify((object) $record);
                        ($ok ? Notification::make()->success()->title('Backup verified') : Notification::make()->danger()->title('Backup failed the check'))
                            ->body($message)->persistent()->send();
                        $this->resetTable();
                    }),
                Action::make('restore')->label('Restore')->icon(Heroicon::OutlinedArrowUturnLeft)->color('danger')
                    ->visible(fn (array $record) => $record['removed_at'] === null && Legacy::role() === 1)
                    ->modalHeading('Restore this backup?')
                    ->modalDescription(fn (array $record) => 'EVERY table is replaced with the backup '.(($record['original_name'] ?? null) ?: $record['file'])
                        .' of '.date('d/m/Y H:i', strtotime((string) (($record['made_at'] ?? null) ?: $record['created_at'])))
                        .'. Everything saved since then is replaced. A backup of the current data is taken first.')
                    ->schema([
                        TextInput::make('password')->label('Your password')->password()->required(),
                        TextInput::make('confirm')->label('Type RESTORE')->required(),
                    ])
                    ->modalSubmitActionLabel('Restore')
                    ->action(function (array $record, array $data, Action $action) use ($service): void {
                        $user = auth()->user();
                        if (! $user || ! Hash::check((string) $data['password'], (string) $user->getAuthPassword()) || trim((string) $data['confirm']) !== 'RESTORE') {
                            Notification::make()->danger()->title('Not restored')->body('Enter your password and type RESTORE.')->send();
                            $action->halt();
                        }
                        try {
                            $before = $service->restore((object) $record, (int) Legacy::userId());
                            Notification::make()->success()->title('Backup restored')->body('The data from before the restore is kept in backup '.$before->file.'.'
                                .($before->migrations_run ? ' '.$before->migrations_run.' database change(s) were run to bring the backup up to this version.' : ''))->persistent()->send();
                        } catch (Throwable $e) {
                            report($e);
                            Notification::make()->danger()->title('Not restored')->body($e->getMessage())->persistent()->send();
                        }
                        $this->resetTable();
                    }),
            ]);
    }
}
