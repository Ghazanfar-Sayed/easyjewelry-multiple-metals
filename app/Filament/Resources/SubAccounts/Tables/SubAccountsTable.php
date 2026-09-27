<?php

namespace App\Filament\Resources\SubAccounts\Tables;

use App\Filament\Resources\SubAccounts\SubAccountResource;
use App\Models\SubAccount;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

/**
 * Sub accounts (tbl_subaccount). The legacy app only had an "add" modal;
 * delete is refused while an account uses the sub account as its parent
 * category, so tbl_account.parentcategory never dangles.
 */
class SubAccountsTable
{
    public static function accountCount(SubAccount $subAccount): int
    {
        static $cache = [];

        return $cache[$subAccount->id] ??= DB::table('tbl_account')
            ->where('parentcategory', $subAccount->id)
            ->where('type', $subAccount->type)
            ->count();
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->striped()
            ->columns([
                TextColumn::make('id')->label('ID')->sortable()->weight('bold'),
                TextColumn::make('type')->label('Type')->badge()->sortable()
                    ->formatStateUsing(fn ($state) => accounttypename($state)),
                TextColumn::make('name')->label('Name')->sortable()->searchable(),
                TextColumn::make('accounts')->label('Accounts')
                    ->state(fn (SubAccount $record) => self::accountCount($record)),
            ])
            ->filters([
                SelectFilter::make('type')->options(SubAccountResource::typeOptions()),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->disabled(fn (SubAccount $record) => self::accountCount($record) > 0)
                    ->tooltip(fn (SubAccount $record) => self::accountCount($record) > 0 ? 'Sub account is in use and cannot be deleted' : null)
                    ->successNotification(Notification::make()->success()->title('Sub account deleted')),
            ]);
    }
}
