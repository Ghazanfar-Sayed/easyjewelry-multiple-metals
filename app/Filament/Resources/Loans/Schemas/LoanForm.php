<?php

namespace App\Filament\Resources\Loans\Schemas;

use App\Filament\Support\LegacyActions;
use App\Filament\Support\LegacyOptions;
use App\Filament\Support\LoanMath;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;

/**
 * Enter / Edit Loan form (legacy enterloan.php / editloan.php).
 *
 * Legacy JavaScript reproduced:
 *  - picking the collateral item (non-barcodeable items only) presets the purity
 *    from tbl_item.actual_purity and clears quantity / weights;
 *  - pure weight = gross weight x purity (read-only);
 *  - the interest figure shown on the lists (amount x mir% x duration) is
 *    previewed under the payment block.
 */
class LoanForm
{
    public static function configure(Schema $schema): Schema
    {
        $weightAccuracy = (int) cfg('weight_accuracy', 3);
        $amountAccuracy = (int) cfg('amount_accuracy', 2);

        $recomputePureWeight = function (Get $get, Set $set) use ($weightAccuracy) {
            $set('pweight', round(LoanMath::pureWeight($get('gweight'), $get('purity')), $weightAccuracy));
        };

        return $schema
            ->columns(1)
            ->components([
                Section::make('Loan')
                    ->columns(4)
                    ->schema([
                        Placeholder::make('loannumber')
                            ->label('Loan #')
                            ->content(fn (?\App\Models\Loan $record) => $record?->id ?? self::nextId()),

                        TextInput::make('loanrefnumber')
                            ->label('Loan Ref')
                            ->maxLength(200),

                        LegacyActions::datePicker('date', 'Date'),

                        Select::make('party')
                            ->label('Party')
                            ->options(fn () => LegacyOptions::parties(null, 1))
                            ->placeholder('Select Party')
                            ->searchable()
                            ->required(),

                        TextInput::make('memo')
                            ->label('Memo')
                            ->maxLength(2000)
                            ->columnSpanFull(),
                    ]),

                Section::make('Collateral')
                    ->columns(5)
                    ->schema([
                        Select::make('item_id')
                            ->label('Item')
                            ->options(fn () => DB::table('tbl_item')->where('barcodeable', 2)->orderBy('id')->pluck('item_code', 'id')->all())
                            ->placeholder('Select Item')
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function ($state, Set $set) {
                                $item = DB::table('tbl_item')->where('id', (int) $state)->first();
                                $set('purity', $item?->actual_purity);
                                $set('quantity', null);
                                $set('gweight', null);
                                $set('pweight', null);
                            }),

                        TextInput::make('purity')
                            ->label('Purity')
                            ->numeric()
                            ->minValue(0)
                            ->step(1 / (10 ** $weightAccuracy))
                            ->required()
                            ->live(onBlur: true)
                            ->afterStateUpdated($recomputePureWeight),

                        TextInput::make('quantity')
                            ->label('Quantity')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->suffix('Pc(s)')
                            ->required(),

                        TextInput::make('gweight')
                            ->label('Gross Weight')
                            ->numeric()
                            ->minValue(0)
                            ->step(1 / (10 ** $weightAccuracy))
                            ->suffix('g')
                            ->required()
                            ->live(onBlur: true)
                            ->afterStateUpdated($recomputePureWeight),

                        TextInput::make('pweight')
                            ->label('Pure Weight')
                            ->numeric()
                            ->suffix('g')
                            ->readOnly()
                            ->dehydrated(),
                    ]),

                Section::make('Payment')
                    ->columns(3)
                    ->schema([
                        LegacyActions::methodSelect('method', 'Method'),

                        Select::make('bank')
                            ->label('Bank')
                            ->options(fn () => [0 => 'Opening'] + LegacyOptions::bankAccounts(1))
                            ->placeholder('Select Bank')
                            ->searchable()
                            ->required(),

                        TextInput::make('amount')
                            ->label('Amount')
                            ->numeric()
                            ->minValue(0)
                            ->step(1 / (10 ** $amountAccuracy))
                            ->suffix((string) fetchcurrencyabb(1))
                            ->default(0)
                            ->live(onBlur: true),

                        TextInput::make('duration')
                            ->label('Duration')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->suffix('Month(s)')
                            ->default(0)
                            ->live(onBlur: true),

                        TextInput::make('mir')
                            ->label('Monthly Interest Rate')
                            ->numeric()
                            ->minValue(0)
                            ->step(1 / (10 ** $amountAccuracy))
                            ->suffix('%')
                            ->default(0)
                            ->live(onBlur: true),

                        Placeholder::make('interest')
                            ->label('Interest (amount x MIR x duration)')
                            ->content(fn (Get $get) => number_format(LoanMath::interest($get('amount'), $get('mir'), $get('duration')), $amountAccuracy).' '.fetchcurrencyabb(1)),
                    ]),
            ]);
    }

    /** Legacy: SHOW TABLE STATUS LIKE 'tbl_loan' -> Auto_increment. */
    public static function nextId(): string
    {
        $row = DB::select("SHOW TABLE STATUS LIKE 'tbl_loan'")[0] ?? null;

        return (string) ($row->Auto_increment ?? '');
    }

    /** Server-side copy of the legacy save mapping (EnterloanController / EditloanController::store). */
    public static function normalize(array $data): array
    {
        $weightAccuracy = (int) cfg('weight_accuracy', 3);

        return [
            'loanrefnumber' => (string) ($data['loanrefnumber'] ?? ''),
            'date' => todbdate($data['date'] ?? null, date('Y-m-d')),
            'party' => (int) ($data['party'] ?? 0),
            'memo' => (string) ($data['memo'] ?? ''),
            'item_id' => (int) ($data['item_id'] ?? 0),
            'purity' => (float) ($data['purity'] ?? 0),
            'quantity' => (float) ($data['quantity'] ?? 0),
            'gweight' => (float) ($data['gweight'] ?? 0),
            // Recomputed on the server so the stored figure never depends on the browser.
            'pweight' => round(LoanMath::pureWeight($data['gweight'] ?? 0, $data['purity'] ?? 0), $weightAccuracy),
            'amount' => (float) ($data['amount'] ?? 0),
            'method' => (int) ($data['method'] ?? 0),
            'bank' => (int) ($data['bank'] ?? 0),
            'duration' => (int) ($data['duration'] ?? 0),
            'mir' => (float) ($data['mir'] ?? 0),
        ];
    }
}
