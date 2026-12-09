<?php

namespace Tests\Feature;

use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Resources\Invoices\Pages\CreateInvoiceWholesale;
use App\Filament\Resources\Invoices\Pages\EditInvoice;
use App\Filament\Resources\Invoices\Widgets\PartyBalance;
use App\Models\PartyType;
use App\Models\User;
use App\Services\PartyBalanceService;
use App\Support\BalanceCache;
use App\Support\Metal;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The Filament invoice pages show the customer's per-metal and currency balance in a widget, not
 * as a label under the Customer select, and the widget follows the select.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/InvoicePartyBalanceWidgetTest.php
 */
class InvoicePartyBalanceWidgetTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private int $customer;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        PartyType::flush();

        // Housekeeping deletes branches beyond the licence limit after every request
        config(['legacy.branch_limit' => 100]);

        $this->branch = $this->row('tbl_branch', ['name' => 'Widget Test Branch']);
        $this->customer = $this->row('tbl_party', [
            'party_name' => 'Widget Customer', 'type' => PartyType::RETAIL, 'branch' => $this->branch, 'currency' => 1, 'contact_number' => '0501238888',
            'currency_opening_balance' => 750, 'currency_opening_creditdebit' => 1,
        ]);

        $this->actingAs(User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();

        parent::tearDown();
    }

    public function test_the_widget_shows_each_metal_and_the_currency_balance_of_the_customer(): void
    {
        // An Unfix sale: the customer owes the grams of the sold metal.
        $this->row('tbl_invoice', [
            'party' => $this->customer, 'branch' => $this->branch, 'currency' => 1,
            'date' => '2026-03-01', 'invoicetype' => 1, 'totalpweight' => 30, 'totalgweight' => 33,
        ]);
        BalanceCache::flush();

        $balance = fetchpartbal($this->customer);
        $metals = PartyBalanceService::metalBalances([$this->customer])[$this->customer] ?? [];

        $widget = Livewire::test(PartyBalance::class, ['party' => $this->customer])
            ->assertSee('Balance of Widget Customer')
            ->assertSee('Currency balance')
            ->assertSee(number_format($balance[2], (int) cfg('amount_accuracy')).' '.$balance[4]);

        // Every metal gets its own card, even one the customer never moved (0 g).
        foreach (Metal::all() as $metalId => $metal) {
            $widget->assertSee($metal->name.' balance')
                ->assertSee(number_format((float) ($metals[$metalId] ?? 0), (int) cfg('weight_accuracy')).' g');
        }

        // One stat per metal, never a lumped figure adding grams of different metals together.
        $widget->assertDontSee('>Metal balance<');
    }

    public function test_the_widget_waits_for_a_customer(): void
    {
        Livewire::test(PartyBalance::class)
            ->assertSee('Customer balance')
            ->assertSee('Appears after choosing a customer.');
    }

    public function test_every_invoice_page_has_the_widget_and_no_label_under_the_select(): void
    {
        foreach ([CreateInvoice::class, CreateInvoiceWholesale::class] as $page) {
            Livewire::withQueryParams(['branch' => $this->branch])->test($page)
                ->assertSeeLivewire(PartyBalance::class)
                ->assertDontSee('Balances appear after choosing a customer.')
                ->set('data.party', $this->customer)
                ->assertDontSee('Metal balance');
        }
    }

    public function test_the_page_hands_the_widget_the_customer_of_the_form(): void
    {
        $page = Livewire::withQueryParams(['branch' => $this->branch])->test(CreateInvoiceWholesale::class);

        $this->assertNull($page->instance()->getWidgetData()['party']);

        $page->set('data.party', $this->customer);
        $this->assertSame($this->customer, $page->instance()->getWidgetData()['party']);

        $page->set('data.party', null);
        $this->assertNull($page->instance()->getWidgetData()['party']);
    }

    public function test_a_preset_customer_is_there_from_the_start(): void
    {
        $page = Livewire::withQueryParams(['branch' => $this->branch, 'party' => $this->customer])->test(CreateInvoice::class);

        $this->assertSame($this->customer, $page->instance()->getWidgetData()['party']);
    }

    public function test_the_edit_page_starts_with_the_invoices_customer(): void
    {
        $id = $this->row('tbl_invoice', ['party' => $this->customer, 'branch' => $this->branch, 'currency' => 1, 'date' => '2026-03-01']);

        $page = Livewire::test(EditInvoice::class, ['record' => $id])->assertSeeLivewire(PartyBalance::class);

        $this->assertSame($this->customer, $page->instance()->getWidgetData()['party']);
    }
}
