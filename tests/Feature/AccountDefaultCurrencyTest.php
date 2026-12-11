<?php

namespace Tests\Feature;

use App\Filament\Resources\Accounts\AccountResource;
use App\Filament\Resources\Accounts\Pages\CreateAccount;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Add Account starts on AED (AccountResource::defaultCurrencyId) in both UIs; the primary currency is
 * the fallback when there is no AED row.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/AccountDefaultCurrencyTest.php
 */
class AccountDefaultCurrencyTest extends TestCase
{
    private int $aed;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        // a non-AED currency listed BEFORE AED, so "first option" would be wrong
        DB::table('tbl_currency')->whereIn('currency_abbreviation', ['AED', 'USD'])->delete();
        DB::table('tbl_currency')->insert(['currency_abbreviation' => 'USD', 'exchange_rate' => 3.6725, 'primary_currency' => 0]);
        $this->aed = (int) DB::table('tbl_currency')->insertGetId(['currency_abbreviation' => 'AED', 'exchange_rate' => 1, 'primary_currency' => 1]);

        $this->actingAs(User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    public function test_aed_is_the_default_currency(): void
    {
        $this->assertSame($this->aed, AccountResource::defaultCurrencyId());
    }

    public function test_the_primary_currency_is_the_fallback_without_aed(): void
    {
        DB::table('tbl_currency')->where('id', $this->aed)->update(['currency_abbreviation' => 'AEDX']);

        $this->assertSame($this->aed, AccountResource::defaultCurrencyId());
    }

    public function test_the_filament_create_form_starts_on_aed(): void
    {
        Livewire::test(CreateAccount::class)->assertSet('data.currency', $this->aed);
    }

    public function test_the_classic_add_account_modal_preselects_aed(): void
    {
        $html = $this->get('/viewaccounts')->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '/<select[^>]*id="currencyaddaccount".*?<option value="'.$this->aed.'"\s+selected[^>]*>AED<\/option>/s',
            $html
        );
        // the placeholder of THIS select is no longer the selected one (other modals keep theirs)
        $this->assertMatchesRegularExpression('/<select[^>]*id="currencyaddaccount"[^>]*>\s*(?:\{\{--.*?--\}\}\s*)?<option value="" disabled\s*>Select Currency/s', $html);
    }
}
