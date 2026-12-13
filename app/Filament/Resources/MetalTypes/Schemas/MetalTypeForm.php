<?php

namespace App\Filament\Resources\MetalTypes\Schemas;

use App\Filament\Support\FormGrid;
use App\Models\MetalType;
use App\Support\Legacy;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

/**
 * Add / Edit Metal Type form: a unique name and, for any metal but Gold, its rate per pure gram
 * (same rules as the classic modals; Gold is priced by the karat rates).
 */
class MetalTypeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                FormGrid::make([
                    TextInput::make('name')
                        ->label('Name')
                        ->placeholder('e.g. Silver')
                        ->required()
                        ->maxLength(100)
                        ->unique(ignoreRecord: true)
                        ->validationMessages(['unique' => 'Duplicate Metal Type'])
                        ->dehydrateStateUsing(fn (?string $state) => trim((string) $state)),
                    TextInput::make('rate')
                        ->label('Rate (AED per pure gram)')
                        ->numeric()
                        ->minValue(0)
                        ->default(0)
                        ->helperText('A Fix invoice, bill or return prices this metal\'s lines at pure weight × this rate.')
                        ->hidden(fn (?MetalType $record) => $record?->isGold() ?? false)
                        ->dehydrateStateUsing(fn ($state) => max(0, (float) $state)),
                    TextEntry::make('gold_rate')
                        ->label('Rate')
                        ->state('Gold is priced by the karat rates (navbar).')
                        ->visible(fn (?MetalType $record) => $record?->isGold() ?? false),
                ]),
            ]);
    }

    /** What both pages add to the saved row (Gold keeps rate 0: it is priced by the karat rates). */
    public static function stamp(array $data, ?MetalType $record = null): array
    {
        if ($record?->isGold()) {
            $data['rate'] = 0;
        }

        return [...$data, 'editor' => Legacy::userId(), 'edited_at' => now()];
    }
}
