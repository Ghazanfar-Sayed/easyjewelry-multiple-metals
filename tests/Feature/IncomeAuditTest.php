<?php

namespace Tests\Feature;

use App\Filament\Resources\IncomeAudits\IncomeAuditResource;
use App\Models\User;
use App\Services\IncomeAuditService;
use App\Support\BalanceCache;
use App\Support\IncomeDocument;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Income Audit Log (App\Services\IncomeAuditService): IncomeDocument::save() / delete() log Added / Edited /
 * Deleted for every UI, both print pages log Printed, and the Classic and panel pages show the events.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/IncomeAuditTest.php
 */
class IncomeAuditTest extends TestCase
{
    use InsertsLegacyRows;

    private User $admin;

    private int $branch;

    private int $customer;

    private int $income;

    private int $other;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        DB::table('tbl_config')->where('id', 1)->update(['amount_accuracy' => 2, 'classic_ui' => 1]); // Classic pages need Settings > Classic UI on

        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);

        $this->branch = $this->row('tbl_branch', ['name' => 'INCAUD Branch']);
        $this->customer = $this->row('tbl_party', ['party_name' => 'INCAUD Customer', 'type' => 1, 'contact_number' => 'INCAUD-'.uniqid(), 'currency' => 1, 'branch' => $this->branch]);
        $this->income = $this->row('tbl_account', ['name' => 'INCAUD Commission', 'type' => 4, 'parentcategory' => 4, 'currency' => 1, 'branch' => $this->branch]);
        $this->other = $this->row('tbl_account', ['name' => 'INCAUD Storage', 'type' => 4, 'parentcategory' => 4, 'currency' => 1, 'branch' => $this->branch]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();

        parent::tearDown();
    }

    public function test_add_edit_print_and_delete_are_logged_with_before_and_after(): void
    {
        $this->post('/enterincome?branch='.$this->branch, $this->form([]))->assertRedirect();
        $id = (int) DB::table(IncomeDocument::MAIN_TABLE)->max('id');

        // an edit without a change logs nothing
        $this->post('/editincome?id='.$id, $this->form(['saveeditincome' => 'saveeditincome']))->assertRedirect('/viewincome?id='.$id);
        $this->post('/editincome?id='.$id, $this->form(['saveeditincome' => 'saveeditincome', 'amount' => ['1500', '200'], 'account' => [$this->income, $this->other], 'memoi' => ['', 'Vault'], 'vat_code' => ['SR', 'ZR']]))
            ->assertRedirect('/viewincome?id='.$id);

        $this->get('/incomeprint?id='.$id)->assertOk();
        $this->get('/admin/print/income/'.$id)->assertOk();

        IncomeDocument::delete($id);

        $events = DB::table(IncomeAuditService::AUDIT_TABLE)->where('income_id', $id)->orderBy('id')->get();
        $this->assertSame(['Added', 'Edited', 'Printed', 'Printed', 'Deleted'], $events->pluck('action')->all());
        $this->assertSame([(int) $this->admin->userid], $events->pluck('user_id')->map(fn ($u) => (int) $u)->unique()->values()->all());
        $this->assertSame([$this->branch], $events->pluck('branch')->map(fn ($b) => (int) $b)->unique()->values()->all());
        $this->assertSame(IncomeDocument::number($id).' · INC-REF', $events[0]->reference);

        $edited = $events[1];
        $this->assertStringContainsString('INCAUD Storage', $edited->summary);
        $this->assertEqualsWithDelta(1050.0, (float) json_decode($edited->previous_json, true)['total'], 0.001, 'the snapshot before the edit');
        $this->assertEqualsWithDelta(1775.0, (float) json_decode($edited->snapshot_json, true)['total'], 0.001, '1500 + 75 VAT + 200 ZR');

        $deleted = json_decode($events[4]->snapshot_json, true);
        $this->assertCount(2, $deleted['lines'], 'the document as it was when it was deleted');
    }

    public function test_a_delete_through_the_list_is_logged(): void
    {
        $this->post('/enterincome?branch='.$this->branch, $this->form([]))->assertRedirect();
        $id = (int) DB::table(IncomeDocument::MAIN_TABLE)->max('id');

        $this->post('/ajax/ajaxdelete', ['id' => $id, 'type' => 46, 'void_reason' => 'Entered twice'])->assertOk();

        $this->assertSame(['Added', 'Deleted'], DB::table(IncomeAuditService::AUDIT_TABLE)->where('income_id', $id)->orderBy('id')->pluck('action')->all());
    }

    public function test_the_classic_and_panel_pages_show_the_events(): void
    {
        $this->post('/enterincome?branch='.$this->branch, $this->form([]))->assertRedirect();
        $id = (int) DB::table(IncomeDocument::MAIN_TABLE)->max('id');
        $this->post('/editincome?id='.$id, $this->form(['saveeditincome' => 'saveeditincome', 'amount' => ['2000']]))->assertRedirect();
        $edited = (int) DB::table(IncomeAuditService::AUDIT_TABLE)->where('income_id', $id)->where('action', 'Edited')->value('id');

        $this->get('/incomeaudit?income='.$id)->assertOk()->assertSee('Income Audit Log')->assertSee('INCAUD Customer');
        $this->get('/incomeauditdetail?id='.$edited)->assertOk()->assertSee('audit-old', false)->assertSee('audit-new', false);
        $this->get('/viewincome?id='.$id)->assertOk()->assertSee('/incomeaudit?income='.$id, false);
        $this->get('/viewincomes')->assertOk()->assertSee('/incomeaudit?income='.$id, false);

        $this->get(IncomeAuditResource::urlForDocument($id))->assertOk()->assertSee('INCAUD Customer');
        $this->get(IncomeAuditResource::getUrl('view', ['record' => $edited]))->assertOk()->assertSee('audit-old', false)->assertSee('audit-new', false);
    }

    /** A valid Enter Income form: one 1,000 line on the income account at the standard rate. */
    private function form(array $overrides): array
    {
        return array_merge([
            'saveenterincome' => '1',
            'enterincomebranch' => $this->branch,
            'date' => date('d/m/Y'),
            'party' => $this->customer,
            'direction' => IncomeDocument::DEBIT_PARTY,
            'currency' => 1,
            'exchangerate' => 1,
            'reference' => 'INC-REF',
            'memo' => 'INC audit test',
            'account' => [$this->income],
            'memoi' => [''],
            'amount' => ['1000'],
            'vat_code' => ['SR'],
        ], $overrides);
    }
}
