<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\Vat\VatOnSales;
use App\Filament\Pages\Reports\Vat\VatOnSalesReturn;
use App\Filament\Pages\Reports\Vat\VatRegisterPage;
use App\Models\User;
use App\Services\FafExportService;
use App\Services\SiteConfig;
use App\Services\TrialBalanceService;
use App\Services\VatLedger;
use App\Services\VatRegisterService;
use App\Services\VatReturnService;
use App\Support\BalanceCache;
use App\Support\IncomeDocument;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Income Debit / Credit in the VAT outputs (App\Support\IncomeDocument): a Debit party line is a supply like
 * an invoice line, a Credit party line (income given back, a tax credit note) is netted like a sales return.
 *
 * In a Sharjah branch, July 2031:
 *   Debit  SR 1000 (VAT 50) + ZR 400       → box 1c 1000 / 50, box 4 400
 *   Credit SR 200 (VAT 10) + EX 100         → box 1c −200 / −10, box 5 −100
 *   Debit  OS 300                           → not reported
 *   VAT on Sales 50, on Sales Return 10     → VAT due 40 = the Trial Balance's VAT Payable
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/IncomeVatTest.php
 */
class IncomeVatTest extends TestCase
{
    use InsertsLegacyRows;

    private const FROM = '2031-07-01';

    private const TO = '2031-07-31';

    private const DATE = '2031-07-15';

    private int $branch;

    private int $debit;

    private int $credit;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        DB::table('tbl_config')->where('id', 1)->update(['trn' => '100555666700003', 'emirate' => 'DXB', 'vat_rate' => 5, 'amount_accuracy' => 2, 'classic_ui' => 1]); // Classic pages need Settings > Classic UI on
        app(SiteConfig::class)->refresh();

        $admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($admin);

        $this->branch = $this->row('tbl_branch', ['name' => 'INCVAT Branch', 'emirate' => 'SHJ']);
        $party = $this->row('tbl_party', ['party_name' => 'INCVAT Customer', 'type' => 1, 'contact_number' => 'INCVAT-'.uniqid(), 'currency' => 1, 'branch' => $this->branch, 'trn' => '100123456700003']);
        $account = $this->row('tbl_account', ['name' => 'INCVAT Commission', 'type' => 4, 'parentcategory' => 4, 'currency' => 1, 'branch' => $this->branch]);

        $header = fn (int $direction): array => ['date' => self::DATE, 'party' => $party, 'direction' => $direction, 'currency' => 1, 'exchangerate' => 1, 'branch' => $this->branch];
        $line = fn (float $amount, string $code): array => ['account' => $account, 'memo' => $code.' line', 'subtotal' => $amount, 'vat_code' => $code];

        $this->debit = IncomeDocument::save($header(IncomeDocument::DEBIT_PARTY), [$line(1000, 'SR'), $line(400, 'ZR')], (int) $admin->userid);
        $this->credit = IncomeDocument::save($header(IncomeDocument::CREDIT_PARTY), [$line(200, 'SR'), $line(100, 'EX')], (int) $admin->userid);
        IncomeDocument::save($header(IncomeDocument::DEBIT_PARTY), [$line(300, 'OS')], (int) $admin->userid);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    public function test_the_return_boxes_take_debit_lines_and_net_credit_lines(): void
    {
        $return = app(VatReturnService::class)->compute(self::FROM, self::TO);
        $box = fn (string $key): array => [$return['boxes'][$key]['amount'], $return['boxes'][$key]['vat']];

        $this->assertSame([800.0, 40.0], $box('1c'), 'debit SR 1000 / 50 less credit SR 200 / 10, in the branch emirate');
        $this->assertSame([0.0, 0.0], $box('1b'), 'the branch is in Sharjah, not the company emirate');
        $this->assertSame([400.0, 0.0], $box('4'), 'the ZR line is a zero-rated supply');
        $this->assertSame([-100.0, 0.0], $box('5'), 'the EX line given back is a negative exempt supply');
        $this->assertSame([1100.0, 40.0], $box('8'), 'the OS line is not reported');
        $this->assertSame(40.0, $return['due']);
        $this->assertSame(['SR', 'SR'], array_column($return['lines']['1c'], 'code'));
        $this->assertSame([1000.0, -200.0], array_column($return['lines']['1c'], 'amount'));
    }

