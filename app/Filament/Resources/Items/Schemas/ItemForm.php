<?php

namespace App\Filament\Resources\Items\Schemas;

use App\Filament\Support\FormGrid;
use App\Models\ItemCategory;
use App\Models\VatCode;
use App\Support\Metal;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

/**
 * Add / Edit Item form (legacy modaladditem.php / modaledititem.php).
 * Picking a karat presets both purities and the taxable flag, as the old
 * modal's JavaScript did. The metal type (added after the port) is required; only a Gold item
 * picks a karat, any other metal takes an optional fineness label and a typed purity.
 * modal's JavaScript did, and the VAT code that goes with that flag (SR / ZR).
 * A VAT code decides the taxable flag (App\Models\VatCode; the model enforces it on save).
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
            ->components([
                FormGrid::make([
                    // App\Support\Metal: required; only a Gold item takes a karat (and its karat rate)
                    Select::make('metal_type_id')
                        ->label('Metal Type')
                        ->options(fn () => Metal::options())
                        ->default(Metal::GOLD)
                        ->hidden(fn () => Metal::goldOnly())
                        ->dehydratedWhenHidden()
                        ->required()
                        ->live()
                        ->formatStateUsing(fn ($state) => $state === null ? Metal::GOLD : Metal::normalise($state))
                        ->afterStateUpdated(fn (Set $set) => $set('karat', null))
                        ->columnSpan(FormGrid::WIDE),

                    Select::make('karat')
                        ->label('Karat')
                        ->options(array_combine(array_keys(self::KARAT_PRESETS), array_keys(self::KARAT_PRESETS)))
                        ->visible(fn (Get $get) => Metal::isGold($get('metal_type_id')))
                        ->required()
                        ->live()
                        ->afterStateUpdated(function (?string $state, Set $set) {
                            if (isset(self::KARAT_PRESETS[$state])) {
                                [$purity, $taxable] = self::KARAT_PRESETS[$state];
                                $set('standard_purity', $purity);
                                $set('actual_purity', $purity);
                                $set('taxable', $taxable);
                                $set('vat_code_id', VatCode::presetFor($taxable));
                            }
                        }),

                    // any other metal: an optional fineness label (e.g. 925); its purity is typed
                    TextInput::make('karat')
                        ->label('Fineness')
                        ->placeholder('e.g. 925 (optional)')
                        ->maxLength(20)
                        ->hidden(fn (Get $get) => Metal::isGold($get('metal_type_id')))
                        ->dehydrateStateUsing(fn (?string $state) => trim((string) $state)),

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
                        ->columnSpan(FormGrid::WIDE),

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

                    // added after the port; optional, 0 (a backup restore) reads and saves as none
                    Select::make('vat_code_id')
                        ->label('VAT Code')
                        ->placeholder('No VAT Code')
                        ->options(fn () => VatCode::options())
                        ->live()
                        ->afterStateUpdated(function ($state, Set $set) {
                            $taxable = VatCode::taxableFor($state);
                            if ($taxable !== null) {
                                $set('taxable', $taxable);
                            }
                        })
                        ->formatStateUsing(fn ($state) => (int) $state > 0 ? (int) $state : null)
                        ->dehydrateStateUsing(fn ($state) => (int) $state > 0 ? (int) $state : null),

                    Select::make('taxable')
                        ->label('Taxable')
                        ->options([1 => 'Taxable', 2 => 'Non-Taxable'])
                        ->required()
                        // set by the VAT code when there is one
                        ->disabled(fn (Get $get): bool => VatCode::taxableFor($get('vat_code_id')) !== null)
                        ->dehydrated()
                        ->helperText(fn (Get $get): ?string => VatCode::taxableFor($get('vat_code_id')) !== null ? 'Set by the VAT code.' : null),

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
                ]),
            ]);
    }
}
