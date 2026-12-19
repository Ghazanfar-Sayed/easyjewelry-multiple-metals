<?php

namespace Tests\Feature;

use App\Filament\Resources\Bills\Pages\CreateBill;
use App\Filament\Resources\Bills\Pages\EditBill;
use App\Filament\Resources\Bills\Pages\ViewBill;
use App\Filament\Resources\Bills\Support\BillWriter;
use App\Filament\Support\BillMath;
use App\Models\User;
use App\Services\Deletion\LegacyDeleter;
use App\Services\SiteConfig;
use App\Support\BalanceCache;
use App\Support\ClosingDate;
use App\Support\HedgeFixing;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\PostedDocument;
use App\Support\VoidRegister;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Stones on purchase bills (App\Support\Stones, App\Support\BillStones): Stone Wt / Stone Rate / Stone Value on the
 * lines of the panel's Create / Edit Bill and the Classic enterbill post, the gold on the net weight, the stones apart
 * from the making and untaxed, each barcoded piece with its own stones, the non-barcode stone stock moved
 * (App\Support\StoneStock), a hedged bill's fixing on the metal value only, and the prints' stone columns.
 *
 * Runs against the development MySQL database (.env) inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/StonesBillTest.php
 */
class StonesBillTest extends TestCase
{
    use InsertsLegacyRows;

    private const OUNCE = 2000;

    private User $admin;

    private int $branch;

    /** @var array<string, int> gold (non-barcode), piece (barcodeable) */
    private array $item = [];

    private int $party;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->admin = User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        DB::table('tbl_config')->where('id', 1)->update(['vat_rate' => 5, 'amount_accuracy' => 2, 'weight_accuracy' => 3, 'closing_date' => null]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        DB::table('tbl_vat_return')->delete();
        $this->refreshCaches();

        // one branch of Gold only: the create page opens straight on the form
        $this->branch = (int) DB::table('tbl_branch')->where('id', '<=', 4)->orderBy('id')->value('id');
        DB::table('tbl_branch_metal_type')->where('branch_id', $this->branch)->delete();
        DB::table('tbl_branch_metal_type')->insert(['branch_id' => $this->branch, 'metal_type_id' => Metal::GOLD]);

        $line = ['standard_purity' => 0.92, 'actual_purity' => 0.92, 'taxable' => 1, 'karat' => '', 'metal_type_id' => Metal::GOLD];
        $this->item = [
            'gold' => $this->row('tbl_item', ['item_code' => 'SBT-GOLD-'.uniqid(), 'description' => 'SBT gold', 'barcodeable' => 2] + $line),
            'piece' => $this->row('tbl_item', ['item_code' => 'SBT-PIECE-'.uniqid(), 'description' => 'SBT piece', 'barcodeable' => 1] + $line),
        ];
        $this->row('tbl_item_nonbarcode', ['item_id' => $this->item['gold'], 'branch' => $this->branch, 'rem_qty' => 0, 'rem_gweight' => 0, 'rem_pweight' => 0,
            'rem_stone_weight' => 0, 'rem_stone_value' => 0]);

        $this->party = $this->row('tbl_party', ['party_name' => 'SBT Supplier '.uniqid(), 'type' => 2, 'contact_number' => 'SBT-'.uniqid(),
            'currency' => 1, 'branch' => $this->branch, 'country' => 'AE']);

        Metal::flush();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        Metal::flush();
        BalanceCache::flush();
        $this->refreshCaches();
        VoidRegister::setReason(null);

        parent::tearDown();
    }

    private function refreshCaches(): void
    {
        app(SiteConfig::class)->refresh();
        ClosingDate::instance()->refresh();
        ClosingDate::instance()->refreshFiled();
        PostedDocument::forget();
        LegacyAccess::flush();
    }

