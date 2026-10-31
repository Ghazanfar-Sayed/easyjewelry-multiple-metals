<?php

namespace App\Filament\Resources\Accounts\Actions;

use App\Filament\Resources\Accounts\AccountResource;
use App\Models\Account;
use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * "Edit Account Opening" (legacy modals/modaleditaccountopening.php): sets
 * currency_opening_balance (+ currency) and stamps opening_edit_date and
 * opening_editor with the current user.
 */
class AccountOpeningAction
{
    public static function make(string $name = 'opening'): Action
    {
        $amountAccuracy = (int) cfg('amount_accuracy', 2);

        return Action::make($name)
            ->label('Opening balance')
            ->icon(Heroicon::OutlinedScale)
            ->color('gray')
            ->modalHeading('Edit Account Opening')
            ->modalSubmitActionLabel('Save')
            ->modalWidth('lg')
            // a Shareholders account is a total: the openings are on its partner parties
            ->hidden(fn (Account $record): bool => $record->isShareholders())
            ->fillForm(fn (Account $record): array => [
                'name' => $record->name,
                'currency_opening_balance' => (float) $record->currency_opening_balance,
                'currency' => $record->currency,
            ])
            ->schema([
                TextInput::make('name')
                    ->label('Account Name')
                    ->disabled()
                    ->dehydrated(false),

                TextInput::make('currency_opening_balance')
                    ->label('Currency Opening Balance')
                    // signed, as fetchaccountbals() reads it: negative is a credit opening
                    ->numeric()
                    ->step(1 / (10 ** $amountAccuracy))
                    ->required()
                    ->suffix(fn (Account $record) => (string) fetchcurrencyabb($record->currency)),

                Select::make('currency')
                    ->label('Currency')
                    ->options(fn () => AccountResource::currencyOptions())
                    // Read-only select in the legacy modal; its value was still saved.
                    ->disabled()
                    ->dehydrated()
                    ->required(),
            ])
            ->action(function (array $data, Account $record): void {
                $before = captureAccountOpeningState($record->getKey());

                $record->forceFill([
                    'opening_edit_date' => date('Y-m-d'),
                    'opening_editor' => Legacy::userId(),
                    'currency_opening_balance' => (float) $data['currency_opening_balance'],
                    'currency' => (int) ($data['currency'] ?? $record->currency),
                ])->save();
                recordAccountOpeningAudit($record->getKey(), 'Edited', Legacy::userId(), $before);

                Notification::make()->success()->title('Opening balance saved')->send();
            });
    }
}
