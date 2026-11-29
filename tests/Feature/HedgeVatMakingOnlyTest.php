<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\PartyStatement;
use App\Filament\Resources\Bills\Pages\CreateBill;
use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Support\BillMath;
use App\Filament\Support\InvoiceMath;
use App\Filament\Support\ItemPicker;
use App\Models\User;
use App\Services\EInvoice\PostingService;
use App\Services\FafExportService;
use App\Services\SiteConfig;
use App\Services\TrialBalanceService;
use App\Services\VatRegisterService;
use App\Services\VatReturnService;
use App\Support\BalanceCache;
use App\Support\HedgeFixing;
use App\Support\SupplierCredit;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * A hedged bill / invoice, Unfix (decision 2026-11-28, reversing the 2026-11-27 "taxed like Fix" rule) or Fix
 * (2026-11-29, the legacy Tax Bill), is taxed on its making only (App\Support\HedgeFixing), like any Unfix
 * document: each line's VAT = 5% of
 * its making (none on a zero-rated line), the document VAT is their sum, its total making = making + VAT,
 * and the fixing carries the metal value VAT-free. One case = a fresh party, 100 g pure, making 500,
 * Rate (Ounce) 2,000 (metal value V = 23,624.35):
 *
 *   SR  taxed document, taxable item           VAT = 5% × 500 (a Fix document: 5% × (V + 500))
 *   ZR  taxed document, item coded ZR, not taxable  VAT 0
 *   RC  tax-free document between registered dealers (bill: Settings "reverse charge on gold
 *       purchases"; invoice: the buyer's declaration)  VAT 0
 *
 * For every case, both documents and both UIs (classic POST, Filament panel): the stored line / header
 * VAT, the party's money and grams, the line codes, the Trial Balance VAT Payable, the VAT registers,
 * the VAT return boxes, the FTA Audit File rows and the e-invoicing register of the hedged document
 * equal those of the same Unfix document without a hedge, except that its party is owed / owes the
 * metal value instead of the grams; a hedged Fix document ("FixHedge") has the same VAT everywhere, its party
 * owes / is owed the grams and making + VAT; a Fix document W/O Hedge is unchanged. The demo's Bill #2 (1,000 g at
 * 500 AED/g, making 20,000) comes out at VAT 1,000, total making 21,000, the supplier credited 521,000
 * and 0 g. Supplier credit may settle a hedged bill in full (V + making + VAT). Rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/HedgeVatMakingOnlyTest.php
 */
class HedgeVatMakingOnlyTest extends TestCase
{
    use InsertsLegacyRows;

    private const RATE = 2000;

    private const MAKING = 500;

    private const GRAMS = 100;

    private User $admin;

    private int $home;

    private int $salesman;

    /** @var array<string, int> item by VAT case */
    private array $items = [];

    /** @var array<string, int> party by case key */
    private array $parties = [];

    private float $value;

    private string $today;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->today = date('Y-m-d');

        DB::table('tbl_config')->where('id', 1)->update(['vat_rate' => 5, 'amount_accuracy' => 2, 'weight_accuracy' => 3, 'closing_date' => null,
            'vat_tax_free_sales_code' => 'ZR', 'vat_rc_purchases' => 1, 'einvoice_start_date' => '2020-01-01']);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        app(SiteConfig::class)->refresh();

        $this->home = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        DB::table('tbl_invoice_number')->update(['branch_'.$this->home => (int) DB::table('tbl_invoice')->max('id') + 1]);
        $codes = DB::table('tbl_vat_code')->pluck('id', 'code');
        $this->items['SR'] = $this->row('tbl_item', ['karat' => '', 'item_code' => 'HVF'.uniqid(), 'description' => 'HVF ring', 'standard_purity' => 1,
            'actual_purity' => 1, 'barcodeable' => 2, 'taxable' => 1, 'vat_code_id' => $codes['SR']]);
        $this->items['ZR'] = $this->row('tbl_item', ['karat' => '', 'item_code' => 'HVF'.uniqid(), 'description' => 'HVF bar 999.9', 'standard_purity' => 1,
            'actual_purity' => 1, 'barcodeable' => 2, 'taxable' => 2, 'vat_code_id' => $codes['ZR']]);
        $this->items['RC'] = $this->items['SR'];
        $this->salesman = $this->row('tbl_salesman', ['name' => 'HVF Salesman', 'branch' => $this->home, 'active' => 1]);
        $this->value = InvoiceMath::amount(InvoiceMath::retailMetalValue(self::GRAMS, self::RATE, 1));

