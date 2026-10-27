<?php

namespace App\Filament\Resources\Parties\Actions;

use App\Filament\Resources\Parties\PartyResource;
use App\Models\Party;
use App\Support\Legacy;
use App\Support\Metal;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * "Edit Party Opening" (legacy modals/modaleditpartyopening.php): sets the
 * metal / currency opening balances with their credit (0) / debit (1) flags
 * and stamps opening_edit_date + opening_editor.
 */
class PartyOpeningAction
{
    public static function make(string $name = 'opening'): Action
    {
        $amountAccuracy = (int) cfg('amount_accuracy', 2);
        $weightAccuracy = (int) cfg('weight_accuracy', 3);

        return Action::make($name)
            ->label('Opening balances')
            ->icon(Heroicon::OutlinedScale)
            ->color('gray')
            ->modalHeading('Edit Party Opening')
            ->modalSubmitActionLabel('Save')
            ->modalWidth('2xl')
            ->fillForm(fn (Party $record): array => [
                'party_name' => $record->party_name,
                'currency_opening_balance' => (float) $record->currency_opening_balance,
                'currency' => $record->currency,
                'currency_opening_creditdebit' => (int) $record->currency_opening_creditdebit,
                'metal_opening_balance' => (float) $record->metal_opening_balance,
                'metal_opening_creditdebit' => (int) $record->metal_opening_creditdebit,
                'metal_opening_metal_type_id' => Metal::normalise($record->metal_opening_metal_type_id),
            ])
            ->schema([
                TextInput::make('party_name')
                    ->label('Party Name')
                    ->disabled()
                    ->dehydrated(false)
                    ->columnSpanFull(),

                TextInput::make('currency_opening_balance')
                    ->label('Currency Opening Balance')
                    ->numeric()
                    ->minValue(0)
                    ->step(1 / (10 ** $amountAccuracy))
                    ->required()
                    ->suffix(fn (Party $record) => (string) fetchcurrencyabb($record->currency)),

                Select::make('currency')
                    ->label('Currency')
                    ->options(fn () => PartyResource::currencyOptions())
                    // Read-only select in the legacy modal; its value was still saved.
                    ->disabled()
                    ->dehydrated()
                    ->required(),

                Select::make('currency_opening_creditdebit')
                    ->label('Type')
                    ->options([0 => 'Credit', 1 => 'Debit'])
                    ->required(),

                TextInput::make('metal_opening_balance')
                    ->label('Metal Opening Balance')
                    ->numeric()
                    ->minValue(0)
                    ->step(1 / (10 ** $weightAccuracy))
                    ->required()
                    ->suffix('g'),

                Select::make('metal_opening_creditdebit')
                    ->label('Type')
                    ->options([0 => 'Credit', 1 => 'Debit'])
                    ->required(),

                // Gold or Silver: which sheet of the Trial Balance the metal opening is on
                Select::make('metal_opening_metal_type_id')
                    ->label('Metal')
                    ->options(fn () => Metal::options())
                    ->selectablePlaceholder(false)
                    ->required(),
            ])
            ->action(function (array $data, Party $record): void {
                $before = capturePartyOpeningState($record->getKey());

                $record->forceFill([
                    'opening_edit_date' => date('Y-m-d'),
                    'opening_editor' => Legacy::userId(),
                    'metal_opening_balance' => (float) $data['metal_opening_balance'],
                    'currency_opening_balance' => (float) $data['currency_opening_balance'],
                    'currency' => (int) ($data['currency'] ?? $record->currency),
                    'currency_opening_creditdebit' => (int) $data['currency_opening_creditdebit'],
                    'metal_opening_creditdebit' => (int) $data['metal_opening_creditdebit'],
                    'metal_opening_metal_type_id' => Metal::normalise($data['metal_opening_metal_type_id'] ?? null),
                ])->save();
                recordPartyOpeningAudit($record->getKey(), 'Edited', Legacy::userId(), $before);

                Notification::make()->success()->title('Opening balances saved')->send();
            });
    }
}
