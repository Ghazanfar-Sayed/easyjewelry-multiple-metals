<?php

namespace Tests\Feature;

use App\Filament\Resources\Bills\Pages\CreateBill;
use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Support\InvoiceMath;
use App\Filament\Support\ItemPicker;
use App\Filament\Support\ReturnMath;
use App\Models\User;
use App\Services\SiteConfig;
use App\Support\BalanceCache;
use App\Support\HedgeFixing;
use App\Support\MakingVat;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The VAT on the making of a taxed Unfix document follows each line's tax code (App\Support\MakingVat):
 * the header total making (tbl_bill / tbl_invoice / tbl_sales_return / tbl_purchase_return.totalmaking, the
 * party's money and the VAT every report reads off an Unfix document) is the making plus 5% on the making
 * of the standard-rated lines only. It used to be the whole making × 1.05, so a document whose only line is
 * zero rated still charged VAT on its making (making 500 → 525). Lines: SR = a taxable item, making 500;
 * ZR = a non-taxable item coded ZR, making 300; 100 g each.
 *
 * Both UIs (classic POST, Filament panel), bills and invoices; a classic sales return and the panel return
 * maths; a hedged Unfix document is taxed the same way, on the making of its SR lines only (decision
 * 2026-11-28, App\Support\HedgeFixing); a Fix document keeps making × 1.05. Rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/ZeroRatedMakingVatTest.php
 */
class ZeroRatedMakingVatTest extends TestCase
{
    use InsertsLegacyRows;

    private const RATE = 2000;

    private const GRAMS = 100;

    private const MAKING = ['SR' => 500, 'ZR' => 300];

    private User $admin;

    private int $home;

    private int $salesman;

    /** @var array<string, int> */
    private array $items = [];

    /** @var array<string, list<int>> fresh parties by kind */
    private array $parties = [];

    private float $value;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        DB::table('tbl_config')->where('id', 1)->update(['vat_rate' => 5, 'amount_accuracy' => 2, 'weight_accuracy' => 3, 'closing_date' => null,
            'vat_tax_free_sales_code' => 'ZR', 'einvoice_start_date' => '2020-01-01']);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        app(SiteConfig::class)->refresh();

        $this->home = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        DB::table('tbl_invoice_number')->update(['branch_'.$this->home => (int) DB::table('tbl_invoice')->max('id') + 1]);
        $codes = DB::table('tbl_vat_code')->pluck('id', 'code');
        $this->items['SR'] = $this->row('tbl_item', ['karat' => '', 'item_code' => 'ZRM'.uniqid(), 'description' => 'ZRM ring', 'standard_purity' => 1,
            'actual_purity' => 1, 'barcodeable' => 2, 'taxable' => 1, 'vat_code_id' => $codes['SR']]);
        $this->items['ZR'] = $this->row('tbl_item', ['karat' => '', 'item_code' => 'ZRM'.uniqid(), 'description' => 'ZRM bar 999.9', 'standard_purity' => 1,
            'actual_purity' => 1, 'barcodeable' => 2, 'taxable' => 2, 'vat_code_id' => $codes['ZR']]);
        $this->salesman = $this->row('tbl_salesman', ['name' => 'ZRM Salesman', 'branch' => $this->home, 'active' => 1]);
        $this->value = InvoiceMath::amount(InvoiceMath::retailMetalValue(self::GRAMS, self::RATE, 1));

        foreach (['bill', 'invoice'] as $kind) {
            for ($i = 0; $i < 16; $i++) {
                $this->parties[$kind][] = $this->row('tbl_party', ['party_name' => 'ZRM '.$kind.' '.uniqid(), 'type' => $kind === 'bill' ? 2 : 1,
                    'contact_number' => 'ZRM-'.uniqid(), 'currency' => 1, 'branch' => $this->home, 'country' => 'AE']
                    + ($kind === 'bill' ? ['trn' => '100'.random_int(100000000000, 999999999999), 'vat_registered' => 1] : []));
            }
        }
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();
        BalanceCache::flush();

        parent::tearDown();
    }

    public function test_an_unfix_document_charges_vat_only_on_the_making_of_its_standard_rated_lines_in_both_uis(): void
    {
        foreach (['bill', 'invoice'] as $kind) {
            $sign = $kind === 'bill' ? -1 : 1;   // a supplier is owed (−), a customer owes (+)
            foreach (['classic', 'panel'] as $ui) {
                foreach ([
                    'zero only' => [['ZR'], 300.0],
                    'mixed' => [['SR', 'ZR'], 800.0 + 25.0],
                    'standard only' => [['SR'], 525.0],
                ] as $case => [$lines, $expected]) {
                    $label = "{$kind} {$ui} Unfix {$case}";
                    $party = $this->party($kind, $label);
                    $doc = $this->create($kind, $ui, HedgeFixing::UNFIX, HedgeFixing::WITHOUT, $lines, $party);
                    $this->assertNotNull($doc, $label.' is saved');

                    $making = array_sum(array_map(fn ($l) => self::MAKING[$l], $lines));
                    $this->assertEqualsWithDelta($making, (float) $doc->subtotalmaking, 0.001, $label.': making');
                    $this->assertEqualsWithDelta($expected, (float) $doc->totalmaking, 0.001, $label.': total making = making + 5% on the SR making only');
                    $this->assertEqualsWithDelta($expected - $making, (float) $doc->vat, 0.005, $label.': the document VAT is the VAT on the making');
                    BalanceCache::flush();
                    $this->assertEqualsWithDelta($sign * $expected, (float) fetchpartbal($party)[2], 0.01, $label.': the party money');
                }
            }
        }
    }

    public function test_a_hedged_unfix_document_is_taxed_on_its_sr_making_only_and_a_fix_document_is_unchanged(): void
    {
        $v = $this->value;
        $srVat = round(($v + 500) * 0.05, 2);
        foreach (['bill', 'invoice'] as $kind) {
            foreach (['classic', 'panel'] as $ui) {
                // hedged, mixed lines: the making plus 5% of the SR line's making only (the gold is in the VAT-free fixing)
                $label = "{$kind} {$ui} Hedge mixed";
                $doc = $this->create($kind, $ui, HedgeFixing::UNFIX, HedgeFixing::HEDGE, ['SR', 'ZR'], $this->party($kind, $label));
                $this->assertNotNull($doc, $label.' is saved');
                $this->assertEqualsWithDelta(25.0, (float) $doc->vat, 0.005, $label.': VAT on the SR line\'s making only');
                $this->assertEqualsWithDelta(825.0, (float) $doc->totalmaking, 0.01, $label.': total making = making + VAT on the SR making');
                $this->assertEqualsWithDelta(2 * $v + 825, (float) $doc->total, 0.01, $label.': total = the metal value of both lines + making + VAT');

                // hedged, zero rated only: no VAT at all
                $label = "{$kind} {$ui} Hedge zero only";
                $doc = $this->create($kind, $ui, HedgeFixing::UNFIX, HedgeFixing::HEDGE, ['ZR'], $this->party($kind, $label));
                $this->assertNotNull($doc, $label.' is saved');
                $this->assertEqualsWithDelta(300.0, (float) $doc->totalmaking, 0.01, $label.': total making = making');
                $this->assertEqualsWithDelta(0.0, (float) $doc->vat, 0.005, $label.': no VAT');

                // Fix, mixed lines: total making as before (out of scope of this fix)
                $label = "{$kind} {$ui} Fix mixed";
                $doc = $this->create($kind, $ui, HedgeFixing::FIX, HedgeFixing::WITHOUT, ['SR', 'ZR'], $this->party($kind, $label));
                $this->assertNotNull($doc, $label.' is saved');
                $this->assertEqualsWithDelta($srVat, (float) $doc->vat, 0.005, $label.': VAT');
                $this->assertEqualsWithDelta(800 * 1.05, (float) $doc->totalmaking, 0.01, $label.': total making unchanged');
            }
        }
    }

    public function test_supplier_credit_on_a_zero_rated_unfix_bill_is_capped_at_its_making(): void
    {
        $cash = $this->row('tbl_account', ['name' => 'ZRM Cash', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->home]);
        foreach (['classic', 'panel'] as $ui) {
            $party = $this->party('bill', $ui.' credit');
            $this->row('tbl_transaction_currency', ['type' => 1, 'method' => 1, 'date' => date('Y-m-d'), 'party' => $party, 'currency' => 1,
                'bank_account' => $cash, 'amount' => 5000, 'memo' => 'ZRM advance', 'branch' => $this->home]);

            $this->assertNull($this->create('bill', $ui, HedgeFixing::UNFIX, HedgeFixing::WITHOUT, ['ZR'], $party, credit: 315), $ui.': no credit for VAT the bill does not charge');
            $doc = $this->create('bill', $ui, HedgeFixing::UNFIX, HedgeFixing::WITHOUT, ['ZR'], $party, credit: 300);
            $this->assertNotNull($doc, $ui.': the making is settled from the credit');
            $this->assertEqualsWithDelta(300.0, (float) $doc->supplier_credit, 0.01);
        }
    }

    public function test_a_classic_unfix_sales_return_and_the_panel_return_maths_follow_the_line_codes(): void
    {
        $party = $this->party('invoice', 'sales return');
        $before = (int) DB::table('tbl_sales_return')->max('id');
        $this->post('/entersalesreturn?branch='.$this->home, [
            'saveentersalesreturn' => 1, 'entersalesreturnbranch' => $this->home, 'party' => $party, 'date' => date('d/m/Y'),
            'salesreturntax' => 1, 'salesreturntype' => HedgeFixing::UNFIX, 'salesreturnrefnumber' => 'ZRM-SR', 'currency' => 1, 'exchangerateentersalesreturn' => 1,
            'metalozrate' => 0, 'metalgrate' => 0, 'metalexchangerate' => 3.6725, 'roundingamount' => 0,
            'item_id' => [$this->items['SR'], $this->items['ZR']], 'productdesc' => ['ZRM a', 'ZRM b'], 'productpurity' => [1, 1], 'productqty' => [1, 1],
            'productgweight' => [self::GRAMS, self::GRAMS], 'productpweight' => [self::GRAMS, self::GRAMS], 'productunitmaking' => [5, 3], 'producttotalmaking' => [500, 300],
            'productsubtotal' => [500, 300], 'productvat' => [25, 0], 'producttotal' => [525, 300], 'productbarcodeable' => [2, 2],
            'subtotalamountshow' => 800, 'vatamountshow' => 25, 'totalamountshow' => 825, 'totalquantityshow' => 2, 'totalgweightshow' => 200, 'totalpweightshow' => 200,
        ])->assertRedirect();
        $return = DB::table('tbl_sales_return')->where('id', '>', $before)->where('party', $party)->first();
        $this->assertNotNull($return, 'the sales return is saved');
        $this->assertEqualsWithDelta(825.0, (float) $return->totalmaking, 0.001, 'sales return: 5% on the SR making only');

        $lines = [
            ['totalmaking' => 500, 'vat' => 25, 'subtotal' => 500, 'total' => 525],
            ['totalmaking' => 300, 'vat' => 0, 'subtotal' => 300, 'total' => 300],
        ];
        $this->assertEqualsWithDelta(825.0, ReturnMath::totals($lines, 0, 1, HedgeFixing::UNFIX)['totalmaking'], 0.001, 'panel return, Unfix');
        $this->assertEqualsWithDelta(300.0, ReturnMath::totals([$lines[1]], 0, 1, HedgeFixing::UNFIX)['totalmaking'], 0.001, 'panel return, Unfix zero rated');
        $this->assertEqualsWithDelta(840.0, ReturnMath::totals($lines, 0, 1, HedgeFixing::FIX)['totalmaking'], 0.001, 'panel return, Fix unchanged');
        $this->assertEqualsWithDelta(800.0, ReturnMath::totals($lines, 0, 2, HedgeFixing::UNFIX)['totalmaking'], 0.001, 'panel return, tax free');

        $this->assertEqualsWithDelta(315.0, MakingVat::total(HedgeFixing::FIX, 1, [$lines[1]], 300, 315), 0.001, 'MakingVat keeps a Fix figure');
    }

    // ------------------------------------------------------------------ helpers

    /** A fresh party of the pool setUp() made (before any panel page caches its party options). */
    private function party(string $kind, string $label): int
    {
        $party = array_shift($this->parties[$kind]);
        $this->assertNotNull($party, 'a fresh '.$kind.' party for '.$label);

        return $party;
    }

    /**
     * Saves one taxed document with one line per code in $codes; returns its header row, or null when refused.
     *
     * @param  list<string>  $codes  'SR' / 'ZR'
     */
    private function create(string $kind, string $ui, int $type, int $hedge, array $codes, int $party, ?float $credit = null): ?object
    {
        $rate = $type === HedgeFixing::FIX || $hedge === HedgeFixing::HEDGE ? self::RATE : 0;
        $table = $kind === 'bill' ? 'tbl_bill' : 'tbl_invoice';
        $before = DB::table($table)->where('party', $party)->max('id');

        $lines = [];
        foreach ($codes as $code) {
            $making = self::MAKING[$code];
            $subtotal = $rate > 0 ? $this->value + $making : (float) $making;
            // what the pages show: a hedged Unfix line's VAT on its making only
            $vat = $code === 'SR' ? round(($type === HedgeFixing::UNFIX && $hedge === HedgeFixing::HEDGE ? $making : $subtotal) * 0.05, 2) : 0.0;
            $lines[] = ['item' => $this->items[$code], 'making' => $making, 'subtotal' => $subtotal, 'vat' => $vat, 'taxable' => $code === 'SR' ? 1 : 2];
        }
        $col = fn (string $key) => array_column($lines, $key);
        $n = count($lines);
        $subtotal = array_sum($col('subtotal'));
        $vat = array_sum($col('vat'));

        if ($ui === 'classic') {
            $common = [
                'date' => date('d/m/Y'), 'party' => $party, 'currency' => 1, 'metalozrate' => $rate,
                'metalgrate' => $rate > 0 ? InvoiceMath::ounceRateToGramRate($rate, 3.6725) : 0, 'metalexchangerate' => 3.6725, 'roundingamount' => 0,
                'totalquantityshow' => $n, 'totalgweightshow' => self::GRAMS * $n, 'totalpweightshow' => self::GRAMS * $n,
                'subtotalamountshow' => $subtotal, 'vatamountshow' => $vat, 'totalamountshow' => $subtotal + $vat,
                'item_id' => $col('item'), 'productdesc' => array_fill(0, $n, 'ZRM line'), 'productpurity' => array_fill(0, $n, 1), 'productqty' => array_fill(0, $n, 1),
                'productgweight' => array_fill(0, $n, self::GRAMS), 'productpweight' => array_fill(0, $n, self::GRAMS),
                'productunitmaking' => array_map(fn ($m) => $m / self::GRAMS, $col('making')), 'producttotalmaking' => $col('making'),
                'productsubtotal' => $col('subtotal'), 'productvat' => $col('vat'), 'producttotal' => array_map(fn ($l) => $l['subtotal'] + $l['vat'], $lines),
                'productbarcodeable' => array_fill(0, $n, 2),
            ];
            if ($kind === 'bill') {
                $this->post('/enterbill?branch='.$this->home, $common + [
                    'saveenterbill' => 1, 'enterbillbranch' => $this->home, 'exchangerateenterbill' => 1, 'billnumber' => (int) DB::table('tbl_bill')->max('id') + 1,
                    'billtype' => $type, 'billhedgetype' => $hedge, 'billtax' => 1, 'billrefnumber' => 'ZRM-'.uniqid(), 'billpurchaser' => (int) $this->admin->userid,
                ] + ($credit !== null ? ['suppliercredit' => $credit, 'suppliercreditparty' => $party] : []));
            } else {
                $this->post('/createinvoice?branch='.$this->home, $common + [
                    'savecreateinvoice' => '', 'createinvoicebranch' => $this->home, 'exchangeratecreateinvoice' => 1,
                    'invoicetype' => $type, 'invoicehedgetype' => $hedge, 'invoicetax' => 1, 'invoiceterm' => 1, 'invoicesalesman' => $this->salesman,
                    'productdetailsid' => array_fill(0, $n, 0),
                ]);
            }
        } elseif ($kind === 'bill') {
            $details = [];
            foreach ($lines as $i => $l) {
                $details['l'.$i] = [
                    'item_id' => $l['item'], 'description' => 'ZRM line', 'purity' => 1, 'quantity' => 1, 'gweight' => self::GRAMS, 'taxable' => $l['taxable'],
                    'karat' => '', 'subtotal' => $l['subtotal'], 'totalmaking' => $l['making'], 'barcodeable' => 2, 'indetailsid' => null, 'tid' => 0, 'pieces' => [],
                ];
            }
            $page = Livewire::test(CreateBill::class, ['branch' => $this->home])
                ->set('data.party', $party)->set('data.billtype', $type)->set('data.billhedgetype', $hedge)->set('data.billtax', 1)
                ->set('data.billrefnumber', 'ZRM-P-'.uniqid())->set('data.karatrates', false)->set('data.metalozrate', $rate)
                ->set('data.details', $details)
                ->set('data.payments', []);
            if ($credit !== null) {
                $page->set('data.supplier_credit', $credit);
            }
            $page->call('create');
        } else {
            $items = [];
            foreach ($lines as $i => $l) {
                $items['a'.$i] = [
                    'pid' => ItemPicker::encode(ItemPicker::NONBARCODE, $l['item']), 'item_id' => $l['item'], 'item_details_id' => $l['item'], 'barcodeable' => 2,
                    'taxable' => $l['taxable'], 'karat' => '', 'description' => 'ZRM line', 'purity' => '1', 'quantity' => 1,
                    'gweight' => (string) self::GRAMS, 'pweight' => (string) self::GRAMS, 'unitmaking' => (string) ($l['making'] / self::GRAMS),
                    'totalmaking' => (string) $l['making'], 'subtotal' => (string) $l['subtotal'], 'vat' => (string) $l['vat'], 'total' => (string) ($l['subtotal'] + $l['vat']),
                ];
            }
            Livewire::test(CreateInvoice::class)
                ->set('data.branch', $this->home)->set('data.party', $party)->set('data.salesman', $this->salesman)
                ->set('data.invoicetype', $type)->set('data.invoicehedgetype', $hedge)->set('data.invoicetax', 1)->set('data.metalozrate', $rate)
                ->set('data.items', $items)
                ->set('data.payments', [])
                ->call('create');
        }

        $id = DB::table($table)->where('party', $party)->max('id');

        return $id !== null && $id !== $before ? DB::table($table)->where('id', $id)->first() : null;
    }
}
