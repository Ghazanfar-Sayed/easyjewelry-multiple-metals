<?php

namespace Tests\Feature;

use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Resources\Invoices\Pages\EditInvoice;
use App\Filament\Support\InvoiceMath;
use App\Filament\Support\ItemPicker;
use App\Filament\Support\KaratPricing;
use App\Models\Role;
use App\Models\User;
use App\Services\EInvoice\PostingService;
use App\Services\GoldRateFeed;
use App\Services\MetalRates;
use App\Services\SiteConfig;
use App\Support\ClosingDate;
use App\Support\LegacyAccess;
use App\Support\PostedDocument;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Sales invoices get the purchase bill's "Karat Rates" switch: connected (the default), every line
 * is priced at the navbar karat rates — typed by hand or synced automatically from the online feed;
 * disconnected ("Manual Rate"), every line prices from the invoice's own Rate (Ounce). The choice is
 * not stored on the invoice, exactly like the bill.
 *
 * One 18K line of 10 g gross (7.5 g pure), sold for 5000 tax-free at a Rate (Ounce) of $2000:
 *   connected: metal 10 × 380 = 3800, making 1200
 *   manual:    metal (7.5 / grams per ounce) × 2000, making 5000 − that
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/InvoiceKaratRatesTest.php
 */
class InvoiceKaratRatesTest extends TestCase
{
    use InsertsLegacyRows;

    private const OUNCE = 2000;

    private User $admin;

    private int $home;

    private int $item;

    private int $party;

    private int $salesman;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        Cache::forget(GoldRateFeed::CACHE_KEY);
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->admin = User::where('role', Role::ADMIN)->firstOrFail();
        $this->actingAs($this->admin);

        DB::table('tbl_config')->where('id', 1)->update(['vat_rate' => 5, 'amount_accuracy' => 2, 'weight_accuracy' => 3, 'closing_date' => null]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        DB::table('tbl_vat_return')->delete();
        $this->refreshCaches();

        $this->home = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        DB::table('tbl_invoice_number')->update(['branch_'.$this->home => (int) DB::table('tbl_invoice')->max('id') + 1]);
        $this->item = $this->row('tbl_item', ['karat' => '18', 'item_code' => 'IKR-RING', 'description' => 'IKR ring', 'standard_purity' => 0.75, 'actual_purity' => 0.75, 'barcodeable' => 2, 'taxable' => 1]);
        $this->party = $this->row('tbl_party', ['party_name' => 'IKR Customer', 'type' => 1, 'contact_number' => 'IKR-'.uniqid(), 'currency' => 1, 'branch' => $this->home, 'country' => 'AE', 'trn' => '100200300400500']);
        $this->salesman = $this->row('tbl_salesman', ['name' => 'IKR Salesman', 'branch' => $this->home, 'active' => 1]);

        MetalRates::set('18', 380.00);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        $this->refreshCaches();

        parent::tearDown();
    }

    private function refreshCaches(): void
    {
        app(SiteConfig::class)->refresh();
        ClosingDate::instance()->refresh();
        ClosingDate::instance()->refreshFiled();
        PostedDocument::forget();
        LegacyAccess::flush();
    }

    /** The making of the 18K line when priced from Rate (Ounce) alone. */
    private function manualMaking(): float
    {
        return InvoiceMath::amount(5000 - InvoiceMath::retailMetalValue(7.5, self::OUNCE, 1));
    }

    /** A classic createinvoice post of the 18K line; $extra overrides the header. */
    private function classicForm(array $extra = []): array
    {
        return $extra + [
            'savecreateinvoice' => '', 'createinvoicebranch' => $this->home, 'date' => date('d/m/Y'), 'party' => $this->party, 'currency' => 1,
            'exchangeratecreateinvoice' => 1, 'metalozrate' => self::OUNCE, 'metalgrate' => 0, 'metalexchangerate' => 3.674,
            'invoicetype' => 2, 'invoicehedgetype' => 2, 'invoicetax' => 2, 'invoiceterm' => 1, 'invoicesalesman' => $this->salesman,
            'item_id' => [$this->item], 'productdetailsid' => [0], 'productbarcodeable' => [2], 'productdesc' => ['IKR ring'],
            'productpurity' => [0.75], 'productqty' => [1], 'productgweight' => [10], 'productpweight' => [7.5],
            'productunitmaking' => [120], 'producttotalmaking' => [1200], 'productsubtotal' => [5000],
            'productvat' => [0], 'producttotal' => [5000],
            'subtotalamountshow' => 5000, 'vatamountshow' => 0, 'totalamountshow' => 5000, 'roundingamount' => 0,
            'totalquantityshow' => 1, 'totalgweightshow' => 10, 'totalpweightshow' => 7.5,
        ];
    }

