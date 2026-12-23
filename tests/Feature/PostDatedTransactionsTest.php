<?php

namespace Tests\Feature;

use App\Filament\Pages\Home;
use App\Filament\Pages\PostDatedTransactions as PostDatedPage;
use App\Filament\Resources\Journals\JournalResource;
use App\Models\Role;
use App\Models\User;
use App\Services\PostDatedTransactions;
use App\Support\Legacy;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The "Post Dated Transactions" tab next to Home and Insights (App\Services\PostDatedTransactions):
 * what counts as post dated, one row per document, permissions and branch, and both pages.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/PostDatedTransactionsTest.php
 */
class PostDatedTransactionsTest extends TestCase
{
    use InsertsLegacyRows;

    /** "Today" of every test: far ahead, so no document of the development database is post dated. */
    private const TODAY = '2031-03-10';

    private User $admin;

    private int $branch;

    private int $party;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        $this->travelTo(self::TODAY.' 10:00:00');
        config(['legacy.branch_limit' => 100]);
        DB::table('tbl_config')->where('id', 1)->update(['classic_ui' => 1, 'amount_accuracy' => 2, 'weight_accuracy' => 3]);

        $this->branch = $this->row('tbl_branch', ['name' => 'PD Test Branch']);
        $this->party = $this->partyIn($this->branch, 'PD Test Party', '0501');

        $this->admin = User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    private function partyIn(int $branch, string $name, string $contact): int
    {
        return $this->row('tbl_party', ['party_name' => $name, 'type' => 1, 'branch' => $branch, 'currency' => 1, 'contact_number' => $contact]);
    }

    /** A document of the test branch and party, entered by the administrator. */
    private function document(string $table, array $values): int
    {
        return $this->row($table, $values + ['branch' => $this->branch, 'creator' => (int) $this->admin->userid]);
    }

    private function payment(string $date, array $values = []): int
    {
        return $this->document('tbl_transaction_currency', $values + [
            'date' => $date, 'party' => $this->party, 'currency' => 1, 'type' => 2, 'method' => 1, 'amount' => 500, 'chequedate' => '1970-01-01',
        ]);
    }

    /** @return array<string, array<string, mixed>> the rows shown, keyed "src-id" */
    private function listed(array $input = []): array
    {
        $service = app(PostDatedTransactions::class);

        return $service->present($service->search(PostDatedTransactions::criteria($input))['rows']);
    }

    private function lowUser(string $pages, int $branch = 0): User
    {
        $role = Role::create(['name' => 'PD test role '.uniqid(), 'allowedurls' => $pages]);
        $name = 'pd.'.uniqid();

        return User::create([
            'username' => $name, 'useremail' => $name.'@example.test', 'password' => Hash::make('secret'),
            'role' => (int) $role->id, 'branch' => $branch, 'deleted' => 0, 'last_activity' => now(),
            'ipv4' => '', 'info' => '', 'notes' => '', 'color' => '', 'dppicid' => 0,
        ]);
    }

    // ------------------------------------------------------------------ what is post dated

    public function test_lists_documents_dated_after_today_the_soonest_first(): void
    {
        $this->payment('2031-03-09');
        $this->payment(self::TODAY);
        $later = $this->payment('2031-04-10');
        $tomorrow = $this->document('tbl_invoice', ['date' => '2031-03-11', 'party' => $this->party, 'currency' => 1, 'invoicetype' => 2, 'total' => 900]);

        $rows = $this->listed();

        $this->assertSame(['invoice-'.$tomorrow, 'currency_txn-'.$later], array_keys($rows));
        $this->assertSame('Tomorrow', $rows['invoice-'.$tomorrow]['due']);
        $this->assertSame('In 31 days', $rows['currency_txn-'.$later]['due']);
        $this->assertSame('500.00 AED', $rows['currency_txn-'.$later]['figure']);
    }

