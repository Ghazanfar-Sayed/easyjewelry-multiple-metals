<?php

namespace Tests\Feature;

use App\Filament\Resources\BankTransfers\Pages\ListBankTransfers;
use App\Models\User;
use App\Support\BalanceCache;
use App\Support\LegacyAccess;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * View Transfers (Classic /viewtransfersbt, panel /admin/bank-transfers) has an Exchange Rate column:
 * the rate saved with the transfer, "—" for a transfer saved before the rate was kept (0).
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/BankTransferListRateTest.php
 */
class BankTransferListRateTest extends TestCase
{
    use InsertsLegacyRows;

    private User $admin;

    private int $withRate;

    private int $withoutRate;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        LegacyAccess::flush();

        $this->admin = User::where('role', 1)->firstOrFail();
        $branch = (int) DB::table('tbl_branch')->min('id');
        $cash = $this->row('tbl_account', ['name' => 'XR List Cash', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $branch]);
        $bank = $this->row('tbl_account', ['name' => 'XR List Bank', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $branch]);
        $this->withRate = $this->row('tbl_bank_transfer', ['date' => date('Y-m-d'), 'from_bank_account' => $cash, 'to_bank_account' => $bank,
            'amount' => 3672.5, 'to_amount' => 1000, 'exchangerate' => 0.2723, 'memo' => 'XR list rate', 'branch' => $branch]);
        $this->withoutRate = $this->row('tbl_bank_transfer', ['date' => date('Y-m-d'), 'from_bank_account' => $cash, 'to_bank_account' => $bank,
            'amount' => 500, 'to_amount' => 500, 'exchangerate' => 0, 'memo' => 'XR list legacy', 'branch' => $branch]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    public function test_the_classic_list_shows_the_exchange_rate(): void
    {
        $this->actingAs($this->admin)->get('/viewtransfersbt')->assertOk()
            ->assertSee('<th>Exchange Rate</th>', false)
            ->assertSee(number_format(0.2723, (int) cfg('exchange_rate_accuracy', 4)));
    }

    public function test_the_panel_list_shows_the_exchange_rate(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(ListBankTransfers::class)
            ->assertTableColumnExists('exchangerate')
            ->assertTableColumnFormattedStateSet('exchangerate', number_format(0.2723, (int) cfg('exchange_rate_accuracy', 4)), $this->withRate)
            ->assertTableColumnFormattedStateSet('exchangerate', '—', $this->withoutRate);
    }
}
