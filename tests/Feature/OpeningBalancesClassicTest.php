<?php

namespace Tests\Feature;

use App\Filament\Pages\Openings\OpeningBalances as OpeningBalancesPage;
use App\Models\Party;
use App\Models\PartyType;
use App\Models\User;
use App\Services\OpeningBalances;
use App\Support\BalanceCache;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Openings > Opening Balances, Classic (/openingbalances, OpeningbalancesController): every tab renders, each
 * grid writes exactly what the Filament page writes for the same input (same columns, same audit row), stock
 * posts one metal opening through Open Metal, Delete keeps the reason, the dashboard shows the service's
 * figures, the permissions are the panel's, and a post is saved once per opened form.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing APP_CONFIG_CACHE=<scratch>/c.php APP_ROUTES_CACHE=<scratch>/r.php APP_EVENTS_CACHE=<scratch>/e.php \
 *     vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/OpeningBalancesClassicTest.php
 */
class OpeningBalancesClassicTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private int $shareholder;

    private int $silver;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        PartyType::flush();
        config(['legacy.branch_limit' => 100]);

        $this->branch = $this->row('tbl_branch', ['name' => 'OBC Test Branch']);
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
        return $this->row('tbl_party', $values + ['party_name' => $name, 'contact_number' => 'OBC-'.$name, 'type' => PartyType::BUSINESS, 'currency' => 1, 'branch' => $this->branch]);
    }

    private function account(string $name, array $values = []): int
    {
        return $this->row('tbl_account', $values + ['name' => $name, 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->branch]);
    }

    private function item(string $code, int $metal, int $barcodeable, float $purity = 0.916): int
    {
        return $this->row('tbl_item', ['item_code' => $code.'-'.$this->branch, 'description' => $code, 'barcodeable' => $barcodeable, 'actual_purity' => $purity, 'metal_type_id' => $metal]);
    }

    /** The Filament page, on the test branch. */
    private function panel()
    {
        return Livewire::test(OpeningBalancesPage::class, ['branch' => $this->branch]);
    }

    /** A post of the Classic page with the default Settings (the panel's: Opening date 1 January, the branch's shareholder). */
    private function classic(array $data)
    {
        return $this->post('/openingbalances', $data + ['branch' => $this->branch, 'date' => date('Y').'-01-01', 'shareholder' => $this->shareholder]);
    }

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

    private function accountAudit(int $id): array
    {
        return DB::table('tbl_account_opening_audit')->where('account_id', $id)->orderBy('id')->get()->map(function ($row) {
            $snapshot = json_decode((string) $row->snapshot_json, true);
            unset($snapshot['id'], $snapshot['ref'], $snapshot['name'], $snapshot['account_name'], $snapshot['party_name']);

            return [$row->action, $row->changes_json, $snapshot];
        })->all();
    }

    public function test_every_tab_renders_for_an_admin(): void
    {
        $this->party('RENDER', ['currency_opening_balance' => 10, 'currency_opening_creditdebit' => 1, 'opening_from_party' => $this->shareholder, 'opening_editor' => 1]);
        $this->item('OBCR', Metal::GOLD, 1);

        $expect = [
            'dashboard' => 'Opening balances at a glance',
            'accounts' => 'Opening debit',
            'parties' => '<th class="text-right">Metal we owe</th>',
            'stock' => 'Pieces (g each) / Qty',
            'posted' => 'OPEN-P-',
            'audit' => '<th>When</th><th>User</th><th>Area</th>',
        ];
        foreach ($expect as $tab => $text) {
            $html = $this->get('/openingbalances?tab='.$tab.'&branch='.$this->branch)->assertOk()
                ->assertSee('Balancing shareholder')
                ->assertSee('Posted openings (', false)
                ->assertSee($text, false)
                ->getContent();
            $this->assertMatchesRegularExpression('~aria-selected="true" data-ob-tab="'.$tab.'"~', $html, $tab.' is the open tab');
        }

        // the Customers / Vendors tabs of the first version redirect to the Parties tab, keeping the Settings
        foreach (['customers', 'vendors'] as $old) {
            $this->get('/openingbalances?tab='.$old.'&branch='.$this->branch)
                ->assertRedirect(url('/openingbalances').'?'.http_build_query(['tab' => 'parties', 'branch' => $this->branch]));
        }
        $this->get('/openingbalances?branch='.$this->branch)->assertDontSee('data-ob-tab="vendors"', false)->assertDontSee('data-ob-tab="customers"', false);

        // the sidebar links the page first in Openings
        $html = $this->get('/openingbalances')->getContent();
        $this->assertNotFalse($at = strpos($html, '/openingbalances"'));
        $this->assertLessThan(strpos($html, '/partyopenings"'), $at);
    }

    public function test_parties_write_what_the_filament_page_writes(): void
    {
        // a debit (the party owes us) and a credit (we owe the party: what the Vendors tab took), of two party types
        foreach (['owes us' => [['debit' => '1500', 'metal_debit' => '20'], PartyType::RETAIL], 'we owe' => [['credit' => '300', 'metal_credit' => '5'], PartyType::BUSINESS]] as $side => [$figures, $type]) {
            $panel = $this->party('PANEL '.$side, ['type' => $type]);
            $classic = $this->party('CLASSIC '.$side, ['type' => $type]);
            $input = $figures + ['metal_type' => (string) $this->silver];

            $this->panel()->set('partyInputs.'.$panel, $input)->callAction('post', [], ['tab' => 'parties'])->assertHasNoActionErrors();
            $this->classic(['post' => 'parties', 'tab' => 'parties', 'partyInputs' => [$classic => $input]])
                ->assertRedirect()->assertSessionHas('swal', fn ($s) => $s['icon'] === 'success');

            $this->assertEquals($this->partyOpening($panel), $this->partyOpening($classic), $side.': the same columns');
            $this->assertSame($side === 'owes us' ? 1 : 0, (int) $this->partyOpening($classic)['currency_opening_creditdebit']);
            $this->assertSame($this->shareholder, (int) $this->partyOpening($classic)['opening_from_party']);
            $this->assertCount(1, $this->partyAudit($classic));
            $this->assertEquals($this->partyAudit($panel), $this->partyAudit($classic), $side.': the same audit row');
        }

        // the grid lists both party types, with their type
        $this->get('/openingbalances?tab=parties&branch='.$this->branch.'&search=CLASSIC')->assertOk()
            ->assertSee('CLASSIC owes us')->assertSee('CLASSIC we owe')
            ->assertSee('name="partyInputs['.$classic.'][credit]"', false)
            ->assertSee(PartyType::name(PartyType::RETAIL))->assertSee(PartyType::name(PartyType::BUSINESS));
    }

    public function test_accounts_write_what_the_filament_page_writes(): void
    {
        $panel = $this->account('OBC PANEL BANK');
        $classic = $this->account('OBC CLASSIC BANK');
        $panelLoan = $this->account('OBC PANEL LOAN', ['type' => 9, 'parentcategory' => 9]);
        $classicLoan = $this->account('OBC CLASSIC LOAN', ['type' => 9, 'parentcategory' => 9]);
        $panelPartner = $this->party('OBC PANEL PARTNER', ['type' => PartyType::PARTNERS]);
        $classicPartner = $this->party('OBC CLASSIC PARTNER', ['type' => PartyType::PARTNERS]);

        $this->panel()->set('date', '2026-01-01')
            ->set('accountInputs.a'.$panel, ['debit' => '2,500.50'])
            ->set('accountInputs.a'.$panelLoan, ['credit' => '800'])
            ->set('accountInputs.p'.$panelPartner, ['credit' => '10000'])
            ->callAction('post', [], ['tab' => 'accounts'])->assertHasNoActionErrors();
        $this->classic(['post' => 'accounts', 'date' => '2026-01-01', 'accountInputs' => [
            'a'.$classic => ['debit' => '2,500.50'], 'a'.$classicLoan => ['credit' => '800'], 'p'.$classicPartner => ['credit' => '10000'],
        ]])->assertRedirect()->assertSessionHas('swal', fn ($s) => $s['icon'] === 'success' && str_contains($s['title'], '3 balances'));

        $cols = ['currency_opening_balance', 'currency', 'opening_from_party', 'opening_editor', 'opening_edit_date'];
        foreach ([[$panel, $classic], [$panelLoan, $classicLoan]] as [$p, $c]) {
            $this->assertEquals((array) DB::table('tbl_account')->where('id', $p)->first($cols), (array) DB::table('tbl_account')->where('id', $c)->first($cols));
            $this->assertCount(1, $this->accountAudit($c));
            $this->assertEquals($this->accountAudit($p), $this->accountAudit($c));
        }
        $this->assertSame('2026-01-01', substr((string) DB::table('tbl_account')->where('id', $classic)->value('opening_edit_date'), 0, 10));
        $this->assertEquals($this->partyOpening($panelPartner), $this->partyOpening($classicPartner));
        $this->assertEquals($this->partyAudit($panelPartner), $this->partyAudit($classicPartner));
    }

    public function test_a_refused_post_saves_nothing_and_keeps_what_was_typed(): void
    {
        $customer = $this->party('OBC REFUSED');
        $before = DB::table('tbl_party_opening_audit')->count();

        $this->classic(['post' => 'parties', 'partyInputs' => [$customer => ['debit' => 'abc']]])
            ->assertRedirect()->assertSessionHas('swal', fn ($s) => $s['icon'] === 'error' && str_contains($s['text'], 'enter the amount as a positive number'))
            ->assertSessionHasInput('partyInputs.'.$customer.'.debit', 'abc');
        $this->assertSame($before, DB::table('tbl_party_opening_audit')->count());

        // the next page shows it again in the grid
        $this->get('/openingbalances?tab=parties&branch='.$this->branch)->assertSee('value="abc"', false);
    }

    public function test_stock_posts_one_metal_opening_like_the_filament_page(): void
    {
        $ring = $this->item('OBCRING', Metal::GOLD, 1, 0.75);
        $bar = $this->item('OBCBAR', $this->silver, 2, 0.999);
        $inputs = [$ring => ['weights' => '5.2, 6.1', 'making' => '10'], $bar => ['gweight' => '100', 'qty' => '1', 'making' => '0.5']];

        $this->panel()->set('date', '2026-01-01')->set('stockInputs', $inputs)
            ->callAction('post', ['closing_password' => null], ['tab' => 'stock'])->assertHasNoActionErrors();
        $panel = DB::table('tbl_opening')->where('branch', $this->branch)->orderByDesc('id')->first();

        $response = $this->classic(['post' => 'stock', 'tab' => 'stock', 'date' => '2026-01-01', 'stockInputs' => $inputs]);
        $classic = DB::table('tbl_opening')->where('branch', $this->branch)->orderByDesc('id')->first();
        $this->assertNotSame($panel->id, $classic->id);
        $response->assertRedirect()
            ->assertSessionHas('swal', fn ($s) => $s['icon'] === 'success' && ($s['link'] ?? '') === 'Print tags' && str_contains($s['url'], '/barcodeitemsshow?type=4&id='.$classic->id))
            ->assertSessionHas('ob_stock_posted', fn ($p) => $p['reference'] === 'OPEN-M-'.$classic->id);

        $header = fn ($o) => array_diff_key((array) $o, array_flip(['id', 'created_at', 'updated_at']));
        $this->assertEquals($header($panel), $header($classic));
        $lines = fn ($id) => DB::table('tbl_opening_details')->where('opening_id', $id)->orderBy('item_id')->get(['item_id', 'purity', 'quantity', 'gweight', 'pweight', 'unitmaking', 'totalmaking'])->map(fn ($r) => (array) $r)->all();
        $this->assertEquals($lines($panel->id), $lines($classic->id));
        $this->assertSame(2, DB::table('tbl_item_barcode')->where('in_type', 4)->where('in_ref_id', $classic->id)->count());
        $this->assertSame(1, DB::table('tbl_opening_audit')->where('opening_id', $classic->id)->where('action', 'Added')->count());
        $this->assertSame($this->shareholder, (int) $classic->from_party);
        $this->assertSame('2026-01-01', (string) $classic->date);
    }

    public function test_stock_fix_and_hedge_post_what_the_filament_page_posts(): void
    {
        $ring = $this->item('OBCFIX', Metal::GOLD, 2, 0.916);
        $bar = $this->item('OBCFIXS', $this->silver, 2, 0.999);
        $inputs = [$ring => ['gweight' => '20', 'making' => '5'], $bar => ['gweight' => '100', 'making' => '0.5']];
        $latest = fn () => DB::table('tbl_opening')->where('branch', $this->branch)->orderByDesc('id')->first();
        $header = fn ($o) => array_diff_key((array) $o, array_flip(['id', 'created_at', 'updated_at']));
        $lines = fn ($id) => DB::table('tbl_opening_details')->where('opening_id', $id)->orderBy('item_id')->get(['item_id', 'gweight', 'pweight', 'totalmaking', 'metalvalue'])->map(fn ($r) => (array) $r)->all();
        $fixings = fn ($id) => DB::table('tbl_fix_metal')->where('opening_id', $id)->count();

        foreach ([[2, 2], [1, 1]] as [$type, $hedge]) {
            $this->panel()->set('stockInputs', $inputs)->set('stockType', $type)->set('stockHedge', $hedge)->set('stockRate', '2400')
                ->callAction('post', ['closing_password' => null], ['tab' => 'stock'])->assertHasNoActionErrors();
            $panel = $latest();
            $this->classic(['post' => 'stock', 'stockInputs' => $inputs, 'stockType' => (string) $type, 'stockHedge' => (string) $hedge, 'stockRate' => '2400'])
                ->assertSessionHas('swal', fn ($s) => $s['icon'] === 'success');
            $classic = $latest();

            $this->assertNotSame($panel->id, $classic->id);
            $this->assertSame($type, (int) $classic->openingtype);
            $this->assertEquals($header($panel), $header($classic), 'type '.$type.': the same header');
            $this->assertEquals($lines($panel->id), $lines($classic->id), 'type '.$type.': the same lines');
            $this->assertGreaterThan(0, (float) $classic->totalmetalvalue);
            $this->assertSame($fixings($panel->id), $fixings($classic->id));
        }
        $this->assertGreaterThan(0, $fixings($classic->id), 'a hedged opening raises its fixings');

        // the Stock tab shows the settings; a Fix preview says what the shareholder is owed
        $this->get('/openingbalances?tab=stock&branch='.$this->branch)->assertSee('name="stockType"', false)->assertSee('Rate (Ounce) $');
        $r = $this->postJson('/openingbalances', ['do' => 'preview', 'preview' => 'stock', 'branch' => $this->branch, 'shareholder' => $this->shareholder,
            'stockInputs' => $inputs, 'stockType' => '2', 'stockRate' => '2400'])->assertOk()->json();
        $this->assertStringContainsString('Fix: the metal value', $r['html']);
        $this->assertNotSame('0.0000', $r['rate_g']);
    }

    public function test_delete_needs_a_reason_and_keeps_it_and_a_locked_opening_is_refused(): void
    {
        $party = $this->party('OBC DELETE', ['currency_opening_balance' => 400, 'currency_opening_creditdebit' => 1, 'metal_opening_balance' => 3, 'metal_opening_creditdebit' => 1, 'opening_from_party' => $this->shareholder, 'opening_editor' => 1]);

        $this->classic(['do' => 'delete', 'ref' => 'OPEN-P-'.$party, 'reason' => '  '])
            ->assertSessionHas('swal', fn ($s) => $s['icon'] === 'error' && str_contains($s['text'], 'reason'));
        $this->assertEquals(400, (float) DB::table('tbl_party')->where('id', $party)->value('currency_opening_balance'));

        $this->classic(['do' => 'delete', 'ref' => 'OPEN-P-'.$party, 'reason' => 'Typed twice'])
            ->assertRedirectContains('tab=posted')->assertSessionHas('swal', fn ($s) => $s['icon'] === 'success');
        $p = $this->partyOpening($party);
        $this->assertEquals([0.0, 0.0, 0], [(float) $p['currency_opening_balance'], (float) $p['metal_opening_balance'], (int) $p['opening_from_party']]);
        $row = DB::table('tbl_party_opening_audit')->where('party_id', $party)->orderByDesc('id')->first();
        $this->assertStringContainsString('reason: Typed twice', $row->summary);

        // an account opening: zero through its save
        $account = $this->account('OBC DELETE BANK', ['currency_opening_balance' => 50, 'opening_from_party' => $this->shareholder, 'opening_editor' => 1, 'opening_edit_date' => '2026-01-01']);
        $this->classic(['do' => 'delete', 'ref' => 'OPEN-A-'.$account, 'reason' => 'Not ours']);
        $this->assertEquals(0, (float) DB::table('tbl_account')->where('id', $account)->value('currency_opening_balance'));
        $this->assertStringContainsString('reason: Not ours', (string) DB::table('tbl_account_opening_audit')->where('account_id', $account)->orderByDesc('id')->value('summary'));

        // a metal opening: deleted as View Openings does (LegacyDeleter type 14)
        $item = $this->item('OBCDEL', Metal::GOLD, 2);
        $this->classic(['post' => 'stock', 'stockInputs' => [$item => ['gweight' => '10']]]);
        $id = (int) DB::table('tbl_opening')->where('branch', $this->branch)->max('id');
        $this->assertGreaterThan(0, $id);
        $this->classic(['do' => 'delete', 'ref' => 'OPEN-M-'.$id, 'reason' => 'Wrong branch'])->assertSessionHas('swal', fn ($s) => $s['icon'] === 'success');
        $this->assertFalse(DB::table('tbl_opening')->where('id', $id)->exists());
        $this->assertStringContainsString('reason: Wrong branch', (string) DB::table('tbl_opening_audit')->where('opening_id', $id)->where('action', 'Deleted')->value('summary'));

        // a locked metal opening is refused
        $this->classic(['post' => 'stock', 'stockInputs' => [$item => ['gweight' => '4']]]);
        $locked = (int) DB::table('tbl_opening')->where('branch', $this->branch)->max('id');
        DB::table('tbl_opening')->where('id', $locked)->update(['locked' => 1]);
        $this->classic(['do' => 'delete', 'ref' => 'OPEN-M-'.$locked, 'reason' => 'Try'])
            ->assertSessionHas('swal', fn ($s) => $s['icon'] === 'error' && str_contains($s['text'], 'cannot be deleted'));
        $this->assertTrue(DB::table('tbl_opening')->where('id', $locked)->exists());
    }

    public function test_the_dashboard_shows_the_service_figures(): void
    {
        $this->party('OBC DASH', ['currency_opening_balance' => 1234.5, 'currency_opening_creditdebit' => 1, 'opening_from_party' => $this->shareholder, 'opening_editor' => 1]);
        $this->account('OBC DASH BANK', ['currency_opening_balance' => 777, 'opening_from_party' => $this->shareholder, 'opening_editor' => 1, 'opening_edit_date' => '2026-01-01']);

        $view = $this->get('/openingbalances?branch='.$this->branch)->assertOk()->viewData('analysis');
        $svc = new OpeningBalances(Legacy::sessionBranch());
        $this->assertEquals($svc->analysis(), $view);

        $t = $view['totals'];
        $home = $svc->homeCurrency();
        $amt = (int) cfg('amount_accuracy', 2);
        $this->get('/openingbalances?branch='.$this->branch)
            ->assertSee($home.' '.number_format($t['debit'], $amt))
            ->assertSee($home.' '.number_format($t['credit'], $amt))
            ->assertSee($home.' '.number_format($t['shareholders'], $amt))
            ->assertSee($home.' '.number_format($t['receivable'], $amt))
            ->assertSee($home.' '.number_format($t['payable'], $amt))
            ->assertSee('Parties owe us')->assertSee('We owe parties')
            ->assertDontSee('Customers owed us')->assertDontSee('We owed vendors');
    }

    public function test_permissions_are_the_filament_pages(): void
    {
        $as = function (string $pages, array $permissions = []): void {
            $role = (int) DB::table('tbl_role')->insertGetId(['name' => 'OBC role '.uniqid(), 'allowedurls' => $pages]);
            foreach ($permissions as $permission) {
                DB::table('tbl_role_permission')->insert(['role_id' => $role, 'permission' => $permission]);
            }
            $user = User::query()->where('role', 1)->firstOrFail();
            $user->role = $role;
            $user->branch = 0;
            LegacyAccess::flush();
            $this->actingAs($user);
        };
        $account = $this->account('OBC PERM BANK');
        $customer = $this->party('OBC PERM');

        // neither opening page: no access
        $as('viewinvoices.php');
        $this->get('/openingbalances')->assertRedirect('/');
        $this->post('/openingbalances', ['post' => 'parties', 'branch' => $this->branch, 'partyInputs' => [$customer => ['debit' => '5']]])->assertRedirect('/');
        $this->assertEquals(0, (float) DB::table('tbl_party')->where('id', $customer)->value('currency_opening_balance'));

        // Party Openings only: no Accounts grid, no account posting; parties post with party.edit
        $as('partyopenings.php', ['party.edit']);
        $this->get('/openingbalances?tab=accounts&branch='.$this->branch)->assertOk()
            ->assertSee('Account openings need the Account Openings page in your role.')
            ->assertDontSee('name="accountInputs[', false)
            ->assertSee('name="partyInputs['.$customer.'][debit]"', false);
        $this->post('/openingbalances', ['post' => 'accounts', 'branch' => $this->branch, 'shareholder' => $this->shareholder, 'accountInputs' => ['a'.$account => ['debit' => '100']]])
            ->assertSessionHas('swal', fn ($s) => $s['icon'] === 'error');
        $this->assertEquals(0, (float) DB::table('tbl_account')->where('id', $account)->value('currency_opening_balance'));
        $this->post('/openingbalances', ['post' => 'parties', 'branch' => $this->branch, 'shareholder' => $this->shareholder, 'partyInputs' => [$customer => ['debit' => '5']]])
            ->assertSessionHas('swal', fn ($s) => $s['icon'] === 'success');
        $this->assertEquals(5, (float) DB::table('tbl_party')->where('id', $customer)->value('currency_opening_balance'));
        // no Open Metal: the Stock tab says so
        $this->get('/openingbalances?tab=stock&branch='.$this->branch)->assertSee('it needs the right to enter Open Metal');

        // Account Openings without account.edit: the grid is read-only and a post is refused
        $as('accountopenings.php');
        $this->get('/openingbalances?tab=accounts&branch='.$this->branch)->assertOk()
            ->assertSee('Party openings need the Party Openings page in your role.')
            ->assertSee('name="accountInputs[a'.$account.'][debit]"', false);
        $this->post('/openingbalances', ['post' => 'accounts', 'branch' => $this->branch, 'shareholder' => $this->shareholder, 'accountInputs' => ['a'.$account => ['debit' => '100']]])
            ->assertSessionHas('swal', fn ($s) => $s['icon'] === 'error' && str_contains($s['text'], 'may not edit account openings'));
        $this->assertEquals(0, (float) DB::table('tbl_account')->where('id', $account)->value('currency_opening_balance'));
    }

    public function test_a_second_post_of_the_same_form_saves_nothing(): void
    {
        $customer = $this->party('OBC ONCE');
        $token = (string) Str::uuid();
        $data = ['post' => 'parties', '_once' => $token, 'partyInputs' => [$customer => ['debit' => '250']]];

        $this->classic($data)->assertSessionHas('swal', fn ($s) => $s['icon'] === 'success');
        $this->assertCount(1, $this->partyAudit($customer));

        // the same form again (a double click) with another figure: nothing is saved
        $data['partyInputs'][$customer]['debit'] = '999';
        $this->classic($data)->assertSessionHas('swal', fn ($s) => $s['title'] === 'Already saved');
        $this->assertEquals(250, (float) DB::table('tbl_party')->where('id', $customer)->value('currency_opening_balance'));
        $this->assertCount(1, $this->partyAudit($customer));
    }

    public function test_the_post_bar_preview_is_the_panels(): void
    {
        $customer = $this->party('OBC PREVIEW');
        $r = $this->postJson('/openingbalances', ['do' => 'preview', 'preview' => 'parties', 'branch' => $this->branch, 'shareholder' => $this->shareholder,
            'date' => date('Y').'-01-01', 'partyInputs' => [$customer => ['debit' => '1,000']]])->assertOk()->json();
        $this->assertTrue($r['can']);
        $this->assertStringContainsString('<strong>1</strong> balance entered', $r['html']);
        $this->assertStringContainsString('is credited to shareholder', $r['html']);
        $this->assertStringContainsString('1 balance(s) replace the opening saved on each party', $r['confirm']);
        $this->assertSame(0, (int) DB::table('tbl_party_opening_audit')->where('party_id', $customer)->count());
    }
}
