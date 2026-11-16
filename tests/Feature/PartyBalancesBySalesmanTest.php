<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\PartyBalances;
use App\Filament\Pages\Reports\PartyBalancesBySalesman as PartyBalancesBySalesmanPage;
use App\Models\PartyType;
use App\Models\Role;
use App\Models\User;
use App\Services\PartyBalancesBySalesman;
use App\Services\PartyBalanceService;
use App\Support\BalanceCache;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Party Balances by Salesman: every party's balance split by the user who created each movement.
 * Per party the users add up to the Party Balances figure, and the grand total equals the Party
 * Balances grand total.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/PartyBalancesBySalesmanTest.php
 */
class PartyBalancesBySalesmanTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private int $otherBranch;

    private int $party;

    private int $otherParty;

    private User $admin;

    /** @var array{a: int, b: int, c: int} */
    private array $users;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        PartyType::flush();
        config(['legacy.branch_limit' => 100]);

        $this->branch = $this->row('tbl_branch', ['name' => 'By Salesman Branch']);
        $this->otherBranch = $this->row('tbl_branch', ['name' => 'By Salesman Other Branch']);
        $type = $this->row('tbl_party_type', ['name' => 'By Salesman Type']);
        PartyType::flush();

        $this->users = [
            'a' => $this->user('bs.alice')->userid,
            'b' => $this->user('bs.bob')->userid,
            'c' => $this->user('bs.carol')->userid,
        ];

        // opening recorded by C: 10 g and 500 owed by the party
        $this->party = $this->row('tbl_party', [
            'party_name' => 'Salesman Split Party', 'type' => $type, 'branch' => $this->branch, 'currency' => 1, 'contact_number' => '0509990001',
            'metal_opening_balance' => 10, 'metal_opening_creditdebit' => 1,
            'currency_opening_balance' => 500, 'currency_opening_creditdebit' => 1,
            'opening_editor' => $this->users['c'],
        ]);

        // a Fix invoice of 1000 and an Unfix one of 20 g (+ 50 making) created by A
        $this->row('tbl_invoice', ['party' => $this->party, 'branch' => $this->branch, 'invoicetype' => 2, 'currency' => 1, 'exchangerate' => 1,
            'date' => '2026-01-05', 'total' => 1000, 'creator' => $this->users['a']]);
        $this->row('tbl_invoice', ['party' => $this->party, 'branch' => $this->branch, 'invoicetype' => 1, 'currency' => 1, 'exchangerate' => 1,
            'date' => '2026-01-06', 'totalpweight' => 20, 'totalgweight' => 22, 'totalmaking' => 50, 'creator' => $this->users['a']]);
        // a receipt of 300 created by B
        $this->row('tbl_transaction_currency', ['party' => $this->party, 'type' => 2, 'amount' => 300, 'schemedetailsidpaid' => 0,
            'date' => '2026-01-07', 'creator' => $this->users['b']]);
        // an invoice with no creator, and a position (tbl_position records none)
        $this->row('tbl_invoice', ['party' => $this->party, 'branch' => $this->branch, 'invoicetype' => 2, 'currency' => 1, 'exchangerate' => 1,
            'date' => '2026-01-08', 'total' => 40, 'creator' => 0]);
        $this->row('tbl_position', ['party' => $this->party, 'type' => 1, 'quantity' => 1, 'metalozrate' => 10, 'date' => '2026-01-09', 'reference' => '']);

        // a party of another branch, its invoice created by B
        $this->otherParty = $this->row('tbl_party', [
            'party_name' => 'Other Branch Party', 'type' => $type, 'branch' => $this->otherBranch, 'currency' => 1, 'contact_number' => '0509990002',
        ]);
        $this->row('tbl_invoice', ['party' => $this->otherParty, 'branch' => $this->otherBranch, 'invoicetype' => 2, 'currency' => 1, 'exchangerate' => 1,
            'date' => '2026-01-05', 'total' => 777, 'creator' => $this->users['b']]);

        $this->admin = User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        PartyType::flush();

        parent::tearDown();
    }

    private function user(string $name, int $role = 1, int $branch = 0): User
    {
        return User::create([
            'username' => $name, 'useremail' => $name.'@example.test', 'password' => Hash::make('secret'),
            'role' => $role, 'branch' => $branch, 'deleted' => 0, 'last_activity' => now(),
            'ipv4' => '', 'info' => '', 'notes' => '', 'color' => '', 'dppicid' => 0,
        ]);
    }

    /** @return array<int, array{0: float, 1: float}> creator => [metal, currency] of one party in the report */
    private function split(array $report, int $party): array
    {
        $out = [];
        foreach ($report['groups'] as $group) {
            foreach ($group['rows'] as $row) {
                if ($row['party'] === $party) {
                    $out[$group['user']] = [$row['metal'], $row['currency']];
                }
            }
        }

        return $out;
    }

    /** The Party Balances (Filament) grand total, as its two plain numbers. */
    private function partyBalancesGrandTotal(): array
    {
        $last = collect(PartyBalances::rows(null, true))->last();

        return [strip_tags($last['metal']), strip_tags($last['currency'])];
    }

    private function grandTotal(array $report): array
    {
        return [
            PartyBalancesBySalesmanPage::weight($report['metal']),
            PartyBalancesBySalesmanPage::baseMoney($report['currency']),
        ];
    }

    public function test_each_movement_counts_under_its_creator_and_they_add_up_to_the_party_balance(): void
    {
        $report = PartyBalancesBySalesman::build(null, null, null, false);
        $split = $this->split($report, $this->party);
        $u = $this->users;

        $this->assertEqualsWithDelta([20.0, 1050.0], $split[$u['a']], 0.0001);   // both invoices of A
        $this->assertEqualsWithDelta([0.0, -300.0], $split[$u['b']], 0.0001);    // B's receipt
        $this->assertEqualsWithDelta([10.0, 500.0], $split[$u['c']], 0.0001);    // C's opening
        // the creator-less invoice + the bought position: +1 oz = 31.1035 g, -(1 * 10 * 3.674)
        $this->assertEqualsWithDelta([31.1035, 40 - 36.74], $split[PartyBalanceService::UNKNOWN], 0.0001);

        $whole = fetchpartbals([$this->party])[$this->party];
        $this->assertEqualsWithDelta($whole[1], array_sum(array_column($split, 0)), 0.0001);
        $this->assertEqualsWithDelta($whole[2], array_sum(array_column($split, 1)), 0.0001);

        // the Party total column carries the Party Balances figure
        foreach ($report['groups'] as $group) {
            foreach ($group['rows'] as $row) {
                if ($row['party'] === $this->party) {
                    $this->assertEqualsWithDelta($whole[2], $row['party_currency'], 0.0001);
                }
            }
        }
    }

    public function test_the_split_matches_fetchpartbals_for_every_party(): void
    {
        $ids = DB::table('tbl_party')->pluck('id');
        $whole = fetchpartbals($ids);
        foreach (PartyBalanceService::balancesByCreator($ids) as $pid => $bycreator) {
            foreach ([1, 2, 6] as $i) {
                $this->assertEqualsWithDelta($whole[$pid][$i], array_sum(array_column($bycreator, $i)), 0.0001, "party $pid column $i");
            }
        }
    }

    public function test_the_grand_total_equals_the_party_balances_grand_total_for_all_branches(): void
    {
        $report = PartyBalancesBySalesman::build(null, null, null, true);

        $this->assertSame($this->partyBalancesGrandTotal(), array_map('strip_tags', $this->grandTotal($report)));
        $this->assertSame(PartyBalancesBySalesmanPage::weight($report['party_metal']), PartyBalancesBySalesmanPage::weight($report['metal']));
        $this->assertSame(PartyBalancesBySalesmanPage::baseMoney($report['party_currency']), PartyBalancesBySalesmanPage::baseMoney($report['currency']));
    }

    public function test_the_grand_total_equals_the_party_balances_grand_total_for_one_branch(): void
    {
        $report = PartyBalancesBySalesman::build(null, $this->branch, null, true);

        // Party Balances of a user of that branch
        $this->actingAs($this->user('bs.branchadmin', 1, $this->branch));
        $this->assertSame($this->partyBalancesGrandTotal(), array_map('strip_tags', $this->grandTotal($report)));
        $this->assertSame([], $this->split($report, $this->otherParty));

        // and every branch of the development data
        foreach (DB::table('tbl_branch')->pluck('id') as $branch) {
            $this->actingAs($this->admin);
            $report = PartyBalancesBySalesman::build(null, (int) $branch, null, true);
            $this->actingAs($this->user('bs.branch'.$branch, 1, (int) $branch));
            $this->assertSame($this->partyBalancesGrandTotal(), array_map('strip_tags', $this->grandTotal($report)), "branch $branch");
        }
    }

    public function test_the_salesman_filter_shows_only_that_user(): void
    {
        $report = PartyBalancesBySalesman::build(null, null, $this->users['b'], true);

        $this->assertSame([$this->users['b']], array_column($report['groups'], 'user'));
        $this->assertEqualsWithDelta(-300 + 777, $report['currency'], 0.0001);

        $system = PartyBalancesBySalesman::build(null, null, PartyBalancesBySalesman::salesman(PartyBalancesBySalesman::SYSTEM), true);
        $this->assertSame([PartyBalanceService::UNKNOWN], array_unique(array_column($system['groups'], 'user')));
    }

    public function test_hide_zero_balances_hides_zero_rows_and_users_left_empty(): void
    {
        // D creates a receipt and a payment that cancel out
        $d = $this->user('bs.dave')->userid;
        $this->row('tbl_transaction_currency', ['party' => $this->party, 'type' => 2, 'amount' => 75, 'date' => '2026-01-10', 'creator' => $d]);
        $this->row('tbl_transaction_currency', ['party' => $this->party, 'type' => 1, 'amount' => 75, 'date' => '2026-01-11', 'creator' => $d]);

        $hidden = PartyBalancesBySalesman::build(null, null, null, true);
        $shown = PartyBalancesBySalesman::build(null, null, null, false);

        $this->assertNotContains($d, array_column($hidden['groups'], 'user'));
        $this->assertContains($d, array_column($shown['groups'], 'user'));
        $this->assertArrayHasKey($d, $this->split($shown, $this->party));
        // a hidden row still counts
        $this->assertSame($this->grandTotal($shown), $this->grandTotal($hidden));
    }

    public function test_a_branch_user_only_sees_their_own_branch(): void
    {
        $role = Role::create(['name' => 'By salesman role', 'allowedurls' => 'partybalances.php']);
        $clerk = $this->user('bs.clerk', $role->id, $this->branch);
        $this->actingAs($clerk);

        // asking for the other branch (or all) still gives their own
        $this->assertSame($this->branch, PartyBalancesBySalesman::branch($this->otherBranch));
        $this->assertSame($this->branch, PartyBalancesBySalesman::branch(null));

        $response = $this->get('/partybalancesbysalesman?branch='.$this->otherBranch)->assertOk();
        $report = $response->viewData('report');
        $this->assertNotSame([], $this->split($report, $this->party));
        $this->assertSame([], $this->split($report, $this->otherParty));

        $this->assertTrue(PartyBalancesBySalesmanPage::canAccess());
        Livewire::test(PartyBalancesBySalesmanPage::class, ['filters' => ['branch' => $this->otherBranch]])
            ->assertSee('Salesman Split Party')
            ->assertDontSee('Other Branch Party');
    }

    public function test_without_the_party_balances_permission_the_pages_are_closed(): void
    {
        $role = Role::create(['name' => 'No balances role', 'allowedurls' => 'viewinvoices.php']);
        $this->actingAs($this->user('bs.noaccess', $role->id, $this->branch));

        $this->assertFalse(PartyBalancesBySalesmanPage::canAccess());
        $this->assertNotSame(200, $this->get('/partybalancesbysalesman')->getStatusCode());
    }

    public function test_both_pages_render_the_split(): void
    {
        Livewire::test(PartyBalancesBySalesmanPage::class)
            ->assertSee('Salesman Split Party')
            ->assertSee('bs.alice')
            ->assertSee('Unknown / system')
            ->assertSee('GRAND TOTAL');

        $html = (string) $this->get('/partybalancesbysalesman')->assertOk()->getContent();
        $table = substr($html, strpos($html, 'id="table"'));
        $table = substr($table, 0, strpos($table, '</table>'));
        $this->assertStringContainsString('Salesman Split Party', $table);
        $this->assertStringContainsString('TOTAL bs.carol', $table);
        $this->assertStringContainsString('partystatement?id='.$this->party, $table);
    }
}
