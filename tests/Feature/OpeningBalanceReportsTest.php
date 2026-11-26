<?php

namespace Tests\Feature;

use App\Filament\Pages\Openings\OpeningBalances as OpeningBalancesPage;
use App\Filament\Pages\Reports\OpeningBalances\CustomerOpeningBalances;
use App\Filament\Pages\Reports\OpeningBalances\OpeningBalanceRegister;
use App\Filament\Pages\Reports\OpeningBalances\OpeningBalancesByAccount;
use App\Filament\Pages\Reports\OpeningBalances\OpeningBalanceSummary;
use App\Filament\Pages\Reports\OpeningBalances\OpeningStock;
use App\Filament\Pages\Reports\OpeningBalances\VendorOpeningBalances;
use App\Models\Party;
use App\Models\PartyType;
use App\Models\User;
use App\Providers\Filament\AdminPanelProvider;
use App\Services\OpeningBalanceReports as Reports;
use App\Services\OpeningBalances;
use App\Services\TrialBalanceService;
use App\Support\BalanceCache;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\MetalTabs;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Report Center > Opening Balances (phase 3): the six opening balance reports in both UIs
 * (App\Services\OpeningBalanceReports, Pages\OpeningbalancereportsController, App\Filament\Pages\Reports\OpeningBalances).
 * Their totals are the service's analysis() and therefore the Trial Balance's opening lines; customers and
 * vendors split by side (money by its side, grams by the metal side); Opening Stock never adds grams of two metals.
 *
 *   APP_ENV=testing APP_CONFIG_CACHE=<scratch>/c.php APP_ROUTES_CACHE=<scratch>/r.php APP_EVENTS_CACHE=<scratch>/e.php \
 *     vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/OpeningBalanceReportsTest.php
 */
class OpeningBalanceReportsTest extends TestCase
{
    use InsertsLegacyRows;

    private const PAGES = [
        Reports::SUMMARY => OpeningBalanceSummary::class,
        Reports::ACCOUNTS => OpeningBalancesByAccount::class,
        Reports::CUSTOMERS => CustomerOpeningBalances::class,
        Reports::VENDORS => VendorOpeningBalances::class,
        Reports::STOCK => OpeningStock::class,
        Reports::REGISTER => OpeningBalanceRegister::class,
    ];

    private int $branch;

    private int $shareholder;

    private int $silver;

    private int $opening;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        PartyType::flush();
        config(['legacy.branch_limit' => 100]);

        $this->branch = $this->row('tbl_branch', ['name' => 'OBR Test Branch']);
        Party::ensureShareholders();
        $this->shareholder = (int) Party::defaultShareholder($this->branch);

