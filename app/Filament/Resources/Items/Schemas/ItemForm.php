<?php

namespace App\Filament\Resources\Items\Schemas;

use App\Models\Item;
use App\Models\ItemCategory;
use App\Support\GoldLedger\ItemMetal;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

/**
 * Add / Edit Item form (legacy modaladditem.php / modaledititem.php).
 * Picking a karat presets both purities and the taxable flag, as the old
 * modal's JavaScript did.
 */
class ItemForm
{
    /** karat => [purity, taxable] */
    public const KARAT_PRESETS = [
        '14' => [0.583, 1],
        '18' => [0.75, 1],
        '21' => [0.875, 1],
        '22' => [0.916, 1],
        '24-995' => [0.995, 2],
        '24-999' => [0.999, 2],
        '24-9999' => [0.9999, 2],
    ];

    public static function configure(Schema $schema): Schema
    {
        $weightAccuracy = (int) cfg('weight_accuracy', 3);

        return $schema
            ->columns(2)
            ->components([
                Select::make('karat')
                    ->label('Karat')
                    ->options(array_combine(array_keys(self::KARAT_PRESETS), array_keys(self::KARAT_PRESETS)))
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (?string $state, Set $set) {
                        if (isset(self::KARAT_PRESETS[$state])) {
                            [$purity, $taxable] = self::KARAT_PRESETS[$state];
                            $set('standard_purity', $purity);
                            $set('actual_purity', $purity);
                            $set('taxable', $taxable);
                        }
                    }),

                TextInput::make('item_code')
                    ->label('Item Code')
                    ->required()
                    ->maxLength(50)
                    ->unique(ignoreRecord: true)
                    ->validationMessages(['unique' => 'Duplicate Item']),

                Textarea::make('description')
                    ->label('Description')
                    ->required()
                    ->rows(3)
                    ->maxLength(1000)
                    ->columnSpanFull(),

                TextInput::make('standard_purity')
                    ->label('Standard Purity')
                    ->numeric()
                    ->minValue(0)
                    ->step(1 / (10 ** $weightAccuracy))
                    ->required(),

                TextInput::make('actual_purity')
                    ->label('Actual Purity')
                    ->numeric()
                    ->minValue(0)
                    ->step(1 / (10 ** $weightAccuracy))
                    ->required(),

                Select::make('taxable')
                    ->label('Taxable')
                    ->options([1 => 'Taxable', 2 => 'Non-Taxable'])
                    ->required(),

                Select::make('barcodeable')
                    ->label('Barcodeable')
                    ->options([1 => 'Barcodeable', 2 => 'Non-Barcodeable'])
                    ->required()
                    // The legacy edit modal showed this read-only: stock rows depend on it.
                    ->disabled(fn (string $operation): bool => $operation === 'edit')
                    ->dehydrated(),

                // Optional; 0 (a backup restore turns NULL into 0) reads and saves as none.
                Select::make('category_id')
                    ->label('Category')
                    ->placeholder('No Category')
                    ->options(fn () => ItemCategory::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->formatStateUsing(fn ($state) => (int) $state > 0 ? (int) $state : null)
                    ->dehydrateStateUsing(fn ($state) => (int) $state > 0 ? (int) $state : null),

                // Gold ledger: tbl_item.metal, the priced pool the item's metal belongs to. Left
                // blank on create it takes the default ItemMetal::derive() reads from the karat /
                // description (Item::booted()); once the ledger is live an item with ledger history
                // keeps its metal (Item::metalLocked()).
                Select::make('metal')
                    ->label('Metal')
                    ->options(ItemMetal::OPTIONS)
                    ->placeholder('Auto (from karat / description)')
                    ->required(fn (string $operation): bool => $operation === 'edit')
                    ->formatStateUsing(fn ($state) => $state === null || $state === '' ? null : (int) $state)
                    ->rule(fn (?Item $record) => function (string $attribute, $value, Closure $fail) use ($record) {
                        if ($record !== null && (int) $value !== (int) $record->metal && Item::metalLocked((int) $record->getKey())) {
                            $fail(Item::METAL_LOCKED_MESSAGE);
                        }
                    }),
            ]);
    }
}