    public function test_only_a_pdc_is_listed_by_its_cheque_date(): void
    {
        $cheque = $this->payment('2031-03-01', ['method' => 6, 'chequedate' => '2031-05-01', 'chequenumber' => '000123']);
        $this->payment('2031-03-01', ['method' => 6, 'chequedate' => '2031-03-05']);
        // an ordinary cheque is never listed, whatever its dates
        $this->payment('2031-03-01', ['method' => 4, 'chequedate' => '2031-05-01']);
        $this->payment('2031-05-01', ['method' => 4]);
        $this->document('tbl_expense_main', ['date' => '2031-05-01', 'payment_mode' => 1, 'party' => $this->party, 'currency' => 1, 'total' => 20]);
        // a date left on a payment that is not a cheque means nothing
        $this->payment('2031-03-01', ['method' => 1, 'chequedate' => '2031-05-01']);

        $rows = $this->listed();

        $this->assertSame(['currency_txn-'.$cheque], array_keys($rows));
        $row = $rows['currency_txn-'.$cheque];
        $this->assertSame(['01/May/2031', '01/Mar/2031', '000123'], [$row['date_display'], $row['entry_date'], $row['cheque']]);
    }

    public function test_voided_documents_are_left_out(): void
    {
        foreach (['tbl_invoice', 'tbl_bill', 'tbl_sales_return', 'tbl_purchase_return'] as $table) {
            $this->document($table, ['date' => '2031-03-20', 'party' => $this->party, 'currency' => 1, 'voided_at' => '2031-03-10 09:00:00']);
        }

        $this->assertSame([], $this->listed());
    }

    public function test_a_journal_of_several_lines_is_one_row_with_its_total(): void
    {
        $account = $this->row('tbl_account', ['name' => 'PD Test Account', 'type' => 1, 'branch' => $this->branch, 'currency' => 1]);
        $line = ['date' => '2031-03-20', 'from_account' => $account, 'from_party' => 0, 'to_party' => 1, 'currency' => 1];
        $entry = $this->document('tbl_journal', $line + ['to_account' => $this->party, 'amount' => 100]);
        $second = $this->document('tbl_journal', $line + ['to_account' => $this->partyIn($this->branch, 'PD Second Party', '0502'), 'amount' => 50.5]);
        DB::table('tbl_journal')->whereIn('id', [$entry, $second])->update(['entry_no' => $entry]);

        $rows = $this->listed();

        $this->assertSame(['journal-'.$entry], array_keys($rows));
        $this->assertSame('150.50 AED', $rows['journal-'.$entry]['figure']);
        $this->assertSame('PD Test Account → PD Test Party 0501, PD Second Party 0502', $rows['journal-'.$entry]['party']);
        $this->assertSame(JournalResource::getUrl('view', ['record' => $entry]), PostDatedPage::documentUrl($rows['journal-'.$entry]));
    }

    public function test_a_fixing_and_premium_voucher_stands_for_the_fixing_and_journal_it_raised(): void
    {
        $voucher = $this->document('tbl_purchase_fixing', [
            'date' => '2031-03-20', 'party' => $this->party, 'currency' => 1, 'position' => 2, 'pure_weight' => 10, 'total' => 4000,
        ]);
        $this->document('tbl_fix_metal', ['date' => '2031-03-20', 'party' => $this->party, 'currency' => 1, 'purchase_fixing_id' => $voucher]);
        $this->document('tbl_journal', ['date' => '2031-03-20', 'currency' => 1, 'amount' => 5, 'purchase_fixing_id' => $voucher]);
        $fixing = $this->document('tbl_fix_metal', ['date' => '2031-03-21', 'party' => $this->party, 'currency' => 1]);

        $rows = $this->listed();

        $this->assertSame(['purchase_fixing-'.$voucher, 'fixing-'.$fixing], array_keys($rows));
        $this->assertSame('SFS-'.$voucher, $rows['purchase_fixing-'.$voucher]['document']);
        $this->assertSame('10.000 g · 4,000.00 AED', $rows['purchase_fixing-'.$voucher]['figure']);
    }