    public function test_a_retail_fix_bill_with_stones_values_the_gold_on_the_net_weight_and_keeps_the_stones_untaxed(): void
    {
        // 100 g with 5 g of stones at 50 / g bought for 20,000: the gold is 95 g × 0.92 = 87.4 pure g
        $component = Livewire::withQueryParams(['branch' => $this->branch, 'metal' => Metal::GOLD])->test(CreateBill::class)
            ->set('data.party', $this->party)->set('data.billtype', HedgeFixing::FIX)->set('data.billhedgetype', HedgeFixing::WITHOUT)->set('data.billtax', 1)
            ->set('data.billrefnumber', 'SBT-'.uniqid())->set('data.karatrates', false)->set('data.metalozrate', self::OUNCE)
            ->set('data.details', ['a' => $this->line('gold', 20000)])->set('data.payments', [])
            ->set('data.details.a.stone_weight', 5)
            ->set('data.details.a.stone_rate', 50);

        $metal = BillMath::metalValue(87.4, self::OUNCE, 1, true);
        $making = round(20000 - $metal - 250, 2);
        $component->assertSet('data.details.a.stone_value', 250.0)
            ->assertSet('data.details.a.pweight', 87.4)
            ->assertSet('data.details.a.totalmaking', $making)
            ->assertSet('data.details.a.vat', round((20000 - 250) * 0.05, 2))
            ->assertSee('Total Stone Value');

        // more stones than the gross weight are refused on the line
        $component->set('data.details.a.stone_weight', 101)->call('create')->assertHasErrors(['data.details.a.stone_weight']);
        $component->set('data.details.a.stone_weight', 5)->call('create')->assertHasNoErrors();

        $bill = DB::table('tbl_bill')->where('party', $this->party)->orderByDesc('id')->first();
        $detail = DB::table('tbl_bill_details')->where('bill_id', $bill->id)->first();
        $this->assertEqualsWithDelta(100, (float) $detail->gweight, 0.0005);
        $this->assertEqualsWithDelta(87.4, (float) $detail->pweight, 0.0005);
        $this->assertEqualsWithDelta(5, (float) $detail->stone_weight, 0.0005);
        $this->assertEqualsWithDelta(50, (float) $detail->stone_rate, 0.000001);
        $this->assertEqualsWithDelta(250, (float) $detail->stone_value, 0.005);
        $this->assertEqualsWithDelta($making, (float) $detail->totalmaking, 0.005);
        $this->assertEqualsWithDelta(987.5, (float) $detail->vat, 0.005);

        $this->assertEqualsWithDelta(5, (float) $bill->totalstoneweight, 0.0005);
        $this->assertEqualsWithDelta(250, (float) $bill->totalstonevalue, 0.005);
        $this->assertEqualsWithDelta(87.4, (float) $bill->totalpweight, 0.0005);
        $this->assertEqualsWithDelta(987.5, (float) $bill->vat, 0.005);
        // the header total making: the making with its VAT, plus the stones (App\Support\MakingVat)
        $this->assertEqualsWithDelta($making, (float) $bill->subtotalmaking, 0.005);
        $this->assertEqualsWithDelta($making * 1.05 + 250, (float) $bill->totalmaking, 0.01);
        // the non-barcode stock takes the stones at their cost
        $this->assertStock(5, 250);

        // the view shows the stones only on a bill that has some
        Livewire::test(ViewBill::class, ['record' => $bill->id])->assertSee('Stone Wt')->assertSee('Total Stone Value');
        $plain = BillWriter::create($this->panelBill(['a' => $this->line('gold', 20000)]), (int) $this->admin->userid)['id'];
        Livewire::test(ViewBill::class, ['record' => $plain])->assertDontSee('Stone Wt')->assertDontSee('Total Stone Value');
    }

    public function test_each_barcoded_piece_keeps_its_own_stones_and_they_add_up_to_the_line(): void
    {
        // 20 g in two pieces with 2 g of stones at 100 / g: 1.5 g in the first, 0.5 g in the second
        $line = ['stone_weight' => 2, 'stone_rate' => 100, 'quantity' => 2, 'gweight' => 20, 'pieces' => [
            'p1' => $this->piece(12, 1.5),
            'p2' => $this->piece(8, 0.5),
        ]] + $this->line('piece', 5000);
        $id = BillWriter::create($this->panelBill(['a' => $line]), (int) $this->admin->userid)['id'];

        $pieces = DB::table('tbl_item_barcode')->where('in_type', 1)->where('in_ref_id', $id)->orderBy('id')->get();
        $this->assertCount(2, $pieces);
        $this->assertEqualsWithDelta(1.5, (float) $pieces[0]->stone_weight, 0.0005);
        $this->assertEqualsWithDelta(150, (float) $pieces[0]->stone_value, 0.005);
        $this->assertEqualsWithDelta((12 - 1.5) * 0.92, (float) $pieces[0]->pweight, 0.0005);
        $this->assertEqualsWithDelta(0.5, (float) $pieces[1]->stone_weight, 0.0005);
        $this->assertEqualsWithDelta(50, (float) $pieces[1]->stone_value, 0.005);

        // the edit form brings each piece's stones back
        $edit = Livewire::test(EditBill::class, ['record' => $id]);
        $loaded = collect($edit->get('data.details'))->first();
        $this->assertEqualsWithDelta(2, (float) $loaded['stone_weight'], 0.0005);
        $this->assertSame([1.5, 0.5], array_values(array_map(fn ($piece) => (float) $piece['dstoneweight'], $loaded['pieces'])));

        // a one-piece line without piece stones gives the piece the line's
        $single = BillWriter::create($this->panelBill(['a' => ['stone_weight' => 3, 'stone_rate' => 100, 'pieces' => ['p1' => $this->piece(10, null)]] + $this->line('piece', 5000)]),
            (int) $this->admin->userid)['id'];
        $piece = DB::table('tbl_item_barcode')->where('in_type', 1)->where('in_ref_id', $single)->first();
        $this->assertEqualsWithDelta(3, (float) $piece->stone_weight, 0.0005);
        $this->assertEqualsWithDelta(300, (float) $piece->stone_value, 0.005);
        $this->assertEqualsWithDelta(7 * 0.92, (float) $piece->pweight, 0.0005);

        // pieces whose stones do not add up to the line's are refused
        $this->expectException(ValidationException::class);
        $line['pieces']['p2'] = $this->piece(8, 0.2);
        BillWriter::create($this->panelBill(['a' => $line]), (int) $this->admin->userid);
    }

