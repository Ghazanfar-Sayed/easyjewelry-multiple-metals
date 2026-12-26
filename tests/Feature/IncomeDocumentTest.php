<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\BalanceCache;
use App\Support\IncomeDocument;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Income Debit / Credit (App\Support\IncomeDocument): the Classic pages store the document with its
 * VAT and totals computed on the server, accept income-side accounts only, and the print is titled
 * Tax Invoice / Tax Credit Note when it carries VAT, Income Debit Note / Income Credit Note otherwise.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/IncomeDocumentTest.php
 */
class IncomeDocumentTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private int $customer;

    private int $income;

    private int $expense;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        DB::table('tbl_config')->where('id', 1)->update(['amount_accuracy' => 2, 'classic_ui' => 1]); // Classic pages need Settings > Classic UI on

        $this->actingAs(User::where('role', 1)->firstOrFail());

        $this->branch = $this->row('tbl_branch', ['name' => 'INC Test Branch']);
        $this->customer = $this->row('tbl_party', ['party_name' => 'INC Customer', 'type' => 1, 'contact_number' => 'INC-'.uniqid(), 'currency' => 1, 'branch' => $this->branch, 'trn' => '100123456700003']);
        $this->income = $this->row('tbl_account', ['name' => 'INC Commission', 'type' => 4, 'parentcategory' => 4, 'currency' => 1, 'branch' => $this->branch]);
        $this->expense = $this->row('tbl_account', ['name' => 'INC Rent', 'type' => 2, 'parentcategory' => 2, 'currency' => 1, 'branch' => $this->branch]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();

        parent::tearDown();
    }

    public function test_a_debit_document_stores_server_computed_vat_and_totals(): void
    {
        // the party balance block of Enter Bill / Currency Transactions, filled by ajaxgetpartybal on party change
        $this->get('/enterincome?branch='.$this->branch)->assertOk()->assertSee('INC Commission')
            ->assertSee('id="metalbalancepartybalance"', false)->assertSee('ajax/ajaxgetpartybal', false);
        $this->assertSame([$this->income], array_keys(IncomeDocument::accountOptions($this->branch)), 'a line offers income-side accounts only');

        // the posted footer totals are ignored: the VAT and totals come from the lines
        $id = $this->save([
            'account' => [$this->income, $this->income],
            'memoi' => ['Valuation fee', 'Storage'],
            'amount' => ['1000', '200.50'],
            'vat_code' => ['SR', 'ZR'],
            'subtotal' => 1, 'vat' => 999, 'total' => 1,
        ]);

        $main = IncomeDocument::find($id);
        $this->assertSame([IncomeDocument::DEBIT_PARTY, $this->customer], [(int) $main->direction, (int) $main->party]);
        $this->assertEqualsWithDelta(1200.50, (float) $main->subtotal, 0.001);
        $this->assertEqualsWithDelta(50.00, (float) $main->vat, 0.001);
        $this->assertEqualsWithDelta(1250.50, (float) $main->total, 0.001);

        $lines = IncomeDocument::lines($id);
        $this->assertSame(['SR', 'ZR'], $lines->pluck('vat_code')->all());
        $this->assertEqualsWithDelta(5.0, (float) $lines[0]->vat_rate, 0.001);
        $this->assertEqualsWithDelta(50.0, (float) $lines[0]->vat, 0.001);
        $this->assertEqualsWithDelta(1050.0, (float) $lines[0]->total, 0.001);
        $this->assertEqualsWithDelta(0.0, (float) $lines[1]->vat, 0.001);
        $this->assertSame('Valuation fee', $lines[0]->memo);

        $this->get('/viewincomes')->assertOk()->assertSee('INC-'.$id)->assertSee('INC Customer');
        $this->get('/viewincome?id='.$id)->assertOk()->assertSee('View Income')->assertSee('Print Tax Invoice');
        $this->get('/editincome?id='.$id)->assertOk()->assertSee('name="_edit_token"', false)->assertSee('id="currencybalancepartybalance"', false);
        $this->get('/incomeprint?id='.$id)->assertOk()->assertSee('Tax Invoice')->assertSee('فاتورة ضريبية')
            ->assertSee('100123456700003')->assertSee('1,250.50');
        $this->get(route('admin.print.income', $id))->assertOk()->assertSee('Tax Invoice');
    }

    public function test_a_credit_document_with_vat_is_a_tax_credit_note(): void
    {
        $id = $this->save(['direction' => IncomeDocument::CREDIT_PARTY, 'reference' => 'INV-77', 'amount' => ['400'], 'vat_code' => ['SR']]);

        $main = IncomeDocument::find($id);
        $this->assertSame(IncomeDocument::CREDIT_PARTY, (int) $main->direction);
        $this->assertSame('INV-77', $main->reference);
        $this->assertEqualsWithDelta(420.0, (float) $main->total, 0.001);
        $this->assertSame(-1, IncomeDocument::partySign($main->direction));

        $this->get('/incomeprint?id='.$id)->assertOk()->assertSee('Tax Credit Note')->assertSee('إشعار دائن ضريبي')->assertSee('INV-77');
    }

    public function test_a_document_without_vat_is_an_income_debit_note(): void
    {
        $id = $this->save(['amount' => ['300'], 'vat_code' => ['OS']]);

        $this->get('/incomeprint?id='.$id)->assertOk()->assertSee('Income Debit Note')->assertDontSee('Tax Invoice');
    }

    public function test_an_edit_replaces_the_lines_and_recomputes(): void
    {
        $id = $this->save([]);

        $this->post('/editincome?id='.$id, $this->form(['saveeditincome' => 'saveeditincome', 'amount' => ['2000'], 'vat_code' => ['SR']]))
            ->assertRedirect('/viewincome?id='.$id);

        $this->assertSame(1, IncomeDocument::lines($id)->count());
        $this->assertEqualsWithDelta(2100.0, (float) IncomeDocument::find($id)->total, 0.001);
    }

    public function test_a_non_income_account_and_a_missing_party_are_refused(): void
    {
        $count = DB::table(IncomeDocument::MAIN_TABLE)->count();

        $this->post('/enterincome?branch='.$this->branch, $this->form(['account' => [$this->expense]]))
            ->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'only Sales Income and Other Income accounts'));
        $this->post('/enterincome?branch='.$this->branch, $this->form(['party' => '']))
            ->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'Select the party'));

        $this->assertSame($count, DB::table(IncomeDocument::MAIN_TABLE)->count(), 'nothing was saved');
    }

    public function test_delete_removes_the_document_and_its_lines(): void
    {
        $id = $this->save([]);

        $this->post('/ajax/ajaxdelete', ['id' => $id, 'type' => 46, 'void_reason' => 'Entered twice'])->assertOk();

        $this->assertNull(IncomeDocument::find($id));
        $this->assertSame(0, IncomeDocument::lines($id)->count());
    }

    /** Post the Enter Income form and return the new document's id. */
    private function save(array $overrides): int
    {
        $before = (int) DB::table(IncomeDocument::MAIN_TABLE)->max('id');
        $this->post('/enterincome?branch='.$this->branch, $this->form($overrides))->assertRedirect();
        $id = (int) DB::table(IncomeDocument::MAIN_TABLE)->max('id');
        $this->assertGreaterThan($before, $id, 'the document was saved');

        return $id;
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
            'reference' => '',
            'memo' => 'INC test',
            'account' => [$this->income],
            'memoi' => [''],
            'amount' => ['1000'],
            'vat_code' => ['SR'],
        ], $overrides);
    }
}
