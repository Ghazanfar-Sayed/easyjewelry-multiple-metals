<?php

namespace Tests\Feature;

use App\Filament\Resources\Bills\Pages\CreateBill;
use App\Filament\Resources\Bills\Pages\CreateBillWholesale;
use App\Filament\Resources\Bills\Pages\EditBill;
use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Resources\Invoices\Pages\CreateInvoiceWholesale;
use App\Filament\Resources\Invoices\Pages\EditInvoice;
use App\Filament\Resources\Parties\Pages\CreateParty;
use App\Models\PartyType;
use App\Models\Role;
use App\Models\User;
use App\Support\BalanceCache;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The "+" of the party select on the Filament sales and purchase forms (AddPartyOption): the new
 * party lands in the document's branch and is selected, with its currency and rate.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/AddPartyFromDocumentTest.php
 */
class AddPartyFromDocumentTest extends TestCase
{
    use InsertsLegacyRows;

    /** as stored: the form saves the number with its dialling code (App\Support\PhoneNumber) */
    private const PHONE = '+971501112233';

    private int $branch;

    private int $otherBranch;

    private int $usd;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::where('role', Role::ADMIN)->firstOrFail());

        $this->branch = $this->row('tbl_branch', ['name' => 'AP Branch']);
        $this->otherBranch = $this->row('tbl_branch', ['name' => 'AP Other Branch']);
        $this->usd = $this->row('tbl_currency', ['currency_abbreviation' => 'APU', 'exchange_rate' => 3.5]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();

        parent::tearDown();
    }

    // ------------------------------------------------------------------ fixtures

    private function action(): TestAction
    {
        return TestAction::make('createOption')->schemaComponent('party');
    }

    private function details(array $overrides = []): array
    {
        return $overrides + [
            'party_name' => 'AP New Party',
            'type' => PartyType::RETAIL,
            'contact_number' => self::PHONE,
            'currency' => $this->usd,
        ];
    }

    private function page(string $page): Testable
    {
        return in_array($page, [CreateBill::class, CreateBillWholesale::class], true)
            ? Livewire::test($page, ['branch' => $this->branch])
            : Livewire::withQueryParams(['branch' => $this->branch])->test($page);
    }

    private function newParty(): object
    {
        return DB::table('tbl_party')->where('contact_number', self::PHONE)->where('currency', $this->usd)->first();
    }

    public static function createPages(): array
    {
        return [
            'sales' => [CreateInvoice::class],
            'sales wholesale' => [CreateInvoiceWholesale::class],
            'purchase' => [CreateBill::class],
            'purchase wholesale' => [CreateBillWholesale::class],
        ];
    }

    // ------------------------------------------------------------------ tests

    #[DataProvider('createPages')]
    public function test_a_new_party_is_added_to_the_branch_and_selected(string $page): void
    {
        $component = $this->page($page)
            ->callAction($this->action(), data: $this->details())
            ->assertHasNoFormErrors();

        $party = $this->newParty();

        $this->assertSame('AP New Party', $party->party_name);
        $this->assertSame($this->branch, (int) $party->branch);
        $this->assertSame(1, DB::table('tbl_party')->where('contact_number', self::PHONE)->count(), 'one row, in the branch of the document');

        // the party's currency and rate came with it, as when it is picked from the list
        $this->assertSame((int) $party->id, (int) $component->get('data.party'));
        $this->assertSame($this->usd, (int) $component->get('data.currency'));
        $this->assertEqualsWithDelta(3.5, (float) $component->get('data.exchangerate'), 1e-9);
    }

    public function test_the_edit_pages_add_a_party_too(): void
    {
        $original = $this->row('tbl_party', ['party_name' => 'AP Original', 'branch' => $this->branch, 'currency' => 1, 'contact_number' => '0509998877', 'type' => PartyType::RETAIL]);

        $invoice = $this->row('tbl_invoice', ['party' => $original, 'branch' => $this->branch, 'date' => date('Y-m-d'), 'invoicetype' => 2, 'currency' => 1, 'exchangerate' => 1]);
        $component = Livewire::test(EditInvoice::class, ['record' => $invoice])
            ->callAction($this->action(), data: $this->details());
        $this->assertSame((int) $this->newParty()->id, (int) $component->get('data.party'));

        $bill = $this->row('tbl_bill', ['party' => $original, 'branch' => $this->branch, 'date' => date('Y-m-d'), 'billtype' => 2, 'currency' => 1, 'exchangerate' => 1]);
        $component = Livewire::test(EditBill::class, ['record' => $bill])
            ->callAction($this->action(), data: $this->details(['contact_number' => '0504445566']));
        $this->assertSame($this->branch, (int) DB::table('tbl_party')->where('id', $component->get('data.party'))->value('branch'));
    }

    public function test_a_party_already_in_the_branch_is_a_duplicate(): void
    {
        $this->row('tbl_party', ['party_name' => 'AP Existing', 'branch' => $this->branch, 'currency' => $this->usd, 'contact_number' => self::PHONE, 'type' => PartyType::RETAIL]);

        $component = $this->page(CreateInvoice::class)
            ->callAction($this->action(), data: $this->details())
            ->assertHasActionErrors(['contact_number']);

        $this->assertSame(1, DB::table('tbl_party')->where('contact_number', self::PHONE)->count());
        $this->assertBlank($component->get('data.party'));
    }

    public function test_the_same_number_in_another_branch_is_not_a_duplicate(): void
    {
        $this->row('tbl_party', ['party_name' => 'AP Elsewhere', 'branch' => $this->otherBranch, 'currency' => $this->usd, 'contact_number' => self::PHONE, 'type' => PartyType::RETAIL]);

        $component = $this->page(CreateBill::class)
            ->callAction($this->action(), data: $this->details())
            ->assertHasNoFormErrors();

        $party = DB::table('tbl_party')->where('id', $component->get('data.party'))->first();
        $this->assertSame($this->branch, (int) $party->branch);
    }

    public function test_it_waits_for_a_branch(): void
    {
        Livewire::test(CreateInvoice::class)->assertActionDisabled($this->action());
        Livewire::test(CreateBill::class)->assertActionDisabled($this->action());
    }

    public function test_it_needs_the_party_create_permission(): void
    {
        $this->actingAs($this->userAllowed(['invoice.create', 'bill.create']));

        $this->page(CreateInvoice::class)->assertActionHidden($this->action());
        $this->page(CreateBill::class)->assertActionHidden($this->action());
    }

    public function test_a_role_with_the_permission_can_add_one(): void
    {
        $this->actingAs($this->userAllowed(['invoice.create', 'bill.create', 'party.create']));

        $this->page(CreateInvoice::class)
            ->assertActionVisible($this->action())
            ->callAction($this->action(), data: $this->details());

        $this->assertSame($this->branch, (int) $this->newParty()->branch);
    }

    public function test_a_branch_user_adds_it_to_their_own_branch(): void
    {
        $this->actingAs($this->userAllowed(['invoice.create', 'party.create'], $this->branch));

        Livewire::test(CreateInvoice::class)->callAction($this->action(), data: $this->details());

        $this->assertSame($this->branch, (int) $this->newParty()->branch);
    }

    public function test_the_parties_page_still_chooses_its_branches(): void
    {
        Livewire::test(CreateParty::class)
            ->fillForm($this->details(['branches' => [(string) $this->branch, (string) $this->otherBranch]]))
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertEqualsCanonicalizing(
            [$this->branch, $this->otherBranch],
            DB::table('tbl_party')->where('contact_number', self::PHONE)->pluck('branch')->map(fn ($branch) => (int) $branch)->all(),
        );
    }

    /** A role with these permissions that may open the two create pages, and a user wearing it. */
    private function userAllowed(array $permissions, int $branch = 0): User
    {
        $role = Role::create(['name' => 'AP test role', 'allowedurls' => 'viewinvoices,createinvoice,viewbills,enterbill']);
        foreach ($permissions as $permission) {
            DB::table('tbl_role_permission')->insert(['role_id' => $role->id, 'permission' => $permission]);
        }

        return User::create([
            'username' => 'ap.test',
            'useremail' => 'ap.test@example.com',
            'password' => Hash::make('secret'),
            'role' => $role->id,
            'branch' => $branch,
            'deleted' => 0,
            'last_activity' => now(),
            'ipv4' => '',
            'info' => '',
            'notes' => '',
            'color' => '',
            'dppicid' => 0,
        ]);
    }

    private function assertBlank(mixed $value): void
    {
        $this->assertTrue(blank($value), 'nothing selected');
    }
}
