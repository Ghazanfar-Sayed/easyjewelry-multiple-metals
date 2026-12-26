<?php

namespace App\Filament\Support;

use App\Filament\Resources\Support\ResourcePermission;
use App\Services\Deletion\LegacyDeleter;
use App\Support\Legacy;
use App\Support\PostedDocument;
use App\Support\VoidedDocument;
use App\Support\VoidRegister;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Callout;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;

/**
 * FTA plan R1.6: Void in the panel (QuickBooks "Void") for invoices / debit notes, sales returns, bills and
 * purchase returns — the document stays under its number with every amount at zero, marked VOID with the
 * reason; its stock and payments are undone (LegacyDeleter::void). The same rights and closing-date /
 * filed-period guards as Delete. The classic list pages do the same through /ajax/ajaxvoid.
 */
class VoidActions
{
    /**
     * The Void action of a list row or a view page (the record is the document).
     *
     * @param  string|Closure(Model): string  $what  the kind of document the window names ("debit note",
     *                                               "sales return", "bill" ...); a closure when one list holds
     *                                               two kinds (invoices and debit notes)
     */
    public static function void(int $type, string|Closure $what): Action
    {
        $noun = fn (Model $record): string => $what instanceof Closure ? (string) $what($record) : $what;

        return Action::make('void')->label('Void')
            ->icon(Heroicon::OutlinedNoSymbol)->color('danger')
            ->requiresConfirmation()
            ->modalHeading(fn (Model $record): string => 'Void this '.$noun($record).'?')
            ->modalDescription('It stays under its number, marked VOID, with every amount at zero; its stock and payments are undone. This cannot be reversed.')
            ->modalSubmitActionLabel('Void')
            ->schema(fn (Model $record) => ClosingDateFields::deleteSchema($type, $record->getKey(), 'voiding'))
            ->authorize(fn ($livewire) => ResourcePermission::allows($livewire, 'delete'))
            // e-invoicing register: a posted document is final (LegacyDeleter::void refuses it too)
            ->hidden(fn (Model $record) => VoidedDocument::rowVoided($record) || PostedDocument::rowPosted($record))
            ->action(function (Model $record, array $data, Action $action) use ($type, $noun) {
                if (! ClosingDateFields::authorizeDeleteWith($type, $record->getKey(), $data)) {
                    $action->halt();
                }
                app(LegacyDeleter::class)->void($type, (int) $record->getKey(), Legacy::userId());
                VoidRegister::setReason(null);
                Notification::make()->success()->title(ucfirst($noun($record)).' voided')->body('It is kept under its number with every amount at zero.')->send();
            });
    }

    /** The "VOID" notice of a view page (hidden when the document is not voided). */
    public static function callout(string $kind, Model $record): Callout
    {
        $info = VoidedDocument::info($kind, $record->getKey());

        return Callout::make('VOID')
            ->description($info ? VoidedDocument::describe($info).'. Every amount is zero; its number is kept in the register of voided documents.' : '')
            ->danger()
            ->visible($info !== null)
            ->columnSpanFull();
    }

    /** The VOID mark of a list row (blank for a document that is not voided). */
    public static function statusColumn(): TextColumn
    {
        return TextColumn::make('voided_at')->label('Void')->badge()->color('danger')
            ->formatStateUsing(fn ($state) => $state ? 'VOID' : null)
            ->tooltip(fn ($record) => $record->void_reason ?? null)
            ->toggleable();
    }
}
