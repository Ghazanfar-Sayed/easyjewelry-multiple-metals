<?php

namespace App\Filament\Resources\Branches\Tables;

use App\Models\Branch;
use App\Support\ClosingDate;
use App\Support\Emirates;
use App\Support\Metal;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * "View Branches" list (legacy viewbranches.php).
 */
class BranchesTable
{
    /** Legacy: validatedelete($pdo, "branch", id) - any table with a `branch` column referencing the row (validatedeletebranch()). */
    public static function inUse(Branch $branch): bool
    {
        static $cache = [];

        return $cache[$branch->id] ??= validatedeletebranch($branch->id);
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->striped()
            ->columns([
                TextColumn::make('id')->label('ID')->sortable()->weight('bold'),
                TextColumn::make('name')->label('Name')->sortable()->searchable(),
                TextColumn::make('metalTypes.name')->label('Metal Types')->badge()->hidden(fn () => Metal::goldOnly()),
                TextColumn::make('email')->label('Email')->searchable(),
                TextColumn::make('landline_number')->label('Landline Number')->searchable(),
                TextColumn::make('mobile_number')->label('Mobile Number')->searchable(),
                TextColumn::make('address')->label('Address')->searchable()->wrap()->limit(80),
                TextColumn::make('emirate')->label('Emirate')->formatStateUsing(fn ($state) => Emirates::name($state))->placeholder('—'),
                TextColumn::make('closing_date')->label('Closing Date')->formatStateUsing(fn ($state) => ClosingDate::dayMonth($state))->placeholder('—'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->disabled(fn (Branch $record) => self::inUse($record))
                    ->tooltip(fn (Branch $record) => self::inUse($record) ? branchusagetext($record->id) : null)
                    ->modalDescription('Once deleted, you will not be able to recover the branch !')
                    ->successNotification(Notification::make()->success()->title('Branch deleted')),
            ]);
    }
}
