<?php

namespace Tests\Feature;

use App\Services\Reports\ReportCatalog;
use App\Services\Reports\ReportScheduler;
use App\Support\BalanceCache;
use App\Support\Metal;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The scheduled / downloadable "Metal ledger" report: one Excel sheet per metal the branch trades
 * (every metal without a branch), each the Trial Balance's metal sheet of that metal.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/MetalLedgerScheduledReportTest.php
 */
class MetalLedgerScheduledReportTest extends TestCase
{
    use InsertsLegacyRows;

    private const DATE = '2001-03-06';

    private int $goldBranch;

    private int $mixed;

    private int $silver;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();

        $this->goldBranch = $this->row('tbl_branch', ['name' => 'MLS Gold Branch']);
        $this->mixed = $this->row('tbl_branch', ['name' => 'MLS Mixed Branch']);
        $this->silver = $this->row('tbl_metal_type', ['name' => 'MLS Silver', 'rate' => 3.5]);
        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->goldBranch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->mixed, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->mixed, 'metal_type_id' => $this->silver],
        ]);
        Metal::flush();

        // a Fix bill of 8 g of silver in the mixed branch
        $item = $this->row('tbl_item', ['item_code' => 'MLS-SILVER', 'description' => 'MLS silver', 'karat' => '925', 'barcodeable' => 0, 'metal_type_id' => $this->silver]);
        $party = $this->row('tbl_party', ['party_name' => 'MLS Supplier', 'type' => 2, 'currency' => 1, 'branch' => $this->mixed]);
        $bill = $this->row('tbl_bill', ['billtype' => 2, 'billrefnumber' => 'MLS-1', 'date' => self::DATE, 'party' => $party, 'currency' => 1, 'exchangerate' => 1, 'branch' => $this->mixed, 'totalgweight' => 8, 'totalpweight' => 8, 'created_at' => self::DATE.' 09:00:00']);
        $this->row('tbl_bill_details', ['bill_id' => $bill, 'item_id' => $item, 'description' => 'silver', 'quantity' => 1, 'gweight' => 8, 'pweight' => 8, 'branch' => $this->mixed]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        Metal::flush();

        parent::tearDown();
    }

    public function test_one_sheet_per_metal_the_branch_trades(): void
    {
        $this->assertArrayHasKey('metal_ledger', ReportCatalog::REPORTS);

        $sheets = (new ReportCatalog)->build('metal_ledger', self::DATE, self::DATE, $this->mixed);
        $this->assertSame(['Gold ledger', 'MLS Silver ledger'], array_column($sheets, 'title'));

        // the silver sheet: the bill's 8 g in, on both the metal and the party side (brought forward first, total last)
        $silver = $sheets[1];
        $this->assertSame('Brought forward', $silver['rows'][0][1]);
        $bill = collect($silver['rows'])->first(fn ($row) => $row[3] === 'MLS-1');
        $this->assertNotNull($bill);
        $this->assertSame(self::DATE, $bill[0]);
        $this->assertEqualsWithDelta(8, $bill[6], 0.001);
        $total = end($silver['rows']);
        $this->assertSame('Total', $total[1]);
        $this->assertEqualsWithDelta(8, $total[6], 0.001);
        $this->assertEqualsWithDelta(8, $total[8], 0.001);

        // a Gold-only branch: one sheet; no branch: every metal
        $this->assertSame(['Gold ledger'], array_column((new ReportCatalog)->build('metal_ledger', self::DATE, self::DATE, $this->goldBranch), 'title'));
        $this->assertCount(count(Metal::options()), (new ReportCatalog)->build('metal_ledger', self::DATE, self::DATE));
    }

    public function test_the_excel_file_has_a_sheet_per_metal(): void
    {
        [$name, , $content] = app(ReportScheduler::class)->generate('metal_ledger', self::DATE, self::DATE, $this->mixed, 'xlsx');
        $tmp = tempnam(sys_get_temp_dir(), 'ejt');
        file_put_contents($tmp, $content);
        $book = IOFactory::load($tmp);
        @unlink($tmp);

        $this->assertStringEndsWith('.xlsx', $name);
        $this->assertSame(['Gold ledger', 'MLS Silver ledger'], $book->getSheetNames());
        $this->assertStringContainsString('Metal ledger', (string) $book->getSheet(0)->getCell('A2')->getValue());
    }
}
