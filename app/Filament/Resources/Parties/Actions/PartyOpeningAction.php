<?php

namespace App\Filament\Resources\Parties\Actions;

use App\Filament\Resources\Parties\PartyResource;
use App\Filament\Support\EditGuardField;
use App\Models\Party;
use App\Support\Legacy;
use App\Support\Metal;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

/**
 * "Edit Party Opening" (legacy modals/modaleditpartyopening.php): sets the
 * metal / currency opening balances with their credit (0) / debit (1) flags
 * and stamps opening_edit_date + opening_editor. Its "From" names the
 * shareholder on the other side, as on a metal opening (Party::openingsFrom()).
 */
class PartyOpeningAction
{
    public static function make(string $name = 'opening'): Action
    {
        $amountAccuracy = (int) cfg('amount_accuracy', 2);
        $weightAccuracy = (int) cfg('weight_accuracy', 3);

        return EditGuardField::configure(Action::make($name), 'party_opening')
            ->label('Opening balances')
            ->icon(Heroicon::OutlinedScale)
            ->color('gray')
            ->modalHeading('Edit Party Opening')
            ->modalSubmitActionLabel('Save')
            ->modalWidth('2xl')
            ->fillForm(fn (Party $record): array => EditGuardField::fill([
                'party_name' => $record->party_name,
                'currency_opening_balance' => (float) $record->currency_opening_balance,
                'currency' => $record->currency,
                'currency_opening_creditdebit' => (int) $record->currency_opening_creditdebit,
                'metal_opening_balance' => (float) $record->metal_opening_balance,
                'metal_opening_creditdebit' => (int) $record->metal_opening_creditdebit,
                'metal_opening_metal_type_id' => Metal::normalise($record->metal_opening_metal_type_id),
                'opening_from_party' => Party::openingFromDefault($record) ?: null,
            ], 'party_opening', $record->getKey()))
            ->schema([
                EditGuardField::make(),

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
                    ->hidden(fn () => Metal::goldOnly())
                    ->dehydratedWhenHidden()
                    ->selectablePlaceholder(false)
                    ->required(),
                Select::make('opening_from_party')
                    ->label('From')
                    ->options(fn (Party $record): array => Party::shareholderOptions($record->branch))
                    ->helperText('The shareholder on the other side: a debit here credits them, a credit here debits them.')
                    ->visible(fn (Party $record): bool => Party::takesOpeningFrom($record) && Party::shareholderOptions($record->branch) !== [])
                    ->required(fn (Get $get, Party $record): bool => Party::openingNeedsFrom($record)
                        && ((float) $get('currency_opening_balance') != 0 || (float) $get('metal_opening_balance') != 0))
                    ->native(false)
                    ->columnSpanFull(),
            ])
            ->action(function (array $data, Party $record, Action $action): void {
                EditGuardField::guard($action, 'party_opening', $record->getKey(), $data);
                self::save($record, $data);

                Notification::make()->success()->title('Opening balances saved')->send();
            });
    }

    /**
     * Save a party opening — the one write of this modal, shared with Openings > Opening Balances
     * (App\Filament\Pages\Openings\OpeningBalances): the opening columns of tbl_party, stamped with
     * today and the current user, then the "Edited" audit snapshot (PartyOpeningAuditService). The
     * caller checks the "From" (Party::openingFromError()); without an amount the From is cleared.
     *
     * @param  array{metal_opening_balance: mixed, currency_opening_balance: mixed, currency?: mixed, currency_opening_creditdebit: mixed, metal_opening_creditdebit: mixed, metal_opening_metal_type_id?: mixed, opening_from_party?: mixed}  $data
     */
    public static function save(Party $record, array $data): void
    {
        $before = capturePartyOpeningState($record->getKey());
        $hasAmount = (float) $data['metal_opening_balance'] != 0 || (float) $data['currency_opening_balance'] != 0;

        $record->forceFill([
            'opening_edit_date' => date('Y-m-d'),
            'opening_editor' => Legacy::userId(),
            'metal_opening_balance' => (float) $data['metal_opening_balance'],
            'currency_opening_balance' => (float) $data['currency_opening_balance'],
            'currency' => (int) ($data['currency'] ?? $record->currency),
            'currency_opening_creditdebit' => (int) $data['currency_opening_creditdebit'],
            'metal_opening_creditdebit' => (int) $data['metal_opening_creditdebit'],
            'metal_opening_metal_type_id' => Metal::normalise($data['metal_opening_metal_type_id'] ?? null),
            'opening_from_party' => $hasAmount ? (int) ($data['opening_from_party'] ?? 0) : 0,
        ])->save();
        recordPartyOpeningAudit($record->getKey(), 'Edited', Legacy::userId(), $before);
    }
}
