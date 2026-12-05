<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\PartyBalances;
use App\Models\User;
use App\Support\BalanceCache;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The party search of Party Balances, both UIs.
 *
 * Filament: a Search input in the filter bar (a debounced TextInput, also read from the classic
 * ?search=) narrows the table rows case-insensitively on the party's name, contact number, branch
 * and type — the GRAND TOTAL row always stays last with the full-list total and the summary strip
 * keeps the full-list figures (the filter is applied where the table reads its rows, never in
 * records()). Classic: the DataTables search box the page always had (the f of its dom), with a
 * searchPlaceholder so users find it.
 *
 * A branch whose two parties owe 500 and 300 (both debit): net 800 to receive.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/PartyBalancesSearchTest.php
 */
class PartyBalancesSearchTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();

        $this->branch = $this->row('tbl_branch', ['name' => 'PBS Branch']);
        $this->row('tbl_party', ['party_name' => 'PBS Alpha Party', 'contact_number' => 'PBS-100', 'type' => 2, 'currency' => 1, 'branch' => $this->branch,
            'currency_opening_balance' => 500, 'currency_opening_creditdebit' => 1]);
        $this->row('tbl_party', ['party_name' => 'PBS Beta Party', 'contact_number' => 'PBS-200', 'type' => 2, 'currency' => 1, 'branch' => $this->branch,
            'currency_opening_balance' => 300, 'currency_opening_creditdebit' => 1]);

        $this->admin = User::where('role', 1)->firstOrFail();
        $this->admin->branch = $this->branch;
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();

        parent::tearDown();
    }

    public function test_filament_search_filters_rows_but_keeps_total_and_summary(): void
    {
        $total = number_format(800, (int) cfg('amount_accuracy'));

        Livewire::test(PartyBalances::class)
            ->assertSee('PBS Alpha Party')
            ->assertSee('PBS Beta Party')
            ->set('filters.search', 'alpha')
            ->assertSee('PBS Alpha Party')
            ->assertDontSee('PBS Beta Party')
            // the GRAND TOTAL keeps the full-list total, and the summary strip is unfiltered
            ->assertSee('Grand total')
            ->assertSee($total)
            ->assertSee('2 parties listed');
    }

    public function test_filament_search_matches_contact_number_and_branch(): void
    {
        // the contact number
        Livewire::test(PartyBalances::class)
            ->set('filters.search', 'PBS-200')
            ->assertSee('PBS Beta Party')
            ->assertDontSee('PBS Alpha Party');

        // the branch name matches every party of the branch (case-insensitive)
        Livewire::test(PartyBalances::class)
            ->set('filters.search', 'pbs branch')
            ->assertSee('PBS Alpha Party')
            ->assertSee('PBS Beta Party');
    }

    public function test_filament_search_input_renders_and_accepts_the_classic_query_param(): void
    {
        Livewire::test(PartyBalances::class)
            ->assertSee('Search')
            ->assertSee('Name, number or branch');

        Livewire::withQueryParams(['search' => 'alpha'])
            ->test(PartyBalances::class)
            ->assertSee('PBS Alpha Party')
            ->assertDontSee('PBS Beta Party');
    }

    public function test_classic_page_wires_the_datatables_search_placeholder(): void
    {
        $response = $this->get('/partybalances')->assertOk();
        // the f of the dom is the filter (search) box; searchPlaceholder labels it (DataTables 1.10+)
        $response->assertSee('dom: "Bfr<\'ej-pb-scroll\'t>ip"', false);
        $response->assertSee('searchPlaceholder: \'Name, number or branch\'', false);
        $response->assertSee('zeroRecords: \'No party matches your search.\'', false);
    }
}
