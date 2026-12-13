<?php

namespace App\Filament\Resources\FixMetals\Actions;

use App\Filament\Resources\FixMetals\FixMetalResource;
use App\Filament\Resources\FixMetals\Schemas\FixMetalForm;
use App\Filament\Resources\FixMetals\Tables\FixMetalsTable;
use App\Filament\Support\ClosingDateFields;
use App\Filament\Support\EditGuardField;
use App\Filament\Support\TransactionMath;
use App\Models\FixMetal;
use App\Support\ClosingDate;
use App\Support\DocumentFixing;
use App\Support\HedgeVoucherMessage;
use App\Support\Legacy;
use App\Support\Metal;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

/**
 * PORT-ERA ADDITION: Fix Metal / Edit Fixing in a modal, like Enter Currency Transaction (legacy
 * fixmetal.php / editfixing.php, FixmetalController::store() / EditfixingController::store()).
 *
 *  - Fix Metal: header action of the list (links: ?action=create); an all-branch user picks the branch
 *    first (ChoosesBranchBeforeCreate on the list), the card passes it on as the action's argument;
 *  - Edit: row action of the list and header action of the view page (links: the view page ?action=edit),
 *    off for a fixing raised by a bill / invoice / opening / Fixing & Premium voucher (DocumentFixing);
 *  - Save & Close (Ctrl+S) / Save & New (Ctrl+Shift+S: a fresh form in the same branch, next number,
 *    today's date, the live ounce rate);
 *  - a date in a closed period needs the closing-date password field of the form (App\Support\ClosingDate);
 *  - concurrent edits are refused (EditGuardField, document "fix_metal");
 *  - the saved notification links to the fixing's View page.
 */
class FixMetalActions
{
    public static function create(): CreateAction
    {
        return CreateAction::make()
            ->label('Fix Metal')
            ->color('warning')
            ->model(FixMetal::class)
            ->modalHeading('Fix Metal')
            ->modalWidth('4xl')
            ->modalSubmitAction(fn (Action $action) => $action->label('Save & Close')->keyBindings(['mod+s']))
            ->createAnother()
            ->createAnotherAction(fn (Action $action) => $action->label('Save & New')->keyBindings(['mod+shift+s']))
            ->preserveFormDataWhenCreatingAnother(fn (array $data) => array_intersect_key($data, ['branch' => true]))
            ->mountUsing(function (?Schema $schema, array $arguments) {
                $schema?->fill();
                $schema?->fillPartially(['branch' => $arguments['branch'] ?? TransactionMath::defaultBranch()], ['branch']);
            })
            ->using(function (array $data, CreateAction $action) {
                if (! ClosingDateFields::authorize(ClosingDate::at($data['date'] ?? null, $data['branch'] ?? null), $data['closing_password'] ?? null)) {
                    $action->halt();
                }

                return self::store($data);
            })
            ->successNotification(fn (Notification $notification, FixMetal $record) => self::saved($notification, $record));
    }

    public static function edit(): EditAction
    {
        return EditGuardField::configure(EditAction::make(), 'fix_metal')
            ->color('warning')
            ->disabled(fn (FixMetal $record) => FixMetalsTable::ownerLock($record) !== null)
            ->tooltip(fn (FixMetal $record) => FixMetalsTable::ownerLock($record))
            ->modalHeading(fn (FixMetal $record) => 'Edit Fixing #'.$record->getKey())
            ->modalSubmitActionLabel('Save')
            ->modalWidth('4xl')
            ->mutateRecordDataUsing(fn (array $data) => EditGuardField::fill(self::fillData($data), 'fix_metal', $data['id']))
            ->using(function (FixMetal $record, array $data, EditAction $action) {
                if (($owner = DocumentFixing::owner($record)) !== null) {
                    Notification::make()->danger()->title('Not saved !')->body(DocumentFixing::lockMessage($owner))->persistent()->send();
                    $action->halt();
                }
                $checks = array_merge(ClosingDate::instance()->documentChecks('fix_metal', $record->getKey()), ClosingDate::at($data['date'] ?? null, $record->branch));
                if (! ClosingDateFields::authorize($checks, $data['closing_password'] ?? null)) {
                    $action->halt();
                }
                EditGuardField::guard($action, 'fix_metal', $record->getKey(), $data);

                return self::update($record, $data);
            })
            ->successNotification(fn (Notification $notification, FixMetal $record) => self::saved($notification, $record));
    }

    /** The stored fixing as the form shows it. */
    public static function fillData(array $data): array
    {
        $data['date'] = TransactionMath::fillDate($data['date'] ?? null);
        $data['party'] = (int) ($data['party'] ?? 0);
        $data['type'] = (int) ($data['type'] ?? 0);
        $data['metal_type_id'] = Metal::normalise($data['metal_type_id'] ?? null);
        $data[HedgeVoucherMessage::FIELD] = HedgeVoucherMessage::fill($data[HedgeVoucherMessage::FIELD] ?? null);

        return $data;
    }

    /** FixmetalController::store() and the "Added" audit row. */
    public static function store(array $data): FixMetal
    {
        abort_unless(TransactionMath::branchAllowed($data['branch'] ?? null), 403);

        return DB::transaction(function () use ($data) {
            DB::statement("SET time_zone = '+04:00'");

            $record = new FixMetal(FixMetalForm::columns($data) + [
                'branch' => (int) $data['branch'],
                'creator' => Legacy::userId(),
            ]);
            $record->save();
            recordFixMetalAudit($record->getKey(), 'Added', Legacy::userId());

            return $record;
        });
    }

    /** EditfixingController::store() and the "Edited" audit row; legacy re-stamped branch and creator on every edit. */
    public static function update(FixMetal $record, array $data): FixMetal
    {
        // validatepermission(): a branch user cannot edit another branch's fixing
        abort_unless(TransactionMath::branchAllowed($record->branch), 403);

        return DB::transaction(function () use ($record, $data) {
            DB::statement("SET time_zone = '+04:00'");

            $before = captureFixMetalState($record->getKey());
            $record->update(FixMetalForm::columns($data) + [
                'branch' => (int) $record->branch,
                'creator' => Legacy::userId(),
            ]);
            recordFixMetalAudit($record->getKey(), 'Edited', Legacy::userId(), $before);

            return $record;
        });
    }

    /** "Fixing #N saved", with its View page (hedge voucher, log). */
    private static function saved(Notification $notification, FixMetal $record): Notification
    {
        return $notification
            ->title('Fixing #'.$record->getKey().' saved')
            ->actions([
                Action::make('view')
                    ->label('View fixing')
                    ->icon(Heroicon::OutlinedEye)
                    ->url(FixMetalResource::getUrl('view', ['record' => $record->getKey()])),
            ]);
    }
}
