<?php

namespace App\Filament\Resources\Branches\Schemas;

use App\Filament\Support\FormGrid;
use App\Support\ClosingDate;
use App\Support\Emirates;
use App\Support\Metal;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Add / Edit Branch form (legacy modaladdbranch.php / modaleditbranch.php).
 * Only the name was required; every column is NOT NULL so blanks are saved as ''.
 * The closing date (day and month, no year: stored 'MM-DD', NULL = none) and its password field are
 * new (App\Support\ClosingDate), and so are the metal types it trades (tbl_branch_metal_type, App\Support\Metal).
 */
class BranchForm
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

                    // metal types the branch trades (new, App\Support\Metal): one or more; its documents only offer their items
                    Select::make('metalTypes')
                        ->label('Metal Types')
                        ->relationship('metalTypes', 'name', fn (Builder $query) => $query->orderByRaw('tbl_metal_type.id = '.Metal::GOLD.' desc')->orderBy('name'))
                        ->multiple()
                        ->preload()
                        ->required()
                        ->default([Metal::GOLD])
                        ->hidden(fn () => Metal::goldOnly())
                        ->helperText('The branch\x27s invoices, bills and returns only offer the items of these metals.')
                        ->columnSpan(FormGrid::WIDE),

                    Textarea::make('address')
                        ->label('Address')
                        ->rows(3)
                        ->maxLength(2000)
                        ->columnSpan(FormGrid::WIDE),

                    // FTA plan F2: the place of supply of the branch's sales (VAT return Boxes 1a–1g)
                    Select::make('emirate')
                        ->label('Emirate')
                        ->options(Emirates::LIST)
                        ->native(false)
                        ->helperText('Where the branch\'s supplies take place. Blank = the company emirate (Settings > General).'),

                    TextInput::make('closing_date')
                        ->label('Closing Date')
                        ->placeholder('dd/mm')
                        ->mask('99/99')
                        ->helperText('Optional, day and month only (e.g. 31/12) — every year, once it has passed, the branch\'s transactions dated on or before it need the closing-date password (or up to the Settings > General closing date, if that closes more).'),

                    TextInput::make('closing_password')
                        ->label('Closing-Date Password')
                        ->password()->revealable()->autocomplete('off')
                        ->helperText('Only needed to close less (an earlier closing date) or clear it.')
                        ->visible(fn (string $operation) => $operation === 'edit' && ClosingDate::instance()->passwordSet()),
                ]),
            ]);
    }

    /** The legacy handlers bound every input as a string ('' when empty); the closing date is stored MM-DD (NULL when blank). */
    public static function normalize(array $data): array
    {
        foreach (['name', 'email', 'landline_number', 'mobile_number', 'address'] as $column) {
            $data[$column] = (string) ($data[$column] ?? '');
        }
        $data['emirate'] = Emirates::normalize($data['emirate'] ?? '');
        $data['closing_date'] = ClosingDate::monthDay($data['closing_date'] ?? null);
        unset($data['closing_password']);

        return $data;
    }

    /** Closing date rules (a dd/mm day; closing less / clearing it needs the password). */
    public static function guardClosingDate(?int $branch, array $data): void
    {
        $date = $data['closing_date'] ?? null;
        $error = ClosingDate::instance()->branchDateError($branch, $date, $data['closing_password'] ?? null);
        if ($error !== null) {
            $badDay = trim((string) $date) !== '' && ClosingDate::monthDay($date) === null;
            throw ValidationException::withMessages([($badDay ? 'data.closing_date' : 'data.closing_password') => $error]);
        }
    }

    /** Edit form: the stored MM-DD closing day as dd/mm. */
    public static function fill(array $data): array
    {
        $data['closing_date'] = ClosingDate::dayMonth($data['closing_date'] ?? null) ?: null;
        $data['emirate'] = Emirates::normalize($data['emirate'] ?? '') ?: null;

        return $data;
    }
}