        $this->silver = (int) (DB::table('tbl_metal_type')->where('name', 'Silver')->value('id')
            ?? DB::table('tbl_metal_type')->insertGetId(['name' => 'Silver', 'rate' => 3.5]));
        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->branch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->branch, 'metal_type_id' => $this->silver],
        ]);
        Metal::flush();

        $admin = User::query()->where('role', 1)->where('deleted', 0)->firstOrFail();
        $admin->branch = 0;
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->fixtures();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        Metal::flush();
        LegacyAccess::flush();

        parent::tearDown();
    }

    private function party(string $name, array $values = []): int
    {
        return $this->row('tbl_party', $values + ['party_name' => $name, 'contact_number' => 'OBR-'.$name, 'type' => PartyType::BUSINESS, 'currency' => 1,
            'branch' => $this->branch, 'opening_editor' => 1, 'opening_edit_date' => '2026-02-01', 'opening_from_party' => $this->shareholder]);
    }

    private function item(string $code, int $metal, string $karat): int
    {
        return $this->row('tbl_item', ['item_code' => $code.'-'.$this->branch, 'description' => $code, 'barcodeable' => 2, 'karat' => $karat, 'metal_type_id' => $metal]);
    }

    /**
     * A customer, a USD vendor with a silver credit, a gold-only customer, a party with a money debit and a
     * silver credit (in both reports), one naming no shareholder, a partner's own opening, a bank and a loan
     * opening and one metal opening of gold (two karats) and silver.
     */
    private function fixtures(): void
    {
        $usd = $this->row('tbl_currency', ['currency_abbreviation' => 'OBU', 'exchange_rate' => 3.6725]);
        $this->party('OBR CUST', ['currency_opening_balance' => 1000, 'currency_opening_creditdebit' => 1]);
        $this->party('OBR USD VENDOR', ['currency' => $usd, 'currency_opening_balance' => 200, 'currency_opening_creditdebit' => 0,
            'metal_opening_balance' => 50, 'metal_opening_creditdebit' => 0, 'metal_opening_metal_type_id' => $this->silver, 'opening_edit_date' => '2026-03-15']);
        $this->party('OBR GOLD CUST', ['metal_opening_balance' => 20, 'metal_opening_creditdebit' => 1, 'metal_opening_metal_type_id' => Metal::GOLD]);
        $this->party('OBR MIXED', ['currency_opening_balance' => 300, 'currency_opening_creditdebit' => 1,
            'metal_opening_balance' => 7, 'metal_opening_creditdebit' => 0, 'metal_opening_metal_type_id' => $this->silver]);
        $this->party('OBR NO FROM', ['currency_opening_balance' => 70, 'currency_opening_creditdebit' => 1, 'opening_from_party' => 0]);
        $this->party('OBR PARTNER', ['type' => PartyType::PARTNERS, 'currency_opening_balance' => 10000, 'currency_opening_creditdebit' => 0, 'opening_from_party' => 0]);
        $this->row('tbl_account', ['name' => 'OBR Bank', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->branch,
            'currency_opening_balance' => 5000, 'opening_from_party' => $this->shareholder, 'opening_editor' => 1, 'opening_edit_date' => '2026-01-01']);
        $this->row('tbl_account', ['name' => 'OBR Loan', 'type' => 9, 'parentcategory' => 9, 'currency' => 1, 'branch' => $this->branch,
            'currency_opening_balance' => -800, 'opening_from_party' => $this->shareholder, 'opening_editor' => 1, 'opening_edit_date' => '2026-01-01']);

        $this->opening = $this->row('tbl_opening', ['date' => '2026-01-01', 'totalgweight' => 115, 'totalpweight' => 113.15, 'subtotalmaking' => 70, 'totalmaking' => 70,
            'creator' => 1, 'branch' => $this->branch, 'from_party' => $this->shareholder]);
        foreach ([['OBR22', Metal::GOLD, '22', 0.916, 10, 9.16, 40], ['OBR24', Metal::GOLD, '24', 0.999, 5, 4.995, 10], ['OBR925', $this->silver, '925', 0.925, 100, 92.5, 20]] as [$code, $metal, $karat, $purity, $g, $p, $making]) {
            $this->row('tbl_opening_details', ['opening_id' => $this->opening, 'item_id' => $this->item($code, $metal, $karat), 'description' => $code, 'purity' => $purity,
                'quantity' => 1, 'gweight' => $g, 'pweight' => $p, 'unitmaking' => $making, 'totalmaking' => $making, 'branch' => $this->branch]);
        }
    }

    private function reports(?string $from = null, ?string $to = null, ?string $search = null): Reports
    {
        return new Reports($this->branch, $from, $to, $search);
    }

    /** The rows of a report of the kind given ('row' by default). */
    private function rowsOf(array $report, string $kind = 'row'): array
    {
        return array_values(array_filter($report['rows'], fn (array $r) => $r['_kind'] === $kind));
    }

    /** [debit, credit] of the Trial Balance's opening postings (General Ledger lines of source type "Opening"). */
    private function trialBalanceOpenings(?int $branch): array
    {
        $ledger = app(TrialBalanceService::class)->ledger(null, '2999-12-31', $branch);
        $debit = 0.0;
        $credit = 0.0;
        foreach ($ledger['accounts'] as $account) {
            foreach ($account['lines'] as $line) {
                if ($line['source_type'] === 'Opening') {
                    $debit += $line['debit'];
                    $credit += $line['credit'];
                }
            }
        }

        return [$debit, $credit];
    }

    public function test_each_report_renders_in_both_uis(): void
    {
        foreach (self::PAGES as $slug => $page) {
            $title = Reports::title($slug);
            $query = $slug === Reports::STOCK ? '&metal=gold' : '';
            $this->get('/'.Reports::CLASSIC[$slug].'?branch='.$this->branch.$query)->assertOk()->assertSee($title)->assertSee('OBR');

            Livewire::withQueryParams($slug === Reports::STOCK ? ['metal' => 'gold'] : [])
                ->test($page, ['filters' => ['branch' => $this->branch]])
                ->assertOk()
                ->assertSee($title)
                ->assertSee('OBR');
            $this->assertSame($slug, $page::getSlug());
        }
    }

    public function test_the_summary_is_the_analysis_with_the_shareholders_side_and_the_check_line(): void
    {
        $report = $this->reports()->summary();
        $a = $this->reports()->analysis();
        $t = $a['totals'];

        $kinds = array_slice($this->rowsOf($report), 0, count($a['categories']));
        $this->assertSame(array_column($a['categories'], 'label'), array_column($kinds, 'kind'));
        $this->assertSame(array_column($a['categories'], 'debit'), array_column($kinds, 'debit'));
        [$openings, $side] = $this->rowsOf($report, 'subtotal');
        $this->assertEqualsWithDelta($t['debit'], $openings['debit'], 0.001);
        $this->assertEqualsWithDelta($t['credit'], $openings['credit'], 0.001);
        // the other side mirrors the openings
        $this->assertEqualsWithDelta(-$t['net'], $side['net'], 0.001);
        $this->assertEqualsWithDelta($t['shareholders'] + $t['equity'], $side['credit'] - $side['debit'], 0.001);

        $labels = array_column($this->rowsOf($report), 'kind');
        $this->assertContains('Shareholder · '.Party::nameOf($this->shareholder), $labels);
        // the Opening Balance Equity remainders, each its own line
        $obe = collect($this->rowsOf($report))->firstWhere('kind', 'Opening Balance Equity · openings that name no shareholder');
        $this->assertEqualsWithDelta(70, $obe['credit'], 0.001);
        $own = collect($this->rowsOf($report))->firstWhere('kind', 'Opening Balance Equity · the shareholders\' own openings');
        $this->assertEqualsWithDelta(10000, $own['debit'], 0.001);
        $this->assertStringContainsString('names no shareholder', implode(' ', $report['notes']));

        $check = $this->rowsOf($report, 'check')[0];
        $this->assertTrue($report['balanced']);
        $this->assertStringContainsString('balanced', $check['kind']);
        [$tbDebit, $tbCredit] = $this->trialBalanceOpenings($this->branch);
        $this->assertEqualsWithDelta($tbDebit, $check['debit'], 0.01, 'the check line is the Trial Balance opening lines');
        $this->assertEqualsWithDelta($tbCredit, $check['credit'], 0.01);
    }

    public function test_the_totals_tie_to_the_trial_balance_opening_lines_on_the_dev_data(): void
    {
        foreach ([null, ...DB::table('tbl_branch')->pluck('id')->map(fn ($id) => (int) $id)->all()] as $branch) {
            [$tbDebit, $tbCredit] = $this->trialBalanceOpenings($branch);
            $reports = new Reports($branch);
            $accounts = $this->rowsOf($reports->byAccount(), 'total')[0];
            $this->assertEqualsWithDelta($tbDebit, $accounts['debit'], 0.01, 'by account: branch '.$branch);
            $this->assertEqualsWithDelta($tbCredit, $accounts['credit'], 0.01);
            $summary = $reports->summary();
            $this->assertTrue($summary['balanced'], 'balanced: branch '.$branch);
            $this->assertEqualsWithDelta($tbDebit, $this->rowsOf($summary, 'check')[0]['debit'], 0.01);
            $register = $this->rowsOf($reports->register(), 'total')[0];
            $a = $reports->analysis();
            $this->assertEqualsWithDelta($a['totals']['debit'], $register['debit'], 0.001);
            $this->assertEqualsWithDelta($a['totals']['credit'], $register['credit'], 0.001);
        }
    }

    public function test_by_account_lists_both_sides_of_every_opening(): void
    {
        $report = $this->reports()->byAccount();
        $rows = collect($this->rowsOf($report))->keyBy('account');
        $this->assertEqualsWithDelta(5000, $rows->first(fn ($r) => str_contains($r['account'], 'OBR Bank'))['debit'], 0.001);
        $this->assertEqualsWithDelta(800, $rows->first(fn ($r) => str_contains($r['account'], 'OBR Loan'))['credit'], 0.001);
        $this->assertEqualsWithDelta(70, $rows['Metal Stock Making (Metal Openings)']['debit'], 0.001);
        $this->assertEqualsWithDelta(10070, $rows['Opening Balance Equity']['debit'] + $rows['Opening Balance Equity']['credit'], 0.001);
        $total = $this->rowsOf($report, 'total')[0];
        $this->assertEqualsWithDelta($total['debit'], $total['credit'], 0.001, 'debits equal credits');
        $a = $this->reports()->analysis();
        $this->assertEqualsWithDelta($a['totals']['debit'] + $a['totals']['credit'], $total['debit'], 0.001);
    }

    public function test_customers_and_vendors_split_by_side_with_a_gram_column_per_metal(): void
    {
        $a = $this->reports()->analysis();
        $customers = $this->reports()->parties(true);
        $vendors = $this->reports()->parties(false);

        $this->assertSame(['OBR CUST', 'OBR GOLD CUST', 'OBR MIXED', 'OBR NO FROM'], array_column($this->rowsOf($customers), 'name'));
        $this->assertSame(['OBR MIXED', 'OBR USD VENDOR'], array_column($this->rowsOf($vendors), 'name'));

        $ct = $this->rowsOf($customers, 'total')[0];
        $vt = $this->rowsOf($vendors, 'total')[0];
        $this->assertEqualsWithDelta($a['totals']['receivable'], $ct['owed'], 0.001);
        $this->assertEqualsWithDelta($a['totals']['payable'], $vt['owed'], 0.001);
        $this->assertEqualsWithDelta(200 * 3.6725, $vt['owed'], 0.001);
        // grams by the metal side, each metal in its own column, never added together
        $this->assertEqualsWithDelta(20, $ct['metal_'.Metal::GOLD], 0.0001);
        $this->assertEqualsWithDelta(0, $ct['metal_'.$this->silver], 0.0001);
        $this->assertEqualsWithDelta(57, $vt['metal_'.$this->silver], 0.0001);
        $this->assertEqualsWithDelta($a['party_metals'][$this->silver]['pay'], $vt['metal_'.$this->silver], 0.0001);
        $this->assertEqualsWithDelta($a['party_metals'][Metal::GOLD]['receive'], $ct['metal_'.Metal::GOLD], 0.0001);

        $mixedCustomer = collect($this->rowsOf($customers))->firstWhere('name', 'OBR MIXED');
        $mixedVendor = collect($this->rowsOf($vendors))->firstWhere('name', 'OBR MIXED');
        $this->assertEqualsWithDelta(300, $mixedCustomer['owed'], 0.001);
        $this->assertNull($mixedCustomer['metal_'.$this->silver]);
        $this->assertNull($mixedVendor['owed']);
        $this->assertEqualsWithDelta(7, $mixedVendor['metal_'.$this->silver], 0.0001);
        $this->assertSame('Opening Balance Equity', collect($this->rowsOf($customers))->firstWhere('name', 'OBR NO FROM')['from']);
        $labels = array_column(Reports::columns(Reports::CUSTOMERS), 1);
        $this->assertContains('Gold owed to us (g)', $labels);
        $this->assertContains('Silver owed to us (g)', $labels);
    }

    public function test_opening_stock_is_one_metal_per_tab_grouped_by_karat(): void
    {
        $a = $this->reports()->analysis();
        $gold = $this->reports()->stock(Metal::GOLD);
        $silver = $this->reports()->stock($this->silver);

        $this->assertSame(['OBR24-'.$this->branch, 'OBR22-'.$this->branch], array_column($this->rowsOf($gold), 'item'), 'by karat, the finest first');
        $this->assertSame(['Karat 24 — total', 'Karat 22 — total'], array_column($this->rowsOf($gold, 'subtotal'), 'item'));
        $total = $this->rowsOf($gold, 'total')[0];
        foreach (['quantity', 'gweight', 'pweight', 'making'] as $col) {
            $this->assertEqualsWithDelta($a['stock_metals'][Metal::GOLD][$col], $total[$col], 0.0001, 'gold '.$col);
            $this->assertEqualsWithDelta($a['stock_metals'][$this->silver][$col], $this->rowsOf($silver, 'total')[0][$col], 0.0001, 'silver '.$col);
        }
        $this->assertEqualsWithDelta(15, $total['gweight'], 0.0001, 'never the silver grams');
        $this->assertNotContains('OBR925-'.$this->branch, array_column($this->rowsOf($gold), 'item'));

        // a gram report: a tab per metal, no "All metals"
        $tabs = MetalTabs::make($this->branch, null);
        $this->assertArrayNotHasKey(MetalTabs::ALL, $tabs->tabs);
        $key = MetalTabs::key($this->silver);
        $this->get('/openingstock?branch='.$this->branch.'&metal='.$key)->assertOk()->assertSee('Opening Stock — Silver')->assertSee('100.000')->assertSee('Karat 925 — total')->assertDontSee('Karat 22 — total');
        Livewire::withQueryParams(['metal' => $key])->test(OpeningStock::class, ['filters' => ['branch' => $this->branch]])
            ->assertSee('Opening Stock — Silver')->assertSee('OBR925-'.$this->branch)->assertDontSee('OBR22-'.$this->branch);
    }

    public function test_the_register_lists_every_opening_oldest_first(): void
    {
        $report = $this->reports()->register();
        $rows = $this->rowsOf($report);
        $this->assertCount(count($this->reports()->entries()), $rows);
        $dates = array_column($rows, 'date');
        $sorted = $dates;
        sort($sorted);
        $this->assertSame($sorted, $dates);
        $metal = collect($rows)->firstWhere('reference', 'OPEN-M-'.$this->opening);
        $this->assertStringContainsString('Gold 15.000 g', $metal['grams']);
        $this->assertStringContainsString('Silver 100.000 g', $metal['grams']);
        $this->assertSame('Shareholder\'s own opening', collect($rows)->firstWhere('name', 'OBR PARTNER')['kind']);
    }

    public function test_the_dates_and_the_search_narrow_the_openings(): void
    {
        $names = fn (Reports $r) => array_column($this->rowsOf($r->register()), 'name');
        $this->assertSame(['OBR USD VENDOR'], $names($this->reports('2026-03-01', '2026-03-31')));
        $this->assertStringNotContainsString('OBR Bank', implode(',', $names($this->reports('2026-02-01'))));
        $this->assertSame(['OBR USD VENDOR'], $names($this->reports(null, null, 'usd vendor')));
        // dd/mm/yyyy too (the Classic boxes)
        $this->assertSame(['OBR USD VENDOR'], $names($this->reports('01/03/2026', '31/03/2026')));

        $html = $this->get('/vendoropeningbalances?branch='.$this->branch.'&fromdate=2026-03-01')->assertOk()->assertSee('OBR USD VENDOR')->getContent();
        $this->assertSame(1, substr_count($html, '>OPEN-P-'), 'only the vendor dated in March (OBR MIXED is dated February)');
        Livewire::test(CustomerOpeningBalances::class, ['filters' => ['branch' => $this->branch, 'search' => 'GOLD CUST']])
            ->assertSee('OBR GOLD CUST')->assertDontSee('OBR MIXED');
    }

    public function test_export_holds_the_rows_and_the_total(): void
    {
        $component = Livewire::test(CustomerOpeningBalances::class, ['filters' => ['branch' => $this->branch]])->callAction('exportCsv');
        $csv = base64_decode($component->effects['download']['content'] ?? '');
        $this->assertStringContainsString('Customer Opening Balances', $csv);
        $this->assertStringContainsString('Customer', $csv);
        $this->assertStringContainsString('"Gold owed to us (g)"', $csv);
        $this->assertStringContainsString('OBR GOLD CUST', $csv);
        $this->assertStringContainsString('Total', $csv);
        $this->assertStringNotContainsString('OBR USD VENDOR', $csv);

        $summary = Livewire::test(OpeningBalanceSummary::class, ['filters' => ['branch' => $this->branch]])->callAction('exportXlsx');
        $this->assertNotEmpty($summary->effects['download']['content'] ?? null);
        $this->assertTrue(DB::table('tbl_change_log')->where('action', 'Exported')->where('label', 'like', 'Report: Customer Opening Balances%')->exists());
    }

    public function test_access_follows_the_opening_balances_page(): void
    {
        $as = function (string $pages): void {
            $role = (int) DB::table('tbl_role')->insertGetId(['name' => 'OBR role '.uniqid(), 'allowedurls' => $pages]);
            $user = User::query()->where('role', 1)->firstOrFail();
            $user->role = $role;
            $user->branch = 0;
            LegacyAccess::flush();
            $this->actingAs($user);
        };

        $as('accountopenings.php');
        $this->assertTrue(OpeningBalanceSummary::canAccess());
        $this->assertTrue(CustomerOpeningBalances::canAccess());
        $this->assertFalse(OpeningStock::canAccess());
        $this->get('/openingbalancesummary')->assertOk();
        $this->get('/openingstock')->assertRedirect('/');

        $as('partyopenings.php');
        $this->assertTrue(OpeningBalanceRegister::canAccess());
        $this->get('/customeropeningbalances')->assertOk();

        $as('viewopeningsm.php');
        $this->assertTrue(OpeningStock::canAccess());
        $this->assertFalse(VendorOpeningBalances::canAccess());
        $this->get('/openingstock')->assertOk();
        $this->get('/vendoropeningbalances')->assertRedirect('/');

        $as('viewinvoices.php');
        foreach (self::PAGES as $page) {
            $this->assertFalse($page::canAccess());
        }
    }

    public function test_the_dashboard_cards_and_the_sidebars_link_the_reports(): void
    {
        foreach ((new OpeningBalancesPage)->reports() as $card) {
            $this->assertNotNull($card['url'], $card['title'].' links');
            $this->assertSame(route('filament.admin.pages.'.$card['slug']), $card['url']);
        }
        Livewire::test(OpeningBalancesPage::class)->assertOk()->assertDontSee('<em>soon</em>', false);

        // Filament: the Report Center's "Opening Balances" group
        $this->assertContains('Opening Balances', AdminPanelProvider::CENTERS['reports']['groups']);
        foreach (self::PAGES as $page) {
            $this->assertSame('Opening Balances', $page::getNavigationGroup());
        }

        // Classic: the same group in the Report Center
        $html = $this->get('/openingbalancesummary')->assertOk()->getContent();
        $reports = strpos($html, 'data-section="reports"');
        $vat = strpos($html, 'data-section="vat"');
        foreach (Reports::CLASSIC as $path) {
            $at = strpos($html, 'href="'.url('/'.$path).'"');
            $this->assertNotFalse($at, $path.' is in the sidebar');
            $this->assertGreaterThan($reports, $at);
            $this->assertLessThan($vat, $at);
        }
    }
}
