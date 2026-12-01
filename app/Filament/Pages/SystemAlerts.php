<?php

namespace App\Filament\Pages;

use App\Services\SystemAlerts as Alerts;
use App\Support\Legacy;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

/**
 * "System Alerts" (FTA plan F21, administrators): the open alerts (App\Services\SystemAlerts) and those
 * closed in the last 30 days — the classic /systemalerts shows the same.
 */
class SystemAlerts extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    protected static ?string $navigationLabel = 'System Alerts';

    protected static ?string $title = 'System Alerts';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'system-alerts';

    protected string $view = 'filament.pages.reports.filtered-table-page';

    public static function canAccess(): bool
    {
        return Alerts::visible();
    }

    public static function getNavigationBadge(): ?string
    {
        return ($count = Alerts::count()) > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('check')->label('Check now')->icon(Heroicon::OutlinedArrowPath)->color('gray')
                ->action(function (): void {
                    $open = Alerts::check();
                    Notification::make()->success()->title($open.' alert(s) open')->send();
                    $this->resetTable();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->description('Backups, VAT returns due, the closing date and the FTA Audit File are checked every morning; administrators are e-mailed when an alert opens. '
                .'An alert closes by itself once the cause is fixed. Dismiss only takes it off the count.')
            ->records(fn (): array => collect(Alerts::list())->mapWithKeys(fn ($a) => [$a->id => (array) $a])->all())
            ->paginated(false)
            ->emptyStateHeading('No alerts')
            ->emptyStateDescription('Everything checked is in order.')
            ->columns([
                TextColumn::make('level')->label('')->badge()
                    ->formatStateUsing(fn ($state, array $record) => $record['resolved_at'] ? 'closed' : ($state === 'danger' ? 'action needed' : 'notice'))
                    ->color(fn ($state, array $record) => $record['resolved_at'] ? 'gray' : $state),
                TextColumn::make('title')->label('Alert')->weight('medium')->wrap()
                    ->description(fn (array $record) => $record['message'])
                    ->url(fn (array $record) => $record['url'] && ! $record['resolved_at'] ? Alerts::link($record['url'], panel: true) : null),
                TextColumn::make('first_at')->label('First seen')->dateTime('d/m/Y H:i'),
                TextColumn::make('last_at')->label('Last seen')->dateTime('d/m/Y H:i')
                    ->description(fn (array $record) => $record['times'] > 1 ? $record['times'].' times' : null),
                TextColumn::make('status')->label('Status')
                    ->state(fn (array $record) => $record['resolved_at'] ? 'closed '.date('d/m/Y', strtotime((string) $record['resolved_at']))
                        : ($record['dismissed_at'] ? 'dismissed by '.($record['dismissed_name'] ?? '#'.$record['dismissed_by']) : 'open')),
            ])
            ->recordActions([
                Action::make('dismiss')->label('Dismiss')->icon(Heroicon::OutlinedEyeSlash)->color('gray')
                    ->visible(fn (array $record) => ! $record['resolved_at'] && ! $record['dismissed_at'])
                    ->action(function (array $record): void {
                        Alerts::dismiss((int) $record['id'], (int) Legacy::userId());
                        $this->resetTable();
                    }),
            ]);
    }
}
