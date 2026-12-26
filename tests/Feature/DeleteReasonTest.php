<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\VoidedDocuments;
use App\Filament\Resources\Expenses\Pages\ListExpenses;
use App\Filament\Resources\Incomes\Pages\ListIncomes;
use App\Filament\Resources\Loans\Pages\ListLoans;
use App\Models\ExpenseMain;
use App\Models\IncomeMain;
use App\Models\Loan;
use App\Models\MetalRevaluation;
use App\Models\User;
use App\Services\Deletion\LegacyDeleter;
use App\Services\SiteConfig;
use App\Support\ClosingDateRules;
use App\Support\DeletedTransaction;
use App\Support\VoidRegister;
use Filament\Facades\Filament;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * No transaction is deleted without a reason (user request, 2026-12-26), in both UIs: the server refuses
 * it, and the reason is kept in the audit log and in the register of voided and deleted transactions
 * (App\Support\DeletedTransaction).
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/DeleteReasonTest.php
 */
class DeleteReasonTest extends TestCase
{
    use InsertsLegacyRows;

    private User $admin;

    private int $customer;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->admin = User::where('role', 1)->firstOrFail();
        DB::table('tbl_config')->update(['classic_ui' => 1, 'closing_date' => null]);
        app(SiteConfig::class)->refresh();
        $this->customer = $this->row('tbl_party', ['party_name' => 'Reason Customer', 'type' => 1, 'contact_number' => '0512', 'currency' => 1, 'branch' => 1]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        VoidRegister::setReason(null);
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    /** A transaction of an ajaxdelete type; the id its delete is asked with. */
    private function transaction(int $type): int
    {
        $own = ['date' => '2033-05-02', 'party' => $this->customer, 'branch' => 1, 'creator' => $this->admin->userid];

        return match ($type) {
            10, 24 => $this->row('tbl_transaction_currency', ['type' => 1, 'amount' => 125, 'currency' => 1, 'method' => 1] + $own),
            11 => $this->row('tbl_transaction_metal_main', ['transactionrefnumber' => 'REF-11', 'type' => 1] + $own),
            12 => $this->row('tbl_transfer_metal', ['date' => '2033-05-02', 'type' => 3, 'from_branch' => 1, 'to_branch' => 1, 'gweight' => 12.5, 'pweight' => 11.45, 'creator' => $this->admin->userid]),
            14 => $this->row('tbl_opening', ['date' => '2033-05-02', 'branch' => 1, 'totalpweight' => 12.5, 'creator' => $this->admin->userid]),
            15 => $this->row('tbl_expense_main', ['currency' => 1, 'exchangerate' => 1, 'subtotal' => 100, 'vat' => 5, 'total' => 105] + $own),
            17 => $this->row('tbl_exchange_metal', $own),
            18 => $this->row('tbl_bank_transfer', ['date' => '2033-05-02', 'amount' => 40, 'exchangerate' => 1, 'to_amount' => 40, 'branch' => 1, 'creator' => $this->admin->userid]),
            19 => $this->row('tbl_fix_metal', ['type' => 1, 'pweight' => 10, 'amount' => 4000, 'currency' => 1, 'exchangerate' => 1] + $own),
            20 => $this->row('tbl_metal_stocktaking', ['date' => '2033-05-02', 'branch' => 1, 'creator' => $this->admin->userid]),
            23 => $this->row('tbl_order', ['details' => 'A ring'] + $own),
            25 => $this->closedParticipant(),
            26 => $this->row('tbl_scheme', ['date' => '2033-05-02', 'name' => 'Gold scheme', 'amount' => 500, 'branch' => 1, 'creator' => $this->admin->userid]),
            27 => $this->row('tbl_scheme_details', ['scheme_id' => $this->transaction(26), 'party' => $this->customer]),
            28 => $this->row('tbl_layaway', ['price' => 900] + $own),
            29 => $this->loan(),
            30 => $this->row('tbl_loan_repayment', ['loan_id' => $this->loan(), 'amount' => 70, 'date' => '2033-05-03', 'method' => 1, 'type' => 1, 'creator' => $this->admin->userid]),
            32 => $this->row('tbl_position', ['type' => 1, 'party' => $this->customer, 'reference' => 'POS', 'date' => '2033-05-02', 'quantity' => 1, 'total' => 300]),
            33 => $this->row('tbl_closed_position', ['positionid' => $this->transaction(32), 'date' => '2033-05-03', 'quantity' => 1]),
            36 => $this->row('tbl_sold_metal_fixing', ['date' => '2033-05-02']),
            37 => $this->journal(),
            42 => $this->row('tbl_metal_revaluation', ['reference' => 'MRV-1', 'date' => '2033-05-02', 'branch' => 1, 'status' => MetalRevaluation::STATUS_DRAFT, 'creator' => $this->admin->userid]),
            45 => $this->row('tbl_purchase_fixing', ['reference_number' => 'PF', 'currency' => 1, 'exchangerate' => 1, 'total' => 210] + $own),
            46 => $this->row('tbl_income_main', ['direction' => 1, 'currency' => 1, 'exchangerate' => 1, 'subtotal' => 100, 'vat' => 5, 'total' => 105] + $own),
        };
    }

    private function loan(): int
    {
        return $this->row('tbl_loan', ['loanrefnumber' => 'L-7', 'party' => $this->customer, 'date' => '2033-05-02', 'amount' => 700, 'creator' => $this->admin->userid]);
    }

    private function journal(): int
    {
        $id = $this->row('tbl_journal', ['date' => '2033-05-02', 'currency' => 1, 'exchangerate' => 1, 'amount' => 60, 'branch' => 1, 'creator' => $this->admin->userid]);
        DB::table('tbl_journal')->where('id', $id)->update(['entry_no' => $id]);

        return $id;
    }

    private function closedParticipant(): int
    {
        $participant = $this->row('tbl_scheme_details', ['scheme_id' => $this->transaction(26), 'party' => $this->customer, 'status' => 1]);
        $this->row('tbl_transaction_currency', ['type' => 2, 'party' => $this->customer, 'amount' => 125, 'currency' => 1, 'method' => 1, 'date' => '2033-05-02', 'branch' => 1,
            'closeschemedetailsidpaid' => $participant]);

        return $participant;
    }

    /** Is the transaction still there? (Reopening a participant deletes the payout, not the participant.) */
    private function exists(int $type, int $id): bool
    {
        return DB::table(DeletedTransaction::TYPES[$type][3])->where($type === 25 ? 'closeschemedetailsidpaid' : 'id', $id)->exists();
    }

    private function registered(int $type): ?object
    {
        return DB::table('tbl_voided_document')->where('kind', DeletedTransaction::TYPES[$type][0])->where('reason', 'Entered twice '.$type)->first();
    }

    public function test_every_transaction_type_needs_a_reason_and_no_master_list_does(): void
    {
        foreach ([...array_keys(ClosingDateRules::DELETE_TYPES), LegacyDeleter::SCHEME_PARTICIPANT] as $type) {
            $this->assertTrue(VoidRegister::needsReason($type), 'type '.$type);
        }
        foreach ([1, 2, 5, 6, 7, 13, 31, 34, 35, 38, 39, 40, 41, 43, 44] as $type) {
            $this->assertFalse(VoidRegister::needsReason($type), 'type '.$type);
        }

        $party = $this->row('tbl_party', ['party_name' => 'No reason needed', 'type' => 1, 'contact_number' => '0513', 'currency' => 1, 'branch' => 1]);
        $this->actingAs($this->admin)->postJson('/ajax/ajaxdelete', ['id' => $party, 'type' => 5])->assertOk();
        $this->assertFalse(DB::table('tbl_party')->where('id', $party)->exists());
    }

    public function test_the_classic_delete_refuses_every_transaction_without_a_reason_and_keeps_the_reason(): void
    {
        foreach (array_keys(DeletedTransaction::TYPES) as $type) {
            $id = $this->transaction($type);

            foreach ([[], ['void_reason' => '   ']] as $given) {
                $this->actingAs($this->admin)->postJson('/ajax/ajaxdelete', ['id' => $id, 'type' => $type] + $given)
                    ->assertStatus(422)->assertJson(['title' => 'Not deleted !', 'message' => 'Enter the reason for deleting it.']);
            }
            $this->assertTrue($this->exists($type, $id), 'type '.$type.' was deleted without a reason');

            $this->actingAs($this->admin)->postJson('/ajax/ajaxdelete', ['id' => $id, 'type' => $type, 'void_reason' => ' Entered twice '.$type.' '])->assertOk();
            $this->assertFalse($this->exists($type, $id), 'type '.$type.' was not deleted');
            $row = $this->registered($type);
            $this->assertNotNull($row, 'type '.$type.' is not in the register');
            $this->assertSame([(int) $this->admin->userid, date('Y-m-d')], [(int) $row->voided_by, substr($row->voided_at, 0, 10)]);
            $this->assertNull(VoidRegister::reason(), 'one reason, one delete');
        }
    }

    public function test_the_panel_service_refuses_every_transaction_without_a_reason_and_keeps_the_reason(): void
    {
        $this->actingAs($this->admin);
        // an income document has its own delete in the panel (IncomesTable), a scheme payment is a currency transaction there
        foreach (array_diff(array_keys(DeletedTransaction::TYPES), [DeletedTransaction::INCOME, DeletedTransaction::SCHEME_PAYMENT]) as $type) {
            $id = $this->transaction($type);
            $delete = function () use ($type, $id): void {
                $appended = in_array($type, [12, 25, 26, 27, 28, 29, 30, 32, 33, 36], true);
                app(LegacyDeleter::class)->{$appended ? 'deleteByType' : 'delete'}($type, $id, (int) $this->admin->userid);
            };

            VoidRegister::setReason(null);
            try {
                $delete();
                $this->fail('type '.$type.' was deleted without a reason');
            } catch (Halt) {
                $this->assertTrue($this->exists($type, $id));
            }

            VoidRegister::setReason('Entered twice '.$type);
            $delete();
            $this->assertFalse($this->exists($type, $id), 'type '.$type.' was not deleted');
            $this->assertNotNull($this->registered($type), 'type '.$type.' is not in the register');
            $this->assertNull(VoidRegister::reason(), 'one reason, one delete');
        }
    }

    public function test_the_register_keeps_the_figures_and_the_audit_log_the_reason(): void
    {
        $ids = [];
        foreach ([15, 14, 29, 30, 23] as $type) {
            $ids[$type] = $this->transaction($type);
            $this->actingAs($this->admin)->postJson('/ajax/ajaxdelete', ['id' => $ids[$type], 'type' => $type, 'void_reason' => 'Entered twice '.$type])->assertOk();
        }

        $cheque = $this->registered(15);
        $this->assertSame([(string) $ids[15], '2033-05-02', 105.0, 5.0], [$cheque->number, $cheque->document_date, (float) $cheque->total, (float) $cheque->vat]);
        $this->assertStringContainsString('Reason Customer', $cheque->party_name);
        $this->assertSame('Deleted', VoidRegister::status($cheque));
        $this->assertSame(fetchcurrencyabb(1).' 105.00', VoidRegister::amount($cheque));
        $this->assertSame('12.500 g', VoidRegister::amount($this->registered(14)));
        $this->assertSame([$ids[29].' · L-7', 700.0], [$this->registered(29)->number, (float) $this->registered(29)->total]);
        $this->assertSame(['Reason Customer', 70.0], [$this->registered(30)->party_name, (float) $this->registered(30)->total]);
        $this->assertSame('', VoidRegister::amount($this->registered(23)));

        $audit = DB::table('tbl_cheque_audit')->where('cheque_id', $ids[15])->where('action', 'Deleted')->first();
        $this->assertStringEndsWith('deleted — reason: Entered twice 15', $audit->summary);
        $this->assertSame('Entered twice 15', json_decode($audit->snapshot_json, true)['delete_reason']);
    }

    public function test_what_a_delete_leaves_in_place_is_not_in_the_register(): void
    {
        $posted = $this->row('tbl_metal_revaluation', ['reference' => 'MRV-2', 'date' => '2033-05-02', 'branch' => 1, 'status' => MetalRevaluation::STATUS_POSTED, 'creator' => $this->admin->userid]);

        $this->actingAs($this->admin)->postJson('/ajax/ajaxdelete', ['id' => $posted, 'type' => 42, 'void_reason' => 'Entered twice 42']);

        $this->assertTrue($this->exists(42, $posted));
        $this->assertNull($this->registered(42));
    }

    public function test_the_panel_delete_windows_require_the_reason(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $windows = [
            [ListExpenses::class, ExpenseMain::class, 15],
            [ListLoans::class, Loan::class, 29],
            [ListIncomes::class, IncomeMain::class, 46],
        ];
        foreach ($windows as [$page, $model, $type]) {
            $id = $this->transaction($type);

            Livewire::actingAs($this->admin)->test($page)
                ->callTableAction('delete', $model::find($id), data: ['void_reason' => ''])
                ->assertHasTableActionErrors(['void_reason' => 'required']);
            $this->assertTrue($this->exists($type, $id));

            Livewire::actingAs($this->admin)->test($page)
                ->callTableAction('delete', $model::find($id), data: ['void_reason' => 'Entered twice '.$type])
                ->assertHasNoTableActionErrors();
            $this->assertFalse($this->exists($type, $id));
            $this->assertNotNull($this->registered($type), $page);
        }
    }

    public function test_every_classic_list_of_transactions_asks_for_the_reason(): void
    {
        $asked = [];
        foreach (glob(resource_path('views/pages/*.blade.php')) as $file) {
            $page = basename($file, '.blade.php');
            $html = file_get_contents($file);
            if (str_contains($html, 'ejDelete(')) {
                $asked[] = $page;
            }
            if (! str_contains($html, '/ajax/ajaxdelete\'')) {
                continue;
            }
            // what still posts to ajaxdelete by itself is a master list
            $types = [];
            foreach (explode('/ajax/ajaxdelete\'', $html, -1) as $before) {
                preg_match_all('/ptype\s*=\s*(\d+)/', $before, $found);
                $types[] = end($found[1]);
            }
            foreach ($types as $type) {
                $this->assertFalse(VoidRegister::needsReason((int) $type), $page.' deletes type '.$type.' without asking for the reason');
            }
        }
        $this->assertGreaterThanOrEqual(26, count($asked));

        $this->actingAs($this->admin)->get('/viewexpenses')->assertOk()
            ->assertSee('window.ejDelete = function', false)->assertSee('Reason for deleting', false);
    }

    public function test_the_register_shows_and_filters_the_deleted_transactions_in_both_uis(): void
    {
        foreach ([15, 23] as $type) {
            $this->actingAs($this->admin)->postJson('/ajax/ajaxdelete', ['id' => $this->transaction($type), 'type' => $type, 'void_reason' => 'Entered twice '.$type])->assertOk();
        }
        $today = '/voideddocuments?fromdate='.date('Y-m-d').'&todate='.date('Y-m-d');

        $this->actingAs($this->admin)->get($today)->assertOk()->assertSee('Voided / Deleted Transactions')->assertSee('Entered twice 15')->assertSee('Entered twice 23');
        $this->actingAs($this->admin)->get($today.'&kind=order')->assertOk()->assertDontSee('Entered twice 15')->assertSee('Entered twice 23');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($this->admin)->test(VoidedDocuments::class)
            ->assertSee('Entered twice 15')->assertSee('Entered twice 23')
            ->set('kind', 'cheque')
            ->assertSee('Entered twice 15')->assertDontSee('Entered twice 23');
    }
}