    public function test_an_edit_moves_the_stone_stock_and_a_void_takes_it_out(): void
    {
        $id = BillWriter::create($this->panelBill(['a' => ['stone_weight' => 5, 'stone_rate' => 50] + $this->line('gold', 20000)]), (int) $this->admin->userid)['id'];
        $this->assertStock(5, 250);

        $edit = Livewire::test(EditBill::class, ['record' => $id]);
        $key = array_key_first($edit->get('data.details'));
        $edit->assertSet('data.details.'.$key.'.stone_weight', 5.0)
            ->set('data.details.'.$key.'.stone_weight', 2)
            ->assertSet('data.details.'.$key.'.stone_value', 100.0)
            ->call('save')->assertHasNoErrors();
        // the 5 g went out with the old line, the edited line brought 2 g in
        $this->assertStock(2, 100);
        $this->assertEqualsWithDelta(2, (float) DB::table('tbl_bill')->where('id', $id)->value('totalstoneweight'), 0.0005);

        // a void (or delete: the same reversal, LegacyDeleter::reverseBillStock()) takes them out again
        VoidRegister::setReason('Stones test');
        app(LegacyDeleter::class)->voidNow(LegacyDeleter::BILL, $id, (int) $this->admin->userid);
        $this->assertStock(0, 0);
    }

