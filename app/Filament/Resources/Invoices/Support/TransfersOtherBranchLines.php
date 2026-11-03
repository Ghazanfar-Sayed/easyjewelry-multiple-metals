<?php

namespace App\Filament\Resources\Invoices\Support;

use App\Exceptions\BranchStockPullException;
use App\Filament\Support\ItemPicker;
use App\Services\BranchStockPull;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;

/**
 * PORT-ERA ADDITION: Create / Edit Invoice lines whose barcode is in another branch (picked as
 * "… · transfer on save", App\Services\BranchStockPull). Saving asks first (transferOnSave), then
 * records one multiple transfer of them to the invoice branch in the same transaction as the
 * invoice, whose lines then sell the new copies.
 *
 * The page calls saveTransferringOtherBranchLines() from handleRecordCreation() / handleRecordUpdate()
 * and resumes its save from resumeAfterTransferConfirmed().
 */
trait TransfersOtherBranchLines
{
    /** The user agreed to transfer the lines of other branches (transferOnSaveAction()). */
    public bool $transferConfirmed = false;

    /** Save again (create() / save()) once the user agreed. */
    abstract protected function resumeAfterTransferConfirmed(): void;

    /** The branch the lines are sold from. */
    protected function invoiceBranch(array $data): int
    {
        return (int) ($data['branch'] ?? 0);
    }

    public function transferOnSaveAction(): Action
    {
        $branch = fn () => fetchbranchname($this->invoiceBranch($this->data ?? []));

        return Action::make('transferOnSave')
            ->requiresConfirmation()
            ->icon('heroicon-o-arrows-right-left')
            ->modalHeading(fn () => 'Transfer '.count($this->foreignLines($this->data ?? [])).' item(s) to '.$branch().'?')
            ->modalDescription(fn () => 'Not in this branch: '.BranchStockPull::summary($this->foreignLines($this->data ?? []))
                .'. Saving records a transfer of them to '.$branch().', dated like the invoice, and sells them on this invoice.')
            ->modalSubmitActionLabel('Transfer and save')
            ->action(function () {
                $this->transferConfirmed = true;
                $this->resumeAfterTransferConfirmed();
            });
    }

    /**
     * Run $save with the lines of other branches transferred first, in one transaction. Not agreed
     * yet: asks (transferOnSave) and halts. The transfer fails: nothing is saved.
     *
     * @param  callable(array): mixed  $save  saves the (rewritten) data
     */
    protected function saveTransferringOtherBranchLines(array $data, callable $save): mixed
    {
        $foreign = $this->foreignLines($data);
        $confirmed = $this->transferConfirmed;
        $this->transferConfirmed = false;
        if ($foreign !== [] && ! $confirmed) {
            filled($this->mountedActions) ? $this->replaceMountedAction('transferOnSave') : $this->mountAction('transferOnSave');
            $this->halt();
        }

        try {
            return DB::transaction(function () use ($data, $foreign, $save) {
                if ($foreign !== []) {
                    $data = $this->withTransferred($data, BranchStockPull::pullMany(array_keys($foreign), $this->invoiceBranch($data), $data['date'] ?? null));
                }

                return $save($data);
            });
        } catch (BranchStockPullException $e) {
            // no permission, closed period, sold meanwhile …
            Notification::make()->danger()->title(BranchStockPullException::TITLE)->body($e->getMessage())->persistent()->send();

            $this->halt(shouldRollbackDatabaseTransaction: true);
        }
    }

    /**
     * The lines' barcodes that are not in the invoice branch, by id.
     *
     * @return array<int, object>
     */
    protected function foreignLines(array $data): array
    {
        $ids = [];
        foreach ((array) ($data['items'] ?? []) as $line) {
            if ((int) ($line['barcodeable'] ?? 0) === 1) {
                $ids[] = $line['item_details_id'] ?? null;
            }
        }

        return BranchStockPull::foreign($ids, $this->invoiceBranch($data));
    }

    /** The lines of the transferred barcodes sell their new copies in the invoice branch. */
    protected function withTransferred(array $data, array $map): array
    {
        foreach ((array) ($data['items'] ?? []) as $key => $line) {
            $old = (int) ($line['item_details_id'] ?? 0);
            if ((int) ($line['barcodeable'] ?? 0) === 1 && isset($map[$old])) {
                $data['items'][$key]['item_details_id'] = $map[$old];
                $data['items'][$key]['pid'] = ItemPicker::encode(ItemPicker::BARCODE, $map[$old]);
            }
        }

        return $data;
    }
}
