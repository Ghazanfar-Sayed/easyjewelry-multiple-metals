<?php

namespace App\Filament\Resources\Roles\Tables;

use App\Filament\Resources\Roles\RoleResource;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Read-only list of tbl_role (id, name, allowedurls) with an Edit action. */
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
                TextColumn::make('name')->label('Role')->sortable()->searchable(),
                TextColumn::make('allowedurls')->label('Allowed pages')
                    ->badge()
                    ->separator(',')
                    ->formatStateUsing(fn ($state) => (string) $state === RoleResource::ALL
                        ? 'All pages'
                        : preg_replace('/\.php$/', '', trim((string) $state)))
                    ->color(fn ($state) => (string) $state === RoleResource::ALL ? 'success' : 'gray')
                    ->wrap(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
