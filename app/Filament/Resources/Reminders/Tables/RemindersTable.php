<?php

namespace App\Filament\Resources\Reminders\Tables;

use App\Models\Reminder;
use App\Support\Legacy;
use DateTime;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/**
 * "View Reminders" list (legacy viewreminders.php): only the current user's
 * reminders, with the signed number of remaining days.
 */
class RemindersTable
{
    /** Legacy: signed day difference between today and the reminder date. */
    public static function remainingDays(Reminder $reminder): int
    {
        $date = (string) $reminder->date;
        if ($date === '' || str_starts_with($date, '0000-00-00')) {
            return 0;
        }

        try {
            return (int) (new DateTime)->diff(new DateTime($date))->format('%r%a');
        } catch (\Throwable) {
            return 0;
        }
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->where('creator', Legacy::userId()))
            ->defaultSort('id')
            ->striped()
            ->columns([
                TextColumn::make('remaining')->label('Remaining Day(s)')->weight('bold')
                    ->state(fn (Reminder $record) => self::remainingDays($record))
                    ->formatStateUsing(fn ($state) => match (true) {
                        $state > 0 => '+'.$state.' days',
                        $state < 0 => $state.' days',
                        default => 'Today',
                    })
                    ->color(fn ($state) => match (true) {
                        $state > 0 => 'success',
                        $state < 0 => 'danger',
                        default => 'warning',
                    })
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('date', $direction)),
                TextColumn::make('id')->label('ID')->sortable()->weight('bold'),
                TextColumn::make('date')->label('Date')->sortable()
                    ->formatStateUsing(fn ($state) => (string) $state),
                TextColumn::make('memo')->label('Memo')->searchable()->wrap(),
                TextColumn::make('creator')->label('Creator')
                    ->state(function (Reminder $record) {
                        $ts = strtotime((string) $record->created_at);

                        return new HtmlString('<b>'.e((string) fetchusername($record->creator)).'</b><br>'
                            .($ts ? date('d/m/Y h:i A', $ts) : e((string) $record->created_at)));
                    })
                    ->html(),
            ])
            ->recordActions([
                DeleteAction::make()
                    ->modalDescription('Once deleted, you will not be able to recover the reminder !')
                    ->successNotification(Notification::make()->success()->title('Reminder deleted')),
            ]);
    }
}