    public function test_the_classic_enterbill_post_stores_the_stones_worked_out_on_the_server(): void
    {
        $billId = (int) DB::table('tbl_bill')->max('id') + 1;
        $metal = BillMath::metalValue(87.4, self::OUNCE, 1, true);
        $making = round(20000 - $metal - 250, 2);

        $this->post('/enterbill?branch='.$this->branch, [
            'saveenterbill' => 1, 'billnumber' => $billId, 'enterbillbranch' => $this->branch, 'billmetal' => Metal::GOLD,
            'billtype' => HedgeFixing::FIX, 'billhedgetype' => HedgeFixing::WITHOUT, 'billtax' => 1, 'billrefnumber' => 'SBT-C-'.uniqid(),
            'metalozrate' => self::OUNCE, 'metalgrate' => 0, 'metalexchangerate' => 3.6725,
            'date' => date('d/m/Y'), 'party' => $this->party, 'currency' => 1, 'exchangerateenterbill' => 1,
            'billpurchaser' => 0, 'roundingamount' => 0,
            'totalquantityshow' => 2, 'totalgweightshow' => 110, 'totalpweightshow' => 101.2,
            'subtotalamountshow' => 25000, 'vatamountshow' => 0, 'totalamountshow' => 25000,
            'item_id' => [$this->item['gold'], $this->item['piece']], 'productdesc' => ['Chain', 'Ring'], 'productpurity' => [0.92, 0.92], 'productqty' => [1, 1],
            // the browser's pure weight (gross × purity) and stone value are worked out again on the server
            'productgweight' => [100, 10], 'productpweight' => [92, 9.2], 'productunitmaking' => [0, 0], 'producttotalmaking' => [$making, 100],
            'productstoneweight' => [5, 2], 'productstonerate' => [50, 100], 'productstonevalue' => [999, 999],
            'productsubtotal' => [20000, 5000], 'productvat' => [0, 0], 'producttotal' => [20000, 5000], 'productbarcodeable' => [2, 1],
            // the one piece of the ring line carries no stone weight: it takes the line's
            'dproductid' => [$this->item['piece']], 'countrowtypes' => [1], 'dgweight' => [10], 'dgweighttag' => [10], 'dstoneweight' => [''],
            'dremarks' => [''], 'dlocation' => [0],
        ])->assertRedirect();

        $bill = DB::table('tbl_bill')->where('id', $billId)->first();
        $this->assertNotNull($bill, 'the Classic post saved no bill');
        $details = DB::table('tbl_bill_details')->where('bill_id', $billId)->orderBy('id')->get();
        $this->assertEqualsWithDelta(87.4, (float) $details[0]->pweight, 0.0005);
        $this->assertEqualsWithDelta(5, (float) $details[0]->stone_weight, 0.0005);
        $this->assertEqualsWithDelta(50, (float) $details[0]->stone_rate, 0.000001);
        $this->assertEqualsWithDelta(250, (float) $details[0]->stone_value, 0.005);
        // VAT never on the stones
        $this->assertEqualsWithDelta((20000 - 250) * 0.05, (float) $details[0]->vat, 0.005);
        $this->assertEqualsWithDelta(200, (float) $details[1]->stone_value, 0.005);

        $this->assertEqualsWithDelta(7, (float) $bill->totalstoneweight, 0.0005);
        $this->assertEqualsWithDelta(450, (float) $bill->totalstonevalue, 0.005);
        $this->assertEqualsWithDelta(87.4 + 8 * 0.92, (float) $bill->totalpweight, 0.0005);
        $this->assertEqualsWithDelta(($making + 100) * 1.05 + 450, (float) $bill->totalmaking, 0.01);
        $this->assertStock(5, 250);

        $piece = DB::table('tbl_item_barcode')->where('in_type', 1)->where('in_ref_id', $billId)->first();
        $this->assertEqualsWithDelta(2, (float) $piece->stone_weight, 0.0005);
        $this->assertEqualsWithDelta(200, (float) $piece->stone_value, 0.005);
        $this->assertEqualsWithDelta(8 * 0.92, (float) $piece->pweight, 0.0005);

        // the Classic pages carry the stone fields, the edit / view pages the saved ones
        $this->get('/enterbill?branch='.$this->branch.'&metal='.Metal::GOLD)->assertOk()->assertSee('name="productstoneweight[]"', false);
        $this->get('/enterbillwholesale?branch='.$this->branch.'&metal='.Metal::GOLD)->assertOk()->assertSee('name="productstonerate[]"', false);
        foreach (['editbill', 'editbillwholesale', 'viewbill', 'viewbillwholesale'] as $page) {
            $this->get('/'.$page.'?id='.$billId)->assertOk()->assertSee("'.pstoneweight').set(5)", false)->assertSee('window.ejPieceStones = {"'.$piece->id.'":2}', false);
        }

        // pieces whose stones do not add up to their line's are refused
        $this->post('/enterbill?branch='.$this->branch, ['saveenterbill' => 1, 'billnumber' => $billId + 1, 'enterbillbranch' => $this->branch, 'billmetal' => Metal::GOLD,
            'billtype' => HedgeFixing::FIX, 'billhedgetype' => HedgeFixing::WITHOUT, 'billtax' => 2, 'billrefnumber' => 'SBT-C-'.uniqid(),
            'metalozrate' => self::OUNCE, 'metalgrate' => 0, 'metalexchangerate' => 3.6725, 'date' => date('d/m/Y'), 'party' => $this->party, 'currency' => 1,
            'exchangerateenterbill' => 1, 'billpurchaser' => 0, 'roundingamount' => 0,
            'item_id' => [$this->item['piece']], 'productdesc' => ['Ring'], 'productpurity' => [0.92], 'productqty' => [2], 'productgweight' => [20], 'productpweight' => [0],
            'productunitmaking' => [0], 'producttotalmaking' => [100], 'productstoneweight' => [2], 'productstonerate' => [100],
            'productsubtotal' => [5000], 'productvat' => [0], 'producttotal' => [5000], 'productbarcodeable' => [1],
            'dproductid' => [$this->item['piece'], $this->item['piece']], 'countrowtypes' => [0, 0], 'dgweight' => [12, 8], 'dgweighttag' => [12, 8],
            'dstoneweight' => [1.5, 0.2], 'dremarks' => ['', ''], 'dlocation' => [0, 0],
        ])->assertRedirect()->assertSessionHas('swal', fn (array $swal) => str_contains($swal['text'], 'must add up to the line\'s stone weight'));
        $this->assertNull(DB::table('tbl_bill')->where('id', $billId + 1)->first());
    }

