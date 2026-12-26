<?php

namespace Tests\Feature;

use App\Exceptions\EditConflictException;
use App\Filament\Resources\Journals\Pages\EditJournal;
use App\Filament\Support\GuardsEditConflict;
use App\Models\Role;
use App\Models\User;
use App\Services\Deletion\LegacyDeleter;
use App\Support\ClosingDateRules;
use App\Support\EditGuard;
use App\Support\EditGuardRules;
use App\Support\VoidRegister;
use Filament\Facades\Filament;
use Filament\Support\Exceptions\Halt;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Concurrent edit protection (App\Support\EditGuard): two users open the same document, the first
 * save goes through, the second is refused and changes nothing; the "also open" banner; the token of
 * every classic edit form.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/EditGuardTest.php
 */
class EditGuardTest extends TestCase
{
    use InsertsLegacyRows;

    private User $ali;

    private User $sara;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->withoutMiddleware(VerifyCsrfToken::class);

        $this->ali = User::where('role', Role::ADMIN)->orderBy('userid')->firstOrFail();
        $this->sara = User::create([
            'username' => 'EG Sara', 'useremail' => 'eg.sara@example.com', 'password' => Hash::make('secret'), 'role' => Role::ADMIN, 'branch' => 0,
            'deleted' => 0, 'last_activity' => now(), 'ipv4' => '', 'info' => '', 'notes' => '', 'color' => '', 'dppicid' => 0,
        ]);
    }

    protected function tearDown(): void
    {
        EditGuard::releaseLocks();
        DB::rollBack();

        parent::tearDown();
    }

    /** Two existing currency-1 accounts the journal form accepts. */
    private function accounts(): array
    {
        return DB::table('tbl_account')->where('currency', 1)->orderBy('id')->limit(2)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function journal(): int
    {
        $branch = (int) DB::table('tbl_branch')->orderBy('id')->value('id');

        return $this->row('tbl_journal', ['date' => date('Y-m-d'), 'currency' => 1, 'exchangerate' => 1, 'memo' => 'EG original', 'amount' => 100,
            'from_account' => $this->accounts()[0], 'to_account' => $this->accounts()[1], 'branch' => $branch, 'creator' => $this->ali->userid, 'created_at' => now(), 'edited_at' => now()]);
    }

    private function journalPost(int $id, string $memo, ?string $token): array
    {
        return ['saveeditjournal' => '1', 'date' => date('d/m/Y'), 'from_account' => (string) $this->accounts()[0], 'to_account' => (string) $this->accounts()[1], 'currency' => '1',
            'exchangerateeditjournal' => '1', 'memo' => $memo, 'amount' => '100', EditGuard::FIELD => $token];
    }

    /** The _edit_token the edit page rendered (the global edit modals carry empty ones). */
    private function tokenIn(string $html): ?string
    {
        return preg_match('/name="'.EditGuard::FIELD.'" value="([^"]+)" data-edit-guard="\w+"/', $html, $m) ? html_entity_decode($m[1]) : null;
    }

    public function test_the_fingerprint_follows_lines_and_payments_and_ignores_unrelated_columns(): void
    {
        $invoice = $this->row('tbl_invoice', ['date' => date('Y-m-d'), 'invoicerefnumber' => 'EG-1', 'currency' => 1, 'total' => 50]);
        $start = EditGuard::fingerprint('invoice', $invoice);
        $this->assertNotNull($start);
        $this->assertSame($start, EditGuard::fingerprint('invoice', $invoice), 'reading twice gives the same state');

        $line = $this->row('tbl_invoice_details', ['invoice_id' => $invoice, 'description' => 'EG ring', 'gweight' => 5]);
        $withLine = EditGuard::fingerprint('invoice', $invoice);
        $this->assertNotSame($start, $withLine, 'a line changes it');

        $this->row('tbl_transaction_currency', ['invoiceidpaid' => $invoice, 'amount' => 10, 'date' => date('Y-m-d')]);
        $this->assertNotSame($withLine, EditGuard::fingerprint('invoice', $invoice), 'a linked payment changes it');

        DB::table('tbl_invoice_details')->where('id', $line)->delete();
        DB::table('tbl_invoice')->where('id', $invoice)->delete();
        $this->assertNull(EditGuard::fingerprint('invoice', $invoice), 'a deleted document has no state');
        $this->assertNull(EditGuard::token('invoice', $invoice));

        // a barcode's edit form writes weights / tags / remarks / location — a sale flag is not part of it
        $barcode = $this->row('tbl_item_barcode', ['barcode' => 'EG-BC', 'gweight' => 4, 'available' => 0]);
        $before = EditGuard::fingerprint('barcode', $barcode);
        DB::table('tbl_item_barcode')->where('id', $barcode)->update(['available' => 1]);
        $this->assertSame($before, EditGuard::fingerprint('barcode', $barcode));
        DB::table('tbl_item_barcode')->where('id', $barcode)->update(['gweight' => 5]);
        $this->assertNotSame($before, EditGuard::fingerprint('barcode', $barcode));

        // a login touching last_activity does not make an open user form stale
        $user = EditGuard::fingerprint('user', $this->sara->userid);
        DB::table('tbl_user')->where('userid', $this->sara->userid)->update(['last_activity' => now()->addMinute()]);
        $this->assertSame($user, EditGuard::fingerprint('user', $this->sara->userid));
    }

    public function test_the_second_classic_save_is_refused_and_changes_nothing(): void
    {
        $id = $this->journal();

        $aliToken = $this->tokenIn($this->actingAs($this->ali)->get('/editjournal?id='.$id)->assertOk()->getContent());
        $saraToken = $this->tokenIn($this->actingAs($this->sara)->get('/editjournal?id='.$id)->assertOk()->getContent());
        $this->assertNotEmpty($aliToken);
        $this->assertNotEmpty($saraToken);

        $this->actingAs($this->ali)->post('/editjournal?id='.$id, $this->journalPost($id, 'EG by Ali', $aliToken))->assertRedirect('/viewjournals');
        $this->assertSame('EG by Ali', DB::table('tbl_journal')->where('id', $id)->value('memo'));
        EditGuard::releaseLocks();

        $refused = $this->actingAs($this->sara)->from('/editjournal?id='.$id)->post('/editjournal?id='.$id, $this->journalPost($id, 'EG by Sara', $saraToken));
        $refused->assertRedirect('/editjournal?id='.$id);
        $swal = session('swal');
        $this->assertSame(EditConflictException::TITLE, $swal['title']);
        $this->assertStringContainsString('was changed by '.$this->ali->username.' at ', $swal['text']);
        $this->assertSame('EG by Ali', DB::table('tbl_journal')->where('id', $id)->value('memo'), "Sara's stale copy did not overwrite Ali's save");
    }

    public function test_a_double_submit_is_refused_as_your_own_change(): void
    {
        $id = $this->journal();
        $token = $this->tokenIn($this->actingAs($this->ali)->get('/editjournal?id='.$id)->getContent());

        $this->post('/editjournal?id='.$id, $this->journalPost($id, 'EG first', $token))->assertRedirect('/viewjournals');
        EditGuard::releaseLocks();
        $this->from('/editjournal?id='.$id)->post('/editjournal?id='.$id, $this->journalPost($id, 'EG second', $token));

        $this->assertStringContainsString('was changed by you at ', session('swal')['text']);
        $this->assertSame('EG first', DB::table('tbl_journal')->where('id', $id)->value('memo'));
    }

    public function test_a_form_without_a_token_still_saves(): void
    {
        $id = $this->journal();

        $this->actingAs($this->ali)->post('/editjournal?id='.$id, $this->journalPost($id, 'EG no token', null))->assertRedirect('/viewjournals');
        $this->assertSame('EG no token', DB::table('tbl_journal')->where('id', $id)->value('memo'));
    }

    public function test_the_second_user_gets_the_form_read_only_until_the_first_one_lets_go(): void
    {
        $id = $this->journal();

        $ali = $this->actingAs($this->ali)->get('/editjournal?id='.$id)->assertOk();
        $this->assertStringContainsString('data-edit-locked="0"', $ali->getContent());
        $ali->assertDontSee('This journal is opened by');

        // opening it saved who has it open: the document, its id, the user and when
        $record = DB::table('tbl_edit_presence')->where('doc', 'journal')->where('doc_id', $id)->get();
        $this->assertCount(1, $record);
        $this->assertSame((int) $this->ali->userid, (int) $record[0]->user_id);
        $this->assertNotEmpty($record[0]->opened_at);

        $sara = $this->actingAs($this->sara)->get('/editjournal?id='.$id)->assertOk();
        $this->assertStringContainsString('data-edit-locked="1"', $sara->getContent());
        $sara->assertSee('This journal is opened by '.$this->ali->username.' (since ', false)->assertSee('reload the page');
        $this->assertSame(1, DB::table('tbl_edit_presence')->where('doc', 'journal')->where('doc_id', $id)->count(), "Sara's read-only page saves no record");
        $saraToken = $this->tokenIn($sara->getContent());

        // a save of the read-only form is refused even with a fresh token, and so is a delete
        $this->actingAs($this->sara)->from('/editjournal?id='.$id)->post('/editjournal?id='.$id, $this->journalPost($id, 'EG by Sara', $saraToken));
        $this->assertStringContainsString('is opened by '.$this->ali->username, session('swal')['text']);
        $this->post('/ajax/ajaxdelete', ['type' => 37, 'id' => $id])->assertStatus(409)->assertJsonPath('conflict', true);
        $this->assertSame('EG original', DB::table('tbl_journal')->where('id', $id)->value('memo'));
        EditGuard::releaseLocks();

        // Ali leaves the page; nothing tells Sara's page — she reloads it, gets it, and saves
        $this->actingAs($this->ali)->post('/ajax/ajaxeditpresence', ['token' => EditGuard::token('journal', $id), 'leave' => 1]);
        $reloaded = $this->actingAs($this->sara)->get('/editjournal?id='.$id);
        $this->assertStringContainsString('data-edit-locked="0"', $reloaded->getContent());
        $this->post('/editjournal?id='.$id, $this->journalPost($id, 'EG by Sara', $this->tokenIn($reloaded->getContent())))->assertRedirect('/viewjournals');
        $this->assertSame('EG by Sara', DB::table('tbl_journal')->where('id', $id)->value('memo'));
        $this->assertNull(EditGuard::holder('journal', $id), 'the save gave the lock back');
    }

    public function test_a_renewed_lock_holds_for_hours_and_a_reload_keeps_it(): void
    {
        $id = $this->journal();
        $first = EditGuard::claim('journal', $id, $this->ali->userid);
        $this->assertFalse($first['locked']);

        // opened hours ago, its page still renewing it (heartbeat): it still holds
        DB::table('tbl_edit_presence')->where('doc', 'journal')->where('doc_id', $id)
            ->update(['opened_at' => now()->subHours(9)->format('Y-m-d H:i:s'), 'seen_at' => now()->subMinutes(2)->format('Y-m-d H:i:s')]);
        $this->assertTrue(EditGuard::touch('journal', $id, $this->ali->userid, $first['claim']), 'the open page renews its claim');
        $this->assertFalse(EditGuard::touch('journal', $id, $this->ali->userid, 'another page'), 'only with its own claim code');
        $this->assertTrue(EditGuard::claim('journal', $id, $this->sara->userid)['locked']);
        $this->assertNull(EditGuard::claimCode('journal', $id, $this->sara->userid), 'a locked form claims nothing');

        // Ali reloads: the new page claims again, the old page's goodbye (its own code) does not drop it
        $second = EditGuard::claim('journal', $id, $this->ali->userid);
        EditGuard::leave('journal', $id, $this->ali->userid, $first['claim']);
        $this->assertSame((int) $this->ali->userid, EditGuard::holder('journal', $id)['user_id']);
        EditGuard::leave('journal', $id, $this->ali->userid, $second['claim']);
        $this->assertNull(EditGuard::holder('journal', $id));
    }

    public function test_a_claim_nobody_renews_goes_stale_and_stops_locking(): void
    {
        $id = $this->journal();
        $first = EditGuard::claim('journal', $id, $this->ali->userid);

        // Ali's browser crashed: the goodbye never came and nothing renewed the row for longer than the timeout
        $old = now()->subMinutes(EditGuard::ttlMinutes() + 1)->format('Y-m-d H:i:s');
        DB::table('tbl_edit_presence')->where('doc', 'journal')->where('doc_id', $id)->update(['opened_at' => $old, 'seen_at' => $old]);
        $this->assertNull(EditGuard::holder('journal', $id), 'a stale row holds nothing');
        $this->assertNull(EditGuard::lockedBy('journal', $id, $this->sara->userid));
        $this->assertFalse(EditGuard::touch('journal', $id, $this->ali->userid, $first['claim']), 'a stale claim is not revived');

        // Sara opens it: hers, editable; the stale row is cleared away
        $sara = EditGuard::claim('journal', $id, $this->sara->userid);
        $this->assertFalse($sara['locked']);
        $this->assertSame(1, DB::table('tbl_edit_presence')->where('doc', 'journal')->where('doc_id', $id)->count());

        // Ali comes back and reloads: Sara holds it now, Ali's page is read-only
        $this->assertTrue(EditGuard::claim('journal', $id, $this->ali->userid)['locked']);
        $this->assertSame((int) $this->sara->userid, EditGuard::holder('journal', $id)['user_id']);

        // the touch endpoint renews only the caller's own fresh claim
        $this->actingAs($this->sara)->post('/ajax/ajaxeditpresence', ['token' => EditGuard::token('journal', $id), 'touch' => 1, 'claim' => $sara['claim']])
            ->assertOk()->assertJson(['alive' => true]);
    }

    public function test_two_users_opening_at_the_same_moment_get_one_holder(): void
    {
        $id = $this->journal();
        $now = now()->format('Y-m-d H:i:s');
        // both rows written before either looked (the race claim() resolves)
        DB::table('tbl_edit_presence')->insert(['doc' => 'journal', 'doc_id' => $id, 'user_id' => $this->ali->userid, 'opened_at' => $now, 'seen_at' => $now, 'claim' => 'a']);
        DB::table('tbl_edit_presence')->insert(['doc' => 'journal', 'doc_id' => $id, 'user_id' => $this->sara->userid, 'opened_at' => $now, 'seen_at' => $now, 'claim' => 's']);

        $this->assertTrue(EditGuard::claim('journal', $id, $this->sara->userid)['locked']);
        $this->assertFalse(EditGuard::claim('journal', $id, $this->ali->userid)['locked']);
        $this->assertSame(1, DB::table('tbl_edit_presence')->where('doc', 'journal')->where('doc_id', $id)->count(), "the loser's row is gone");
    }

    public function test_the_panel_does_not_delete_a_document_someone_else_is_editing(): void
    {
        $id = $this->journal();
        EditGuard::claim('journal', $id, $this->ali->userid);

        $this->actingAs($this->sara);
        try {
            app(LegacyDeleter::class)->delete(LegacyDeleter::JOURNAL, $id, $this->sara->userid);
            $this->fail('a journal Ali is editing was deleted');
        } catch (Halt) {
            $this->assertTrue(DB::table('tbl_journal')->where('id', $id)->exists());
        }

        // the holder himself may delete it
        $this->actingAs($this->ali);
        VoidRegister::setReason('Entered twice');
        app(LegacyDeleter::class)->delete(LegacyDeleter::JOURNAL, $id, $this->ali->userid);
        $this->assertFalse(DB::table('tbl_journal')->where('id', $id)->exists());
    }

    public function test_an_edit_modal_gets_its_token_from_ajaxedit_and_refuses_a_stale_save(): void
    {
        $party = $this->row('tbl_party', ['party_name' => 'EG Party', 'type' => 1, 'currency' => 1, 'branch' => (int) DB::table('tbl_branch')->orderBy('id')->value('id')]);

        $data = $this->actingAs($this->sara)->get('/ajax/ajaxedit?type=5&id='.$party)->assertOk()->json();
        $this->assertSame(['party', 'party_opening'], array_keys($data['_edit_tokens']));
        $token = $data['_edit_tokens']['party'];

        DB::table('tbl_party')->where('id', $party)->update(['contact_number' => '0501234567']); // Ali saved meanwhile

        $this->from('/viewparties')->post('/modals/modaleditparty', ['editpartyid' => $party, 'partynameeditparty' => 'EG Renamed', 'typeeditparty' => 1,
            'currencyeditparty' => 1, 'brancheditparty' => DB::table('tbl_party')->where('id', $party)->value('branch'), EditGuard::FIELD => $token])
            ->assertRedirect('/viewparties');
        $this->assertSame(EditConflictException::TITLE, session('swal')['title']);
        $this->assertSame('EG Party', DB::table('tbl_party')->where('id', $party)->value('party_name'));

        // an opening change is a different form: it does not make the party form stale
        $fresh = EditGuard::token('party', $party);
        DB::table('tbl_party')->where('id', $party)->update(['currency_opening_balance' => 99]);
        EditGuard::guard('party', $party, $fresh, $this->sara->userid);
        $this->expectException(EditConflictException::class);
        EditGuard::guard('party_opening', $party, $data['_edit_tokens']['party_opening'], $this->sara->userid);
    }

    public function test_every_classic_edit_page_renders_a_token(): void
    {
        $this->actingAs($this->ali);
        $pages = [];
        foreach (array_keys(EditGuardRules::EXTRA + ClosingDateRules::FORMS) as $path) {
            $rule = EditGuardRules::rule($path);
            if ($rule === null || isset($rule['ids']) || str_contains($path, '/') || ($rule['id'] ?? '') !== 'query:id') {
                continue; // modals / ajax / the barcode list have their own tests
            }
            $spec = EditGuard::DOCS[$rule['doc']];
            $id = (int) DB::table($spec['table'])->orderByDesc($spec['key'] ?? 'id')
                ->when($path === 'postmetalrevaluation', fn ($q) => $q->where('status', 'draft')) // only a draft can be posted
                ->value($spec['key'] ?? 'id');
            if ($id <= 0) {
                continue;
            }
            $pages[] = $path;
            // a revaluation draft is posted from its view page
            $html = $this->get('/'.($path === 'postmetalrevaluation' ? 'viewmetalrevaluation' : $path).'?id='.$id)->getContent();
            $token = $this->tokenIn($html);
            $this->assertNotNull($token, "/{$path} has no edit token");
            $this->assertSame($rule['doc'], EditGuard::parse($token)['doc'] ?? null, "/{$path} renders a token of its document");
        }
        $this->assertNotEmpty($pages);
    }

    public function test_the_second_filament_save_halts_and_changes_nothing(): void
    {
        $id = $this->journal();

        $this->actingAs($this->ali);
        $ali = Livewire::test(EditJournal::class, ['record' => $id]);
        $this->assertNotEmpty($ali->get('editToken'));

        $this->assertFalse($ali->get('editLocked'));

        // Sara opens it too: read-only for her, the subheading names Ali
        $this->actingAs($this->sara);
        $sara = Livewire::test(EditJournal::class, ['record' => $id])->assertSee('This journal is opened by');
        $this->assertTrue($sara->get('editLocked'));

        // a save of the read-only page is refused
        $sara->call('save')->assertNotified(EditConflictException::TITLE);
        EditGuard::releaseLocks();

        // Ali saves
        $this->actingAs($this->ali);
        $ali->fillForm(['memo' => 'EG Filament Ali'])->call('save')->assertHasNoFormErrors()->assertNotNotified(EditConflictException::TITLE);
        $this->assertSame('EG Filament Ali', DB::table('tbl_journal')->where('id', $id)->value('memo'));
        EditGuard::releaseLocks();

        // Ali leaves the page; Sara's open page stays read-only (nothing checks in the background) until she reloads
        EditGuard::leave('journal', $id, $this->ali->userid);
        $this->actingAs($this->sara);
        $this->assertTrue($sara->get('editLocked'));
        $reloaded = Livewire::test(EditJournal::class, ['record' => $id]);
        $this->assertFalse($reloaded->get('editLocked'));
        $reloaded->fillForm(['memo' => 'EG Filament Sara'])->call('save')->assertNotNotified(EditConflictException::TITLE);
        $this->assertSame('EG Filament Sara', DB::table('tbl_journal')->where('id', $id)->value('memo'));
    }

    /** (Filament cannot even rehydrate an edit page whose record was deleted, so nothing is saved there either.) */
    public function test_saving_a_deleted_document_is_refused(): void
    {
        $id = $this->journal();
        $token = EditGuard::token('journal', $id);
        DB::table('tbl_journal')->where('id', $id)->delete();

        try {
            EditGuard::guard('journal', $id, $token, $this->sara->userid);
            $this->fail('a deleted journal was not refused');
        } catch (EditConflictException $e) {
            $this->assertStringContainsString('Journal #'.$id.' was deleted', $e->getMessage());
        }
    }

    public function test_every_filament_edit_page_opens_with_a_token(): void
    {
        $this->actingAs($this->ali);
        $opened = [];
        foreach (glob(app_path('Filament/Resources/*/*Resource.php')) as $file) {
            $resource = 'App\\Filament\\Resources\\'.basename(dirname($file)).'\\'.basename($file, '.php');
            if (! class_exists($resource) || ! isset($resource::getPages()['edit'])) {
                continue;
            }
            $page = $resource::getPages()['edit']->getPage();
            $this->assertContains(GuardsEditConflict::class, class_uses_recursive($page), "{$page} has no GuardsEditConflict");

            // the latest records; a locked one (a bill with sold pieces) sends the user back to the list
            $model = new ($resource::getModel());
            $ids = $model->newQuery()->orderByDesc($model->getKeyName())->limit(5)->pluck($model->getKeyName());
            if ($ids->isEmpty()) {
                continue;
            }
            $tokens = $ids->map(fn ($id) => Livewire::test($page, ['record' => $id])->get('editToken'))->filter();
            $this->assertNotEmpty($tokens, "{$page} took no token");
            $opened[] = $page;
        }
        $this->assertNotEmpty($opened);
    }

    /** The development database has no record of some documents, so check the views themselves too. */
    public function test_every_classic_edit_view_and_modal_has_the_component(): void
    {
        $views = array_merge(glob(resource_path('views/pages/edit*.blade.php')), glob(resource_path('views/modals/modaledit*.blade.php')));
        $this->assertNotEmpty($views);
        foreach ($views as $view) {
            $this->assertStringContainsString('<x-edit-guard doc="', file_get_contents($view), basename($view).' has no <x-edit-guard>');
        }
    }
}
