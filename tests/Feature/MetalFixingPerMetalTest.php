<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\FixingReport;
use App\Filament\Resources\Bills\Support\BillWriter;
use App\Filament\Resources\FixMetals\Pages\EditFixMetal;
use App\Filament\Resources\FixMetals\Pages\ViewFixMetal;
use App\Filament\Resources\FixMetals\Schemas\FixMetalForm;
use App\Filament\Resources\Positions\Pages\ListPositions;
use App\Filament\Support\BillMath;
use App\Filament\Support\TransactionMath;
use App\Models\User;
use App\Services\MetalLedgerService;
use App\Support\BalanceCache;
use App\Support\DocumentFixing;
use App\Support\HedgeFixing;
use App\Support\Metal;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * A fixing is for ONE metal (App\Support\DocumentFixing): a hedged ("With Hedge") bill or invoice
 * whose lines are of several metals raises one fixing per metal, each with that metal's pure weight,
 * its own rate and amount and its metal_type_id; a one-metal document raises the one fixing it always
 * did. The Fixing Report's metal tabs and the Trial Balance metal sheets read each per-metal fixing
 * 100% for its own metal (MetalLedgerService::fixingsOf() / fixingShares()); only the single fixing
 * of a mixed document raised before is still split. And trading positions are Gold only.
 *
 * A branch of its own trading Gold and "FPM Silver" (3.5 per pure gram); the metal rate is
 * 2,400 $/oz at 3.674 $/AED.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/MetalFixingPerMetalTest.php
 */
class MetalFixingPerMetalTest extends TestCase
{
    use InsertsLegacyRows;

    private const OZ_RATE = 2400.0;

    private const USD_AED = 3.674;

    private int $branch;

    private int $silver;

    private int $party;

    /** @var array<string, int> item ids: gold, silver */
    private array $item = [];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        $this->withoutMiddleware(VerifyCsrfToken::class);

