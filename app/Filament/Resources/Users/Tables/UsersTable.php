<?php

namespace App\Filament\Resources\Users\Tables;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Support\Legacy;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * "View Users" list (legacy viewusers.php): users of the session branch,
 * deleted ones included (red "Deleted" status, buttons disabled), with
 * generate-password / edit / delete.
 */
class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('userid')
            ->striped()
            // Legacy: select * from tbl_user where branch = <sessionbranch> (deleted rows were listed too).
            ->modifyQueryUsing(fn (Builder $query) => branch_scope($query, 'branch', Legacy::sessionBranch()))
            ->columns([
                TextColumn::make('userid')->label('ID')->sortable()->weight('bold'),
                TextColumn::make('username')->label('Name')->sortable()->searchable(),
                TextColumn::make('useremail')->label('Email')->sortable()->searchable(),
                TextColumn::make('role')->label('Role')->weight('bold')
                    ->formatStateUsing(fn ($state) => (string) fetchrolename($state)),
                TextColumn::make('branch')->label('Branch')->weight('bold')
                    // Legacy: fetchbranchname() == '' -> "All"
                    ->formatStateUsing(fn ($state) => (string) (fetchbranchname($state) ?: 'All')),
                TextColumn::make('deleted')->label('Status')->badge()
                    ->formatStateUsing(fn ($state) => (int) $state === 1 ? 'Deleted' : 'Active')
                    ->color(fn ($state) => (int) $state === 1 ? 'danger' : 'success'),
                // Port-era: authenticator app or e-mailed code switched on (App\Support\TwoFactor).
                IconColumn::make('two_factor')->label('2FA')->boolean()
                    ->state(fn (User $record): bool => $record->hasTwoFactorEnabled())
                    ->tooltip(fn (User $record): string => $record->hasTwoFactorEnabled() ? 'Two-factor on' : 'Two-factor off'),
                TextColumn::make('last_activity')->label('Last Activity')
                    ->formatStateUsing(fn ($state) => filled($state) && ! str_starts_with((string) $state, '0000') ? (string) $state : '-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('ipv4')->label('IP')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('role')->label('Role')
                    ->options(fn () => DB::table('tbl_role')->orderBy('id')->pluck('name', 'id')->all()),
                SelectFilter::make('deleted')->label('Status')
                    ->options([0 => 'Active', 1 => 'Deleted']),
            ])
            ->recordActions([
                UserResource::generatePasswordAction(),
                EditAction::make()
                    ->disabled(fn (User $record): bool => UserResource::isDeleted($record))
                    ->tooltip(fn (User $record): ?string => UserResource::isDeleted($record) ? 'User is deleted' : null),
                UserResource::resetTwoFactorAction(),
                UserResource::softDeleteAction(),
            ]);
    }
}
