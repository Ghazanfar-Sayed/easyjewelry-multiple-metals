<?php

namespace Tests\Feature;

use App\Models\User;
use App\Filament\Support\BillMath;
use App\Filament\Support\InvoiceMath;
use App\Filament\Support\KaratPricing;
use App\Services\GoldRateFeed;
use App\Services\MetalRates;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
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

        // the gold-rate reading outlives a test (it is cached, not stored), so each test starts clean
        Cache::forget(GoldRateFeed::CACHE_KEY);
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    public function test_every_karat_in_use_gets_a_rate(): void
    {
        $karats = DB::table('tbl_item')->where('metal_type_id', \App\Support\Metal::GOLD)->distinct()->pluck('karat')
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
            // after the page's own ready handler, which writes today's rate into Rate (Ounce):
            // applied before it, the rate came back into a locked box on pages that open on Unfix
            $this->assertStringContainsString('setTimeout(window.ejApplyFixType, 0);', $body, $page.' applies it on load, after the page fills the rate');
        }

        foreach (['editinvoice?id=', 'editbill?id='] as $page) {
            $id = DB::table($page === 'editinvoice?id=' ? 'tbl_invoice' : 'tbl_bill')->value('id');

            if ($id === null) {
                continue;
            }

            $body = $this->actingAs($admin)->get('/'.$page.$id)->assertOk()->getContent();

            $this->assertStringContainsString('window.ejApplyFixType = function', $body, $page);
            $this->assertStringNotContainsString('setTimeout(window.ejApplyFixType, 0);', $body, $page.' must not restate a saved document');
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

    /*
    |--------------------------------------------------------------------------
    | "Sync Dubai rate" — App\Services\GoldRateFeed
    |--------------------------------------------------------------------------
    | Dubai Jewellery Group's own feed is never called here: it is unsupported and may be down
    | or reshaped at any time, which is exactly the thing these tests have to keep working.
    */

    /** The JSON-wrapped HTML fragment their admin-ajax action answers with. */
    private function feedFragment(array $rates = [24 => 499.50, 22 => 462.50, 21 => 443.50, 18 => 380.00, 14 => 296.50]): string
    {
        $items = '';

        foreach ($rates as $karat => $rate) {
            $items .= '<div class="sortd-gold-price-item">'
                .'<span class="sortd-gold-type">'.$karat.'K Gold</span>'
                .'<span class="sortd-gold-value">AED '.number_format($rate, 2).'</span>'
                .'</div>';
        }

        return $items.'<span class="update-dte">Updated 3 minutes ago</span>';
    }

    private function fakeFeed(array $rates = [24 => 499.50, 22 => 462.50, 21 => 443.50, 18 => 380.00, 14 => 296.50]): void
    {
        Http::fake(['*' => Http::response(['success' => true, 'data' => $this->feedFragment($rates)])]);
    }

    /**
     * A stored karat label has to resolve to the karat their panel quotes, and a label that is
     * not gold must resolve to nothing at all: fineness × 24 makes sterling silver (925) look
     * like 22K, which would price a silver line at the gold rate.
     */
    public function test_a_karat_label_resolves_to_the_karat_the_feed_quotes(): void
    {
        foreach (['18' => 18, '21' => 21, '22' => 22, '24' => 24, '24-995' => 24, '24-999' => 24, '999' => 24, '9999' => 24, '916' => 22, '750' => 18, '585' => 14] as $label => $expected) {
            $this->assertSame($expected, GoldRateFeed::karatNumber((string) $label), "karat {$label}");
        }

        foreach (['925', '800', '950', 'SILVER', 'PT', ''] as $label) {
            $this->assertNull(GoldRateFeed::karatNumber($label), "karat {$label} must not be priced as gold");
        }
    }

    public function test_the_sync_endpoint_fills_the_karats_from_the_published_rate(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        foreach (['18', '21', '22'] as $karat) {
            MetalRates::set($karat, 1.0);
        }

        $this->fakeFeed();

        $this->actingAs($admin)->post('/ajax/ajaxsynckaratrates')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('updated', 'Updated 3 minutes ago');

        $this->assertEqualsWithDelta(380.00, MetalRates::for('18'), 0.0001);
        $this->assertEqualsWithDelta(443.50, MetalRates::for('21'), 0.0001);
        $this->assertEqualsWithDelta(462.50, MetalRates::for('22'), 0.0001);

        // karat 22 and the navbar's own 22K box stay one price
        $this->assertEqualsWithDelta(462.50, (float) DB::table('tbl_config')->where('id', 1)->value('metal_rate'), 0.0001);
    }

    /** Syncing twice must report the second run as a no-op rather than inventing changes. */
    public function test_a_rate_that_already_matches_is_reported_unchanged(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        $this->fakeFeed();

        $this->actingAs($admin)->post('/ajax/ajaxsynckaratrates')->assertOk();

        $response = $this->actingAs($admin)->post('/ajax/ajaxsynckaratrates')->assertOk();

        $this->assertSame([], $response->json('changed'));
        $this->assertContains('22', $response->json('unchanged'));
    }

    /**
     * The whole point of the button's warning: DJG support nothing, so an unreachable or
     * reshaped feed has to leave every rate alone and tell the user to type them in.
     */
    public function test_an_unavailable_feed_changes_nothing_and_says_so(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        MetalRates::set('22', 455.25);

        foreach ([
            'their WAF rejects us' => Http::response('<html>403 Forbidden</html>', 403),
            'their server is down' => Http::response('', 500),
            'the panel was reshaped' => Http::response(['success' => true, 'data' => '<div>no rates here</div>']),
            'not even JSON' => Http::response('<html>hello</html>'),
        ] as $case => $answer) {
            Http::fake(['*' => $answer]);

            $response = $this->actingAs($admin)->post('/ajax/ajaxsynckaratrates')->assertOk();

            $this->assertFalse($response->json('ok'), $case);
            $this->assertStringContainsString('manually', (string) $response->json('message'), $case);
            $this->assertEqualsWithDelta(455.25, MetalRates::for('22'), 0.0001, "{$case} must not change a rate");
        }
    }

    /** A karat they publish no figure for keeps its rate and is named so the user can set it. */
    public function test_a_karat_the_feed_does_not_quote_is_reported_as_skipped(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        DB::table('tbl_metal_rate')->updateOrInsert(['karat' => '925'], ['rate' => 3.75, 'editor' => 0, 'edited_at' => now()]);

        $this->fakeFeed([24 => 499.50, 22 => 462.50]);

        $response = $this->actingAs($admin)->post('/ajax/ajaxsynckaratrates')->assertOk();

        $this->assertContains('925', $response->json('skipped'));
        $this->assertContains('18', $response->json('skipped'), '18K is not in this answer, so it must be skipped');
        $this->assertEqualsWithDelta(3.75, MetalRates::for('925'), 0.0001);
    }

    /*
    |--------------------------------------------------------------------------
    | Per-karat pricing of a Filament document line — App\Filament\Support\KaratPricing
    |--------------------------------------------------------------------------
    | The Filament forms priced every line from the document's single Rate (Ounce), so a 1 g
    | 18K line came out at purity 0.75 × 502.7174 = 377.04 where the navbar said 380.00. The
    | classic entry pages had always asked the karat first (window.ejKaratValue).
    */

    /** @return array<string, mixed> the header a document with this Rate (Ounce) submits */
    private function invoiceHeader(mixed $ounceRate, mixed $exchangerate = 1): array
    {
        return InvoiceMath::header([
            'metalozrate' => $ounceRate,
            'metalexchangerate' => InvoiceMath::usdAedRate(),
            'exchangerate' => $exchangerate,
            'invoicetax' => 2, // tax-free, so the subtotal is the line amount
        ]);
    }

    /**
     * The figures from the screenshot that started this: 1 g of 18K must be valued at the 18K
     * rate on a gross gram, not at purity × the rate the 22K box implies.
     */
    public function test_a_line_is_valued_at_its_own_karat_rate(): void
    {
        MetalRates::set('18', 380.00);
        MetalRates::set('22', 462.50);

        $header = $this->invoiceHeader(fetchgoldrate());

        // subtotal 0, so totalmaking is exactly -(metal value) — the state in the screenshot
        $line = InvoiceMath::recomputeLine(
            ['karat' => '18', 'purity' => '0.75', 'gweight' => '1', 'quantity' => 1, 'subtotal' => '0', 'taxable' => 0],
            $header,
            InvoiceMath::RETAIL,
        );

        $this->assertEqualsWithDelta(-380.00, InvoiceMath::num($line['totalmaking']), 0.005, '1 g of 18K is 380.00, not purity x the document rate');

        // and the gross gram is what is priced, so 2 g is twice as much
        $line = InvoiceMath::recomputeLine(
            ['karat' => '18', 'purity' => '0.75', 'gweight' => '2', 'quantity' => 1, 'subtotal' => '0', 'taxable' => 0],
            $header,
            InvoiceMath::RETAIL,
        );

        $this->assertEqualsWithDelta(-760.00, InvoiceMath::num($line['totalmaking']), 0.005);
    }

    /** The other line from the screenshot: 24K-999.9 at the 24K rate, not 462.50 / 0.92. */
    public function test_a_24k_line_is_not_derived_from_the_22k_box(): void
    {
        MetalRates::set('24-9999', 499.50);

        $line = InvoiceMath::recomputeLine(
            ['karat' => '24-9999', 'purity' => '1', 'gweight' => '1', 'quantity' => 1, 'subtotal' => '0', 'taxable' => 0],
            $this->invoiceHeader(fetchgoldrate()),
            InvoiceMath::RETAIL,
        );

        $this->assertEqualsWithDelta(-499.50, InvoiceMath::num($line['totalmaking']), 0.005);
        $this->assertNotEqualsWithDelta(-502.72, InvoiceMath::num($line['totalmaking']), 0.005, 'the hard-coded 0.92 of fetchgoldrate() must not price the line');
    }

    /**
     * Rate (Ounce) = 0 is how an Unfix document says "the metal is not valued here, only the
     * making is charged". A karat priced in the navbar must not quietly value it anyway — the
     * same guard the classic ejKaratValue() carries.
     */
    public function test_an_unfix_document_still_prices_no_gold(): void
    {
        MetalRates::set('18', 380.00);

        $line = InvoiceMath::recomputeLine(
            ['karat' => '18', 'purity' => '0.75', 'gweight' => '1', 'quantity' => 1, 'subtotal' => '1000', 'taxable' => 0],
            $this->invoiceHeader(0),
            InvoiceMath::RETAIL,
        );

        $this->assertEqualsWithDelta(1000.00, InvoiceMath::num($line['totalmaking']), 0.005, 'an Unfix line charges the making only');
    }

    /** A karat with no rate (0) keeps the pure-weight formula, so nothing changes until one is set. */
    public function test_an_unpriced_karat_falls_back_to_the_pure_weight_formula(): void
    {
        MetalRates::set('18', 0);

        $ounceRate = fetchgoldrate();

        $line = InvoiceMath::recomputeLine(
            ['karat' => '18', 'purity' => '0.75', 'gweight' => '1', 'quantity' => 1, 'subtotal' => '0', 'taxable' => 0],
            $this->invoiceHeader($ounceRate),
            InvoiceMath::RETAIL,
        );

        $expected = InvoiceMath::retailMetalValue(0.75, $ounceRate, 1);

        $this->assertEqualsWithDelta(-$expected, InvoiceMath::num($line['totalmaking']), 0.005);
        $this->assertEqualsWithDelta(377.04, $expected, 0.005, 'the formula the screenshot showed');
    }

    /** A line whose karat is not a gold karat at all is never priced as gold. */
    public function test_a_silver_line_is_not_priced_from_a_gold_karat(): void
    {
        $this->assertNull(KaratPricing::metalValue(
            ['karat' => '925', 'gweight' => '1'],
            fetchgoldrate(),
            1,
        ), 'sterling silver must fall through to the page formula');
    }

    /**
     * A karat rate is a base-currency price, so the retail pages — whose own formula divides the
     * metal value by the party's exchange rate — convert it, and the wholesale pages do not.
     */
    public function test_the_exchange_rate_is_applied_only_where_the_page_applies_it(): void
    {
        MetalRates::set('18', 380.00);

        $line = ['karat' => '18', 'gweight' => '1'];

        $this->assertEqualsWithDelta(95.00, KaratPricing::metalValue($line, fetchgoldrate(), 4), 0.0001, 'retail divides by the exchange rate');
        $this->assertEqualsWithDelta(380.00, KaratPricing::metalValue($line, fetchgoldrate()), 0.0001, 'wholesale does not');
    }

    /**
     * Enter Bill's "Karat Rates" toggle: disconnected, a line prices from the bill's own manual
     * Rate (Ounce) even though its karat carries a navbar rate; connected (the default) it does not.
     */
    public function test_a_bill_disconnected_from_the_karat_rates_prices_from_its_own_ounce_rate(): void
    {
        MetalRates::set('18', 380.00);

        $line = ['karat' => '18', 'purity' => '0.75', 'gweight' => '1', 'quantity' => 1, 'subtotal' => '0', 'taxable' => 0];
        $header = ['billtax' => 2, 'metalozrate' => 2000, 'exchangerate' => 1];

        $connected = BillMath::recomputeLine($line, $header, BillMath::RETAIL, true);
        $manual = BillMath::recomputeLine($line, $header + ['karatrates' => false], BillMath::RETAIL, true);

        $this->assertEqualsWithDelta(-380.00, BillMath::n($connected['totalmaking']), 0.005, 'connected: the 18K rate');
        $this->assertEqualsWithDelta(-BillMath::metalValue(0.75, 2000, 1, true), BillMath::n($manual['totalmaking']), 0.005, 'manual: 0.75 g pure at $2000/oz');
    }

    /*
    |--------------------------------------------------------------------------
    | The sync the invoice entry pages run on load
    |--------------------------------------------------------------------------
    | An invoice is written at today's rate, so the entry pages fetch it themselves. That turns
    | one button press into a request per page load, which DJG — who support none of this —
    | would feel, so an automatic run replays the reading the server remembers.
    */

    /** An automatic run reuses the remembered reading instead of asking DJG again. */
    public function test_the_automatic_sync_does_not_ask_the_feed_on_every_page_load(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        Cache::forget(GoldRateFeed::CACHE_KEY);
        $this->fakeFeed();

        $this->actingAs($admin)->post('/ajax/ajaxsynckaratrates', ['auto' => 1])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('auto', true);

        foreach (range(1, 5) as $ignored) {
            $this->actingAs($admin)->post('/ajax/ajaxsynckaratrates', ['auto' => 1])->assertJsonPath('ok', true);
        }

        Http::assertSentCount(1);
    }

    /** Pressing the button asks for the rate now, whatever is remembered. */
    public function test_the_button_always_asks_the_feed(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        Cache::forget(GoldRateFeed::CACHE_KEY);
        $this->fakeFeed();

        $this->actingAs($admin)->post('/ajax/ajaxsynckaratrates', ['auto' => 1])->assertOk();
        $this->actingAs($admin)->post('/ajax/ajaxsynckaratrates')->assertOk()->assertJsonPath('auto', false);
        $this->actingAs($admin)->post('/ajax/ajaxsynckaratrates')->assertOk();

        Http::assertSentCount(3); // the automatic one, then both presses
    }

    /**
     * An outage must not be retried on every page load — each retry would sit out the full
     * timeout and leave the till waiting while DJG are already known to be down.
     */
    public function test_an_outage_is_remembered_so_it_is_not_retried_on_every_load(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        Cache::forget(GoldRateFeed::CACHE_KEY);
        Http::fake(['*' => Http::response('', 503)]);

        foreach (range(1, 4) as $ignored) {
            $this->actingAs($admin)->post('/ajax/ajaxsynckaratrates', ['auto' => 1])
                ->assertOk()
                ->assertJsonPath('ok', false);
        }

        Http::assertSentCount(1);

        // but the button still gets a real attempt
        $this->actingAs($admin)->post('/ajax/ajaxsynckaratrates')->assertOk()->assertJsonPath('ok', false);

        Http::assertSentCount(2);
    }

    /** The invoice entry pages run it; a saved invoice keeps the rate it was written with. */
    public function test_only_the_invoice_entry_pages_sync_on_load(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        foreach (['createinvoice?branch=1', 'createinvoicewholesale?branch=1'] as $page) {
            $this->actingAs($admin)->get('/'.$page)
                ->assertOk()
                ->assertSee('window.ejSyncKaratRates({ auto: true });', escape: false);
        }

        // the dropdown is everywhere, the automatic run is not
        $this->actingAs($admin)->get('/dailyreport')
            ->assertOk()
            ->assertSee('window.ejSyncKaratRates', escape: false)
            ->assertDontSee('window.ejSyncKaratRates({ auto: true });', escape: false);

        if ($id = DB::table('tbl_invoice')->value('id')) {
            $this->actingAs($admin)->get('/editinvoice?id='.$id)
                ->assertOk()
                ->assertDontSee('window.ejSyncKaratRates({ auto: true });', escape: false);
        }
    }

    /** The Filament invoice create page carries the same automatic run; other panel pages do not. */
    public function test_the_filament_invoice_page_syncs_on_load(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        $this->actingAs($admin)->get('/admin/invoices/create')
            ->assertOk()
            ->assertSee('syncRates({ auto: true })', escape: false);

        $this->actingAs($admin)->followingRedirects()->get('/admin')
            ->assertOk()
            ->assertSee('ej-rates__sync', escape: false)
            ->assertDontSee('syncRates({ auto: true })', escape: false);
    }

    /** Both headers carry the button that drives all of the above. */
    public function test_both_headers_carry_the_sync_button(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        $this->actingAs($admin)->get('/dailyreport')
            ->assertOk()
            ->assertSee('ej-karat-sync', escape: false)
            ->assertSee('Sync Dubai rate', escape: false)
            ->assertSee('ajaxsynckaratrates', escape: false);

        $this->actingAs($admin)->followingRedirects()->get('/admin')
            ->assertOk()
            ->assertSee('ej-rates__sync', escape: false)
            ->assertSee('syncRates()', escape: false);
    }
}
