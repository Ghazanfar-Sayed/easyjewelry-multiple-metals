<?php

namespace App\Filament\Resources\Salesmen\Tables;

use App\Filament\Resources\Salesmen\SalesmanResource;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * "View Salesmen" list (classic viewsalesmen): salesmen of the session branch, inactive ones
 * included, with the number of invoices, edit, and delete / make inactive.
 */
class SalesmenTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->striped()
            ->modifyQueryUsing(fn (Builder $query) => $query->addSelect([
                'invoices_count' => fn ($sub) => $sub->from('tbl_invoice')->selectRaw('count(*)')->whereColumn('tbl_invoice.salesman', 'tbl_salesman.id'),
            ]))
            ->columns([
                TextColumn::make('id')->label('ID')->sortable()->weight('bold'),
                TextColumn::make('name')->label('Name')->sortable()->searchable(),
                TextColumn::make('email')->label('Email')->sortable()->searchable()->placeholder('-'),
                TextColumn::make('branch')->label('Branch')->weight('bold')
                    // like the users list: fetchbranchname() == '' -> "All"
                    ->formatStateUsing(fn ($state) => (string) (fetchbranchname($state) ?: 'All')),
                TextColumn::make('active')->label('Status')->badge()
                    ->formatStateUsing(fn ($state) => $state ? 'Active' : 'Inactive')
                    ->color(fn ($state) => $state ? 'success' : 'danger'),
                TextColumn::make('invoices_count')->label('Invoices')->sortable(),
            ])
            ->filters([
                SelectFilter::make('active')->label('Status')
                    ->options([1 => 'Active', 0 => 'Inactive']),
            ])
            ->recordActions([
                EditAction::make(),
                SalesmanResource::deleteOrDeactivateAction(),
            ]);
    }
}
