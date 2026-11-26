<?php

namespace Tests\Feature;

use App\Filament\Pages\Openings\OpeningBalances as OpeningBalancesPage;
use App\Filament\Pages\Reports\PartyStatement;
use App\Filament\Resources\Openings\OpeningResource;
use App\Filament\Resources\Openings\Pages\CreateOpening;
use App\Filament\Resources\Openings\Pages\EditOpening;
use App\Filament\Resources\Openings\Pages\ListOpenings;
use App\Filament\Support\BillMath;
use App\Models\Party;
use App\Models\User;
use App\Services\Deletion\LegacyDeleter;
use App\Services\MetalLedgerService;
use App\Services\MetalRates;
use App\Services\OpeningBalanceReports;
use App\Services\OpeningBalances;
use App\Services\PartyBalanceService;
use App\Services\StockLedgerService;
use App\Services\TrialBalanceService;
use App\Support\BalanceCache;
use App\Support\DocumentFixing;
use App\Support\Metal;
use App\Support\OpeningPricing;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\Concerns\OpeningFigures;
use Tests\TestCase;

/**
 * Fix / Unfix, Hedge and the Rate (Ounce) of a Metal Opening (App\Support\OpeningPricing). A metal opening
 * behaves like a purchase bill bought from the shareholder in its "From":
 *
 *   Unfix (every existing opening)  the shareholder is owed the grams + the making — unchanged;
 *   Fix                             the metal is priced at the opening's rate: the shareholder is owed
 *                                   money (metal value + making) and no grams; Dr Metal Stock / Metal
 *                                   Stock Making, Cr the shareholder; the stock is a PRICED layer;
 *   Unfix + Hedge                   as Unfix plus one Metal Fixing (Buy) per metal of the shareholder at
 *                                   the opening's rate (Gold) / the metal's own rate, re-raised on every
 *                                   edit and deleted with the opening.
 *
 * Worked example used below: 100 g of 22K gold at purity 0.92 = 92 g pure, making 5 / g = 500, Rate
 * (Ounce) $2,000 (karat rates disconnected): metal value = 92 / grams_per_ounce_rate × 2,000.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/OpeningFixUnfixHedgeTest.php
 */
class OpeningFixUnfixHedgeTest extends TestCase
{
    use InsertsLegacyRows;

    private const OZ = 2000.0;

    private const USD_AED = 3.674;

    private int $branch;

    private int $shareholder;

    private int $silver;

    private int $gold;

    private int $silverItem;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        config(['legacy.branch_limit' => 100]);

