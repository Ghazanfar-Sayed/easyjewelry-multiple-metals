<?php

namespace App\Filament\Resources\TransactionMetals\Actions;

use App\Filament\Resources\TransactionMetals\Schemas\TransactionMetalForm;
use App\Filament\Resources\TransactionMetals\TransactionMetalResource;
use App\Filament\Support\ClosingDateFields;
use App\Filament\Support\EditGuardField;
use App\Filament\Support\TransactionMath;
use App\Models\TransactionMetalMain;
use App\Support\ClosingDate;
use App\Support\Legacy;
use App\Support\MetalTransactionKind;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

/**
 * Enter / Edit Metal Transaction in a modal, like "Open Position" (legacy entertransactionm.php /
 * edittransactionm.php, EntertransactionmController::store() / EdittransactionmController::store()).
 *
 *  - Enter Transaction / Enter P2P Transaction: the same form with the kind preset (list header,
 *    sidebar links ?action=create / ?action=createP2p);
 *  - Edit: row action of the list and header action of the view page (?action=edit opens it there);
 *  - a date in a closed period needs the closing-date password field of the form (App\Support\ClosingDate);
 *  - the legacy pages went on to the printable voucher: the saved notification links to it instead
 *    (not for a P2P, which has no voucher).
 */
class TransactionMetalActions
{
    public static function create(string $kind = MetalTransactionKind::NORMAL): CreateAction
    {
        $p2p = $kind === MetalTransactionKind::P2P;

        return CreateAction::make($p2p ? 'createP2p' : 'create')
            ->label($p2p ? 'Enter P2P Transaction' : 'Enter Transaction')
            ->color($p2p ? 'info' : 'warning')
            ->modalHeading($p2p ? 'Enter P2P Transaction' : 'Enter Metal Transaction')
            ->modalWidth('7xl')
            // PORT-ERA ADDITION: Save & Close (Ctrl+S, as the legacy Save) / Save & New (Ctrl+Shift+S: saved,
            // notified with the voucher link, and the form again empty with the same kind and branch)
            ->modalSubmitActionLabel('Save & Close')
            ->modalSubmitAction(fn (Action $action) => $action->color('gray')->keyBindings(['mod+s']))
            ->createAnother()
            ->createAnotherAction(fn (Action $action) => $action->label('Save & New')->color('primary')->keyBindings(['mod+shift+s']))
            ->preserveFormDataWhenCreatingAnother(['kind', 'branch'])
            ->mountUsing(function (?Schema $schema, array $arguments) use ($kind) {
                $schema?->fill();
                $schema?->fillPartially(['kind' => $kind, 'branch' => $arguments['branch'] ?? TransactionMath::defaultBranch()], ['kind', 'branch']);
                // the home page's Pay Supplier Metal: the type preset to Pay (1) / Receive (2)
                if (in_array((string) ($arguments['type'] ?? ''), ['1', '2'], true) && $kind !== MetalTransactionKind::P2P) {
                    $schema?->fillPartially(['type' => (int) $arguments['type']], ['type']);
                }
            })
            ->using(function (array $data, CreateAction $action) {
                if (! ClosingDateFields::authorize(ClosingDate::at($data['date'] ?? null, $data['branch'] ?? null), $data['closing_password'] ?? null)) {
                    $action->halt();
                }

                return self::store($data);
            })
            ->successNotification(fn (Notification $notification, TransactionMetalMain $record) => self::saved($notification, $record));
    }

