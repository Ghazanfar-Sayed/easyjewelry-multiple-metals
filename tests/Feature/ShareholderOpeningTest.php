<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\BalanceSheet;
use App\Filament\Pages\Reports\PartyStatement;
use App\Filament\Resources\Openings\Pages\CreateOpening;
use App\Filament\Resources\Openings\Pages\EditOpening;
use App\Filament\Resources\Openings\Tables\OpeningsTable;
use App\Filament\Resources\Parties\Pages\EditParty;
use App\Filament\Resources\Parties\Pages\ListParties;
use App\Http\Middleware\Housekeeping;
use App\Models\Branch;
use App\Models\Opening;
use App\Models\Party;
use App\Models\PartyType;
use App\Models\User;
use App\Services\Deletion\LegacyDeleter;
use App\Services\MetalLedgerService;
use App\Services\TrialBalanceService;
use App\Support\BalanceCache;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Shareholders: every branch has a default partner party that can be edited but not deleted, and a
 * metal opening's "From" credits that party with the opening's weight and making in every report
 * that adds up a party (balance, statement, Trial Balance, gold sheet, Balance Sheet).
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/ShareholderOpeningTest.php
 */
class ShareholderOpeningTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private int $shareholder;

    private int $nonBarcodeItem;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        PartyType::flush();

        // Housekeeping deletes branches beyond the licence limit after every request
        config(['legacy.branch_limit' => 100]);

        $this->branch = $this->row('tbl_branch', ['name' => 'Shareholder Test Branch']);
        Party::ensureShareholders();
        $this->shareholder = (int) Party::defaultShareholder($this->branch);

        $this->nonBarcodeItem = $this->row('tbl_item', [
            'item_code' => 'SH-NB-'.$this->branch, 'description' => 'Test metal', 'barcodeable' => 2, 'actual_purity' => 0.5,
        ]);

        $this->admin = User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();

        parent::tearDown();
    }

    /** One non-barcode opening of 100 g gross, 50 g pure, 300 making, written as the forms write it. */
    private function opening(?int $from = null, string $date = '2026-02-01'): int
    {
        $id = $this->row('tbl_opening', [
            'date' => $date, 'totalquantity' => 1, 'totalgweight' => 100, 'totalpweight' => 50,
            'subtotalmaking' => 300, 'totalmaking' => 300, 'branch' => $this->branch, 'from_party' => $from ?? $this->shareholder,
        ]);
        $this->row('tbl_opening_details', [
            'opening_id' => $id, 'item_id' => $this->nonBarcodeItem, 'description' => 'Test metal', 'purity' => 0.5, 'quantity' => 1,
            'gweight' => 100, 'pweight' => 50, 'unitmaking' => 3, 'totalmaking' => 300, 'branch' => $this->branch,
        ]);

        return $id;
    }

    // ------------------------------------------------------------------ default shareholders

    public function test_a_branch_without_a_partner_gets_a_new_default_shareholder(): void
    {
        $party = DB::table('tbl_party')->where('id', $this->shareholder)->first();

        $this->assertSame('Shareholders - Shareholder Test Branch', $party->party_name);
        $this->assertSame(PartyType::PARTNERS, (int) $party->type);
        $this->assertSame($this->branch, (int) $party->branch);
        $this->assertSame(1, (int) $party->is_system);
    }

    public function test_a_branch_with_a_partner_keeps_it_as_its_default_shareholder(): void
    {
        $branch = $this->row('tbl_branch', ['name' => 'Branch With Partner']);
        $partner = $this->row('tbl_party', ['party_name' => 'Existing Partner', 'type' => PartyType::PARTNERS, 'branch' => $branch, 'currency' => 1, 'contact_number' => '0501112222']);
        $before = DB::table('tbl_party')->count();

        Party::ensureShareholders();

        $this->assertSame($partner, Party::defaultShareholder($branch));
        $this->assertSame($before, DB::table('tbl_party')->count());
    }

    public function test_running_it_again_adds_nothing(): void
    {
        $before = DB::table('tbl_party')->count();

        Party::ensureShareholders();

        $this->assertSame($before, DB::table('tbl_party')->count());
    }

    public function test_adding_a_branch_on_the_classic_form_gives_it_a_shareholder(): void
    {
        $this->post('/modals/modaladdbranch', [
            'saveaddbranch' => '1', 'metaltypesaddbranch' => [\App\Support\Metal::GOLD], 'nameaddbranch' => 'Classic New Branch', 'emailaddbranch' => '', 'landlinenumberaddbranch' => '',
            'mobilenumberaddbranch' => '', 'addressaddbranch' => '',
        ])->assertRedirect();

        $id = (int) DB::table('tbl_branch')->where('name', 'Classic New Branch')->value('id');

        $this->assertGreaterThan(0, $id);
        $this->assertNotNull(Party::defaultShareholder($id));
    }

    // ------------------------------------------------------------------ editable, not deletable

    public function test_the_default_shareholder_cannot_be_deleted(): void
    {
        $this->assertTrue(validatedeleteparty($this->shareholder));

        Party::query()->findOrFail($this->shareholder)->delete();

        $this->assertTrue(DB::table('tbl_party')->where('id', $this->shareholder)->exists());
    }

    public function test_the_filament_delete_buttons_are_disabled_for_it(): void
    {
        $party = Party::query()->findOrFail($this->shareholder);
        $ordinary = Party::query()->findOrFail($this->row('tbl_party', ['party_name' => 'Ordinary', 'type' => PartyType::RETAIL, 'branch' => $this->branch, 'currency' => 1, 'contact_number' => '0507770000']));

        Livewire::test(EditParty::class, ['record' => $party->id])->assertActionDisabled('delete');
        Livewire::test(EditParty::class, ['record' => $ordinary->id])->assertActionEnabled('delete');

        Livewire::test(ListParties::class)
            ->assertTableActionDisabled('delete', $party)
            ->assertTableActionEnabled('delete', $ordinary);
    }

    public function test_the_classic_delete_refuses_it_on_the_server(): void
    {
        $this->post('/ajax/ajaxdelete', ['id' => $this->shareholder, 'type' => 5])->assertForbidden();

        $this->assertTrue(DB::table('tbl_party')->where('id', $this->shareholder)->exists());

        $ordinary = $this->row('tbl_party', ['party_name' => 'Ordinary', 'type' => PartyType::RETAIL, 'branch' => $this->branch, 'currency' => 1, 'contact_number' => '0507778888']);

        $this->post('/ajax/ajaxdelete', ['id' => $ordinary, 'type' => 5])->assertSuccessful();

        $this->assertFalse(DB::table('tbl_party')->where('id', $ordinary)->exists());
    }

    public function test_the_filament_form_renames_it_but_keeps_its_type_and_branch(): void
    {
        Livewire::test(EditParty::class, ['record' => $this->shareholder])
            ->assertFormFieldIsDisabled('type')
            ->fillForm(['party_name' => 'Renamed Shareholders', 'contact_number' => '0509998888'])
            ->call('save')
            ->assertHasNoFormErrors();

        $party = DB::table('tbl_party')->where('id', $this->shareholder)->first();

        $this->assertSame('Renamed Shareholders', $party->party_name);
        $this->assertSame(PartyType::PARTNERS, (int) $party->type);
        $this->assertSame($this->branch, (int) $party->branch);
    }

    public function test_the_classic_form_refuses_to_change_its_type(): void
    {
        $post = fn (int $type) => $this->post('/modals/modaleditparty', [
            'saveeditparty' => '1', 'editpartyid' => $this->shareholder, 'partynameeditparty' => 'Changed', 'typeeditparty' => $type,
            'brancheditparty' => $this->branch, 'currencyeditparty' => 1, 'contact_numbereditparty' => '0509997777',
        ])->assertRedirect();

        $post(PartyType::RETAIL);

        $party = DB::table('tbl_party')->where('id', $this->shareholder)->first();
        $this->assertSame(PartyType::PARTNERS, (int) $party->type);
        $this->assertSame('Shareholders - Shareholder Test Branch', $party->party_name);

        $post(PartyType::PARTNERS);

        $this->assertSame('Changed', DB::table('tbl_party')->where('id', $this->shareholder)->value('party_name'));
    }

    // ------------------------------------------------------------------ branches

    public function test_an_untouched_shareholder_does_not_keep_a_branch_in_use(): void
    {
        $this->assertFalse(validatedeletebranch($this->branch));

        Branch::query()->findOrFail($this->branch)->delete();

        $this->assertFalse(DB::table('tbl_party')->where('id', $this->shareholder)->exists());
    }

    public function test_history_and_empty_stock_rows_do_not_keep_a_branch_in_use(): void
    {
        // what a deleted invoice leaves: its audit trail and the item's non-barcode row back at zero
        $this->row('tbl_invoice_audit', ['invoice_id' => 999999, 'action' => 'Deleted', 'user_id' => 1, 'branch' => $this->branch,
            'event_at' => now(), 'summary' => 'Invoice deleted']);
        $item = (int) DB::table('tbl_item')->value('id');
        $stock = $this->row('tbl_item_nonbarcode', ['item_id' => $item, 'rem_qty' => 0, 'rem_gweight' => 0, 'rem_pweight' => 0,
            'unitmaking' => 0, 'branch' => $this->branch]);

        $this->assertFalse(validatedeletebranch($this->branch));
        $this->assertSame([], branchusage($this->branch));

        Branch::query()->findOrFail($this->branch)->delete();

        $this->assertFalse(DB::table('tbl_item_nonbarcode')->where('id', $stock)->exists());
        $this->assertTrue(DB::table('tbl_invoice_audit')->where('branch', $this->branch)->exists(), 'the history stays');
    }

    public function test_stock_and_a_salesman_keep_a_branch_in_use_and_are_named(): void
    {
        $item = (int) DB::table('tbl_item')->value('id');
        $this->row('tbl_item_nonbarcode', ['item_id' => $item, 'rem_qty' => 2, 'rem_gweight' => 5, 'rem_pweight' => 5,
            'unitmaking' => 0, 'branch' => $this->branch]);
        $this->row('tbl_salesman', ['name' => 'Branch test salesman', 'branch' => $this->branch, 'active' => 1]);

        $this->assertTrue(validatedeletebranch($this->branch));
        $this->assertSame(['Item nonbarcode' => 1, 'Salesman' => 1], branchusage($this->branch));
        $this->assertSame('In use, cannot be deleted: Item nonbarcode (1), Salesman (1)', branchusagetext($this->branch));
    }

    public function test_a_shareholder_with_an_opening_balance_keeps_the_branch_in_use(): void
    {
        DB::table('tbl_party')->where('id', $this->shareholder)->update(['currency_opening_balance' => 10]);

        $this->assertTrue(validatedeletebranch($this->branch));
    }

    public function test_a_shareholder_used_by_a_metal_opening_keeps_the_branch_in_use(): void
    {
        $this->opening();

        $this->assertTrue(validatedeletebranch($this->branch));
    }

    /** FTA plan F20: records are never purged automatically — a branch above the licence limit is kept. */
    public function test_a_branch_over_the_licence_limit_is_kept_with_its_shareholder(): void
    {
        config(['legacy.branch_limit' => DB::table('tbl_branch')->count() - 1]);

        (new Housekeeping)->terminate(Request::create('/')->setUserResolver(fn () => $this->admin), new Response);

        $this->assertTrue(DB::table('tbl_branch')->where('id', $this->branch)->exists());
        $this->assertTrue(DB::table('tbl_party')->where('id', $this->shareholder)->exists());
    }

    public function test_an_ordinary_partner_used_in_from_cannot_be_deleted(): void
    {
        $partner = $this->row('tbl_party', ['party_name' => 'Second Partner', 'type' => PartyType::PARTNERS, 'branch' => $this->branch, 'currency' => 1, 'contact_number' => '0503334444']);
        $this->assertFalse(validatedeleteparty($partner));

        $this->opening($partner);

        $this->assertTrue(validatedeleteparty($partner));
    }

    // ------------------------------------------------------------------ what "From" posts

    public function test_a_metal_opening_credits_its_shareholder(): void
    {
        $this->opening();

        $balance = fetchpartbal($this->shareholder);

        $this->assertEqualsWithDelta(-50, $balance[1], 0.0001, 'pure weight');
        $this->assertEqualsWithDelta(-300, $balance[2], 0.0001, 'making');
        $this->assertEqualsWithDelta(-100, $balance[6], 0.0001, 'gross weight');
    }

    public function test_an_opening_dated_after_the_to_date_is_not_counted(): void
    {
        $this->opening(null, '2026-03-10');

        $this->assertEqualsWithDelta(0, fetchpartbal($this->shareholder, '2026-03-09')[1], 0.0001);
        $this->assertEqualsWithDelta(-50, fetchpartbal($this->shareholder, '2026-03-10')[1], 0.0001);
    }

    public function test_an_opening_without_from_moves_no_party(): void
    {
        $this->opening(0);

        $this->assertEqualsWithDelta(0, fetchpartbal($this->shareholder)[1], 0.0001);
        $this->assertEqualsWithDelta(0, fetchpartbal($this->shareholder)[2], 0.0001);
    }

    public function test_deleting_the_opening_takes_the_credit_back(): void
    {
        $id = $this->opening();
        DB::table('tbl_item_nonbarcode')->insert(['item_id' => $this->nonBarcodeItem, 'rem_qty' => 1, 'rem_gweight' => 100, 'rem_pweight' => 50, 'branch' => $this->branch]);

        app(LegacyDeleter::class)->deleteOpening($id, $this->admin->userid);

        $this->assertEqualsWithDelta(0, fetchpartbal($this->shareholder)[1], 0.0001);
        $this->assertEqualsWithDelta(0, fetchpartbal($this->shareholder)[2], 0.0001);
    }

    public function test_the_statement_lists_it_and_ends_on_the_balance(): void
    {
        $id = $this->opening();

        $statement = PartyStatement::build($this->shareholder, null, null);
        $rows = collect($statement['rows'])->where('type', 'Metal Opening')->values();

        $this->assertCount(1, $rows);
        $this->assertSame($id, (int) $rows[0]['doc_id']);
        $this->assertEqualsWithDelta(50, $rows[0]['metal_credit'], 0.0001);
        $this->assertEqualsWithDelta(100, $rows[0]['g_metal_credit'], 0.0001);
        $this->assertEqualsWithDelta(300, $rows[0]['currency_credit'], 0.0001);

        $last = end($statement['rows']);
        $this->assertEqualsWithDelta(fetchpartbal($this->shareholder)[1], $last['metal_balance'], 0.0001);
        $this->assertEqualsWithDelta(fetchpartbal($this->shareholder)[2], $last['currency_balance'], 0.0001);
    }

    public function test_the_classic_statement_lists_it(): void
    {
        $id = $this->opening();

        $this->get('/partystatement?id='.$this->shareholder)
            ->assertOk()
            ->assertSee('Metal Opening')
            ->assertSee((string) $id);
    }

    public function test_the_trial_balance_stays_balanced_and_agrees_with_the_party(): void
    {
        $this->opening();

        $report = (new TrialBalanceService)->build(null, null, $this->branch);

        $this->assertTrue($report['balanced']);

        $party = collect($report['rows'])->first(fn ($r) => ($r['label'] ?? '') === Party::DEFAULT_SHAREHOLDER_NAME);
        $making = collect($report['rows'])->first(fn ($r) => ($r['label'] ?? '') === 'Metal Stock Making (Metal Openings)');

        $this->assertEqualsWithDelta(300, $party['credit'], 0.0001);
        $this->assertEqualsWithDelta(300, $making['debit'], 0.0001);
    }

    public function test_the_gold_sheet_counts_it_in_and_keeps_the_party_balance_equal(): void
    {
        $id = $this->opening();

        $sheet = (new MetalLedgerService)->build(\App\Support\Metal::GOLD, null, null, $this->branch);
        $row = collect($sheet['rows'])->first(fn ($r) => ($r['type'] ?? '') === 'Metal Opening' && (int) ($r['id'] ?? 0) === $id);

        $this->assertNotNull($row);
        $this->assertEqualsWithDelta(50, $row['physical_in'], 0.0001);
        $this->assertEqualsWithDelta(50, $row['party_in'], 0.0001);
        $this->assertEqualsWithDelta(50, $sheet['closing']['physical'], 0.0001);
        // the sheet's rule: its party balance is always minus the parties' balances
        $this->assertEqualsWithDelta(-fetchpartbal($this->shareholder)[1], $sheet['closing']['party'], 0.0001);
    }

    public function test_the_gold_sheet_leaves_an_opening_without_from_on_neither_column(): void
    {
        $this->opening(0);

        $sheet = (new MetalLedgerService)->build(\App\Support\Metal::GOLD, null, null, $this->branch);

        $this->assertEqualsWithDelta(0, $sheet['closing']['physical'], 0.0001);
        $this->assertEqualsWithDelta(0, $sheet['closing']['party'], 0.0001);
    }

    public function test_the_balance_sheet_shows_it_under_partners_and_equities(): void
    {
        $this->opening();

        // the Gold tab: the grams of the metal column (the default "All metals" tab shows their value)
        $page = new BalanceSheet;
        $page->metal = 'gold';
        $rows = $page->build(null, null);
        $row = collect($rows)->first(fn ($r) => str_contains((string) $r['type'], Party::DEFAULT_SHAREHOLDER_NAME) && str_contains((string) $r['type'], 'Shareholder Test Branch'));

        $this->assertNotNull($row);
        // the credit is capital, so it prints positive
        $this->assertStringStartsWith('50', (string) $row['metal']);
        $this->assertStringStartsWith('300', (string) $row['currency']);
    }

    // ------------------------------------------------------------------ the forms

    private function filamentLine(): array
    {
        return [
            'item_id' => $this->nonBarcodeItem, 'description' => 'Test metal', 'purity' => 0.5, 'quantity' => 1,
            'gweight' => 100, 'pweight' => 50, 'unitmaking' => 3, 'totalmaking' => 300, 'barcodeable' => 2, 'pieces' => [],
        ];
    }

    public function test_a_new_filament_opening_requires_from(): void
    {
        Livewire::test(CreateOpening::class)
            ->fillForm(['branch' => $this->branch, 'date' => '2026-02-01', 'from_party' => null, 'lines' => [$this->filamentLine()]])
            ->call('create')
            ->assertHasFormErrors(['from_party']);

        $this->assertFalse(DB::table('tbl_opening')->where('branch', $this->branch)->exists());
    }

    public function test_the_filament_form_saves_from_and_credits_the_shareholder(): void
    {
        Livewire::test(CreateOpening::class)
            ->fillForm(['branch' => $this->branch, 'date' => '2026-02-01', 'from_party' => $this->shareholder, 'lines' => [$this->filamentLine()]])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame($this->shareholder, (int) DB::table('tbl_opening')->where('branch', $this->branch)->value('from_party'));
        $this->assertEqualsWithDelta(-50, fetchpartbal($this->shareholder)[1], 0.0001);
    }

    public function test_from_must_be_a_shareholder_of_the_branch(): void
    {
        $customer = $this->row('tbl_party', ['party_name' => 'A Customer', 'type' => PartyType::RETAIL, 'branch' => $this->branch, 'currency' => 1, 'contact_number' => '0505556666']);

        $this->assertFalse(Party::isShareholderOf($customer, $this->branch));

        $other = $this->row('tbl_branch', ['name' => 'Other Branch']);
        Party::ensureShareholders();

        $this->assertFalse(Party::isShareholderOf(Party::defaultShareholder($other), $this->branch));
        $this->assertTrue(Party::isShareholderOf($this->shareholder, $this->branch));
    }

    public function test_an_older_opening_needs_a_from_when_edited(): void
    {
        // every opening goes into Shareholders, an older one too once it is edited
        $id = $this->opening(0);
        DB::table('tbl_item_nonbarcode')->insert(['item_id' => $this->nonBarcodeItem, 'rem_qty' => 1, 'rem_gweight' => 100, 'rem_pweight' => 50, 'branch' => $this->branch]);

        Livewire::test(EditOpening::class, ['record' => $id])
            ->call('save')
            ->assertHasFormErrors(['from_party' => 'required']);

        $this->assertSame(0, (int) DB::table('tbl_opening')->where('id', $id)->value('from_party'));
    }

    public function test_the_classic_form_refuses_an_opening_without_from(): void
    {
        $this->post('/openmetal?branch='.$this->branch, [
            'saveopenmetal' => '1', 'openmetalbranch' => $this->branch, 'date' => '01/02/2026', 'from_party' => '',
            'item_id' => [$this->nonBarcodeItem], 'productqty' => [1], 'productgweight' => [100], 'productpweight' => [50],
            'productunitmaking' => [3], 'producttotalmaking' => [300], 'productbarcodeable' => [2], 'productdesc' => ['Test metal'], 'productpurity' => [0.5],
        ]);

        $this->assertFalse(DB::table('tbl_opening')->where('branch', $this->branch)->exists());
    }

    public function test_the_classic_form_saves_from(): void
    {
        $this->post('/openmetal?branch='.$this->branch, [
            'saveopenmetal' => '1', 'openmetalbranch' => $this->branch, 'date' => '01/02/2026', 'from_party' => $this->shareholder,
            'totalquantityshow' => 1, 'totalgweightshow' => 100, 'totalpweightshow' => 50,
            'item_id' => [$this->nonBarcodeItem], 'productqty' => [1], 'productgweight' => [100], 'productpweight' => [50],
            'productunitmaking' => [3], 'producttotalmaking' => [300], 'productbarcodeable' => [2], 'productdesc' => ['Test metal'], 'productpurity' => [0.5],
        ]);

        $this->assertSame($this->shareholder, (int) DB::table('tbl_opening')->where('branch', $this->branch)->value('from_party'));
        $this->assertEqualsWithDelta(-50, fetchpartbal($this->shareholder)[1], 0.0001);
    }

    public function test_the_classic_opening_pages_show_from(): void
    {
        $id = $this->opening();

        $this->get('/openmetal?branch='.$this->branch)->assertOk()->assertSee('name="from_party"', false)->assertSee(Party::DEFAULT_SHAREHOLDER_NAME);
        $this->get('/editopening?id='.$id)->assertOk()->assertSee('name="from_party"', false);
        $this->get('/viewopening?id='.$id)->assertOk()->assertSee(Party::DEFAULT_SHAREHOLDER_NAME);
        $this->get('/viewopeningsm')->assertOk()->assertSee('From');
    }

    // ------------------------------------------------------------------ a locked opening

    public function test_a_locked_opening_cannot_be_edited_or_deleted_anywhere(): void
    {
        $id = $this->opening();
        DB::table('tbl_opening')->where('id', $id)->update(['locked' => 1]);

        $this->assertTrue(validateeditanddeletein(4, $id));
        $this->assertTrue(OpeningsTable::locked(Opening::query()->findOrFail($id)));

        $this->post('/ajax/ajaxdelete', ['id' => $id, 'type' => 14])->assertForbidden();
        app(LegacyDeleter::class)->deleteOpening($id, $this->admin->userid);
        $this->assertTrue(DB::table('tbl_opening')->where('id', $id)->exists());

        $this->get('/editopening?id='.$id)->assertRedirect(url('/viewopening?id='.$id));
        $this->post('/editopening?id='.$id, ['saveeditopenning' => '1', 'date' => '01/03/2026', 'from_party' => $this->shareholder])
            ->assertRedirect(url('/viewopening?id='.$id));
        $this->assertSame('2026-02-01', DB::table('tbl_opening')->where('id', $id)->value('date'));

        // it can still be read
        $this->get('/viewopening?id='.$id)->assertOk();
    }

    public function test_an_unlocked_opening_still_edits_and_deletes(): void
    {
        $id = $this->opening();
        DB::table('tbl_item_nonbarcode')->insert(['item_id' => $this->nonBarcodeItem, 'rem_qty' => 1, 'rem_gweight' => 100, 'rem_pweight' => 50, 'branch' => $this->branch]);

        $this->assertFalse(validateeditanddeletein(4, $id));
        $this->get('/editopening?id='.$id)->assertOk();

        app(LegacyDeleter::class)->deleteOpening($id, $this->admin->userid);

        $this->assertFalse(DB::table('tbl_opening')->where('id', $id)->exists());
    }

    public function test_an_opening_that_does_not_exist_still_renders(): void
    {
        $this->get('/editopening?id=999999999')->assertOk();
        $this->get('/viewopening?id=999999999')->assertOk();
    }

    public function test_the_audit_log_records_from(): void
    {
        $id = $this->opening();

        $this->assertSame('Shareholders - Shareholder Test Branch', captureOpeningState($id)['from']);
    }
}
