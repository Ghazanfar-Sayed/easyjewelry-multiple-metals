<?php

namespace App\Filament\Resources\Positions\Pages;

use App\Filament\Resources\Positions\PositionResource;
use App\Filament\Support\ClosingDateFields;
use App\Filament\Support\LegacyActions;
use App\Filament\Support\LegacyOptions;
use App\Filament\Support\PositionMath;
use App\Http\Controllers\Modals\ModalopenpositionController;
use App\Support\ClosingDate;
use App\Support\Legacy;
use App\Support\Metal;
use Filament\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

class ListPositions extends ListRecords
{
    protected static string $resource = PositionResource::class;

    /** "Open Position" = modals/modalopenposition.php (total = quantity x rate x 3.674); Gold only, like the Classic form. */
    protected function getHeaderActions(): array
    {
        $amountAccuracy = (int) cfg('amount_accuracy');
        $rateAccuracy = (int) cfg('exchange_rate_accuracy');

        return [
            Action::make('open')
                ->authorize(fn () => PositionResource::permits('create'))
                ->label('Open Position')
                ->icon(Heroicon::OutlinedPlus)
                ->color('warning')
                ->modalHeading('Open Position')
                ->modalSubmitActionLabel('Save')
                ->modalWidth('3xl')
                ->schema([
                    LegacyActions::datePicker('dateopenposition', 'Date'),
                    Select::make('typeopenposition')->label('Type')
                        ->options([1 => 'Buy (Long)', 2 => 'Sell (Short)'])
                        ->default(1)
                        ->required(),
                    // trading positions are Gold only: no metal to pick (stored as Metal::GOLD)
                    TextInput::make('metalozrateopenposition')->label('Rate (Ounce)')
                        ->numeric()->minValue(0)->step(1 / (10 ** $rateAccuracy))->suffix('USD')->required()
                        ->live(onBlur: true),
                    Select::make('partyopenposition')->label('Party')
                        ->options(fn () => LegacyOptions::parties(Legacy::sessionBranch()))
                        ->placeholder('Select Party')
                        ->searchable()
                        ->required(),
                    TextInput::make('referenceopenposition')->label('Reference')->maxLength(200),
                    TextInput::make('quantityopenposition')->label('Quantity')
                        ->numeric()->minValue(0)->step(1 / (10 ** $rateAccuracy))->suffix('Ounce(s)')->required()
                        ->live(onBlur: true),
                    Placeholder::make('totalopenposition')->label('Total')
                        ->content(fn (Get $get) => number_format(PositionMath::openTotal($get('quantityopenposition'), $get('metalozrateopenposition')), $amountAccuracy).' '.fetchcurrencyabb(1)),
                    ClosingDateFields::passwordField(),
                ])
                ->action(function (array $data, Action $action) use ($amountAccuracy) {
                    if (! ModalopenpositionController::goldOnly($data['metalopenposition'] ?? null)) {
                        Notification::make()->danger()->title(ModalopenpositionController::GOLD_ONLY)->send();
                        $action->halt();
                    }
                    if (! ClosingDateFields::authorize(ClosingDate::at($data['dateopenposition'] ?? null), $data['closing_password'] ?? null)) {
                        $action->halt();
                    }
                    // ModalopenpositionController::store (saveopenposition); total recomputed server-side
                    DB::table('tbl_position')->insert([
                        'date' => todbdate($data['dateopenposition'] ?? null, '1970-01-01'),
                        'type' => (int) $data['typeopenposition'],
                        'party' => (int) $data['partyopenposition'],
                        'reference' => (string) ($data['referenceopenposition'] ?? ''),
                        'metalozrate' => (float) ($data['metalozrateopenposition'] ?? 0),
                        'quantity' => (float) ($data['quantityopenposition'] ?? 0),
                        // the legacy total input was AutoNumeric-rounded to amount_accuracy
                        'total' => round(PositionMath::openTotal($data['quantityopenposition'] ?? 0, $data['metalozrateopenposition'] ?? 0), $amountAccuracy),
                        'metal_type_id' => Metal::GOLD,
                    ]);
                    Notification::make()->success()->title('Position opened')->send();
                }),
            Action::make('closed')
                ->label('Closed Positions')
                ->icon(Heroicon::OutlinedArchiveBox)
                ->color('gray')
                ->url(PositionResource::getUrl('closed')),
        ];
    }
}