    public static function edit(): EditAction
    {
        return EditGuardField::configure(EditAction::make(), 'transaction_metal')
            ->color('warning')
            ->modalHeading(fn (TransactionMetalMain $record) => 'Edit Metal Transaction #'.$record->getKey())
            ->modalSubmitActionLabel('Save')
            ->modalWidth('7xl')
            ->mutateRecordDataUsing(fn (array $data) => EditGuardField::fill(self::fillData($data), 'transaction_metal', $data['id']))
            ->using(function (TransactionMetalMain $record, array $data, EditAction $action) {
                if (! ClosingDateFields::authorize(self::editClosingChecks($record, $data), $data['closing_password'] ?? null)) {
                    $action->halt();
                }
                EditGuardField::guard($action, 'transaction_metal', $record->getKey(), $data);

                return self::update($record, $data);
            })
            ->successNotification(fn (Notification $notification, TransactionMetalMain $record) => self::saved($notification, $record));
    }

    /** "Transaction #N saved", with the voucher (voucherm.php) the legacy pages redirected to. */
    private static function saved(Notification $notification, TransactionMetalMain $record): Notification
    {
        return $notification
            ->title('Transaction #'.$record->getKey().' saved')
            ->actions(MetalTransactionKind::of($record) === MetalTransactionKind::NORMAL && TransactionMetalResource::canPrint() ? [
                Action::make('print')
                    ->label('Print voucher')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('success')
                    ->url(url('/admin/print/voucher-metal/'.$record->getKey()), shouldOpenInNewTab: true),
            ] : []);
    }

    /** The stored date / branch and the new date in the stored branch (no edit moves a voucher to another branch). */
    private static function editClosingChecks(TransactionMetalMain $record, array $data): array
    {
        $stored = ClosingDate::instance()->documentChecks('transaction_metal', $record->getKey());

        return array_merge($stored, ClosingDate::at($data['date'] ?? null, $stored ? array_column($stored, 1) : $record->branch));
    }

    /**
     * The legacy edit page re-added one table row per tbl_transaction_metal line. A P2P is shown as
     * From Party (`party`) -> To Party (`to_party`) whatever type it was stored with.
     */
    public static function fillData(array $data): array
    {
        $data['date'] = TransactionMath::fillDate($data['date'] ?? null);
        $data['kind'] = MetalTransactionKind::of($data);
        $data['party'] = (int) ($data['party'] ?? 0);
        $data['to_party'] = (int) ($data['to_party'] ?? 0) ?: null;
        if ($data['kind'] === MetalTransactionKind::P2P) {
            [$data['party'], $data['to_party']] = MetalTransactionKind::fromTo((int) $data['type'], $data['party'], (int) $data['to_party']);
        }
        $data['items'] = DB::table('tbl_transaction_metal')
            ->where('transaction_metal_id', (int) $data['id'])
            ->orderBy('id')
            ->get()
            ->map(fn ($row) => [
                'item_id' => (int) $row->item_id,
                'purity' => (float) $row->purity,
                'quantity' => (int) $row->quantity,
                'gweight' => (float) $row->gweight,
                'pweight' => (float) $row->pweight,
            ])
            ->values()
            ->all();

        return $data;
    }

    /**
     * @return array<string, mixed> Header columns of tbl_transaction_metal_main (legacy $_POST mapping).
     *  A normal transaction has no to_party; a P2P (party = From, to_party = To) is stored with
     *  MetalTransactionKind::p2pColumns(), oriented for $keepType (2 for a new one, the stored type on edit).
     */
    public static function headerColumns(array $data, int $keepType = 2): array
    {
        $parties = MetalTransactionKind::requested($data['kind'] ?? null) === MetalTransactionKind::P2P
            ? MetalTransactionKind::p2pColumns((int) ($data['party'] ?? 0), (int) ($data['to_party'] ?? 0), $keepType)
            : ['type' => (int) ($data['type'] ?? 0), 'party' => (int) ($data['party'] ?? 0), 'to_party' => 0];

        return [
            'transactionrefnumber' => (string) ($data['transactionrefnumber'] ?? ''),
            'type' => $parties['type'],
            'metalozrate' => TransactionMath::num($data['metalozrate'] ?? 0),
            'metalgrate' => TransactionMath::num($data['metalgrate'] ?? 0),
            'metalexchangerate' => TransactionMath::num($data['metalexchangerate'] ?? 0),
            'date' => todbdate($data['date'] ?? null, '1970-01-01'),
            'party' => $parties['party'],
            'to_party' => $parties['to_party'],
            'memo' => (string) ($data['memo'] ?? ''),
        ];
    }

