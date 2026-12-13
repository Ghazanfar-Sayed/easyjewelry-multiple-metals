<?php

namespace App\Filament\Resources\Reminders\Schemas;

use App\Filament\Support\FormGrid;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

/**
 * Add / Edit Reminder form (legacy modaladdreminder.php): date (dd/mm/yyyy) + memo, both required.
 * creator / created_at are filled by CreateReminder and kept by EditReminder.
 */
class ReminderForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                FormGrid::make([
                    DatePicker::make('date')
                        ->label('Date')
                        ->native(false)
                        ->displayFormat('d/m/Y')
                        ->required(),

                    TextInput::make('memo')
                        ->label('Memo')
                        ->required()
                        ->maxLength(1000),
                ]),
            ]);
    }
}
