<?php

namespace Tests\Feature;

use App\Filament\Resources\Bills\Pages\CreateBill;
use App\Filament\Resources\Bills\Pages\CreateBillWholesale;
use App\Filament\Resources\Invoices\Widgets\PartyBalance;
use App\Filament\Resources\PurchaseReturns\Pages\CreatePurchaseReturn;
use App\Filament\Resources\SalesReturns\Pages\CreateSalesReturn;
use App\Filament\Resources\TransactionCurrencies\Pages\ListTransactionCurrencies;
use App\Filament\Resources\TransactionMetals\Pages\ListTransactionMetals;
use App\Filament\Support\TransactionMath;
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
 * The party's balance of EACH metal (one card / entry per metal, never a lumped total of different
 * metals), like the invoice's Party Balance widget, on Bills, Credit Notes (sales returns), Debit
 * Notes (purchase returns), Currency Transactions and Metal Transactions in the panel.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/PartyBalancePerMetalTest.php
 */
class PartyBalancePerMetalTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private int $party;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        PartyType::flush();
        config(['legacy.branch_limit' => 100]);

        // a branch of one metal, so the create pages go straight to the form (no metal cards)
        $this->branch = $this->row('tbl_branch', ['name' => 'PBM Branch']);
        DB::table('tbl_branch_metal_type')->insert(['branch_id' => $this->branch, 'metal_type_id' => Metal::GOLD]);
        Metal::flush();

        $this->party = $this->row('tbl_party', [
            'party_name' => 'PBM Party', 'type' => PartyType::RETAIL, 'branch' => $this->branch, 'currency' => 1, 'contact_number' => '0501237777',
        ]);
        // an Unfix sale: the party owes 30 g of Gold
        $this->row('tbl_invoice', [
            'party' => $this->party, 'branch' => $this->branch, 'currency' => 1,
            'date' => '2026-03-01', 'invoicetype' => 1, 'totalpweight' => 30, 'totalgweight' => 33,
        ]);
        BalanceCache::flush();

        $this->actingAs(User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        Metal::flush();

        parent::tearDown();
    }

    /** Bills, credit notes and debit notes show the invoice's widget, which follows the party select, and no lumped label. */
    public function test_bill_and_note_pages_show_the_per_metal_widget(): void
    {
        $pages = [
            CreateBill::class => 'supplier',
            CreateBillWholesale::class => 'supplier',
            CreateSalesReturn::class => 'customer',
            CreatePurchaseReturn::class => 'supplier',
        ];

        foreach ($pages as $page => $role) {
            $component = Livewire::withQueryParams(['branch' => $this->branch])->test($page)
                ->assertSeeLivewire(PartyBalance::class)
                ->assertDontSee('Party Metal Balance');

            $this->assertSame(['party' => null, 'role' => $role], $component->instance()->getWidgetData(), $page);

            $component->set('data.party', $this->party);
            $this->assertSame($this->party, $component->instance()->getWidgetData()['party'], $page);
        }
    }

    public function test_the_widget_names_the_supplier_while_none_is_chosen(): void
    {
        Livewire::test(PartyBalance::class, ['role' => 'supplier'])
            ->assertSee('Supplier balance')
            ->assertSee('Appears after choosing a supplier.');
    }

    /** The transaction forms' balance section: every metal (0 g included) and the currency, no lumped metal. */
    public function test_transaction_balance_has_every_metal(): void
    {
        $grams = TransactionMath::partyMetalBalances($this->party);

        $this->assertSame(array_keys(Metal::all()), array_keys($grams));
        $expected = PartyBalanceService::metalBalances([$this->party])[$this->party] ?? [];
        $this->assertEqualsWithDelta((float) ($expected[Metal::GOLD] ?? 0), $grams[Metal::GOLD], 0.0001);
        $this->assertNotEquals(0.0, $grams[Metal::GOLD], 'the unfix sale moved the Gold balance');
        $this->assertSame(array_fill_keys(array_keys(Metal::all()), 0.0), TransactionMath::partyMetalBalances(null));

        foreach ([ListTransactionCurrencies::class, ListTransactionMetals::class] as $list) {
            $modal = Livewire::test($list)->mountAction('create', ['branch' => $this->branch])
                ->set('mountedActions.0.data.party', $this->party);

            foreach (Metal::all() as $metal) {
                $modal->assertMountedActionModalSee($metal->name.' Balance');
            }
            $modal->assertMountedActionModalSee(TransactionMath::formatWeight($grams[Metal::GOLD]))
                ->assertMountedActionModalSee('Currency Balance')
                ->assertMountedActionModalDontSee('Metal Balance<');
        }
    }
}