    /** EntertransactionmController::store(): header, lines, branch stock and the "Added" audit row. */
    public static function store(array $data): TransactionMetalMain
    {
        abort_unless(TransactionMath::branchAllowed($data['branch'] ?? null), 403);

        $userid = Legacy::userId();
        $branch = (int) $data['branch'];
        $header = self::headerColumns($data);
        $lines = TransactionMetalForm::normaliseLines((array) ($data['items'] ?? []));

        return DB::transaction(function () use ($header, $lines, $branch, $userid) {
            DB::statement("SET time_zone = '+04:00'");

            $record = new TransactionMetalMain($header + ['branch' => $branch, 'creator' => $userid]);
            $record->save();

            self::insertLines((int) $record->getKey(), $header, $lines, $branch, $userid);

            recordTransactionMetalAudit($record->getKey(), 'Added', $userid);

            return $record;
        });
    }

    /** EdittransactionmController::store(): revert the stock, replace the lines, "Edited" audit row. */
    public static function update(TransactionMetalMain $record, array $data): TransactionMetalMain
    {
        // validatepermission(): a branch user cannot save another branch's voucher.
        abort_unless(TransactionMath::branchAllowed($record->branch), 403);

        $id = (int) $record->getKey();
        $userid = Legacy::userId();
        $branch = (int) $record->branch; // fixed on edit (legacy hidden edittransactionmbranch)
        // The kind is fixed on edit too; a P2P keeps the orientation it was stored with.
        $data['kind'] = MetalTransactionKind::of($record);
        $header = self::headerColumns($data, (int) $record->type);
        $lines = TransactionMetalForm::normaliseLines((array) ($data['items'] ?? []));

        return DB::transaction(function () use ($record, $id, $userid, $branch, $header, $lines) {
            DB::statement("SET time_zone = '+04:00'");

            $before = captureTransactionMetalState($id);

            // Legacy reverted the stock of the FIRST detail row only (single fetch) before deleting all rows.
            $rowtransaction = DB::table('tbl_transaction_metal')->where('transaction_metal_id', $id)->first();

            // No `unitmaking` here on purpose: tbl_transaction_metal carries no making columns and
            // both directions stay inside one branch, so the only defensible rate is the one
            // already prevailing there — reversing leaves it exactly as it was. Both branches
            // below are UPDATEs of an existing row, so there is no new row needing a rate either.
            // A P2P never moved the stock (an older one keeps the effect it had), so nothing is reverted.
            if ($rowtransaction && MetalTransactionKind::movesStock($rowtransaction->to_party)) {
                if ((int) $rowtransaction->type == 1) {
                    DB::table('tbl_item_nonbarcode')
                        ->where('item_id', $rowtransaction->item_id)->where('branch', $rowtransaction->branch)
                        ->update([
                            'rem_qty' => DB::raw('rem_qty + '.(float) $rowtransaction->quantity),
                            'rem_gweight' => DB::raw('rem_gweight + '.(float) $rowtransaction->gweight),
                            'rem_pweight' => DB::raw('rem_pweight + '.(float) $rowtransaction->pweight),
                        ]);
                } elseif ((int) $rowtransaction->type == 2) {
                    DB::table('tbl_item_nonbarcode')
                        ->where('item_id', $rowtransaction->item_id)->where('branch', $rowtransaction->branch)
                        ->update([
                            'rem_qty' => DB::raw('rem_qty - '.(float) $rowtransaction->quantity),
                            'rem_gweight' => DB::raw('rem_gweight - '.(float) $rowtransaction->gweight),
                            'rem_pweight' => DB::raw('rem_pweight - '.(float) $rowtransaction->pweight),
                        ]);
                }
            }

            DB::table('tbl_transaction_metal')->where('transaction_metal_id', $id)->delete();

            $record->update($header + ['branch' => $branch]);

            self::insertLines($id, $header, $lines, $branch, $userid);

            recordTransactionMetalAudit($id, 'Edited', $userid, $before);

            return $record;
        });
    }

