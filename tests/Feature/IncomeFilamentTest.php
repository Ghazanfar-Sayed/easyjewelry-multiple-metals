<?php

namespace Tests\Feature;

use App\Filament\Resources\Incomes\IncomeResource;
use App\Filament\Resources\Incomes\Pages\CreateIncome;
use App\Filament\Resources\Incomes\Pages\EditIncome;
use App\Filament\Resources\Incomes\Pages\ListIncomes;
use App\Filament\Resources\Incomes\Pages\ViewIncome;
use App\Filament\Resources\Invoices\Widgets\PartyBalance;
use App\Models\IncomeMain;
use App\Models\User;
use App\Support\BalanceCache;
use App\Support\IncomeDocument;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Income Debit / Credit in the panel (App\Filament\Resources\Incomes): the list, Enter / Edit Income
 * saving through IncomeDocument::save() (VAT and totals from the server), View with Print, Delete.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/IncomeFilamentTest.php
 */
class IncomeFilamentTest extends TestCase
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
        DB::table('tbl_config')->where('id', 1)->update(['amount_accuracy' => 2]);

        $this->actingAs(User::where('role', 1)->firstOrFail());
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->branch = $this->row('tbl_branch', ['name' => 'INCF Test Branch']);
        $this->customer = $this->row('tbl_party', ['party_name' => 'INCF Customer', 'type' => 1, 'contact_number' => 'INCF-'.uniqid(), 'currency' => 1, 'branch' => $this->branch]);
        $this->income = $this->row('tbl_account', ['name' => 'INCF Commission', 'type' => 4, 'parentcategory' => 4, 'currency' => 1, 'branch' => $this->branch]);
        $this->expense = $this->row('tbl_account', ['name' => 'INCF Rent', 'type' => 2, 'parentcategory' => 2, 'currency' => 1, 'branch' => $this->branch]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();

        parent::tearDown();
    }

    public function test_the_list_shows_the_documents_with_their_direction(): void
    {
        $debit = $this->document(IncomeDocument::DEBIT_PARTY, 'INCF-LIST-D');
        $credit = $this->document(IncomeDocument::CREDIT_PARTY, 'INCF-LIST-C');

        Livewire::test(ListIncomes::class)
            ->assertOk()
            ->assertCanSeeTableRecords(IncomeMain::query()->whereIn('id', [$debit, $credit])->get())
            ->assertSee(IncomeDocument::number($debit))
            ->assertSee('Debit party')
            ->assertSee('Credit party')
            ->assertSee('INCF Customer');

        $this->get(IncomeResource::getUrl('index'))->assertOk();
    }

    public function test_enter_income_stores_the_totals_the_server_computes(): void
    {
        $page = Livewire::test(CreateIncome::class)
            ->set('data.branch', $this->branch)
            ->set('data.party', $this->customer)
            ->set('data.reference', 'INCF-NEW')
            ->set('data.lines', [
                'a' => ['account' => $this->income, 'memo' => 'Valuation fee', 'subtotal' => 1000, 'vat_code' => 'SR'],
                'b' => ['account' => $this->income, 'memo' => 'Storage', 'subtotal' => 200.5, 'vat_code' => 'ZR'],
            ])
            ->assertSet('data.vat', '50.00')
            ->assertSet('data.total', '1250.50')
            // what the screen shows is never saved: the server computes it again
            ->set('data.total', '1.00')
            ->call('create')
            ->assertHasNoErrors();

        $main = DB::table(IncomeDocument::MAIN_TABLE)->where('reference', 'INCF-NEW')->first();
        $this->assertNotNull($main);
        $page->assertRedirect(IncomeResource::getUrl('view', ['record' => $main->id]));
        $this->assertSame([IncomeDocument::DEBIT_PARTY, $this->customer, $this->branch], [(int) $main->direction, (int) $main->party, (int) $main->branch]);
        $this->assertEqualsWithDelta(1200.50, (float) $main->subtotal, 0.001);
        $this->assertEqualsWithDelta(50.00, (float) $main->vat, 0.001);
        $this->assertEqualsWithDelta(1250.50, (float) $main->total, 0.001);
        $this->assertSame(['SR', 'ZR'], IncomeDocument::lines((int) $main->id)->pluck('vat_code')->all());
    }

    public function test_enter_income_refuses_a_non_income_account_or_a_zero_amount(): void
    {
        $count = DB::table(IncomeDocument::MAIN_TABLE)->count();

        Livewire::test(CreateIncome::class)
            ->set('data.branch', $this->branch)
            ->set('data.party', $this->customer)
            // an expense account is not in the line's list
            ->set('data.lines', ['a' => ['account' => $this->expense, 'memo' => '', 'subtotal' => 100, 'vat_code' => 'SR']])
            ->call('create')
            ->assertHasErrors(['data.lines.a.account'])
            // IncomeDocument::error() on the server: an amount above zero
            ->set('data.lines', ['a' => ['account' => $this->income, 'memo' => '', 'subtotal' => 0, 'vat_code' => 'SR']])
            ->call('create')
            ->assertNotified('Please try again !');

        $this->assertSame($count, DB::table(IncomeDocument::MAIN_TABLE)->count(), 'nothing was saved');
    }

    public function test_edit_switches_the_document_to_credit_party(): void
    {
        $id = $this->document(IncomeDocument::DEBIT_PARTY, 'INCF-EDIT');

        Livewire::test(EditIncome::class, ['record' => $id])
            ->assertFormSet(['direction' => IncomeDocument::DEBIT_PARTY, 'party' => $this->customer, 'reference' => 'INCF-EDIT'])
            ->set('data.direction', IncomeDocument::CREDIT_PARTY)
            ->set('data.lines', ['a' => ['account' => $this->income, 'memo' => 'Rebate', 'subtotal' => 400, 'vat_code' => 'SR']])
            ->call('save')
            ->assertHasNoErrors();

        $main = IncomeDocument::find($id);
        $this->assertSame(IncomeDocument::CREDIT_PARTY, (int) $main->direction);
        $this->assertSame($this->branch, (int) $main->branch, 'an edit keeps the branch');
        $this->assertEqualsWithDelta(420.00, (float) $main->total, 0.001);
        $this->assertNotNull($main->edited_at);
        $this->assertSame(['Rebate'], IncomeDocument::lines($id)->pluck('memo')->all());
    }

    /** The party balance widget of the other documents, following the party select; the stored party on edit and view. */
    public function test_the_pages_show_the_balance_of_the_chosen_party(): void
    {
        $create = Livewire::withQueryParams(['branch' => $this->branch])->test(CreateIncome::class)
            ->assertSeeLivewire(PartyBalance::class);
        $this->assertSame(['party' => null, 'role' => 'party'], $create->instance()->getWidgetData());

        $create->set('data.party', $this->customer);
        $this->assertSame($this->customer, $create->instance()->getWidgetData()['party']);

        $id = $this->document(IncomeDocument::DEBIT_PARTY, 'INCF-BAL');

        $edit = Livewire::test(EditIncome::class, ['record' => $id])->assertSeeLivewire(PartyBalance::class);
        $this->assertSame(['party' => $this->customer, 'role' => 'party'], $edit->instance()->getWidgetData());

        $view = Livewire::test(ViewIncome::class, ['record' => $id])->assertSeeLivewire(PartyBalance::class);
        $this->assertSame(['party' => $this->customer, 'role' => 'party'], $view->instance()->getWidgetData());
    }

    public function test_view_shows_the_document_with_its_print(): void
    {
        $id = $this->document(IncomeDocument::CREDIT_PARTY, 'INCF-VIEW');

        Livewire::test(ViewIncome::class, ['record' => $id])
            ->assertOk()
            ->assertSee('Tax Credit Note')
            ->assertSee('INCF Commission')
            ->assertActionVisible('print')
            ->assertActionHasUrl('print', route('admin.print.income', ['id' => $id]))
            ->assertActionShouldOpenUrlInNewTab('print');
    }

    public function test_delete_removes_the_document_and_its_lines(): void
    {
        $id = $this->document(IncomeDocument::DEBIT_PARTY, 'INCF-DEL');

        Livewire::test(ListIncomes::class)
            ->callTableAction('delete', IncomeMain::query()->findOrFail($id), data: ['void_reason' => 'Entered twice'])
            ->assertNotified();

        $this->assertNull(IncomeDocument::find($id));
        $this->assertCount(0, IncomeDocument::lines($id));
    }

    private function document(int $direction, string $reference): int
    {
        return IncomeDocument::save([
            'date' => date('Y-m-d'), 'party' => $this->customer, 'direction' => $direction, 'currency' => 1,
            'exchangerate' => 1, 'reference' => $reference, 'memo' => '', 'branch' => $this->branch,
        ], [['account' => $this->income, 'memo' => 'Fee', 'subtotal' => 100, 'vat_code' => 'SR']], (int) auth()->id());
    }
}
