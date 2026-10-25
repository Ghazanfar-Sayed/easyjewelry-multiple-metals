<?php

namespace App\Filament\Resources\TransactionMetals\Pages;

use App\Filament\Resources\TransactionMetals\Schemas\TransactionMetalForm;
use App\Filament\Resources\TransactionMetals\TransactionMetalResource;
use App\Filament\Support\GuardsClosingDateOnCreate;
use App\Filament\Support\ReportsLedgerRefusal;
use App\Filament\Support\TransactionMath;
use App\Services\GoldLedger\GoldLedger;
use App\Support\GoldLedger\SourceType;
use App\Support\Legacy;
use App\Support\MetalTransactionKind;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Enter Metal Transaction (legacy entertransactionm.php, EntertransactionmController::store()).
 */
class CreateTransactionMetal extends CreateRecord
{
    use GuardsClosingDateOnCreate;
    use ReportsLedgerRefusal;

    protected static string $resource = TransactionMetalResource::class;

    protected static ?string $title = 'Enter Metal Transaction';

    /** The legacy page went straight to the printable voucher (or the list for party-to-party transfers). */
    public function canCreateAnother(): bool
    {
        return false;
    }

    protected function getRedirectUrl(): string
    {
        if ((int) $this->getRecord()->to_party === 0) {
            return url('/voucherm?id='.$this->getRecord()->getKey());
        }

        return $this->getResource()::getUrl('index');
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['items'] = TransactionMetalForm::normaliseLines((array) ($data['items'] ?? []));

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

    protected function handleRecordCreation(array $data): Model
    {
        abort_unless(TransactionMath::branchAllowed($data['branch'] ?? null), 403);

        $userid = Legacy::userId();
        $branch = (int) $data['branch'];
        $header = self::headerColumns($data);
        $lines = (array) ($data['items'] ?? []);

        return DB::transaction(function () use ($header, $lines, $branch, $userid) {
            DB::statement("SET time_zone = '+04:00'");

            $record = new ($this->getModel())($header + ['branch' => $branch, 'creator' => $userid]);
            $record->save();

            self::insertLines((int) $record->getKey(), $header, $lines, $branch, $userid);

            recordTransactionMetalAudit($record->getKey(), 'Added', $userid);

            GoldLedger::sync(SourceType::VOUCHER, (int) $record->getKey()); // gold ledger (README "Gold ledger")

            return $record;
        });
    }
}
