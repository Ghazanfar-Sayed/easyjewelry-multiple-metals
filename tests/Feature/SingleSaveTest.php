<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Support\FormOnce;
use App\Support\FormOnceRules;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Every Classic create form of App\Support\FormOnceRules is saved once per opened form
 * (App\Http\Middleware\EnsureSingleSave): a double click on Save posted it twice and both posts were
 * saved. The Enter Bill pages have their own cases in FormOnceTest.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/SingleSaveTest.php
 */
class SingleSaveTest extends TestCase
{
    use InsertsLegacyRows;

    private int $home;

    private int $other;

    private int $item;

    private int $party;

    private int $salesman;

    private int $till;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        config(['cache.default' => 'array']);
        FormOnce::$waitMs = 20000;

        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->actingAs(User::where('role', Role::ADMIN)->firstOrFail());

        $this->home = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        DB::table('tbl_invoice_number')->update(['branch_'.$this->home => (int) DB::table('tbl_invoice')->max('id') + 1]);
        $this->other = $this->row('tbl_branch', ['name' => 'SS Other Branch']);
        $this->item = $this->row('tbl_item', ['karat' => '22K', 'item_code' => 'SS-RING', 'description' => 'SS ring', 'standard_purity' => 916, 'actual_purity' => 916, 'barcodeable' => 1, 'taxable' => 1]);
        $this->party = (int) DB::table('tbl_party')->where('branch', $this->home)->where('currency', 1)->orderBy('id')->value('id');
        $this->salesman = $this->row('tbl_salesman', ['name' => 'SS Salesman', 'branch' => $this->home, 'active' => 1]);
        $this->till = $this->row('tbl_account', ['name' => 'SS Till', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->home]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        FormOnce::$waitMs = 20000;

        parent::tearDown();
    }

    private function barcode(string $code, int $branch): int
    {
        return $this->row('tbl_item_barcode', [
            'item_id' => $this->item, 'barcode' => $code, 'in_type' => 4, 'in_ref_id' => 1, 'gweight' => 10, 'pweight' => 9.16, 'purity' => 916,
            'branch' => $branch, 'available' => 0, 'layaway' => 0, 'soldtoshopify' => 0, 'description' => 'SS ring', 'remarks' => '',
            'location' => 0, 'gweighttag' => 0, 'unitmaking' => 3,
        ]);
    }

    private function invoice(int $barcode, ?string $token, array $extra = []): array
    {
        return $extra + array_filter([FormOnce::FIELD => $token]) + [
            'savecreateinvoice' => '', 'createinvoicebranch' => $this->home, 'date' => date('d/m/Y'), 'party' => $this->party, 'currency' => 1,
            'invoicetype' => 1, 'invoicehedgetype' => 2, 'invoicetax' => 2, 'invoiceterm' => 1, 'invoicesalesman' => $this->salesman,
            'item_id' => [$this->item], 'productdetailsid' => [$barcode], 'productbarcodeable' => [1],
            'productdesc' => ['SS ring'], 'productpurity' => [916], 'productqty' => [1],
            'productgweight' => [10], 'productpweight' => [9.16], 'productunitmaking' => [0],
            'producttotalmaking' => [0], 'productsubtotal' => [100], 'productvat' => [0],
            'producttotal' => [100], 'totalamountshow' => 100, 'subtotalamountshow' => 100,
        ];
    }

    private function receipt(?string $token): array
    {
        return array_filter([FormOnce::FIELD => $token]) + [
            'saveentertransaction' => 1, 'type' => 2, 'method' => 1, 'date' => date('d/m/Y'),
            'party' => $this->party, 'currency' => 1, 'bank_account' => $this->till, 'amount' => 250, 'memo' => 'SS receipt',
            'entertransactioncbranch' => $this->home, 'transactionrefnumber' => '', 'chequenumber' => '', 'chequedate' => '',
        ];
    }

    private function journal(?string $token): array
    {
        return array_filter([FormOnce::FIELD => $token]) + [
            'saveenterjournal' => 1, 'date' => date('d/m/Y'), 'from_account' => (string) $this->till, 'to_account' => 'P-'.$this->party,
            'currency' => 1, 'exchangerateenterjournal' => 1, 'memo' => 'SS journal', 'amount' => 75, 'enterjournalbranch' => $this->home,
        ];
    }

    private function invoices(): array
    {
        return DB::table('tbl_invoice')->where('party', $this->party)->where('salesman', $this->salesman)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    // ------------------------------------------------------------------ the rules

    public function test_every_guarded_form_is_a_post_route_and_the_layout_knows_it(): void
    {
        $post = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => in_array('POST', $r->methods(), true))->map->uri()->all();
        foreach (array_keys(FormOnceRules::FORMS) as $path) {
            $this->assertContains($path, $post, $path);
        }

        $this->get('/entertransactionc?branch='.$this->home)->assertOk()
            ->assertSee("data('ejSaving')", false)
            ->assertSee('"modals\/modaladdparty"', false);
    }

    // ------------------------------------------------------------------ invoices

