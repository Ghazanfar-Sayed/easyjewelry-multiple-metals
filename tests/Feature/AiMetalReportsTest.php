<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Ai\Tools\BusinessSummary;
use App\Services\Ai\Tools\RunReport;
use App\Services\Ai\Tools\ToolContext;
use App\Support\BalanceCache;
use App\Support\Metal;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The AI assistant's reports with the metal types: run_report takes an optional metal (a name or an
 * id); without it, a report that shows grams comes back with one block per metal (and the money once
 * on "All metals"), never adding grams of different metals. business_summary gives its grams per metal.
 *
 * A branch trading Gold and "AIM Silver": an invoice of 31 g (a gold line of 10 g, a silver line of
 * 20 g, 1 g on the header only = Gold) and a silver bill of 5 g, both Fix.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/AiMetalReportsTest.php
 */
class AiMetalReportsTest extends TestCase
{
    use InsertsLegacyRows;

    private const DATE = '2001-03-05';

    private const CONVERSATION = 999990;

    private int $mixed;

    private int $silver;

    /** @var array<string, int> */
    private array $item = [];

    private ToolContext $context;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        config(['legacy.branch_limit' => 100]);

        $this->mixed = $this->row('tbl_branch', ['name' => 'AIM Mixed Branch']);
        $this->silver = $this->row('tbl_metal_type', ['name' => 'AIM Silver', 'rate' => 3.5]);
        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->mixed, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->mixed, 'metal_type_id' => $this->silver],
        ]);
        Metal::flush();

        $this->item = [
            'gold' => $this->row('tbl_item', ['item_code' => 'AIM-GOLD', 'description' => 'AIM gold', 'karat' => '22', 'barcodeable' => 0, 'metal_type_id' => Metal::GOLD]),
            'silver' => $this->row('tbl_item', ['item_code' => 'AIM-SILVER', 'description' => 'AIM silver', 'karat' => '925', 'barcodeable' => 0, 'metal_type_id' => $this->silver]),
        ];
        $party = $this->row('tbl_party', ['party_name' => 'AIM Party', 'type' => 1, 'currency' => 1, 'branch' => $this->mixed]);

        $this->document('tbl_invoice', 'tbl_invoice_details', 'invoice_id', ['invoicetype' => 2], $party, 31, [['gold', 10], ['silver', 20]]);
        $this->document('tbl_bill', 'tbl_bill_details', 'bill_id', ['billtype' => 2], $party, 5, [['silver', 5]]);

        $admin = User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail();
        $this->actingAs($admin);
        $this->context = new ToolContext(self::CONVERSATION, (int) $admin->userid);
        $this->context->results->forgetAll();
    }

    protected function tearDown(): void
    {
        $this->context->results->forgetAll();
        DB::rollBack();
        BalanceCache::flush();
        Metal::flush();

        parent::tearDown();
    }

    /** @param  list<array{0: string, 1: float}>  $lines  [item, grams] */
    private function document(string $table, string $details, string $key, array $type, int $party, float $gweight, array $lines): void
    {
        $id = $this->row($table, $type + [
            'date' => self::DATE, 'party' => $party, 'currency' => 1, 'exchangerate' => 1, 'branch' => $this->mixed,
            'totalgweight' => $gweight, 'totalpweight' => $gweight, 'subtotal' => 100, 'total' => 100, 'created_at' => self::DATE.' 09:00:00',
        ]);
        foreach ($lines as [$item, $grams]) {
            $this->row($details, [$key => $id, 'item_id' => $this->item[$item], 'description' => $item, 'quantity' => 1, 'gweight' => $grams, 'pweight' => $grams, 'subtotal' => 50, 'branch' => $this->mixed]);
        }
    }

    private function run_report(string $report, string $metal = ''): string
    {
        return (new RunReport)->run([
            'report' => $report, 'from' => self::DATE, 'to' => self::DATE, 'branch' => $this->mixed,
            'karat' => '', 'show_zero' => false, 'metal' => $metal,
        ], $this->context);
    }

    /** @return list<array<string, mixed>> every result saved so far */
    private function results(): array
    {
        $out = [];
        for ($i = 1; ($result = $this->context->results->get('r'.$i)) !== null; $i++) {
            $out[] = $result;
        }

        return $out;
    }

    private function g(float $grams): string
    {
        return number_format($grams, (int) cfg('weight_accuracy'));
    }

    public function test_the_metal_argument_is_in_the_schema_and_takes_a_name_or_an_id(): void
    {
        $metal = (new RunReport)->definition()['inputSchema']['properties']['metal'];

        $this->assertContains('Gold', $metal['enum']);
        $this->assertContains('AIM Silver', $metal['enum']);
        $this->assertContains((string) $this->silver, $metal['enum']);
        $this->assertContains('', $metal['enum']);
        $this->assertStringContainsString('metal_ledger', $metal['description']);

        $this->assertNull(RunReport::metal(''));
        $this->assertSame(Metal::GOLD, RunReport::metal('gold'));
        $this->assertSame($this->silver, RunReport::metal('AIM Silver'));
        $this->assertSame($this->silver, RunReport::metal((string) $this->silver));

        $this->expectException(RuntimeException::class);
        RunReport::metal('Copper');
    }

    public function test_the_metal_ledger_is_one_block_per_metal_or_the_metal_asked_for(): void
    {
        $this->run_report('metal_ledger');
        $titles = array_column($this->results(), 'title');

        $this->assertNotEmpty(array_filter($titles, fn ($t) => str_contains($t, '— Gold.rows')), implode(' | ', $titles));
        $this->assertNotEmpty(array_filter($titles, fn ($t) => str_contains($t, '— AIM Silver.rows')), implode(' | ', $titles));

        // the silver block: the invoice's 20 g out and the bill's 5 g in
        $silver = collect($this->results())->first(fn ($r) => str_contains($r['title'], '— AIM Silver.rows'));
        $out = array_search('metal_out_g', $silver['columns'], true);
        $in = array_search('metal_in_g', $silver['columns'], true);
        $this->assertEqualsWithDelta(20, array_sum(array_map(fn ($row) => (float) $row[$out], $silver['rows'])), 0.001);
        $this->assertEqualsWithDelta(5, array_sum(array_map(fn ($row) => (float) $row[$in], $silver['rows'])), 0.001);

        // one metal asked for: that metal only
        $this->context->results->forgetAll();
        $this->run_report('metal_ledger', 'AIM Silver');
        $titles = array_column($this->results(), 'title');
        $this->assertStringContainsString('Metal ledger — AIM Silver', $titles[0]);
        $this->assertEmpty(array_filter($titles, fn ($t) => str_contains($t, 'Gold')));
    }

    public function test_a_daily_section_gives_its_grams_per_metal(): void
    {
        $this->run_report('daily_sales');
        $result = $this->results()[0];
        $gweight = array_search('gweight', $result['columns'], true);
        $this->assertSame('Gold '.$this->g(11).' g AIM Silver '.$this->g(20).' g', $result['rows'][0][$gweight]);

        $this->context->results->forgetAll();
        $this->run_report('daily_purchases', 'Gold');
        $this->assertCount(1, $this->results()[0]['rows'], 'the silver bill is not on Gold: the total row only');
    }

    public function test_sales_by_purity_keeps_money_on_all_metals_and_grams_per_metal(): void
    {
        $this->run_report('sales_by_purity');
        $results = collect($this->results())->keyBy(fn ($r) => (string) preg_replace('/^.* — /', '', $r['title']));

        $all = $results->first(fn ($r, $name) => str_starts_with($name, 'All metals (money only).rows'));
        $this->assertNotNull($all, implode(' | ', $results->keys()->all()));
        $this->assertNotContains('gweight', $all['columns']);

        $silver = $results->first(fn ($r, $name) => str_starts_with($name, 'AIM Silver.rows'));
        $gweight = array_search('gweight', $silver['columns'], true);
        $this->assertEqualsWithDelta(20, (float) $silver['rows'][0][$gweight], 0.001);
    }

    public function test_the_company_overview_gives_grams_per_metal(): void
    {
        (new BusinessSummary)->run(['from' => self::DATE, 'to' => self::DATE, 'branch' => $this->mixed, 'compare_from' => '', 'compare_to' => ''], $this->context);
        $rows = [];
        foreach ($this->results()[0]['rows'] as [$part, $figure, $value]) {
            $rows[$part.'|'.$figure] = $value;
        }

        $this->assertEqualsWithDelta(11, (float) $rows['sales|gross weight g (Gold)'], 0.001);
        $this->assertEqualsWithDelta(20, (float) $rows['sales|gross weight g (AIM Silver)'], 0.001);
        $this->assertEqualsWithDelta(5, (float) $rows['purchases|pure weight g (AIM Silver)'], 0.001);
        $this->assertArrayNotHasKey('sales|gross weight g', $rows);
        $this->assertArrayHasKey('metal rates today (per g)|AIM Silver per pure g', $rows);
    }

    public function test_every_gram_report_runs_with_and_without_a_metal(): void
    {
        foreach (RunReport::METAL_REPORTS as $report) {
            foreach (['', 'AIM Silver'] as $metal) {
                $this->assertIsString($this->run_report($report, $metal), $report.' '.$metal);
            }
        }
    }
}