    private function newestMaking(): float
    {
        $id = (int) DB::table('tbl_invoice')->where('party', $this->party)->max('id');

        return (float) DB::table('tbl_invoice_details')->where('invoice_id', $id)->value('totalmaking');
    }

    /** The Filament line of the 18K item, as the item picker fills it. */
    private function panelLine(): array
    {
        return [
            'pid' => ItemPicker::encode(ItemPicker::NONBARCODE, $this->item), 'item_id' => $this->item, 'item_details_id' => $this->item, 'barcodeable' => 2, 'taxable' => 1, 'karat' => '18',
            'description' => 'IKR panel', 'purity' => '0.750', 'quantity' => 1, 'gweight' => '10.000', 'pweight' => '7.500',
            'unitmaking' => '0.00', 'totalmaking' => '0.00', 'subtotal' => '5000.00', 'vat' => '0.00', 'total' => '5000.00',
        ];
    }

    private function fakeFeed(): void
    {
        // the same answer MetalRatesTest fakes (the feed's admin-ajax HTML fragment)
        $items = '';
        foreach ([24 => 499.50, 22 => 462.50, 21 => 443.50, 18 => 395.25] as $karat => $rate) {
            $items .= '<div class="sortd-gold-price-item"><span class="sortd-gold-type">'.$karat.'K Gold</span>'
                .'<span class="sortd-gold-value">AED '.number_format($rate, 2).'</span></div>';
        }
        Http::fake(['*' => Http::response(['success' => true, 'data' => $items.'<span class="update-dte">Updated 3 minutes ago</span>'])]);
    }

    // ------------------------------------------------------------------ classic

    public function test_a_classic_invoice_prices_at_the_karat_rates_unless_switched_to_manual(): void
    {
        // connected: no switch posted (any older page) and the switch on give the karat rate
        $this->post('/createinvoice?branch='.$this->home, $this->classicForm())->assertRedirect();
        $this->assertEqualsWithDelta(1200.00, $this->newestMaking(), 0.005, 'no switch posted: the 18K rate');

        $this->post('/createinvoice?branch='.$this->home, $this->classicForm(['karatrates' => 1]))->assertRedirect();
        $this->assertEqualsWithDelta(1200.00, $this->newestMaking(), 0.005, 'connected: the 18K rate');

        // manual: the page priced from Rate (Ounce); the server works the line out the same way
        $manual = $this->manualMaking();
        $this->post('/createinvoice?branch='.$this->home, $this->classicForm([
            'karatrates' => 0, 'productunitmaking' => [$manual / 10], 'producttotalmaking' => [$manual],
        ]))->assertRedirect();
        $this->assertEqualsWithDelta($manual, $this->newestMaking(), 0.005, 'manual: priced from Rate (Ounce)');
        $this->assertNotEqualsWithDelta(1200.00, $manual, 1, 'the two prices differ, so the test tells them apart');

        // the switch is a choice for one save, never a column of the invoice
        $this->assertFalse(Schema::hasColumn('tbl_invoice', 'karatrates'));
    }

    public function test_every_classic_invoice_entry_page_shows_the_switch_and_the_edit_and_print_pages_do_not(): void
    {
        foreach (['createinvoice', 'createinvoice1', 'createinvoice2', 'createinvoicewholesale'] as $page) {
            $this->get('/'.$page.'?branch='.$this->home)->assertOk()
                ->assertSee('ej-karat-link', false)
                ->assertSee('name="karatrates"', false);
        }

        $this->post('/createinvoice?branch='.$this->home, $this->classicForm())->assertRedirect();
        $id = (int) DB::table('tbl_invoice')->where('party', $this->party)->max('id');

        // a saved invoice opens and prints exactly as before: no switch on the edit or print pages
        $this->get('/editinvoice?id='.$id)->assertOk()->assertDontSee('name="karatrates"', false);
        foreach (['/invoice?id=', '/invoice1?id=', '/invoice2?id='] as $print) {
            $this->get($print.$id)->assertOk()->assertDontSee('ej-karat-link', false)->assertDontSee('Manual Rate');
        }
    }

    // ------------------------------------------------------------------ automatic (online feed)