    public function test_a_second_post_of_the_same_invoice_saves_nothing(): void
    {
        $barcode = $this->barcode('SS-8801', $this->home);
        $token = (string) Str::uuid();

        $first = $this->post('/createinvoice?branch='.$this->home, $this->invoice($barcode, $token));
        $saved = $this->invoices();
        $this->assertCount(1, $saved);
        $first->assertRedirect('/invoice?id='.$saved[0]);

        $this->post('/createinvoice?branch='.$this->home, $this->invoice($barcode, $token))
            ->assertRedirect('/invoice?id='.$saved[0])
            ->assertSessionHas('swal', fn (array $swal) => $swal['title'] === 'Already saved' && str_starts_with($swal['text'], 'The invoice is saved'));

        $this->assertSame($saved, $this->invoices(), 'the second click saved the invoice again');
        $this->assertSame(1, DB::table('tbl_invoice_details')->where('item_details_id', $barcode)->count(), 'the piece was sold twice');
    }

    public function test_an_invoice_refused_by_the_page_can_be_posted_again(): void
    {
        // a barcode of another branch: the page asks first and saves nothing
        $there = $this->barcode('SS-8802', $this->other);
        $token = (string) Str::uuid();

        $this->from('/createinvoice?branch='.$this->home)->post('/createinvoice?branch='.$this->home, $this->invoice($there, $token))
            ->assertSessionHas('swal.title', 'Not saved');
        $this->assertSame([], $this->invoices());

        // agreed: the same form saves
        $this->post('/createinvoice?branch='.$this->home, $this->invoice($there, $token, ['transferbarcodes' => 1]))->assertRedirect();
        $this->assertCount(1, $this->invoices());
    }

    // ------------------------------------------------------------------ money

    public function test_a_second_post_of_the_same_receipt_saves_nothing(): void
    {
        $token = (string) Str::uuid();

        $this->post('/entertransactionc?branch='.$this->home, $this->receipt($token))->assertRedirect();
        $id = (int) DB::table('tbl_transaction_currency')->where('memo', 'SS receipt')->value('id');

        $this->post('/entertransactionc?branch='.$this->home, $this->receipt($token))
            ->assertRedirect('/voucherc?id='.$id)
            ->assertSessionHas('swal.title', 'Already saved');

        $this->assertSame(1, DB::table('tbl_transaction_currency')->where('memo', 'SS receipt')->count());
    }

    public function test_a_second_post_of_the_same_journal_saves_nothing(): void
    {
        $token = (string) Str::uuid();

        $this->post('/enterjournal', $this->journal($token))->assertRedirect('/viewjournals');
        $this->post('/enterjournal', $this->journal($token))->assertRedirect('/viewjournals')->assertSessionHas('swal.title', 'Already saved');

        $this->assertSame(1, DB::table('tbl_journal')->where('memo', 'SS journal')->count());
    }

    public function test_two_opened_forms_save_two_documents(): void
    {
        $this->post('/enterjournal', $this->journal((string) Str::uuid()));
        $this->post('/enterjournal', $this->journal((string) Str::uuid()));

        $this->assertSame(2, DB::table('tbl_journal')->where('memo', 'SS journal')->count());
    }

    public function test_a_form_opened_before_the_guard_saves_as_before(): void
    {
        $this->post('/enterjournal', $this->journal(null))->assertRedirect('/viewjournals');

        $this->assertSame(1, DB::table('tbl_journal')->where('memo', 'SS journal')->count());
    }

    public function test_a_post_that_saves_nothing_keeps_the_form_usable(): void
    {
        $token = (string) Str::uuid();

        // without its Save button's name the page writes nothing and goes back
        $this->from('/enterjournal')->post('/enterjournal', array_diff_key($this->journal($token), ['saveenterjournal' => 1]))->assertRedirect('/enterjournal');
        $this->post('/enterjournal', $this->journal($token))->assertRedirect('/viewjournals')->assertSessionMissing('swal');

        $this->assertSame(1, DB::table('tbl_journal')->where('memo', 'SS journal')->count());
    }

    public function test_an_ajax_post_is_not_guarded(): void
    {
        $token = (string) Str::uuid();

        $this->post('/enterjournal', $this->journal($token));
        $this->post('/enterjournal', $this->journal($token), ['X-Requested-With' => 'XMLHttpRequest']);

        $this->assertSame(2, DB::table('tbl_journal')->where('memo', 'SS journal')->count());
    }

    // ------------------------------------------------------------------ pop-ups

    public function test_a_second_post_of_the_same_pop_up_saves_nothing(): void
    {
        $token = (string) Str::uuid();
        $form = [FormOnce::FIELD => $token, 'dateaddreminder' => date('d/m/Y'), 'memoaddreminder' => 'SS reminder'];

        $this->from('/viewreminders')->post('/modals/modaladdreminder', $form)->assertRedirect('/viewreminders');
        $this->from('/viewreminders')->post('/modals/modaladdreminder', $form)
            ->assertRedirect('/viewreminders')
            ->assertSessionHas('swal', fn (array $swal) => $swal['title'] === 'Already saved' && str_starts_with($swal['text'], 'The reminder is saved'));

        $this->assertSame(1, DB::table('tbl_reminder')->where('memo', 'SS reminder')->count());
    }
}
