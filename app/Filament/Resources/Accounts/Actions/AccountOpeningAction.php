<?php

namespace App\Filament\Resources\Accounts\Actions;

use App\Filament\Resources\Accounts\AccountResource;
use App\Filament\Support\EditGuardField;
use App\Models\Account;
use App\Models\Party;
use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

/**
 * "Edit Account Opening" (legacy modals/modaleditaccountopening.php): sets
 * currency_opening_balance (+ currency), its "As of" date (opening_edit_date, QuickBooks
 * "as of"; the legacy modal stamped today) and opening_editor with the current user. Its "From" names the shareholder on the
 * other side, as on a metal opening (Party::openingsFrom()).
 */
class AccountOpeningAction
{
    public static function make(string $name = 'opening'): Action
    {
        $amountAccuracy = (int) cfg('amount_accuracy', 2);

        return EditGuardField::configure(Action::make($name), 'account_opening')
            ->label('Opening balance')
            ->icon(Heroicon::OutlinedScale)
            ->color('gray')
            ->modalHeading('Edit Account Opening')
            ->modalSubmitActionLabel('Save')
            ->modalWidth('lg')
            // a Shareholders account is a total: the openings are on its partner parties
            ->hidden(fn (Account $record): bool => $record->isShareholders())
            ->fillForm(fn (Account $record): array => EditGuardField::fill([
                'name' => $record->name,
                'currency_opening_balance' => (float) $record->currency_opening_balance,
                'currency' => $record->currency,
                'opening_edit_date' => self::asOf($record),
                'opening_from_party' => Party::openingFromDefault($record) ?: null,
            ], 'account_opening', $record->getKey()))
            ->schema([
                EditGuardField::make(),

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

                DatePicker::make('opening_edit_date')
                    ->label('As of')
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->required(),

                Select::make('currency')
                    ->label('Currency')
                    ->options(fn () => AccountResource::currencyOptions())
                    // Read-only select in the legacy modal; its value was still saved.
                    ->disabled()
                    ->dehydrated()
                    ->required(),

                Select::make('opening_from_party')
                    ->label('From')
                    ->options(fn (Account $record): array => Party::shareholderOptions($record->branch))
                    ->helperText('The shareholder on the other side: a debit (positive) here credits them, a credit (negative) here debits them.')
                    ->visible(fn (Account $record): bool => Party::shareholderOptions($record->branch) !== [])
                    ->required(fn (Get $get, Account $record): bool => Party::openingNeedsFrom($record) && (float) $get('currency_opening_balance') != 0)
                    ->native(false),
            ])
            ->action(function (array $data, Account $record, Action $action): void {
                EditGuardField::guard($action, 'account_opening', $record->getKey(), $data);
                self::save($record, $data);

                Notification::make()->success()->title('Opening balance saved')->send();
            });
    }

    /**
     * Save an account opening — the one write of this modal, shared with Openings > Opening Balances
     * (App\Filament\Pages\Openings\OpeningBalances): the signed currency_opening_balance (negative is
     * a credit), its "As of" date (opening_edit_date, today when none is given), the current user and the
     * "From", then the "Edited" audit snapshot (AccountOpeningAuditService). The caller checks the From
     * (Party::openingFromError()); without an amount the From is cleared.
     *
     * @param  array{currency_opening_balance: mixed, currency?: mixed, opening_edit_date?: mixed, opening_from_party?: mixed}  $data
     */
    public static function save(Account $record, array $data): void
    {
        $before = captureAccountOpeningState($record->getKey());

        $record->forceFill([
            'opening_edit_date' => ! empty($data['opening_edit_date']) ? date('Y-m-d', strtotime((string) $data['opening_edit_date'])) : date('Y-m-d'),
            'opening_editor' => Legacy::userId(),
            'currency_opening_balance' => (float) $data['currency_opening_balance'],
            'currency' => (int) ($data['currency'] ?? $record->currency),
            'opening_from_party' => (float) $data['currency_opening_balance'] != 0 ? (int) ($data['opening_from_party'] ?? 0) : 0,
        ])->save();
        recordAccountOpeningAudit($record->getKey(), 'Edited', Legacy::userId(), $before);
    }

    /** The opening's "as of" date: the one it was given, today for an account without an opening yet. */
    private static function asOf(Account $record): string
    {
        $date = (string) $record->opening_edit_date;

        return (int) $record->opening_editor !== 0 && $date !== '' && ! str_starts_with($date, '0000-00-00')
            ? substr($date, 0, 10)
            : date('Y-m-d');
    }
}