    // ------------------------------------------------------------------ filters, permissions, branch

    public function test_the_filters_narrow_the_list(): void
    {
        $other = $this->partyIn($this->branch, 'PD Other Party', '0502');
        $soon = $this->payment('2031-03-17');
        $late = $this->payment('2031-03-18', ['party' => $other]);
        $expense = $this->document('tbl_expense_main', ['date' => '2031-06-20', 'payment_mode' => 4, 'party' => $this->party, 'currency' => 1, 'total' => 20]);

        $this->assertSame(['currency_txn-'.$soon], array_keys($this->listed(['within' => '7'])));
        $this->assertSame(['currency_txn-'.$late], array_keys($this->listed(['party' => $other])));
        $this->assertSame(['cheque-'.$expense], array_keys($this->listed(['types' => ['cheque']])));
        $this->assertCount(3, $this->listed(['branch' => $this->branch]));
        $this->assertSame([], $this->listed(['branch' => $this->row('tbl_branch', ['name' => 'PD Empty Branch'])]));
    }

    public function test_a_role_sees_only_its_document_types_its_branch_and_its_own_documents(): void
    {
        $elsewhere = $this->row('tbl_branch', ['name' => 'PD Other Branch']);
        $user = $this->lowUser('viewinvoices.php', $this->branch);
        $invoice = ['date' => '2031-03-20', 'party' => $this->party, 'currency' => 1];
        $own = $this->document('tbl_invoice', $invoice + ['creator' => (int) $user->userid]);
        $this->document('tbl_invoice', $invoice);
        $this->document('tbl_invoice', $invoice + ['creator' => (int) $user->userid, 'branch' => $elsewhere]);
        $this->payment('2031-03-20', ['creator' => (int) $user->userid]);

        $this->actingAs($user);
        app()->forgetInstance(Legacy::class);

        // another branch asked for is ignored
        $this->assertSame(['invoice-'.$own], array_keys($this->listed(['branch' => $elsewhere])));
    }

    // ------------------------------------------------------------------ pages

    public function test_the_classic_tab_lists_them_and_escapes_what_users_typed(): void
    {
        $id = $this->payment('2031-03-20', ['memo' => '<script>alert(1)</script>']);

        $this->get('/home')->assertOk()->assertSee(url('/postdatedtransactions'));
        $this->get('/insights')->assertOk()->assertSee(url('/postdatedtransactions'));
        $this->get('/postdatedtransactions')->assertOk()
            ->assertSee(['Post Dated Transactions', '20/Mar/2031', 'In 10 days', 'PD Test Party', url('/viewtransactionc?id='.$id)])
            ->assertSee('<script>alert(1)</script>')
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_the_panel_tab_lists_them_and_its_filter_works(): void
    {
        $soon = $this->payment('2031-03-12');
        $late = $this->payment('2031-06-20');

        Livewire::test(Home::class)->assertOk()->assertSee(PostDatedPage::getUrl());
        Livewire::test(PostDatedPage::class)->assertOk()
            ->assertSee(['12/Mar/2031', 'In 2 days', '20/Jun/2031', '#'.$soon, '#'.$late])
            ->set('filters.within', '30')
            ->assertSee('12/Mar/2031')
            ->assertDontSee('20/Jun/2031');
    }

    public function test_a_role_without_any_document_type_gets_no_tab(): void
    {
        $this->actingAs($this->lowUser('dailyreport.php'));

        $this->assertFalse(PostDatedPage::canAccess());
        $this->get('/home')->assertOk()->assertDontSee(url('/postdatedtransactions'));
        $this->get('/postdatedtransactions')->assertForbidden();
    }

    public function test_the_classic_tab_goes_to_the_panel_when_the_classic_ui_is_off(): void
    {
        DB::table('tbl_config')->where('id', 1)->update(['classic_ui' => 0]);

        $this->get('/postdatedtransactions')->assertRedirect('/admin/post-dated-transactions');
    }
}
