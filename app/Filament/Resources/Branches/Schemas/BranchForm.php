<?php

namespace App\Filament\Resources\Branches\Schemas;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

/**
 * Add / Edit Branch form (legacy modaladdbranch.php / modaleditbranch.php).
 * Only the name was required; every column is NOT NULL so blanks are saved as ''.
 */
class BranchForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')
                    ->label('Name')
                    ->required()
                    ->maxLength(100)
                    ->unique(ignoreRecord: true)
                    ->validationMessages(['unique' => 'Duplicate Branch']),

                TextInput::make('email')
                    ->label('Email')
                    ->maxLength(100),

                TextInput::make('landline_number')
                    ->label('Landline Number')
                    ->maxLength(100),

                TextInput::make('mobile_number')
                    ->label('Mobile Number')
                    ->maxLength(100),

                Textarea::make('address')
                    ->label('Address')
                    ->rows(3)
                    ->maxLength(2000)
                    ->columnSpanFull(),
            ]);
    }

    /** The legacy handlers bound every input as a string ('' when empty). */
    public static function normalize(array $data): array
    {
        foreach (['name', 'email', 'landline_number', 'mobile_number', 'address'] as $column) {
            $data[$column] = (string) ($data[$column] ?? '');
        }

        return $data;
    }
}