    public function test_the_registers_list_debit_as_sales_and_credit_as_returns(): void
    {
        $registers = app(VatRegisterService::class);
        $income = fn (array $report): array => array_values(array_filter($report['rows'], fn (array $row): bool => $row['kind'] === 'income'));

        $sales = $income($registers->report('sales', self::DATE, self::DATE, $this->branch));
        $this->assertCount(1, $sales);
        $this->assertSame([$this->debit, 1000.0, 50.0, 'SR'], [$sales[0]['id'], $sales[0]['standard'], $sales[0]['vat'], $sales[0]['vatcodes']]);
        $this->assertSame(IncomeDocument::number($this->debit), $sales[0]['document']);

        $returns = $income($registers->report('salesreturns', self::DATE, self::DATE, $this->branch));
        $this->assertSame([[$this->credit, 200.0, 10.0]], array_map(fn (array $r): array => [$r['id'], $r['standard'], $r['vat']], $returns), 'positive, like the sales returns');

        // the lines without VAT, a credit negative
        $zero = $income($registers->report('zerorated', self::DATE, self::DATE, $this->branch));
        $this->assertEqualsCanonicalizing([400.0, -100.0, 300.0], array_column($zero, 'zero'));

        // the line view adds up to the documents
        $lines = $income($registers->lines('sales', self::DATE, self::DATE, $this->branch));
        $this->assertSame([1000.0], array_column($lines, 'standard'));
        $this->assertSame(['INCVAT Commission'], array_column($lines, 'item'));

        // by VAT code: sales less the credit
        $codes = $registers->byVatCode(self::DATE, self::DATE, $this->branch);
        $this->assertEqualsWithDelta(40.0, $codes['SR']['sales_vat'], 0.0001);
        $this->assertEqualsWithDelta(800.0, $codes['SR']['sales'], 0.0001);
    }

    public function test_the_vat_ledger_equals_the_trial_balance_vat_payable(): void
    {
        $summary = app(VatLedger::class)->summary(self::DATE, self::DATE, $this->branch);

        $this->assertEqualsWithDelta(50.0, $summary['sales']['vat'], 0.0001);
        $this->assertEqualsWithDelta(10.0, $summary['salesreturns']['vat'], 0.0001);
        $this->assertEqualsWithDelta(600.0, $summary['zero_rated'], 0.0001);
        $this->assertEqualsWithDelta(40.0, $summary['balance'], 0.0001);

        $trial = app(TrialBalanceService::class)->build(self::DATE, self::DATE, $this->branch);
        $vat = collect($trial['rows'])->firstWhere('label', 'VAT Payable');
        $this->assertNotNull($vat);
        $this->assertEqualsWithDelta($summary['balance'], (float) ($vat['credit'] ?? 0) - (float) ($vat['debit'] ?? 0), 0.0001);
    }

    public function test_the_register_pages_of_both_uis_link_the_documents(): void
    {
        $query = 'fromdate=15/07/2031&todate=15/07/2031&branch='.$this->branch;
        $this->get('/vatreportsales?'.$query)->assertOk()->assertSee(IncomeDocument::number($this->debit))->assertSee('viewincome?id='.$this->debit, false);
        $this->get('/vatreportsalesreturns?'.$query)->assertOk()->assertSee(IncomeDocument::number($this->credit));
        $this->get('/vatreportsales?'.$query.'&show=lines')->assertOk()->assertSee('INCVAT Commission');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $filters = ['fromdate' => self::DATE, 'todate' => self::DATE, 'branch' => $this->branch];
        Livewire::test(VatOnSales::class, ['filters' => $filters])->assertOk()->assertSee(IncomeDocument::number($this->debit));
        Livewire::test(VatOnSalesReturn::class, ['filters' => $filters])->assertOk()->assertSee(IncomeDocument::number($this->credit));
        $this->assertNotNull(VatRegisterPage::documentUrl('income', $this->debit));
    }

    public function test_the_detail_pages_and_the_audit_file_list_the_documents(): void
    {
        $this->get('/vatreportdetail?fromdate=15/07/2031&todate=15/07/2031&branch='.$this->branch.'&type=1')->assertOk()
            ->assertSee(IncomeDocument::number($this->debit))->assertSee('Income Debit');
        $this->get('/vatreportdetail?fromdate=15/07/2031&todate=15/07/2031&branch='.$this->branch.'&type=6')->assertOk()
            ->assertSee(IncomeDocument::number($this->credit))->assertSee('Income Credit');

        $supplies = collect(app(FafExportService::class)->build(self::FROM, self::TO)['supplies'])
            ->filter(fn (array $line): bool => str_starts_with((string) $line['InvoiceNo'], IncomeDocument::PREFIX));
        $this->assertCount(5, $supplies);
        $credit = $supplies->where('InvoiceNo', IncomeDocument::number($this->credit))->values();
        $this->assertSame([[-200.0, -10.0, 'SR'], [-100.0, 0.0, 'EX']], $credit->map(fn (array $l): array => [$l['SupplyValueAED'], $l['VATValueAED'], $l['TaxCode']])->all());
    }
}
