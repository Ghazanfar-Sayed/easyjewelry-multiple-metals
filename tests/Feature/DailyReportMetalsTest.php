<?php

namespace Tests\Feature;

use App\Filament\Pages\DailyReport\Exchanges;
use App\Filament\Pages\DailyReport\Fixings;
use App\Filament\Pages\DailyReport\MetalTransactions;
use App\Filament\Pages\DailyReport\Purchases;
use App\Filament\Pages\DailyReport\ReportSection;
use App\Filament\Pages\DailyReport\Revaluations;
use App\Filament\Pages\DailyReport\Sales;
use App\Models\MetalRevaluation;
use App\Models\User;
use App\Support\BalanceCache;
use App\Support\Metal;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The Daily Report's grams per metal (App\Support\DailyReportMetals), Classic /dailyreport and the
 * Filament sections: a section where more than one metal has grams shows every gram cell and total as
 * one line per metal; a section of one metal (a Gold-only branch, or a day that moved one metal) shows
 * the figures exactly as before (no metal names).
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/DailyReportMetalsTest.php
 */
class DailyReportMetalsTest extends TestCase
{
    use InsertsLegacyRows;

    /** A day the seeders leave empty. */
    private const DATE = '2001-03-04';

    private int $goldBranch;

    private int $mixed;

    private int $silver;

    /** @var array<string, int> */
    private array $item = [];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        config(['legacy.branch_limit' => 100]);

