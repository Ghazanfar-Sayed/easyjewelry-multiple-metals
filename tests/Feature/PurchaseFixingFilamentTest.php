<?php

namespace Tests\Feature;

use App\Filament\Resources\PurchaseFixings\Pages\CreatePurchaseFixing;
use App\Filament\Resources\PurchaseFixings\Pages\EditPurchaseFixing;
use App\Filament\Resources\PurchaseFixings\Support\PurchaseFixingWriter;
use App\Models\User;
use App\Services\PartyBalanceService;
use App\Support\DocumentFixing;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\PurchaseFixingStone;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The panel's Purchase Fixing voucher (/admin/purchase-fixings): the form's live-calc is display-only,
 * PurchaseFixingWriter recomputes every figure on the server (App\Support\PurchaseFixingMath) — the
 * screenshot's silver fixing comes out of a panel save exactly like the Classic one:
 *
 *   2,000 GMS silver, Metal Rate 46 USD @ 3.674 per OZ  → metal value 10,867.20
 *   Premium 0.5 USD @ 3.674 per OZ                      → premium value 118.12
 *   gross 10,985.32, rounding −0.32                     → net / outstanding / total 10,985.00
 *
 * Fixing Type = Hedge raises its tbl_fix_metal row (purchase_fixing_id, the SELL direction, amount =
 * net − additional charges); Normal never does.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/PurchaseFixingFilamentTest.php
 */
class PurchaseFixingFilamentTest extends TestCase
{
    use InsertsLegacyRows;

    private const USD_AED = 3.674;

    private int $branch;

    private int $usd;

    private int $party;

    private int $silver;

    private int $bank;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        config(['legacy.branch_limit' => 100]);

        $this->branch = $this->row('tbl_branch', ['name' => 'PFF Branch']);
        $this->usd = $this->row('tbl_currency', ['currency_abbreviation' => 'PFFUSD', 'exchange_rate' => 3.6725, 'primary_currency' => 0]);
        $this->party = $this->row('tbl_party', ['party_name' => 'PFF Supplier', 'contact_number' => 'PFF-'.uniqid(), 'type' => 2, 'currency' => $this->usd, 'branch' => $this->branch]);
        $this->silver = $this->row('tbl_metal_type', ['name' => 'PFF Silver', 'rate' => 0]);
        $this->row('tbl_branch_metal_type', ['branch_id' => $this->branch, 'metal_type_id' => $this->silver]);
        $this->bank = $this->row('tbl_account', ['name' => 'PFF Bank', 'type' => 1, 'parentcategory' => 1, 'description' => 'PFF', 'currency' => $this->usd, 'branch' => $this->branch, 'opening_edit_date' => '2026-01-01', 'opening_editor' => 0, 'currency_opening_balance' => 0]);

        Metal::flush();
        LegacyAccess::flush();

