<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\Support\LegacyMetalRates;
use App\Filament\Resources\TransactionMetals\Pages\ListTransactionMetals;
use App\Filament\Support\BillMath;
use App\Filament\Support\InvoiceMath;
use App\Filament\Support\ReturnMath;
use App\Filament\Support\TransactionMath;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * "Rate (Ounce)" ($/oz) <-> "Rate (g)" (AED/g) on every document form (metal transactions, fixings,
 * invoices, bills, returns) and the two report pages:
 * metalgrate = metalozrate / 31.1035 * metalexchangerate. cfg('grams_per_ounce_rate') already holds the
 * USD -> AED conversion (31.1035 x 0.27218291), so converting with it AND the exchange rate multiplied by
 * the $/AED rate twice (5000 $/oz gave 2169.9 AED/g instead of 590.61).
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/MetalRateConversionTest.php
 */
class MetalRateConversionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->actingAs(User::query()->where('role', 1)->firstOrFail());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    public function test_an_ounce_rate_converts_with_the_exchange_rate_once(): void
    {
        $this->assertSame(31.1035, (float) cfg('grams_per_ounce'));
        $this->assertEqualsWithDelta(5000 / 31.1035 * 3.674, TransactionMath::ozToG(5000, 3.674), 0.0001);
        $this->assertEqualsWithDelta(590.6088, TransactionMath::ozToG(5000, 3.674), 0.0001);
        $this->assertEqualsWithDelta(5000, TransactionMath::gToOz(TransactionMath::ozToG(5000, 3.674), 3.674), 0.01);
        $this->assertEqualsWithDelta(5000 / 31.1035 * 3.6725, TransactionMath::ozToG(5000, 3.6725), 0.0001);
    }

    public function test_every_document_helper_converts_with_the_exchange_rate_once(): void
    {
        $gram = 5000 / 31.1035 * 3.674;

        foreach ([
            'invoice' => [InvoiceMath::ounceRateToGramRate(...), InvoiceMath::gramRateToOunceRate(...)],
            'bill' => [BillMath::gramRateFromOzRate(...), BillMath::ozRateFromGramRate(...)],
            'return' => [ReturnMath::gramRateFromOzRate(...), ReturnMath::ozRateFromGramRate(...)],
        ] as $document => [$toGram, $toOunce]) {
            $this->assertEqualsWithDelta($gram, $toGram(5000, 3.674), 0.0001, $document);
            $this->assertEqualsWithDelta(5000, $toOunce($toGram(5000, 3.674), 3.674), 0.01, $document);
        }

        // The metal value formulas keep the USD -> AED-scaled divisor: 1 g of pure gold at 5000 $/oz.
        $this->assertEqualsWithDelta(5000 / 31.1035 * 3.674, BillMath::metalValue(1, 5000, 1, false), 0.01);

        // The wholesale invoice line too: 0.999 g pure at 3500 $/oz = 0.999 × Rate (g) 413.4261, not 3.674 times that.
        $this->assertEqualsWithDelta(0.999 * 3500 / 31.1035 * 3.674, InvoiceMath::wholesaleMetalValue(0.999, 3500, 3.674), 0.0001);
        $this->assertSame([413.01, 0.0, 413.01], InvoiceMath::wholesaleAmounts(0, 0.999, 3500, 3.674, 1, 0.0));

        $rates = LegacyMetalRates::rates();
        if ($rates['ozrate'] !== null) {
            $this->assertEqualsWithDelta($rates['ozrate'] / 31.1035 * $rates['exchangerate'], $rates['grate'], 1e-9);
        }
    }

    public function test_the_panel_form_fills_the_gram_rate_from_the_ounce_rate(): void
    {
        Livewire::test(ListTransactionMetals::class)
            ->mountAction('create', ['branch' => 1])
            ->set('mountedActions.0.data.metalexchangerate', 3.674)
            ->set('mountedActions.0.data.metalozrate', 5000)
            ->assertSet('mountedActions.0.data.metalgrate', TransactionMath::roundExchange(5000 / 31.1035 * 3.674))
            ->set('mountedActions.0.data.metalgrate', 590.6088)
            ->assertSet('mountedActions.0.data.metalozrate', TransactionMath::roundExchange(590.6088 * 31.1035 / 3.674));
    }

    public function test_the_classic_pages_convert_with_the_plain_grams_per_ounce(): void
    {
        foreach (['/entertransactionm?branch=1', '/fixmetal?branch=1', '/createinvoice?branch=1', '/createinvoicewholesale?branch=1',
            '/enterbill?branch=1', '/enterbillwholesale?branch=1', '/entersalesreturn?branch=1', '/enterpurchasereturn?branch=1'] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('var grams_per_ounce = 31.1035;', false)
                ->assertSee("/ grams_per_ounce )   * $('#metalexchangerate')", false);
        }
    }
}
