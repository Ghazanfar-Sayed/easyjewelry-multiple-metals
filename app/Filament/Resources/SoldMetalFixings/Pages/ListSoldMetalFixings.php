<?php

namespace App\Filament\Resources\SoldMetalFixings\Pages;

use App\Filament\Resources\SoldMetalFixings\SoldMetalFixingResource;
use App\Filament\Support\ClosingDateFields;
use App\Filament\Support\LegacyActions;
use App\Filament\Support\LegacyOptions;
use App\Filament\Support\SalesFixingMath;
use App\Support\ClosingDate;
use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

class ListSoldMetalFixings extends ListRecords
{
    protected static string $resource = SoldMetalFixingResource::class;

    /** "Enter Fixing" = modals/modalsalesfixing.php (total = quantity x rate / 31.1035 x usd_aed_rate). */
    protected function getHeaderActions(): array
    {
        $amountAccuracy = (int) cfg('amount_accuracy');
        $rateAccuracy = (int) cfg('exchange_rate_accuracy');

        return [
            Action::make('enter')
                ->authorize(fn () => SoldMetalFixingResource::permits('create'))
                ->label('Enter Fixing')
                ->icon(Heroicon::OutlinedPlus)
                ->color('warning')
                ->modalHeading('Sales Fixing')
                ->modalSubmitActionLabel('Save')
                ->modalWidth('3xl')
                ->schema([
                    LegacyActions::datePicker('datesalesfixing', 'Date'),
                    TextInput::make('metalozratesalesfixing')->label('Rate (Ounce)')
                        ->numeric()->minValue(0)->step(1 / (10 ** $rateAccuracy))->suffix('USD')->required()
                        ->live(onBlur: true),
                    Select::make('partysalesfixing')->label('Party')
                        ->options(fn () => LegacyOptions::parties(Legacy::sessionBranch()))
                        ->placeholder('Select Party')
                        ->searchable()
                        ->required(),
                    TextInput::make('referencesalesfixing')->label('Reference')->maxLength(1000),
                    TextInput::make('quantitysalesfixing')->label('Quantity')
                        ->numeric()->minValue(0)->step(1 / (10 ** $rateAccuracy))->suffix('g')->required()
                        ->live(onBlur: true),
                    Placeholder::make('totalsalesfixing')->label('Total')
                        ->content(fn (Get $get) => number_format(SalesFixingMath::total($get('quantitysalesfixing'), $get('metalozratesalesfixing')), $amountAccuracy).' '.fetchcurrencyabb(1)),
                    ClosingDateFields::passwordField(),
                ])
                ->action(function (array $data, Action $action) use ($amountAccuracy) {
                    if (! ClosingDateFields::authorize(ClosingDate::at($data['datesalesfixing'] ?? null), $data['closing_password'] ?? null)) {
                        $action->halt();
                    }
                    // ModalsalesfixingController::store (savesalesfixing); amount recomputed server-side,
                    // branch left at the MySQL default (the legacy bindParam for branch was commented out).
                    DB::table('tbl_sold_metal_fixing')->insert([
                        'date' => todbdate($data['datesalesfixing'] ?? null, '1970-01-01'),
                        'party' => (int) $data['partysalesfixing'],
                        'reference' => (string) ($data['referencesalesfixing'] ?? ''),
                        'rate' => (float) ($data['metalozratesalesfixing'] ?? 0),
                        'quantity' => (float) ($data['quantitysalesfixing'] ?? 0),
                        // the legacy total input was AutoNumeric-rounded to amount_accuracy
                        'amount' => round(SalesFixingMath::total($data['quantitysalesfixing'] ?? 0, $data['metalozratesalesfixing'] ?? 0), $amountAccuracy),
                        'creator' => Legacy::userId(),
                    ]);
                    Notification::make()->success()->title('Sales fixing saved')->send();
                }),
        ];
    }
}
