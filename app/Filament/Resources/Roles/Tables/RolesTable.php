<?php

namespace App\Filament\Resources\Roles\Tables;

use App\Filament\Resources\Roles\RoleResource;
use App\Models\Role;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Roles with their active users and a summary of what they may do. */
class RolesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->striped()
            ->paginated(false)
            ->columns([
                TextColumn::make('id')->label('ID')->sortable()->weight('bold'),
                TextColumn::make('name')->label('Role')->sortable()->searchable()->weight('bold'),
                TextColumn::make('users_count')->label('Users')
                    ->counts(['users' => fn (Builder $query) => $query->where('deleted', 0)])
                    ->sortable(),
                TextColumn::make('summary')->label('Permissions')
                    ->badge()
                    ->state(fn (Role $record) => $record->summary())
                    ->color(fn (Role $record) => $record->isAdmin() ? 'success' : 'gray')
                    ->wrap(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->disabled(fn (Role $record) => RoleResource::deleteBlockedReason($record) !== null)
                    ->tooltip(fn (Role $record) => RoleResource::deleteBlockedReason($record)),
            ]);
    }
}
