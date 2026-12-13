<?php

namespace Tests\Feature;

use App\Filament\Resources\FixMetals\Pages\ListFixMetals;
use App\Filament\Resources\FixMetals\Pages\ViewFixMetal;
use App\Filament\Resources\Parties\Support\AddPartyOption;
use App\Filament\Resources\TransactionCurrencies\Pages\ListTransactionCurrencies;
use App\Filament\Resources\TransactionMetals\Pages\ListTransactionMetals;
use App\Models\PartyType;
use App\Models\Role;
use App\Models\User;
use App\Support\BalanceCache;
use App\Support\LegacyAccess;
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
 * Add Party right from the party selects of the fixing, currency transaction and metal transaction
 * forms: the "+" of the Filament selects (AddPartyOption, with its hint) and the "Add Party" button
 * + hint of the Classic pages, both for roles with party.create only.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/AddPartyOnTransactionsTest.php
 */
class AddPartyOnTransactionsTest extends TestCase
{
    use InsertsLegacyRows;

    private const PHONE = '+971501112244';

    private const CLASSIC_HINT = 'Not in the list? Click "Add Party" to add a new party right here.';

    private const CLASSIC_BUTTON = 'btn-xs float-right" data-toggle="modal" data-target="#addpartymodal"';

    private int $branch;

    private int $usd;

    private int $from;

