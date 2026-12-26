<?php

namespace Tests\Feature;

use App\Filament\Resources\BankTransfers\Pages\ListBankTransfers;
use App\Filament\Resources\BankTransfers\Pages\ViewBankTransfer;
use App\Filament\Resources\Expenses\Pages\ListExpenses;
use App\Filament\Resources\Expenses\Pages\ViewExpense;
use App\Models\BankTransfer;
use App\Models\ExpenseMain;
use App\Models\User;
use App\Services\SiteConfig;
use App\Support\ChequePayment;
use App\Support\LegacyAccess;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The printable cheque and bank transfer vouchers (port-era, App\Support\MoneyVoucher): the Classic
 * /chequeprint and /banktransferprint and the panel's /admin/print/cheque and /admin/print/bank-transfer
 * print the same sheet, record a 'Printed' audit, are linked from every row of the lists, and refuse a user
 * without the print permission or printing somebody else's document:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/MoneyVoucherPrintTest.php
 */
class MoneyVoucherPrintTest extends TestCase
{
    use InsertsLegacyRows;

    private User $admin;

    private int $branch;

    private int $bank;

    private int $usdBank;

    private int $charged;

    private string $tag;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);
        DB::table('tbl_config')->where('id', 1)->update(['amount_accuracy' => 2, 'classic_ui' => 1]); // Classic pages need Settings > Classic UI on
        app(SiteConfig::class)->refresh();

        $this->branch = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        $this->tag = 'MVT'.random_int(100000, 999999);
        $usd = $this->row('tbl_currency', ['currency_abbreviation' => 'MVU', 'exchange_rate' => 3.674]);
        $this->bank = $this->row('tbl_account', ['name' => $this->tag.' Bank', 'type' => 1, 'currency' => 1, 'branch' => $this->branch]);
        $this->usdBank = $this->row('tbl_account', ['name' => $this->tag.' Dollars', 'type' => 1, 'currency' => $usd, 'branch' => $this->branch]);
        $this->charged = $this->row('tbl_account', ['name' => $this->tag.' Rent', 'type' => 1, 'currency' => 1, 'branch' => $this->branch]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    private function cheque(array $values = []): int
    {
        $id = $this->row('tbl_expense_main', $values + ['date' => date('Y-m-d'), 'expense_account' => $this->bank, 'party' => 0, 'currency' => 1, 'exchangerate' => 1,
            'memo' => $this->tag.' memo', 'subtotal' => 1000, 'vat' => 50, 'total' => 1050, 'creator' => (int) $this->admin->userid, 'branch' => $this->branch]);
        $this->row('tbl_expense', ['expense_id' => $id, 'date' => date('Y-m-d'), 'expense_account' => $this->bank, 'bank_account' => $this->charged,
            'memo' => $this->tag.' line', 'subtotal' => 1000, 'vat' => 50, 'total' => 1050]);

        return $id;
    }

    private function transfer(array $values = []): int
    {
        return $this->row('tbl_bank_transfer', $values + ['date' => date('Y-m-d'), 'from_bank_account' => $this->usdBank, 'amount' => 1000, 'to_bank_account' => $this->bank,
            'exchangerate' => 3.5, 'to_amount' => 3500, 'memo' => $this->tag.' move', 'creator' => (int) $this->admin->userid, 'branch' => 0]);
    }

    private function userWith(array $permissions): User
    {
        $role = $this->row('tbl_role', ['name' => 'MVT role '.uniqid(), 'allowedurls' => 'viewexpense.php,viewexpenses.php,viewtransferbt.php,viewtransfersbt.php,chequeprint.php,banktransferprint.php']);
        foreach ($permissions as $permission) {
            DB::table('tbl_role_permission')->insert(['role_id' => $role, 'permission' => $permission]);
        }
        $id = $this->row('tbl_user', ['username' => 'mvt'.uniqid(), 'useremail' => uniqid('mvt').'@example.test', 'password' => bcrypt('x'),
            'branch' => 0, 'role' => $role, 'color' => '', 'deleted' => 0, 'dppicid' => 0, 'ipv4' => '', 'info' => '', 'notes' => '', 'last_activity' => now()]);
        LegacyAccess::flush();

        return User::where('userid', $id)->firstOrFail();
    }

    public function test_a_cheque_prints_from_both_uis_and_is_audited(): void
    {
        $id = $this->cheque();

        foreach ([url('/chequeprint?id='.$id), route('admin.print.cheque', $id)] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('Cheque Voucher')->assertSee('CHQ-'.$id)
                ->assertSee($this->tag.' Bank')->assertSee($this->tag.' Rent')->assertSee($this->tag.' line')->assertSee($this->tag.' memo')
                ->assertSee('1,000.00')->assertSee('50.00')->assertSee('1,050.00')->assertSee('One thousand fifty')
                ->assertSee('Customer Signature')->assertSee('Authorized Signatory');
        }
        $this->assertSame(2, DB::table('tbl_cheque_audit')->where(['cheque_id' => $id, 'action' => 'Printed'])->count());
    }

    public function test_a_cheque_paid_from_a_party_prints_the_party_and_no_bank(): void
    {
        $party = $this->row('tbl_party', ['party_name' => $this->tag.' Supplier']);
        $id = $this->cheque(['payment_mode' => ChequePayment::CASH, 'expense_account' => 0, 'party' => $party]);

        $this->get('/chequeprint?id='.$id)->assertOk()
            ->assertSeeInOrder(['Paid From', 'Party > '.$this->tag.' Supplier'])->assertDontSee($this->tag.' Bank');
    }

    public function test_a_transfer_between_currencies_prints_its_own_rate_from_both_uis_and_is_audited(): void
    {
        $id = $this->transfer();

        foreach ([url('/banktransferprint?id='.$id), route('admin.print.bank-transfer', $id)] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('Bank Transfer Voucher')->assertSee('BT-'.$id)
                ->assertSee($this->tag.' Dollars')->assertSee($this->tag.' Bank')->assertSee($this->tag.' move')
                ->assertSee('1,000.00 MVU')->assertSee('3,500.00 ')->assertSee('Exchange Rate')->assertSee('3.5')
                ->assertSee('One thousand MVU')
                ->assertSee('Customer Signature')->assertSee('Authorized Signatory');
        }
        $this->assertSame(2, DB::table('tbl_bank_transfer_audit')->where(['bank_transfer_id' => $id, 'action' => 'Printed'])->count());
    }

    public function test_every_row_of_the_lists_and_the_view_pages_print(): void
    {
        $cheque = $this->cheque();
        $transfer = $this->transfer();

        foreach (['/viewexpenses?fromdate=&todate=', '/viewexpense?id='.$cheque] as $page) {
            $this->get($page)->assertOk()->assertSee('href="'.url('/chequeprint?id='.$cheque).'"', false);
        }
        foreach (['/viewtransfersbt', '/viewtransferbt?id='.$transfer] as $page) {
            $this->get($page)->assertOk()->assertSee('href="'.url('/banktransferprint?id='.$transfer).'"', false);
        }

        Livewire::test(ListExpenses::class)->assertTableActionHasUrl('print', route('admin.print.cheque', $cheque), ExpenseMain::findOrFail($cheque));
        Livewire::test(ListBankTransfers::class)->assertTableActionHasUrl('print', route('admin.print.bank-transfer', $transfer), BankTransfer::findOrFail($transfer));
        Livewire::test(ViewExpense::class, ['record' => $cheque])->assertActionHasUrl('print', route('admin.print.cheque', $cheque));
        Livewire::test(ViewBankTransfer::class, ['record' => $transfer])->assertActionHasUrl('print', route('admin.print.bank-transfer', $transfer));
    }

    public function test_a_role_needs_the_print_permission_and_its_own_document(): void
    {
        $user = $this->userWith(['cheque.view', 'bank_transfer.view', 'cheque.print', 'bank_transfer.print']);
        $viewer = $this->userWith(['cheque.view', 'bank_transfer.view', 'documents.all_users']);
        $documents = [
            ['/chequeprint', 'admin.print.cheque', ListExpenses::class, ExpenseMain::class, $this->cheque(['creator' => (int) $user->userid]), $this->cheque()],
            ['/banktransferprint', 'admin.print.bank-transfer', ListBankTransfers::class, BankTransfer::class, $this->transfer(['creator' => (int) $user->userid]), $this->transfer()],
        ];

        foreach ($documents as [$classic, $route, $list, $model, $own, $other]) {
            $this->actingAs($user);
            $this->get($classic.'?id='.$own)->assertOk();
            $this->get(route($route, $own))->assertOk();
            $this->get($classic.'?id='.$other)->assertRedirect('/');
            $this->get(route($route, $other))->assertRedirect('/admin');
            Livewire::test($list)
                ->assertTableActionVisible('print', $model::findOrFail($own))
                ->assertTableActionHidden('print', $model::findOrFail($other));

            // without the print permission nobody's
            $this->actingAs($viewer);
            $this->get($classic.'?id='.$own)->assertRedirect('/');
            $this->get(route($route, $own))->assertRedirect('/admin');
            Livewire::test($list)->assertTableActionHidden('print', $model::findOrFail($own));
        }
    }

    public function test_a_missing_document_404s_and_a_missing_id_redirects(): void
    {
        foreach ([['/chequeprint', 'admin.print.cheque'], ['/banktransferprint', 'admin.print.bank-transfer']] as [$classic, $route]) {
            $this->get($classic.'?id=99999999')->assertNotFound();
            $this->get(route($route, 99999999))->assertNotFound();
            $this->get($classic)->assertRedirect('/');
        }
    }
}
