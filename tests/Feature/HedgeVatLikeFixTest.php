<?php

namespace Tests\Feature;

use App\Filament\Resources\Bills\Pages\CreateBill;
use App\Filament\Resources\Invoices\Pages\CreateInvoice;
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
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * A hedged Unfix bill / invoice (App\Support\HedgeFixing) is taxed exactly like the Fix document it
 * amounts to: VAT on (metal value + making) per line by the same tax codes, posted once on the document
 * (its total making = making + the whole VAT), the fixing VAT-free. One case = a fresh party, 100 g pure,
 * making 500, Rate (Ounce) 2,000 (metal value V = 23,624.35):
 *
 *   SR  taxed document, taxable item           VAT = 5% × (V + 500)  (unhedged Unfix: 5% × 500)
 *   ZR  taxed document, item coded ZR, not taxable  VAT 0
 *   RC  tax-free document between registered dealers (bill: Settings "reverse charge on gold
 *       purchases"; invoice: the buyer's declaration)  VAT 0, boxes 3 / 10 or 1
 *
 * For every case, both documents and both UIs (classic POST, Filament panel): the document VAT, the
 * party's money and grams, the line codes, the Trial Balance VAT Payable, the VAT registers, the VAT
 * return boxes, the FTA Audit File rows and the e-invoicing register (the e-invoice payload's net / VAT
 * / total) of the hedged document equal those of the Fix one; an Unfix document without a hedge keeps
 * VAT on its making. Supplier credit may settle a hedged bill in full. Rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/HedgeVatLikeFixTest.php
 */
class HedgeVatLikeFixTest extends TestCase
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
                    foreach (['Fix', 'Hedge', 'Unfix', 'Credit'] as $doc) {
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

    public function test_a_hedged_unfix_document_is_taxed_like_the_fix_document_in_both_uis(): void
    {
        $v = $this->value;
        $m = self::MAKING;
        $created = [];
        foreach (['bill', 'invoice'] as $kind) {
            foreach (['classic', 'panel'] as $ui) {
                foreach (['SR', 'ZR', 'RC'] as $vat) {
                    foreach (['Fix', 'Hedge', 'Unfix'] as $doc) {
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
                    $label = "{$kind} {$ui} {$vat}";
                    $tax = $vat === 'SR' ? round(($v + $m) * 0.05, 2) : 0.0;
                    $makingTax = $vat === 'SR' ? round($m * 0.05, 2) : 0.0;

                    // the Fix document, as before
                    $this->assertEqualsWithDelta($tax, $fix['docvat'], 0.005, $label.' Fix: document VAT');
                    $this->assertEqualsWithDelta($sign * ($v + $m + $tax), $fix['money'], 0.01, $label.' Fix: party money');
                    $this->assertSame([$vat], $fix['codes'], $label.' Fix: line code');

                    // the hedged document: the same VAT everywhere, posted once
                    $this->assertEqualsWithDelta($tax, $hedge['vat'], 0.005, $label.' Hedge: tbl_*.vat');
                    $this->assertEqualsWithDelta($tax, $hedge['docvat'], 0.005, $label.' Hedge: document VAT (totalmaking − subtotalmaking)');
                    $this->assertEqualsWithDelta($sign * ($v + $m + $tax), $hedge['money'], 0.01, $label.' Hedge: party money = V + making + VAT');
                    $this->assertEqualsWithDelta(0.0, $hedge['grams'], 0.001, $label.' Hedge: no grams left');
                    $this->assertEqualsWithDelta($v, $hedge['fixing'], 0.01, $label.' Hedge: the fixing carries the metal value only');
                    $this->assertEqualsWithDelta($vatSign * $tax, $hedge['tbvat'], 0.005, $label.' Hedge: Trial Balance VAT Payable');
                    foreach (['vat', 'docvat', 'money', 'grams', 'codes', 'tbvat', 'register', 'zerorated', 'return', 'faf', 'einvoice'] as $fact) {
                        $this->assertEqualsWithDelta($fix[$fact], $hedge[$fact], 0.01, $label.': '.$fact.' of the hedged document = the Fix document');
                    }
                    if ($kind !== 'bill' || $vat !== 'ZR') {   // a zero-rated purchase is in no box
                        $this->assertNotEmpty($hedge['return'], $label.' Hedge: in the VAT return');
                    }
                    $this->assertNotEmpty($hedge['faf'], $label.' Hedge: in the FTA Audit File');

                    // an Unfix document without a hedge: VAT on the making only, grams owed (a taxed Unfix document
                    // keeps its legacy VAT on the whole making even when its only line is zero rated: unchanged here)
                    if ($vat !== 'ZR') {
                        $this->assertEqualsWithDelta($makingTax, $unfix['docvat'], 0.005, $label.' Unfix: VAT on the making');
                        $this->assertEqualsWithDelta($sign * ($m + $makingTax), $unfix['money'], 0.01, $label.' Unfix: party money');
                        $this->assertEqualsWithDelta($vatSign * $makingTax, $unfix['tbvat'], 0.005, $label.' Unfix: Trial Balance VAT Payable');
                    }
                    $this->assertEqualsWithDelta($sign * self::GRAMS, $unfix['grams'], 0.001, $label.' Unfix: grams owed');
                    $this->assertSame([$vat], $unfix['codes'], $label.' Unfix: line code');
                    foreach ($unfix['return'] as $box => [$amount]) {
                        $this->assertEqualsWithDelta($m, $amount, 0.01, $label.' Unfix: box '.$box.' counts the making');
                    }
                    $this->assertEqualsWithDelta($m, $unfix['faf'][0], 0.01, $label.' Unfix: the audit file values the making');
                    $this->assertNotEmpty($hedge['register'] ?: $hedge['zerorated'] ?: ($kind === 'bill' && $vat !== 'SR' ? ['n/a'] : []), $label.' Hedge: on a VAT register');
                }
            }

            // the box of each case
            $this->assertEqualsWithDelta($v + $m, $facts["{$kind} panel SR Hedge"]['return'][$kind === 'bill' ? '9' : '1b'][0], 0.01, $kind.' SR: box amount = V + making');
            $this->assertEqualsWithDelta(round(($v + $m) * 0.05, 2), $facts["{$kind} panel SR Hedge"]['return'][$kind === 'bill' ? '9' : '1b'][1], 0.01, $kind.' SR: box VAT');
        }
        $this->assertEqualsWithDelta($v + $m, $facts['invoice classic ZR Hedge']['return']['4'][0], 0.01, 'ZR sale: box 4 = V + making');
        $this->assertSame([], $facts['bill classic ZR Hedge']['return'], 'a zero-rated purchase is in no box');
        $this->assertEqualsWithDelta($v + $m, $facts['bill classic RC Hedge']['return']['3'][0], 0.01, 'RC purchase: box 3 = V + making');
        $this->assertEqualsWithDelta(round(($v + $m) * 0.05, 2), $facts['bill classic RC Hedge']['return']['3'][1], 0.01, 'RC purchase: self-accounted VAT in box 3');
        $this->assertEqualsWithDelta(round(($v + $m) * 0.05, 2), $facts['bill classic RC Hedge']['return']['10'][1], 0.01, '… and recovered in box 10');

        $this->assertTrialBalanceBalanced();
    }

    // ------------------------------------------------------------------ supplier credit

    public function test_supplier_credit_may_settle_a_hedged_bill_in_full_in_both_uis(): void
    {
        $v = $this->value;
        $total = round($v + self::MAKING + round(($v + self::MAKING) * 0.05, 2), 2);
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
        $type = $doc === 'Fix' ? HedgeFixing::FIX : HedgeFixing::UNFIX;
        $hedge = $doc === 'Hedge' ? HedgeFixing::HEDGE : HedgeFixing::WITHOUT;
        $rate = $doc === 'Unfix' ? 0 : self::RATE;
        $tax = $vat === 'RC' ? 2 : 1;
        $item = $this->items[$vat];
        $table = $kind === 'bill' ? 'tbl_bill' : 'tbl_invoice';
        $before = DB::table($table)->where('party', $party)->max('id');

        $subtotal = $rate > 0 ? $this->value + self::MAKING : (float) self::MAKING;
        $lineVat = $tax === 1 && $vat === 'SR' ? round($subtotal * 0.05, 2) : 0.0;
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
