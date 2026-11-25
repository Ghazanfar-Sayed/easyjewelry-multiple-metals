<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\PartyStatement;
use App\Models\User;
use App\Services\MetalRates;
use App\Services\PartyBalanceService;
use App\Services\PartyStatementMetals;
use App\Support\BalanceCache;
use App\Support\Metal;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use ReflectionProperty;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The metal tabs of the Party Statement (Filament page + print, Classic /partystatement and
 * /partystatement1): "All metals" is the currency ledger with no gram column, a metal tab is that
 * metal's ledger in grams only (no currency column, no row that moves no metal of it) whose closing is
 * PartyBalanceService::metalBalances() of the metal, and the party of a branch trading one metal keeps
 * the legacy gross + pure + currency ledger without a tab bar. The print follows the tab: a metal its
 * grams, "All metals" the currency ledger and every metal's grams, one metal the combined sheet.
 *
 * A branch trading Gold and "PSM Silver"; its party has a 15 g silver credit opening, an Unfix
 * purchase of 30 g gold + 70 g silver (making 30 + 70), an Unfix gold sale of 20 g (making 50), a
 * 10 g silver receipt, a currency receipt of 40 and a 5 g silver sell fixing (amount 50).
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/PartyStatementMetalTabsTest.php
 */
class PartyStatementMetalTabsTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private int $goldBranch;

    private int $silver;

    private int $party;

    private int $goldParty;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();

        $this->branch = $this->row('tbl_branch', ['name' => 'PSM Mixed Branch']);
        $this->goldBranch = $this->row('tbl_branch', ['name' => 'PSM Gold Branch']);
        $this->silver = $this->row('tbl_metal_type', ['name' => 'PSM Silver', 'rate' => 3.5]);
        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->branch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->branch, 'metal_type_id' => $this->silver],
            ['branch_id' => $this->goldBranch, 'metal_type_id' => Metal::GOLD],
        ]);
        Metal::flush();

        $gold = $this->row('tbl_item', ['item_code' => 'PSM-GOLD', 'description' => 'PSM gold', 'karat' => '22', 'standard_purity' => 0.916, 'actual_purity' => 0.916, 'metal_type_id' => Metal::GOLD]);
        $silver = $this->row('tbl_item', ['item_code' => 'PSM-SILVER', 'description' => 'PSM silver', 'karat' => '925', 'standard_purity' => 0.925, 'actual_purity' => 0.925, 'metal_type_id' => $this->silver]);

        $this->party = $this->row('tbl_party', [
            'party_name' => 'PSM Party', 'contact_number' => 'PSM-'.uniqid(), 'type' => 2, 'currency' => 1, 'branch' => $this->branch,
            'metal_opening_balance' => 15, 'metal_opening_creditdebit' => 0, 'metal_opening_metal_type_id' => $this->silver,
        ]);
        $this->goldParty = $this->row('tbl_party', ['party_name' => 'PSM Gold Party', 'contact_number' => 'PSM-'.uniqid(), 'type' => 2, 'currency' => 1, 'branch' => $this->goldBranch]);

        $bill = $this->row('tbl_bill', ['billtype' => 1, 'billrefnumber' => 'PSM-BILL', 'date' => '2026-03-01', 'created_at' => '2026-03-01 09:00:00', 'party' => $this->party, 'currency' => 1, 'exchangerate' => 1, 'totalpweight' => 100, 'totalgweight' => 100, 'totalmaking' => 100, 'branch' => $this->branch]);
        foreach ([[$gold, 30], [$silver, 70]] as [$item, $grams]) {
            $this->row('tbl_bill_details', ['bill_id' => $bill, 'item_id' => $item, 'pweight' => $grams, 'gweight' => $grams, 'totalmaking' => $grams, 'branch' => $this->branch]);
        }

        $invoice = $this->row('tbl_invoice', ['invoicetype' => 1, 'invoicerefnumber' => 'PSM-GOLDSALE', 'date' => '2026-03-02', 'created_at' => '2026-03-02 09:00:00', 'party' => $this->party, 'currency' => 1, 'exchangerate' => 1, 'totalpweight' => 20, 'totalgweight' => 20, 'totalmaking' => 50, 'branch' => $this->branch]);
        $this->row('tbl_invoice_details', ['invoice_id' => $invoice, 'item_id' => $gold, 'pweight' => 20, 'gweight' => 20, 'totalmaking' => 50, 'branch' => $this->branch]);

        $voucher = $this->row('tbl_transaction_metal_main', ['type' => 2, 'transactionrefnumber' => 'PSM-SILVERIN', 'date' => '2026-03-03', 'party' => $this->party, 'to_party' => 0, 'branch' => $this->branch]);
        $this->row('tbl_transaction_metal', ['transaction_metal_id' => $voucher, 'transactionrefnumber' => 'PSM-SILVERIN', 'type' => 2, 'date' => '2026-03-03', 'created_at' => '2026-03-03 09:00:00', 'party' => $this->party, 'to_party' => 0, 'item_id' => $silver, 'pweight' => 10, 'gweight' => 10, 'branch' => $this->branch]);

        $this->row('tbl_transaction_currency', ['type' => 2, 'transactionrefnumber' => 'PSM-CASH', 'date' => '2026-03-04', 'created_at' => '2026-03-04 09:00:00', 'party' => $this->party, 'amount' => 40, 'currency' => 1, 'branch' => $this->branch]);

        $this->row('tbl_fix_metal', ['type' => 1, 'fixingrefnumber' => 'PSM-FIX', 'date' => '2026-03-05', 'created_at' => '2026-03-05 09:00:00', 'party' => $this->party, 'currency' => 1, 'exchangerate' => 1, 'pweight' => 5, 'amount' => 50, 'metal_type_id' => $this->silver, 'branch' => $this->branch]);

        // the admin, seeing the mixed branch only (not saved)
        $this->admin = User::where('role', 1)->firstOrFail();
        $this->admin->branch = $this->branch;
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        Metal::flush();
        (new ReflectionProperty(MetalRates::class, 'cache'))->setValue(null, null);

        parent::tearDown();
    }

    public function test_each_metal_section_closes_at_the_party_metal_balance(): void
    {
        $data = PartyStatement::build($this->party, null, null);
        $balances = PartyBalanceService::metalBalances([$this->party])[$this->party];
        $w = (int) cfg('weight_accuracy');
        $a = (int) cfg('amount_accuracy');

        // silver: −15 opening − 70 bill − 10 received − 5 sold-fixed; gold: −30 bill + 20 sale
        $this->assertEqualsWithDelta(-100, $balances[$this->silver], 1e-9);
        $this->assertEqualsWithDelta(-10, $balances[Metal::GOLD], 1e-9);

        foreach ([Metal::GOLD, $this->silver] as $metal) {
            $section = PartyStatementMetals::sectionOf($data['sections'], $metal, $w, $a);
            $this->assertEqualsWithDelta($balances[$metal], $section['closing_metal'], 1e-6, 'metal '.$metal);
        }

        // the amounts of the sections add up to the currency balance
        $this->assertEqualsWithDelta((float) $data['balance'][2], array_sum(array_column($data['sections'], 'closing_currency')), 1e-6);
        // "All metals": the opening and the rows that move money (the silver receipt moves none)
        $this->assertSame(['Opening Balance', 'Metal Purchase', 'Metal Sales', 'Currency Transaction (Receive)', 'Metal Fixing'], array_column($data['currency_rows'], 'type'));

        // the same with a From date: the earlier rows are the metal's opening
        $later = PartyStatement::build($this->party, '2026-03-03', null);
        foreach ([Metal::GOLD, $this->silver] as $metal) {
            $section = PartyStatementMetals::sectionOf($later['sections'], $metal, $w, $a);
            $this->assertEqualsWithDelta($balances[$metal], $section['closing_metal'], 1e-6, 'metal '.$metal);
        }
        $this->assertEqualsWithDelta(-85, PartyStatementMetals::sectionOf($later['sections'], $this->silver, $w, $a)['rows'][0]['metal_balance'], 1e-6);
    }

    public function test_a_metal_tab_is_grams_only_and_closes_at_the_party_metal_balance(): void
    {
        $balances = PartyBalanceService::metalBalances([$this->party])[$this->party];
        $w = (int) cfg('weight_accuracy');
        $a = (int) cfg('amount_accuracy');

        foreach ([null, '2026-03-03'] as $from) {
            $data = PartyStatement::build($this->party, $from, null);

            foreach ([Metal::GOLD, $this->silver] as $metal) {
                $tab = PartyStatementMetals::gramSectionOf($data['sections'], $metal, $w, $a);
                $this->assertEqualsWithDelta($balances[$metal], $tab['closing_metal'], 1e-6, 'metal '.$metal);
                $this->assertArrayNotHasKey('closing_currency', $tab);

                // the last running balance is the closing; no row without grams of this metal
                $this->assertEqualsWithDelta($tab['closing_metal'], end($tab['rows'])['metal_balance'], 1e-6);
                foreach ($tab['rows'] as $i => $r) {
                    foreach (['currency_debit', 'currency_credit', 'currency_balance'] as $money) {
                        $this->assertArrayNotHasKey($money, $r);
                    }
                    if ($i > 0) {
                        $this->assertGreaterThan(0, abs((float) $r['metal_debit']) + abs((float) $r['metal_credit']), $r['type']);
                    }
                }
            }
        }

        // the money-only receipt is on no metal tab (it used to sit under Gold), only on "All metals"
        $data = PartyStatement::build($this->party, null, null);
        $this->assertSame(['Opening Balance', 'Metal Purchase', 'Metal Sales'], array_column(PartyStatementMetals::gramSectionOf($data['sections'], Metal::GOLD, $w, $a)['rows'], 'type'));
        $silverTypes = array_column(PartyStatementMetals::gramSectionOf($data['sections'], $this->silver, $w, $a)['rows'], 'type');
        $this->assertCount(4, $silverTypes);
        $this->assertNotContains('Currency Transaction (Receive)', $silverTypes);
        $this->assertContains('Metal Fixing', $silverTypes);
        $this->assertContains('Currency Transaction (Receive)', array_column($data['currency_rows'], 'type'));
    }

    // ------------------------------------------------------------------ Filament

    public function test_the_filament_statement_has_all_metals_and_a_tab_per_metal(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // All metals (the default): money only
        $all = Livewire::withQueryParams(['party' => $this->party])
            ->actingAs($this->admin)
            ->test(PartyStatement::class)
            ->assertSee('All metals')
            ->assertSee('metal=metal-'.$this->silver, false)
            ->assertSee('party='.$this->party, false)
            ->assertSee('Currency Balance')
            ->assertDontSee('Pure Metal')
            ->assertDontSee('Gross Metal')
            ->assertSee('PSM-BILL')
            ->assertSee('PSM-CASH')
            ->assertDontSee('PSM-SILVERIN');
        // its print is the currency ledger and every metal's grams
        $this->assertStringContainsString('metal=all', $all->instance()->printUrl());

        // Silver: its rows only, never the gold sale
        $silver = Livewire::withQueryParams(['party' => $this->party, 'metal' => 'metal-'.$this->silver])
            ->actingAs($this->admin)
            ->test(PartyStatement::class)
            ->assertSee('Party Statement — PSM Silver')
            ->assertSee('PSM Silver Balance (pure)')
            ->assertSee('PSM-BILL')
            ->assertSee('PSM-SILVERIN')
            ->assertDontSee('PSM-GOLDSALE')
            ->assertDontSee('Gross Metal')
            // grams only: no currency column, no money-only row, no currency closing
            ->assertDontSee('Currency Debit')
            ->assertDontSee('Currency Balance')
            ->assertDontSee('PSM-CASH')
            ->assertDontSee('currency part')
            ->assertSee(number_format(-100, (int) cfg('weight_accuracy')).' <b>g</b> <b>CR</b>', false);
        $this->assertStringContainsString('metal=metal-'.$this->silver, $silver->instance()->printUrl());

        // Gold: the gold sale, not the silver receipt
        Livewire::withQueryParams(['party' => $this->party, 'metal' => 'gold'])
            ->actingAs($this->admin)
            ->test(PartyStatement::class)
            ->assertSee('Party Statement — Gold')
            ->assertSee('PSM-GOLDSALE')
            ->assertDontSee('PSM-SILVERIN')
            // the currency receipt used to sit under Gold: now on "All metals" only
            ->assertDontSee('PSM-CASH')
            ->assertDontSee('Currency Balance')
            ->assertSee(number_format(-10, (int) cfg('weight_accuracy')).' <b>g</b> <b>CR</b>', false);
    }

    public function test_the_filament_statement_of_a_one_metal_branch_is_unchanged(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->admin->branch = $this->goldBranch;

        Livewire::withQueryParams(['party' => $this->goldParty])
            ->actingAs($this->admin)
            ->test(PartyStatement::class)
            ->assertDontSee('All metals')
            ->assertSee('Gross Metal Debit')
            ->assertSee('Pure Metal Balance');
    }

    public function test_the_print_of_a_metal_tab_prints_that_metal(): void
    {
        $w = (int) cfg('weight_accuracy');

        // a metal tab: that metal's grams only, no amount anywhere
        $sheet = $this->actingAs($this->admin)->get('/admin/print/party-statement/'.$this->party.'?metal=metal-'.$this->silver)->assertOk();
        $sheet->assertSee('<div class="metal-title">PSM SILVER</div>', false)
            ->assertDontSee('<div class="metal-title">GOLD</div>', false)
            ->assertDontSee('Amount (')
            ->assertDontSee('AMOUNT (')
            ->assertDontSee('Total Amount')
            ->assertDontSee('PSM-CASH')
            ->assertSee(number_format(-100, $w).' g CR');
        $this->assertStringNotContainsString('class="statement currency"', $sheet->getContent());

        // "All metals" (also with no ?metal=): the currency ledger, then every metal's grams
        foreach (['?metal=all', ''] as $query) {
            $all = $this->actingAs($this->admin)->get('/admin/print/party-statement/'.$this->party.$query)->assertOk()
                ->assertSee('<div class="metal-title">PSM SILVER</div>', false)
                ->assertSee('<div class="metal-title">GOLD</div>', false)
                ->assertSee('Total Amount')
                ->getContent();
            $start = strpos($all, 'class="statement currency"');
            $this->assertNotFalse($start, 'the currency ledger'.$query);
            $currency = substr($all, $start, strpos($all, '</table>', $start) - $start);
            $this->assertStringContainsString('PSM-CASH', $currency);
            $this->assertStringNotContainsString('PSM-SILVERIN', $currency);
            // the metal sections after it carry no amount column
            $this->assertSame(1, substr_count($all, 'AMOUNT ('), 'one amount table'.$query);
            $this->assertSame(0, substr_count($all, 'Amount ('), 'no amount column'.$query);
            $this->assertSame(1, substr_count($all, 'PSM-CASH'), 'the receipt only in the currency ledger'.$query);
        }

        // one metal (no tab bar): the combined sheet, pure weight and amount side by side
        $this->admin->branch = $this->goldBranch;
        $this->actingAs($this->admin)->get('/admin/print/party-statement/'.$this->goldParty)->assertOk()
            ->assertSee('<div class="metal-title">GOLD</div>', false)
            ->assertSee('Amount (')
            ->assertDontSee('class="statement currency"', false);
    }

    // ------------------------------------------------------------------ Classic

    public function test_the_classic_statements_have_all_metals_and_a_tab_per_metal(): void
    {
        foreach (['/partystatement', '/partystatement1'] as $page) {
            $all = $this->actingAs($this->admin)->get($page.'?id='.$this->party)->assertOk()
                ->assertSee('metal-tabs', false)
                ->assertSee('metal=metal-'.$this->silver, false);
            $table = $this->tabTable($all->getContent());
            $this->assertStringNotContainsString('Pure', $table, $page);
            $this->assertStringNotContainsString('Gross', $table, $page);
            $this->assertStringContainsString('PSM-CASH', $table, $page);
            $this->assertStringNotContainsString('PSM-SILVERIN', $table, $page);
            // the legacy ledger is not on the page
            $this->assertStringNotContainsString('id="statementtable"', $all->getContent(), $page);

            $silver = $this->actingAs($this->admin)->get($page.'?id='.$this->party.'&metal=metal-'.$this->silver)->assertOk()
                ->assertSee('Party Statement — PSM Silver');
            $table = $this->tabTable($silver->getContent());
            $this->assertStringContainsString('PSM-SILVERIN', $table, $page);
            $this->assertStringContainsString('PSM-BILL', $table, $page);
            $this->assertStringNotContainsString('PSM-GOLDSALE', $table, $page);
            $this->assertStringContainsString('PSM Silver Closing Balance', $table, $page);
            $this->assertStringContainsString(number_format(-100, (int) cfg('weight_accuracy')).' <b>g</b> <b>CR</b>', $table, $page);
            // 70 of the bill's 100 g are silver
            $this->assertStringContainsString(number_format(70, (int) cfg('weight_accuracy')).' <b>g</b>', $table, $page);
            // grams only: no currency column, no money-only row
            $this->assertStringNotContainsString('Currency', $table, $page);
            $this->assertStringNotContainsString('PSM-CASH', $table, $page);

            $gold = $this->actingAs($this->admin)->get($page.'?id='.$this->party.'&metal=gold')->assertOk();
            $table = $this->tabTable($gold->getContent());
            $this->assertStringContainsString('PSM-GOLDSALE', $table, $page);
            $this->assertStringNotContainsString('PSM-SILVERIN', $table, $page);
            $this->assertStringNotContainsString('PSM-CASH', $table, $page);
            $this->assertStringNotContainsString('Currency', $table, $page);
            $this->assertStringContainsString(number_format(-10, (int) cfg('weight_accuracy')).' <b>g</b> <b>CR</b>', $table, $page);
        }
    }

    public function test_the_classic_statement_of_a_one_metal_branch_is_unchanged(): void
    {
        $this->admin->branch = $this->goldBranch;

        foreach (['/partystatement', '/partystatement1'] as $page) {
            $response = $this->actingAs($this->admin)->get($page.'?id='.$this->goldParty)->assertOk()
                ->assertDontSee('metal-tabs', false)
                ->assertSee('id="statementtable"', false);
            $this->assertStringNotContainsString('id="statementtabtable"', $response->getContent());
        }

        $this->actingAs($this->admin)->get('/partystatement?id='.$this->goldParty)->assertSee('Gross Metal Debit');
    }

    /** The tab table (id="statementtabtable") of a Classic page, without the layout's modals. */
    private function tabTable(string $html): string
    {
        $start = strpos($html, 'id="statementtabtable"');
        $this->assertNotFalse($start, 'the tab table');

        return substr($html, $start, strpos($html, '</table>', $start) - $start);
    }
}
