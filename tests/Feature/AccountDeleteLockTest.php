<?php

namespace Tests\Feature;

use App\Filament\Resources\Accounts\Pages\ListAccounts;
use App\Filament\Resources\Accounts\Tables\AccountsTable;
use App\Models\Account;
use App\Models\User;
use App\Support\BalanceCache;
use App\Support\LegacyAccess;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * An account with transactions (expense, cheque, receipt / payment, transfer, loan, journal) cannot be
 * deleted (Account::deleteRefusal()): its Delete is locked with the reason
 * in both UIs, and the server refuses it (ajaxdelete type 13, the Eloquent delete). An unused account
 * still deletes.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/AccountDeleteLockTest.php
 */
class AccountDeleteLockTest extends TestCase
{
    use InsertsLegacyRows;

    private User $admin;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        LegacyAccess::flush();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->admin = User::where('role', 1)->firstOrFail();
        $this->branch = (int) DB::table('tbl_branch')->min('id');
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    private function account(string $name, array $extra = []): int
    {
        return $this->row('tbl_account', $extra + ['name' => 'ADL '.$name.' '.uniqid(), 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->branch]);
    }

    public function test_each_kind_of_transaction_locks_the_delete(): void
    {
        $free = $this->account('free');
        $this->assertNull(Account::deleteRefusal($free));

        $cases = [
            'expense' => fn (int $id) => $this->row('tbl_expense', ['expense_account' => $id, 'date' => '2026-12-01']),
            'cheque' => fn (int $id) => $this->row('tbl_expense_main', ['expense_account' => $id, 'date' => '2026-12-01']),
            'receipt' => fn (int $id) => $this->row('tbl_transaction_currency', ['bank_account' => $id, 'date' => '2026-12-01']),
            'transfer' => fn (int $id) => $this->row('tbl_bank_transfer', ['to_bank_account' => $id, 'date' => '2026-12-01']),
            'loan' => fn (int $id) => $this->row('tbl_loan', ['bank' => $id, 'date' => '2026-12-01']),
            'journal' => fn (int $id) => $this->row('tbl_journal', ['from_account' => $id, 'from_party' => 0, 'to_account' => $free, 'to_party' => 0, 'date' => '2026-12-01']),
        ];
        foreach ($cases as $kind => $post) {
            $id = $this->account($kind);
            $post($id);
            $this->assertSame('This account has transactions: it cannot be deleted', Account::deleteRefusal($id), $kind);
        }

        // a journal row whose "account" is a party (from_party = 1) is not this account's transaction
        $partyId = $this->account('party-journal');
        $this->row('tbl_journal', ['from_account' => $partyId, 'from_party' => 1, 'to_account' => $free, 'to_party' => 0, 'date' => '2026-12-01']);
        $this->assertNull(Account::deleteRefusal($partyId));

        // an opening balance alone does not lock it
        $opened = $this->account('opening', ['currency_opening_balance' => 1500]);
        $this->assertNull(Account::deleteRefusal($opened));
    }

    public function test_both_uis_lock_the_button_and_the_server_refuses(): void
    {
        $used = $this->account('used');
        $this->row('tbl_expense', ['expense_account' => $used, 'date' => '2026-12-01']);
        $free = $this->account('free');

        // Classic list: the used account's button is disabled with the reason
        $html = $this->actingAs($this->admin)->get('/viewaccounts')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/title="This account has transactions: it cannot be deleted"\s*><button type="button" id="'.$used.'"[^>]*disabled/', $html);
        $this->assertDoesNotMatchRegularExpression('/id="'.$free.'"  class="btn btn-danger btndeleteviewaccount" style="width:100%" disabled/', $html);

        // Classic delete call: refused with the reason, the unused one goes
        $this->actingAs($this->admin)->post('/ajax/ajaxdelete', ['id' => $used, 'type' => 13])
            ->assertStatus(422)->assertJson(['message' => 'This account has transactions: it cannot be deleted']);
        $this->assertTrue(DB::table('tbl_account')->where('id', $used)->exists());

        // panel list: Delete disabled with the tooltip; the model refuses the delete
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($this->admin)->test(ListAccounts::class)
            ->assertTableActionDisabled('delete', Account::find($used))
            ->assertTableActionEnabled('delete', Account::find($free));
        $this->assertSame('This account has transactions: it cannot be deleted', AccountsTable::deleteTip(Account::find($used)));
        $this->assertFalse(Account::find($used)->delete());
        $this->assertTrue(DB::table('tbl_account')->where('id', $used)->exists());

        $this->actingAs($this->admin)->post('/ajax/ajaxdelete', ['id' => $free, 'type' => 13])->assertOk();
        $this->assertFalse(DB::table('tbl_account')->where('id', $free)->exists());
    }
}