        $this->actingAs(User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    /** Form state of the screenshot's fixing (the writer recomputes its figures on the server). */
    private function formState(array $overrides = []): array
    {
        return $overrides + [
            'branch' => $this->branch,
            'metal_type_id' => $this->silver,
            'fixing_type' => 1,
            'reference_number' => 'PFF-REF',
            'date' => '01/02/2026',
            'party' => $this->party,
            'currency' => $this->usd,
            'exchangerate' => 3.6725,
            'gross_weight' => 2000,
            'pure_weight' => null,
            'rate_uom' => 'OZ',
            'rate_currency' => $this->usd,
            'metal_rate' => 46,
            'metal_rate_exch' => self::USD_AED,
            'premium_uom' => 'OZ',
            'premium_currency' => $this->usd,
            'premium_rate' => 0.5,
            'premium_exch' => self::USD_AED,
            'rounding' => -0.32,
            'discount' => 0,
            'additional_charges' => 0,
            'memo' => 'PFF memo',
            'payments' => [],
        ];
    }

    private function fixingRow(): object
    {
        return DB::table('tbl_purchase_fixing')->where('party', $this->party)->orderByDesc('id')->first();
    }

    /** The screenshot's fixing created through the panel's Livewire page. */
    public function test_the_panel_create_saves_the_server_computed_figures(): void
    {
        Livewire::test(CreatePurchaseFixing::class)
            ->fillForm(PurchaseFixingWriter::normalize($this->formState(), 'create'))
            ->assertSet('data.metal_rate_aed', round(46 * self::USD_AED / 31.1035, 8))
            ->assertSet('data.metal_value', 10867.20)
            ->assertSet('data.premium_value', 118.12)
            ->assertSet('data.gross_amount', 10985.32)
            ->assertSet('data.net_amount', 10985.00)
            ->assertSet('data.total', 10985.00)
            ->call('create')
            ->assertHasNoFormErrors();

        $row = $this->fixingRow();

        $this->assertEqualsWithDelta(10867.20, (float) $row->metal_value, 0.005);
        $this->assertEqualsWithDelta(118.12, (float) $row->premium_value, 0.005);
        $this->assertEqualsWithDelta(10985.32, (float) $row->gross_amount, 0.005);
        $this->assertEqualsWithDelta(10985.00, (float) $row->net_amount, 0.005);
        $this->assertEqualsWithDelta(10985.00, (float) $row->total, 0.005);
        $this->assertEqualsWithDelta(2000.0, (float) $row->pure_weight, 0.005);

        $audit = DB::table('tbl_purchase_fixing_audit')->where('purchase_fixing_id', $row->id)->first();
        $this->assertSame('Added', $audit->action);
    }

    /**
     * Stones through the panel: Stone Weight 50 g off the 2,000 g gross (Net Weight 1,950 g), Stone
     * Rate 10 AED/g → Stone Value 500.00 in the total; the writer stores the same and posts the
     * stones to Stone Value (App\Support\PurchaseFixingStone).
     */
    public function test_the_panel_create_saves_the_stones(): void
    {
        Livewire::test(CreatePurchaseFixing::class)
            ->fillForm($this->formState(['stone_weight' => 50, 'stone_rate' => 10]))
            ->set('data.stone_weight', 50)
            ->assertSet('data.net_weight', 1950.0)
            ->assertSet('data.stone_value', 500.0)
            ->assertSet('data.gross_amount', 11210.69)
            ->call('create')
            ->assertHasNoFormErrors();

        $row = $this->fixingRow();
        $this->assertEqualsWithDelta(1950.0, (float) $row->net_weight, 0.0005);
        $this->assertEqualsWithDelta(1950.0, (float) $row->pure_weight, 0.0005);
        $this->assertEqualsWithDelta(10.0, (float) $row->stone_rate, 0.0000001);
        $this->assertEqualsWithDelta(500.00, (float) $row->stone_value, 0.005);
        $this->assertEqualsWithDelta(11210.37, (float) $row->net_amount, 0.005);
        $this->assertTrue(DB::table('tbl_journal')->where('purchase_fixing_id', $row->id)->where('to_account', PurchaseFixingStone::account($this->branch))->exists());
    }

    /** A stone weight of the whole gross weight is refused by the panel writer too. */
    public function test_the_panel_refuses_stones_heavier_than_the_piece(): void
    {
        Livewire::test(CreatePurchaseFixing::class)
            ->fillForm($this->formState(['stone_weight' => 2000, 'stone_rate' => 10]))
            ->call('create')
            ->assertHasFormErrors(['stone_weight']);

        $this->assertFalse(DB::table('tbl_purchase_fixing')->where('party', $this->party)->exists());
    }

    /** The Payment Detail repeater writes tbl_transaction_currency rows linked by purchasefixingidpaid. */
    public function test_the_payment_repeater_writes_the_payments(): void
    {
        Livewire::test(CreatePurchaseFixing::class)
            ->fillForm(PurchaseFixingWriter::normalize($this->formState([
                'payments' => [
                    ['method' => 1, 'bank_account' => $this->bank, 'amount' => 10000],
                    ['method' => 5, 'bank_account' => $this->bank, 'amount' => 500],
                ],
            ]), 'create'))
            ->call('create')
            ->assertHasNoFormErrors();

        $row = $this->fixingRow();

        $this->assertEqualsWithDelta(10000.0, (float) $row->cash_payment, 0.005);
        $this->assertEqualsWithDelta(500.0, (float) $row->other_payment, 0.005);
        $this->assertEqualsWithDelta(485.00, (float) $row->outstanding, 0.005);

        $payments = DB::table('tbl_transaction_currency')->where('purchasefixingidpaid', $row->id)->orderBy('id')->get();
        $this->assertCount(2, $payments);
        $this->assertSame([1, 5], $payments->map(fn ($p) => (int) $p->method)->all());
    }

    /** An edit recomputes everything and replaces the payments; the audit shows the change. */
    public function test_the_panel_edit_recomputes(): void
    {
        Livewire::test(CreatePurchaseFixing::class)
            ->fillForm(PurchaseFixingWriter::normalize($this->formState([
                'payments' => [['method' => 1, 'bank_account' => $this->bank, 'amount' => 10985]],
            ]), 'create'))
            ->call('create')
            ->assertHasNoFormErrors();

        $row = $this->fixingRow();

        Livewire::test(EditPurchaseFixing::class, ['record' => $row->id])
            ->fillForm(PurchaseFixingWriter::normalize($this->formState(['fixing_type' => 2]), 'edit'))
            ->call('save')
            ->assertHasNoFormErrors();

        $after = $this->fixingRow();
        $this->assertSame(2, (int) $after->fixing_type);
        $this->assertEqualsWithDelta(10985.00, (float) $after->outstanding, 0.005);
        // the payment was replaced (none now) and the Hedge fixing raised
        $this->assertCount(0, DB::table('tbl_transaction_currency')->where('purchasefixingidpaid', $row->id)->get());
        $this->assertNotNull(DB::table('tbl_fix_metal')->where('purchase_fixing_id', $row->id)->first());

        $audit = DB::table('tbl_purchase_fixing_audit')->where('purchase_fixing_id', $row->id)->orderByDesc('id')->first();
        $this->assertSame('Edited', $audit->action);
    }

    /** A Sell voucher through the panel: one SELL fixing row and its repeater rows are receipts (type 2). */
    public function test_the_panel_sell_voucher_uses_the_sell_direction_and_receipts(): void
    {
        Livewire::test(CreatePurchaseFixing::class)
            ->fillForm(PurchaseFixingWriter::normalize($this->formState([
                'position' => 2,
                'payments' => [['method' => 1, 'bank_account' => $this->bank, 'amount' => 5000]],
            ]), 'create'))
            ->call('create')
            ->assertHasNoFormErrors();

        $row = $this->fixingRow();
        $this->assertSame(2, (int) $row->position);

        $fixing = DB::table('tbl_fix_metal')->where('purchase_fixing_id', $row->id)->first();
        $this->assertSame(1, (int) $fixing->type, 'SELL (Metal to Currency)');

        $receipt = DB::table('tbl_transaction_currency')->where('purchasefixingidpaid', $row->id)->first();
        $this->assertSame(2, (int) $receipt->type, 'the payment became a receipt');
        $this->assertSame($this->bank, (int) $receipt->bank_account);

        // they owe us the net in the voucher's currency less the receipt: 10,985 ÷ 3.6725 − 5,000 USD
        $this->assertEqualsWithDelta(10985.00 / 3.6725 - 5000, (float) fetchpartbal($this->party)[2], 0.005);
        // and their silver account carries the 2,000 g in the SELL direction (−2,000, exact sign)
        $grams = array_sum(array_map('floatval', PartyBalanceService::metalBalances([$this->party])[$this->party] ?? []));
        $this->assertEqualsWithDelta(-2000.0, $grams, 0.005);
    }

    /**
     * Fixing Type = Hedge is Normal labelled Hedge (owner option a): exactly one tbl_fix_metal row
     * in the position's direction (Buy → BUY), amount = the net with the additional charges included,
     * in the voucher's currency — nothing vanishes. Its memo is marked "(Hedge)".
     * A Normal Buy voucher raises the same BUY row at its net. The row reads as a document fixing
     * in the Fixing views (DocumentFixing::owner()).
     */
    public function test_hedge_is_normal_labelled_hedge_and_normal_raises_a_buy_fixing(): void
    {
        Livewire::test(CreatePurchaseFixing::class)
            ->fillForm(PurchaseFixingWriter::normalize($this->formState([
                'fixing_type' => 2, 'additional_charges' => 100, 'rounding' => -0.30,
            ]), 'create'))
            ->call('create')
            ->assertHasNoFormErrors();

        $row = $this->fixingRow();
        // gross 10,985.32, rounding −0.30, charges +100 → net 11,085.02; the amount is the whole net,
        // converted to the voucher's currency like Normal (option a: nothing vanishes)
        $this->assertEqualsWithDelta(11085.02, (float) $row->net_amount, 0.005);

        $fixings = DB::table('tbl_fix_metal')->where('purchase_fixing_id', $row->id)->get();
        $this->assertCount(1, $fixings);
        $fixing = $fixings->first();
        $this->assertSame(0, (int) $fixing->type, 'BUY (Currency to Metal): the position steers Hedge like Normal');
        $this->assertEqualsWithDelta(2000.0, (float) $fixing->pweight, 0.005);
        $this->assertEqualsWithDelta((11085.02 - $row->premium_value) / 3.6725, (float) $fixing->amount, 0.005, 'less the premium (its own journal)');
        $this->assertSame('Fixing & Premium #'.$row->id.' (Hedge)', $fixing->memo);
        $this->assertSame($this->silver, (int) $fixing->metal_type_id);
        $this->assertSame($this->party, (int) $fixing->party);
        $this->assertSame('Fixing & Premium #'.$row->id, DocumentFixing::owner($fixing));

        // the Classic "View Fixings" list picks the raised fixing up (its query covers every tbl_fix_metal row)
        $this->get('/viewfixings')->assertOk()->assertSee('Fixing & Premium #'.$row->id);

        // Normal: one fixing row, the ordinary purchase-side direction (BUY) at the voucher's net
        Livewire::test(CreatePurchaseFixing::class)
            ->fillForm(PurchaseFixingWriter::normalize($this->formState(['reference_number' => 'PFF-REF-2']), 'create'))
            ->call('create')
            ->assertHasNoFormErrors();
        $normal = $this->fixingRow();
        $normalFixings = DB::table('tbl_fix_metal')->where('purchase_fixing_id', $normal->id)->get();
        $this->assertCount(1, $normalFixings);
        $this->assertSame(0, (int) $normalFixings->first()->type, 'BUY (Currency to Metal) for a Normal voucher');
        $this->assertEqualsWithDelta((10985.00 - $normal->premium_value) / 3.6725, (float) $normalFixings->first()->amount, 0.005, 'the net less the premium in the voucher\'s currency (USD @ 3.6725)');
    }
}
