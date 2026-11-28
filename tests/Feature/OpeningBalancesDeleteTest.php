<?php

namespace Tests\Feature;

use App\Filament\Pages\Openings\OpeningBalances as OpeningBalancesPage;
use App\Filament\Resources\Openings\Tables\OpeningsTable;
use App\Models\Party;
use App\Models\PartyType;
use App\Models\Role;
use App\Models\User;
use App\Services\OpeningBalances;
use App\Support\BalanceCache;
use App\Support\EditGuard;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\OpeningPricing;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Opening Balances > Posted openings > Delete, in both UIs: a Fix metal opening, an Unfix + Hedge one (its fixing
 * goes with it), a party and an account opening, each with its reason in the audit log; a Delete that cannot run now
 * (locked stock, pieces sold — the demo's OPEN-M-4 — or another user editing it) stays on the row, disabled, with
 * why; an old edit-lock claim nobody renews does not block; no permission, no button.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing APP_CONFIG_CACHE=<scratch>/c.php APP_ROUTES_CACHE=<scratch>/r.php APP_EVENTS_CACHE=<scratch>/e.php \
 *     vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/OpeningBalancesDeleteTest.php
 */
class OpeningBalancesDeleteTest extends TestCase
{
    use InsertsLegacyRows;

    /** AED 4232.9205 an ounce = AED 500 a pure gram (OpeningFixUnfixHedgeTest). */
    private const OZ_500 = 4232.9205;

    private int $branch;

    private int $shareholder;

    private User $admin;

    private User $sara;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        PartyType::flush();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        config(['legacy.branch_limit' => 100]);

        $this->branch = $this->row('tbl_branch', ['name' => 'OBD Test Branch']);
        Party::ensureShareholders();
        $this->shareholder = (int) Party::defaultShareholder($this->branch);
        DB::table('tbl_branch_metal_type')->insert(['branch_id' => $this->branch, 'metal_type_id' => Metal::GOLD]);
        Metal::flush();

        $this->admin = User::query()->where('role', 1)->where('deleted', 0)->orderBy('userid')->firstOrFail();
        $this->admin->branch = 0;
        $this->sara = User::create([
            'username' => 'OBD Sara', 'useremail' => 'obd.sara@example.com', 'password' => Hash::make('secret'), 'role' => Role::ADMIN, 'branch' => 0,
            'deleted' => 0, 'last_activity' => now(), 'ipv4' => '', 'info' => '', 'notes' => '', 'color' => '', 'dppicid' => 0,
        ]);
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        EditGuard::releaseLocks();
        DB::rollBack();
        BalanceCache::flush();
        Metal::flush();
        LegacyAccess::flush();

        parent::tearDown();
    }

    private function panel()
    {
        return Livewire::test(OpeningBalancesPage::class, ['branch' => $this->branch]);
    }

    private function classic(array $data)
    {
        return $this->post('/openingbalances', $data + ['branch' => $this->branch, 'date' => date('Y').'-01-01', 'shareholder' => $this->shareholder]);
    }

    private function classicPosted()
    {
        return $this->get('/openingbalances?tab=posted&branch='.$this->branch.'&shareholder='.$this->shareholder);
    }

    private function party(string $name): int
    {
        return $this->row('tbl_party', ['party_name' => $name, 'contact_number' => 'OBD-'.$name, 'type' => PartyType::BUSINESS, 'currency' => 1, 'branch' => $this->branch,
            'currency_opening_balance' => 400, 'currency_opening_creditdebit' => 1, 'metal_opening_balance' => 3, 'metal_opening_creditdebit' => 1,
            'opening_from_party' => $this->shareholder, 'opening_editor' => 1]);
    }

    private function account(string $name): int
    {
        return $this->row('tbl_account', ['name' => $name, 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->branch,
            'currency_opening_balance' => 50, 'opening_from_party' => $this->shareholder, 'opening_editor' => 1, 'opening_edit_date' => '2026-01-01']);
    }

    /** A gold opening of 100 g pure through the Stock tab (Open Metal), Fix or Unfix + Hedge at AED 500 a pure gram. */
    private function metalOpening(int $type, int $hedge): int
    {
        $bar = $this->row('tbl_item', ['item_code' => 'OBD-BAR-'.uniqid(), 'description' => 'OBD bar', 'barcodeable' => 2, 'standard_purity' => 1, 'actual_purity' => 1, 'metal_type_id' => Metal::GOLD]);
        $this->panel()->set('tab', 'stock')->set('date', '2026-01-01')
            ->set('stockType', $type)->set('stockHedge', $hedge)->set('stockRate', (string) self::OZ_500)
            ->set('stockInputs.'.$bar, ['gweight' => '100', 'qty' => '1', 'making' => '0'])
            ->callAction('post', ['closing_password' => null], ['tab' => 'stock'])
            ->assertHasNoActionErrors();

        return (int) DB::table('tbl_opening')->where('branch', $this->branch)->max('id');
    }

    /** Sara has the edit window of $doc $id open, last renewed $minutesAgo minutes ago. */
    private function saraEditing(string $doc, int $id, int $minutesAgo = 0): void
    {
        $at = now()->subMinutes($minutesAgo)->format('Y-m-d H:i:s');
        DB::table('tbl_edit_presence')->insert(['doc' => $doc, 'doc_id' => $id, 'user_id' => $this->sara->userid, 'opened_at' => $at, 'seen_at' => $at, 'claim' => 'sara']);
    }

    private function assertDeletedWithReason(int $id, string $reason): void
    {
        $this->assertFalse(DB::table('tbl_opening')->where('id', $id)->exists());
        $this->assertSame(0, DB::table('tbl_opening_details')->where('opening_id', $id)->count());
        $row = DB::table('tbl_opening_audit')->where('opening_id', $id)->where('action', 'Deleted')->first();
        $this->assertNotNull($row);
        $this->assertSame((int) $this->admin->userid, (int) $row->user_id);
        $this->assertStringContainsString('reason: '.$reason, $row->summary);
        $audit = collect((new OpeningBalances($this->branch))->audit())->firstWhere('key', 'metal:'.$row->id);
        $this->assertSame($reason, $audit['reason']);
    }

    public function test_the_panel_deletes_a_fix_and_a_hedged_metal_opening_and_its_fixing(): void
    {
        $fix = $this->metalOpening(OpeningPricing::FIX, OpeningPricing::NO_HEDGE);
        $hedged = $this->metalOpening(OpeningPricing::UNFIX, OpeningPricing::HEDGE);
        $fixing = (int) DB::table('tbl_fix_metal')->where('opening_id', $hedged)->value('id');
        $this->assertGreaterThan(0, $fixing, 'the hedged opening raised its fixing');
        $before = count((new OpeningBalances($this->branch))->entries());

        $this->panel()->set('tab', 'posted')->assertSee('Delete')
            ->callAction('removeOpening', ['reason' => 'Fix typed twice'], ['ref' => 'OPEN-M-'.$fix])->assertHasNoActionErrors();
        $this->assertDeletedWithReason($fix, 'Fix typed twice');

        $this->panel()->callAction('removeOpening', ['reason' => 'Hedge typed twice'], ['ref' => 'OPEN-M-'.$hedged])->assertHasNoActionErrors();
        $this->assertDeletedWithReason($hedged, 'Hedge typed twice');
        $this->assertSame(0, DB::table('tbl_fix_metal')->where('opening_id', $hedged)->count(), 'its hedge fixing went with it');
        $this->assertFalse(DB::table('tbl_fix_metal')->where('id', $fixing)->exists());

        $this->assertCount($before - 2, (new OpeningBalances($this->branch))->entries(), 'Posted openings counts two fewer');
    }

    public function test_the_panel_zeroes_a_party_and_an_account_opening_with_the_reason(): void
    {
        $party = $this->party('OBD PARTY');
        $account = $this->account('OBD BANK');

        $this->panel()->callAction('removeOpening', ['reason' => 'Party typed twice'], ['ref' => 'OPEN-P-'.$party])->assertHasNoActionErrors();
        $this->assertEquals(0, (float) DB::table('tbl_party')->where('id', $party)->value('currency_opening_balance'));
        $this->assertEquals(0, (float) DB::table('tbl_party')->where('id', $party)->value('metal_opening_balance'));
        $row = DB::table('tbl_party_opening_audit')->where('party_id', $party)->orderByDesc('id')->first();
        $this->assertStringContainsString('reason: Party typed twice', $row->summary);
        $this->assertSame((int) $this->admin->userid, (int) $row->user_id);

        $this->panel()->callAction('removeOpening', ['reason' => 'Not our bank'], ['ref' => 'OPEN-A-'.$account])->assertHasNoActionErrors();
        $this->assertEquals(0, (float) DB::table('tbl_account')->where('id', $account)->value('currency_opening_balance'));
        $this->assertStringContainsString('reason: Not our bank', (string) DB::table('tbl_account_opening_audit')->where('account_id', $account)->orderByDesc('id')->value('summary'));

        $svc = new OpeningBalances($this->branch);
        $this->assertNull($svc->entry('party', $party));
        $this->assertNull($svc->entry('account', $account));
    }

    public function test_sold_pieces_and_locked_stock_keep_a_disabled_delete_with_the_reason(): void
    {
        // the demo's OPEN-M-4: its only piece was sold on an invoice
        $sold = $this->metalOpening(OpeningPricing::FIX, OpeningPricing::NO_HEDGE);
        $this->row('tbl_item_barcode', ['barcode' => 'OBD-0004', 'item_id' => (int) DB::table('tbl_opening_details')->where('opening_id', $sold)->value('item_id'),
            'in_type' => 4, 'in_ref_id' => $sold, 'available' => 1, 'out_type' => 2, 'out_ref_id' => 991, 'branch' => $this->branch]);
        $locked = $this->metalOpening(OpeningPricing::UNFIX, OpeningPricing::NO_HEDGE);
        DB::table('tbl_opening')->where('id', $locked)->update(['locked' => 1]);

        $page = $this->panel()->set('tab', 'posted');
        $page->assertSee('Delete OPEN-M-'.$sold.': Its pieces have left the stock: OBD-0004 (Metal Invoice #991)', false);
        $page->assertSee('Delete OPEN-M-'.$locked.': ', false);

        $page->callAction('removeOpening', ['reason' => 'Try'], ['ref' => 'OPEN-M-'.$sold]);
        $this->assertTrue(DB::table('tbl_opening')->where('id', $sold)->exists(), 'a sold piece keeps the opening');
        $this->panel()->callAction('removeOpening', ['reason' => 'Try'], ['ref' => 'OPEN-M-'.$locked]);
        $this->assertTrue(DB::table('tbl_opening')->where('id', $locked)->exists(), 'a locked opening stays');

        // the invoice deleted (the piece back in stock): Delete works again
        DB::table('tbl_item_barcode')->where('barcode', 'OBD-0004')->update(['available' => 0, 'out_type' => 0, 'out_ref_id' => 0]);
        $this->panel()->callAction('removeOpening', ['reason' => 'After the invoice'], ['ref' => 'OPEN-M-'.$sold])->assertHasNoActionErrors();
        $this->assertDeletedWithReason($sold, 'After the invoice');

        // Classic: the same disabled button with the reason, and the post refused
        $this->classicPosted()->assertOk()->assertSee('Delete OPEN-M-'.$locked.': '.OpeningsTable::LOCKED_REASON);
        $this->classic(['do' => 'delete', 'ref' => 'OPEN-M-'.$locked, 'reason' => 'Try'])
            ->assertSessionHas('swal', fn ($s) => $s['icon'] === 'error' && str_contains($s['text'], 'cannot be deleted') && str_contains($s['text'], 'locked'));
    }

    public function test_another_user_editing_blocks_naming_them_but_a_stale_or_own_claim_does_not(): void
    {
        $party = $this->party('OBD LOCKED PARTY');
        $metal = $this->metalOpening(OpeningPricing::FIX, OpeningPricing::NO_HEDGE);

        // Sara has the Edit Party Opening window open right now: refused in both UIs, naming her
        $this->saraEditing('party_opening', $party);
        $this->panel()->set('tab', 'posted')->assertSee('OPEN-P-'.$party.' is open in OBD Sara', false)
            ->callAction('removeOpening', ['reason' => 'Try'], ['ref' => 'OPEN-P-'.$party]);
        $this->assertEquals(400, (float) DB::table('tbl_party')->where('id', $party)->value('currency_opening_balance'));
        $this->classic(['do' => 'delete', 'ref' => 'OPEN-P-'.$party, 'reason' => 'Try'])
            ->assertSessionHas('swal', fn ($s) => $s['icon'] === 'error' && str_contains($s['text'], 'OBD Sara'));
        $this->assertEquals(400, (float) DB::table('tbl_party')->where('id', $party)->value('currency_opening_balance'));

        // her claim of the metal opening is from yesterday and nothing renewed it (the demo's row): it does not block
        $this->saraEditing('opening', $metal, 60 * 14);
        $this->classicPosted()->assertOk()->assertDontSee('OPEN-M-'.$metal.' is open in');
        $this->classic(['do' => 'delete', 'ref' => 'OPEN-M-'.$metal, 'reason' => 'Stale lock'])->assertSessionHas('swal', fn ($s) => $s['icon'] === 'success');
        $this->assertDeletedWithReason($metal, 'Stale lock');

        // my own open edit window never blocks me
        $mine = $this->metalOpening(OpeningPricing::FIX, OpeningPricing::NO_HEDGE);
        EditGuard::claim('opening', $mine, $this->admin->userid);
        $this->panel()->callAction('removeOpening', ['reason' => 'Mine'], ['ref' => 'OPEN-M-'.$mine])->assertHasNoActionErrors();
        $this->assertDeletedWithReason($mine, 'Mine');

        // Sara closes her window: the party opening can be deleted
        EditGuard::leave('party_opening', $party, $this->sara->userid);
        $this->classic(['do' => 'delete', 'ref' => 'OPEN-P-'.$party, 'reason' => 'Now'])->assertSessionHas('swal', fn ($s) => $s['icon'] === 'success');
        $this->assertEquals(0, (float) DB::table('tbl_party')->where('id', $party)->value('currency_opening_balance'));
    }

    public function test_the_classic_page_deletes_a_hedged_opening_and_counts_it(): void
    {
        $hedged = $this->metalOpening(OpeningPricing::UNFIX, OpeningPricing::HEDGE);
        $this->assertSame(1, DB::table('tbl_fix_metal')->where('opening_id', $hedged)->count());
        $count = fn () => preg_match('/Posted openings \((\d+)\)/', $this->classicPosted()->getContent(), $m) ? (int) $m[1] : -1;
        $before = $count();
        $this->assertGreaterThan(0, $before);
        $this->classicPosted()->assertOk()->assertSee('data-ob-delete="OPEN-M-'.$hedged.'"', false);

        $this->classic(['do' => 'delete', 'ref' => 'OPEN-M-'.$hedged, 'reason' => 'Classic hedge'])->assertSessionHas('swal', fn ($s) => $s['icon'] === 'success');
        $this->assertDeletedWithReason($hedged, 'Classic hedge');
        $this->assertSame(0, DB::table('tbl_fix_metal')->where('opening_id', $hedged)->count());
        $this->assertSame($before - 1, $count(), 'the Posted openings tab counts one fewer');
        $this->classicPosted()->assertDontSee('data-ob-delete="OPEN-M-'.$hedged.'"', false);
    }

    public function test_no_permission_no_delete_button(): void
    {
        $metal = $this->metalOpening(OpeningPricing::FIX, OpeningPricing::NO_HEDGE);
        $party = $this->party('OBD PERM');

        // a role that may open the openings pages and view metal openings, but not delete them nor edit parties
        $role = (int) DB::table('tbl_role')->insertGetId(['name' => 'OBD role '.uniqid(), 'allowedurls' => 'partyopenings.php,accountopenings.php,viewopeningsm.php']);
        foreach (['opening.view', 'opening.create', 'account.edit'] as $permission) {
            DB::table('tbl_role_permission')->insert(['role_id' => $role, 'permission' => $permission]);
        }
        $this->sara->role = $role;
        $this->sara->save();
        $this->actingAs($this->sara);
        LegacyAccess::flush();

        $this->classicPosted()->assertOk()->assertSee('OPEN-M-'.$metal)
            ->assertDontSee('data-ob-delete="OPEN-M-'.$metal.'"', false)->assertDontSee('Delete OPEN-M-'.$metal.':', false)
            ->assertDontSee('data-ob-delete="OPEN-P-'.$party.'"', false);
        $this->panel()->set('tab', 'posted')->assertDontSee('Delete OPEN-M-'.$metal.':', false);
        $this->classic(['do' => 'delete', 'ref' => 'OPEN-M-'.$metal, 'reason' => 'Try'])
            ->assertSessionHas('swal', fn ($s) => $s['icon'] === 'error');
        $this->assertTrue(DB::table('tbl_opening')->where('id', $metal)->exists());
    }
}
