<?php

namespace Tests\Feature;

use App\Exceptions\ClosedPeriodException;
use App\Filament\Resources\Openings\Pages\EditOpening;
use App\Filament\Resources\Openings\Pages\ListOpenings;
use App\Filament\Resources\Openings\Pages\ViewOpening;
use App\Filament\Resources\Openings\Tables\OpeningsTable;
use App\Models\Opening;
use App\Models\Party;
use App\Models\PartyType;
use App\Models\User;
use App\Services\Deletion\LegacyDeleter;
use App\Services\OpeningPieceEditor;
use App\Services\SiteConfig;
use App\Services\TrialBalanceService;
use App\Support\BalanceCache;
use App\Support\ClosingDate;
use App\Support\EditGuard;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * A LOCKED metal opening (the fresh-start stock, tbl_opening.locked = 1): an administrator corrects
 * its pieces that are still in stock in place (App\Services\OpeningPieceEditor), on the classic
 * /editopening page and in the panel's Edit Opening; the barcode rows, the opening line and the
 * totals, the shareholder and the audit log follow. Everyone else still finds it locked, and sold /
 * layaway pieces never change.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/OpeningBarcodeEditTest.php
 */
class OpeningBarcodeEditTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private int $shareholder;

    private int $item;

    private User $admin;

    private int $opening;

    private int $line;

    /** @var array<string, int> a => in stock, b => in stock, sold => sold, layaway => on layaway */
    private array $pieces = [];

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        // a closing date set while trying the app out locally must not close this test's dates (rolled back)
        DB::table('tbl_config')->where('id', 1)->update(['closing_date' => null]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        app(SiteConfig::class)->refresh();
        BalanceCache::flush();
        PartyType::flush();

        // Housekeeping deletes branches beyond the licence limit after every request
        config(['legacy.branch_limit' => 100]);

        $this->branch = $this->row('tbl_branch', ['name' => 'Locked Opening Branch']);
        Party::ensureShareholders();
        $this->shareholder = (int) Party::defaultShareholder($this->branch);

        $this->item = $this->row('tbl_item', [
            'item_code' => 'LOB-'.$this->branch, 'description' => 'Ring 22K', 'barcodeable' => 1, 'actual_purity' => 0.916,
        ]);

        // one line of four 10 g pieces at 0.916 and 5.00 a gram: 40 g, 36.64 g pure, 200.00 making
        $this->opening = $this->row('tbl_opening', [
            'date' => '2025-06-01', 'totalquantity' => 4, 'totalgweight' => 40, 'totalpweight' => 36.64,
            'subtotalmaking' => 200, 'totalmaking' => 200, 'branch' => $this->branch, 'from_party' => $this->shareholder, 'locked' => 1,
        ]);
        $this->line = $this->row('tbl_opening_details', [
            'opening_id' => $this->opening, 'item_id' => $this->item, 'description' => 'Ring 22K', 'purity' => 0.916, 'quantity' => 4,
            'gweight' => 40, 'pweight' => 36.64, 'unitmaking' => 5, 'totalmaking' => 200, 'branch' => $this->branch,
        ]);
        foreach (['a' => [], 'b' => [], 'sold' => ['available' => 1], 'layaway' => ['layaway' => 1]] as $key => $flags) {
            $id = $this->row('tbl_item_barcode', $flags + [
                'in_type' => 4, 'in_ref_id' => $this->opening, 'in_ref_details_id' => $this->line, 'item_id' => $this->item,
                'description' => 'Ring 22K', 'purity' => 0.916, 'gweight' => 10, 'gweighttag' => 10, 'pweight' => 9.16,
                'unitmaking' => 5, 'branch' => $this->branch, 'remarks' => '',
            ]);
            DB::table('tbl_item_barcode')->where('id', $id)->update(['barcode' => 'LOB'.$id]);
            $this->pieces[$key] = $id;
        }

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

    private function piece(string $key): object
    {
        return DB::table('tbl_item_barcode')->where('id', $this->pieces[$key])->first();
    }

    private function lineRow(): object
    {
        return DB::table('tbl_opening_details')->where('id', $this->line)->first();
    }

    private function header(): object
    {
        return DB::table('tbl_opening')->where('id', $this->opening)->first();
    }

    /** The classic form post: every in-stock piece as the page shows it, $changes on top. */
    private function classicPost(array $changes, array $extra = [])
    {
        $piece = [];
        foreach (['a', 'b'] as $key) {
            $p = $this->piece($key);
            $piece[$p->id] = [
                'description' => $p->description, 'purity' => $p->purity, 'gweight' => $p->gweight, 'gweighttag' => $p->gweighttag,
                'unitmaking' => $p->unitmaking, 'totalmaking' => round($p->unitmaking * $p->gweight, 2), 'remarks' => $p->remarks,
            ];
        }
        foreach ($changes as $key => $values) {
            $piece[$this->pieces[$key]] = array_merge($piece[$this->pieces[$key]] ?? [], $values);
        }

        return $this->post('/editopening?id='.$this->opening, $extra + [
            'saveeditopenning' => '1', 'date' => '01/06/2025', 'piece' => $piece,
            EditGuard::FIELD => EditGuard::token('opening', $this->opening),
        ]);
    }

    /** The audit row an edit wrote, with its changes. */
    private function lastAudit(): ?object
    {
        return DB::table('tbl_opening_audit')->where('opening_id', $this->opening)->orderByDesc('id')->first();
    }

    // ------------------------------------------------------------------ who may

    public function test_only_an_administrator_may_correct_the_pieces(): void
    {
        $this->assertTrue(OpeningPieceEditor::allowed($this->opening));

        $clerk = $this->clerk();
        $this->actingAs($clerk);
        $this->assertFalse(OpeningPieceEditor::allowed($this->opening));

        // an ordinary unlocked opening never goes through it
        DB::table('tbl_opening')->where('id', $this->opening)->update(['locked' => 0]);
        $this->actingAs($this->admin);
        $this->assertFalse(OpeningPieceEditor::allowed($this->opening));
    }

    // ------------------------------------------------------------------ classic

    public function test_the_classic_page_opens_the_pieces_form_for_an_administrator(): void
    {
        $this->get('/editopening?id='.$this->opening)
            ->assertOk()
            ->assertSee('Edit Opening — correct pieces', false)
            ->assertSee('name="piece['.$this->pieces['a'].'][gweight]"', false)
            ->assertDontSee('name="piece['.$this->pieces['sold'].'][gweight]"', false)
            ->assertDontSee('name="piece['.$this->pieces['layaway'].'][gweight]"', false)
            ->assertSee('Sold / out of stock')
            ->assertSee('On layaway');

        $this->get('/viewopeningsm')->assertOk();
    }

    public function test_an_administrator_corrects_a_piece_on_the_classic_page(): void
    {
        $before = fetchpartbal($this->shareholder)[1];

        $this->classicPost(['a' => ['gweight' => 12, 'gweighttag' => 12, 'purity' => 0.875, 'unitmaking' => 6, 'totalmaking' => 72, 'description' => 'Ring 21K', 'remarks' => 'reweighed']])
            ->assertRedirect(url('/viewopening?id='.$this->opening));

        $a = $this->piece('a');
        $this->assertSame('LOB'.$this->pieces['a'], $a->barcode, 'the piece keeps its id and barcode number');
        $this->assertEqualsWithDelta(12, $a->gweight, 1e-9);
        $this->assertEqualsWithDelta(12, $a->gweighttag, 1e-9);
        $this->assertEqualsWithDelta(0.875, $a->purity, 1e-9);
        $this->assertEqualsWithDelta(10.5, $a->pweight, 1e-9, 'pure weight = gross x purity');
        $this->assertEqualsWithDelta(6, $a->unitmaking, 1e-9);
        $this->assertSame('Ring 21K', $a->description);
        $this->assertSame('reweighed', $a->remarks);

        // the untouched in-stock piece did not move
        $b = $this->piece('b');
        $this->assertEqualsWithDelta(10, $b->gweight, 1e-9);
        $this->assertSame('Ring 22K', $b->description);

        // line = the sum of its pieces: 12 + 10 + 10 + 10 g, 10.5 + 3 x 9.16 pure, 72 + 3 x 50 making
        $line = $this->lineRow();
        $this->assertSame(4, (int) $line->quantity);
        $this->assertEqualsWithDelta(42, $line->gweight, 1e-9);
        $this->assertEqualsWithDelta(37.98, $line->pweight, 1e-9);
        $this->assertEqualsWithDelta(222, $line->totalmaking, 1e-9);
        $this->assertEqualsWithDelta(5.29, $line->unitmaking, 1e-9);
        $this->assertSame('Ring 22K', $line->description, 'mixed descriptions keep the line description');

        $header = $this->header();
        $this->assertEqualsWithDelta(4, $header->totalquantity, 1e-9);
        $this->assertEqualsWithDelta(42, $header->totalgweight, 1e-9);
        $this->assertEqualsWithDelta(37.98, $header->totalpweight, 1e-9);
        $this->assertEqualsWithDelta(222, $header->totalmaking, 1e-9);
        $this->assertEqualsWithDelta(222, $header->subtotalmaking, 1e-9);
        $this->assertSame(1, (int) $header->locked, 'it stays locked');
        $this->assertSame('2025-06-01', $header->date);
        $this->assertSame($this->shareholder, (int) $header->from_party);

        // the shareholder is credited with the new pure weight (fetchpartbals() reads the lines)
        BalanceCache::flush();
        $this->assertEqualsWithDelta($before - (37.98 - 36.64), fetchpartbal($this->shareholder)[1], 1e-6);

        $audit = $this->lastAudit();
        $this->assertNotNull($audit);
        $this->assertSame('Edited', $audit->action);
        $this->assertSame($this->admin->userid, (int) $audit->user_id);
        $changes = collect(json_decode($audit->changes_json, true));
        $this->assertTrue($changes->contains(fn ($c) => $c['field'] === 'Piece LOB'.$this->pieces['a'].' - Gross weight' && $c['after'] === '12.000'), $audit->summary);
        $this->assertTrue($changes->contains(fn ($c) => $c['field'] === 'Piece LOB'.$this->pieces['a'].' - Description' && $c['before'] === 'Ring 22K' && $c['after'] === 'Ring 21K'));
        $this->assertTrue($changes->contains(fn ($c) => str_ends_with($c['field'], ' - Gross weight') && str_starts_with($c['field'], 'Ring 22K')), 'the line change is logged too');
        $previous = json_decode($audit->previous_json, true);
        $this->assertEqualsWithDelta(10, collect($previous['pieces'])->firstWhere('barcode', 'LOB'.$this->pieces['a'])['gweight'], 1e-9);
    }

    public function test_a_total_making_typed_on_its_own_becomes_the_rate(): void
    {
        $this->classicPost(['b' => ['totalmaking' => 80]])->assertRedirect();

        $this->assertEqualsWithDelta(8, $this->piece('b')->unitmaking, 1e-9);
        $this->assertEqualsWithDelta(230, $this->lineRow()->totalmaking, 1e-9);
    }

    public function test_posting_the_form_back_untouched_changes_nothing(): void
    {
        // a stored rate with more decimals than the form shows is not rounded by a save
        DB::table('tbl_item_barcode')->where('id', $this->pieces['a'])->update(['unitmaking' => 5.004321]);
        $audits = DB::table('tbl_opening_audit')->where('opening_id', $this->opening)->count();

        $this->classicPost(['a' => ['unitmaking' => 5.00, 'totalmaking' => 50.04]])->assertRedirect();

        $this->assertEqualsWithDelta(5.004321, $this->piece('a')->unitmaking, 1e-12);
        $this->assertEqualsWithDelta(40, $this->lineRow()->gweight, 1e-9);
        $this->assertSame($audits, DB::table('tbl_opening_audit')->where('opening_id', $this->opening)->count(), 'no change, no audit row');
    }

    public function test_sold_and_layaway_pieces_stay_unchanged(): void
    {
        $sold = $this->piece('sold');
        $layaway = $this->piece('layaway');

        // the page never posts them; a forged post is ignored
        $this->classicPost([
            'sold' => ['gweight' => 99, 'purity' => 0.5, 'description' => 'Forged'],
            'layaway' => ['gweight' => 77, 'unitmaking' => 50],
        ])->assertRedirect(url('/viewopening?id='.$this->opening))->assertSessionHas('swal');

        $this->assertEquals($sold, $this->piece('sold'));
        $this->assertEquals($layaway, $this->piece('layaway'));
        $this->assertEqualsWithDelta(40, $this->lineRow()->gweight, 1e-9);

        // the writer refuses them as well
        $result = OpeningPieceEditor::save($this->opening, [$this->pieces['sold'] => ['gweight' => 5]], $this->admin->userid);
        $this->assertSame(['LOB'.$this->pieces['sold']], $result['skipped']);
        $this->assertEqualsWithDelta(10, $this->piece('sold')->gweight, 1e-9);
    }

    public function test_a_bad_value_writes_nothing(): void
    {
        $this->classicPost(['a' => ['gweight' => 0], 'b' => ['gweight' => 11]])->assertSessionHas('swal');

        $this->assertEqualsWithDelta(10, $this->piece('a')->gweight, 1e-9);
        $this->assertEqualsWithDelta(10, $this->piece('b')->gweight, 1e-9, 'one bad piece stops the whole save');

        $this->expectException(ValidationException::class);
        OpeningPieceEditor::save($this->opening, [$this->pieces['a'] => ['purity' => 1.5]], $this->admin->userid);
    }

    public function test_a_non_administrator_is_still_refused_on_the_classic_page(): void
    {
        $this->actingAs($this->clerk());

        $this->get('/editopening?id='.$this->opening)->assertRedirect(url('/viewopening?id='.$this->opening));
        $this->classicPost(['a' => ['gweight' => 12]])->assertRedirect(url('/viewopening?id='.$this->opening));

        $this->assertEqualsWithDelta(10, $this->piece('a')->gweight, 1e-9);

        $this->expectException(ValidationException::class);
        OpeningPieceEditor::save($this->opening, [$this->pieces['a'] => ['gweight' => 12]], (int) $this->clerk()->userid);
    }

    public function test_it_still_cannot_be_deleted(): void
    {
        $this->post('/ajax/ajaxdelete', ['id' => $this->opening, 'type' => 14])->assertForbidden();
        app(LegacyDeleter::class)->deleteOpening($this->opening, $this->admin->userid);
        $this->assertTrue(DB::table('tbl_opening')->where('id', $this->opening)->exists());
    }

    public function test_a_closed_period_asks_for_the_closing_date_password_on_the_classic_page(): void
    {
        ClosingDate::instance()->saveSettings('31/12', 'opening-secret');
        $this->assertTrue(ClosingDate::instance()->isClosed('2025-06-01', $this->branch));

        $this->classicPost(['a' => ['gweight' => 12]])
            ->assertSessionHas('swal', fn ($swal) => $swal['title'] === ClosedPeriodException::TITLE);
        $this->assertEqualsWithDelta(10, $this->piece('a')->gweight, 1e-9);

        $this->classicPost(['a' => ['gweight' => 12]], ['closing_password' => 'opening-secret'])
            ->assertRedirect(url('/viewopening?id='.$this->opening));
        $this->assertEqualsWithDelta(12, $this->piece('a')->gweight, 1e-9);
        $this->assertStringContainsString('closed period', (string) $this->lastAudit()->summary);
    }

    // ------------------------------------------------------------------ Filament

    public function test_the_panel_list_and_view_let_an_administrator_edit_but_not_delete(): void
    {
        $record = Opening::query()->findOrFail($this->opening);
        $this->assertFalse(OpeningsTable::editLocked($record));

        Livewire::test(ListOpenings::class)
            ->assertTableActionEnabled('edit', $record)
            ->assertTableActionDisabled('delete', $record);
        Livewire::test(ViewOpening::class, ['record' => $this->opening])->assertActionEnabled('edit');
    }

    public function test_an_administrator_corrects_a_piece_in_the_panel(): void
    {
        $page = Livewire::test(EditOpening::class, ['record' => $this->opening])
            ->assertSet('piecesOnly', true)
            ->assertNoRedirect();

        $lines = $page->get('data.lines');
        $lineKey = array_key_first($lines);
        $pieceKeys = [];
        foreach ($lines[$lineKey]['pieces'] as $key => $piece) {
            $pieceKeys[$piece['id']] = $key;
        }
        $this->assertCount(4, $pieceKeys);
        $this->assertFalse($lines[$lineKey]['pieces'][$pieceKeys[$this->pieces['sold']]]['editable']);

        $base = 'data.lines.'.$lineKey.'.pieces.'.$pieceKeys[$this->pieces['b']];
        $page->set($base.'.gweight', 9.5)
            ->set($base.'.gweighttag', 9.5)
            ->set($base.'.purity', 0.75)
            ->set($base.'.unitmaking', 4)
            ->set($base.'.totalmaking', 38)
            ->set($base.'.description', 'Ring 18K')
            // a forged value on a sold piece
            ->set('data.lines.'.$lineKey.'.pieces.'.$pieceKeys[$this->pieces['sold']].'.gweight', 50)
            ->call('save')
            ->assertHasNoFormErrors();

        $b = $this->piece('b');
        $this->assertSame('LOB'.$this->pieces['b'], $b->barcode);
        $this->assertEqualsWithDelta(9.5, $b->gweight, 1e-9);
        $this->assertEqualsWithDelta(0.75, $b->purity, 1e-9);
        $this->assertEqualsWithDelta(7.125, $b->pweight, 1e-9);
        $this->assertEqualsWithDelta(4, $b->unitmaking, 1e-9);
        $this->assertSame('Ring 18K', $b->description);
        $this->assertEqualsWithDelta(10, $this->piece('sold')->gweight, 1e-9, 'a sold piece never changes');

        // 10 + 9.5 + 10 + 10 g; 3 x 9.16 + 7.125 pure; 3 x 50 + 38 making
        $line = $this->lineRow();
        $this->assertEqualsWithDelta(39.5, $line->gweight, 1e-9);
        $this->assertEqualsWithDelta(34.605, $line->pweight, 1e-9);
        $this->assertEqualsWithDelta(188, $line->totalmaking, 1e-9);
        $this->assertEqualsWithDelta(39.5, $this->header()->totalgweight, 1e-9);
        $this->assertEqualsWithDelta(34.605, $this->header()->totalpweight, 1e-9);
        $this->assertEqualsWithDelta(188, $this->header()->totalmaking, 1e-9);

        $audit = $this->lastAudit();
        $this->assertSame('Edited', $audit->action);
        $this->assertStringContainsString('Piece LOB'.$this->pieces['b'].' - Purity', (string) $audit->summary);

        // the Trial Balance's metal opening: the shareholder is owed the stock making = the new line making
        BalanceCache::flush();
        $report = (new TrialBalanceService)->build(null, null, $this->branch);
        $this->assertTrue($report['balanced']);
        $making = collect($report['rows'])->first(fn ($r) => ($r['label'] ?? '') === 'Metal Stock Making (Metal Openings)');
        $this->assertEqualsWithDelta(188, $making['debit'], 0.0001);
        $party = collect($report['rows'])->first(fn ($r) => ($r['label'] ?? '') === Party::DEFAULT_SHAREHOLDER_NAME);
        $this->assertEqualsWithDelta(188, $party['credit'], 0.0001);
    }

    public function test_a_non_administrator_is_still_refused_in_the_panel(): void
    {
        $this->actingAs($this->clerk());

        Livewire::test(EditOpening::class, ['record' => $this->opening])
            ->assertSet('piecesOnly', false)
            ->assertRedirect();

        $this->assertTrue(OpeningsTable::editLocked(Opening::query()->findOrFail($this->opening)));
    }

    public function test_a_closed_period_asks_for_the_closing_date_password_in_the_panel(): void
    {
        ClosingDate::instance()->saveSettings('31/12', 'opening-secret');

        $page = Livewire::test(EditOpening::class, ['record' => $this->opening]);
        $lines = $page->get('data.lines');
        $lineKey = array_key_first($lines);
        $pieceKey = collect($lines[$lineKey]['pieces'])->search(fn ($p) => $p['id'] === $this->pieces['a']);

        $page->set('data.lines.'.$lineKey.'.pieces.'.$pieceKey.'.gweight', 11)
            ->call('save')
            ->assertActionMounted('closingPassword');
        $this->assertEqualsWithDelta(10, $this->piece('a')->gweight, 1e-9);

        $page->fillForm(['closing_password' => 'opening-secret'])->callMountedAction();
        $this->assertEqualsWithDelta(11, $this->piece('a')->gweight, 1e-9);
        $this->assertEqualsWithDelta(41, $this->lineRow()->gweight, 1e-9);
    }

    /** A user who may open the opening pages but is not an administrator. */
    private function clerk(): User
    {
        static $ids = [];
        if (! isset($ids[$this->opening])) {
            $role = $this->row('tbl_role', ['name' => 'Opening clerk', 'allowedurls' => 'viewopeningsm.php,viewopening.php,editopening.php,openmetal.php']);
            foreach (['opening.view', 'opening.edit', 'opening.create'] as $permission) {
                DB::table('tbl_role_permission')->insert(['role_id' => $role, 'permission' => $permission]);
            }
            $ids[$this->opening] = $this->row('tbl_user', [
                'username' => 'openingclerk', 'useremail' => 'openingclerk@example.test', 'password' => Hash::make('secret-pass-1'),
                'branch' => 0, 'role' => $role,
            ]);
        }

        return User::query()->findOrFail($ids[$this->opening]);
    }

    public function test_the_classic_edit_of_an_unlocked_opening_saves_its_from(): void
    {
        // regression: $from_party was missing from the save transaction's use() list
        $id = $this->row('tbl_opening', ['date' => '2025-06-01', 'totalquantity' => 0, 'totalgweight' => 0, 'totalpweight' => 0,
            'subtotalmaking' => 0, 'totalmaking' => 0, 'branch' => $this->branch, 'from_party' => $this->shareholder, 'locked' => 0]);

        $this->post('/editopening?id='.$id, ['saveeditopenning' => '1', 'date' => '02/06/2025', 'from_party' => $this->shareholder, 'editopenningbranch' => $this->branch])
            ->assertRedirect('/viewopeningsm');

        $row = DB::table('tbl_opening')->where('id', $id)->first();
        $this->assertSame(['2025-06-02', $this->shareholder], [$row->date, (int) $row->from_party]);
    }
}