    public function test_automatic_rates_from_the_online_feed_price_the_invoice_lines(): void
    {
        $this->fakeFeed();

        // what the invoice entry pages run on load
        $this->post('/ajax/ajaxsynckaratrates', ['auto' => 1])->assertOk()->assertJsonPath('ok', true);
        $this->assertEqualsWithDelta(395.25, MetalRates::for('18'), 0.0001);

        $header = InvoiceMath::header(['metalozrate' => self::OUNCE, 'exchangerate' => 1, 'invoicetax' => 2]);
        $line = InvoiceMath::recomputeLine($this->panelLine(), $header, InvoiceMath::RETAIL);
        $this->assertEqualsWithDelta(5000 - 3952.50, InvoiceMath::num($line['totalmaking']), 0.005, 'the synced 18K rate');

        // manual ignores the synced rate
        $manual = InvoiceMath::recomputeLine($this->panelLine(), InvoiceMath::header(['metalozrate' => self::OUNCE, 'exchangerate' => 1, 'invoicetax' => 2, 'karatrates' => false]), InvoiceMath::RETAIL);
        $this->assertEqualsWithDelta($this->manualMaking(), InvoiceMath::num($manual['totalmaking']), 0.005);
    }

    public function test_the_switch_reads_the_way_both_uis_post_it(): void
    {
        foreach ([[[], true], [['karatrates' => null], true], [['karatrates' => true], true], [['karatrates' => '1'], true],
            [['karatrates' => false], false], [['karatrates' => '0'], false], [['karatrates' => 0], false], [['karatrates' => 'false'], false]] as [$header, $linked]) {
            $this->assertSame($linked, KaratPricing::linked($header), json_encode($header));
        }
    }

    // ------------------------------------------------------------------ panel

    public function test_a_panel_invoice_has_the_switch_and_saves_with_the_chosen_rate(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $page = Livewire::test(CreateInvoice::class)
            ->set('data.branch', $this->home)
            ->set('data.party', $this->party)
            ->set('data.date', date('Y-m-d'))
            ->set('data.salesman', $this->salesman)
            ->set('data.invoicetype', 2)
            ->set('data.invoicehedgetype', 2)
            ->set('data.invoicetax', 2)
            ->set('data.metalozrate', self::OUNCE)
            ->set('data.items', ['a' => $this->panelLine()])
            ->set('data.payments', []);

        $this->assertTrue($page->get('data.karatrates'), 'a new invoice starts connected');

        $page->set('data.karatrates', false);
        $this->assertEqualsWithDelta($this->manualMaking(), InvoiceMath::num($page->get('data.items.a.totalmaking')), 0.005, 'manual: from Rate (Ounce)');

        $page->set('data.karatrates', true);
        $this->assertEqualsWithDelta(1200.00, InvoiceMath::num($page->get('data.items.a.totalmaking')), 0.005, 'connected: the 18K rate');

        $page->set('data.karatrates', false)->call('create')->assertHasNoErrors();
        $this->assertEqualsWithDelta($this->manualMaking(), $this->newestMaking(), 0.005, 'saved as priced');
        $id = (int) DB::table('tbl_invoice')->where('party', $this->party)->max('id');

        // the edit page opens connected (nothing stored), and switching it off re-prices from the invoice's own rate
        $edit = Livewire::test(EditInvoice::class, ['record' => $id]);
        $this->assertTrue($edit->get('data.karatrates'));
        $key = array_key_first($edit->get('data.items'));
        $this->assertEqualsWithDelta($this->manualMaking(), InvoiceMath::num($edit->get('data.items.'.$key.'.totalmaking')), 0.005, 'opens with the stored figures');

        $edit->set('data.karatrates', false)->call('save')->assertHasNoErrors();
        $this->assertEqualsWithDelta($this->manualMaking(), $this->newestMaking(), 0.005);
    }

    public function test_a_posted_invoice_stays_locked(): void
    {
        DB::table('tbl_config')->where('id', 1)->update(['einvoice_start_date' => date('Y-m-d', strtotime('-60 days'))]);
        $this->refreshCaches();

        $this->post('/createinvoice?branch='.$this->home, $this->classicForm(['invoicetax' => 1, 'karatrates' => 0,
            'productvat' => [250], 'producttotal' => [5250], 'vatamountshow' => 250, 'totalamountshow' => 5250]))->assertRedirect();
        $id = (int) DB::table('tbl_invoice')->where('party', $this->party)->max('id');
        app(PostingService::class)->post('invoice', $id, (int) $this->admin->userid);
        PostedDocument::forget();

        $this->get('/editinvoice?id='.$id)->assertRedirect('/viewinvoice?id='.$id);
        $this->post('/editinvoice?id='.$id, ['party' => $this->party, 'karatrates' => 0])->assertRedirect('/viewinvoice?id='.$id);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(EditInvoice::class, ['record' => $id])->assertRedirect();
    }
}
