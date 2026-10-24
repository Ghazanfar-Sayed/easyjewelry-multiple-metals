<?php

namespace Tests\Feature;

use App\Filament\Pages\Barcodes\BarcodeHistory;
use App\Filament\Resources\Barcodes\BarcodeResource;
use App\Filament\Resources\Barcodes\Support\BarcodeDocuments;
use App\Filament\Resources\Bills\Support\BillWriter;
use App\Filament\Support\BillMath;
use App\Models\User;
use App\Services\BarcodeHistoryService;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * App\Services\BarcodeHistoryService and the two pages on top of it (classic /barcodehistory,
 * Filament Barcodes\BarcodeHistory), plus the History buttons on the Metal Barcodes rows.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back
 * (phpunit.xml pins sqlite :memory:, so it must be bypassed):
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/BarcodeHistoryTest.php
 */
class BarcodeHistoryTest extends TestCase
{
    protected User $admin;

    protected int $itemId = 0;

    protected int $party = 0;

    protected string $code = '';

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->admin = User::query()->where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);

        $this->party = (int) DB::table('tbl_party')->min('id');
        $this->itemId = $this->item(1);
        $this->code = 'BH'.random_int(100000, 999999);
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    protected function item(int $barcodeable): int
    {
        return (int) DB::table('tbl_item')->insertGetId([
            'karat' => '22',
            'item_code' => 'BHTEST'.uniqid(),
            'description' => 'Barcode history test item',
            'standard_purity' => 0.916,
            'actual_purity' => 0.916,
            'barcodeable' => $barcodeable,
            'taxable' => 1,
        ]);
    }

    protected function piece(array $overrides): int
    {
        return (int) DB::table('tbl_item_barcode')->insertGetId(array_merge([
            'in_type' => 1, 'in_ref_id' => 0, 'in_ref_details_id' => 0,
            'out_type' => 0, 'out_ref_id' => 0, 'out_ref_details_id' => 0,
            'item_id' => $this->itemId,
            'barcode' => $this->code,
            'description' => 'Ring',
            'purity' => 0.916,
            'gweight' => 9.8,
            'gweighttag' => 9.8,
            'remarks' => '',
            'pweight' => 8.977,
            'unitmaking' => 8.5,
            'branch' => 1,
            'layaway' => 0, 'available' => 0, 'shopifyid' => 0, 'soldtoshopify' => 0, 'location' => 0,
        ], $overrides));
    }

    /** tbl_bill / tbl_invoice ids are not auto-increment (the legacy numbers them itself). */
    protected function insertNumbered(string $table, array $row): int
    {
        $id = (int) DB::table($table)->max('id') + 1;
        DB::table($table)->insert(['id' => $id] + $row);

        return $id;
    }

    /** @return array<int, string> the kinds in the order the history lists them */
    protected function kinds(?array $history): array
    {
        return array_column($history['events'] ?? [], 'kind');
    }

    /**
     * Bought in branch 1, moved, counted, revalued (draft), transferred to branch 2, put on
     * layaway, paid against and sold: one piece, two tbl_item_barcode rows, nine tables.
     *
     * @return array{a: int, b: int, bill: int, transfer: int, layaway: int, invoice: int}
     */
    protected function fullLife(): array
    {
        $bill = $this->insertNumbered('tbl_bill', [
            'billtype' => 2, 'billrefnumber' => 'BH-BILL-1', 'date' => '2026-01-05',
            'party' => $this->party, 'currency' => 1, 'branch' => 1, 'creator' => $this->admin->userid,
        ]);
        $billLine = (int) DB::table('tbl_bill_details')->insertGetId([
            'bill_id' => $bill, 'item_id' => $this->itemId, 'description' => 'Ring', 'unitmaking' => 8.5, 'branch' => 1,
        ]);

        $a = $this->piece(['in_type' => 1, 'in_ref_id' => $bill, 'in_ref_details_id' => $billLine]);

        $shelf = (int) DB::table('tbl_location')->insertGetId(['code' => 'BH-SHELF', 'description' => 'test']);
        DB::table('tbl_location_change')->insert([
            'date' => '2026-01-10', 'barcode' => (string) $a, 'from_location' => 0, 'to_location' => $shelf,
            'batch' => 900001, 'creator' => $this->admin->userid,
        ]);

        DB::table('tbl_metal_stocktaking')->insert([
            ['date' => '2026-01-15', 'availableitems' => '1,'.$a.',', 'missingitems' => '', 'branch' => 1, 'creator' => $this->admin->userid],
            ['date' => '2026-01-16', 'availableitems' => '', 'missingitems' => $a.',', 'branch' => 1, 'creator' => $this->admin->userid],
            // "<a>0," holds the digits of $a but not $a itself
            ['date' => '2026-01-17', 'availableitems' => ($a * 10).',', 'missingitems' => '', 'branch' => 1, 'creator' => $this->admin->userid],
        ]);

        $revaluation = (int) DB::table('tbl_metal_revaluation')->insertGetId([
            'reference' => 'RV-BH-1', 'date' => '2026-01-20', 'branch' => 1, 'status' => 1, 'creator' => $this->admin->userid,
        ]);
        DB::table('tbl_metal_revaluation_details')->insert([
            'revaluation_id' => $revaluation, 'item_id' => $this->itemId, 'item_details_id' => $a, 'barcodeable' => 1,
            'barcode' => $this->code, 'old_gweight' => 10, 'new_gweight' => 9.8, 'old_unitmaking' => 8.5, 'new_unitmaking' => 8.5,
            'reason' => 'scale check', 'branch' => 1,
        ]);

        // TransferMetal::transfer(): the source row goes out (out_type 5), a copy arrives (in_type 5)
        $transfer = (int) DB::table('tbl_transfer_metal')->insertGetId([
            'date' => '2026-02-01', 'type' => 1, 'item_id' => $this->itemId, 'item_details_id' => $a,
            'from_branch' => 1, 'to_branch' => 2, 'quantity' => 1, 'gweight' => 9.8, 'creator' => $this->admin->userid,
        ]);
        DB::table('tbl_item_barcode')->where('id', $a)->update(['out_type' => 5, 'out_ref_id' => $transfer, 'available' => 1]);
        $b = $this->piece(['in_type' => 5, 'in_ref_id' => $transfer, 'in_ref_details_id' => $transfer, 'branch' => 2]);

        // same day as the transfer, on the copy: must be listed after it
        DB::table('tbl_location_change')->insert([
            'date' => '2026-02-01', 'barcode' => (string) $b, 'from_location' => 0, 'to_location' => $shelf,
            'batch' => 900002, 'creator' => $this->admin->userid,
        ]);

        $layaway = (int) DB::table('tbl_layaway')->insertGetId([
            'party' => $this->party, 'date' => '2026-02-10', 'item_details_id' => $b, 'price' => 2000, 'branch' => 2, 'creator' => $this->admin->userid,
        ]);
        DB::table('tbl_transaction_currency')->insert([
            'transactionrefnumber' => 'BH-PAY-1', 'date' => '2026-02-12', 'party' => $this->party, 'currency' => 1,
            'amount' => 500, 'layawayidpaid' => $layaway, 'branch' => 2, 'creator' => $this->admin->userid,
        ]);

        $invoice = $this->insertNumbered('tbl_invoice', [
            'invoicerefnumber' => 'BH-INV-1', 'date' => '2026-02-20', 'party' => $this->party, 'currency' => 1,
            'branch' => 2, 'creator' => $this->admin->userid,
        ]);
        DB::table('tbl_invoice_details')->insert([
            'invoice_id' => $invoice, 'item_id' => $this->itemId, 'item_details_id' => $b, 'description' => 'Ring',
            'gweight' => 9.8, 'totalmaking' => 120, 'total' => 2500, 'branch' => 2,
        ]);
        DB::table('tbl_item_barcode')->where('id', $b)->update(['out_type' => 2, 'out_ref_id' => $invoice, 'available' => 1]);

        // a non-barcoded line keeps the ITEM id in item_details_id: one that happens to equal $b is not this piece
        $other = $this->insertNumbered('tbl_invoice', ['invoicerefnumber' => 'BH-INV-NOISE', 'date' => '2026-02-21', 'party' => $this->party, 'branch' => 2]);
        DB::table('tbl_invoice_details')->insert([
            'invoice_id' => $other, 'item_id' => $this->item(2), 'item_details_id' => $b, 'description' => 'Chain', 'gweight' => 5, 'branch' => 2,
        ]);

        return compact('a', 'b', 'bill', 'transfer', 'layaway', 'invoice');
    }

    public function test_it_follows_the_piece_through_every_table_in_order(): void
    {
        $ids = $this->fullLife();

        $history = app(BarcodeHistoryService::class)->history($this->code);

        $this->assertSame([
            'purchase', 'location', 'stocktaking', 'stocktaking_missing', 'revaluation',
            'transfer', 'location', 'layaway', 'layaway_payment', 'invoice',
        ], $this->kinds($history));

        $events = $history['events'];

        $this->assertSame('bill', $events[0]['doc']);
        $this->assertSame($ids['bill'], $events[0]['doc_id']);
        $this->assertSame('BH-BILL-1', $events[0]['reference']);
        $this->assertSame('05/Jan/2026', $events[0]['date_display']);
        $this->assertStringContainsString('Unit making 8.50', $events[0]['details']);

        $this->assertSame('Unspecified → BH-SHELF', $events[1]['details']);
        $this->assertSame('Metal Revaluation (draft)', $events[4]['label']);
        $this->assertStringContainsString('G.Weight 10.000 → 9.800 g', $events[4]['details']);

        $this->assertSame('Main Branch → Branch 2', explode(' · ', $events[5]['details'])[0]);
        $this->assertSame($ids['b'], $events[6]['piece_id']);
        $this->assertSame($ids['layaway'], $events[8]['doc_id']);
        $this->assertStringContainsString('Amount 500.00', $events[8]['details']);

        $this->assertSame($ids['invoice'], $events[9]['doc_id']);
        $this->assertSame('Branch 2', $events[9]['branch']);
        $this->assertStringContainsString('Total 2,500.00', $events[9]['details']);

        $this->assertSame('Out: Metal Invoice #'.$ids['invoice'], $history['summary']['status']);
        $this->assertSame('Branch 2', $history['summary']['branch']);
        $this->assertSame(2, $history['summary']['rows']);
    }

    /**
     * Every bill form creates in_type 1 barcodes and tbl_bill keeps no retail / wholesale flag
     * (billtype is Unfix 1 / Fix 2), so the links must open a retail purchase as well.
     */
    public static function purchases(): array
    {
        return [
            'classic retail enterbill, Unfix' => ['classic', 1],
            'classic retail enterbill, Fix' => ['classic', 2],
            'panel retail Create Bill, Unfix' => [BillMath::RETAIL, 1],
            'panel retail Create Bill, Fix' => [BillMath::RETAIL, 2],
            'panel Create Bill Wholesale, Fix' => [BillMath::WHOLESALE, 2],
        ];
    }

    /** A purchase of one barcoded piece through the real entry path; returns the bill id. */
    protected function purchase(string $form, int $billtype, string $ref): int
    {
        if ($form === 'classic') {
            $billId = (int) DB::table('tbl_bill')->max('id') + 1;

            // the fields enterbill.blade.php posts for one barcodeable line with one piece
            $this->post('/enterbill?branch=1', [
                'saveenterbill' => 1, 'billnumber' => $billId, 'enterbillbranch' => 1,
                'billtype' => $billtype, 'billhedgetype' => 2, 'billtax' => 2, 'billrefnumber' => $ref,
                'metalozrate' => 2400, 'metalgrate' => 0, 'metalexchangerate' => 3.6725,
                'date' => date('d/m/Y'), 'party' => $this->party, 'currency' => 1, 'exchangerateenterbill' => 1,
                'billpurchaser' => 0, 'roundingamount' => 0,
                'totalquantityshow' => 1, 'totalgweightshow' => 9.8, 'totalpweightshow' => 8.977,
                'subtotalamountshow' => 3000, 'vatamountshow' => 0, 'totalamountshow' => 3000,
                'item_id' => [$this->itemId], 'productdesc' => ['Ring'], 'productpurity' => [0.916], 'productqty' => [1],
                'productgweight' => [9.8], 'productpweight' => [8.977], 'productunitmaking' => [12.24], 'producttotalmaking' => [120],
                'productsubtotal' => [3000], 'productvat' => [0], 'producttotal' => [3000], 'productbarcodeable' => [1],
                'dproductid' => [$this->itemId], 'countrowtypes' => [0], 'dgweight' => [9.8], 'dgweighttag' => [9.8],
                'dremarks' => [''], 'dlocation' => [0],
            ])->assertRedirect();

            return $billId;
        }

        // CreateBill / CreateBillWholesale: mutateFormDataBeforeCreate() + handleRecordCreation()
        $data = BillWriter::normalize([
            'branch' => 1, 'billtype' => $billtype, 'billhedgetype' => 2, 'billtax' => 2, 'billrefnumber' => $ref,
            'metalozrate' => 2400, 'metalgrate' => 0, 'metalexchangerate' => 3.6725, 'date' => date('d/m/Y'),
            'party' => $this->party, 'currency' => 1, 'exchangerate' => 1, 'purchaser' => 0, 'roundoff' => 0, 'payments' => [],
            'details' => [[
                'item_id' => $this->itemId, 'description' => 'Ring', 'purity' => 0.916, 'quantity' => 1, 'gweight' => 9.8,
                'taxable' => 1, 'subtotal' => 3000, 'totalmaking' => 120, 'barcodeable' => 1,
                'pieces' => [['dbarcode' => 'NEW', 'dgweight' => 9.8, 'dgweighttag' => 9.8, 'dremarks' => '', 'dlocation' => 0]],
            ]],
        ], $form, 'create');

        return BillWriter::create($data, (int) $this->admin->userid)['id'];
    }

    #[DataProvider('purchases')]
    public function test_the_in_id_link_and_the_history_open_every_kind_of_purchase(string $form, int $billtype): void
    {
        $ref = 'BH-'.strtoupper($form).'-'.$billtype;
        $billId = $this->purchase($form, $billtype, $ref);

        $piece = DB::table('tbl_item_barcode')->where('in_type', 1)->where('in_ref_id', $billId)->first();
        $this->assertNotNull($piece, 'the purchase created no barcode');
        $this->assertSame($billtype, (int) DB::table('tbl_bill')->where('id', $billId)->value('billtype'));

        // Metal Barcodes list: the "In ID" cell links to the bill ...
        $link = BarcodeDocuments::inUrl($piece->in_type, $piece->in_ref_id);
        $this->get(BarcodeResource::getUrl('index'))->assertOk()->assertSee(e($link), false);

        // ... and the bill opens there, with this piece among its pieces
        $this->get($link)->assertOk()->assertSee('#'.$billId)->assertSee($ref)->assertSee((string) $piece->barcode);

        // Barcode History links the purchase to the same page, and the classic one to the classic view
        $purchase = app(BarcodeHistoryService::class)->history((string) $piece->barcode)['events'][0];
        $this->assertSame('purchase', $purchase['kind']);
        $this->assertSame($link, BarcodeHistory::documentUrl($purchase));
        $this->get(BarcodeHistory::getUrl(['barcode' => $piece->barcode]))->assertOk()->assertSee(e($link), false);

        $classic = BarcodeHistoryService::classicUrl($purchase);
        $this->get('/barcodehistory?barcode='.$piece->barcode)->assertOk()->assertSee($classic, false);
        $this->get($classic)->assertOk()->assertSee($ref, false);
    }

    public function test_exchange_out_and_purchase_return_and_the_barcodeable_guard(): void
    {
        $opening = (int) DB::table('tbl_opening')->insertGetId(['date' => '2026-03-01', 'branch' => 1, 'creator' => $this->admin->userid]);
        $c = $this->piece(['in_type' => 4, 'in_ref_id' => $opening]);

        $exchange = (int) DB::table('tbl_exchange_metal')->insertGetId(['date' => '2026-03-05', 'party' => $this->party, 'branch' => 1, 'creator' => $this->admin->userid]);
        DB::table('tbl_exchange_metal_details')->insert([
            // type 2 ("To") lines create barcodes, they never take this one out
            ['exchange_metal_id' => $exchange, 'item_id' => $this->itemId, 'item_details_id' => $c, 'type' => 2, 'gweight' => 9.8, 'branch' => 1],
            ['exchange_metal_id' => $exchange, 'item_id' => $this->itemId, 'item_details_id' => $c, 'type' => 1, 'gweight' => 9.8, 'branch' => 1],
        ]);

        $return = (int) DB::table('tbl_purchase_return')->insertGetId([
            'purchasereturnrefnumber' => 'BH-PR-1', 'date' => '2026-03-09', 'party' => $this->party, 'currency' => 1, 'branch' => 1, 'creator' => $this->admin->userid,
        ]);
        DB::table('tbl_purchase_return_details')->insert([
            'purchasereturn_id' => $return, 'item_id' => $this->itemId, 'item_details_id' => $c, 'gweight' => 9.8, 'total' => 900, 'branch' => 1,
        ]);
        DB::table('tbl_item_barcode')->where('id', $c)->update(['out_type' => 6, 'out_ref_id' => $return, 'available' => 1]);

        $history = app(BarcodeHistoryService::class)->history($this->code);

        $this->assertSame(['opening', 'exchange_out', 'purchase_return'], $this->kinds($history));
        $this->assertSame('BH-PR-1', $history['events'][2]['reference']);
        $this->assertSame('Out: Metal Purchase Return #'.$return, $history['summary']['status']);
    }

    public function test_a_branch_user_needs_one_row_of_the_piece_in_their_branch(): void
    {
        $this->fullLife();

        $branchUser = User::query()->where('role', 1)->firstOrFail();

        $branchUser->branch = 3;
        $this->actingAs($branchUser);
        $this->assertNull(app(BarcodeHistoryService::class)->history($this->code));

        // the copy is in branch 2: the whole chain shows, including the purchase in branch 1
        $branchUser->branch = 2;
        $this->actingAs($branchUser);
        $this->assertSame('purchase', $this->kinds(app(BarcodeHistoryService::class)->history($this->code))[0]);
    }

    public function test_unknown_or_blank_barcodes_give_no_history(): void
    {
        $this->assertNull(app(BarcodeHistoryService::class)->history('NO-SUCH-BARCODE-'.uniqid()));
        $this->assertNull(app(BarcodeHistoryService::class)->history('   '));
    }

    public function test_both_pages_render_the_history_and_the_lists_link_to_it(): void
    {
        $ids = $this->fullLife();

        $this->get('/barcodehistory?barcode='.$this->code)
            ->assertOk()
            ->assertSee('Barcode History — '.$this->code)
            ->assertSee('Metal Transfer')
            ->assertSee('BH-INV-1')
            ->assertSee(url('/viewinvoice?id='.$ids['invoice']), false)
            ->assertDontSee('BH-INV-NOISE');

        // the legacy ?id= of one row opens the same piece
        $this->get('/barcodehistory?id='.$ids['a'])->assertOk()->assertSee('BH-INV-1');
        $this->get('/barcodehistory?barcode=NO-SUCH-'.uniqid())->assertOk()->assertSee('was found in your branch');
        $this->get('/barcodehistory')->assertOk()->assertSee('Scan or type a barcode');

        $this->get(BarcodeHistory::getUrl(['barcode' => $this->code]))
            ->assertOk()
            ->assertSee('Barcode History — '.$this->code)
            ->assertSee('Layaway Payment')
            ->assertSee('BH-INV-1');

        $this->get('/viewbarcodes?type=1')
            ->assertOk()
            ->assertSee(url('/barcodehistory?barcode='.$this->code), false);

        $this->get(BarcodeResource::getUrl('unavailable'))
            ->assertOk()
            ->assertSee(e(BarcodeHistory::getUrl(['barcode' => $this->code])), false);
    }
}
