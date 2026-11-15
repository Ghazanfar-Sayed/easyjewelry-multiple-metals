<?php

namespace Tests\Feature;

use App\Filament\Pages\FindTransactions;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The Reset button of both "Transaction Search" pages (classic /transactionsearch, Filament
 * Pages\FindTransactions): every filter back to a fresh visit, the results with them — QuickBooks' Find.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/TransactionSearchResetTest.php
 */
class TransactionSearchResetTest extends TestCase
{
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->admin = User::query()->where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    /** A party with one invoice of an odd total, so the filters below find something. */
    protected function partyWithInvoice(): int
    {
        $party = (int) DB::table('tbl_party')->insertGetId([
            'type' => 1, 'party_name' => 'FTR Reset '.uniqid(), 'contact_number' => '05'.random_int(10000000, 99999999), 'currency' => 1, 'branch' => 1,
        ]);
        $id = (int) DB::table('tbl_invoice')->max('id') + 1;
        DB::table('tbl_invoice')->insert([
            'id' => $id, 'invoicetype' => 2, 'invoicerefnumber' => 'FTR-INV', 'date' => date('Y-m-d'), 'party' => $party, 'currency' => 1,
            'total' => 7345.67, 'subtotal' => 7000, 'totalgweight' => 12.345, 'totalpweight' => 11.308, 'branch' => 1, 'creator' => (int) $this->admin->userid,
        ]);

        return $party;
    }

    public function test_the_panel_reset_clears_every_filter_and_the_results(): void
    {
        $party = $this->partyWithInvoice();

        $fresh = Livewire::test(FindTransactions::class);
        $defaults = $fresh->get('filters');
        $freshResult = $fresh->instance()->result();
        $this->assertFalse($freshResult['criteria']['ready']);

        $page = Livewire::test(FindTransactions::class)
            ->assertActionVisible('resetFilters')
            ->set('filters.party', (string) $party)
            ->set('filters.amount', '7,345.67')
            ->set('filters.amount_margin', '1')
            ->set('filters.grams', '12.345')
            ->set('filters.grams_margin', '0.01')
            ->set('filters.kind', 'gross')
            ->set('filters.period', 'custom')
            ->set('filters.fromdate', date('Y-m-01'))
            ->set('filters.todate', date('Y-m-d'))
            ->set('filters.types', ['invoice'])
            ->set('filters.branch', '1');

        $this->assertTrue($page->instance()->result()['criteria']['ready']);
        $page->assertSee('FTR-INV');

        $page->callAction('resetFilters')
            ->assertHasNoErrors()
            ->assertRedirect(FindTransactions::getUrl());

        $this->assertSame($defaults, $page->get('filters'));
        foreach ($page->get('filters') as $name => $value) {
            $this->assertEmpty($value, $name.' is not back to its default');
        }
        $after = $page->instance()->result();
        $this->assertSame($freshResult['criteria'], $after['criteria']);
        $this->assertSame($freshResult['rows'], $after['rows']);

        // a new visit in the same session (the reload after the Reset) still shows the defaults
        $again = Livewire::test(FindTransactions::class);
        $this->assertSame($defaults, $again->get('filters'));
        $this->assertFalse($again->instance()->result()['criteria']['ready']);
        $again->assertDontSee('FTR-INV');
    }

    public function test_the_panel_reset_drops_the_history_party_of_the_url(): void
    {
        $party = $this->partyWithInvoice();

        // opened from a History button (?party=): the Reset leaves for the clean URL
        $page = Livewire::withQueryParams(['party' => $party])->test(FindTransactions::class);
        $this->assertSame((string) $party, $page->get('filters.party'));
        $page->assertSee('FTR-INV');

        $page->callAction('resetFilters')->assertRedirect(FindTransactions::getUrl());
        $this->assertEmpty($page->get('filters.party'));

        $this->get(FindTransactions::getUrl())
            ->assertOk()
            ->assertSee('resetFilters')
            ->assertSee('Choose a party, or enter an amount or grams')
            ->assertDontSee('FTR-INV');
    }

    public function test_the_classic_reset_returns_to_the_clean_page(): void
    {
        $party = $this->partyWithInvoice();

        $html = $this->get('/transactionsearch?party='.$party.'&amount=7%2C345.67&period=custom&fromdate=01%2F01%2F2020&kind=gross&types[]=invoice')
            ->assertOk()
            ->assertSee('FTR-INV')
            ->getContent();

        $this->assertMatchesRegularExpression('#<a class="btn btn-default" id="reset-filters" href="'.preg_quote(url('/transactionsearch'), '#').'"[^>]*>.*Reset</a>#', $html);

        $this->get('/transactionsearch')
            ->assertOk()
            ->assertSee('Choose a party, or enter an amount or grams')
            ->assertDontSee('FTR-INV')
            ->assertDontSee('value="7,345.67"', false)
            ->assertDontSee('value="01/01/2020"', false)
            ->assertDontSee('<option value="custom" selected>', false)
            ->assertDontSee('<option value="gross" selected>', false)
            ->assertSee('<option value="both" selected>', false);
    }
}
