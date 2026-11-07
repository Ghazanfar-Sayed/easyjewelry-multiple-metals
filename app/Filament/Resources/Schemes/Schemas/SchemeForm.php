<?php

namespace App\Filament\Resources\Schemes\Schemas;

use App\Filament\Support\LegacyActions;
use App\Filament\Support\LegacyOptions;
use App\Support\Legacy;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;

/**
 * Create Scheme form (legacy createscheme.php?branch=). Users who can see every
 * branch come from the "Choose Branch" modal with ?branch= (a branch user only
 * gets their own branch, like validatepermission()).
 */
class SchemeForm
{
    public static function configure(Schema $schema): Schema
    {
        $amountAccuracy = (int) cfg('amount_accuracy', 2);
        $branch = Legacy::branch();

        return $schema
            ->columns(1)
            ->components([
                Section::make('Scheme')
                    ->columns(4)
                    ->schema([
                        Placeholder::make('schemenumber')
                            ->label('Scheme #')
                            ->content(fn () => self::nextId()),

                        Select::make('createschemecbranch')
                            ->label('Branch')
                            ->options(fn () => LegacyOptions::userBranches())
                            ->default($branch !== 0 ? $branch : (((int) request()->query('branch')) ?: null))
                            ->disabled($branch !== 0)
                            ->dehydrated()
                            ->required(),

                        LegacyActions::datePicker('date', 'Date'),

                        LegacyActions::datePicker('startdate', 'Start Date'),

                        TextInput::make('name')
                            ->label('Name')
                            ->maxLength(1000)
                            ->columnSpan(2),

                        TextInput::make('maxparticipants')
                            ->label('Max Participants')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->suffix('People')
                            ->required(),

                        TextInput::make('period')
                            ->label('Period')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->suffix('Month(s)')
                            ->required(),

                        TextInput::make('amount')
                            ->label('Amount')
                            ->numeric()
                            ->minValue(0)
                            ->step(1 / (10 ** $amountAccuracy))
                            ->suffix((string) fetchcurrencyabb(1))
                            ->required(),
                    ]),
            ]);
    }

    /** Legacy: SHOW TABLE STATUS LIKE 'tbl_scheme' -> Auto_increment. */
    public static function nextId(): string
    {
        $row = DB::select("SHOW TABLE STATUS LIKE 'tbl_scheme'")[0] ?? null;

        return (string) ($row->Auto_increment ?? '');
    }
}
