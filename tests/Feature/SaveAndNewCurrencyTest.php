<?php

namespace Tests\Feature;

use App\Filament\Resources\BankTransfers\BankTransferResource;
use App\Filament\Resources\BankTransfers\Pages\CreateBankTransfer;
use App\Filament\Resources\TransactionCurrencies\Pages\ListTransactionCurrencies;
use App\Filament\Support\TransactionMath;
use App\Models\Role;
use App\Models\User;
use App\Support\FormOnce;
use App\Support\SaveAndNew;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * PORT-ERA ADDITION: Save & Close / Save & New (App\Support\SaveAndNew, App\Filament\Support\SavesAndNew)
 * on Enter Currency Transaction (/entertransactionc, the list modal of the panel) and Enter Bank Transfer
 * (/entertransferbt, the panel's create page).
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/SaveAndNewCurrencyTest.php
 */
class SaveAndNewCurrencyTest extends TestCase
{
    private int $branch;

    private int $party;

    private int $till;

    private int $bank;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        config(['cache.default' => 'array']);

        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->actingAs(User::where('role', Role::ADMIN)->firstOrFail());
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->branch = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        $this->party = (int) DB::table('tbl_party')->where('branch', $this->branch)->where('currency', 1)->orderBy('id')->value('id');
        $account = fn (string $name) => (int) DB::table('tbl_account')->insertGetId([
            'name' => $name, 'type' => 1, 'parentcategory' => 1, 'description' => '', 'currency' => 1,
            'branch' => $this->branch, 'opening_edit_date' => date('Y-m-d'), 'opening_editor' => 0, 'currency_opening_balance' => 0,
        ]);
        $this->till = $account('SN Till');
        $this->bank = $account('SN Bank');
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    private function receipt(array $extra = []): array
    {
        return $extra + [
            'saveentertransaction' => 1, 'type' => 2, 'method' => 1, 'date' => date('d/m/Y'),
            'party' => $this->party, 'currency' => 1, 'exchangerate' => 1, 'bank_account' => $this->till, 'amount' => 250, 'memo' => 'SN receipt',
            'entertransactioncbranch' => $this->branch, 'transactionrefnumber' => '', 'chequenumber' => '', 'chequedate' => '',
        ];
    }

    private function transfer(array $extra = []): array
    {
        return $extra + [
            'saveenterbanktransfer' => 1, 'date' => date('d/m/Y'), 'from_bank_account' => $this->till, 'amount' => 80,
            'to_bank_account' => $this->bank, 'exchangerateenterbanktransfer' => 1, 'to_amount' => 80, 'memo' => 'SN transfer',
        ];
    }

    private function lastId(string $table, string $memo): int
    {
        return (int) DB::table($table)->where('memo', $memo)->orderByDesc('id')->value('id');
    }

    // ------------------------------------------------------------------ Classic: currency transaction

    public function test_classic_transaction_form_has_both_buttons(): void
    {
        $this->get('/entertransactionc?branch='.$this->branch.'&type=1')->assertOk()
            ->assertSee('Save &amp; Close', false)
            ->assertSee('id="saveentertransaction_new"', false)
            ->assertSee('name="preset_type" value="1"', false);
    }

    public function test_classic_transaction_save_and_close_goes_to_the_voucher(): void
    {
        $response = $this->post('/entertransactionc?branch='.$this->branch, $this->receipt([SaveAndNew::FIELD => SaveAndNew::CLOSE]));
        $id = $this->lastId('tbl_transaction_currency', 'SN receipt');

        $this->assertGreaterThan(0, $id);
        $response->assertRedirect('/voucherc?id='.$id)->assertSessionMissing(SaveAndNew::NOTICE);
    }

    public function test_classic_transaction_without_a_choice_still_goes_to_the_voucher(): void
    {
        $response = $this->post('/entertransactionc?branch='.$this->branch, $this->receipt());

        $response->assertRedirect('/voucherc?id='.$this->lastId('tbl_transaction_currency', 'SN receipt'));
    }

    public function test_classic_transaction_save_and_new_reopens_the_form_with_a_notice(): void
    {
        $response = $this->post('/entertransactionc?branch='.$this->branch.'&ai_draft=x', $this->receipt([SaveAndNew::FIELD => SaveAndNew::NEW, 'preset_type' => '2']));
        $id = $this->lastId('tbl_transaction_currency', 'SN receipt');

        $this->assertGreaterThan(0, $id);
        $response->assertRedirect('/entertransactionc?branch='.$this->branch.'&type=2')
            ->assertSessionHas(SaveAndNew::NOTICE, ['text' => 'Receipt #'.$id.' saved', 'url' => '/voucherc?id='.$id, 'link' => 'Print voucher']);

        // the new form shows the notice, the preset type and the next number
        $this->get('/entertransactionc?branch='.$this->branch.'&type=2')->assertOk()
            ->assertSee('Receipt #'.$id.' saved')
            ->assertSee('/voucherc?id='.$id, false)
            ->assertSee('<option value="2" selected', false);
    }

    public function test_classic_transaction_save_and_new_without_preset_drops_the_type(): void
    {
        $this->post('/entertransactionc?branch='.$this->branch, $this->receipt([SaveAndNew::FIELD => SaveAndNew::NEW, 'type' => 1, 'preset_type' => '']))
            ->assertRedirect('/entertransactionc?branch='.$this->branch)
            ->assertSessionHas(SaveAndNew::NOTICE.'.text', 'Payment #'.$this->lastId('tbl_transaction_currency', 'SN receipt').' saved');
    }

    public function test_classic_transaction_refusal_keeps_the_input_for_both_buttons(): void
    {
        $before = DB::table('tbl_transaction_currency')->count();

        foreach ([SaveAndNew::CLOSE, SaveAndNew::NEW] as $choice) {
            $this->from('/entertransactionc?branch='.$this->branch)
                ->post('/entertransactionc?branch='.$this->branch, $this->receipt([SaveAndNew::FIELD => $choice, 'currency' => 2, 'exchangerate' => 0]))
                ->assertRedirect('/entertransactionc?branch='.$this->branch)
                ->assertSessionHasInput('memo', 'SN receipt')
                ->assertSessionMissing(SaveAndNew::NOTICE);
        }

        $this->assertSame($before, DB::table('tbl_transaction_currency')->count());
    }

    public function test_classic_transaction_save_and_new_is_still_saved_once_per_form(): void
    {
        $token = (string) Str::uuid();
        $data = $this->receipt([SaveAndNew::FIELD => SaveAndNew::NEW, FormOnce::FIELD => $token]);

        $this->post('/entertransactionc?branch='.$this->branch, $data)->assertRedirect('/entertransactionc?branch='.$this->branch);
        $this->post('/entertransactionc?branch='.$this->branch, $data)->assertRedirect();

        $this->assertSame(1, DB::table('tbl_transaction_currency')->where('memo', 'SN receipt')->count());
    }

    // ------------------------------------------------------------------ Classic: bank transfer

    public function test_classic_transfer_save_and_close_goes_to_the_list(): void
    {
        $this->post('/entertransferbt', $this->transfer([SaveAndNew::FIELD => SaveAndNew::CLOSE]))
            ->assertRedirect('/viewtransfersbt')
            ->assertSessionMissing(SaveAndNew::NOTICE);

        $this->assertGreaterThan(0, $this->lastId('tbl_bank_transfer', 'SN transfer'));
    }

    public function test_classic_transfer_save_and_new_reopens_the_form_with_a_notice(): void
    {
        $this->get('/entertransferbt?branch='.$this->branch)->assertOk()
            ->assertSee('id="saveenterbanktransfer_new"', false)
            ->assertSee('entertransferbt?branch='.$this->branch, false);

        $response = $this->post('/entertransferbt?branch='.$this->branch, $this->transfer([SaveAndNew::FIELD => SaveAndNew::NEW]));
        $id = $this->lastId('tbl_bank_transfer', 'SN transfer');

        $this->assertGreaterThan(0, $id);
        $response->assertRedirect('/entertransferbt?branch='.$this->branch)
            ->assertSessionHas(SaveAndNew::NOTICE, ['text' => 'Bank Transfer #'.$id.' saved', 'url' => '/viewtransferbt?id='.$id, 'link' => 'View / Print']);

        $this->get('/entertransferbt?branch='.$this->branch)->assertOk()->assertSee('Bank Transfer #'.$id.' saved');
    }

    // ------------------------------------------------------------------ Filament: currency transaction modal

    private function currencyData(array $overrides = []): array
    {
        return array_merge([
            'branch' => $this->branch, 'transactionrefnumber' => 'SN-MODAL', 'type' => 2, 'method' => 1, 'date' => date('Y-m-d'),
            'party' => $this->party, 'currency' => 1, 'memo' => 'SN modal', 'bank_account' => $this->till, 'amount' => 125.5,
        ], $overrides);
    }

    public function test_filament_transaction_save_and_close_closes_the_modal(): void
    {
        Livewire::test(ListTransactionCurrencies::class)
            ->callAction('create', $this->currencyData(), ['branch' => $this->branch])
            ->assertHasNoFormErrors()
            ->assertActionNotMounted('create')
            ->assertNotified('Transaction #'.$this->lastId('tbl_transaction_currency', 'SN modal').' saved');
    }

    public function test_filament_transaction_save_and_new_saves_and_leaves_a_fresh_form(): void
    {
        $page = Livewire::test(ListTransactionCurrencies::class)
            ->mountAction('create', ['branch' => $this->branch, 'type' => 1])
            ->assertSchemaStateSet(['type' => 1])
            ->fillForm($this->currencyData(['type' => 1]))
            ->callMountedAction(['another' => true])
            ->assertHasNoFormErrors();

        $id = $this->lastId('tbl_transaction_currency', 'SN modal');
        $this->assertGreaterThan(0, $id);
        $this->assertSame(1, (int) DB::table('tbl_transaction_currency')->where('id', $id)->value('type'));

        $page->assertActionMounted('create')
            ->assertNotified('Transaction #'.$id.' saved')
            ->assertSchemaStateSet([
                'branch' => $this->branch, 'type' => 1, 'date' => date('Y-m-d'),
                'party' => null, 'bank_account' => null, 'amount' => null, 'memo' => null, 'transactionrefnumber' => null,
            ]);

        // the next save is a second transaction
        $page->fillForm($this->currencyData(['type' => 1, 'memo' => 'SN modal 2']))
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertActionNotMounted('create');
        $this->assertGreaterThan($id, $this->lastId('tbl_transaction_currency', 'SN modal 2'));
    }

    public function test_filament_transaction_save_and_new_without_preset_clears_the_type(): void
    {
        $page = Livewire::test(ListTransactionCurrencies::class)
            ->mountAction('create', ['branch' => $this->branch, 'ai_draft' => 'not-a-draft'])
            ->fillForm($this->currencyData())
            ->callMountedAction(['another' => true])
            ->assertHasNoFormErrors()
            ->assertActionMounted('create')
            ->assertSchemaStateSet(['branch' => $this->branch, 'type' => null]);

        // the AI draft (if any) belonged to the saved transaction, not to the next one
        $arguments = $page->get('mountedActions')[0]['arguments'] ?? [];
        $this->assertArrayNotHasKey('ai_draft', $arguments);
        $this->assertSame($this->branch, (int) ($arguments['branch'] ?? 0));
    }

    public function test_filament_transaction_save_and_new_with_errors_keeps_the_form(): void
    {
        $before = DB::table('tbl_transaction_currency')->count();

        Livewire::test(ListTransactionCurrencies::class)
            ->mountAction('create', ['branch' => $this->branch])
            ->fillForm($this->currencyData(['party' => null]))
            ->callMountedAction(['another' => true])
            ->assertHasFormErrors(['party'])
            ->assertActionMounted('create')
            ->assertSchemaStateSet(['memo' => 'SN modal']);

        $this->assertSame($before, DB::table('tbl_transaction_currency')->count());
    }

    // ------------------------------------------------------------------ Filament: bank transfer page

    private function transferData(array $overrides = []): array
    {
        return array_merge([
            'date' => date('Y-m-d'), 'from_bank_account' => $this->till, 'amount' => 80,
            'to_bank_account' => $this->bank, 'exchangerate' => 1, 'memo' => 'SN panel transfer',
        ], $overrides);
    }

    public function test_filament_transfer_save_and_close_goes_to_the_list(): void
    {
        Livewire::test(CreateBankTransfer::class)
            ->assertSee('Save &amp; Close', false)
            ->assertSee('Save &amp; New', false)
            ->fillForm($this->transferData())
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(BankTransferResource::getUrl('index'));

        $this->assertGreaterThan(0, $this->lastId('tbl_bank_transfer', 'SN panel transfer'));
    }

    public function test_filament_transfer_save_and_new_saves_and_leaves_a_fresh_form(): void
    {
        $page = Livewire::test(CreateBankTransfer::class)
            ->fillForm($this->transferData())
            ->call('createAnother')
            ->assertHasNoFormErrors()
            ->assertNoRedirect();

        $id = $this->lastId('tbl_bank_transfer', 'SN panel transfer');
        $this->assertGreaterThan(0, $id);

        $page->assertNotified('Bank Transfer #'.$id.' saved')
            ->assertSchemaStateSet([
                'id' => TransactionMath::nextId('tbl_bank_transfer'), 'date' => date('Y-m-d'), 'from_bank_account' => null, 'to_bank_account' => null,
                'amount' => null, 'memo' => null, 'exchangerate' => 1,
            ]);
    }

    public function test_filament_transfer_save_and_new_with_errors_keeps_the_form(): void
    {
        $before = DB::table('tbl_bank_transfer')->count();

        Livewire::test(CreateBankTransfer::class)
            ->fillForm($this->transferData(['to_bank_account' => null]))
            ->call('createAnother')
            ->assertHasFormErrors(['to_bank_account'])
            ->assertSchemaStateSet(['memo' => 'SN panel transfer']);

        $this->assertSame($before, DB::table('tbl_bank_transfer')->count());
    }
}