    public function test_a_hedged_bill_fixes_the_metal_value_only_and_its_prints_show_the_stones(): void
    {
        $id = BillWriter::create($this->panelBill(['a' => ['stone_weight' => 5, 'stone_rate' => 50] + $this->line('gold', 20000)], [
            'billtype' => HedgeFixing::UNFIX, 'billhedgetype' => HedgeFixing::HEDGE, 'billtax' => 1,
        ]), (int) $this->admin->userid)['id'];

        $metal = BillMath::metalValue(87.4, self::OUNCE, 1, true);
        $making = 20000 - $metal - 250;
        $bill = DB::table('tbl_bill')->where('id', $id)->first();
        // VAT on the making only; the supplier is owed the making, its VAT and the stones in money
        $this->assertEqualsWithDelta($making * 0.05, (float) $bill->vat, 0.01);
        $this->assertEqualsWithDelta($making * 1.05 + 250, (float) $bill->totalmaking, 0.01);

        $fixing = DB::table('tbl_fix_metal')->where('bill_id', $id)->first();
        $this->assertNotNull($fixing);
        $this->assertEqualsWithDelta($metal, (float) $fixing->amount, 0.01);
        $this->assertEqualsWithDelta(87.4, (float) $fixing->pweight, 0.0005);

        // the bill print carries the stone columns, its hedge voucher the stones apart from the fixing
        $this->get(route('admin.print.bill', ['id' => $id]))->assertOk()->assertSee('Stone Weight')->assertSee('Stone Value')
            ->assertSee('data-hedge-voucher-stones', false);
        $this->get(route('admin.print.bill', ['id' => $id, 'layout' => 'wholesale']))->assertOk()->assertSee('Total Stone Value');
        $this->get(route('admin.print.bill.hedge-voucher', ['id' => $id]))->assertOk()->assertSee('data-hedge-voucher-stones', false)
            ->assertSee('95.000');

        // a bill without stones prints as before
        $plain = BillWriter::create($this->panelBill(['a' => $this->line('gold', 20000)]), (int) $this->admin->userid)['id'];
        $this->get(route('admin.print.bill', ['id' => $plain]))->assertOk()->assertDontSee('Stone Weight');
    }

    // ------------------------------------------------------------------ helpers

    /** @return array<string, mixed> a line of the form state: 100 g at 0.92 of one item */
    private function line(string $item, float $subtotal): array
    {
        return [
            'item_id' => $this->item[$item], 'description' => 'SBT line', 'purity' => 0.92, 'quantity' => 1, 'gweight' => 100,
            'taxable' => 1, 'karat' => '', 'subtotal' => $subtotal, 'totalmaking' => 0, 'barcodeable' => $item === 'piece' ? 1 : 2,
            'indetailsid' => null, 'tid' => 0, 'pieces' => [],
        ];
    }

    /** @return array<string, mixed> a new barcoded piece */
    private function piece(float $gweight, ?float $stoneWeight): array
    {
        return ['did' => null, 'dbarcode' => 'NEW', 'dgweight' => $gweight, 'dgweighttag' => $gweight, 'dstoneweight' => $stoneWeight, 'dremarks' => '', 'dlocation' => 0, 'dnotavailable' => ''];
    }

    /**
     * Filament form state of a Fix bill, normalized as the create page saves it.
     *
     * @param  array<string, array<string, mixed>>  $details
     * @param  array<string, mixed>  $header
     * @return array<string, mixed>
     */
    private function panelBill(array $details, array $header = []): array
    {
        return BillWriter::normalize($header + [
            'branch' => $this->branch, 'metal_type_id' => Metal::GOLD, 'billtype' => HedgeFixing::FIX, 'billhedgetype' => HedgeFixing::WITHOUT, 'billtax' => 1,
            'billrefnumber' => 'SBT-'.uniqid(), 'karatrates' => false, 'metalozrate' => self::OUNCE, 'metalgrate' => 0, 'metalexchangerate' => 3.6725,
            'date' => date('d/m/Y'), 'party' => $this->party, 'currency' => 1, 'exchangerate' => 1, 'purchaser' => (int) $this->admin->userid, 'roundoff' => 0, 'payments' => [],
            'details' => $details,
        ], BillMath::RETAIL, 'create');
    }

    private function assertStock(float $weight, float $value): void
    {
        $row = DB::table('tbl_item_nonbarcode')->where('item_id', $this->item['gold'])->where('branch', $this->branch)->first();
        $this->assertEqualsWithDelta($weight, (float) $row->rem_stone_weight, 0.0005, 'stone weight in stock');
        $this->assertEqualsWithDelta($value, (float) $row->rem_stone_value, 0.005, 'stone value in stock');
    }
}
