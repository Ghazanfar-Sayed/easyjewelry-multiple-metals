<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\PurityDifference as PurityDifferencePage;
use App\Filament\Pages\Reports\TrialBalance;
use App\Filament\Resources\Bills\Pages\CreateBill;
use App\Filament\Resources\Bills\Pages\EditBill;
use App\Filament\Resources\Bills\Pages\ViewBill;
use App\Filament\Resources\Bills\Support\BillWriter;
use App\Filament\Resources\PurchaseReturns\Pages\CreatePurchaseReturn;
use App\Filament\Resources\PurchaseReturns\Pages\ViewPurchaseReturn;
use App\Filament\Resources\PurchaseReturns\PurchaseReturnWriter;
use App\Filament\Support\BillMath;
use App\Filament\Support\ItemDetailsAction;
use App\Filament\Support\ReturnItemPicker;
use App\Models\User;
use App\Services\BillAuditService;
use App\Services\Deletion\LegacyDeleter;
use App\Services\MetalLedgerService;
use App\Services\PurityDifferenceReport;
use App\Services\SiteConfig;
use App\Services\StockLedgerService;
use App\Services\TradingProfitService;
use App\Services\TrialBalanceService;
use App\Support\BalanceCache;
use App\Support\ClosingDate;
use App\Support\Fifo\NonBarcodeMovements;
use App\Support\HedgeFixing;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\PostedDocument;
use App\Support\PurityDifference;
use App\Support\VoidRegister;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Purity Difference on purchases and their returns (App\Support\PurityDifference, user 2026-12-26): an item of
 * standard purity 0.880 bought at 0.890. Of 100 g net the supplier is owed 89 pure g, the stock gets 88, and the 1 g
 * is the Purity Difference: grams on every purchase, money too on a Fix one, taken back by a purchase return.
 *
 * On a branch of its own. Runs against the development MySQL database (.env) inside a transaction that is always
 * rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/PurityDifferenceTest.php
 */
class PurityDifferenceTest extends TestCase
{
    use InsertsLegacyRows;

    private const OUNCE = 2000;

    private const STANDARD = 0.88;

    private const ACTUAL = 0.89;

    private const MODAL = 'mountedActions.0.data.';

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

