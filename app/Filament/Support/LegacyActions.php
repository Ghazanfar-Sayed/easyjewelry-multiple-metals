<?php

namespace App\Filament\Support;

use App\Filament\Resources\Support\ResourcePermission;
use App\Services\Deletion\LegacyDeleter;
use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

/**
 * Action / field builders shared by the loan, scheme, layaway, trading,
 * transfer and sales-fixing resources.
 */
class LegacyActions
{
    /**
     * The legacy swal("Are you sure?") + ajaxdelete(type) button for the
     * types appended to LegacyDeleter (goes through deleteByType()).
     * A record in a closed period also asks for the closing-date password (App\Support\ClosingDate).
     */
    public static function deleteAction(int $type, string $what, string $name = 'delete'): Action
    {
        return Action::make($name)->label('Delete')
            ->icon(Heroicon::OutlinedTrash)->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Are you sure?')
            ->modalDescription('Once deleted, you will not be able to recover the '.$what.' !')
            ->modalSubmitActionLabel('Delete')
            ->schema(fn (Model $record) => ClosingDateFields::deleteSchema($type, $record->getKey()))
            ->authorize(fn ($livewire) => ResourcePermission::allows($livewire, 'delete'))
            ->action(function (Model $record, array $data, Action $action) use ($type, $what) {
                if (! ClosingDateFields::authorizeDelete($type, $record->getKey(), $data['closing_password'] ?? null)) {
                    $action->halt();
                }
                app(LegacyDeleter::class)->deleteByType($type, (int) $record->getKey(), Legacy::userId());
                Notification::make()->success()->title(ucfirst($what).' deleted')->send();
            });
    }

    /** dd/mm/yyyy date picker defaulting to today (legacy datepicker('setDate', new Date())). */
    public static function datePicker(string $name = 'date', string $label = 'Date', bool $readOnly = false): DatePicker
    {
        return DatePicker::make($name)
            ->label($label)
            ->native(false)
            ->displayFormat('d/m/Y')
            ->default(date('Y-m-d'))
            ->required()
            ->disabled($readOnly)
            ->dehydrated();
    }

    /** The "Method" select of the legacy payment modals. */
    public static function methodSelect(string $name = 'method', string $label = 'Method'): Select
    {
        return Select::make($name)->label($label)
            ->options(LegacyOptions::METHODS)
            ->placeholder('Select Method')
            ->required();
    }

    /** The "Bank" select (fetchselectaccount($branch, 1)). */
    public static function bankSelect(int|string|null $branch, string $name = 'bank', string $label = 'Bank'): Select
    {
        return Select::make($name)->label($label)
            ->options(fn () => LegacyOptions::bankAccounts($branch))
            ->placeholder('Select Bank')
            ->searchable()
            ->required();
    }

    /** Amount input with amount_accuracy decimals and the base currency suffix. */
    public static function amountInput(string $name = 'amount', string $label = 'Amount'): TextInput
    {
        $accuracy = (int) cfg('amount_accuracy', 2);

        return TextInput::make($name)->label($label)
            ->numeric()
            ->step(1 / (10 ** $accuracy))
            ->suffix((string) fetchcurrencyabb(1))
            ->required();
    }
}
