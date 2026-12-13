<?php

namespace App\Filament\Resources\Salesmen\Schemas;

use App\Filament\Resources\Users\Schemas\UserForm;
use App\Filament\Support\FormGrid;
use App\Support\Legacy;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

/** Add / Edit Salesman form (classic modaladdsalesman / modaleditsalesman): the user form without role / password. */
class SalesmanForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                FormGrid::make([
                    TextInput::make('name')
                        ->label('Name')
                        ->required()
                        ->maxLength(100)
                        ->unique(ignoreRecord: true)
                        ->validationMessages(['unique' => 'Duplicate Salesman Name'])
                        ->dehydrateStateUsing(fn (?string $state): string => trim((string) $state)),

                    TextInput::make('email')
                        ->label('Email')
                        ->email()
                        ->placeholder('Optional')
                        ->maxLength(100)
                        ->unique(ignoreRecord: true)
                        ->validationMessages(['unique' => 'Duplicate Salesman Email'])
                        ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? strtolower(trim($state)) : null),

                    // every branch + "All" (0) when the session sees all branches, otherwise only its own
                    Select::make('branch')
                        ->label('Branch')
                        ->options(fn () => UserForm::branchOptions())
                        ->default(fn () => Legacy::branch() === 0 ? null : Legacy::branch())
                        ->required(),

                    Toggle::make('active')
                        ->label('Active')
                        ->helperText('Only active salesmen are offered on new invoices.')
                        ->default(true)
                        ->inline(false),
                ]),
            ]);
    }
}
