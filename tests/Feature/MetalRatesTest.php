<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MetalRates;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The shared per-karat gold rates of the navbar and the Filament topbar.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/MetalRatesTest.php
 */
class MetalRatesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    public function test_every_karat_in_use_gets_a_rate(): void
    {
        $karats = DB::table('tbl_item')->distinct()->pluck('karat')
            ->map(fn ($k) => trim((string) $k))->filter()->all();

        $this->assertNotEmpty($karats, 'the development database needs items');

        foreach ($karats as $karat) {
            $this->assertArrayHasKey($karat, MetalRates::all(), "karat {$karat} has no rate");
        }
    }

    /**
     * Seeding must not reprice anything: a karat starts at purity × the pure rate the 22K box
     * already implied, which is exactly what the entry pages were charging before.
     */
    public function test_seeding_keeps_todays_prices(): void
    {
        DB::table('tbl_metal_rate')->delete();
        MetalRates::sync();

        $primary = (float) DB::table('tbl_config')->where('id', 1)->value('metal_rate');
        $purities = MetalRates::purities();
        $pureRate = $primary / $purities[MetalRates::PRIMARY_KARAT];

        $this->assertEqualsWithDelta($primary, MetalRates::for('22'), 0.0001);
        $this->assertEqualsWithDelta($pureRate * $purities['18'], MetalRates::for('18'), 0.001);
        $this->assertEqualsWithDelta($pureRate * $purities['21'], MetalRates::for('21'), 0.001);
    }

    /** The navbar's 22K box and the karat 22 rate are one price, whichever one is written. */
    public function test_karat_22_is_mirrored_with_the_config_metal_rate(): void
    {
        MetalRates::set(MetalRates::PRIMARY_KARAT, 471.5);

        $this->assertEqualsWithDelta(471.5, (float) DB::table('tbl_config')->where('id', 1)->value('metal_rate'), 0.0001);
        $this->assertEqualsWithDelta(471.5, MetalRates::for('22'), 0.0001);
    }

    /** An unpriced karat (0) means "leave this one alone", not "free". */
    public function test_a_zero_rate_is_reported_as_zero(): void
    {
        MetalRates::set('18', 0);

        $this->assertSame(0.0, MetalRates::for('18'));
        $this->assertSame(0.0, MetalRates::for('a karat that does not exist'));
    }

    public function test_the_ajax_endpoint_saves_a_rate_and_refuses_an_unknown_karat(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        $this->actingAs($admin)
            ->post('/ajax/ajaxupdatekaratrate', ['karat' => '18', 'qval' => '372.50'])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertEqualsWithDelta(372.50, MetalRates::for('18'), 0.0001);

        $this->actingAs($admin)
            ->post('/ajax/ajaxupdatekaratrate', ['karat' => 'NOPE', 'qval' => '1'])
            ->assertStatus(422);
    }

    /**
     * A document that prices no gold wins over the karat rate.
     *
     * Rate (Ounce) = 0 is how an Unfix bill or invoice says "the metal is not being valued here,
     * only the making is charged". The first version of ejKaratValue() checked the karat rate
     * first, so a karat priced in the navbar silently valued the gold anyway: a 125 g unfix
     * purchase with 3,000 making showed -47,000 of making (3,000 - 125 x 400) instead of 3,000.
     */
    public function test_a_zero_ounce_rate_beats_the_karat_rate(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        $body = $this->actingAs($admin)->get('/enterbill?branch=1')->assertOk()->getContent();

        $this->assertStringContainsString("var \$ounce = \$('#metalozrate');", $body);
        $this->assertMatchesRegularExpression(
            '/if \(\$ounce\.length && ! \(window\.ejNum\(\$ounce\.val\(\)\) > 0\)\) \{\s*return window\.ejNum\(fallback\);/',
            $body,
            'ejKaratValue() must fall back to the page formula when the document prices no gold'
        );
    }

    /**
     * Choosing Unfix zeroes the document's Rate (Ounce), and only an entry page does it by
     * itself — a saved document keeps the rate it was written with until its type is changed.
     */
    public function test_unfix_zeroes_the_rate_on_entry_pages_only(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        foreach (['createinvoice?branch=1', 'enterbill?branch=1', 'entersalesreturn?branch=1', 'enterpurchasereturn?branch=1'] as $page) {
            $body = $this->actingAs($admin)->get('/'.$page)->assertOk()->getContent();

            $this->assertStringContainsString('window.ejApplyFixType = function', $body, $page);
            $this->assertStringContainsString('window.ejApplyFixType();', $body, $page.' applies it on load');
        }

        foreach (['editinvoice?id=', 'editbill?id='] as $page) {
            $id = DB::table($page === 'editinvoice?id=' ? 'tbl_invoice' : 'tbl_bill')->value('id');

            if ($id === null) {
                continue;
            }

            $body = $this->actingAs($admin)->get('/'.$page.$id)->assertOk()->getContent();

            $this->assertStringContainsString('window.ejApplyFixType = function', $body, $page);
            $this->assertStringNotContainsString('
    window.ejApplyFixType();', $body, $page.' must not restate a saved document');
        }
    }

    /**
     * The per-row recalculation must look at the item table only.
     *
     * Several pages looped `$("tbody")` — every tbody in the document. The Suggest Price modal
     * the layout includes renders one *before* the item table, and a tbody with no `.pid` makes
     * the row's AutoNumeric lookup return null; calling .set() on it throws and aborts the whole
     * handler, so Subtotal / VAT / Total stayed 0 and purchase returns saved with a zero total.
     */
    public function test_row_loops_are_scoped_to_the_item_table(): void
    {
        $offenders = [];

        foreach (glob(resource_path('views/pages/*.blade.php')) as $file) {
            foreach (file($file) as $number => $line) {
                if (str_contains($line, '$("tbody").each') || str_contains($line, "\$('tbody').each")) {
                    $offenders[] = basename($file).':'.($number + 1);
                }
            }
        }

        $this->assertSame([], $offenders, 'these pages recalculate over every tbody on the page: '.implode(', ', $offenders));
    }

    /** Both headers carry the controls, and an entry page can read a line's karat rate. */
    public function test_both_headers_and_an_entry_page_carry_the_rates(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        $this->actingAs($admin)->get('/dailyreport')
            ->assertOk()
            ->assertSee('ej-karat-rate', escape: false)
            ->assertSee('window.ejMetalRates', escape: false)
            ->assertSee('data-karat="18"', escape: false);

        $this->actingAs($admin)->get('/createinvoice?branch=1')
            ->assertOk()
            ->assertSee('window.ejKaratValue(tbody', escape: false)
            ->assertSee('class="pkarat"', escape: false);

        // /admin redirects to the panel's landing page (the Daily Report, like the legacy app)
        $this->actingAs($admin)->followingRedirects()->get('/admin')
            ->assertOk()
            ->assertSee('ej-rates__panel', escape: false)
            ->assertSee('Karat rates', escape: false);
    }
}