        $this->branch = $this->row('tbl_branch', ['name' => 'OFX Branch']);
        $this->silver = $this->row('tbl_metal_type', ['name' => 'OFX Silver', 'rate' => 3.5]);
        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->branch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->branch, 'metal_type_id' => $this->silver],
        ]);
        Metal::flush();
        Party::ensureShareholders();
        $this->shareholder = (int) Party::defaultShareholder($this->branch);

        // a karat with no navbar rate: Rate (Ounce) prices it whatever the Karat Rates switch says
        $this->gold = $this->row('tbl_item', ['item_code' => 'OFX-22K', 'description' => 'OFX 22K', 'karat' => '22-OFX', 'barcodeable' => 2,
            'standard_purity' => 0.92, 'actual_purity' => 0.92, 'metal_type_id' => Metal::GOLD]);
        $this->silverItem = $this->row('tbl_item', ['item_code' => 'OFX-925', 'description' => 'OFX 925', 'karat' => '925-OFX', 'barcodeable' => 2,
            'standard_purity' => 0.925, 'actual_purity' => 0.925, 'metal_type_id' => $this->silver]);

        $this->admin = User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        Metal::flush();

        parent::tearDown();
    }

    /** 92 g pure at $2,000 an ounce, the BillMath formula of Enter Bill (pweight / grams_per_ounce_rate × rate). */
    private function goldValue(float $pweight = 92.0): float
    {
        return round($pweight / (float) cfg('grams_per_ounce_rate') * self::OZ, 2);
    }

    private function line(int $item, float $gweight, float $purity, float $unit): array
    {
        return ['item_id' => $item, 'description' => 'OFX line', 'purity' => $purity, 'quantity' => 1, 'gweight' => $gweight,
            'pweight' => round($gweight * $purity, 3), 'unitmaking' => $unit, 'totalmaking' => round($gweight * $unit, 2), 'barcodeable' => 2, 'pieces' => []];
    }

    /** The Classic Open Metal post of one 100 g 22K gold line (making 5 / g). */
    private function classicPost(array $pricing): int
    {
        $this->post('/openmetal?branch='.$this->branch, $pricing + [
            'saveopenmetal' => '1', 'openmetalbranch' => $this->branch, 'date' => '01/02/2026', 'from_party' => $this->shareholder,
            'totalquantityshow' => 1, 'totalgweightshow' => 100, 'totalpweightshow' => 92,
            'item_id' => [$this->gold], 'productqty' => [1], 'productgweight' => [100], 'productpweight' => [92],
            'productunitmaking' => [5], 'producttotalmaking' => [500], 'productbarcodeable' => [2], 'productdesc' => ['OFX 22K'], 'productpurity' => [0.92],
        ])->assertRedirect();

        return (int) DB::table('tbl_opening')->where('branch', $this->branch)->max('id');
    }

    private function tbLine(array $report, string $label): ?array
    {
        return collect($report['rows'])->first(fn (array $row) => ($row['label'] ?? '') === $label);
    }

    // ------------------------------------------------------------------ existing data

    public function test_existing_openings_are_unfix_without_a_rate_and_every_figure_stays_the_same(): void
    {
        $existing = DB::table('tbl_opening')->where('branch', '<>', $this->branch)->get();
        foreach ($existing as $opening) {
            $this->assertSame(OpeningPricing::UNFIX, (int) $opening->openingtype, 'opening #'.$opening->id);
            $this->assertSame(OpeningPricing::NO_HEDGE, (int) $opening->openinghedgetype);
            $this->assertEquals(0, (float) $opening->metalozrate);
            $this->assertEquals(0, (float) $opening->totalmetalvalue);
        }
        $this->assertSame(0, DB::table('tbl_fix_metal')->where('opening_id', '>', 0)->count());

        $before = OpeningFigures::collect();

        // re-save every existing opening the way both UIs do now (rates typed but Unfix W/O Hedge):
        // nothing is priced, no fixing is raised, every report reads exactly as before
        foreach ($existing as $opening) {
            DB::table('tbl_opening')->where('id', $opening->id)->update(OpeningPricing::headerColumns(['openingtype' => 1, 'openinghedgetype' => 2, 'metalozrate' => 2500], (int) $opening->from_party));
            OpeningPricing::sync((int) $opening->id);
        }
        $this->assertSame(0, DB::table('tbl_fix_metal')->where('opening_id', '>', 0)->count());
        $this->assertSame(0, (int) DB::table('tbl_opening_details')->where('metalvalue', '<>', 0)->count());

        $after = OpeningFigures::collect();
        foreach (array_keys($before) as $part) {
            $this->assertSame($before[$part], $after[$part], 'figures changed: '.$part);
        }
        $this->assertNull($this->tbLine((new TrialBalanceService)->build(null, null, null), TrialBalanceService::SYSTEM['stock_metal'][0]));
    }

    // ------------------------------------------------------------------ Fix

    public function test_a_fix_gold_opening_owes_the_shareholder_money_and_no_grams(): void
    {
        $id = $this->classicPost(['openingtype' => 2, 'openinghedgetype' => 1, 'metalozrate' => self::OZ, 'metalexchangerate' => self::USD_AED, 'karatrates' => '0']);
        $value = $this->goldValue();
        $opening = DB::table('tbl_opening')->where('id', $id)->first();

        // Fix is never hedged; Rate (g) follows Rate (Ounce) and $/AED as on Enter Bill
        $this->assertSame(OpeningPricing::FIX, (int) $opening->openingtype);
        $this->assertSame(OpeningPricing::NO_HEDGE, (int) $opening->openinghedgetype);
        $this->assertEqualsWithDelta(BillMath::gramRateFromOzRate(self::OZ, self::USD_AED), (float) $opening->metalgrate, 0.0001);
        $this->assertEqualsWithDelta($value, (float) $opening->totalmetalvalue, 0.001);
        $this->assertEqualsWithDelta($value, (float) DB::table('tbl_opening_details')->where('opening_id', $id)->value('metalvalue'), 0.001);
        $this->assertSame(0, DB::table('tbl_fix_metal')->where('opening_id', $id)->count());

        // the shareholder: money, no grams
        $balance = fetchpartbal($this->shareholder);
        $this->assertEqualsWithDelta(0, $balance[1], 0.0001);
        $this->assertEqualsWithDelta(-($value + 500), $balance[2], 0.001);
        $this->assertEqualsWithDelta(0, PartyBalanceService::metalBalances([$this->shareholder])[$this->shareholder][Metal::GOLD] ?? 0, 0.0001);

        // the Trial Balance: Dr Metal Stock + Metal Stock Making, Cr the shareholder, balanced
        $report = (new TrialBalanceService)->build(null, null, $this->branch);
        $this->assertTrue($report['balanced']);
        $this->assertEqualsWithDelta($value, $this->tbLine($report, TrialBalanceService::SYSTEM['stock_metal'][0])['debit'], 0.001);
        $this->assertEqualsWithDelta(500, $this->tbLine($report, 'Metal Stock Making (Metal Openings)')['debit'], 0.001);
        $this->assertEqualsWithDelta($value + 500, $this->tbLine($report, Party::DEFAULT_SHAREHOLDER_NAME)['credit'], 0.001);
        $this->assertNull($this->tbLine($report, 'Purchases — Metal'));

        // the gold sheet: the stock comes in, the shareholder's metal account does not move
        $sheet = (new MetalLedgerService)->build(Metal::GOLD, null, null, $this->branch);
        $row = collect($sheet['rows'])->first(fn ($r) => (int) ($r['id'] ?? 0) === $id && $r['kind'] === 'metal_opening');
        $this->assertSame('Metal Opening (Fix)', $row['type']);
        $this->assertEqualsWithDelta(92, $row['physical_in'], 0.0001);
        $this->assertEqualsWithDelta(0, $row['party_in'], 0.0001);
        $this->assertEqualsWithDelta(-fetchpartbal($this->shareholder)[1], $sheet['closing']['party'], 0.0001);

        // the Party Statement: a money credit, no grams, ending on the balance
        $statement = PartyStatement::build($this->shareholder, null, null);
        $srow = collect($statement['rows'])->firstWhere('type', 'Metal Opening (Fix)');
        $this->assertEqualsWithDelta(0, $srow['metal_credit'], 0.0001);
        $this->assertEqualsWithDelta($value + 500, $srow['currency_credit'], 0.001);
        $last = end($statement['rows']);
        $this->assertEqualsWithDelta($balance[2], $last['currency_balance'], 0.001);

        // the Stock Ledger: a PRICED layer at metal value + making (not deemed)
        $stock = collect((new StockLedgerService)->summary(null, null, $this->branch, ['item' => $this->gold])['rows'])->firstWhere('key', 'i:'.$this->gold);
        $this->assertEqualsWithDelta($value + 500, $stock['in']['value'], 0.01);
        $this->assertFalse($stock['deemed']);

        // Opening Balances: the entry posts both stock lines, the summary still balances
        $entry = (new OpeningBalances($this->branch))->entry(OpeningBalances::METAL, $id);
        $this->assertSame('Fix', $entry['opening_type']);
        $this->assertEqualsWithDelta($value + 500, $entry['base'], 0.001);
        $this->assertCount(3, $entry['lines']);
        $summary = (new OpeningBalanceReports($this->branch))->report(OpeningBalanceReports::SUMMARY);
        $this->assertTrue($summary['balanced']);
        $stockRow = collect($summary['rows'])->firstWhere('kind', OpeningBalances::CATEGORIES['stock']);
        $this->assertEqualsWithDelta($value + 500, $stockRow['debit'], 0.001);
        // ... and agrees with the Trial Balance's two stock lines
        $this->assertEqualsWithDelta($this->tbLine($report, TrialBalanceService::SYSTEM['stock_metal'][0])['debit'] + $this->tbLine($report, 'Metal Stock Making (Metal Openings)')['debit'], $stockRow['debit'], 0.001);
        $stockReport = (new OpeningBalanceReports($this->branch))->report(OpeningBalanceReports::STOCK, Metal::GOLD);
        $this->assertEqualsWithDelta($value, collect($stockReport['rows'])->firstWhere('_kind', 'total')['metalvalue'], 0.001);
        $this->assertSame('Fix', collect($stockReport['rows'])->firstWhere('_kind', 'row')['opening_type']);

        // the audit log records the new fields
        $snapshot = json_decode((string) DB::table('tbl_opening_audit')->where('opening_id', $id)->where('action', 'Added')->value('snapshot_json'), true);
        $this->assertSame('Fix', $snapshot['type']);
        $this->assertEqualsWithDelta($value, (float) $snapshot['metal_value'], 0.001);
    }

    public function test_the_karat_rates_switch_prices_gold_at_its_karat_rate(): void
    {
        MetalRates::set('22-OFX', 400);

        $linked = $this->classicPost(['openingtype' => 2, 'metalozrate' => self::OZ, 'metalexchangerate' => self::USD_AED, 'karatrates' => '1']);
        // 100 g gross × 400 a gross gram
        $this->assertEqualsWithDelta(40000, (float) DB::table('tbl_opening')->where('id', $linked)->value('totalmetalvalue'), 0.001);

        $manual = $this->classicPost(['openingtype' => 2, 'metalozrate' => self::OZ, 'metalexchangerate' => self::USD_AED, 'karatrates' => '0']);
        $this->assertEqualsWithDelta($this->goldValue(), (float) DB::table('tbl_opening')->where('id', $manual)->value('totalmetalvalue'), 0.001);
    }

    public function test_a_fix_opening_needs_a_rate_in_both_uis(): void
    {
        $this->post('/openmetal?branch='.$this->branch, [
            'saveopenmetal' => '1', 'openmetalbranch' => $this->branch, 'date' => '01/02/2026', 'from_party' => $this->shareholder, 'openingtype' => 2, 'metalozrate' => '',
            'item_id' => [$this->gold], 'productqty' => [1], 'productgweight' => [100], 'productpweight' => [92],
            'productunitmaking' => [5], 'producttotalmaking' => [500], 'productbarcodeable' => [2], 'productdesc' => ['x'], 'productpurity' => [0.92],
        ]);
        $this->assertFalse(DB::table('tbl_opening')->where('branch', $this->branch)->exists());

        Livewire::test(CreateOpening::class)
            ->fillForm(['branch' => $this->branch, 'date' => '2026-02-01', 'from_party' => $this->shareholder, 'openingtype' => 2, 'metalozrate' => null,
                'lines' => [$this->line($this->gold, 100, 0.92, 5)]])
            ->call('create')
            ->assertHasFormErrors(['metalozrate']);
        $this->assertFalse(DB::table('tbl_opening')->where('branch', $this->branch)->exists());
    }

    public function test_the_filament_form_saves_a_fix_opening_and_the_edit_turns_it_back_to_unfix(): void
    {
        Livewire::test(CreateOpening::class)
            ->fillForm(['branch' => $this->branch, 'date' => '2026-02-01', 'from_party' => $this->shareholder, 'openingtype' => 2,
                'metalozrate' => self::OZ, 'metalexchangerate' => self::USD_AED, 'karatrates' => false, 'lines' => [$this->line($this->gold, 100, 0.92, 5)]])
            ->call('create')
            ->assertHasNoFormErrors();

        $id = (int) DB::table('tbl_opening')->where('branch', $this->branch)->max('id');
        $this->assertEqualsWithDelta($this->goldValue(), (float) DB::table('tbl_opening')->where('id', $id)->value('totalmetalvalue'), 0.001);
        $this->assertEqualsWithDelta(-($this->goldValue() + 500), fetchpartbal($this->shareholder)[2], 0.001);

        DB::table('tbl_item_nonbarcode')->where('item_id', $this->gold)->where('branch', $this->branch)->exists()
            || DB::table('tbl_item_nonbarcode')->insert(['item_id' => $this->gold, 'rem_qty' => 1, 'rem_gweight' => 100, 'rem_pweight' => 92, 'branch' => $this->branch]);

        Livewire::test(EditOpening::class, ['record' => $id])
            ->assertFormSet(['openingtype' => OpeningPricing::FIX])
            ->fillForm(['openingtype' => OpeningPricing::UNFIX, 'openinghedgetype' => OpeningPricing::NO_HEDGE])
            ->call('save')
            ->assertHasNoFormErrors();

        BalanceCache::flush();
        $opening = DB::table('tbl_opening')->where('id', $id)->first();
        $this->assertSame(OpeningPricing::UNFIX, (int) $opening->openingtype);
        $this->assertEquals(0, (float) $opening->metalozrate);
        $this->assertEquals(0, (float) $opening->totalmetalvalue);
        $this->assertEqualsWithDelta(-92, fetchpartbal($this->shareholder)[1], 0.0001);
        $this->assertEqualsWithDelta(-500, fetchpartbal($this->shareholder)[2], 0.001);
    }

    // ------------------------------------------------------------------ Unfix + Hedge

    public function test_an_unfix_hedged_gold_and_silver_opening_raises_one_fixing_per_metal(): void
    {
        Livewire::test(CreateOpening::class)
            ->fillForm(['branch' => $this->branch, 'date' => '2026-02-01', 'from_party' => $this->shareholder, 'openingtype' => 1, 'openinghedgetype' => 1,
                'metalozrate' => self::OZ, 'metalexchangerate' => self::USD_AED, 'karatrates' => false,
                'lines' => [$this->line($this->gold, 100, 0.92, 5), $this->line($this->silverItem, 1000, 0.925, 0.2)]])
            ->call('create')
            ->assertHasNoFormErrors();

        $id = (int) DB::table('tbl_opening')->where('branch', $this->branch)->max('id');
        $gold = $this->goldValue();
        $silver = round(925 * 3.5, 2); // 1,000 g × 0.925 = 925 g pure at the silver rate 3.5 a pure gram

        $fixings = DB::table('tbl_fix_metal')->where('opening_id', $id)->orderBy('id')->get()->keyBy(fn ($f) => (int) $f->metal_type_id);
        $this->assertCount(2, $fixings);
        $this->assertSame(OpeningPricing::HEDGE_FIXING_TYPE, (int) $fixings[Metal::GOLD]->type);
        $this->assertSame($this->shareholder, (int) $fixings[Metal::GOLD]->party);
        $this->assertSame('Opening #'.$id, $fixings[Metal::GOLD]->fixingrefnumber);
        $this->assertEqualsWithDelta(92, $fixings[Metal::GOLD]->pweight, 0.0001);
        $this->assertEqualsWithDelta($gold, $fixings[Metal::GOLD]->amount, 0.01);
        $this->assertEqualsWithDelta(self::OZ, $fixings[Metal::GOLD]->metalozrate, 0.0001);
        $this->assertEqualsWithDelta(925, $fixings[$this->silver]->pweight, 0.0001);
        $this->assertEqualsWithDelta($silver, $fixings[$this->silver]->amount, 0.01);
        $this->assertEqualsWithDelta(3.5, $fixings[$this->silver]->metalgrate, 0.0001);

        // the shareholder's grams are fixed into money: no metal per metal, money = making + both fixings
        $metals = PartyBalanceService::metalBalances([$this->shareholder])[$this->shareholder];
        $this->assertEqualsWithDelta(0, $metals[Metal::GOLD] ?? 0, 0.0001);
        $this->assertEqualsWithDelta(0, $metals[$this->silver] ?? 0, 0.0001);
        $this->assertEqualsWithDelta(-(500 + 200 + $gold + $silver), fetchpartbal($this->shareholder)[2], 0.01);

        // the Trial Balance: making to stock, the fixings as any Metal Fixing — Buy; balanced
        $report = (new TrialBalanceService)->build(null, null, $this->branch);
        $this->assertTrue($report['balanced']);
        $this->assertEqualsWithDelta($gold + $silver, $this->tbLine($report, 'Metal Fixing — Buy')['debit'], 0.01);
        $this->assertEqualsWithDelta(700, $this->tbLine($report, 'Metal Stock Making (Metal Openings)')['debit'], 0.001);
        $this->assertNull($this->tbLine($report, TrialBalanceService::SYSTEM['stock_metal'][0]));

        // each metal sheet: the stock in, the shareholder in and out again
        foreach ([Metal::GOLD => 92, $this->silver => 925] as $metal => $grams) {
            $sheet = (new MetalLedgerService)->build($metal, null, null, $this->branch);
            $this->assertEqualsWithDelta($grams, $sheet['closing']['physical'], 0.0001);
            $this->assertEqualsWithDelta(0, $sheet['closing']['party'], 0.0001);
        }

        // an edit re-raises them (new weight, new amount); a delete removes them
        $old = $fixings->pluck('id')->all();
        DB::table('tbl_item_nonbarcode')->insertOrIgnore([
            ['item_id' => $this->gold, 'rem_qty' => 1, 'rem_gweight' => 100, 'rem_pweight' => 92, 'branch' => $this->branch],
        ]);
        Livewire::test(EditOpening::class, ['record' => $id])
            ->assertFormSet(['openinghedgetype' => OpeningPricing::HEDGE])
            ->fillForm(['metalozrate' => self::OZ, 'karatrates' => false, 'lines' => [$this->line($this->gold, 50, 0.92, 5), $this->line($this->silverItem, 1000, 0.925, 0.2)]])
            ->call('save')
            ->assertHasNoFormErrors();
        $again = DB::table('tbl_fix_metal')->where('opening_id', $id)->get()->keyBy(fn ($f) => (int) $f->metal_type_id);
        $this->assertCount(2, $again);
        $this->assertEmpty(array_intersect($old, $again->pluck('id')->all()));
        $this->assertEqualsWithDelta(46, $again[Metal::GOLD]->pweight, 0.0001);
        $this->assertEqualsWithDelta($this->goldValue(46), $again[Metal::GOLD]->amount, 0.01);

        app(LegacyDeleter::class)->deleteOpening($id, $this->admin->userid);
        $this->assertSame(0, DB::table('tbl_fix_metal')->where('opening_id', $id)->count());
        $this->assertSame(0, DB::table('tbl_fix_metal')->whereIn('id', $again->pluck('id'))->count());
    }

    public function test_the_classic_pages_show_and_save_the_settings(): void
    {
        $this->get('/openmetal?branch='.$this->branch)->assertOk()
            ->assertSee('name="openingtype"', false)->assertSee('name="openinghedgetype"', false)->assertSee('name="metalozrate"', false)->assertSee('ej-karat-link', false);

        $id = $this->classicPost(['openingtype' => 1, 'openinghedgetype' => 1, 'metalozrate' => self::OZ, 'metalexchangerate' => self::USD_AED, 'karatrates' => '0']);
        $this->assertSame(1, DB::table('tbl_fix_metal')->where('opening_id', $id)->count());

        $this->get('/editopening?id='.$id)->assertOk()->assertSee('name="openingtype"', false);
        $this->get('/viewopening?id='.$id)->assertOk()->assertSee('Fixing #');
        $this->get('/viewopeningsm')->assertOk()->assertSee('W/O Hedge');

        // the Classic edit: Fix now — the hedge goes, the metal is owed in money
        $this->post('/editopening?id='.$id, [
            'saveeditopenning' => '1', 'editopenningbranch' => $this->branch, 'date' => '01/02/2026', 'from_party' => $this->shareholder,
            'openingtype' => 2, 'openinghedgetype' => 1, 'metalozrate' => self::OZ, 'metalexchangerate' => self::USD_AED, 'karatrates' => '0',
            'totalquantityshow' => 1, 'totalgweightshow' => 100, 'totalpweightshow' => 92,
            'item_id' => [$this->gold], 'productindetailsid' => [''], 'productqty' => [1], 'productgweight' => [100], 'productpweight' => [92],
            'productunitmaking' => [5], 'producttotalmaking' => [500], 'productbarcodeable' => [2], 'productdesc' => ['OFX 22K'], 'productpurity' => [0.92],
        ])->assertRedirect();
        $this->assertSame(0, DB::table('tbl_fix_metal')->where('opening_id', $id)->count());
        $this->assertSame(OpeningPricing::FIX, (int) DB::table('tbl_opening')->where('id', $id)->value('openingtype'));
        $this->assertEqualsWithDelta(-($this->goldValue() + 500), fetchpartbal($this->shareholder)[2], 0.001);
    }

    public function test_the_filament_view_and_list_show_the_settings(): void
    {
        $id = $this->classicPost(['openingtype' => 1, 'openinghedgetype' => 1, 'metalozrate' => self::OZ, 'metalexchangerate' => self::USD_AED, 'karatrates' => '0']);
        $fixing = (int) DB::table('tbl_fix_metal')->where('opening_id', $id)->value('id');

        $this->get(OpeningResource::getUrl('view', ['record' => $id]))
            ->assertOk()->assertSee('Hedge fixings')->assertSee('Fixing #'.$fixing)->assertSee('Rate (Ounce)');

        Livewire::test(ListOpenings::class)
            ->assertSuccessful()
            ->assertTableColumnStateSet('openingtype', 'Unfix', $id)
            ->assertTableColumnStateSet('openinghedgetype', 'Hedge', $id);

        // the fixing says where it came from
        $this->assertSame('Follows Opening #'.$id, DocumentFixing::linkLabel(DB::table('tbl_fix_metal')->where('id', $fixing)->first()));
    }

    // ------------------------------------------------------------------ Opening Balances: Stock tab

    public function test_the_opening_balances_stock_tab_posts_a_fix_opening(): void
    {
        Livewire::test(OpeningBalancesPage::class, ['branch' => $this->branch])
            ->set('tab', 'stock')
            ->set('date', '2026-01-01')
            ->set('stockType', OpeningPricing::FIX)
            ->set('stockRate', (string) self::OZ)
            ->set('stockKarat', false)
            ->set('stockInputs.'.$this->gold, ['gweight' => '100', 'qty' => '1', 'making' => '5'])
            ->assertSee('Rate (Ounce)')
            ->assertSee('Fix: the metal value')
            ->callAction('post', ['closing_password' => null], ['tab' => 'stock'])
            ->assertHasNoActionErrors();

        $opening = DB::table('tbl_opening')->where('branch', $this->branch)->orderByDesc('id')->first();
        $this->assertSame(OpeningPricing::FIX, (int) $opening->openingtype);
        $this->assertEqualsWithDelta($this->goldValue(), (float) $opening->totalmetalvalue, 0.001);
        $this->assertEqualsWithDelta(-($this->goldValue() + 500), fetchpartbal($this->shareholder)[2], 0.001);
        $this->assertEqualsWithDelta(0, fetchpartbal($this->shareholder)[1], 0.0001);
    }

    public function test_a_fix_barcoded_piece_is_priced_in_the_stock_ledger(): void
    {
        $ring = $this->row('tbl_item', ['item_code' => 'OFX-RING', 'description' => 'OFX ring', 'karat' => '22-OFX', 'barcodeable' => 1,
            'standard_purity' => 0.92, 'actual_purity' => 0.92, 'metal_type_id' => Metal::GOLD]);

        Livewire::test(OpeningBalancesPage::class, ['branch' => $this->branch])
            ->set('date', '2026-01-01')
            ->set('stockType', OpeningPricing::FIX)
            ->set('stockRate', (string) self::OZ)
            ->set('stockKarat', false)
            ->set('stockInputs.'.$ring, ['weights' => '10', 'making' => '5'])
            ->callAction('post', ['closing_password' => null], ['tab' => 'stock'])
            ->assertHasNoActionErrors();

        $barcode = (string) DB::table('tbl_item_barcode')->where('item_id', $ring)->value('barcode');
        $row = collect((new StockLedgerService)->summary(null, null, $this->branch, ['item' => $ring])['rows'])->firstWhere('key', 'b:'.$barcode);
        // 10 g × 0.92 = 9.2 g pure at the opening's rate + 10 g × 5 making
        $this->assertEqualsWithDelta($this->goldValue(9.2) + 50, $row['in']['value'], 0.02);
        $this->assertFalse($row['deemed']);
    }
}
