<?php

namespace App\Filament\Resources\MetalTypes\Tables;

use App\Filament\Resources\Items\ItemResource;
use App\Models\MetalType;
use App\Support\Metal;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Metal types list: name, rate, number of items (opens View Items filtered on the type) and of
 * branches, edit, delete (disabled for Gold and while the type is in use, MetalType::inUse()).
 */
class MetalTypesTable
{
    public static function inUse(MetalType $metal): bool
    {
        return MetalType::inUse($metal->getKey());
    }

    public static function inUseReason(MetalType $metal): ?string
    {
        if ($metal->isGold()) {
            return 'Gold is always kept';
        }

        return self::inUse($metal) ? 'Metal type is in use and cannot be deleted' : null;
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->orderByRaw('id = '.Metal::GOLD.' desc'))
            ->defaultSort('name')
            ->striped()
            ->columns([
                TextColumn::make('id')->label('ID')->sortable()->weight('bold'),
                TextColumn::make('name')->label('Name')->sortable()->searchable(),
                TextColumn::make('rate')->label('Rate (AED / pure g)')
                    ->state(fn (MetalType $record) => $record->isGold() ? 'Karat rates' : number_format((float) $record->rate, 2)),
                TextColumn::make('items_count')->label('Items')->counts('items')->sortable()
                    ->url(fn (MetalType $record) => ItemResource::getUrl('index', ['filters' => ['metal_type_id' => ['value' => $record->id]]])),
                TextColumn::make('branches_count')->label('Branches')->counts('branches')->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->disabled(fn (MetalType $record) => self::inUse($record))
                    ->tooltip(fn (MetalType $record) => self::inUseReason($record))
                    ->modalDescription('Once deleted, you will not be able to recover the metal type !')
                    ->successNotification(Notification::make()->success()->title('Metal type deleted')),
            ]);
    }
}