        // fresh parties, made before any panel page caches its party options
        foreach (['bill', 'invoice'] as $kind) {
            foreach (['classic', 'panel'] as $ui) {
                foreach (['SR', 'ZR', 'RC'] as $vat) {
                    foreach (['Fix', 'Hedge', 'FixHedge', 'Unfix', 'Credit', 'Demo'] as $doc) {
                        $key = "{$kind} {$ui} {$vat} {$doc}";
                        $registered = $vat === 'RC' || $kind === 'bill';
                        $this->parties[$key] = $this->row('tbl_party', ['party_name' => 'HVF '.$key.' '.uniqid(), 'type' => $kind === 'bill' || $vat === 'RC' ? 2 : 1,
                            'contact_number' => 'HVF-'.uniqid(), 'currency' => 1, 'branch' => $this->home, 'country' => 'AE']
                            + ($registered ? ['trn' => '100'.random_int(100000000000, 999999999999), 'vat_registered' => 1] : [])
                            + ($vat === 'RC' && $kind === 'invoice' ? ['rc_declaration_date' => '2020-01-01'] : []));
                    }
                }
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

    // ------------------------------------------------------------------ the VAT of every case

    public function test_a_hedged_document_unfix_or_fix_is_taxed_on_its_making_only_in_both_uis(): void
    {
        $v = $this->value;
        $m = self::MAKING;
        $created = [];
        foreach (['bill', 'invoice'] as $kind) {
            foreach (['classic', 'panel'] as $ui) {
                foreach (['SR', 'ZR', 'RC'] as $vat) {
                    foreach (['Fix', 'Hedge', 'FixHedge', 'Unfix'] as $doc) {
                        $key = "{$kind} {$ui} {$vat} {$doc}";
                        $created[$key] = $this->create($kind, $ui, $vat, $doc, $this->parties[$key]);
                        $this->assertNotNull($created[$key], $key.' is saved');
                    }
                }
            }
        }

        $facts = $this->facts($created);

        foreach (['bill', 'invoice'] as $kind) {
            $sign = $kind === 'bill' ? -1 : 1;   // the party: a supplier is owed (−), a customer owes (+)
            $vatSign = $kind === 'bill' ? 1 : -1; // VAT Payable: input VAT Dr (+), output VAT Cr (−)
            foreach (['classic', 'panel'] as $ui) {
                foreach (['SR', 'ZR', 'RC'] as $vat) {
                    $fix = $facts["{$kind} {$ui} {$vat} Fix"];
                    $hedge = $facts["{$kind} {$ui} {$vat} Hedge"];
                    $unfix = $facts["{$kind} {$ui} {$vat} Unfix"];
                    $fixHedge = $facts["{$kind} {$ui} {$vat} FixHedge"];
                    $label = "{$kind} {$ui} {$vat}";
                    $tax = $vat === 'SR' ? round(($v + $m) * 0.05, 2) : 0.0;
                    $makingTax = $vat === 'SR' ? round($m * 0.05, 2) : 0.0;

                    // the Fix document, as before
                    $this->assertEqualsWithDelta($tax, $fix['docvat'], 0.005, $label.' Fix: document VAT');
                    $this->assertEqualsWithDelta($sign * ($v + $m + $tax), $fix['money'], 0.01, $label.' Fix: party money');
                    $this->assertSame([$vat], $fix['codes'], $label.' Fix: line code');

                    // the hedged document: VAT on the making only, everywhere
                    $this->assertEqualsWithDelta($makingTax, $hedge['vat'], 0.005, $label.' Hedge: tbl_*.vat');
                    $this->assertEqualsWithDelta($makingTax, $hedge['linevat'], 0.005, $label.' Hedge: the line VAT');
                    $this->assertEqualsWithDelta($makingTax, $hedge['docvat'], 0.005, $label.' Hedge: document VAT (totalmaking − subtotalmaking)');
                    $this->assertEqualsWithDelta($m + $makingTax, $hedge['totalmaking'], 0.01, $label.' Hedge: total making = making + VAT');
                    $this->assertEqualsWithDelta($v + $m + $makingTax, $hedge['total'], 0.01, $label.' Hedge: document total = V + making + VAT');
                    $this->assertEqualsWithDelta($sign * ($v + $m + $makingTax), $hedge['money'], 0.01, $label.' Hedge: party money = V + making + VAT on the making');
                    $this->assertEqualsWithDelta(0.0, $hedge['grams'], 0.001, $label.' Hedge: no grams left');
                    $this->assertEqualsWithDelta($v, $hedge['fixing'], 0.01, $label.' Hedge: the fixing carries the metal value only');
                    $this->assertEqualsWithDelta($vatSign * $makingTax, $hedge['tbvat'], 0.005, $label.' Hedge: Trial Balance VAT Payable');
                    foreach (['vat', 'docvat', 'codes', 'tbvat', 'register', 'zerorated', 'return', 'faf', 'einvoice'] as $fact) {
                        $this->assertEqualsWithDelta($unfix[$fact], $hedge[$fact], 0.01, $label.': '.$fact.' of the hedged document = the unhedged Unfix document');
                    }
                    foreach ($hedge['return'] as $box => [$amount, $boxVat]) {
                        $this->assertEqualsWithDelta($m, $amount, 0.01, $label.' Hedge: box '.$box.' counts the making');
                    }
                    if ($hedge['faf'] !== []) {
                        $this->assertEqualsWithDelta($m, $hedge['faf'][0], 0.01, $label.' Hedge: the audit file values the making');
                        $this->assertEqualsWithDelta($makingTax, $hedge['faf'][1], 0.01, $label.' Hedge: the audit file VAT');
                    }

                    // a hedged Fix document (2026-11-29): VAT on the making only, everywhere; the party owes / is owed the
                    // grams (its fixing books the metal back) and making + VAT in money
                    $this->assertEqualsWithDelta($makingTax, $fixHedge['vat'], 0.005, $label.' FixHedge: tbl_*.vat');
                    $this->assertEqualsWithDelta($makingTax, $fixHedge['linevat'], 0.005, $label.' FixHedge: the line VAT');
                    $this->assertEqualsWithDelta($makingTax, $fixHedge['docvat'], 0.005, $label.' FixHedge: document VAT (total − subtotal + roundoff)');
                    $this->assertEqualsWithDelta($m + $makingTax, $fixHedge['totalmaking'], 0.01, $label.' FixHedge: total making = making + VAT');
                    $this->assertEqualsWithDelta($v + $m + $makingTax, $fixHedge['total'], 0.01, $label.' FixHedge: total = V + making + VAT');
                    $this->assertEqualsWithDelta($sign * ($m + $makingTax), $fixHedge['money'], 0.01, $label.' FixHedge: party money = making + VAT');
                    $this->assertEqualsWithDelta($sign * self::GRAMS, $fixHedge['grams'], 0.001, $label.' FixHedge: the grams owed');
                    $this->assertEqualsWithDelta($v, $fixHedge['fixing'], 0.01, $label.' FixHedge: the fixing carries the metal value only');
                    $this->assertEqualsWithDelta($vatSign * $makingTax, $fixHedge['tbvat'], 0.005, $label.' FixHedge: Trial Balance VAT Payable');
                    foreach (['vat', 'docvat', 'codes', 'tbvat', 'zerorated', 'return', 'faf'] as $fact) {
                        $this->assertEqualsWithDelta($unfix[$fact], $fixHedge[$fact], 0.01, $label.': '.$fact.' of the hedged Fix document = the Unfix document');
                    }
                    $this->assertEqualsWithDelta(array_slice($unfix['register'], 0, 2), array_slice($fixHedge['register'], 0, 2), 0.01, $label.' FixHedge: register taxable amount + VAT');
                    if ($fixHedge['einvoice'] !== []) {
                        $this->assertEqualsWithDelta($makingTax, $fixHedge['einvoice'][1], 0.01, $label.' FixHedge: e-invoicing register VAT');
                        $this->assertEqualsWithDelta($v + $m + $makingTax, $fixHedge['einvoice'][2], 0.01, $label.' FixHedge: e-invoicing register total = the document total');
                    }

                    // an Unfix document without a hedge: VAT on the making only, grams owed (unchanged)
                    $this->assertEqualsWithDelta($makingTax, $unfix['docvat'], 0.005, $label.' Unfix: VAT on the making');
                    $this->assertEqualsWithDelta($sign * ($m + $makingTax), $unfix['money'], 0.01, $label.' Unfix: party money');
                    $this->assertEqualsWithDelta($vatSign * $makingTax, $unfix['tbvat'], 0.005, $label.' Unfix: Trial Balance VAT Payable');
                    $this->assertEqualsWithDelta($sign * self::GRAMS, $unfix['grams'], 0.001, $label.' Unfix: grams owed');
                    $this->assertSame([$vat], $unfix['codes'], $label.' Unfix: line code');
                }
            }

            // the box of the standard-rated case: the making and its VAT
            $this->assertEqualsWithDelta($m, $facts["{$kind} panel SR Hedge"]['return'][$kind === 'bill' ? '9' : '1b'][0], 0.01, $kind.' SR: box amount = making');
            $this->assertEqualsWithDelta(round($m * 0.05, 2), $facts["{$kind} panel SR Hedge"]['return'][$kind === 'bill' ? '9' : '1b'][1], 0.01, $kind.' SR: box VAT = 5% of the making');
        }

        $this->assertTrialBalanceBalanced();
    }

    /** The demo's Bill #2: Unfix + Hedge, 1,000 g, the gold 500,000, making 20,000 (both UIs: invoice mirror too). */
    public function test_the_demo_bill_2_figures(): void
    {
        foreach (['bill', 'invoice'] as $kind) {
            $party = $this->parties["{$kind} classic SR Demo"];
            $sign = $kind === 'bill' ? -1 : 1;
            $table = $kind === 'bill' ? 'tbl_bill' : 'tbl_invoice';
            $lines = $kind === 'bill' ? 'tbl_bill_details' : 'tbl_invoice_details';
            // the Rate (Ounce) that values 1,000 g at 500,000 by the invoice page's formula (pure g / grams_per_ounce_rate × oz)
            $rate = 500 * InvoiceMath::gramsPerOunceRate();
            $common = [
                'date' => date('d/m/Y'), 'party' => $party, 'currency' => 1, 'metalozrate' => $rate, 'metalgrate' => 500, 'metalexchangerate' => 3.6725,
                'roundingamount' => 0, 'totalquantityshow' => 1, 'totalgweightshow' => 1000, 'totalpweightshow' => 1000,
                // what the page shows now (window.ejHedgeMakingVat): VAT 5% of the making
                'subtotalamountshow' => 520000, 'vatamountshow' => 1000, 'totalamountshow' => 521000,
                'item_id' => [$this->items['SR']], 'productdesc' => ['Demo bar'], 'productpurity' => [1], 'productqty' => [1], 'productgweight' => [1000],
                'productpweight' => [1000], 'productunitmaking' => [20], 'producttotalmaking' => [20000],
                'productsubtotal' => [520000], 'productvat' => [1000], 'producttotal' => [521000], 'productbarcodeable' => [2],
            ];
            if ($kind === 'bill') {
                $this->post('/enterbill?branch='.$this->home, $common + [
                    'saveenterbill' => 1, 'enterbillbranch' => $this->home, 'exchangerateenterbill' => 1, 'billnumber' => (int) DB::table('tbl_bill')->max('id') + 1,
                    'billtype' => HedgeFixing::UNFIX, 'billhedgetype' => HedgeFixing::HEDGE, 'billtax' => 1, 'billrefnumber' => 'HVF-D-'.uniqid(), 'billpurchaser' => (int) $this->admin->userid,
                ]);
            } else {
                $this->post('/createinvoice?branch='.$this->home, $common + [
                    'savecreateinvoice' => '', 'createinvoicebranch' => $this->home, 'exchangeratecreateinvoice' => 1,
                    'invoicetype' => HedgeFixing::UNFIX, 'invoicehedgetype' => HedgeFixing::HEDGE, 'invoicetax' => 1, 'invoiceterm' => 1, 'invoicesalesman' => $this->salesman,
                    'productdetailsid' => [0],
                ]);
            }

            $doc = DB::table($table)->where('party', $party)->first();
            $this->assertNotNull($doc, $kind.' demo is saved');
            $line = DB::table($lines)->where($kind.'_id', $doc->id)->first();
            $this->assertEqualsWithDelta(1000.0, (float) $line->vat, 0.005, $kind.': line VAT = 5% × 20,000');
            $this->assertEqualsWithDelta(521000.0, (float) $line->total, 0.005, $kind.': line total');
            $this->assertEqualsWithDelta(1000.0, (float) $doc->vat, 0.005, $kind.': document VAT');
            $this->assertEqualsWithDelta(21000.0, (float) $doc->totalmaking, 0.005, $kind.': total making = 20,000 + 1,000');
            $this->assertEqualsWithDelta(521000.0, (float) $doc->total, 0.005, $kind.': total');
            $this->assertEqualsWithDelta(500000.0, (float) DB::table('tbl_fix_metal')->where($kind.'_id', $doc->id)->sum('amount'), 0.01, $kind.': the fixing carries 500,000');
            BalanceCache::flush();
            $balance = fetchpartbal($party);
            $this->assertEqualsWithDelta($sign * 521000, (float) $balance[2], 0.01, $kind.': party 500,000 + 21,000');
            $this->assertEqualsWithDelta(0.0, (float) $balance[1], 0.001, $kind.': and 0 g');

            $return = app(VatReturnService::class)->compute($this->today, $this->today);
            $boxVat = 0.0;
            foreach ($return['lines'] as $rows) {
                foreach ($rows as $row) {
                    if ($row['kind'] === $kind && $row['id'] === (int) $doc->id) {
                        $boxVat += $row['vat'];
                    }
                }
            }
            $this->assertEqualsWithDelta(1000.0, abs($boxVat), 0.01, $kind.': the VAT return shows 1,000');
        }
    }

    /** The wholesale pages: their making is typed (base currency), a hedged line's VAT is 5% of it. */
    public function test_a_hedged_wholesale_document_is_taxed_on_its_making_only(): void
    {
        $v = $this->value;
        $m = self::MAKING;

        // the shared line maths (Filament wholesale bill / invoice and their savers)
        $header = ['billtax' => 1, 'metalozrate' => self::RATE, 'exchangerate' => 1, 'karatrates' => false];
        $line = ['purity' => 1, 'quantity' => 1, 'gweight' => self::GRAMS, 'totalmaking' => $m, 'taxable' => 1, 'karat' => ''];
        $plain = BillMath::recomputeLine($line, $header, BillMath::WHOLESALE, false);
        $hedged = BillMath::recomputeLine($line, $header + ['hedged' => true], BillMath::WHOLESALE, false);
        $this->assertEqualsWithDelta(round(($v + $m) * 0.05, 2), $plain['vat'], 0.01, 'a Fix wholesale bill line: VAT on V + making');
        $this->assertEqualsWithDelta(25.0, $hedged['vat'], 0.005, 'a hedged wholesale bill line: VAT on the making');
        $this->assertEqualsWithDelta($plain['subtotal'] + 25, $hedged['total'], 0.01, '… total = subtotal + that VAT');
        $retail = BillMath::recomputeLine(['subtotal' => $v + $m] + $line, $header + ['hedged' => true], BillMath::RETAIL, true);
        $this->assertEqualsWithDelta(25.0, $retail['vat'], 0.005, 'a hedged retail bill line: VAT on the making');
        $typed = BillMath::recomputeLine(['total' => $v + $m + 25] + $line, $header + ['hedged' => true], BillMath::RETAIL, true, 'total');
        $this->assertEqualsWithDelta($v + $m, $typed['subtotal'], 0.01, 'a typed total solves the subtotal with the VAT on the making');
        $invoice = InvoiceMath::recomputeLine(['purity' => 1, 'gweight' => self::GRAMS, 'unitmaking' => $m / self::GRAMS, 'taxable' => 1, 'karat' => ''],
            ['metalozrate' => self::RATE, 'metalexchangerate' => 3.6725, 'exchangerate' => 1, 'invoicetax' => 1, 'hedged' => true], InvoiceMath::WHOLESALE);
        $this->assertEqualsWithDelta(25.0, (float) $invoice['vat'], 0.005, 'a hedged wholesale invoice line: VAT on the making');

        // the classic wholesale bill page
        $party = $this->parties['bill classic SR Credit'];
        $subtotal = $plain['subtotal'];
        $this->post('/enterbillwholesale?branch='.$this->home, [
            'date' => date('d/m/Y'), 'party' => $party, 'currency' => 1, 'metalozrate' => self::RATE,
            'metalgrate' => InvoiceMath::ounceRateToGramRate(self::RATE, 3.6725), 'metalexchangerate' => 3.6725, 'roundingamount' => 0,
            'totalquantityshow' => 1, 'totalgweightshow' => self::GRAMS, 'totalpweightshow' => self::GRAMS,
            // the old page figure (VAT on the subtotal): the server works it out again
            'subtotalamountshow' => $subtotal, 'vatamountshow' => round($subtotal * 0.05, 2), 'totalamountshow' => $subtotal + round($subtotal * 0.05, 2),
            'item_id' => [$this->items['SR']], 'productdesc' => ['HVF wholesale'], 'productpurity' => [1], 'productqty' => [1], 'productgweight' => [self::GRAMS],
            'productpweight' => [self::GRAMS], 'productunitmaking' => [$m / self::GRAMS], 'producttotalmaking' => [$m],
            'productsubtotal' => [$subtotal], 'productvat' => [round($subtotal * 0.05, 2)], 'producttotal' => [$subtotal + round($subtotal * 0.05, 2)], 'productbarcodeable' => [2],
            'saveenterbill' => 1, 'enterbillbranch' => $this->home, 'exchangerateenterbill' => 1, 'billnumber' => (int) DB::table('tbl_bill')->max('id') + 1,
            'billtype' => HedgeFixing::UNFIX, 'billhedgetype' => HedgeFixing::HEDGE, 'billtax' => 1, 'billrefnumber' => 'HVF-W-'.uniqid(), 'billpurchaser' => (int) $this->admin->userid,
        ]);
        $bill = DB::table('tbl_bill')->where('party', $party)->first();
        $this->assertNotNull($bill, 'the wholesale bill is saved');
        $this->assertEqualsWithDelta(25.0, (float) $bill->vat, 0.005, 'wholesale bill: VAT on the making');
        $this->assertEqualsWithDelta(525.0, (float) $bill->totalmaking, 0.01, 'wholesale bill: total making');
        BalanceCache::flush();
        $this->assertEqualsWithDelta(-($subtotal + 25), (float) fetchpartbal($party)[2], 0.01, 'wholesale bill: the supplier is owed V + making + VAT');
    }

    /** The Party Statement's Metal Fixing row shows the fixing's reference ("Bill #N"), in both UIs and the prints. */
    public function test_the_party_statement_shows_the_reference_of_a_hedge_fixing(): void
    {
        $party = $this->parties['bill panel ZR Credit'];
        $id = $this->create('bill', 'classic', 'SR', 'Hedge', $party);
        $this->assertNotNull($id);
        $day = date('d/m/Y');

        $rows = collect(PartyStatement::build($party, $day, $day)['rows'])->where('type', 'Metal Fixing')->values();
        $this->assertCount(1, $rows, 'the hedge fixing is on the statement');
        $this->assertSame('Bill #'.$id, $rows[0]['reference'], 'panel: the fixing row says which bill raised it');

        $cell = '<td>Bill #'.$id.'</td>';
        $this->assertStringContainsString($cell, $this->get('/partystatement?id='.$party.'&fromdate='.$day.'&todate='.$day)->assertOk()->getContent(), 'classic statement');
        $this->assertStringContainsString($cell, $this->get('/admin/print/party-statement/'.$party.'?fromdate='.$day.'&todate='.$day)->assertOk()->getContent(), 'panel print');

        // a fixing without a reference falls back to its number
        DB::table('tbl_fix_metal')->where('bill_id', $id)->update(['fixingrefnumber' => '']);
        $fixing = (int) DB::table('tbl_fix_metal')->where('bill_id', $id)->value('id');
        $rows = collect(PartyStatement::build($party, $day, $day)['rows'])->where('type', 'Metal Fixing')->values();
        $this->assertSame('Fixing #'.$fixing, $rows[0]['reference']);
    }

    /** A hedged document saved under the 2026-11-27 rule (VAT on V + making) is listed by ej:hedge-audit; nothing is written. */
    public function test_the_audit_lists_a_hedged_document_whose_vat_includes_the_metal_value(): void
    {
        $party = $this->parties['bill panel SR Credit'];
        $id = $this->create('bill', 'classic', 'SR', 'Hedge', $party);
        $this->assertNotNull($id);
        $this->assertSame(0, Artisan::call('ej:hedge-audit'));
        $this->assertStringNotContainsString('Bill #'.$id.' ', Artisan::output(), 'a bill saved under the new rule is fine');

        // what the old rule stored: VAT on V + making on the line and the header, the total making carrying it
        $old = round(($this->value + self::MAKING) * 0.05, 2);
        DB::table('tbl_bill_details')->where('bill_id', $id)->update(['vat' => $old, 'total' => $this->value + self::MAKING + $old]);
        DB::table('tbl_bill')->where('id', $id)->update(['vat' => $old, 'total' => $this->value + self::MAKING + $old, 'totalmaking' => self::MAKING + $old]);
        $checksum = fn () => [DB::selectOne('checksum table tbl_bill')->Checksum, DB::selectOne('checksum table tbl_bill_details')->Checksum, DB::selectOne('checksum table tbl_fix_metal')->Checksum];
        $before = $checksum();

        $this->assertSame(0, Artisan::call('ej:hedge-audit'));
        $output = Artisan::output();
        $this->assertStringContainsString('Bill #'.$id, $output);
        $this->assertStringContainsString('with the VAT on the metal value', $output);
        $this->assertStringContainsString('VAT '.number_format($old, 2).' → 25.00', $output);
        $this->assertSame($before, $checksum(), 'the audit writes nothing');
    }

    // ------------------------------------------------------------------ supplier credit

    public function test_supplier_credit_may_settle_a_hedged_bill_in_full_in_both_uis(): void
    {
        $v = $this->value;
        $total = round($v + self::MAKING + round(self::MAKING * 0.05, 2), 2);
        $cash = $this->row('tbl_account', ['name' => 'HVF Cash', 'type' => 1, 'parentcategory' => 1, 'currency' => 1, 'branch' => $this->home]);

        foreach (['classic', 'panel'] as $ui) {
            $hedged = $this->parties["bill {$ui} SR Credit"];
            $plain = $this->parties["bill {$ui} ZR Credit"];
            foreach ([$hedged, $plain] as $party) {
                // the credit: an advance of 30,000 paid to the supplier
                $this->row('tbl_transaction_currency', ['type' => 1, 'method' => 1, 'date' => $this->today, 'party' => $party, 'currency' => 1,
                    'bank_account' => $cash, 'amount' => 30000, 'memo' => 'HVF advance', 'branch' => $this->home]);
            }

            // hedged: the whole bill (V + making + VAT) may be settled from the credit, like a Fix bill
            $this->assertNotNull($this->create('bill', $ui, 'SR', 'Hedge', $hedged, credit: $total), $ui.': a hedged bill takes credit for its full amount');
            $bill = DB::table('tbl_bill')->where('party', $hedged)->first();
            $this->assertEqualsWithDelta($total, (float) $bill->supplier_credit, 0.01);
            $summary = SupplierCredit::summary($bill);
            $this->assertEqualsWithDelta($total, $summary['amount'], 0.01, $ui.': the bill amount is its total');
            $this->assertSame('Paid by supplier credit', $summary['status']);
            BalanceCache::flush();
            $this->assertEqualsWithDelta(30000 - $total, (float) fetchpartbal($hedged)[2], 0.01, $ui.': the credit is used, nothing counted twice');
            $this->assertEqualsWithDelta(30000 - $total, SupplierCredit::available($hedged), 0.01);
            $this->assertEqualsWithDelta($total, SupplierCredit::available($hedged, (int) $bill->id) - (30000 - $total), 0.01, $ui.': the saved bill keeps its credit');

            // unhedged Unfix: still capped at its making (+ VAT)
            $this->assertNull($this->create('bill', $ui, 'SR', 'Unfix', $plain, credit: 600), $ui.': an Unfix bill takes no more credit than its making');
            $this->assertNotNull($this->create('bill', $ui, 'SR', 'Unfix', $plain, credit: 525), $ui.': … and its making + VAT is fine');
        }
    }

    // ------------------------------------------------------------------ the documents

    /** Saves one document; returns its id, or null when it was refused. */
    private function create(string $kind, string $ui, string $vat, string $doc, int $party, ?float $credit = null): ?int
    {
        $type = in_array($doc, ['Fix', 'FixHedge'], true) ? HedgeFixing::FIX : HedgeFixing::UNFIX;
        $hedge = in_array($doc, ['Hedge', 'FixHedge'], true) ? HedgeFixing::HEDGE : HedgeFixing::WITHOUT;
        $rate = $doc === 'Unfix' ? 0 : self::RATE;
        $tax = $vat === 'RC' ? 2 : 1;
        $item = $this->items[$vat];
        $table = $kind === 'bill' ? 'tbl_bill' : 'tbl_invoice';
        $before = DB::table($table)->where('party', $party)->max('id');

        $subtotal = $rate > 0 ? $this->value + self::MAKING : (float) self::MAKING;
        // what the pages show: a hedged line's VAT on its making only (window.ejHedgeMakingVat / InvoiceMath)
        $lineVat = $tax === 1 && $vat === 'SR' ? round(($hedge === HedgeFixing::HEDGE ? self::MAKING : $subtotal) * 0.05, 2) : 0.0;
        $taxable = $vat === 'ZR' ? 2 : 1;

        if ($ui === 'classic') {
            $common = [
                'date' => date('d/m/Y'), 'party' => $party, 'currency' => 1, 'metalozrate' => $rate,
                'metalgrate' => $rate > 0 ? InvoiceMath::ounceRateToGramRate($rate, 3.6725) : 0, 'metalexchangerate' => 3.6725, 'roundingamount' => 0,
                'totalquantityshow' => 1, 'totalgweightshow' => self::GRAMS, 'totalpweightshow' => self::GRAMS,
                'subtotalamountshow' => $subtotal, 'vatamountshow' => $lineVat, 'totalamountshow' => $subtotal + $lineVat,
                'item_id' => [$item], 'productdesc' => ['HVF line'], 'productpurity' => [1], 'productqty' => [1], 'productgweight' => [self::GRAMS],
                'productpweight' => [self::GRAMS], 'productunitmaking' => [self::MAKING / self::GRAMS], 'producttotalmaking' => [self::MAKING],
                'productsubtotal' => [$subtotal], 'productvat' => [$lineVat], 'producttotal' => [$subtotal + $lineVat], 'productbarcodeable' => [2],
            ];
            if ($kind === 'bill') {
                $this->post('/enterbill?branch='.$this->home, $common + [
                    'saveenterbill' => 1, 'enterbillbranch' => $this->home, 'exchangerateenterbill' => 1, 'billnumber' => (int) DB::table('tbl_bill')->max('id') + 1,
                    'billtype' => $type, 'billhedgetype' => $hedge, 'billtax' => $tax, 'billrefnumber' => 'HVF-'.uniqid(), 'billpurchaser' => (int) $this->admin->userid,
                ] + ($credit !== null ? ['suppliercredit' => $credit, 'suppliercreditparty' => $party] : []));
            } else {
                $this->post('/createinvoice?branch='.$this->home, $common + [
                    'savecreateinvoice' => '', 'createinvoicebranch' => $this->home, 'exchangeratecreateinvoice' => 1,
                    'invoicetype' => $type, 'invoicehedgetype' => $hedge, 'invoicetax' => $tax, 'invoiceterm' => 1, 'invoicesalesman' => $this->salesman,
                    'productdetailsid' => [0],
                ]);
            }
        } elseif ($kind === 'bill') {
            $page = Livewire::test(CreateBill::class, ['branch' => $this->home])
                ->set('data.party', $party)->set('data.billtype', $type)->set('data.billhedgetype', $hedge)->set('data.billtax', $tax)
                ->set('data.billrefnumber', 'HVF-P-'.uniqid())->set('data.karatrates', false)->set('data.metalozrate', $rate)
                ->set('data.details', ['l1' => [
                    'item_id' => $item, 'description' => 'HVF line', 'purity' => 1, 'quantity' => 1, 'gweight' => self::GRAMS, 'taxable' => $taxable,
                    'karat' => '', 'subtotal' => $subtotal, 'totalmaking' => self::MAKING, 'barcodeable' => 2, 'indetailsid' => null, 'tid' => 0, 'pieces' => [],
                ]])
                ->set('data.payments', []);
            if ($credit !== null) {
                $page->set('data.supplier_credit', $credit);
            }
            $page->call('create');
        } else {
            Livewire::test(CreateInvoice::class)
                ->set('data.branch', $this->home)->set('data.party', $party)->set('data.salesman', $this->salesman)
                ->set('data.invoicetype', $type)->set('data.invoicehedgetype', $hedge)->set('data.invoicetax', $tax)->set('data.metalozrate', $rate)
                ->set('data.items', ['a' => [
                    'pid' => ItemPicker::encode(ItemPicker::NONBARCODE, $item), 'item_id' => $item, 'item_details_id' => $item, 'barcodeable' => 2, 'taxable' => $taxable, 'karat' => '',
                    'description' => 'HVF line', 'purity' => '1', 'quantity' => 1, 'gweight' => (string) self::GRAMS, 'pweight' => (string) self::GRAMS,
                    'unitmaking' => '5.00', 'totalmaking' => (string) self::MAKING, 'subtotal' => (string) $subtotal, 'vat' => (string) $lineVat, 'total' => (string) ($subtotal + $lineVat),
                ]])
                ->set('data.payments', [])
                ->call('create');
        }

        $id = DB::table($table)->where('party', $party)->max('id');

        return $id !== null && $id !== $before ? (int) $id : null;
    }

    /**
     * Everything the VAT and the party ledger say about each document.
     *
     * @param  array<string, int>  $created  case => document id
     * @return array<string, array<string, mixed>>
     */
    private function facts(array $created): array
    {
        BalanceCache::flush();
        $ledger = app(TrialBalanceService::class)->ledger($this->today, $this->today, $this->home);
        $vatLines = collect($ledger['accounts'])->firstWhere('name', 'VAT Payable')['lines'] ?? [];
        $return = app(VatReturnService::class)->compute($this->today, $this->today);
        $faf = app(FafExportService::class)->build($this->today, $this->today);
        $registers = [];
        foreach (['sales', 'purchases', 'zerorated'] as $register) {
            $registers[$register] = app(VatRegisterService::class)->report($register, $this->today, $this->today)['rows'];
        }

        $facts = [];
        foreach ($created as $case => $id) {
            $kind = str_starts_with($case, 'bill') ? 'bill' : 'invoice';
            $table = $kind === 'bill' ? 'tbl_bill' : 'tbl_invoice';
            $lines = $kind === 'bill' ? 'tbl_bill_details' : 'tbl_invoice_details';
            $header = DB::table($table)->where('id', $id)->first();
            $fix = (int) $header->{$kind.'type'} === HedgeFixing::FIX;
            $taxed = (int) $header->{$kind.'tax'} === 1;
            $name = DB::table('tbl_party')->where('id', $header->party)->value('party_name');
            $balance = fetchpartbal((int) $header->party);

            $boxes = [];
            foreach ($return['lines'] as $box => $rows) {
                foreach ($rows as $row) {
                    if ($row['kind'] === $kind && $row['id'] === $id) {
                        $boxes[$box] = [($boxes[$box][0] ?? 0) + $row['amount'], ($boxes[$box][1] ?? 0) + $row['vat']];
                    }
                }
            }
            ksort($boxes);
            $fafRows = collect($kind === 'bill' ? $faf['purchases'] : $faf['supplies'])->where($kind === 'bill' ? 'SupplierName' : 'CustomerName', $name);
            $register = collect($registers[$kind === 'bill' ? 'purchases' : 'sales'])->first(fn ($r) => $r['kind'] === $kind && $r['id'] === $id);
            $zero = collect($registers['zerorated'])->first(fn ($r) => $r['kind'] === $kind && $r['id'] === $id);
            $einvoice = PostingService::registerQuery(['type' => $kind, 'id' => $id])->first();

            $facts[$case] = [
                'vat' => (float) $header->vat,
                'linevat' => (float) DB::table($lines)->where($kind.'_id', $id)->sum('vat'),
                'totalmaking' => (float) $header->totalmaking,
                'total' => (float) $header->total,
                'docvat' => $taxed ? ($fix ? (float) $header->total - (float) $header->subtotal + (float) $header->roundoff : (float) $header->totalmaking - (float) $header->subtotalmaking) : 0.0,
                'money' => (float) $balance[2],
                'grams' => (float) $balance[1],
                'fixing' => (float) DB::table('tbl_fix_metal')->where($kind.'_id', $id)->sum('amount'),
                'codes' => DB::table($lines)->where($kind.'_id', $id)->pluck('vat_code')->all(),
                'tbvat' => collect($vatLines)->where('name', $name)->sum(fn ($l) => $l['debit'] - $l['credit']),
                'register' => $register ? [$register['standard'], $register['vat'], $register['total']] : [],
                'zerorated' => $zero ? [$zero['zero'] ?? 0] : [],
                'return' => $boxes,
                'faf' => $fafRows->isEmpty() ? [] : [
                    $fafRows->sum($kind === 'bill' ? 'PurchaseValueAED' : 'SupplyValueAED'), $fafRows->sum('VATValueAED'),
                ],
                'fafcodes' => $fafRows->pluck('TaxCode')->all(),
                'einvoice' => $einvoice ? [(float) $einvoice->net, (float) $einvoice->vat, (float) $einvoice->total] : [],
            ];
        }

        return $facts;
    }

    private function assertTrialBalanceBalanced(): void
    {
        BalanceCache::flush();
        $tb = app(TrialBalanceService::class)->build(null, $this->today, $this->home, true);

        $this->assertEqualsWithDelta($tb['debit'], $tb['credit'], 0.01, 'the Trial Balance of the branch is balanced');
    }
}
