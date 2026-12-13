<?php

namespace Tests\Feature;

use App\Filament\Resources\FixMetals\Pages\ListFixMetals;
use App\Filament\Resources\FixMetals\Pages\ViewFixMetal;
use App\Filament\Support\BillMath;
use App\Filament\Support\TransactionMath;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The maths of a Metal Fixing (fixmetal / editfixing / viewfixing and the panel's Fix Metal / Edit Fixing):
 *
 *   Rate (g)  = Rate (Ounce) / 31.1035 × $/AED            4,232.9205 $/oz at 3.674 = 500.00 AED a pure gram
 *   amount    = pure weight / grams_per_ounce_rate × Rate (Ounce) / the party's exchange rate
 *             = pure weight × Rate (g) in the party's currency   100 g = 50,000.00 AED = 13,614.70 at 3.6725
 *
 * the same metal value Enter Bill's Manual Rate gives a line (BillMath::metalValue()). The Classic Edit
 * Fixing and View Fixing pages never loaded the party's exchange rate the fixing was saved at: the input
 * kept its default 1, so a fixing of a non-AED party showed 1, every amount the page recomputed was in AED,
 * and a save wrote exchangerate = 1 over the stored rate.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FixingRateMathsTest.php
 */
class FixingRateMathsTest extends TestCase
{
    use InsertsLegacyRows;

    private const OZ = 4232.9205;

    private const USD_AED = 3.674;

    private const USD = 3.6725;

    private int $branch;

    private int $aedParty;

    private int $usdParty;

    private int $usd;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        config(['legacy.branch_limit' => 100]);

        $this->branch = $this->row('tbl_branch', ['name' => 'FRM Branch']);
        $this->usd = $this->row('tbl_currency', ['currency_abbreviation' => 'FRMUSD', 'exchange_rate' => self::USD, 'primary_currency' => 0]);
        $this->aedParty = $this->row('tbl_party', ['party_name' => 'FRM AED', 'contact_number' => 'FRM-A-'.uniqid(), 'type' => 2, 'currency' => 1, 'branch' => $this->branch]);
        $this->usdParty = $this->row('tbl_party', ['party_name' => 'FRM USD', 'contact_number' => 'FRM-U-'.uniqid(), 'type' => 2, 'currency' => $this->usd, 'branch' => $this->branch]);

        $this->actingAs(User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    private function fixing(int $type, int $party, int $currency, float $exchange, float $pweight): int
    {
        return $this->row('tbl_fix_metal', [
            'fixingrefnumber' => 'FRM', 'type' => $type, 'metalozrate' => self::OZ,
            'metalgrate' => TransactionMath::ozToG(self::OZ, self::USD_AED), 'metalexchangerate' => self::USD_AED,
            'date' => '2026-02-01', 'party' => $party, 'currency' => $currency, 'exchangerate' => $exchange, 'memo' => 'FRM',
            'pweight' => $pweight, 'amount' => TransactionMath::fixMetalAmount($pweight, self::OZ, $exchange), 'branch' => $this->branch, 'creator' => 1,
        ]);
    }

    public function test_the_amount_is_the_pure_weight_at_the_gram_rate_in_the_partys_currency(): void
    {
        $this->assertSame(500.0, TransactionMath::ozToG(self::OZ, self::USD_AED));
        $this->assertSame(self::OZ, TransactionMath::gToOz(500, self::USD_AED));

        $this->assertSame(50000.0, TransactionMath::fixMetalAmount(100, self::OZ, 1));
        $this->assertSame(45800.0, TransactionMath::fixMetalAmount(91.6, self::OZ, 1), '22K: 100 g gross × 0.916 = 91.6 g pure');
        $this->assertSame(round(50000 / self::USD, 2), TransactionMath::fixMetalAmount(100, self::OZ, self::USD));

        // Enter Bill's Manual Rate prices a line by the same formula
        $this->assertEqualsWithDelta(50000.0, BillMath::metalValue(100, self::OZ, 1, false), 0.005);
        $this->assertEqualsWithDelta(50000 / self::USD, BillMath::metalValue(100, self::OZ, self::USD, true), 0.005);
    }

    public function test_the_classic_edit_and_view_pages_load_the_stored_party_exchange_rate(): void
    {
        $id = $this->fixing(1, $this->usdParty, $this->usd, self::USD, 100);

        foreach (['/editfixing?id='.$id, '/viewfixing?id='.$id] as $url) {
            $this->get($url)->assertOk()
                ->assertSee("AutoNumeric.getAutoNumericElement('#exchangeratefixmetal').set(".self::USD.' );', false)
                ->assertSee('id="to_currency_abbchange"><b>FRMUSD</b>', false);
        }

        // an AED fixing still reads 1 and AED
        $aed = $this->fixing(0, $this->aedParty, 1, 1, 100);
        $this->get('/editfixing?id='.$aed)->assertOk()
            ->assertSee("AutoNumeric.getAutoNumericElement('#exchangeratefixmetal').set(1 );", false)
            ->assertSee('id="to_currency_abbchange"><b>AED</b>', false);
    }

    public function test_a_classic_save_of_the_edit_page_keeps_the_rate_and_the_amount(): void
    {
        $id = $this->fixing(1, $this->usdParty, $this->usd, self::USD, 100);
        $before = DB::table('tbl_fix_metal')->where('id', $id)->first();

        // what the page now posts back untouched (its inputs as loaded)
        $this->post('/editfixing?id='.$id, [
            'saveeditfixmetal' => '1', 'fixingrefnumber' => 'FRM', 'typefixmetal' => 1, 'metalozrate' => self::OZ,
            'metalgrate' => 500, 'metalexchangerate' => self::USD_AED, 'date' => '01/02/2026', 'party' => $this->usdParty,
            'currency' => $this->usd, 'exchangeratefixmetal' => self::USD, 'memo' => 'FRM', 'pweight' => 100,
            'amount' => $before->amount, 'fixmetalbranch' => $this->branch,
        ])->assertRedirect('/viewfixings');

        $after = DB::table('tbl_fix_metal')->where('id', $id)->first();
        $this->assertEqualsWithDelta(self::USD, (float) $after->exchangerate, 1e-9);
        $this->assertEqualsWithDelta(13614.70, (float) $after->amount, 0.005);
    }

    public function test_the_panel_creates_buy_and_sell_fixings_for_aed_and_non_aed_parties(): void
    {
        foreach ([[0, $this->aedParty, 1.0, 50000.0], [1, $this->usdParty, self::USD, round(50000 / self::USD, 2)]] as [$type, $party, $rate, $amount]) {
            Livewire::test(ListFixMetals::class)
                ->mountAction('create', ['branch' => $this->branch])
                ->fillForm(['type' => $type])
                ->fillForm(['party' => $party])
                ->assertSchemaStateSet(['exchangerate' => $rate])
                ->fillForm(['metalozrate' => self::OZ])
                ->assertSchemaStateSet(['metalgrate' => 500.0])
                ->fillForm(['pweight' => 100, 'date' => '2026-02-01'])
                ->assertSchemaStateSet(['amount' => $amount])
                ->callMountedAction()
                ->assertHasNoFormErrors();

            $row = DB::table('tbl_fix_metal')->where('party', $party)->orderByDesc('id')->first();
            $this->assertSame($type, (int) $row->type);
            $this->assertEqualsWithDelta($rate, (float) $row->exchangerate, 1e-9);
            $this->assertEqualsWithDelta($amount, (float) $row->amount, 0.005);
        }
    }

    public function test_the_panel_edit_keeps_the_stored_rate_and_recomputes_in_the_partys_currency(): void
    {
        $id = $this->fixing(1, $this->usdParty, $this->usd, self::USD, 100);

        Livewire::test(ViewFixMetal::class, ['record' => $id])
            ->mountAction('edit')
            ->assertSchemaStateSet(['exchangerate' => self::USD, 'metalozrate' => self::OZ])
            ->callMountedAction()
            ->assertHasNoFormErrors();
        $row = DB::table('tbl_fix_metal')->where('id', $id)->first();
        $this->assertEqualsWithDelta(self::USD, (float) $row->exchangerate, 1e-9);
        $this->assertEqualsWithDelta(13614.70, (float) $row->amount, 0.005, 'an untouched save keeps the amount');

        Livewire::test(ViewFixMetal::class, ['record' => $id])
            ->mountAction('edit')
            ->fillForm(['pweight' => 91.6])
            ->assertSchemaStateSet(['amount' => round(45800 / self::USD, 2)])
            ->callMountedAction()
            ->assertHasNoFormErrors();
        $this->assertEqualsWithDelta(round(45800 / self::USD, 2), (float) DB::table('tbl_fix_metal')->where('id', $id)->value('amount'), 0.005);
    }
}
