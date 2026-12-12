<?php

namespace Tests\Feature;

use App\Filament\Resources\BankTransfers\Pages\ListBankTransfers;
use App\Filament\Resources\BankTransfers\Pages\ViewBankTransfer;
use App\Filament\Resources\BankTransfers\Schemas\BankTransferForm;
use App\Models\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * PORT-ERA ADDITION: the panel's Enter / Edit Transfer modals in the QuickBooks "Transfer funds" layout — the
 * exchange rate only when the currencies differ (prefilled from today's rates), the To list without the
 * From account or any account the "primary currency" rule refuses.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/BankTransferFormUxTest.php
 */
class BankTransferFormUxTest extends TestCase
{
    use InsertsLegacyRows;

    private int $cash;

    private int $bank;

    private int $usdBank;

    private int $eurBank;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        config(['cache.default' => 'array']);

        $this->actingAs(User::where('role', Role::ADMIN)->firstOrFail());
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $branch = $this->row('tbl_branch', ['name' => 'BT UX Branch']);
        $usd = $this->row('tbl_currency', ['currency_abbreviation' => 'BTUXUSD', 'exchange_rate' => 4, 'primary_currency' => 0]);
        $eur = $this->row('tbl_currency', ['currency_abbreviation' => 'BTUXEUR', 'exchange_rate' => 5, 'primary_currency' => 0]);
        $account = fn (string $name, int $currency) => $this->row('tbl_account', ['name' => $name, 'type' => 1, 'parentcategory' => 1, 'currency' => $currency, 'branch' => $branch]);
        $this->cash = $account('BT UX Cash', 1);
        $this->bank = $account('BT UX Bank', 1);
        $this->usdBank = $account('BT UX USD Bank', $usd);
        $this->eurBank = $account('BT UX EUR Bank', $eur);
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    public function test_a_same_currency_transfer_has_no_rate_and_saves_rate_one(): void
    {
        Livewire::test(ListBankTransfers::class)
            ->mountAction('create')
            ->fillForm(['from_bank_account' => $this->cash])
            ->fillForm(['to_bank_account' => $this->bank])
            ->assertFormFieldHidden('exchangerate')
            ->assertFormFieldHidden('to_amount')
            ->fillForm(['amount' => 250, 'memo' => 'BT UX same'])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $row = DB::table('tbl_bank_transfer')->where('memo', 'BT UX same')->first();
        $this->assertEquals(1, (float) $row->exchangerate);
        $this->assertEquals(250, (float) $row->to_amount);
    }

    public function test_a_cross_currency_transfer_prefills_todays_rate_and_saves_the_amount_received(): void
    {
        Livewire::test(ListBankTransfers::class)
            ->mountAction('create')
            ->fillForm(['from_bank_account' => $this->usdBank])
            ->fillForm(['to_bank_account' => $this->cash])
            ->assertFormFieldVisible('exchangerate')
            ->assertSchemaStateSet(['exchangerate' => 4.0])
            ->fillForm(['amount' => 100])
            ->assertSchemaStateSet(['to_amount' => 400.0])
            ->fillForm(['memo' => 'BT UX cross'])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $row = DB::table('tbl_bank_transfer')->where('memo', 'BT UX cross')->first();
        $this->assertEquals(4, (float) $row->exchangerate);
        $this->assertEquals(400, (float) $row->to_amount);
    }

    public function test_editing_a_cross_currency_transfer_keeps_its_own_rate(): void
    {
        $id = $this->row('tbl_bank_transfer', [
            'date' => date('Y-m-d'), 'from_bank_account' => $this->usdBank, 'amount' => 100,
            'to_bank_account' => $this->cash, 'exchangerate' => 3.5, 'to_amount' => 350, 'memo' => 'BT UX edit',
        ]);

        Livewire::test(ViewBankTransfer::class, ['record' => $id])
            ->mountAction('edit')
            ->assertFormFieldVisible('exchangerate')
            ->assertSchemaStateSet(['exchangerate' => 3.5])
            ->fillForm(['amount' => 200])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $row = DB::table('tbl_bank_transfer')->where('id', $id)->first();
        $this->assertEquals(3.5, (float) $row->exchangerate);
        $this->assertEquals(700, (float) $row->to_amount);
    }

    public function test_the_to_list_leaves_out_the_from_account_and_refused_currencies(): void
    {
        $fromUsd = BankTransferForm::toOptions($this->usdBank);
        $this->assertArrayNotHasKey($this->usdBank, $fromUsd);
        $this->assertArrayNotHasKey($this->eurBank, $fromUsd);
        $this->assertArrayHasKey($this->cash, $fromUsd);

        $fromCash = BankTransferForm::toOptions($this->cash);
        $this->assertArrayNotHasKey($this->cash, $fromCash);
        $this->assertArrayHasKey($this->usdBank, $fromCash);
        $this->assertArrayHasKey($this->eurBank, $fromCash);
    }
}