        $this->goldBranch = $this->row('tbl_branch', ['name' => 'DRM Gold Branch']);
        $this->mixed = $this->row('tbl_branch', ['name' => 'DRM Mixed Branch']);
        $this->silver = $this->row('tbl_metal_type', ['name' => 'DRM Silver', 'rate' => 3.5]);

        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->goldBranch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->mixed, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->mixed, 'metal_type_id' => $this->silver],
        ]);
        Metal::flush();

        $this->item = [
            'gold' => $this->row('tbl_item', ['item_code' => 'DRM-GOLD', 'description' => 'DRM gold', 'karat' => '22', 'barcodeable' => 0, 'metal_type_id' => Metal::GOLD]),
            'silver' => $this->row('tbl_item', ['item_code' => 'DRM-SILVER', 'description' => 'DRM silver', 'karat' => '925', 'barcodeable' => 0, 'metal_type_id' => $this->silver]),
        ];
        $party = $this->row('tbl_party', ['party_name' => 'DRM Party', 'type' => 1, 'currency' => 1, 'branch' => $this->mixed]);

        // an invoice of 31 g: a gold line of 10 g, a silver line of 20 g, 1 g on the header only (Gold)
        $this->document('tbl_invoice', 'tbl_invoice_details', 'invoice_id', $party, $this->mixed, 31, [['gold', 10], ['silver', 20]]);
        // a silver-only bill, and on the Gold-only branch an invoice of 7 g
        $this->document('tbl_bill', 'tbl_bill_details', 'bill_id', $party, $this->mixed, 5, [['silver', 5]]);
        $this->document('tbl_invoice', 'tbl_invoice_details', 'invoice_id', $party, $this->goldBranch, 7, [['gold', 7]]);

        // fixings: sell 2 g of gold, buy 6 g of silver
        foreach ([[1, Metal::GOLD, 2, 500], [2, $this->silver, 6, 20]] as [$type, $metal, $pweight, $amount]) {
            $this->row('tbl_fix_metal', ['type' => $type, 'metal_type_id' => $metal, 'pweight' => $pweight, 'amount' => $amount, 'exchangerate' => 1, 'currency' => 1, 'party' => $party, 'branch' => $this->mixed, 'date' => self::DATE, 'created_at' => self::DATE.' 10:00:00']);
        }

        // an exchange: 3 g of gold out, 4 g of silver in
        $exchange = $this->row('tbl_exchange_metal', ['date' => self::DATE, 'party' => $party, 'branch' => $this->mixed, 'created_at' => self::DATE.' 11:00:00']);
        $this->row('tbl_exchange_metal_details', ['exchange_metal_id' => $exchange, 'item_id' => $this->item['gold'], 'type' => 1, 'gweight' => 3, 'pweight' => 2.7, 'branch' => $this->mixed]);
        $this->row('tbl_exchange_metal_details', ['exchange_metal_id' => $exchange, 'item_id' => $this->item['silver'], 'type' => 2, 'gweight' => 4, 'pweight' => 3.7, 'branch' => $this->mixed]);

        // a metal voucher of 1.5 g gold and 2.5 g silver
        $voucher = $this->row('tbl_transaction_metal_main', ['type' => 2, 'party' => $party, 'branch' => $this->mixed, 'date' => self::DATE]);
        foreach ([['gold', 1.5], ['silver', 2.5]] as [$item, $grams]) {
            $this->row('tbl_transaction_metal', ['transaction_metal_id' => $voucher, 'item_id' => $this->item[$item], 'gweight' => $grams, 'pweight' => $grams, 'party' => $party, 'branch' => $this->mixed, 'date' => self::DATE, 'created_at' => self::DATE.' 12:00:00']);
        }

        // a posted revaluation of +0.5 g: 0.2 g on a silver line, the rest Gold
        $revaluation = $this->row('tbl_metal_revaluation', ['reference' => 'DRM-RV', 'date' => self::DATE, 'branch' => $this->mixed, 'status' => MetalRevaluation::STATUS_POSTED, 'line_count' => 1, 'weight_difference' => 0.5, 'amount_difference' => 10, 'created_at' => self::DATE.' 13:00:00']);
        $this->row('tbl_metal_revaluation_details', ['revaluation_id' => $revaluation, 'item_id' => $this->item['silver'], 'weight_difference' => 0.2, 'branch' => $this->mixed]);

        $this->admin = User::where('role', 1)->firstOrFail();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        Metal::flush();

        parent::tearDown();
    }

    /** @param  list<array{0: string, 1: float}>  $lines  [item, gross grams] */
    private function document(string $table, string $details, string $key, int $party, int $branch, float $gweight, array $lines): int
    {
        $id = $this->row($table, ['date' => self::DATE, 'party' => $party, 'currency' => 1, 'exchangerate' => 1, 'branch' => $branch, 'totalgweight' => $gweight, 'total' => 100, 'created_at' => self::DATE.' 09:00:00']);
        foreach ($lines as [$item, $grams]) {
            $this->row($details, [$key => $id, 'item_id' => $this->item[$item], 'description' => $item, 'quantity' => 1, 'gweight' => $grams, 'pweight' => $grams, 'branch' => $branch]);
        }

        return $id;
    }

    private function g(float $grams): string
    {
        return number_format($grams, ReportSection::weightAccuracy());
    }

    /** The text of a cell, without its markup. */
    private function text(?string $html): string
    {
        return trim(preg_replace('/\s+/', ' ', strip_tags((string) $html)));
    }

    private function range(): array
    {
        return [self::DATE, self::DATE];
    }

    public function test_the_filament_sections_show_one_line_per_metal_on_a_mixed_branch(): void
    {
        $sales = Sales::rows($this->range(), $this->mixed);
        $this->assertCount(2, $sales);
        $this->assertSame('Gold '.$this->g(11).' g DRM Silver '.$this->g(20).' g', $this->text($sales[0]['gweight']));
        $this->assertSame('Gold '.$this->g(11).' g DRM Silver '.$this->g(20).' g', $this->text($sales[1]['gweight']));

        // a section with one metal only (the silver bill): its figures as before, no metal names
        $purchases = Purchases::rows($this->range(), $this->mixed);
        $this->assertSame(ReportSection::weight(5), $purchases[0]['gweight']);
        $this->assertSame(ReportSection::bold(ReportSection::weight(5)), end($purchases)['gweight']);

        // fixings: net pure weight per metal (a sell subtracts, a buy adds); money unchanged
        $fixings = Fixings::rows($this->range(), $this->mixed);
        $this->assertSame('Gold '.$this->g(2).' g', $this->text($fixings[0]['pweight']));
        $this->assertSame('Gold '.$this->g(-2).' g DRM Silver '.$this->g(6).' g', $this->text(end($fixings)['pweight']));
        $this->assertStringContainsString(number_format(480, ReportSection::amountAccuracy()), end($fixings)['amount']);

        $exchanges = array_values(array_filter(Exchanges::rows($this->range(), $this->mixed), fn ($r) => str_contains($this->text($r['gweightin']), 'DRM Silver')));
        $this->assertCount(1, $exchanges);
        $this->assertSame('Gold '.$this->g(3).' g', $this->text($exchanges[0]['gweightout']));
        $this->assertSame('DRM Silver '.$this->g(3.7).' g', $this->text($exchanges[0]['pweightin']));

        $vouchers = MetalTransactions::rows($this->range(), $this->mixed);
        $this->assertSame('Gold '.$this->g(1.5).' g DRM Silver '.$this->g(2.5).' g', $this->text($vouchers[0]['gweight']));

        $revaluations = Revaluations::rows($this->range(), $this->mixed);
        $this->assertSame('Gold '.$this->g(0.3).' g DRM Silver '.$this->g(0.2).' g', $this->text(end($revaluations)['weight_difference']));
    }

    public function test_a_gold_only_branch_shows_the_figures_as_before(): void
    {
        $sales = Sales::rows($this->range(), $this->goldBranch);

        $this->assertSame(ReportSection::weight(7), $sales[0]['gweight']);
        $this->assertSame(ReportSection::bold(ReportSection::weight(7)), end($sales)['gweight']);
    }

    public function test_every_branch_with_gold_only_movement_shows_the_figures_as_before(): void
    {
        // another day: one gold invoice of 9 g (Silver and Platinum exist, but only Gold moved)
        $party = (int) DB::table('tbl_party')->where('party_name', 'DRM Party')->value('id');
        $id = $this->row('tbl_invoice', ['date' => '2001-03-07', 'party' => $party, 'currency' => 1, 'exchangerate' => 1, 'branch' => $this->mixed, 'totalgweight' => 9, 'total' => 100]);
        $this->row('tbl_invoice_details', ['invoice_id' => $id, 'item_id' => $this->item['gold'], 'description' => 'gold', 'quantity' => 1, 'gweight' => 9, 'pweight' => 9, 'branch' => $this->mixed]);

        $sales = Sales::rows(['2001-03-07', '2001-03-07'], 'branch');
        $this->assertSame(ReportSection::weight(9), $sales[0]['gweight']);
        $this->assertSame(ReportSection::bold(ReportSection::weight(9)), end($sales)['gweight']);

        $this->admin->branch = 0;
        $this->actingAs($this->admin)->get('/dailyreport?fromdate=07/03/2001')->assertOk()
            ->assertSee($this->g(9).' <b>g</b>', false)
            ->assertDontSee('Gold '.$this->g(9), false);
    }

    public function test_one_metal_asked_for_keeps_its_grams_and_rows_only(): void
    {
        $sales = Sales::rows($this->range(), $this->mixed, $this->silver);
        $this->assertCount(2, $sales);
        $this->assertSame('DRM Silver '.$this->g(20).' g', $this->text($sales[0]['gweight']));

        // the silver-only bill is not on Gold
        $this->assertCount(1, Purchases::rows($this->range(), $this->mixed, Metal::GOLD), 'the total row only');

        $fixings = Fixings::rows($this->range(), $this->mixed, $this->silver);
        $this->assertCount(2, $fixings);
        $this->assertSame('DRM Silver '.$this->g(6).' g', $this->text(end($fixings)['pweight']));
    }

    public function test_the_classic_page_splits_the_grams_per_metal(): void
    {
        $this->admin->branch = $this->mixed;
        $html = $this->actingAs($this->admin)->get('/dailyreport?fromdate=04/03/2001')->assertOk()->getContent();
        $text = preg_replace('/\s+/', ' ', strip_tags($html));

        $this->assertStringContainsString('Gold '.$this->g(11).' g DRM Silver '.$this->g(20).' g', $text);
        $this->assertStringContainsString('Gold '.$this->g(-2).' g DRM Silver '.$this->g(6).' g', $text);
        $this->assertStringContainsString('Gold '.$this->g(0.3).' g DRM Silver '.$this->g(0.2).' g', $text);

        $this->admin->branch = $this->goldBranch;
        $this->actingAs($this->admin)->get('/dailyreport?fromdate=04/03/2001')->assertOk()
            ->assertSee($this->g(7).' <b>g</b>', false)
            ->assertDontSee('Gold '.$this->g(7), false)
            ->assertDontSee('DRM Silver '.$this->g(4), false);
    }
}
