<?php

namespace Tests\Feature\GoldLedger;

use App\Services\GoldLedger\GoldLedger;
use App\Services\GoldLedger\RebuildService;
use App\Support\GoldLedger\Dec;
use App\Support\GoldLedger\ItemMetal;
use App\Support\GoldLedger\Ledger;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Documents written as raw rows (the way every legacy writer leaves them) and posted through
 * App\Services\GoldLedger\GoldLedger::sync() into the real ledger tables.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back;
 * the ledger tables are emptied inside it, so the shared dev ledger never leaks into a result:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/GoldLedger
 */
abstract class GoldLedgerTestCase extends TestCase
{
    protected int $branch = 1;

    protected int $party = 0;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        foreach ([...RebuildService::TABLES, 'tbl_ledger_run'] as $table) {
            DB::table($table)->delete();
        }
        GoldLedger::flush();

        $this->party = (int) DB::table('tbl_party')->insertGetId([
            'type' => 1, 'party_name' => 'Ledger test party '.uniqid(), 'currency' => 1, 'branch' => $this->branch,
            'metal_opening_balance' => 0, 'currency_opening_balance' => 0, 'metal_opening_creditdebit' => 1, 'currency_opening_creditdebit' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        GoldLedger::flush();

        parent::tearDown();
    }

    protected function goLive(): void
    {
        DB::table('tbl_ledger_run')->insert(['kind' => Ledger::RUN_GOLIVE, 'status' => Ledger::RUN_DONE, 'started_at' => now(), 'finished_at' => now()]);
        GoldLedger::flush();
    }

    protected function item(int $barcodeable = 2, int $metal = ItemMetal::GOLD, float $purity = 0.916, string $karat = '22'): int
    {
        return (int) DB::table('tbl_item')->insertGetId([
            'karat' => $karat, 'metal' => $metal, 'item_code' => 'LEDGERTEST'.uniqid(), 'description' => 'Ledger test item',
            'standard_purity' => $purity, 'actual_purity' => $purity, 'barcodeable' => $barcodeable, 'taxable' => 1,
        ]);
    }

    /** A barcode piece a document line brought in. */
    protected function piece(int $itemId, int $inType, int $refId, int $lineId, float $gweight, float $purity = 0.916, float $unitmaking = 0): int
    {
        $id = (int) DB::table('tbl_item_barcode')->insertGetId([
            'in_type' => $inType, 'in_ref_id' => $refId, 'in_ref_details_id' => $lineId,
            'out_type' => 0, 'out_ref_id' => 0, 'out_ref_details_id' => 0,
            'item_id' => $itemId, 'barcode' => '', 'description' => 'Ledger test piece', 'purity' => $purity,
            'gweight' => $gweight, 'gweighttag' => $gweight, 'remarks' => '', 'pweight' => $gweight * $purity,
            'unitmaking' => $unitmaking, 'branch' => $this->branch,
            'layaway' => 0, 'available' => 0, 'shopifyid' => 0, 'soldtoshopify' => 0, 'location' => 0,
        ]);
        DB::table('tbl_item_barcode')->where('id', $id)->update(['barcode' => 'LT'.sprintf('%08d', $id)]);

        return $id;
    }

    private function nextId(string $table): int
    {
        return (int) DB::table($table)->max('id') + 1;
    }

    /**
     * A line: [item, gweight, pweight, gold value, making, (barcode id | pieces gross list)].
     *
     * @param  list<array>  $lines
     */
    protected function bill(string $date, array $lines, bool $fix = true, int $hedge = 2, float $exchangerate = 1): int
    {
        $id = $this->nextId('tbl_bill');
        DB::table('tbl_bill')->insert([
            'id' => $id, 'billtype' => $fix ? 2 : 1, 'billhedgetype' => $hedge, 'billtax' => 2, 'billrefnumber' => '', 'metalozrate' => $fix ? 1 : 0,
            'metalgrate' => 0, 'metalexchangerate' => 1, 'date' => $date, 'party' => $this->party, 'currency' => 1, 'exchangerate' => $exchangerate,
            'totalquantity' => count($lines), 'totalgweight' => 0, 'totalpweight' => array_sum(array_column($lines, 2)),
            'subtotalmaking' => 0, 'totalmaking' => 0, 'subtotal' => 0, 'vat' => 0, 'roundoff' => 0, 'total' => 0,
            'purchaser' => 0, 'creator' => 0, 'branch' => $this->branch, 'created_at' => now(),
        ]);

        foreach ($lines as $line) {
            [$item, $gweight, $pweight, $gold, $making] = $line;
            $lineId = (int) DB::table('tbl_bill_details')->insertGetId([
                'bill_id' => $id, 'item_id' => $item, 'description' => '', 'purity' => $gweight > 0 ? $pweight / $gweight : 0, 'quantity' => 1,
                'gweight' => $gweight, 'pweight' => $pweight, 'unitmaking' => $gweight > 0 ? $making / $gweight : 0, 'totalmaking' => $making,
                'subtotal' => $gold + $making, 'vat' => 0, 'total' => $gold + $making, 'branch' => $this->branch,
            ]);
            foreach ($line[5] ?? [] as $pieceGross) {
                $this->piece($item, 1, $id, $lineId, $pieceGross, $gweight > 0 ? $pweight / $gweight : 0, $gweight > 0 ? $making / $gweight : 0);
            }
        }

        return $id;
    }

    /** @param list<array> $lines [item, gweight, pweight, gold value, making, barcode id] */
    protected function invoice(string $date, array $lines, bool $fix = true, int $hedge = 2): int
    {
        $id = $this->nextId('tbl_invoice');
        DB::table('tbl_invoice')->insert([
            'id' => $id, 'invoicetype' => $fix ? 2 : 1, 'invoicehedgetype' => $hedge, 'invoicetax' => 2, 'invoicerefnumber' => '', 'memo' => '',
            'invoiceterm' => 0, 'metalozrate' => $fix ? 1 : 0, 'metalgrate' => 0, 'metalexchangerate' => 1, 'date' => $date,
            'party' => $this->party, 'currency' => 1, 'exchangerate' => 1, 'totalquantity' => count($lines), 'totalgweight' => 0,
            'totalpweight' => array_sum(array_column($lines, 2)), 'subtotalmaking' => 0, 'totalmaking' => 0, 'subtotal' => 0, 'vat' => 0,
            'roundoff' => 0, 'total' => 0, 'credit' => 0, 'terms' => 0, 'salesman' => 0, 'paid' => 0, 'creator' => 0, 'branch' => $this->branch,
            'created_at' => now(),
        ]);
        $this->invoiceLines($id, $lines);

        return $id;
    }

    protected function invoiceLines(int $id, array $lines): void
    {
        foreach ($lines as $line) {
            [$item, $gweight, $pweight, $gold, $making] = $line;
            $barcodeId = $line[5] ?? 0;
            DB::table('tbl_invoice_details')->insert([
                'invoice_id' => $id, 'item_id' => $item, 'item_details_id' => $barcodeId, 'description' => '',
                'purity' => $gweight > 0 ? $pweight / $gweight : 0, 'quantity' => 1, 'gweight' => $gweight, 'pweight' => $pweight,
                'unitmaking' => $gweight > 0 ? $making / $gweight : 0, 'totalmaking' => $making, 'subtotal' => $gold + $making,
                'vat' => 0, 'total' => $gold + $making, 'branch' => $this->branch,
            ]);
            if ($barcodeId) {
                DB::table('tbl_item_barcode')->where('id', $barcodeId)->update(['available' => 1, 'out_type' => 2, 'out_ref_id' => $id]);
            }
        }
    }

    protected function fixing(string $date, int $type, float $pweight, float $amount, int $invoiceId = 0, int $billId = 0): int
    {
        return (int) DB::table('tbl_fix_metal')->insertGetId([
            'fixingrefnumber' => '', 'type' => $type, 'metalozrate' => 1, 'metalgrate' => 0, 'metalexchangerate' => 1, 'date' => $date,
            'party' => $this->party, 'currency' => 1, 'exchangerate' => 1, 'memo' => '', 'pweight' => $pweight, 'amount' => $amount,
            'invoice_id' => $invoiceId, 'bill_id' => $billId, 'branch' => $this->branch, 'creator' => 0, 'created_at' => now(),
        ]);
    }

    /** @param list<array> $lines [item, gweight, pweight, gold value, making, (returned pieces gross list)] */
    protected function salesReturn(string $date, array $lines, int $originalInvoice, bool $fix = true): int
    {
        $id = (int) DB::table('tbl_sales_return')->insertGetId([
            'salesreturntype' => $fix ? 2 : 1, 'salesreturntax' => 2, 'salesreturnrefnumber' => '', 'original_invoice_id' => $originalInvoice,
            'metalozrate' => $fix ? 1 : 0, 'metalgrate' => 0, 'metalexchangerate' => 1, 'date' => $date, 'party' => $this->party, 'currency' => 1,
            'exchangerate' => 1, 'totalquantity' => 0, 'totalgweight' => 0, 'totalpweight' => array_sum(array_column($lines, 2)),
            'subtotalmaking' => 0, 'totalmaking' => 0, 'subtotal' => 0, 'vat' => 0, 'roundoff' => 0, 'total' => 0, 'creator' => 0,
            'branch' => $this->branch, 'created_at' => now(),
        ]);

        foreach ($lines as $line) {
            [$item, $gweight, $pweight, $gold, $making] = $line;
            $lineId = (int) DB::table('tbl_sales_return_details')->insertGetId([
                'salesreturn_id' => $id, 'item_id' => $item, 'description' => '', 'purity' => $gweight > 0 ? $pweight / $gweight : 0,
                'quantity' => 1, 'gweight' => $gweight, 'pweight' => $pweight, 'unitmaking' => 0, 'totalmaking' => $making,
                'subtotal' => $gold + $making, 'vat' => 0, 'total' => $gold + $making, 'branch' => $this->branch,
            ]);
            foreach ($line[5] ?? [] as $pieceGross) {
                $this->piece($item, 7, $id, $lineId, $pieceGross, $gweight > 0 ? $pweight / $gweight : 0);
            }
        }

        return $id;
    }

    /** @param list<array> $lines [item, gweight, pweight, gold value, making, barcode id] */
    protected function purchaseReturn(string $date, array $lines, int $originalBill, bool $fix = true): int
    {
        $id = (int) DB::table('tbl_purchase_return')->insertGetId([
            'purchasereturntype' => $fix ? 2 : 1, 'purchasereturntax' => 2, 'purchasereturnrefnumber' => '', 'original_bill_id' => $originalBill,
            'metalozrate' => $fix ? 1 : 0, 'metalgrate' => 0, 'metalexchangerate' => 1, 'date' => $date, 'party' => $this->party, 'currency' => 1,
            'exchangerate' => 1, 'totalquantity' => 0, 'totalgweight' => 0, 'totalpweight' => 0, 'subtotalmaking' => 0, 'totalmaking' => 0,
            'subtotal' => 0, 'vat' => 0, 'roundoff' => 0, 'total' => 0, 'terms' => 0, 'paid' => 0, 'creator' => 0, 'branch' => $this->branch,
            'created_at' => now(),
        ]);

        foreach ($lines as $line) {
            [$item, $gweight, $pweight, $gold, $making] = $line;
            DB::table('tbl_purchase_return_details')->insert([
                'purchasereturn_id' => $id, 'item_id' => $item, 'item_details_id' => $line[5] ?? 0, 'description' => '',
                'purity' => $gweight > 0 ? $pweight / $gweight : 0, 'quantity' => 1, 'gweight' => $gweight, 'pweight' => $pweight,
                'unitmaking' => 0, 'totalmaking' => $making, 'subtotal' => $gold + $making, 'vat' => 0, 'total' => $gold + $making,
                'branch' => $this->branch,
            ]);
        }

        return $id;
    }

    /** @param list<array> $lines [item, gweight, pweight, making, (pieces gross list)] */
    protected function opening(string $date, array $lines, ?float $costPerPureGram = null): int
    {
        $id = (int) DB::table('tbl_opening')->insertGetId([
            'date' => $date, 'totalquantity' => 0, 'totalgweight' => 0, 'totalpweight' => 0, 'subtotalmaking' => 0, 'totalmaking' => 0,
            'cost_per_pure_gram' => $costPerPureGram, 'creator' => 0, 'branch' => $this->branch,
        ]);

        foreach ($lines as $line) {
            [$item, $gweight, $pweight, $making] = $line;
            $lineId = (int) DB::table('tbl_opening_details')->insertGetId([
                'opening_id' => $id, 'item_id' => $item, 'description' => '', 'purity' => $gweight > 0 ? $pweight / $gweight : 0, 'quantity' => 1,
                'gweight' => $gweight, 'pweight' => $pweight, 'unitmaking' => 0, 'totalmaking' => $making, 'branch' => $this->branch,
            ]);
            foreach ($line[4] ?? [] as $pieceGross) {
                $this->piece($item, 4, $id, $lineId, $pieceGross, $gweight > 0 ? $pweight / $gweight : 0);
            }
        }

        return $id;
    }

    protected function sync(string $type, int $id): void
    {
        GoldLedger::sync($type, $id);
    }

    protected function events(int $kind, ?string $type = null, ?int $id = null): array
    {
        return DB::table('tbl_ledger_event')->where('event_kind', $kind)->where('status', Ledger::ACTIVE)
            ->when($type !== null, fn ($q) => $q->where('source_type', $type)->where('source_id', $id))
            ->orderBy('id')->get()->all();
    }

    protected function obligationBalance(int $party): string
    {
        return Dec::str(DB::table('tbl_ledger_obligation')->where('party', $party)->where('status', Ledger::ACTIVE)->sum('qty'), 3);
    }

    protected function pieceBarcode(int $id): string
    {
        return (string) DB::table('tbl_item_barcode')->where('id', $id)->value('barcode');
    }

    protected function assertMoney(float|string $expected, mixed $actual, string $message = ''): void
    {
        $this->assertSame(Dec::str($expected, 2), Dec::str($actual, 2), $message);
    }

    /** The ids of the barcode pieces a bill line brought in. */
    protected function piecesOf(int $billId): array
    {
        return DB::table('tbl_item_barcode')->where('in_type', 1)->where('in_ref_id', $billId)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }
}
