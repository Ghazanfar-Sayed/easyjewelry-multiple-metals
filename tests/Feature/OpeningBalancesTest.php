<?php

namespace Tests\Feature;

use App\Filament\Pages\Openings\OpeningBalances as OpeningBalancesPage;
use App\Models\Account;
use App\Models\Party;
use App\Models\PartyType;
use App\Models\User;
use App\Services\OpeningBalances;
use App\Services\TrialBalanceService;
use App\Support\BalanceCache;
use App\Support\LegacyAccess;
use App\Support\Metal;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Openings > Opening Balances (App\Services\OpeningBalances + the Filament page): the register ties to the
 * Trial Balance's opening lines, the grids save exactly what Edit Party / Account Opening and Open Metal
 * save, the balancing side stays the shareholder, nothing changes when nothing is typed, permissions,
 * and grams are never added across metals.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing APP_CONFIG_CACHE=<scratch>/c.php APP_ROUTES_CACHE=<scratch>/r.php APP_EVENTS_CACHE=<scratch>/e.php \
 *     vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/OpeningBalancesTest.php
 */
class OpeningBalancesTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private int $shareholder;

    private int $silver;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        PartyType::flush();
        config(['legacy.branch_limit' => 100]);

        $this->branch = $this->row('tbl_branch', ['name' => 'OB Test Branch']);
        Party::ensureShareholders();
        $this->shareholder = (int) Party::defaultShareholder($this->branch);

        $this->silver = (int) (DB::table('tbl_metal_type')->where('name', 'Silver')->value('id')
            ?? DB::table('tbl_metal_type')->insertGetId(['name' => 'Silver', 'rate' => 3.5]));
        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->branch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->branch, 'metal_type_id' => $this->silver],
        ]);
        Metal::flush();

        $this->admin = User::query()->where('role', 1)->where('deleted', 0)->firstOrFail();
        $this->admin->branch = 0;
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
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
        return $this->row('tbl_party', $values + ['party_name' => $name, 'contact_number' => 'OB-'.$name, 'type' => PartyType::BUSINESS, 'currency' => 1, 'branch' => $this->branch]);
    }

    private function account(string $name, array $values = []): int
    {
        return $this->row('tbl_account', $values + ['name' => $name, 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->branch]);
    }

    private function item(string $code, int $metal, int $barcodeable, float $purity = 0.916): int
    {
        return $this->row('tbl_item', ['item_code' => $code.'-'.$this->branch, 'description' => $code, 'barcodeable' => $barcodeable, 'actual_purity' => $purity, 'metal_type_id' => $metal]);
    }

    /**
     * The Trial Balance's opening postings (General Ledger lines of source type "Opening"), per opening:
     * transaction id => [debit, credit].
     *
     * @return array<string, array{0: float, 1: float}>
     */
    private function trialBalanceOpenings(?int $branch): array
    {
        $ledger = app(TrialBalanceService::class)->ledger(null, '2999-12-31', $branch);
        $out = [];
        foreach ($ledger['accounts'] as $account) {
            foreach ($account['lines'] as $line) {
                if ($line['source_type'] !== 'Opening') {
                    continue;
                }
                $out[$line['transaction_id']][0] = ($out[$line['transaction_id']][0] ?? 0.0) + $line['debit'];
                $out[$line['transaction_id']][1] = ($out[$line['transaction_id']][1] ?? 0.0) + $line['credit'];
            }
        }

        return $out;
    }

    /** The same, from the service's register. */
    private function serviceOpenings(?int $branch): array
    {
        $ids = ['party' => 'PARTYOPENING-', 'account' => 'ACCOUNTOPENING-', 'metal' => 'METALOPENING-'];
        $out = [];
        foreach ((new OpeningBalances($branch))->entries() as $entry) {
            foreach ($entry['lines'] as $line) {
                $key = $ids[$entry['kind']].$entry['id'];
                $out[$key][0] = ($out[$key][0] ?? 0.0) + $line['debit'];
                $out[$key][1] = ($out[$key][1] ?? 0.0) + $line['credit'];
            }
        }

        return $out;
    }

    private function assertTiesToTrialBalance(?int $branch): void
    {
        $tb = $this->trialBalanceOpenings($branch);
        $mine = $this->serviceOpenings($branch);
        ksort($tb);
        ksort($mine);
        $this->assertSame(array_keys($tb), array_keys($mine), 'the same openings post');
        foreach ($tb as $key => [$debit, $credit]) {
            $this->assertEqualsWithDelta($debit, $mine[$key][0], 0.001, $key.' debit');
            $this->assertEqualsWithDelta($credit, $mine[$key][1], 0.001, $key.' credit');
        }

        $analysis = (new OpeningBalances($branch))->analysis();
        $this->assertTrue($analysis['totals']['balanced']);
        // every opening posts both sides: the ledger's debits are the openings' debits plus their credits
        $this->assertEqualsWithDelta(array_sum(array_column($tb, 0)), $analysis['totals']['debit'] + $analysis['totals']['credit'], 0.01);
        $this->assertEqualsWithDelta(array_sum(array_column($tb, 1)), $analysis['totals']['debit'] + $analysis['totals']['credit'], 0.01);
    }

    public function test_the_register_ties_to_the_trial_balance_opening_lines_on_the_dev_data(): void
    {
        $this->assertTiesToTrialBalance(null);
        foreach (DB::table('tbl_branch')->pluck('id') as $branch) {
            $this->assertTiesToTrialBalance((int) $branch);
        }
    }

    public function test_the_register_ties_with_currencies_a_from_less_opening_and_a_metal_opening(): void
    {
        $usd = $this->row('tbl_currency', ['currency_abbreviation' => 'OBU', 'exchange_rate' => 3.6725]);
        $this->party('CUST', ['currency_opening_balance' => 1000, 'currency_opening_creditdebit' => 1, 'opening_from_party' => $this->shareholder, 'opening_editor' => 1]);
        $this->party('USD VENDOR', ['currency' => $usd, 'contact_number' => 'OB-USDV', 'currency_opening_balance' => 200, 'currency_opening_creditdebit' => 0, 'metal_opening_balance' => 50, 'metal_opening_creditdebit' => 0, 'metal_opening_metal_type_id' => $this->silver, 'opening_from_party' => $this->shareholder, 'opening_editor' => 1]);
        $this->party('NO FROM', ['currency_opening_balance' => 70, 'currency_opening_creditdebit' => 1, 'opening_from_party' => 0]);
        $this->account('OB Bank', ['currency_opening_balance' => 5000, 'opening_from_party' => $this->shareholder, 'opening_editor' => 1, 'opening_edit_date' => '2026-01-01']);
        $opening = $this->row('tbl_opening', ['date' => '2026-01-01', 'totalquantity' => 0, 'totalgweight' => 10, 'totalpweight' => 9.16, 'subtotalmaking' => 40, 'totalmaking' => 40, 'creator' => 1, 'branch' => $this->branch, 'from_party' => $this->shareholder]);
        $this->row('tbl_opening_details', ['opening_id' => $opening, 'item_id' => $this->item('OBG', Metal::GOLD, 2), 'description' => 'g', 'purity' => 0.916, 'quantity' => 0, 'gweight' => 10, 'pweight' => 9.16, 'unitmaking' => 4, 'totalmaking' => 40, 'branch' => $this->branch]);
        $this->row('tbl_opening_details', ['opening_id' => $opening, 'item_id' => $this->item('OBS', $this->silver, 2, 0.999), 'description' => 's', 'purity' => 0.999, 'quantity' => 0, 'gweight' => 100, 'pweight' => 99.9, 'unitmaking' => 0.2, 'totalmaking' => 20, 'branch' => $this->branch]);

        $this->assertTiesToTrialBalance($this->branch);

        $a = (new OpeningBalances($this->branch))->analysis();
        $t = $a['totals'];
        $this->assertEqualsWithDelta(1000 + 70 + 5000 + 60, $t['debit'], 0.001);
        $this->assertEqualsWithDelta(200 * 3.6725, $t['credit'], 0.001);
        // debits − credits = the shareholders' side + the From-less remainder (Opening Balance Equity)
        $this->assertEqualsWithDelta($t['debit'] - $t['credit'], $t['shareholders'] + $t['equity'], 0.001);
        $this->assertEqualsWithDelta(70, $t['equity'], 0.001);
        $this->assertSame(1, $t['from_less']['count']);
        $this->assertFalse($t['clean']);

        // grams per metal, never added across metals
        $this->assertEqualsWithDelta(10, $a['stock_metals'][Metal::GOLD]['gweight'], 0.0001);
        $this->assertEqualsWithDelta(100, $a['stock_metals'][$this->silver]['gweight'], 0.0001);
        $this->assertEqualsWithDelta(50, $a['party_metals'][$this->silver]['pay'], 0.0001);
        $this->assertArrayNotHasKey(Metal::GOLD, $a['party_metals']);
        $metal = (new OpeningBalances($this->branch))->entry('metal', $opening);
        $this->assertSame([Metal::GOLD, $this->silver], array_keys($metal['metals']));
        $this->assertStringContainsString('Gold 10.000 g', $metal['description']);
        $this->assertStringContainsString('Silver 100.000 g', $metal['description']);
        $this->assertSame('OPEN-M-'.$opening, $metal['reference']);
    }

    public function test_every_tab_renders(): void
    {
        $this->party('RENDER', ['currency_opening_balance' => 10, 'currency_opening_creditdebit' => 1, 'opening_from_party' => $this->shareholder, 'opening_editor' => 1]);
        $this->item('OBR', Metal::GOLD, 1);

        foreach (array_keys(OpeningBalancesPage::TABS) as $tab) {
            Livewire::test(OpeningBalancesPage::class, ['branch' => $this->branch])
                ->set('tab', $tab)
                ->assertOk()
                ->assertSee(OpeningBalancesPage::TABS[$tab] === 'Posted openings' ? 'Posted openings' : OpeningBalancesPage::TABS[$tab]);
        }
    }

    /** The opening columns of a tbl_party row. */
    private function partyOpening(int $id): array
    {
        return (array) DB::table('tbl_party')->where('id', $id)->first(['currency_opening_balance', 'currency_opening_creditdebit', 'metal_opening_balance',
            'metal_opening_creditdebit', 'metal_opening_metal_type_id', 'opening_from_party', 'opening_editor', 'opening_edit_date', 'currency']);
    }

    /** The audit rows of a party opening, without ids, names and times. */
    private function partyAudit(int $id): array
    {
        return DB::table('tbl_party_opening_audit')->where('party_id', $id)->orderBy('id')->get()->map(function ($row) {
            $snapshot = json_decode((string) $row->snapshot_json, true);
            unset($snapshot['id'], $snapshot['ref'], $snapshot['party_name']);

            return [$row->action, $row->total, $row->currency_abb, $row->changes_json, $snapshot];
        })->all();
    }

    private function page()
    {
        return Livewire::test(OpeningBalancesPage::class, ['branch' => $this->branch]);
    }

    public function test_posting_parties_owes_us_and_we_owe_writes_what_edit_party_opening_writes(): void
    {
        // a debit (the party owes us) and a credit (we owe the party: what the Vendors tab took)
        foreach (['owes us' => ['debit', 'metal_debit', 1500, 20, 1], 'we owe' => ['credit', 'metal_credit', 300, 5, 0]] as $side => [$money, $metal, $amount, $grams, $flag]) {
            $grid = $this->party('GRID '.$side);
            $modal = $this->party('MODAL '.$side);

            $this->page()
                ->set('partyInputs.'.$grid, [$money => (string) $amount, $metal => (string) $grams, 'metal_type' => (string) $this->silver])
                ->callAction('post', [], ['tab' => 'parties'])
                ->assertHasNoActionErrors();

            // the Classic Edit Party Opening modal with the same figures
            $this->post('/modals/modaleditpartyopening', [
                'editpartyopeningid' => $modal, 'metalopeningbalance' => $grams, 'currencyopeningbalance' => $amount,
                'currencypartyopening' => 1, 'currencyopeningcreditdebitpartyopening' => $flag, 'metalopeningcreditdebitpartyopening' => $flag,
                'metalopeningmetalpartyopening' => $this->silver, 'openingfrompartyopening' => $this->shareholder,
            ]);

            $this->assertEquals($this->partyOpening($modal), $this->partyOpening($grid), $side.': the same columns');
            $this->assertSame($flag, (int) $this->partyOpening($grid)['currency_opening_creditdebit']);
            $this->assertSame($flag, (int) $this->partyOpening($grid)['metal_opening_creditdebit']);
            $this->assertSame($this->shareholder, (int) $this->partyOpening($grid)['opening_from_party']);
            $this->assertCount(1, $this->partyAudit($grid));
            $this->assertEquals($this->partyAudit($modal), $this->partyAudit($grid), $side.': the same audit row');
        }
    }

    public function test_the_parties_tab_lists_every_party_type_but_the_partners(): void
    {
        $retail = $this->party('OB TYPE RETAIL', ['type' => PartyType::RETAIL]);
        $business = $this->party('OB TYPE BUSINESS', ['type' => PartyType::BUSINESS]);
        $partner = $this->party('OB TYPE PARTNER', ['type' => PartyType::PARTNERS]);

        $page = $this->page()->set('tab', 'parties')->set('search', 'OB TYPE');
        $rows = collect($page->instance()->partyRows()['rows']);
        $this->assertEqualsCanonicalizing([$retail, $business], $rows->pluck('id')->all());
        $this->assertSame(PartyType::name(PartyType::RETAIL), $rows->firstWhere('id', $retail)['type']);
        $page->assertOk()->assertSee('OB TYPE RETAIL')->assertSee('OB TYPE BUSINESS')
            ->assertSee('Owes us')->assertSee('We owe')->assertSee('Party type');
        $this->assertNotContains($partner, $rows->pluck('id')->all());
    }

    public function test_a_party_opening_takes_one_side_and_a_positive_number(): void
    {
        $party = $this->party('OB BOTH SIDES');
        $before = DB::table('tbl_party_opening_audit')->count();

        foreach ([['debit' => '10', 'credit' => '5'], ['metal_debit' => '1', 'metal_credit' => '2'], ['debit' => '-10'], ['credit' => 'abc']] as $input) {
            $page = $this->page()->set('partyInputs.'.$party, $input);
            $this->assertNotNull($page->instance()->postBar('parties')['error'], json_encode($input));
            $this->assertFalse($page->instance()->canPost('parties'));
        }
        $this->assertSame($before, DB::table('tbl_party_opening_audit')->count());

        // a credit with grams owed to us: each figure keeps its own side
        $this->page()->set('partyInputs.'.$party, ['credit' => '250', 'metal_debit' => '3', 'metal_type' => (string) Metal::GOLD])
            ->callAction('post', [], ['tab' => 'parties']);
        $p = $this->partyOpening($party);
        $this->assertEquals([250.0, 0, 3.0, 1], [(float) $p['currency_opening_balance'], (int) $p['currency_opening_creditdebit'], (float) $p['metal_opening_balance'], (int) $p['metal_opening_creditdebit']]);
    }

    public function test_the_old_customers_and_vendors_tabs_open_the_parties_tab(): void
    {
        foreach (['customers', 'vendors'] as $old) {
            Livewire::withQueryParams(['tab' => $old])->test(OpeningBalancesPage::class, ['branch' => $this->branch])
                ->assertSet('tab', 'parties')->assertOk();
            $this->page()->call('setTab', $old)->assertSet('tab', 'parties');
        }
        $this->assertArrayNotHasKey('vendors', OpeningBalancesPage::TABS);
        $this->assertArrayNotHasKey('customers', OpeningBalancesPage::TABS);
        $this->assertSame('Parties', OpeningBalancesPage::TABS['parties']);
    }

    public function test_the_dashboard_shows_what_parties_owe_us_and_what_we_owe_them(): void
    {
        $this->party('OB DASH DEBIT', ['currency_opening_balance' => 700, 'currency_opening_creditdebit' => 1, 'opening_from_party' => $this->shareholder, 'opening_editor' => 1]);
        $this->party('OB DASH CREDIT', ['currency_opening_balance' => 200, 'currency_opening_creditdebit' => 0, 'opening_from_party' => $this->shareholder, 'opening_editor' => 1]);
        $t = (new OpeningBalances(null))->analysis()['totals'];
        $entries = collect((new OpeningBalances(null))->entries())->where('kind', 'party')->where('partner', false);
        // the same figures as before the tabs were merged: the debit and the credit party openings
        $this->assertEqualsWithDelta($entries->where('base', '>', 0)->sum('base'), $t['receivable'], 0.001);
        $this->assertEqualsWithDelta(-$entries->where('base', '<', 0)->sum('base'), $t['payable'], 0.001);
        $this->assertSame($entries->where('base', '>', 0)->count(), $t['receivable_parties']);
        $this->assertSame($entries->where('base', '<', 0)->count(), $t['payable_parties']);

        $amt = (int) cfg('amount_accuracy', 2);
        $home = (new OpeningBalances(null))->homeCurrency();
        $this->page()->assertSee('Parties owe us')->assertSee('We owe parties')
            ->assertSee($home.' '.number_format($t['receivable'], $amt))->assertSee($home.' '.number_format($t['payable'], $amt))
            ->assertDontSee('Customers owed us')->assertDontSee('We owed vendors');
    }

    public function test_posting_accounts_writes_what_edit_account_opening_writes_dated_the_opening_date(): void
    {
        $grid = $this->account('OB GRID BANK');
        $modal = $this->account('OB MODAL BANK');
        $loan = $this->account('OB LOAN', ['type' => 9, 'parentcategory' => 9]);
        $partner = $this->party('OB PARTNER', ['type' => PartyType::PARTNERS]);

        $this->page()
            ->set('date', '2026-01-01')
            ->set('accountInputs.a'.$grid, ['debit' => '2,500.50'])
            ->set('accountInputs.a'.$loan, ['credit' => '800'])
            ->set('accountInputs.p'.$partner, ['credit' => '10000'])
            ->callAction('post', [], ['tab' => 'accounts'])
            ->assertHasNoActionErrors();

        $this->post('/modals/modaleditaccountopening', [
            'editaccountopeningid' => $modal, 'currencyopeningbalance_ao' => 2500.5, 'currencyaccountopening_ao' => 1, 'openingfromaccountopening' => $this->shareholder,
        ]);

        $cols = ['currency_opening_balance', 'currency', 'opening_from_party', 'opening_editor'];
        $this->assertEquals((array) DB::table('tbl_account')->where('id', $modal)->first($cols), (array) DB::table('tbl_account')->where('id', $grid)->first($cols));
        // the Opening date is the account's "As of" (the Classic modal stamps today)
        $this->assertSame('2026-01-01', substr((string) DB::table('tbl_account')->where('id', $grid)->value('opening_edit_date'), 0, 10));
        $this->assertEquals(-800.0, (float) DB::table('tbl_account')->where('id', $loan)->value('currency_opening_balance'));
        $this->assertSame(1, DB::table('tbl_account_opening_audit')->where('account_id', $grid)->count());
        $this->assertSame(1, DB::table('tbl_account_opening_audit')->where('account_id', $loan)->count());

        // a partner's own opening is on the party and names no other shareholder
        $p = $this->partyOpening($partner);
        $this->assertEquals(10000, (float) $p['currency_opening_balance']);
        $this->assertSame(0, (int) $p['currency_opening_creditdebit']);
        $this->assertSame(0, (int) $p['opening_from_party']);

        $this->assertTiesToTrialBalance($this->branch);
    }

    public function test_the_balancing_side_is_the_chosen_shareholder_of_the_branch(): void
    {
        $second = $this->party('OB SECOND PARTNER', ['type' => PartyType::PARTNERS]);
        $customer = $this->party('OB BALANCED');

        $this->page()->assertSet('shareholder', $this->shareholder)
            ->set('shareholder', $second)
            ->set('partyInputs.'.$customer, ['debit' => '100'])
            ->callAction('post', [], ['tab' => 'parties']);
        $this->assertSame($second, (int) DB::table('tbl_party')->where('id', $customer)->value('opening_from_party'));

        $entry = (new OpeningBalances($this->branch))->entry('party', $customer);
        $this->assertSame('shareholder', $entry['balanced_by']);
        $this->assertSame([100.0, 0.0], [$entry['lines'][1]['credit'], $entry['lines'][1]['debit']]);

        // a shareholder of another branch is refused and nothing is saved
        $other = (int) Party::defaultShareholder((int) DB::table('tbl_branch')->where('id', '!=', $this->branch)->value('id'));
        $before = DB::table('tbl_party_opening_audit')->count();
        $this->page()->set('shareholder', $other)
            ->set('partyInputs.'.$customer, ['debit' => '999'])
            ->callAction('post', [], ['tab' => 'parties']);
        $this->assertEquals(100, (float) DB::table('tbl_party')->where('id', $customer)->value('currency_opening_balance'));
        $this->assertSame($before, DB::table('tbl_party_opening_audit')->count());
    }

    public function test_nothing_changes_when_nothing_is_entered_or_the_figures_are_what_is_saved(): void
    {
        $party = $this->party('OB SAME', ['currency_opening_balance' => 400, 'currency_opening_creditdebit' => 1, 'opening_from_party' => $this->shareholder, 'opening_editor' => 1]);
        $account = $this->account('OB SAME BANK', ['currency_opening_balance' => 50, 'opening_from_party' => $this->shareholder, 'opening_editor' => 1, 'opening_edit_date' => date('Y').'-01-01']);
        $count = fn () => [DB::table('tbl_party_opening_audit')->count(), DB::table('tbl_account_opening_audit')->count(), DB::table('tbl_opening_audit')->count(), DB::table('tbl_opening')->count()];
        $before = $count();
        $party0 = $this->partyOpening($party);

        $page = $this->page();
        foreach (['accounts', 'parties', 'stock'] as $tab) {
            $page->callAction('post', [], ['tab' => $tab]);
        }
        $page->set('partyInputs.'.$party, ['debit' => '400'])->callAction('post', [], ['tab' => 'parties']);
        $page->set('accountInputs.a'.$account, ['debit' => '50'])->callAction('post', [], ['tab' => 'accounts']);

        $this->assertSame($before, $count());
        $this->assertEquals($party0, $this->partyOpening($party));
    }

    public function test_posting_stock_saves_one_metal_opening_through_open_metal(): void
    {
        $ring = $this->item('OBRING', Metal::GOLD, 1, 0.75);
        $bar = $this->item('OBBAR', $this->silver, 2, 0.999);

        $this->page()
            ->set('date', '2026-01-01')
            ->set('stockInputs.'.$ring, ['weights' => '5.2, 6.1', 'making' => '10'])
            ->set('stockInputs.'.$bar, ['gweight' => '100', 'qty' => '1', 'making' => '0.5'])
            ->callAction('post', ['closing_password' => null], ['tab' => 'stock'])
            ->assertHasNoActionErrors();

        $opening = DB::table('tbl_opening')->where('branch', $this->branch)->orderByDesc('id')->first();
        $this->assertNotNull($opening);
        $this->assertSame('2026-01-01', (string) $opening->date);
        $this->assertSame($this->shareholder, (int) $opening->from_party);
        $this->assertEqualsWithDelta(113 + 50, (float) $opening->totalmaking, 0.001);
        $this->assertSame(2, DB::table('tbl_opening_details')->where('opening_id', $opening->id)->count());
        $this->assertSame(2, DB::table('tbl_item_barcode')->where('in_type', 4)->where('in_ref_id', $opening->id)->count());
        $this->assertEqualsWithDelta(100, (float) DB::table('tbl_item_nonbarcode')->where('item_id', $bar)->where('branch', $this->branch)->value('rem_gweight'), 0.001);
        $this->assertSame(1, DB::table('tbl_opening_audit')->where('opening_id', $opening->id)->where('action', 'Added')->count());

        $entry = (new OpeningBalances($this->branch))->entry('metal', (int) $opening->id);
        $this->assertEqualsWithDelta(11.3, $entry['metals'][Metal::GOLD]['gweight'], 0.0001);
        $this->assertEqualsWithDelta(100, $entry['metals'][$this->silver]['gweight'], 0.0001);
        $this->assertEqualsWithDelta(8.475, $entry['metals'][Metal::GOLD]['pweight'], 0.0001);
        $this->assertTiesToTrialBalance($this->branch);
    }

    public function test_delete_sets_a_party_opening_to_zero_and_deletes_a_metal_opening_keeping_the_reason(): void
    {
        $party = $this->party('OB DELETE', ['currency_opening_balance' => 400, 'currency_opening_creditdebit' => 1, 'metal_opening_balance' => 3, 'metal_opening_creditdebit' => 1, 'opening_from_party' => $this->shareholder, 'opening_editor' => 1]);
        $this->page()->callAction('removeOpening', ['reason' => 'Typed twice'], ['ref' => 'OPEN-P-'.$party])->assertHasNoActionErrors();

        $p = $this->partyOpening($party);
        $this->assertEquals([0.0, 0.0, 0], [(float) $p['currency_opening_balance'], (float) $p['metal_opening_balance'], (int) $p['opening_from_party']]);
        $row = DB::table('tbl_party_opening_audit')->where('party_id', $party)->orderByDesc('id')->first();
        $this->assertStringContainsString('reason: Typed twice', $row->summary);
        $this->assertSame('Typed twice', json_decode($row->snapshot_json, true)['reason']);
        $this->assertNull((new OpeningBalances($this->branch))->entry('party', $party));

        // a metal opening: deleted as View Openings does (LegacyDeleter type 14)
        $item = $this->item('OBDEL', Metal::GOLD, 2);
        $this->page()->set('stockInputs.'.$item, ['gweight' => '10'])->callAction('post', [], ['tab' => 'stock']);
        $id = (int) DB::table('tbl_opening')->where('branch', $this->branch)->max('id');
        $this->assertGreaterThan(0, $id);
        $this->page()->callAction('removeOpening', ['reason' => 'Wrong branch'], ['ref' => 'OPEN-M-'.$id])->assertHasNoActionErrors();
        $this->assertFalse(DB::table('tbl_opening')->where('id', $id)->exists());
        $deleted = DB::table('tbl_opening_audit')->where('opening_id', $id)->where('action', 'Deleted')->first();
        $this->assertStringContainsString('reason: Wrong branch', $deleted->summary);
        $audit = (new OpeningBalances($this->branch))->audit();
        $this->assertSame('Wrong branch', collect($audit)->firstWhere('key', 'metal:'.$deleted->id)['reason']);
    }

    public function test_access_follows_the_party_and_account_openings_pages(): void
    {
        $as = function (string $pages, array $permissions = []): void {
            $role = (int) DB::table('tbl_role')->insertGetId(['name' => 'OB role '.uniqid(), 'allowedurls' => $pages]);
            foreach ($permissions as $permission) {
                DB::table('tbl_role_permission')->insert(['role_id' => $role, 'permission' => $permission]);
            }
            $user = User::query()->where('role', 1)->firstOrFail();
            $user->role = $role;
            $user->branch = 0;
            LegacyAccess::flush();
            $this->actingAs($user);
        };

        $as('viewinvoices');
        $this->assertFalse(OpeningBalancesPage::canAccess());

        $as('partyopenings', ['party.edit']);
        $this->assertTrue(OpeningBalancesPage::canAccess());
        $this->assertTrue(OpeningBalancesPage::canPostParties());
        $this->assertFalse(OpeningBalancesPage::canAccounts());
        $this->assertFalse(OpeningBalancesPage::canStock());

        $as('accountopenings,openmetal', ['opening.create']);
        $this->assertTrue(OpeningBalancesPage::canAccess());
        $this->assertFalse(OpeningBalancesPage::canParties());
        $this->assertFalse(OpeningBalancesPage::canPostAccounts(), 'saving needs account.edit, as the modal does');
        $this->assertTrue(OpeningBalancesPage::canStock());
    }
}