    /**
     * Insert the tbl_transaction_metal lines of a voucher and adjust the non-barcode stock of the
     * branch exactly like the legacy loop (pay = stock out, receive = stock in; a missing
     * tbl_item_nonbarcode row is created with the signed quantities). A P2P leaves the stock alone.
     */
    public static function insertLines(int $voucherId, array $header, array $lines, int $branch, int $userId): void
    {
        $type = (int) $header['type'];
        $movesStock = MetalTransactionKind::movesStock($header['to_party'] ?? 0);

        foreach ($lines as $line) {
            $item_id = (int) $line['item_id'];
            $productqty = (float) $line['quantity'];
            $productgweight = (float) $line['gweight'];
            $productpweight = (float) $line['pweight'];

            DB::table('tbl_transaction_metal')->insert($header + [
                'transaction_metal_id' => $voucherId,
                'item_id' => $item_id,
                'purity' => (float) $line['purity'],
                'quantity' => $productqty,
                'gweight' => $productgweight,
                'pweight' => $productpweight,
                'branch' => $branch,
                'creator' => $userId,
            ]);

            // P2P: the metal goes from party to party and never passes through the branch.
            if (! $movesStock) {
                continue;
            }

            $checkcount = DB::table('tbl_item_nonbarcode')->where('item_id', $item_id)->where('branch', $branch)->count();

            // tbl_transaction_metal carries no making columns, and both directions stay inside one
            // branch, so the only defensible rate is the one already prevailing there. For an IN
            // that means blending a rate into itself — a no-op — so neither UPDATE below touches
            // `unitmaking`; only a NEW row has to be given the prevailing rate so that
            // SUM(unitmaking * rem_gweight) keeps telling the truth.
            $rate = fetchnonbarcodemakingrate($item_id, $branch);

            if ($type == 1) {
                if ($checkcount == 1) {
                    DB::table('tbl_item_nonbarcode')
                        ->where('item_id', $item_id)->where('branch', $branch)
                        ->update([
                            'rem_qty' => DB::raw('rem_qty - '.$productqty),
                            'rem_gweight' => DB::raw('rem_gweight - '.$productgweight),
                            'rem_pweight' => DB::raw('rem_pweight - '.$productpweight),
                        ]);
                } else {
                    DB::table('tbl_item_nonbarcode')->insert([
                        'item_id' => $item_id,
                        'rem_qty' => -1 * $productqty,
                        'rem_gweight' => -1 * $productgweight,
                        'rem_pweight' => -1 * $productpweight,
                        'unitmaking' => $rate,
                        'branch' => $branch,
                    ]);
                }
            } elseif ($type == 2) {
                if ($checkcount == 1) {
                    DB::table('tbl_item_nonbarcode')
                        ->where('item_id', $item_id)->where('branch', $branch)
                        ->update([
                            'rem_qty' => DB::raw('rem_qty + '.$productqty),
                            'rem_gweight' => DB::raw('rem_gweight + '.$productgweight),
                            'rem_pweight' => DB::raw('rem_pweight + '.$productpweight),
                        ]);
                } else {
                    DB::table('tbl_item_nonbarcode')->insert([
                        'item_id' => $item_id,
                        'rem_qty' => $productqty,
                        'rem_gweight' => $productgweight,
                        'rem_pweight' => $productpweight,
                        'unitmaking' => $rate,
                        'branch' => $branch,
                    ]);
                }
            }
        }
    }
}