    private int $to;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        config(['cache.default' => 'array']);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::where('role', Role::ADMIN)->firstOrFail());

        $this->branch = $this->row('tbl_branch', ['name' => 'APT Branch']);
        $this->usd = $this->row('tbl_currency', ['currency_abbreviation' => 'APT', 'exchange_rate' => 3.5]);
        $this->from = $this->row('tbl_party', ['party_name' => 'APT From', 'branch' => $this->branch, 'currency' => 1, 'contact_number' => '0501230001', 'type' => PartyType::RETAIL]);
        $this->to = $this->row('tbl_party', ['party_name' => 'APT To', 'branch' => $this->branch, 'currency' => 1, 'contact_number' => '0501230002', 'type' => PartyType::RETAIL]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        LegacyAccess::flush();

        parent::tearDown();
    }

    // ------------------------------------------------------------------ fixtures

    private function details(array $overrides = []): array
    {
        return $overrides + [
            'party_name' => 'APT New Party',
            'type' => PartyType::RETAIL,
            'contact_number' => self::PHONE,
            'currency' => $this->usd,
        ];
    }

    private function newParty(): ?object
    {
        return DB::table('tbl_party')->where('contact_number', self::PHONE)->where('currency', $this->usd)->first();
    }

    /** The "+" of a select inside the Fix Metal / Enter Currency / Metal Transaction modal (mounted by open()). */
    private function plus(string $field = 'party'): TestAction
    {
        return TestAction::make('createOption')->schemaComponent($field, 'mountedActionSchema0');
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}> name => [the Livewire component, its action, the select]
     */
    public static function forms(): array
    {
        return [
            'fixing' => [ListFixMetals::class, 'create', 'party'],
            'currency transaction' => [ListTransactionCurrencies::class, 'create', 'party'],
            'currency P2P from' => [ListTransactionCurrencies::class, 'createP2p', 'party'],
            'currency P2P to' => [ListTransactionCurrencies::class, 'createP2p', 'to_party'],
            'metal transaction' => [ListTransactionMetals::class, 'create', 'party'],
            'metal P2P from' => [ListTransactionMetals::class, 'createP2p', 'party'],
            'metal P2P to' => [ListTransactionMetals::class, 'createP2p', 'to_party'],
        ];
    }

    private function open(string $component, string $form): Testable
    {
        // the Fix Metal / Enter Transaction modal, mounted: its form is mountedActionSchema0 with the kind filled in,
        // so the P2P-only To Party select is in it; the "+" of a select is asserted / called on top of it
        return Livewire::test($component)->mountAction($form, ['branch' => $this->branch]);
    }

    /** A role that may open the three forms (Classic + Filament), with or without party.create. */
    private function userAllowed(bool $partyCreate): User
    {
        $role = Role::create(['name' => 'APT test role', 'allowedurls' => 'viewfixings.php,viewfixing.php,fixmetal.php,editfixing.php,viewtransactionsc.php,viewtransactionc.php,entertransactionc.php,edittransactionc.php,viewtransactionsm.php,viewtransactionm.php,entertransactionm.php,edittransactionm.php']);
        $permissions = ['fix_metal.view', 'fix_metal.create', 'fix_metal.edit', 'transaction_currency.view', 'transaction_currency.create', 'transaction_currency.edit', 'transaction_metal.view', 'transaction_metal.create', 'transaction_metal.edit'];
        if ($partyCreate) {
            $permissions[] = 'party.create';
        }
        foreach ($permissions as $permission) {
            DB::table('tbl_role_permission')->insert(['role_id' => $role->id, 'permission' => $permission]);
        }
        LegacyAccess::flush();

        return User::create([
            'username' => 'apt.test',
            'useremail' => 'apt.test@example.com',
            'password' => Hash::make('secret'),
            'role' => $role->id,
            'branch' => 0,
            'deleted' => 0,
            'last_activity' => now(),
            'ipv4' => '',
            'info' => '',
            'notes' => '',
            'color' => '',
            'dppicid' => 0,
        ]);
    }

    // ------------------------------------------------------------------ Filament

    #[DataProvider('forms')]
    public function test_the_admin_sees_the_plus_and_the_hint(string $component, string $form, string $field): void
    {
        $page = $this->open($component, $form)
            ->assertActionVisible($this->plus($field));

        // a modal's fields are not in the page HTML: its hint is asserted on the mounted modal
        $page->assertMountedActionModalSee(AddPartyOption::HINT);
    }

    #[DataProvider('forms')]
    public function test_a_new_party_is_added_to_the_branch_and_selected(string $component, string $form, string $field): void
    {
        $page = $this->open($component, $form)
            ->callAction($this->plus($field), data: $this->details())
            ->assertHasNoActionErrors();

        $party = $this->newParty();
        $this->assertNotNull($party, 'the party was saved');
        $this->assertSame($this->branch, (int) $party->branch);

        $state = 'mountedActions.0.data';
        $this->assertSame((int) $party->id, (int) $page->get("{$state}.{$field}"));

        // the select's own afterStateUpdated() ran: the party's currency came with it
        if ($field === 'party' && $component !== ListTransactionMetals::class) {
            $this->assertSame($this->usd, (int) $page->get("{$state}.currency"));
        }
    }

    public function test_the_edit_fixing_modal_adds_a_party_too(): void
    {
        $fixing = $this->row('tbl_fix_metal', [
            'fixingrefnumber' => 'APT', 'type' => 0, 'metalozrate' => 2000, 'metalgrate' => 200, 'metalexchangerate' => 3.6725,
            'date' => date('Y-m-d'), 'party' => $this->from, 'currency' => 1, 'exchangerate' => 1, 'memo' => 'APT',
            'pweight' => 1, 'amount' => 200, 'branch' => $this->branch, 'creator' => 1,
        ]);

        $page = Livewire::test(ViewFixMetal::class, ['record' => $fixing])
            ->mountAction('edit')
            ->assertMountedActionModalSee(AddPartyOption::HINT)
            ->callAction($this->plus(), data: $this->details())
            ->assertHasNoActionErrors();

        $this->assertSame((int) $this->newParty()->id, (int) $page->get('mountedActions.0.data.party'));
        $this->assertSame($this->usd, (int) $page->get('mountedActions.0.data.currency'));
    }

    #[DataProvider('forms')]
    public function test_a_role_without_party_create_gets_neither(string $component, string $form, string $field): void
    {
        $this->actingAs($this->userAllowed(false));

        $page = $this->open($component, $form)
            ->assertActionHidden($this->plus($field));

        $page->assertMountedActionModalDontSee(AddPartyOption::HINT);
    }

    public function test_a_role_with_party_create_gets_both(): void
    {
        $this->actingAs($this->userAllowed(true));

        $this->open(ListFixMetals::class, 'create')
            ->assertActionVisible($this->plus())
            ->assertMountedActionModalSee(AddPartyOption::HINT);
    }

    // ------------------------------------------------------------------ Classic

    /** @return array<string, int> the Classic create pages, and how many party selects each has */
    private function classicPages(): array
    {
        return [
            '/fixmetal?branch='.$this->branch => 1,
            '/entertransactionc?branch='.$this->branch => 1,
            '/entertransactionm?branch='.$this->branch => 2,
        ];
    }

    public function test_classic_pages_show_the_add_party_button_and_hint(): void
    {
        foreach ($this->classicPages() as $url => $selects) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertSame($selects, substr_count($html, self::CLASSIC_BUTTON), $url);
            $this->assertSame($selects, substr_count($html, self::CLASSIC_HINT), $url);
            // the global Add Party modal it opens is on the page
            $this->assertStringContainsString('id="addpartymodal"', $html, $url);
        }
    }

    public function test_classic_edit_fixing_shows_them_too(): void
    {
        $fixing = $this->row('tbl_fix_metal', [
            'fixingrefnumber' => 'APT', 'type' => 0, 'metalozrate' => 2000, 'metalgrate' => 200, 'metalexchangerate' => 3.6725,
            'date' => date('Y-m-d'), 'party' => $this->from, 'currency' => 1, 'exchangerate' => 1, 'memo' => 'APT',
            'pweight' => 1, 'amount' => 200, 'branch' => $this->branch, 'creator' => 1,
        ]);

        $this->get('/editfixing?id='.$fixing)->assertOk()
            ->assertSee(self::CLASSIC_BUTTON, false)
            ->assertSee(self::CLASSIC_HINT, false);
    }

    public function test_classic_pages_hide_them_without_party_create(): void
    {
        $this->actingAs($this->userAllowed(false));

        foreach (array_keys($this->classicPages()) as $url) {
            $this->get($url)->assertOk()
                ->assertDontSee(self::CLASSIC_BUTTON, false)
                ->assertDontSee(self::CLASSIC_HINT, false);
        }
    }

    public function test_classic_pages_show_them_with_party_create(): void
    {
        $this->actingAs($this->userAllowed(true));

        foreach (array_keys($this->classicPages()) as $url) {
            $this->get($url)->assertOk()
                ->assertSee(self::CLASSIC_BUTTON, false)
                ->assertSee(self::CLASSIC_HINT, false);
        }
    }
}
