<?php

namespace Tests\Feature;

use App\Filament\Resources\Bills\Pages\ListBills;
use App\Filament\Resources\Bills\Pages\ViewBill;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Support\InvoiceMath;
use App\Models\Bill;
use App\Models\Invoice;
use App\Models\User;
use App\Services\SiteConfig;
use App\Support\BalanceCache;
use App\Support\DocumentHedgeVoucher;
use App\Support\HedgeFixing;
use App\Support\RcmPrint;
use App\Support\VoidRegister;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The RCM (reverse charge) print of invoices and bills, ?format=rcm (App\Support\RcmPrint; user, 2026-12-26),
 * after the client's sample: a Fix + Hedge invoice of 565.80 g at 0.880 = 497.904 g pure, making 5,375.00,
 * gold 217,902.00, VAT 268.75 on the making, 223,545.75 due, and its Purchase Hedging as page 2.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/RcmPrintTest.php
 */
class RcmPrintTest extends TestCase
{
    use InsertsLegacyRows;

    protected const TRN = '100123456700003';

    protected User $admin;

    protected int $home;

    protected int $item;

    protected int $salesman;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        DocumentHedgeVoucher::flush();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        DB::table('tbl_config')->where('id', 1)->update(['vat_rate' => 5, 'amount_accuracy' => 2, 'weight_accuracy' => 3, 'closing_date' => null, 'classic_ui' => 1,
            'trn' => '100555666700003', 'company_name' => 'Gold Souk Jewellers LLC', 'company_address' => 'Suite 105, Hind Plaza Building 8, Deira Gold Souk',
            'emirate' => 'DXB', 'country' => 'AE', 'print_language' => 'en', 'vat_tax_free_sales_code' => 'ZR', 'vat_rc_purchases' => 1]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        app(SiteConfig::class)->refresh();

        $this->home = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        DB::table('tbl_invoice_number')->update(['branch_'.$this->home => (int) DB::table('tbl_invoice')->max('id') + 1]);
        $this->item = $this->row('tbl_item', ['karat' => '', 'item_code' => 'RCM'.uniqid(), 'description' => '21K GOLD JEWELLERY', 'standard_purity' => 0.88,
            'actual_purity' => 0.88, 'barcodeable' => 2, 'taxable' => 1, 'vat_code_id' => DB::table('tbl_vat_code')->where('code', 'SR')->value('id')]);
        $this->salesman = $this->row('tbl_salesman', ['name' => 'RCM Salesman', 'branch' => $this->home, 'active' => 1]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();
        BalanceCache::flush();
        DocumentHedgeVoucher::flush();

        parent::tearDown();
    }

    public function test_a_hedged_fix_invoice_prints_the_clients_sample_in_both_uis(): void
    {
        $id = $this->document('invoice', HedgeFixing::FIX, HedgeFixing::HEDGE);

        foreach (['/admin/print/invoice/'.$id.'?format=rcm', '/invoice?id='.$id.'&format=rcm', '/invoice?id='.$id.'&layout=wholesale&format=rcm'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $pages = explode('<div class="rcm-page', $html);
            $this->assertCount(3, $pages, $url.': the invoice and its hedging');
            [, $invoice, $hedging] = array_map($this->text(...), $pages);

            $rate = 'GOZ '.number_format((float) DB::table('tbl_invoice')->where('id', $id)->value('metalozrate'), 2);
            foreach (['Tax Invoice', 'Fixed Gold @ '.$rate, "Customer's Copy", 'RCM DEALER LLC', 'TRN: '.self::TRN, 'TRN: 100555666700003',
                'Document No MSF-'.$id, 'Txn Mode Fix + Hedge', 'Salesman RCM Salesman',
                '1 21K GOLD JEWELLERY 1 565.800 0.880 497.904 9.50 5,375.00 217,902.00 223,277.00',
                'TOTALS 1 565.800 497.904 5,375.00 217,902.00 223,277.00',
                '*VAT 5 5,375.00 268.75 5 % 5,643.75', '**RCM 217,902.00 217,902.00', 'TOTALS 223,277.00 268.75 223,545.75',
                '*VAT @ 5% (+) 268.75', 'TOTAL AMOUNT DUE AED 223,545.75',
                'DEBITED AED 223,545.75 UAE DIRHAMS TWO HUNDRED TWENTY THREE THOUSAND FIVE HUNDRED FORTY FIVE AND SEVENTY FIVE FILS ONLY',
                'This is a Fixed Metal Invoice', 'hedged by PHV-'.$id, 'Cabinet Decision No. (127) of 2024', 'VAT liability only towards the making charges',
                "Customer's Name & Signature"] as $expected) {
                $this->assertStringContainsString($expected, $invoice, $url.' page 1');
            }
            $this->assertStringNotContainsString('DEBITED GOLD', $invoice, $url.': a Fix invoice is owed in money');

            foreach (['Purchase Hedging', 'Fixing Gold', "Supplier's Copy", 'Document No PHV-'.$id, 'BOUGHT PURE GMS . . . . . 497.904', 'FIXED @ . . . . . '.$rate,
                'EQUIVALENT VALUE . . . . . AED 217,902.00', 'CREDITED AED 217,902.00 UAE DIRHAMS TWO HUNDRED SEVENTEEN THOUSAND NINE HUNDRED TWO ONLY',
                'DEBITED GOLD 497.904 PURE GOLD FOUR HUNDRED NINETY SEVEN GRAMS AND NINE HUNDRED FOUR MILLIGRAMS ONLY',
                'HEDGING FOR MSF-'.$id.' @ '.$rate] as $expected) {
                $this->assertStringContainsString($expected, $hedging, $url.' page 2');
            }
            $this->assertStringNotContainsString('⚠', $html, $url.': a registered customer with a declaration needs no warning');
        }

        $this->assertDatabaseHas('tbl_invoice_audit', ['invoice_id' => $id, 'action' => 'Printed']);
        $this->assertStringNotContainsString('rcm-page', $this->get('/admin/print/invoice/'.$id)->assertOk()->getContent(), 'the everyday print is unchanged');
    }

    public function test_an_unfix_invoice_is_due_the_making_and_vat_and_the_grams(): void
    {
        $id = $this->document('invoice', HedgeFixing::UNFIX, HedgeFixing::WITHOUT);
        $pages = $this->pages('/admin/print/invoice/'.$id.'?format=rcm');
        $this->assertCount(1, $pages, 'no hedging, no page 2');
        foreach (['Unfixed Gold @', 'Document No MSU-'.$id, '**RCM 217,902.00 217,902.00', 'Metal value, settled in grams (−) 217,902.00', 'TOTAL AMOUNT DUE AED 5,643.75',
            'DEBITED AED 5,643.75 UAE DIRHAMS FIVE THOUSAND SIX HUNDRED FORTY THREE AND SEVENTY FIVE FILS ONLY', 'DEBITED GOLD 497.904', 'This is an Unfixed Metal Invoice'] as $expected) {
            $this->assertStringContainsString($expected, $pages[0]);
        }

        // hedged: the same page, and the grams sold to the customer on page 2
        $id = $this->document('invoice', HedgeFixing::UNFIX, HedgeFixing::HEDGE);
        $pages = $this->pages('/admin/print/invoice/'.$id.'?format=rcm');
        $this->assertCount(2, $pages);
        $this->assertStringContainsString('TOTAL AMOUNT DUE AED 5,643.75', $pages[0]);
        foreach (['Sale Hedging', "Customer's Copy", 'SOLD PURE GMS . . . . . 497.904', 'DEBITED AED 217,902.00', 'CREDITED GOLD 497.904'] as $expected) {
            $this->assertStringContainsString($expected, $pages[1]);
        }
    }

    public function test_a_purchase_bill_mirrors_it_for_the_supplier_in_both_uis(): void
    {
        $id = $this->document('bill', HedgeFixing::FIX, HedgeFixing::HEDGE);
        foreach (['/admin/print/bill/'.$id.'?format=rcm', '/bill?id='.$id.'&format=rcm'] as $url) {
            $pages = $this->pages($url);
            $this->assertCount(2, $pages, $url);
            foreach (['Purchase Bill', "Supplier's Copy", 'Document No MPF-'.$id, 'Purchaser', '*VAT 5 5,375.00 268.75 5 % 5,643.75', '**RCM 217,902.00 217,902.00',
                'CREDITED AED 223,545.75', 'This is a Fixed Metal Bill', "In the supplier's account", "Supplier's Name & Signature"] as $expected) {
                $this->assertStringContainsString($expected, $pages[0], $url);
            }
            foreach (['Sale Hedging', 'Document No SHV-'.$id, 'SOLD PURE GMS . . . . . 497.904', 'DEBITED AED 217,902.00', 'CREDITED GOLD 497.904'] as $expected) {
                $this->assertStringContainsString($expected, $pages[1], $url);
            }
        }
    }

    /** A document whose VAT includes the gold value cannot say "RCM": its button is greyed out with the reason. */
    public function test_it_is_offered_only_where_the_gold_value_carries_no_vat(): void
    {
        $hedged = $this->document('invoice', HedgeFixing::FIX, HedgeFixing::HEDGE);
        $fix = $this->document('invoice', HedgeFixing::FIX, HedgeFixing::WITHOUT);
        $hedgedBill = $this->document('bill', HedgeFixing::FIX, HedgeFixing::HEDGE);
        $fixBill = $this->document('bill', HedgeFixing::FIX, HedgeFixing::WITHOUT);

        foreach (['invoice' => [$hedged, $fix, ViewInvoice::class, ListInvoices::class, Invoice::class], 'bill' => [$hedgedBill, $fixBill, ViewBill::class, ListBills::class, Bill::class]] as $kind => [$yes, $no, $view, $list, $model]) {
            $this->assertNull(RcmPrint::problem($kind, $model::find($yes)));
            $this->assertStringContainsString('choose Hedge', (string) RcmPrint::problem($kind, $model::find($no)));

            // the panel: view page and list
            Livewire::test($view, ['record' => $yes])->assertActionEnabled('printRcm')->assertActionHasUrl('printRcm', url('/admin/print/'.$kind.'/'.$yes.'?format=rcm'));
            Livewire::test($view, ['record' => $no])->assertActionVisible('printRcm')->assertActionDisabled('printRcm');
            Livewire::test($list)->assertTableActionEnabled('printRcm', $yes)->assertTableActionDisabled('printRcm', $no);

            // Classic: view page and list
            $button = fn (string $html, int $id): string => preg_match('~<a[^>]*href="[^"]*/'.$kind.'\?id='.$id.'&amp;format=rcm"[^>]*>~', $html, $m) ? $m[0] : '';
            foreach (['/view'.$kind.'?id=%d', '/view'.$kind.'s?period=today'] as $page) {
                $enabled = $button($this->get(sprintf($page, $yes))->assertOk()->getContent(), $yes);
                $disabled = $button($this->get(sprintf($page, $no))->assertOk()->getContent(), $no);
                $this->assertNotSame('', $enabled, $page);
                $this->assertStringNotContainsString('disabled', $enabled, $page);
                $this->assertStringContainsString('choose Hedge', $disabled, $page);
                $this->assertStringContainsString('aria-disabled', $disabled, $page);
            }

            // asked for by its address: the reason, never a sheet
            $this->get('/admin/print/'.$kind.'/'.$no.'?format=rcm')->assertOk()->assertSee('No RCM print for this document')->assertDontSee('VAT Summary');
        }

        // a hedged invoice saved when hedged documents were still taxed on the whole amount
        DB::table('tbl_invoice')->where('id', $hedged)->update(['vat' => 11163.85]);
        $this->assertStringContainsString('includes the gold value', (string) RcmPrint::problem('invoice', Invoice::find($hedged)));
    }

    public function test_a_tax_free_sale_prints_it_only_under_the_reverse_charge(): void
    {
        // to a registered dealer with a declaration: everything is under the reverse charge, no VAT at all
        $rc = $this->document('invoice', HedgeFixing::FIX, HedgeFixing::WITHOUT, tax: 2);
        $this->assertSame('RC', DB::table('tbl_invoice_details')->where('invoice_id', $rc)->value('vat_code'));
        [$page] = $this->pages('/admin/print/invoice/'.$rc.'?format=rcm');
        foreach (['**RCM 223,277.00 223,277.00', 'TOTALS 223,277.00 0.00 223,277.00', 'TOTAL AMOUNT DUE AED 223,277.00', 'does not contain any VAT liability'] as $expected) {
            $this->assertStringContainsString($expected, $page);
        }
        Livewire::test(ViewInvoice::class, ['record' => $rc])->assertActionEnabled('printRcm')->assertActionDisabled('print');

        // to anyone else it is zero rated, not reverse charge
        $retail = $this->document('invoice', HedgeFixing::FIX, HedgeFixing::WITHOUT, tax: 2, party: $this->party('Walk-in', false));
        $this->assertStringContainsString('reverse charge', (string) RcmPrint::problem('invoice', Invoice::find($retail)));
    }

    /** Hedged and taxed, but of an item without VAT (bars): zero rated, so the sheet may not declare a reverse charge. */
    public function test_a_zero_rated_hedged_document_has_no_rcm_print(): void
    {
        foreach (['invoice', 'bill'] as $kind) {
            $id = $this->document($kind, HedgeFixing::FIX, HedgeFixing::HEDGE);
            $this->assertNull(RcmPrint::problem($kind, DB::table('tbl_'.$kind)->find($id)));

            DB::table('tbl_'.$kind.'_details')->where($kind.'_id', $id)->update(['vat' => 0, 'vat_code' => 'ZR']);
            DB::table('tbl_'.$kind)->where('id', $id)->update(['vat' => 0]);
            $this->assertStringContainsString('No line of this '.$kind, (string) RcmPrint::problem($kind, DB::table('tbl_'.$kind)->find($id)));
            $this->get('/admin/print/'.$kind.'/'.$id.'?format=rcm')->assertOk()->assertDontSee('Declaration Note');
        }
    }

    /** The reverse charge is between registered dealers and needs the buyer's declaration: said on the screen, not printed. */
    public function test_it_warns_when_the_party_does_not_qualify(): void
    {
        $noDeclaration = $this->party('Dealer without declaration', true);
        DB::table('tbl_party')->where('id', $noDeclaration)->update(['rc_declaration_date' => null]);
        foreach ([[$this->party('Walk-in', false), 'not saved as VAT registered'], [$noDeclaration, 'No reverse-charge declaration']] as [$party, $warning]) {
            $id = $this->document('invoice', HedgeFixing::FIX, HedgeFixing::HEDGE, party: $party);
            $html = $this->get('/admin/print/invoice/'.$id.'?format=rcm')->assertOk()->getContent();
            $this->assertMatchesRegularExpression('~<div class="rcm-note no-print">.*'.$warning.'~s', $html);
        }
    }

    public function test_stones_rounding_and_a_void_are_on_the_sheet(): void
    {
        $id = $this->document('invoice', HedgeFixing::FIX, HedgeFixing::HEDGE);
        // 1,000.00 of stones on the line and 0.75 rounded off the total
        DB::table('tbl_invoice_details')->where('invoice_id', $id)->update(['stone_weight' => 2, 'stone_value' => 1000, 'subtotal' => 224277, 'total' => 224545.75]);
        DB::table('tbl_invoice')->where('id', $id)->update(['subtotal' => 224277, 'roundoff' => 0.75, 'total' => 224545, 'totalmaking' => 6643.75, 'totalstoneweight' => 2, 'totalstonevalue' => 1000]);
        [$page] = $this->pages('/admin/print/invoice/'.$id.'?format=rcm');
        foreach (['Stone Value', '**RCM 217,902.00 217,902.00', 'Stones 0% 1,000.00 1,000.00', 'TOTALS 224,277.00 268.75 224,545.75', 'Round Off (−) 0.75', 'TOTAL AMOUNT DUE AED 224,545.00'] as $expected) {
            $this->assertStringContainsString($expected, $page);
        }

        VoidRegister::setReason('Test');
        DB::table('tbl_invoice')->where('id', $id)->update(['voided_at' => now(), 'voided_by' => $this->admin->userid, 'void_reason' => 'Test']);
        $this->get('/admin/print/invoice/'.$id.'?format=rcm')->assertOk()->assertSee('ej-void-stamp');
    }

    // ------------------------------------------------------------------ helpers

    /** @return list<string> the text of every page of an RCM print */
    protected function pages(string $url): array
    {
        return array_map($this->text(...), array_slice(explode('<div class="rcm-page', $this->get($url)->assertOk()->getContent()), 1));
    }

    protected function text(string $html): string
    {
        return trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES)));
    }

    protected function party(string $name, bool $dealer, int $type = 1): int
    {
        return $this->row('tbl_party', ['party_name' => $name, 'type' => $dealer ? 2 : $type, 'contact_number' => 'RCM-'.uniqid(), 'email' => 'dealer@example.com',
            'address' => 'Office 157, Gold Center Building, Al Ras', 'currency' => 1, 'branch' => $this->home, 'country' => 'AE', 'emirate' => 'DXB']
            + ($dealer ? ['trn' => self::TRN, 'vat_registered' => 1, 'rc_declaration_date' => '2020-01-01'] : []));
    }

    /** The sample's document, saved through the Classic form of its kind: $type Fix / Unfix, $hedge, $tax 1 Tax / 2 Tax-Free. */
    protected function document(string $kind, int $type, int $hedge, int $tax = 1, ?int $party = null): int
    {
        [$gross, $purity, $pure, $making, $gold] = [565.8, 0.88, 497.904, 5375.0, 217902.0];
        $party ??= $this->party('RCM Dealer LLC', true);
        $subtotal = $gold + $making;
        $taxed = $type === HedgeFixing::FIX && $hedge !== HedgeFixing::HEDGE ? $subtotal : $making;
        $vat = $tax === 1 ? round($taxed * 0.05, 2) : 0.0;
        $form = [
            'date' => date('d/m/Y'), 'party' => $party, 'currency' => 1, 'metalozrate' => $gold * InvoiceMath::gramsPerOunceRate() / $pure, 'metalgrate' => 0, 'metalexchangerate' => 3.6725,
            'roundingamount' => 0, 'totalquantityshow' => 1, 'totalgweightshow' => $gross, 'totalpweightshow' => $pure,
            'subtotalamountshow' => $subtotal, 'vatamountshow' => $vat, 'totalamountshow' => $subtotal + $vat,
            'item_id' => [$this->item], 'productdesc' => ['21K GOLD JEWELLERY'], 'productpurity' => [$purity], 'productqty' => [1], 'productgweight' => [$gross],
            'productpweight' => [$pure], 'productunitmaking' => [round($making / $gross, 2)], 'producttotalmaking' => [$making], 'productsubtotal' => [$subtotal],
            'productvat' => [$vat], 'producttotal' => [$subtotal + $vat], 'productbarcodeable' => [2],
        ];

        if ($kind === 'bill') {
            $this->post('/enterbill?branch='.$this->home, $form + ['saveenterbill' => 1, 'enterbillbranch' => $this->home, 'exchangerateenterbill' => 1,
                'billnumber' => (int) DB::table('tbl_bill')->max('id') + 1, 'billtype' => $type, 'billhedgetype' => $hedge, 'billtax' => $tax,
                'billrefnumber' => 'RCM-'.uniqid(), 'billpurchaser' => (int) $this->admin->userid])->assertRedirect();
        } else {
            $this->post('/createinvoice?branch='.$this->home, $form + ['savecreateinvoice' => '', 'createinvoicebranch' => $this->home, 'exchangeratecreateinvoice' => 1,
                'invoicetype' => $type, 'invoicehedgetype' => $hedge, 'invoicetax' => $tax, 'invoiceterm' => 1, 'invoicesalesman' => $this->salesman, 'productdetailsid' => [0]])->assertRedirect();
        }
        $id = (int) DB::table('tbl_'.$kind)->where('party', $party)->max('id');
        $this->assertGreaterThan(0, $id, 'the '.$kind.' is saved');

        return $id;
    }
}