        DB::table('tbl_config')->where('id', 1)->update(['vat_rate' => 5, 'amount_accuracy' => 2, 'weight_accuracy' => 3, 'closing_date' => null, 'classic_ui' => 1]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        DB::table('tbl_vat_return')->delete();
        $this->refreshCaches();

        $this->branch = $this->row('tbl_branch', ['name' => 'PDT Branch']);
        DB::table('tbl_branch_metal_type')->insert(['branch_id' => $this->branch, 'metal_type_id' => Metal::GOLD]);

        $line = ['standard_purity' => self::STANDARD, 'actual_purity' => self::STANDARD, 'taxable' => 1, 'karat' => '', 'metal_type_id' => Metal::GOLD];
        $this->item = [
            'gold' => $this->row('tbl_item', ['item_code' => 'PDT-GOLD-'.uniqid(), 'description' => 'PDT gold', 'barcodeable' => 2] + $line),
            'piece' => $this->row('tbl_item', ['item_code' => 'PDT-PIECE-'.uniqid(), 'description' => 'PDT piece', 'barcodeable' => 1] + $line),
        ];
        $this->row('tbl_item_nonbarcode', ['item_id' => $this->item['gold'], 'branch' => $this->branch]);
        $this->party = $this->row('tbl_party', ['party_name' => 'PDT Supplier '.uniqid(), 'type' => 2, 'contact_number' => 'PDT-'.uniqid(),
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

    // ------------------------------------------------------------------ the rule

    public function test_the_difference_is_the_actual_less_the_standard_pure_weight(): void
    {
        $line = ['purity' => 0.89, 'gweight' => 105, 'stone_weight' => 5, 'pweight' => 89, 'subtotal' => 36100, 'totalmaking' => 250, 'stone_value' => 250];

        // 400 / g on a Fix line, no money on an Unfix one
        $this->assertSame(['standard_purity' => 0.88, 'purity_diff' => 1.0, 'purity_diff_value' => 400.0], PurityDifference::line($line, 0.88, true));
        $this->assertSame(['standard_purity' => 0.88, 'purity_diff' => 1.0, 'purity_diff_value' => 0.0], PurityDifference::line($line, 0.88, false));
        // bought under the standard: a gain
        $this->assertSame(-1.0, PurityDifference::line(['purity' => 0.87, 'pweight' => 87] + $line, 0.88, false)['purity_diff']);
        // an item without a standard purity has no difference
        $this->assertSame(['standard_purity' => 0.0, 'purity_diff' => 0.0, 'purity_diff_value' => 0.0], PurityDifference::line($line, 0, true));
        // the forms round 0.9167 to 0.917: one and the same purity
        $this->assertSame(0.0, PurityDifference::line(['purity' => 0.917, 'gweight' => 1000, 'pweight' => 917], 0.9167, true)['purity_diff']);
        $this->assertSame(['0.880', '0.9167'], [PurityDifference::format(0.88), PurityDifference::format(0.9167)]);
    }

    // ------------------------------------------------------------------ purchases

    public function test_an_unfix_purchase_owes_the_actual_grams_and_stocks_the_standard_ones(): void
    {
        $component = Livewire::withQueryParams(['branch' => $this->branch, 'metal' => Metal::GOLD])->test(CreateBill::class)
            ->set('data.party', $this->party)->set('data.billtype', HedgeFixing::UNFIX)->set('data.billhedgetype', HedgeFixing::WITHOUT)->set('data.billtax', 1)
            ->set('data.billrefnumber', 'PDT-'.uniqid())->set('data.karatrates', false)->set('data.metalozrate', self::OUNCE)
            ->set('data.details', ['a' => $this->line('gold', 500)])->set('data.payments', [])
            ->set('data.details.a.gweight', 100)
            ->assertSet('data.details.a.pweight', 89.0)
            ->assertSee('Standard 0.880 · difference 1.000 g')
            ->call('create')->assertHasNoErrors();
        $this->assertNotNull($component);

        $bill = DB::table('tbl_bill')->where('party', $this->party)->first();
        $this->assertFigures([89, 1, 0], [$bill->totalpweight, $bill->totalpuritydiff, $bill->totalpuritydiffvalue]);
        $detail = DB::table('tbl_bill_details')->where('bill_id', $bill->id)->first();
        $this->assertFigures([0.89, 89, 0.88, 1, 0], [$detail->purity, $detail->pweight, $detail->standard_purity, $detail->purity_diff, $detail->purity_diff_value]);

        // the supplier 89 g, the stock 88 g, and every reader of the stock agrees
        $this->assertEqualsWithDelta(-89, fetchpartbal($this->party)[1], 0.0005);
        $this->assertStock(88);

        // the metal sheet: 88 in stock, 89 on the party's account, the 1 g between them in its own column
        $sheet = app(MetalLedgerService::class)->build(Metal::GOLD, null, '2099-12-31', $this->branch);
        $this->assertCount(1, $sheet['rows']);
        $this->assertFigures([88, 89, 1, 1], [$sheet['rows'][0]['physical'], $sheet['rows'][0]['party_amount'], $sheet['rows'][0]['purity'], $sheet['purity_difference']['closing']]);
        $this->assertTrue($sheet['purity_difference']['shown']);

        // no money: the trial balance has no such line, the P&L the grams only
        $this->assertArrayNotHasKey(PurityDifference::LABEL, $this->trialBalance());
        $this->assertFigures([-1, 0], array_slice(array_values($this->pnl()['purity_difference']), 1));
    }

    public function test_a_fix_purchase_moves_the_price_of_the_difference_out_of_the_purchases(): void
    {
        $id = $this->bill(['a' => $this->line('gold', 30000)], ['billtax' => 1]);

        $metal = BillMath::metalValue(89, self::OUNCE, 1, true);
        $value = round($metal / 89, 2);
        $bill = DB::table('tbl_bill')->where('id', $id)->first();
        $this->assertFigures([89, 1, $value], [$bill->totalpweight, $bill->totalpuritydiff, $bill->totalpuritydiffvalue]);
        // the bill itself is what it was: the supplier is owed 30,000 + VAT
        $this->assertFigures([30000, 31500], [$bill->subtotal, $bill->total]);
        $this->assertStock(88);

        $lines = $this->trialBalance();
        $this->assertEqualsWithDelta($value, $lines[PurityDifference::LABEL]['debit'], 0.01);
        $this->assertSame('5045', $lines[PurityDifference::LABEL]['code']);
        $this->assertEqualsWithDelta($metal - $value, $lines['Purchases — Metal']['debit'], 0.011);

        // the P&L: the purchase at the standard weight, the difference on its own, the net profit as before (−30,000)
        $pnl = $this->pnl();
        $this->assertSame(1, $pnl['purity_difference']['documents']);
        $this->assertFigures([-1, -$value], [$pnl['purity_difference']['pure'], $pnl['purity_difference']['amount']]);
        $this->assertEqualsWithDelta(-$metal, $pnl['net_profit'], 0.01, 'the metal of the bill, whole');

        // FIFO: 88 g in stock at the price of 88 g
        $movement = collect(NonBarcodeMovements::all())->firstWhere('itemId', $this->item['gold']);
        $this->assertFigures([88, 30000 - $value], [$movement->pweight, $movement->value]);
    }

    public function test_metal_bought_under_the_standard_is_a_gain(): void
    {
        $this->bill(['a' => ['purity' => 0.87] + $this->line('gold', 30000)]);

        $value = round(BillMath::metalValue(87, self::OUNCE, 1, true) / 87, 2);
        $this->assertStock(88);
        $this->assertEqualsWithDelta($value, $this->trialBalance()[PurityDifference::LABEL]['credit'], 0.01);
        $this->assertFigures([1, $value], [$this->pnl()['purity_difference']['pure'], $this->pnl()['purity_difference']['amount']]);
    }

    public function test_barcoded_pieces_are_held_at_the_standard_purity(): void
    {
        $id = $this->bill(['a' => ['quantity' => 2, 'pieces' => ['p1' => $this->piece(60), 'p2' => $this->piece(40)]] + $this->line('piece', 30000)]);

        $pieces = DB::table('tbl_item_barcode')->where('in_type', BillWriter::IN_TYPE)->where('in_ref_id', $id)->orderBy('id')->get();
        $this->assertFigures([0.88, 52.8, 0.88, 35.2], [$pieces[0]->purity, $pieces[0]->pweight, $pieces[1]->purity, $pieces[1]->pweight]);
        $this->assertEqualsWithDelta(89, (float) DB::table('tbl_bill')->where('id', $id)->value('totalpweight'), 0.0005);
    }

    public function test_a_hedged_purchase_fixes_the_actual_weight(): void
    {
        $id = $this->bill(['a' => $this->line('gold', 30000)], ['billtype' => HedgeFixing::UNFIX, 'billhedgetype' => HedgeFixing::HEDGE]);

        $this->assertEqualsWithDelta(89, (float) DB::table('tbl_fix_metal')->where('bill_id', $id)->value('pweight'), 0.0005);
        $this->assertFigures([1, 0], [DB::table('tbl_bill')->where('id', $id)->value('totalpuritydiff'), DB::table('tbl_bill')->where('id', $id)->value('totalpuritydiffvalue')]);
        $this->assertStock(88);
        $this->trialBalance(); // balanced
    }

    public function test_a_line_typed_at_the_standard_purity_has_no_difference(): void
    {
        $this->bill(['a' => ['purity' => self::STANDARD] + $this->line('gold', 30000)]);

        $this->assertStock(88);
        $this->assertArrayNotHasKey(PurityDifference::LABEL, $this->trialBalance());
        $this->assertSame(0, $this->pnl()['purity_difference']['documents']);
        $this->assertFalse(app(MetalLedgerService::class)->build(Metal::GOLD, null, '2099-12-31', $this->branch)['purity_difference']['shown']);
    }

    public function test_an_edit_works_the_difference_out_again_and_keeps_the_standard_of_sold_pieces(): void
    {
        $id = $this->bill(['a' => $this->line('gold', 30000), 'b' => ['gweight' => 50, 'pieces' => ['p1' => $this->piece(50)]] + $this->line('piece', 15000)]);
        $this->assertEqualsWithDelta(1.5, (float) DB::table('tbl_bill')->where('id', $id)->value('totalpuritydiff'), 0.0005);

        // the piece is sold and both items get another standard purity
        DB::table('tbl_item_barcode')->where('in_type', BillWriter::IN_TYPE)->where('in_ref_id', $id)->update(['available' => 1]);
        DB::table('tbl_item')->whereIn('id', $this->item)->update(['standard_purity' => 0.885]);
        $standards = PurityDifference::billStandards(array_values($this->item), $id);
        $this->assertFigures([0.885, 0.88], [$standards[$this->item['gold']], $standards[$this->item['piece']]]);

        DB::table('tbl_item_barcode')->where('in_type', BillWriter::IN_TYPE)->where('in_ref_id', $id)->update(['available' => 0]);
        $before = BillAuditService::captureState($id);
        $edit = Livewire::test(EditBill::class, ['record' => $id]);
        $key = array_key_first($edit->get('data.details'));
        $edit->assertSet('data.details.'.$key.'.standard_purity', 0.885)
            ->set('data.details.'.$key.'.purity', 0.875)
            ->call('save')->assertHasNoErrors();

        // gold: 87.5 bought, 88.5 in stock; the piece 44.5 bought, 44.25 in stock
        $this->assertFigures([-1, 0.25], DB::table('tbl_bill_details')->where('bill_id', $id)->orderBy('id')->pluck('purity_diff')->all());
        $this->assertEqualsWithDelta(-0.75, (float) DB::table('tbl_bill')->where('id', $id)->value('totalpuritydiff'), 0.0005);
        $this->assertStock(88.5);

        // the audit log says what it was and what it became; a snapshot from before the feature is not compared
        $after = BillAuditService::captureState($id);
        $changes = array_column(array_filter(BillAuditService::diff($before, $after), fn (array $change): bool => str_ends_with($change['field'], 'Purity difference')), 'after');
        $this->assertSame(['-1.000', '0.250'], $changes);
        $before['lines'] = array_map(fn (array $line): array => array_diff_key($line, ['purity_diff' => 0]), $before['lines']);
        $this->assertStringNotContainsString('Purity difference', json_encode(BillAuditService::diff($before, $after)));
    }

    public function test_a_voided_and_a_deleted_purchase_take_the_standard_grams_out_of_the_stock(): void
    {
        $voided = $this->bill(['a' => $this->line('gold', 30000)]);
        $deleted = $this->bill(['a' => $this->line('gold', 30000)]);
        $this->assertStock(176);

        VoidRegister::setReason('Purity test');
        app(LegacyDeleter::class)->voidNow(LegacyDeleter::BILL, $voided, (int) $this->admin->userid);
        $this->assertStock(88);
        $this->assertSame(1, $this->pnl()['purity_difference']['documents']);

        VoidRegister::setReason('Purity test');
        app(LegacyDeleter::class)->delete(LegacyDeleter::BILL, $deleted, (int) $this->admin->userid);
        $this->assertStock(0);
        $this->assertArrayNotHasKey(PurityDifference::LABEL, $this->trialBalance());
        $this->assertSame([], $this->report()['rows']);
    }

    // ------------------------------------------------------------------ purchase returns

    public function test_a_purchase_return_takes_the_difference_back(): void
    {
        $id = $this->bill(['a' => $this->line('gold', 30000), 'b' => ['gweight' => 50, 'pieces' => ['p1' => $this->piece(50)]] + $this->line('piece', 15000)]);
        $barcode = (int) DB::table('tbl_item_barcode')->where('in_type', BillWriter::IN_TYPE)->where('in_ref_id', $id)->value('id');

        // the piece is offered at the purity it was bought at, not the one it is held at
        $this->assertFigures([0.89, 44.5], array_values(PurityDifference::purchased(DB::table('tbl_item_barcode')->where('id', $barcode)->first())));

        $data = PurchaseReturnWriter::recompute([
            'branch' => $this->branch, 'party' => $this->party, 'date' => date('Y-m-d'), 'currency' => 1, 'exchangerate' => 1, 'original_bill_id' => $id,
            'purchasereturntype' => 2, 'purchasereturntax' => 2, 'reason' => 'Other', 'metalozrate' => self::OUNCE, 'metalgrate' => 0, 'metalexchangerate' => 3.674, 'roundoff' => 0,
            'details' => [
                'a' => $this->returnLine('gold', ReturnItemPicker::encodeNonBarcode($this->item['gold']), 100),
                'b' => $this->returnLine('piece', ReturnItemPicker::encodeBarcode($barcode), 50),
            ],
        ], false);
        $return = PurchaseReturnWriter::create($data);

        $lines = DB::table('tbl_purchase_return_details')->where('purchasereturn_id', $return->getKey())->orderBy('id')->get();
        $this->assertFigures([89, 0.88, 1, 44.5, 0.88, 0.5], [$lines[0]->pweight, $lines[0]->standard_purity, $lines[0]->purity_diff,
            $lines[1]->pweight, $lines[1]->standard_purity, $lines[1]->purity_diff]);
        $header = DB::table('tbl_purchase_return')->where('id', $return->getKey())->first();
        $this->assertEqualsWithDelta(1.5, (float) $header->totalpuritydiff, 0.0005);
        $this->assertGreaterThan(0, (float) $header->totalpuritydiffvalue);

        // everything bought went back: no stock, no grams of difference left
        $this->assertStock(0);
        $this->assertEqualsWithDelta(0, $this->pnl()['purity_difference']['pure'], 0.0005);
        $this->assertEqualsWithDelta(0, $this->pnl()['purity_difference']['amount'], 0.02);
        $this->trialBalance(); // balanced
        $this->assertEqualsWithDelta(0, app(MetalLedgerService::class)->build(Metal::GOLD, null, '2099-12-31', $this->branch)['purity_difference']['closing'], 0.0005);

        // its own page shows what it takes back; deleting it brings the standard grams back into the stock
        Livewire::test(ViewPurchaseReturn::class, ['record' => $return->getKey()])->assertSee('Purity Difference taken back')->assertSee('0.880');
        $this->get('/viewpurchasereturn?id='.$return->getKey())->assertOk()->assertSee('Purity Difference taken back');
        VoidRegister::setReason('Purity test');
        app(LegacyDeleter::class)->delete(LegacyDeleter::PURCHASE_RETURN, (int) $return->getKey(), (int) $this->admin->userid);
        $this->assertStock(88);
        $this->assertSame(0, (int) DB::table('tbl_item_barcode')->where('id', $barcode)->value('available'));
    }

    public function test_the_return_forms_offer_a_piece_at_the_purity_it_was_bought_at(): void
    {
        $id = $this->bill(['b' => ['gweight' => 50, 'pieces' => ['p1' => $this->piece(50)]] + $this->line('piece', 15000)]);
        $barcode = (int) DB::table('tbl_item_barcode')->where('in_type', BillWriter::IN_TYPE)->where('in_ref_id', $id)->value('id');

        $component = Livewire::withQueryParams(['branch' => $this->branch, 'metal' => Metal::GOLD])->test(CreatePurchaseReturn::class);
        $key = array_key_first($component->get('data.details'));
        $component->set('data.details.'.$key.'.item_details', ReturnItemPicker::encodeBarcode($barcode));
        $this->assertFigures([0.89, 44.5], [$component->get('data.details.'.$key.'.purity'), $component->get('data.details.'.$key.'.pweight')]);

        $this->get('/enterpurchasereturn?branch='.$this->branch.'&metal='.Metal::GOLD)->assertOk()->assertSee("data['purchase_purity']", false);
    }

    // ------------------------------------------------------------------ Classic

    public function test_the_classic_posts_store_the_difference_worked_out_on_the_server(): void
    {
        foreach (['enterbill' => 'saveenterbill', 'enterbill1' => 'saveenterbill', 'enterbillwholesale' => 'saveenterbillwholesale'] as $page => $button) {
            $id = (int) DB::table('tbl_bill')->max('id') + 1;
            $this->post('/'.$page.'?branch='.$this->branch, [$button => 1, 'saveenterbill' => 1] + $this->classicBill($id))->assertRedirect();

            $bill = DB::table('tbl_bill')->where('id', $id)->first();
            $this->assertNotNull($bill, $page.' saved no bill');
            $this->assertFigures([97.9, 1.1], [$bill->totalpweight, $bill->totalpuritydiff], $page);
            $this->assertGreaterThan(0, (float) $bill->totalpuritydiffvalue, $page);
            $this->assertFigures([1, 0.1], DB::table('tbl_bill_details')->where('bill_id', $id)->orderBy('id')->pluck('purity_diff')->all(), $page);
            $piece = DB::table('tbl_item_barcode')->where('in_type', BillWriter::IN_TYPE)->where('in_ref_id', $id)->first();
            $this->assertFigures([0.88, 8.8], [$piece->purity, $piece->pweight], $page);
        }
        $this->assertStock(3 * 88);

        // an edit takes the old line out and the new one in at the standard purity: 0.870 on the retail page, 0.900 on the wholesale one
        foreach (['editbill' => [0.87, -1, -0.1], 'editbillwholesale' => [0.9, 2, 0.2]] as $page => [$purity, $gold, $ring]) {
            $this->post('/'.$page.'?id='.$id, ['productpurity' => [$purity, $purity], 'productpweight' => [100 * $purity, 10 * $purity], 'totalpweightshow' => 110 * $purity, 'saveeditbill' => 1,
                'editbillbranch' => $this->branch, 'exchangerateeditbill' => 1] + $this->classicBill($id))->assertRedirect();
            $this->assertFigures([$gold, $ring], DB::table('tbl_bill_details')->where('bill_id', $id)->orderBy('id')->pluck('purity_diff')->all(), $page);
            $this->assertFigures([110 * $purity, $gold + $ring], array_values((array) DB::table('tbl_bill')->where('id', $id)->first(['totalpweight', 'totalpuritydiff'])), $page);
            $this->assertFigures([0.88, 8.8], array_values((array) DB::table('tbl_item_barcode')->where('in_type', BillWriter::IN_TYPE)->where('in_ref_id', $id)->first(['purity', 'pweight'])), $page);
            $this->assertStock(3 * 88);
        }
        $this->trialBalance(); // balanced

        // the pages: the pop-up's purities on the entry and edit pages, the difference on the view pages
        $query = '?branch='.$this->branch.'&metal='.Metal::GOLD;
        foreach (['/enterbill'.$query, '/enterbill1'.$query, '/enterbillwholesale'.$query, '/editbill?id='.$id, '/editbillwholesale?id='.$id] as $url) {
            $this->get($url)->assertOk()->assertSee('Standard Pure Wt.')->assertSee('Purity Diff.')->assertSee('class="pstandardpurity"', false);
        }
        foreach (['viewbill', 'viewbillwholesale'] as $page) {
            $this->get('/'.$page.'?id='.$id)->assertOk()->assertSee('id="puritydifference"', false)->assertSee('99.000')->assertSee('2.200');
        }
        // an invoice has no such rows
        $this->get('/createinvoice'.$query)->assertOk()->assertDontSee('Standard Pure Wt.');
    }

    public function test_a_classic_purchase_return_takes_it_back(): void
    {
        $id = $this->bill(['a' => $this->line('gold', 30000)]);
        $form = [
            'original_bill_id' => $id, 'party' => $this->party, 'currency' => 1, 'date' => date('d/m/Y'), 'purchasereturntype' => 1, 'purchasereturntax' => 2,
            'purchasereturnmetal' => Metal::GOLD, 'purchasereturnrefnumber' => 'PDT-'.uniqid(), 'reason' => 'Other', 'metalozrate' => self::OUNCE, 'metalgrate' => 0,
            'metalexchangerate' => 3.674, 'item_id' => [$this->item['gold']], 'productdetailsid' => [0], 'productdesc' => ['PDT gold'], 'productpurity' => [0.89],
            'productqty' => [1], 'productgweight' => [40], 'productpweight' => [35.6], 'productunitmaking' => [0], 'producttotalmaking' => [10], 'productsubtotal' => [10],
            'productvat' => [0], 'producttotal' => [10], 'productbarcodeable' => [2],
            // what a browser might send for them is not read
            'productpuritydiff' => [99], 'productstandardpurity' => [0.5],
        ];
        $this->post('/enterpurchasereturn?branch='.$this->branch, $form + ['savecreatepurchasereturn' => '', 'createpurchasereturnbranch' => $this->branch,
            'exchangeratecreatepurchasereturn' => 1])->assertRedirect();

        $line = DB::table('tbl_purchase_return_details as d')->join('tbl_purchase_return as h', 'h.id', '=', 'd.purchasereturn_id')->where('h.party', $this->party)->first();
        $this->assertNotNull($line, 'the Classic post saved no purchase return');
        $this->assertFigures([35.6, 0.88, 0.4, 0, 0.4], [$line->pweight, $line->standard_purity, $line->purity_diff, $line->purity_diff_value, $line->totalpuritydiff]);
        $this->assertStock(88 - 35.2);

        // the edit: 50 g instead of 40 g
        $this->post('/editpurchasereturn?id='.$line->purchasereturn_id, ['productgweight' => [50], 'productpweight' => [44.5], 'saveeditpurchasereturn' => '',
            'editpurchasereturnbranch' => $this->branch, 'exchangerateeditpurchasereturn' => 1] + $form)->assertRedirect();
        $line = DB::table('tbl_purchase_return_details')->where('purchasereturn_id', $line->purchasereturn_id)->first();
        $this->assertFigures([44.5, 0.5], [$line->pweight, $line->purity_diff]);
        $this->assertStock(44);
    }

    // ------------------------------------------------------------------ the pop-up, the pages and the report

    public function test_the_item_details_pop_up_shows_both_purities_and_the_difference(): void
    {
        $component = Livewire::withQueryParams(['branch' => $this->branch, 'metal' => Metal::GOLD])->test(CreateBill::class)
            ->set('data.party', $this->party)->set('data.billtype', HedgeFixing::FIX)->set('data.karatrates', false)->set('data.metalozrate', self::OUNCE)
            ->set('data.details', ['a' => $this->line('gold', 30000)]);
        $value = round(BillMath::metalValue(89, self::OUNCE, 1, true) / 89, 2);

        $component->mountAction(TestAction::make(ItemDetailsAction::NAME)->schemaComponent('details')->arguments(['item' => 'a']))
            ->assertSet(self::MODAL.'standard_purity', '0.880')
            ->assertSet(self::MODAL.'purity_difference', '0.010')
            ->set(self::MODAL.'purity', 0.89)
            ->assertSet(self::MODAL.'standard_pweight', '88.000')
            ->assertSet(self::MODAL.'pweight', 89.0)
            ->assertSet(self::MODAL.'purity_diff', '1.000')
            ->assertSet(self::MODAL.'purity_diff_value', number_format($value, 2))
            ->set(self::MODAL.'purity', 0.88)
            ->assertSet(self::MODAL.'purity_diff', '0.000')
            ->callMountedAction()->assertHasNoActionErrors();
        $component->assertSet('data.details.a.purity', 0.88);
    }

    public function test_the_report_lists_the_lines_behind_the_trial_balance(): void
    {
        $fix = $this->bill(['a' => $this->line('gold', 30000)]);
        $unfix = $this->bill(['a' => ['gweight' => 200] + $this->line('gold', 500)], ['billtype' => HedgeFixing::UNFIX]);
        $this->bill(['a' => ['purity' => self::STANDARD] + $this->line('gold', 30000)]); // no difference, not listed
        $value = (float) DB::table('tbl_bill')->where('id', $fix)->value('totalpuritydiffvalue');

        $report = $this->report();
        $this->assertSame([$fix, $unfix], array_column($report['rows'], 'doc_id'));
        $this->assertFigures([300, 264, 267, 3, $value], array_values($report['grand']));
        $this->assertEqualsWithDelta($this->trialBalance()[PurityDifference::LABEL]['debit'], $report['grand']['amount'], 0.005);
        $this->assertSame([], app(PurityDifferenceReport::class)->build('2001-01-01', '2001-12-31', $this->branch)['rows']);

        $query = '?period=today&branch='.$this->branch;
        $this->get('/puritydifference'.$query)->assertOk()->assertSee('viewbillwholesale?id='.$fix, false)->assertSee('267.000')->assertSee('GRAND TOTAL');
        $page = Livewire::test(PurityDifferencePage::class, ['filters' => ['period' => 'today', 'branch' => $this->branch]])
            ->assertOk()->assertSee('267.000')->assertSee('GRAND TOTAL')->assertSee('Purchase — Unfix');
        $page->set('filters.period', 'last_month')->assertSee('No purchase with a purity difference in this period');

        // the trial balance line opens it, the bill's page shows its own lines
        Livewire::test(ViewBill::class, ['record' => $fix])->assertSee('Purity Difference')->assertSee('88.000');
        Livewire::test(TrialBalance::class)->set('filters.branch', $this->branch)->assertSee('/admin/reports/purity-difference?', false);
        $this->get('/trialbalance?branch='.$this->branch)->assertOk()->assertSee('/puritydifference?', false);
        $this->get('/tradingprofitandloss?period=today&branch='.$this->branch)->assertOk()->assertSee('Purity Difference');
    }

    public function test_the_report_needs_the_purchase_report_permission(): void
    {
        $role = $this->row('tbl_role', ['name' => 'PDT role '.uniqid()]);
        $user = User::query()->findOrFail($this->row('tbl_user', ['useremail' => 'pdt'.uniqid().'@example.com', 'username' => 'PDT', 'role' => $role, 'branch' => $this->branch, 'deleted' => 0]));
        LegacyAccess::flush();
        $this->actingAs($user);

        $this->assertFalse(PurityDifferencePage::canAccess());
    }

    // ------------------------------------------------------------------ helpers

    /** Save a Fix, tax-free bill (Classic writes the same figures: test_the_classic_posts_…). */
    private function bill(array $details, array $header = []): int
    {
        return (int) BillWriter::create(BillWriter::normalize($header + [
            'branch' => $this->branch, 'metal_type_id' => Metal::GOLD, 'billtype' => HedgeFixing::FIX, 'billhedgetype' => HedgeFixing::WITHOUT, 'billtax' => 2,
            'billrefnumber' => 'PDT-'.uniqid(), 'karatrates' => false, 'metalozrate' => self::OUNCE, 'metalgrate' => 0, 'metalexchangerate' => 3.6725,
            'date' => date('d/m/Y'), 'party' => $this->party, 'currency' => 1, 'exchangerate' => 1, 'purchaser' => (int) $this->admin->userid, 'roundoff' => 0,
            'payments' => [], 'details' => $details,
        ], BillMath::RETAIL, 'create'), (int) $this->admin->userid)['id'];
    }

    /** @return array<string, mixed> a line of the form state: 100 g of one item bought at 0.890 */
    private function line(string $item, float $subtotal): array
    {
        return [
            'item_id' => $this->item[$item], 'description' => 'PDT line', 'purity' => self::ACTUAL, 'quantity' => 1, 'gweight' => 100, 'pweight' => 89,
            'taxable' => 1, 'karat' => '', 'subtotal' => $subtotal, 'totalmaking' => 0, 'barcodeable' => $item === 'piece' ? 1 : 2,
            'indetailsid' => null, 'tid' => 0, 'pieces' => [],
        ];
    }

    /** @return array<string, mixed> */
    private function returnLine(string $item, string $pick, float $gweight): array
    {
        return ['item_details' => $pick, 'item_id' => $this->item[$item], 'description' => 'PDT return', 'purity' => self::ACTUAL, 'quantity' => 1, 'gweight' => $gweight,
            'totalmaking' => 0, 'taxable' => 1, 'karat' => '', 'barcodeable' => $item === 'piece' ? 1 : 2];
    }

    /** @return array<string, mixed> a new barcoded piece */
    private function piece(float $gweight): array
    {
        return ['did' => null, 'dbarcode' => 'NEW', 'dgweight' => $gweight, 'dgweighttag' => $gweight, 'dstoneweight' => null, 'dremarks' => '', 'dlocation' => 0, 'dnotavailable' => ''];
    }

    /** @return array<string, mixed> 100 g of gold and one piece of 10 g, both at 0.890 */
    private function classicBill(int $id): array
    {
        return [
            'billnumber' => $id, 'enterbillbranch' => $this->branch, 'billmetal' => Metal::GOLD, 'billtype' => HedgeFixing::FIX, 'billhedgetype' => HedgeFixing::WITHOUT,
            'billtax' => 2, 'billrefnumber' => 'PDT-C-'.uniqid(), 'metalozrate' => self::OUNCE, 'metalgrate' => 0, 'metalexchangerate' => 3.6725,
            'date' => date('d/m/Y'), 'party' => $this->party, 'currency' => 1, 'exchangerateenterbill' => 1, 'billpurchaser' => 0, 'roundingamount' => 0,
            'totalquantityshow' => 2, 'totalgweightshow' => 110, 'totalpweightshow' => 97.9, 'subtotalamountshow' => 33000, 'vatamountshow' => 0, 'totalamountshow' => 33000,
            'item_id' => [$this->item['gold'], $this->item['piece']], 'productdesc' => ['Chain', 'Ring'], 'productpurity' => [0.89, 0.89], 'productqty' => [1, 1],
            'productgweight' => [100, 10], 'productpweight' => [89, 8.9], 'productunitmaking' => [0, 0], 'producttotalmaking' => [500, 100],
            'productstoneweight' => [0, 0], 'productstonerate' => [0, 0], 'productstonevalue' => [0, 0],
            'productsubtotal' => [30000, 3000], 'productvat' => [0, 0], 'producttotal' => [30000, 3000], 'productbarcodeable' => [2, 1],
            'dproductid' => [$this->item['piece']], 'countrowtypes' => [1], 'dgweight' => [10], 'dgweighttag' => [10], 'dstoneweight' => [''], 'dremarks' => [''], 'dlocation' => [0],
        ];
    }

    /** @return array<string, array<string, mixed>> the lines of the branch's trial balance by label; asserts that it balances */
    private function trialBalance(): array
    {
        BalanceCache::flush();
        $tb = app(TrialBalanceService::class)->build('2000-01-01', '2099-12-31', $this->branch);
        $this->assertTrue($tb['balanced'], 'the trial balance does not balance');

        return array_column($tb['rows'], null, 'label');
    }

    /** @return array<string, mixed> */
    private function pnl(): array
    {
        BalanceCache::flush();

        return app(TradingProfitService::class)->summary('2000-01-01', '2099-12-31', $this->branch);
    }

    /** @return array<string, mixed> */
    private function report(): array
    {
        return app(PurityDifferenceReport::class)->build(null, null, $this->branch);
    }

    /** The pure grams of the non-barcode item in stock, in the stored balance and in every reader that adds the documents up. */
    private function assertStock(float $pure): void
    {
        BalanceCache::flush();
        $this->assertEqualsWithDelta($pure, (float) DB::table('tbl_item_nonbarcode')->where('item_id', $this->item['gold'])->where('branch', $this->branch)->value('rem_pweight'), 0.0005, 'stored stock');
        $this->assertEqualsWithDelta($pure, (float) fetchavailabilitynonbarcodes($this->item['gold'], $this->branch)[2], 0.0005, 'stock added up');
        $this->assertSame([], (new StockLedgerService)->stockCheck($this->branch, ['item' => $this->item['gold']])['differences'], 'stock ledger');
    }

    /** @param  array<int, float|int>  $expected */
    private function assertFigures(array $expected, array $actual, string $message = ''): void
    {
        $this->assertEqualsWithDelta(array_map('floatval', $expected), array_map('floatval', array_values($actual)), 0.0051, $message);
    }
}
