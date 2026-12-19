<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\CorporateTax;
use App\Filament\Pages\Reports\GeneralLedger;
use App\Filament\Pages\Reports\TrialBalance;
use App\Models\User;
use App\Services\CorporateTaxService;
use App\Services\TrialBalanceService;
use App\Support\AccountCodes;
use App\Support\BalanceCache;
use App\Support\Metal;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The metal as a dimension of the money books (metal types): still ONE account per kind — Sales —
 * Metal 4000, Sales Returns — Metal 4020, Purchases — Metal 5000, Purchase Returns — Metal 5020 (keys
 * and numbers unchanged) — with an "of which Gold / Silver …" breakdown on the Trial Balance, a Metal
 * column on the General Ledger and the metal sales by metal under Corporate Tax revenue, only where
 * more than one metal is traded. No total moves.
 *
 * Branch "TBM Mixed" trades Gold and "TBM Silver" (Fix documents, rate 1):
 *  - invoice I1: gold line 1,100 incl. making 100, silver line 650 incl. making 50 → Sales — Metal
 *    1,600 = Gold 1,000 + Silver 600;
 *  - invoice I2: header subtotal 520, making 20, one gold line of 530 (a header discount of 10) →
 *    500, all Gold (the header leftover stays with Gold);
 *  - an Unfix invoice with a silver line: no metal value at all;
 *  - sales return: silver line 220 incl. making 20 → Sales Returns — Metal 200 = Silver 200;
 *  - bill: gold line 840 incl. 40, silver line 330 incl. 30 → Purchases — Metal 1,100 = Gold 800 + Silver 300;
 *  - purchase return: silver line 110 incl. 10 → Purchase Returns — Metal 100 = Silver 100.
 * Branch "TBM Gold" trades Gold only: one Fix invoice of 300 → no breakdown at all.
 * The breakdown (and the General Ledger Metal column, the Corporate Tax "of which" lines) shows only
 * when more than one metal actually has an amount in the data shown — a period of the mixed branch
 * with Gold amounts alone is exactly as before (test_only_gold_amounts_show_no_breakdown…).
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/TrialBalanceMetalBreakdownTest.php
 */
class TrialBalanceMetalBreakdownTest extends TestCase
{
    use InsertsLegacyRows;

    private const DATE = '2031-07-10';

    private const FROM = '2031-07-01';

    private const TO = '2031-07-31';

    private int $mixed;

    private int $goldBranch;

    private int $silver;

    private string $silverName;

    /** @var array<string, int> */
    private array $item = [];

    /** @var array<string, int> */
    private array $doc = [];

    private User $admin;

    private int $customer;

    private int $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();

