<?php

namespace Tests\Feature;

use App\Filament\Resources\Bills\Pages\CreateBill;
use App\Filament\Resources\Bills\Pages\CreateBillWholesale;
use App\Filament\Resources\ExchangeMetals\Pages\CreateExchangeMetal;
use App\Filament\Resources\Expenses\Pages\CreateExpense;
use App\Filament\Resources\FixMetals\Pages\ListFixMetals;
use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Resources\Invoices\Pages\CreateInvoiceWholesale;
use App\Filament\Resources\Journals\Pages\CreateJournal;
use App\Filament\Resources\MetalRevaluations\Pages\CreateMetalRevaluation;
use App\Filament\Resources\MetalRevaluations\Pages\CreateNonBarcodeRevaluation;
use App\Filament\Resources\MetalStocktakings\Pages\CreateMetalStocktaking;
use App\Filament\Resources\Openings\Pages\CreateOpening;
use App\Filament\Resources\Orders\Pages\CreateOrder;
use App\Filament\Resources\PurchaseReturns\Pages\CreatePurchaseReturn;
use App\Filament\Resources\SalesReturns\Pages\CreateSalesReturn;
use App\Filament\Resources\Schemes\Pages\CreateScheme;
use App\Filament\Resources\TransactionCurrencies\Pages\ListTransactionCurrencies;
use App\Filament\Resources\TransactionMetals\Pages\ListTransactionMetals;
use App\Filament\Support\BranchChooser;
use App\Models\User;
use App\Support\DocumentMetal;
use App\Support\MetalTransactionKind;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * "Choose Branch" comes before anything else when a user who works on every branch enters a transaction
 * in the panel, like the classic pages' #choosebranchmodal: a card reloads a create page with ?branch=
 * and takes a create modal on to its form; a branch user never sees it.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/ChooseBranchFirstTest.php
 */
class ChooseBranchFirstTest extends TestCase
{
    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->branch = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        $this->actingAs(User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    /** Page => the form field that holds the branch. */
    public static function createPages(): array
    {
        return [
            'invoice' => [CreateInvoice::class, 'branch'],
            'invoice wholesale' => [CreateInvoiceWholesale::class, 'branch'],
            'bill' => [CreateBill::class, 'branch'],
            'bill wholesale' => [CreateBillWholesale::class, 'branch'],
            'expense' => [CreateExpense::class, 'branch'],
            'journal' => [CreateJournal::class, 'branch'],
            'order' => [CreateOrder::class, 'branch'],
            'scheme' => [CreateScheme::class, 'createschemecbranch'],
            'sales return' => [CreateSalesReturn::class, 'branch'],
            'purchase return' => [CreatePurchaseReturn::class, 'branch'],
            'exchange' => [CreateExchangeMetal::class, 'branch'],
            'opening' => [CreateOpening::class, 'branch'],
            'stocktaking' => [CreateMetalStocktaking::class, 'branch'],
            'revaluation' => [CreateMetalRevaluation::class, 'branch'],
            'non-barcode revaluation' => [CreateNonBarcodeRevaluation::class, 'branch'],
        ];
    }

    #[DataProvider('createPages')]
    public function test_a_create_page_opens_on_the_branch_cards(string $page): void
    {
        Livewire::test($page)
            ->assertSet('defaultAction', BranchChooser::ACTION)
            ->mountAction(BranchChooser::ACTION)
            ->assertMountedActionModalSee((string) fetchbranchname($this->branch));
    }

    #[DataProvider('createPages')]
    public function test_a_create_page_with_a_branch_goes_straight_to_the_form(string $page, string $field): void
    {
        // a bill page also asks for its metal (one metal per bill, BillMetalFilamentTest); ?metal= means nothing elsewhere
        $component = Livewire::withQueryParams(['branch' => $this->branch, 'metal' => array_key_first(DocumentMetal::choices($this->branch))])->test($page);

        $component->assertSet('defaultAction', null);
        $this->assertSame($this->branch, (int) $component->get('data.'.$field));
    }

    public function test_a_card_reloads_the_page_with_the_branch_and_keeps_the_rest_of_the_query(): void
    {
        // (the invoice and bill pages go on to the metal cards, InvoiceMetalFilamentTest / BillMetalFilamentTest)
        $component = Livewire::withQueryParams(['party' => 7, 'branch' => 'nope', 'action' => BranchChooser::ACTION])
            ->test(CreateExpense::class)
            ->call('chooseBranch', $this->branch);

        $this->assertStringEndsWith('?party=7&branch='.$this->branch, $component->effects['redirect']);
    }

    public function test_a_card_cannot_name_a_branch_that_does_not_exist(): void
    {
        Livewire::test(CreateInvoice::class)->call('chooseBranch', 999999)->assertForbidden();
    }

    public function test_a_branch_user_never_sees_the_cards(): void
    {
        $this->assertTrue(BranchChooser::needed(null));
        $this->assertTrue(BranchChooser::needed(999999));
        $this->assertFalse(BranchChooser::needed($this->branch));

        Auth::user()->branch = $this->branch;

        $this->assertFalse(BranchChooser::needed(null));
        // (a branch user of several metals still picks the invoice's / bill's metal, InvoiceMetalFilamentTest)
        Livewire::test(CreateExpense::class)->assertSet('defaultAction', null);
        Livewire::test(ListTransactionCurrencies::class)->mountAction('create')->assertActionMounted('create')
            ->assertSchemaStateSet(['branch' => $this->branch]);
    }

    public function test_a_metal_transaction_modal_comes_after_the_cards(): void
    {
        foreach (['create' => MetalTransactionKind::NORMAL, 'createP2p' => MetalTransactionKind::P2P] as $action => $kind) {
            Livewire::test(ListTransactionMetals::class)
                ->mountAction($action)
                ->assertActionMounted(BranchChooser::ACTION)
                ->assertMountedActionModalSee((string) fetchbranchname($this->branch))
                ->call('chooseBranch', $this->branch)
                ->assertActionMounted($action)
                ->assertSchemaStateSet(['branch' => $this->branch, 'kind' => $kind]);
        }
    }

    public function test_a_currency_transaction_modal_comes_after_the_cards(): void
    {
        Livewire::test(ListTransactionCurrencies::class)
            ->mountAction('create')
            ->assertActionMounted(BranchChooser::ACTION)
            ->call('chooseBranch', $this->branch)
            ->assertActionMounted('create')
            ->assertSchemaStateSet(['branch' => $this->branch]);
    }

    public function test_the_fix_metal_modal_comes_after_the_cards(): void
    {
        Livewire::test(ListFixMetals::class)
            ->mountAction('create')
            ->assertActionMounted(BranchChooser::ACTION)
            ->assertMountedActionModalSee((string) fetchbranchname($this->branch))
            ->call('chooseBranch', $this->branch)
            ->assertActionMounted('create')
            ->assertSchemaStateSet(['branch' => $this->branch]);
    }
}