        $this->branch = $this->row('tbl_branch', ['name' => 'FPM Branch']);
        $this->silver = $this->row('tbl_metal_type', ['name' => 'FPM Silver', 'rate' => 3.5]);
        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->branch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->branch, 'metal_type_id' => $this->silver],
        ]);
        Metal::flush();

        $bar = ['standard_purity' => 1, 'actual_purity' => 1, 'barcodeable' => 2];
        $this->item = [
            'gold' => $this->row('tbl_item', $bar + ['item_code' => 'FPM-GOLD', 'description' => 'FPM gold bar', 'karat' => '24-FPM', 'metal_type_id' => Metal::GOLD]),
            'silver' => $this->row('tbl_item', $bar + ['item_code' => 'FPM-SILVER', 'description' => 'FPM silver bar', 'karat' => '999-FPM', 'metal_type_id' => $this->silver]),
        ];
        $this->party = $this->row('tbl_party', ['party_name' => 'FPM Party', 'contact_number' => 'FPM-'.uniqid(), 'type' => 2, 'currency' => 1, 'branch' => $this->branch]);

        $this->admin = User::where('role', 1)->firstOrFail();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        Metal::flush();

        parent::tearDown();
    }

    private function gRate(): float
    {
        return TransactionMath::ozToG(self::OZ_RATE, self::USD_AED);
    }

    /**
     * What the Classic Enter Bill posts for non-barcode lines, Unfix "With Hedge" (Hedge fixes the price
     * of Unfix gold, App\Support\HedgeFixing): line => [item, pweight,
     * subtotal, making]; the metal value of a line is its subtotal − making.
     *
     * @param  array<string, array{0: float, 1: float, 2: float}>  $lines
     */
    private function classicBill(array $lines, string $ref): array
    {
        $form = [
            'saveenterbill' => 1, 'enterbillbranch' => $this->branch,
            'billtype' => 1, 'billhedgetype' => 1, 'billtax' => 2, 'billrefnumber' => $ref,
            'metalozrate' => self::OZ_RATE, 'metalgrate' => $this->gRate(), 'metalexchangerate' => self::USD_AED,
            'date' => '10/04/2026', 'party' => $this->party, 'currency' => 1, 'exchangerateenterbill' => 1,
            'billpurchaser' => 1, 'roundingamount' => 0,
        ];
        foreach ($lines as $item => [$pweight, $subtotal, $making]) {
            $form['item_id'][] = $this->item[$item];
            $form['productdesc'][] = 'FPM '.$item;
            $form['productpurity'][] = 1;
            $form['productqty'][] = 1;
            $form['productgweight'][] = $pweight;
            $form['productpweight'][] = $pweight;
            $form['productunitmaking'][] = $pweight > 0 ? $making / $pweight : 0;
            $form['producttotalmaking'][] = $making;
            $form['productsubtotal'][] = $subtotal;
            $form['productvat'][] = 0;
            $form['producttotal'][] = $subtotal;
            $form['productbarcodeable'][] = 2;
        }
        $form += [
            'totalquantityshow' => count($lines), 'totalgweightshow' => array_sum($form['productgweight']),
            'totalpweightshow' => array_sum($form['productpweight']), 'subtotalamountshow' => array_sum($form['productsubtotal']),
            'vatamountshow' => 0, 'totalamountshow' => array_sum($form['productsubtotal']),
        ];

        return $form;
    }

    private function postClassicBill(array $lines, string $ref): object
    {
        // a new bill is for one metal (App\Support\DocumentMetal): a bill of several metals is an old one,
        // metal_type_id NULL ("Mixed") — entered here with its first line, marked Mixed, then edited with every line
        $mixed = count(array_unique(array_map(fn ($item) => Metal::ofItem($this->item[$item]), array_keys($lines)))) > 1;

        $this->actingAs($this->admin)
            ->from('/enterbill?branch='.$this->branch)
            ->post('/enterbill?branch='.$this->branch, $this->classicBill($mixed ? array_slice($lines, 0, 1, true) : $lines, $ref))
            ->assertRedirect();

        $bill = DB::table('tbl_bill')->where('billrefnumber', $ref)->first();
        $this->assertNotNull($bill, 'the bill was saved');

        if ($mixed) {
            DB::table('tbl_bill')->where('id', $bill->id)->update(['metal_type_id' => null]);
            $form = $this->classicBill($lines, $ref);
            unset($form['saveenterbill'], $form['enterbillbranch'], $form['exchangerateenterbill']);
            $this->actingAs($this->admin)
                ->from('/editbill?id='.$bill->id)
                ->post('/editbill?id='.$bill->id, $form + ['saveeditbill' => 1, 'editbillbranch' => $this->branch, 'exchangerateeditbill' => 1])
                ->assertSessionMissing('swal')
                ->assertRedirect();
            $bill = DB::table('tbl_bill')->where('id', $bill->id)->first();
        }

        return $bill;
    }

    /** @return array<int, object> the bill's fixings by metal */
    private function fixingsOfBill(int $billId): array
    {
        return DB::table('tbl_fix_metal')->where('bill_id', $billId)->orderBy('id')->get()->keyBy(fn ($f) => (int) $f->metal_type_id)->all();
    }

    // ------------------------------------------------------------------ raising the fixings

    public function test_a_classic_mixed_bill_with_hedge_raises_one_fixing_per_metal(): void
    {
        // 30 g gold worth 8,500 (+ 500 making), 70 g silver worth 245 = 70 × 3.5 (+ 100 making)
        $bill = $this->postClassicBill(['gold' => [30, 9000, 500], 'silver' => [70, 345, 100]], 'FPM-MIX');

        $fixings = $this->fixingsOfBill((int) $bill->id);
        $this->assertSame([Metal::GOLD, $this->silver], array_keys($fixings), 'one fixing per metal, Gold first');

        [$gold, $silver] = [$fixings[Metal::GOLD], $fixings[$this->silver]];

        $this->assertEqualsWithDelta(30.0, (float) $gold->pweight, 1e-9);
        $this->assertEqualsWithDelta(8500.0, (float) $gold->amount, 1e-6);
        $this->assertEqualsWithDelta(self::OZ_RATE, (float) $gold->metalozrate, 1e-9);
        $this->assertEqualsWithDelta($this->gRate(), (float) $gold->metalgrate, 1e-9);

        $this->assertEqualsWithDelta(70.0, (float) $silver->pweight, 1e-9);
        $this->assertEqualsWithDelta(245.0, (float) $silver->amount, 1e-6);
        // its own rate: 3.5 a pure gram, in $ an ounce at the bill's $/AED
        $this->assertEqualsWithDelta(3.5, (float) $silver->metalgrate, 1e-9);
        $this->assertEqualsWithDelta(TransactionMath::gToOz(3.5, self::USD_AED), (float) $silver->metalozrate, 1e-9);

        foreach ([$gold, $silver] as $fixing) {
            // a bill's hedge: a Buy (App\Support\HedgeFixing), the bill's ref, the bill's party and branch
            $this->assertSame(HedgeFixing::BUY, (int) $fixing->type);
            $this->assertSame('Bill #'.$bill->id, $fixing->fixingrefnumber);
            $this->assertSame($this->party, (int) $fixing->party);
            $this->assertSame($this->branch, (int) $fixing->branch);
        }
        $this->assertSame('Bill #'.$bill->id.' · Gold', $gold->memo);
        $this->assertSame('Bill #'.$bill->id.' · FPM Silver', $silver->memo);

        // together they are the one fixing of before: all the weight, subtotal − making
        $this->assertEqualsWithDelta(100.0, (float) $gold->pweight + (float) $silver->pweight, 1e-9);
        $this->assertEqualsWithDelta(9345 - 600, (float) $gold->amount + (float) $silver->amount, 1e-6);

        // the view page names the metal and the document; it is not edited on its own (DocumentFixingLockTest)
        $this->actingAs($this->admin)->get('/viewfixing?id='.$silver->id)
            ->assertOk()
            ->assertSee('Metal: FPM Silver · Bill #'.$bill->id);
        $this->actingAs($this->admin)->get('/editfixing?id='.$silver->id)->assertRedirect('/viewfixing?id='.$silver->id);
        $this->assertSame('Gold · Bill #'.$bill->id, DocumentFixing::linkLabel($gold));
    }

    public function test_the_filament_mixed_bill_with_hedge_raises_one_fixing_per_metal(): void
    {
        $line = fn (string $item, float $gweight, float $making) => [
            'item_id' => $this->item[$item], 'description' => 'FPM '.$item, 'purity' => 1, 'quantity' => 1, 'gweight' => $gweight,
            'taxable' => 1, 'totalmaking' => $making, 'unitmaking' => $making / $gweight, 'barcodeable' => 2, 'pieces' => [],
        ];
        $raw = [
            'branch' => $this->branch, 'billtype' => 1, 'billhedgetype' => 1, 'billtax' => 2, 'billrefnumber' => 'FPM-PANEL',
            'metalozrate' => self::OZ_RATE, 'metalgrate' => $this->gRate(), 'metalexchangerate' => self::USD_AED, 'karatrates' => false,
            'date' => '10/04/2026', 'party' => $this->party, 'currency' => 1, 'exchangerate' => 1, 'purchaser' => 1, 'roundoff' => 0, 'payments' => [],
            'details' => [$line('gold', 30, 500), $line('silver', 70, 100)],
        ];
        $data = BillWriter::normalize($raw, BillMath::WHOLESALE, 'create');

        // a new bill is for one metal (App\Support\DocumentMetal): a bill of several metals is an old one,
        // metal_type_id NULL ("Mixed") — entered here with its gold line, marked Mixed, then saved with both lines
        $billId = BillWriter::create(BillWriter::normalize(['details' => [$line('gold', 30, 500)]] + $raw, BillMath::WHOLESALE, 'create'), 1)['id'];
        DB::table('tbl_bill')->where('id', $billId)->update(['metal_type_id' => null]);
        BillWriter::update($billId, BillWriter::normalize(['id' => $billId] + $data, BillMath::WHOLESALE, 'edit'), 1);
        $fixings = $this->fixingsOfBill($billId);
        $this->assertSame([Metal::GOLD, $this->silver], array_keys($fixings));

        $lines = DB::table('tbl_bill_details')->where('bill_id', $billId)->get()->keyBy('item_id');
        $value = fn (string $item) => (float) $lines[$this->item[$item]]->subtotal - (float) $lines[$this->item[$item]]->totalmaking;

        // silver: 70 g at its own 3.5, never at the gold rate
        $this->assertEqualsWithDelta(70.0, (float) $fixings[$this->silver]->pweight, 1e-9);
        $this->assertEqualsWithDelta(245.0, (float) $fixings[$this->silver]->amount, 0.01);
        $this->assertEqualsWithDelta(3.5, (float) $fixings[$this->silver]->metalgrate, 1e-9);
        // gold: the rest, the bill's rates
        $this->assertEqualsWithDelta(30.0, (float) $fixings[Metal::GOLD]->pweight, 1e-9);
        $this->assertEqualsWithDelta($value('gold'), (float) $fixings[Metal::GOLD]->amount, 0.01);
        $this->assertEqualsWithDelta(self::OZ_RATE, (float) $fixings[Metal::GOLD]->metalozrate, 1e-9);
        $this->assertEqualsWithDelta((float) $data['subtotal'] - (float) $data['subtotalmaking'],
            (float) $fixings[Metal::GOLD]->amount + (float) $fixings[$this->silver]->amount, 0.01);

        // the view page names each fixing's metal and its bill; Edit sends it back there (DocumentFixingLockTest)
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $silverId = (int) $fixings[$this->silver]->id;
        Livewire::actingAs($this->admin)->test(ViewFixMetal::class, ['record' => $silverId])
            ->assertSee('FPM Silver · Bill #'.$billId);
        Livewire::actingAs($this->admin)->test(EditFixMetal::class, ['record' => $silverId])->assertRedirect();

        // a save of the bill rewrites them: still one per metal, no more
        BillWriter::update($billId, BillWriter::normalize(['id' => $billId] + $data, BillMath::WHOLESALE, 'edit'), 1);
        $this->assertCount(2, $this->fixingsOfBill($billId));
    }

    public function test_every_per_metal_fixing_takes_the_hedge_direction_of_its_document(): void
    {
        // App\Support\HedgeFixing is the one source of the direction: Unfix bill and opening Buy, Unfix invoice
        // Sells; a Fix bill Sells and a Fix invoice Buys (the legacy Fix + Hedge, restored 2026-11-29)
        $lines = [
            ['item_id' => $this->item['gold'], 'pweight' => 30, 'subtotal' => 9000, 'totalmaking' => 500],
            ['item_id' => $this->item['silver'], 'pweight' => 70, 'subtotal' => 345, 'totalmaking' => 100],
        ];
        $row = ['type' => 99, 'fixingrefnumber' => 'FPM-DIR', 'metalozrate' => self::OZ_RATE, 'metalgrate' => $this->gRate(),
            'metalexchangerate' => self::USD_AED, 'date' => '2026-04-10', 'party' => $this->party, 'currency' => 1, 'exchangerate' => 1,
            'memo' => 'FPM-DIR', 'pweight' => 100, 'amount' => 8745, 'invoice_id' => 0, 'bill_id' => 0, 'branch' => $this->branch, 'creator' => 1];

        $cases = [
            ['bill', HedgeFixing::UNFIX, HedgeFixing::BUY], ['invoice', HedgeFixing::UNFIX, HedgeFixing::SELL], ['opening', HedgeFixing::UNFIX, HedgeFixing::BUY],
            ['bill', HedgeFixing::FIX, HedgeFixing::SELL], ['invoice', HedgeFixing::FIX, HedgeFixing::BUY],
        ];
        foreach ($cases as [$document, $documentType, $type]) {
            $ids = DocumentFixing::raise($document, $row, $lines, $documentType);
            $label = $document.' '.($documentType === HedgeFixing::FIX ? 'Fix' : 'Unfix');
            $this->assertCount(2, $ids, $label.': one fixing per metal');
            $this->assertSame([$type, $type], DB::table('tbl_fix_metal')->whereIn('id', $ids)->orderBy('id')->pluck('type')->map(fn ($t) => (int) $t)->all(), $label);
        }
    }

    public function test_a_one_metal_bill_raises_the_one_fixing_it_always_did(): void
    {
        $bill = $this->postClassicBill(['gold' => [30, 9000, 500]], 'FPM-GOLD');

        $fixings = DB::table('tbl_fix_metal')->where('bill_id', $bill->id)->get();
        $this->assertCount(1, $fixings);
        $fixing = $fixings[0];
        $this->assertSame(Metal::GOLD, (int) $fixing->metal_type_id);
        $this->assertSame('Bill #'.$bill->id, $fixing->memo, 'no metal in the memo of a one-metal document');
        $this->assertEqualsWithDelta(30.0, (float) $fixing->pweight, 1e-9);
        $this->assertEqualsWithDelta(8500.0, (float) $fixing->amount, 1e-6);
        $this->assertEqualsWithDelta(self::OZ_RATE, (float) $fixing->metalozrate, 1e-9);
        $this->assertSame('Follows Bill #'.$bill->id, DocumentFixing::linkLabel($fixing));

        // a silver-only bill: one fixing, of silver, with the bill's own figures
        $silverBill = $this->postClassicBill(['silver' => [70, 345, 100]], 'FPM-SILVER');
        $silver = DB::table('tbl_fix_metal')->where('bill_id', $silverBill->id)->get();
        $this->assertCount(1, $silver);
        $this->assertSame($this->silver, (int) $silver[0]->metal_type_id);
        $this->assertEqualsWithDelta(245.0, (float) $silver[0]->amount, 1e-6);
        // at the silver rate, not the bill's gold Rate (Ounce): its amount is its pure weight at its own Rate (g)
        $this->assertEqualsWithDelta(3.5, (float) $silver[0]->metalgrate, 1e-9);
        $this->assertEqualsWithDelta(TransactionMath::gToOz(3.5, self::USD_AED), (float) $silver[0]->metalozrate, 1e-9);
        $this->assertEqualsWithDelta(245.0, TransactionMath::fixMetalAmount($silver[0]->pweight, $silver[0]->metalozrate, $silver[0]->exchangerate), 0.01);
    }

    // ------------------------------------------------------------------ reading them

    public function test_the_fixing_report_and_the_metal_sheets_read_each_fixing_for_its_own_metal(): void
    {
        $bill = $this->postClassicBill(['gold' => [30, 9000, 500], 'silver' => [70, 345, 100]], 'FPM-MIX');
        $fixings = $this->fixingsOfBill((int) $bill->id);
        $ids = array_map(fn ($f) => (int) $f->id, $fixings);

        $ledger = app(MetalLedgerService::class);
        // the metal sheets: 100 % of each for its own metal
        $this->assertSame([$ids[Metal::GOLD] => 1.0, $ids[$this->silver] => 0.0], $ledger->fixingShares(Metal::GOLD, $ids));
        $this->assertSame([$ids[Metal::GOLD] => 0.0, $ids[$this->silver] => 1.0], $ledger->fixingShares($this->silver, $ids));

        $all = DB::table('tbl_fix_metal')->whereIn('id', $ids)->get();
        $silver = $ledger->fixingsOf($this->silver, $all);
        $this->assertSame([$ids[$this->silver]], $silver->pluck('id')->map(fn ($id) => (int) $id)->all());
        $this->assertEqualsWithDelta(245.0, (float) $silver[0]->amount, 1e-6, 'its own amount, not a weight share of the bill');
        $this->assertEqualsWithDelta(8500.0, (float) $ledger->fixingsOf(Metal::GOLD, $all)[0]->amount, 1e-6);

        $a = fn (float $v) => number_format($v, (int) cfg('amount_accuracy'));
        $this->admin->branch = $this->branch;

        // Classic: the silver tab lists the silver fixing only, at 245
        $this->actingAs($this->admin)
            ->get('/fixingreport?fromdate=01/04/2026&todate=30/04/2026&metal=metal-'.$this->silver)
            ->assertOk()
            ->assertSee('Fixing Report — FPM Silver')
            ->assertSee($a(245), false)
            ->assertDontSee($a(8500), false);

        // Filament: the same
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $report = Livewire::withQueryParams(['metal' => 'metal-'.$this->silver])
            ->actingAs($this->admin)
            ->test(FixingReport::class, ['filters' => ['fromdate' => '2026-04-01', 'todate' => '2026-04-30']])
            ->instance()->report();
        $this->assertCount(1, $report['rows']);
        $this->assertStringContainsString($a(245), $report['totals']['sellamount'].' '.$report['totals']['buyamount']);
        $this->assertStringNotContainsString($a(8745), $report['totals']['sellamount'].' '.$report['totals']['buyamount']);
    }

    public function test_an_old_fixing_of_a_mixed_bill_is_split_by_the_metal_value_of_its_lines(): void
    {
        // the one fixing a mixed bill raised before, stored as Gold: 100 g for 8,745
        $bill = $this->row('tbl_bill', ['billtype' => 2, 'date' => '2026-04-10', 'party' => $this->party, 'currency' => 1, 'exchangerate' => 1, 'totalpweight' => 100, 'branch' => $this->branch]);
        foreach (['gold' => [30, 9000, 500], 'silver' => [70, 345, 100]] as $item => [$pweight, $subtotal, $making]) {
            $this->row('tbl_bill_details', ['bill_id' => $bill, 'item_id' => $this->item[$item], 'pweight' => $pweight, 'gweight' => $pweight, 'subtotal' => $subtotal, 'totalmaking' => $making, 'branch' => $this->branch]);
        }
        $old = $this->row('tbl_fix_metal', ['type' => 1, 'fixingrefnumber' => 'Bill #'.$bill, 'date' => '2026-04-10', 'party' => $this->party, 'currency' => 1, 'exchangerate' => 1,
            'metalozrate' => self::OZ_RATE, 'pweight' => 100, 'amount' => 8745, 'bill_id' => $bill, 'metal_type_id' => Metal::GOLD, 'branch' => $this->branch]);

        $ledger = app(MetalLedgerService::class);
        $rows = DB::table('tbl_fix_metal')->where('id', $old)->get();

        // weight by the bill's weight share, amount by its lines' metal value (8,500 : 245)
        $gold = $ledger->fixingsOf(Metal::GOLD, $rows)[0];
        $silver = $ledger->fixingsOf($this->silver, $rows)[0];
        $this->assertEqualsWithDelta(30.0, (float) $gold->pweight, 1e-9);
        $this->assertEqualsWithDelta(70.0, (float) $silver->pweight, 1e-9);
        $this->assertEqualsWithDelta(8500.0, (float) $gold->amount, 1e-6);
        $this->assertEqualsWithDelta(245.0, (float) $silver->amount, 1e-6);
        $this->assertEqualsWithDelta([$old => 0.7], $ledger->fixingShares($this->silver, [$old]), 1e-9);

        // lines with no metal value to share by: the whole amount stays on the stored metal (Gold)
        DB::table('tbl_bill_details')->where('bill_id', $bill)->update(['subtotal' => 0, 'totalmaking' => 0]);
        $this->assertEqualsWithDelta(8745.0, (float) $ledger->fixingsOf(Metal::GOLD, $rows)[0]->amount, 1e-6);
        $silver = $ledger->fixingsOf($this->silver, $rows)[0];
        $this->assertEqualsWithDelta(70.0, (float) $silver->pweight, 1e-9);
        $this->assertEqualsWithDelta(0.0, (float) $silver->amount, 1e-9);
    }

    // ------------------------------------------------------------------ the fixing form's rate

    public function test_the_fixing_form_defaults_the_rate_of_each_metal(): void
    {
        // silver: its own 3.5 a pure gram in $ an ounce
        $this->assertEqualsWithDelta(TransactionMath::gToOz(3.5, self::USD_AED), FixMetalForm::defaultOzRate($this->silver, self::USD_AED), 1e-9);
        // gold: the navbar gold rate, as always
        $this->assertSame(TransactionMath::defaultOzRate(), FixMetalForm::defaultOzRate(Metal::GOLD, self::USD_AED));
        // a metal without a rate: nothing to default to
        DB::table('tbl_metal_type')->where('id', $this->silver)->update(['rate' => 0]);
        Metal::flush();
        $this->assertNull(FixMetalForm::defaultOzRate($this->silver, self::USD_AED));
    }

    // ------------------------------------------------------------------ positions: Gold only

    public function test_a_classic_position_is_gold_only(): void
    {
        $this->actingAs($this->admin)->get('/viewpositions')->assertOk()->assertDontSee('name="metalopenposition"', false);

        $form = ['dateopenposition' => '10/04/2026', 'typeopenposition' => 1, 'partyopenposition' => $this->party,
            'metalozrateopenposition' => 2400, 'quantityopenposition' => 1];

        // another metal is refused
        $this->actingAs($this->admin)->from('/viewpositions')->post('/modals/modalopenposition', $form + ['metalopenposition' => $this->silver])
            ->assertRedirect('/viewpositions')
            ->assertSessionHas('swal', fn (array $swal) => $swal['text'] === 'Trading positions are Gold only.');
        $this->assertFalse(DB::table('tbl_position')->where('party', $this->party)->exists());

        // the form (no metal) stores Gold
        $this->actingAs($this->admin)->from('/viewpositions')->post('/modals/modalopenposition', $form)->assertRedirect('/viewpositions');
        $this->assertSame(Metal::GOLD, (int) DB::table('tbl_position')->where('party', $this->party)->value('metal_type_id'));
    }

    public function test_a_filament_position_is_gold_only(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::actingAs($this->admin)
            ->test(ListPositions::class)
            ->mountAction('open')
            ->assertActionMounted('open')
            ->assertMountedActionModalDontSee('Metal');

        // whatever is sent as a metal, the position is Gold
        Livewire::actingAs($this->admin)
            ->test(ListPositions::class)
            ->callAction('open', [
                'dateopenposition' => '2026-04-10', 'typeopenposition' => 1, 'metalopenposition' => $this->silver,
                'partyopenposition' => $this->party, 'metalozrateopenposition' => 2400, 'quantityopenposition' => 1,
            ])
            ->assertHasNoFormErrors();
        $this->assertSame(Metal::GOLD, (int) DB::table('tbl_position')->where('party', $this->party)->value('metal_type_id'));
    }
}