        $this->mixed = $this->row('tbl_branch', ['name' => 'TBM Mixed']);
        $this->goldBranch = $this->row('tbl_branch', ['name' => 'TBM Gold']);
        $this->silverName = 'TBM Silver';
        $this->silver = $this->row('tbl_metal_type', ['name' => $this->silverName, 'rate' => 3.5]);
        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->mixed, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->mixed, 'metal_type_id' => $this->silver],
            ['branch_id' => $this->goldBranch, 'metal_type_id' => Metal::GOLD],
        ]);
        Metal::flush();

        $this->item = [
            'gold' => $this->row('tbl_item', ['item_code' => 'TBM-G-'.uniqid(), 'description' => 'Gold ring', 'karat' => '22', 'metal_type_id' => Metal::GOLD]),
            'silver' => $this->row('tbl_item', ['item_code' => 'TBM-S-'.uniqid(), 'description' => 'Silver bar', 'karat' => '925', 'metal_type_id' => $this->silver]),
        ];
        $customer = $this->row('tbl_party', ['party_name' => 'TBM Customer', 'contact_number' => 'TBM1-'.uniqid(), 'branch' => $this->mixed, 'type' => 1, 'currency' => 1]);
        $supplier = $this->row('tbl_party', ['party_name' => 'TBM Supplier', 'contact_number' => 'TBM2-'.uniqid(), 'branch' => $this->mixed, 'type' => 2, 'currency' => 1]);
        $goldCustomer = $this->row('tbl_party', ['party_name' => 'TBM Gold Customer', 'contact_number' => 'TBM3-'.uniqid(), 'branch' => $this->goldBranch, 'type' => 1, 'currency' => 1]);

        // [item, subtotal (metal + making), making]
        $this->doc['I1'] = $this->document('tbl_invoice', 'invoicetype', 2, $customer, $this->mixed, 1750, 150, [['gold', 1100, 100], ['silver', 650, 50]]);
        $this->doc['I2'] = $this->document('tbl_invoice', 'invoicetype', 2, $customer, $this->mixed, 520, 20, [['gold', 530, 20]]);
        $this->doc['U'] = $this->document('tbl_invoice', 'invoicetype', 1, $customer, $this->mixed, 50, 50, [['silver', 50, 50]]);
        $this->doc['SR'] = $this->document('tbl_sales_return', 'salesreturntype', 2, $customer, $this->mixed, 220, 20, [['silver', 220, 20]]);
        $this->doc['B'] = $this->document('tbl_bill', 'billtype', 2, $supplier, $this->mixed, 1170, 70, [['gold', 840, 40], ['silver', 330, 30]]);
        $this->doc['PR'] = $this->document('tbl_purchase_return', 'purchasereturntype', 2, $supplier, $this->mixed, 110, 10, [['silver', 110, 10]]);
        $this->doc['G'] = $this->document('tbl_invoice', 'invoicetype', 2, $goldCustomer, $this->goldBranch, 300, 0, [['gold', 300, 0]]);

        $this->admin = User::where('role', 1)->firstOrFail();
        $this->customer = $customer;
        $this->supplier = $supplier;
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        Metal::flush();

        parent::tearDown();
    }

    /** A document with 5% VAT on its subtotal; lines [item, subtotal, making]. */
    private function document(string $table, string $typeColumn, int $type, int $party, int $branch, float $subtotal, float $making, array $lines, string $date = self::DATE): int
    {
        [$details, $key] = [
            'tbl_invoice' => ['tbl_invoice_details', 'invoice_id'],
            'tbl_sales_return' => ['tbl_sales_return_details', 'salesreturn_id'],
            'tbl_bill' => ['tbl_bill_details', 'bill_id'],
            'tbl_purchase_return' => ['tbl_purchase_return_details', 'purchasereturn_id'],
        ][$table];
        $vat = round($subtotal * 0.05, 2);

        $id = $this->row($table, [
            $typeColumn => $type, 'date' => $date, 'party' => $party, 'currency' => 1, 'exchangerate' => 1, 'branch' => $branch,
            'subtotal' => $subtotal, 'subtotalmaking' => $making, 'totalmaking' => $type === 1 ? $making + round($making * 0.05, 2) : $making,
            'total' => $subtotal + $vat, 'roundoff' => 0,
        ]);
        foreach ($lines as [$item, $lineSubtotal, $lineMaking]) {
            $this->row($details, [
                $key => $id, 'item_id' => $this->item[$item], 'description' => $item, 'quantity' => 1, 'gweight' => 1, 'pweight' => 1,
                'totalmaking' => $lineMaking, 'subtotal' => $lineSubtotal, 'vat' => round($lineSubtotal * 0.05, 2),
                'total' => $lineSubtotal + round($lineSubtotal * 0.05, 2), 'branch' => $branch,
            ]);
        }

        return $id;
    }

    /** @return array<string, array<string, mixed>> the rows by key */
    private function byKey(array $tb): array
    {
        return array_column($tb['rows'], null, 'key');
    }

    /** @return array<string, float> "of which" metal name => signed amount (debit +) */
    private function parts(array $row): array
    {
        $out = [];
        foreach ($row['metals'] ?? [] as $part) {
            $out[$part['label']] = (float) ($part['debit'] ?? 0) - (float) ($part['credit'] ?? 0);
        }

        return $out;
    }

    private function strip(array $tb): array
    {
        unset($tb['metals']);
        foreach ($tb['rows'] as &$row) {
            unset($row['metals']);
        }

        return $tb;
    }

    // ------------------------------------------------------------------ tests

    public function test_the_four_metal_accounts_are_renamed_and_keep_their_keys_and_numbers(): void
    {
        $this->assertSame('Sales — Metal', TrialBalanceService::SYSTEM['sales_gold'][0]);
        $this->assertSame('Sales Returns — Metal', TrialBalanceService::SYSTEM['sales_return_gold'][0]);
        $this->assertSame('Purchases — Metal', TrialBalanceService::SYSTEM['purchase_gold'][0]);
        $this->assertSame('Purchase Returns — Metal', TrialBalanceService::SYSTEM['purchase_return_gold'][0]);
        $this->assertSame('Gold Positions', TrialBalanceService::SYSTEM['positions'][0], 'positions are Gold only');

        $this->assertSame(['sales_gold' => '4000', 'sales_return_gold' => '4020', 'purchase_gold' => '5000', 'purchase_return_gold' => '5020'],
            array_map(fn ($k) => AccountCodes::DEFAULTS[$k], array_combine(TrialBalanceService::METAL_LINES, TrialBalanceService::METAL_LINES)));

        $system = AccountCodes::systemAccounts();
        $this->assertSame('Sales — Metal', $system['sales_gold']['label']);
        $this->assertSame('Purchase Returns — Metal', $system['purchase_return_gold']['label']);
        foreach ($system as $row) {
            $this->assertStringNotContainsString('— Gold', $row['label']);
        }
    }

    public function test_the_breakdown_adds_up_to_each_account_and_changes_no_total(): void
    {
        $plain = app(TrialBalanceService::class)->build(self::FROM, self::TO, $this->mixed);
        $split = app(TrialBalanceService::class)->build(self::FROM, self::TO, $this->mixed, false, false, true);

        $this->assertFalse($plain['metals']);
        $this->assertTrue($split['metals']);
        $this->assertSame($this->strip($plain), $this->strip($split), 'the same rows and totals with or without the breakdown');
        $this->assertTrue($split['balanced']);

        $rows = $this->byKey($split);
        $this->assertEqualsWithDelta(['Gold' => -1500.0, $this->silverName => -600.0], $this->parts($rows['sales_gold']), 1e-6);
        $this->assertEqualsWithDelta([$this->silverName => 200.0], $this->parts($rows['sales_return_gold']), 1e-6);
        $this->assertEqualsWithDelta(['Gold' => 800.0, $this->silverName => 300.0], $this->parts($rows['purchase_gold']), 1e-6);
        $this->assertEqualsWithDelta([$this->silverName => -100.0], $this->parts($rows['purchase_return_gold']), 1e-6);

        foreach (TrialBalanceService::METAL_LINES as $key) {
            $account = (float) ($rows[$key]['debit'] ?? 0) - (float) ($rows[$key]['credit'] ?? 0);
            $this->assertEqualsWithDelta($account, array_sum($this->parts($rows[$key])), 1e-6, $key.': the parts add up to the account');
        }
        // only the four metal accounts carry a breakdown
        foreach ($split['rows'] as $row) {
            $this->assertSame(in_array($row['key'], TrialBalanceService::METAL_LINES, true), array_key_exists('metals', $row), $row['key']);
        }

        // a From date: income lines are the period, the breakdown follows
        $later = app(TrialBalanceService::class)->build('2031-07-11', self::TO, $this->mixed, false, false, true);
        $this->assertArrayNotHasKey('sales_gold', $this->byKey($later));
    }

    public function test_a_single_metal_branch_is_exactly_as_before(): void
    {
        $plain = app(TrialBalanceService::class)->build(self::FROM, self::TO, $this->goldBranch);
        $split = app(TrialBalanceService::class)->build(self::FROM, self::TO, $this->goldBranch, false, false, true);

        $this->assertFalse($split['metals']);
        $this->assertSame($plain, $split);
        $this->assertEqualsWithDelta(300.0, $this->byKey($split)['sales_gold']['credit'], 1e-6);

        $ledger = app(TrialBalanceService::class)->ledger(self::FROM, self::TO, $this->goldBranch, true);
        $this->assertFalse($ledger['metals']);
        $this->assertSame(app(TrialBalanceService::class)->ledger(self::FROM, self::TO, $this->goldBranch), $ledger);

        $this->actingAs($this->admin)
            ->get('/trialbalance?dates=custom&fromdate=01/07/2031&todate=31/07/2031&branch='.$this->goldBranch)
            ->assertOk()->assertSee('Sales — Metal')->assertDontSee('of which')->assertDontSee('ej-tb-metal"', false);
        $this->actingAs($this->admin)
            ->get('/generalledger?fromdate=01/07/2031&todate=31/07/2031&branch='.$this->goldBranch)
            ->assertOk()->assertSee('4000 · Sales — Metal')->assertDontSee('gl-metal', false);
    }

    public function test_the_general_ledger_tells_the_metal_of_each_line(): void
    {
        $plain = app(TrialBalanceService::class)->ledger(self::FROM, self::TO, $this->mixed);
        $split = app(TrialBalanceService::class)->ledger(self::FROM, self::TO, $this->mixed, true);

        $this->assertFalse($plain['metals']);
        $this->assertTrue($split['metals']);
        foreach ([$plain, $split] as $ledger) {
            foreach ($ledger['accounts'] as $account) {
                foreach ($account['lines'] as $line) {
                    if ($ledger === $plain) {
                        $this->assertArrayNotHasKey('metals', $line, 'the FTA Audit File ledger is unchanged');
                    }
                }
            }
        }
        // the same postings, amounts and totals
        $strip = function (array $ledger): array {
            unset($ledger['metals']);
            foreach ($ledger['accounts'] as &$account) {
                foreach ($account['lines'] as &$line) {
                    unset($line['metals']);
                }
            }

            return $ledger;
        };
        $this->assertSame($strip($plain), $strip($split));

        $accounts = array_column($split['accounts'], null, 'id');
        $this->assertSame('Sales — Metal', $accounts['4000']['name']);
        $this->assertSame('Purchases — Metal', $accounts['5000']['name']);
        $lines = array_column($accounts['4000']['lines'], null, 'transaction_id');
        $this->assertEqualsWithDelta(['Gold' => 1000.0, $this->silverName => 600.0], $lines['INVOICE-'.$this->doc['I1']]['metals'], 1e-6);
        $this->assertEqualsWithDelta(['Gold' => 500.0], $lines['INVOICE-'.$this->doc['I2']]['metals'], 1e-6);
        $bill = array_column($accounts['5000']['lines'], null, 'transaction_id')['BILL-'.$this->doc['B']];
        $this->assertEqualsWithDelta(['Gold' => 800.0, $this->silverName => 300.0], $bill['metals'], 1e-6);
        $this->assertEqualsWithDelta([$this->silverName => 100.0], $accounts['5020']['lines'][0]['metals'], 1e-6);
        // a line's parts add up to the line; other accounts have no metal
        foreach ($split['accounts'] as $account) {
            foreach ($account['lines'] as $line) {
                if (isset($line['metals'])) {
                    $this->assertEqualsWithDelta($line['debit'] + $line['credit'], array_sum($line['metals']), 1e-6);
                } else {
                    $this->assertNotContains($account['id'], ['4000', '4020', '5000', '5020']);
                }
            }
        }

        $money = fn (float $v): string => number_format($v, (int) cfg('amount_accuracy'));
        $this->actingAs($this->admin)
            ->get('/generalledger?fromdate=01/07/2031&todate=31/07/2031&branch='.$this->mixed)
            ->assertOk()
            ->assertSee('4000 · Sales — Metal')
            ->assertSee('Gold '.$money(1000).' · '.$this->silverName.' '.$money(600))
            ->assertSee('<th style="text-align:start;padding:4px 6px;border-bottom:1px solid #999">Metal</th>', false);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($this->admin)
            ->test(GeneralLedger::class, ['fromdate' => self::FROM, 'todate' => self::TO, 'branch' => $this->mixed])
            ->assertOk()
            ->assertSee('Sales — Metal')
            ->assertSee('Gold '.$money(800).' · '.$this->silverName.' '.$money(300));
    }

    public function test_both_trial_balance_pages_show_the_breakdown_rows_outside_the_totals(): void
    {
        $tb = app(TrialBalanceService::class)->build(self::FROM, self::TO, $this->mixed);
        $money = fn (float $v): string => number_format($v, (int) cfg('amount_accuracy'));

        $this->actingAs($this->admin)
            ->get('/trialbalance?dates=custom&fromdate=01/07/2031&todate=31/07/2031&branch='.$this->mixed)
            ->assertOk()
            ->assertSee('4000 · Sales — Metal')
            ->assertSee('of which '.$this->silverName)
            ->assertSee('of which Gold')
            ->assertSee($money(1500))
            ->assertSee($money($tb['debit']))
            ->assertSee('they are not accounts and are not counted in the totals')
            ->assertDontSee('Out of balance');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $page = Livewire::actingAs($this->admin)
            ->test(TrialBalance::class, ['filters' => ['dates' => 'custom', 'fromdate' => self::FROM, 'todate' => self::TO, 'branch' => $this->mixed]])
            ->assertOk()
            ->assertSee('Sales — Metal')
            ->assertSee('of which '.$this->silverName);

        // the export holds the accounts only
        $sheets = (fn () => $this->exportSheets())->call($page->instance());
        $texts = [];
        foreach ($sheets[0]['rows'] as $cells) {
            foreach ($cells as $cell) {
                $texts[] = $cell->text;
            }
        }
        $this->assertContains('4000 · Sales — Metal', $texts);
        $this->assertEmpty(array_filter($texts, fn ($t) => str_starts_with((string) $t, 'of which')));
    }

    public function test_corporate_tax_revenue_is_unchanged_and_split_by_metal(): void
    {
        $service = app(CorporateTaxService::class);
        $year = 2031;
        foreach ([2031, 2032] as $y) {
            [$from, $to] = $service->period($y);
            if ($from <= self::DATE && $to >= self::DATE) {
                $year = $y;
            }
        }
        [$from, $to] = $service->period($year);

        // revenue as before: the revenue lines of the plain trial balance, every branch, every metal
        $plain = app(TrialBalanceService::class)->build($from, $to, null);
        $income = DB::table('tbl_account')->whereIn('type', [3, 4])->pluck('id')->map(fn ($id) => 'account:'.(int) $id)->all();
        $keys = array_flip(['sales_gold', 'sales_making', 'sales_stone', 'sales_return_gold', 'sales_return_making', 'fixing_sell', 'loan_interest', ...$income]);
        $expected = 0.0;
        $metal = 0.0;
        foreach ($plain['rows'] as $row) {
            $net = (float) ($row['debit'] ?? 0) - (float) ($row['credit'] ?? 0);
            $expected -= isset($keys[$row['key']]) ? $net : 0.0;
            $metal -= in_array($row['key'], ['sales_gold', 'sales_return_gold'], true) ? $net : 0.0;
        }

        $figures = $service->ledgerFigures($from, $to);
        $this->assertEqualsWithDelta($expected, $figures['revenue'], 1e-6);
        $this->assertEqualsWithDelta($metal, array_sum($figures['revenue_metals']), 1e-6, 'the metal parts add up to the metal sales less returns');
        $this->assertEqualsWithDelta(600 - 200, $figures['revenue_metals'][$this->silverName], 1e-6);

        $ct = $service->compute($year);
        $this->assertEqualsWithDelta($expected, $ct['revenue'], 1e-6);

        $this->actingAs($this->admin)->get('/corporatetax?year='.$year)->assertOk()
            ->assertSee('of which metal sales (net of returns) — '.$this->silverName);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($this->admin)->test(CorporateTax::class)->set('year', $year)->assertOk()
            ->assertSee('of which metal sales (net of returns) — '.$this->silverName);
    }

    public function test_only_gold_amounts_show_no_breakdown_even_where_more_metals_are_traded(): void
    {
        // September: the mixed branch sells Gold only
        $this->document('tbl_invoice', 'invoicetype', 2, $this->customer, $this->mixed, 400, 0, [['gold', 400, 0]], '2031-09-10');
        [$from, $to] = ['2031-09-01', '2031-09-30'];

        $plain = app(TrialBalanceService::class)->build($from, $to, $this->mixed);
        $split = app(TrialBalanceService::class)->build($from, $to, $this->mixed, false, false, true);
        $this->assertTrue(TrialBalanceService::multiMetal($this->mixed), 'the branch trades two metals');
        $this->assertFalse($split['metals']);
        $this->assertSame($plain, $split, 'exactly as without the breakdown');
        $this->assertEqualsWithDelta(400.0, $this->byKey($split)['sales_gold']['credit'], 1e-6);

        $ledger = app(TrialBalanceService::class)->ledger($from, $to, $this->mixed, true);
        $this->assertFalse($ledger['metals']);
        $this->assertSame(app(TrialBalanceService::class)->ledger($from, $to, $this->mixed), $ledger);

        $this->actingAs($this->admin)
            ->get('/trialbalance?dates=custom&fromdate=01/09/2031&todate=30/09/2031&branch='.$this->mixed)
            ->assertOk()->assertSee('Sales — Metal')->assertDontSee('of which')->assertDontSee('ej-tb-metal"', false);
        $this->actingAs($this->admin)
            ->get('/generalledger?fromdate=01/09/2031&todate=30/09/2031&branch='.$this->mixed)
            ->assertOk()->assertSee('4000 · Sales — Metal')->assertDontSee('gl-metal', false);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($this->admin)
            ->test(TrialBalance::class, ['filters' => ['dates' => 'custom', 'fromdate' => $from, 'todate' => $to, 'branch' => $this->mixed]])
            ->assertOk()->assertSee('Sales — Metal')->assertDontSee('of which');
        Livewire::actingAs($this->admin)
            ->test(GeneralLedger::class, ['fromdate' => $from, 'todate' => $to, 'branch' => $this->mixed])
            ->assertOk()->assertSee('Sales — Metal')->assertDontSee('gl-metal', false);
    }

    public function test_corporate_tax_lists_metals_only_when_more_than_one_has_metal_revenue(): void
    {
        // October: Gold sold, Silver only bought — the Trial Balance splits, the revenue has one metal
        $this->document('tbl_invoice', 'invoicetype', 2, $this->customer, $this->mixed, 400, 0, [['gold', 400, 0]], '2031-10-10');
        $this->document('tbl_bill', 'billtype', 2, $this->supplier, $this->mixed, 330, 30, [['silver', 330, 30]], '2031-10-11');
        [$from, $to] = ['2031-10-01', '2031-10-31'];

        $tb = app(TrialBalanceService::class)->build($from, $to, $this->mixed, false, false, true);
        $this->assertTrue($tb['metals'], 'Gold and Silver both have an amount');
        $this->assertEqualsWithDelta([$this->silverName => 300.0], $this->parts($this->byKey($tb)['purchase_gold']), 1e-6);

        $figures = app(CorporateTaxService::class)->ledgerFigures($from, $to);
        $this->assertSame([], $figures['revenue_metals'], 'only Gold has metal revenue: no "of which" lines');
    }
}
