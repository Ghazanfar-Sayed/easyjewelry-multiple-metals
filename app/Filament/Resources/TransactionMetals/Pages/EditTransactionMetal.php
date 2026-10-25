<?php

namespace App\Filament\Resources\TransactionMetals\Pages;

use App\Filament\Resources\TransactionMetals\Schemas\TransactionMetalForm;
use App\Filament\Resources\TransactionMetals\TransactionMetalResource;
use App\Filament\Support\GuardsClosingDateOnEdit;
use App\Filament\Support\ReportsLedgerRefusal;
use App\Filament\Support\TransactionMath;
use App\Services\GoldLedger\GoldLedger;
use App\Support\GoldLedger\SourceType;
use App\Support\Legacy;
use App\Support\MetalTransactionKind;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Edit Metal Transaction (legacy edittransactionm.php, EdittransactionmController::store()).
 */
class EditTransactionMetal extends EditRecord
{
    use GuardsClosingDateOnEdit;
    use ReportsLedgerRefusal;

    /** Closing date: the document kind of App\Support\ClosingDate::DOCUMENTS. */
    protected static string $closingDocument = 'transaction_metal';

    protected static string $resource = TransactionMetalResource::class;

    protected static ?string $title = 'Edit Metal Transaction';

    /** validatepermission(): a branch user cannot open another branch's voucher. */
    protected function authorizeAccess(): void
    {
        parent::authorizeAccess();

        validatepermission(Legacy::sessionBranch(), $this->getRecord()->branch);
    }

    /**
     * The legacy edit page re-added one table row per tbl_transaction_metal line. A P2P is shown as
     * From Party (`party`) -> To Party (`to_party`) whatever type it was stored with.
     */
    protected function mutateFormDataBeforeFill(array $data): array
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

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['items'] = TransactionMetalForm::normaliseLines((array) ($data['items'] ?? []));

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $id = (int) $record->getKey();
        $userid = Legacy::userId();
        $branch = (int) $record->branch; // fixed on edit (legacy hidden edittransactionmbranch)
        // The kind is fixed on edit too; a P2P keeps the orientation it was stored with.
        $data['kind'] = MetalTransactionKind::of($record);
        $header = CreateTransactionMetal::headerColumns($data, (int) $record->type);
        $lines = (array) ($data['items'] ?? []);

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

            CreateTransactionMetal::insertLines($id, $header, $lines, $branch, $userid);

            recordTransactionMetalAudit($id, 'Edited', $userid, $before);

            GoldLedger::sync(SourceType::VOUCHER, $id); // gold ledger (README "Gold ledger")

            return $record;
        });
    }

    /** Legacy: voucher print page, or the list for party-to-party transfers. */
    protected function getRedirectUrl(): ?string
    {
        if ((int) $this->getRecord()->to_party === 0) {
            return url('/voucherm?id='.$this->getRecord()->getKey());
        }

        return $this->getResource()::getUrl('index');
    }
}
