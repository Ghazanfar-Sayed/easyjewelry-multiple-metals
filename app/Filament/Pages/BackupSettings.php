<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Support\HasReadableWidth;
use App\Services\BackupService;
use App\Services\SiteConfig;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Slider;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\InteractsWithFormActions;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Throwable;
use UnitEnum;

/**
 * Filament replacement for generalbac.php ("Settings > Backup"): shows
 * tbl_backup.last_backup, edits tbl_config.backup_email / backup_frequency
 * (GeneralbacController::store()), links to /downloadbackupnow and can
 * e-mail a backup right away through App\Services\BackupService.
 *
 * @property-read Schema $form
 */
class BackupSettings extends Page
{
    use HasReadableWidth;
    use InteractsWithFormActions;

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
            'backup_email' => (string) ($r->backup_email ?? ''),
            'backup_frequency' => (int) ($r->backup_frequency ?? 24),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Form::make([
                    Section::make('Backup')
                        ->schema([
                            TextInput::make('last_backup')
                                ->label('Last Backup Sent On')
                                ->readOnly()
                                ->dehydrated(false),
                            TextInput::make('backup_email')
                                ->label('Email')
                                ->email()
                                ->required()
                                ->maxLength(255),
                            Slider::make('backup_frequency')
                                ->label('Every (Hours)')
                                ->range(1, 24)
                                ->step(1)
                                ->tooltips()
                                ->required(),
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

        DB::table('tbl_config')->where('id', 1)->update([
            'backup_email' => (string) ($data['backup_email'] ?? ''),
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
            Action::make('download')
                ->label('Download Backup Now')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('warning')
                ->url(url('/downloadbackupnow')),

            Action::make('sendNow')
                ->label('Send backup now')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->color('primary')
                ->requiresConfirmation()
                ->modalHeading('Send backup now?')
                ->modalDescription(fn (): string => 'A full database dump will be e-mailed to '.((string) cfg('backup_email') ?: '(no backup e-mail set)').'.')
                ->action(function (): void {
                    if (! config('legacy.backup_enabled')) {
                        Notification::make()->warning()
                            ->title('Backups are disabled')
                            ->body('BACKUP_ENABLED is off in the environment; no e-mail was sent.')
                            ->send();

                        return;
                    }

                    if ((string) cfg('backup_email') === '') {
                        Notification::make()->danger()
                            ->title('No backup e-mail')
                            ->body('Save a backup e-mail address first.')
                            ->send();

                        return;
                    }

                    try {
                        $sent = app(BackupService::class)->sendNow();
                    } catch (Throwable $e) {
                        report($e);
                        $sent = false;
                    }

                    if ($sent) {
                        Notification::make()->success()
                            ->title('Backup sent')
                            ->body('The backup was e-mailed to '.cfg('backup_email').'.')
                            ->send();
                    } else {
                        Notification::make()->danger()
                            ->title('Backup failed')
                            ->body('The backup e-mail could not be sent; see storage/logs/laravel.log.')
                            ->send();
                    }

                    $this->fillForm();
                }),
        ];
    }
}
