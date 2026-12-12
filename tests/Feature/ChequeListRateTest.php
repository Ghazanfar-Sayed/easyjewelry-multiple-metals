<?php

namespace Tests\Feature;

use App\Filament\Resources\Expenses\Pages\ListExpenses;
use App\Models\User;
use App\Services\SiteConfig;
use App\Support\BalanceCache;
use App\Support\LegacyAccess;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * View Cheques (Classic /viewexpenses, panel /admin/expenses) has an Exchange Rate column:
 * the rate saved with the cheque, "—" for a cheque saved without one (0).
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/ChequeListRateTest.php
 */
class ChequeListRateTest extends TestCase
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
        // the Classic pages answer only while Settings > Classic UI is on (rolled back with the rest)
        DB::table('tbl_config')->where('id', 1)->update(['classic_ui' => 1]);
        app(SiteConfig::class)->refresh();

        $this->admin = User::where('role', 1)->firstOrFail();
        $branch = (int) DB::table('tbl_branch')->min('id');
        $bank = $this->row('tbl_account', ['name' => 'XR Cheque Bank', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $branch]);
        $usd = $this->row('tbl_currency', ['currency_abbreviation' => 'XRQ', 'exchange_rate' => 3.674]);
        $cheque = ['date' => date('Y-m-d'), 'expense_account' => $bank, 'memo' => 'XR cheque', 'subtotal' => 100, 'vat' => 0, 'total' => 100,
            'creator' => (int) $this->admin->userid, 'branch' => $branch];
        $this->withRate = $this->row('tbl_expense_main', ['currency' => $usd, 'exchangerate' => 3.5] + $cheque);
        $this->withoutRate = $this->row('tbl_expense_main', ['currency' => 1, 'exchangerate' => 0] + $cheque);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    public function test_the_classic_list_shows_the_exchange_rate(): void
    {
        $this->actingAs($this->admin)->get('/viewexpenses?fromdate=&todate=')->assertOk()
            ->assertSee('<th>Exchange Rate</th>', false)
            ->assertSee(number_format(3.5, (int) cfg('exchange_rate_accuracy', 4)));
    }

    public function test_the_panel_list_shows_the_exchange_rate(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(ListExpenses::class)
            ->assertTableColumnExists('exchangerate')
            ->assertTableColumnFormattedStateSet('exchangerate', number_format(3.5, (int) cfg('exchange_rate_accuracy', 4)), $this->withRate)
            ->assertTableColumnFormattedStateSet('exchangerate', '—', $this->withoutRate);
    }
}
