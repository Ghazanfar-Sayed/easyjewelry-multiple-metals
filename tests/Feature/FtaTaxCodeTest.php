<?php

namespace Tests\Feature;

use App\Filament\Pages\GeneralSettings;
use App\Filament\Support\InvoiceMath;
use App\Filament\Support\ReturnMath;
use App\Models\User;
use App\Models\VatCode;
use App\Services\SiteConfig;
use App\Services\VatRegisterService;
use App\Support\TaxCodeResolver as R;
use App\Support\TaxCodeStamper;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * FTA plan F4: every invoice, return, bill and expense line keeps the FTA tax code (SR, ZR, EX, OS, RC,
 * IG) it had when its document was saved — set by App\Support\TaxCodeResolver from the item's code, the
 * party's tax profile and the Settings > General "VAT rules", written by the audit record of every save
 * (App\Support\TaxCodeStamper) — and the wholesale VAT on the making is in the document currency.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FtaTaxCodeTest.php
 */
class FtaTaxCodeTest extends TestCase
{
    use InsertsLegacyRows;

    private const DATE = '2031-06-15';

    private const BRANCH = 9;

    private const TRN = '100123456700003';

    private User $admin;

    /** @var array<string, int> */
    private array $id = [];

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        // a closing date set while trying the app out locally must not close this test's dates (rolled back)
        DB::table('tbl_config')->where('id', 1)->update(['closing_date' => null]);
        DB::table('tbl_branch')->update(['closing_date' => null]);

        $this->admin = User::where('role', 1)->firstOrFail();
        DB::table('tbl_config')->where('id', 1)->update(['vat_tax_free_sales_code' => 'ZR', 'vat_rc_purchases' => 1, 'vat_rate' => 5]);
        app(SiteConfig::class)->refresh();

        $codes = DB::table('tbl_vat_code')->pluck('id', 'code');
        $this->id['jewellery'] = $this->row('tbl_item', ['item_code' => 'TC-22', 'description' => 'Ring 22K', 'karat' => '22', 'barcodeable' => 2, 'taxable' => 1, 'vat_code_id' => $codes['SR']]);
        $this->id['bullion'] = $this->row('tbl_item', ['item_code' => 'TC-24', 'description' => 'Bar 999.9', 'karat' => '24', 'barcodeable' => 2, 'taxable' => 2, 'vat_code_id' => $codes['ZR']]);

        $this->id['retail'] = $this->party('Walk-in', []);
        $this->id['dealer'] = $this->party('Dealer', ['type' => 2, 'trn' => self::TRN, 'vat_registered' => 1, 'rc_declaration_date' => '2031-01-01']);
        $this->id['saudi'] = $this->party('Riyadh Gold', ['type' => 2, 'country' => 'SA', 'trn' => '300012345600003', 'vat_registered' => 1]);
        $this->id['india'] = $this->party('Mumbai Buyer', ['type' => 2, 'country' => 'IN']);
        $this->id['supplier'] = $this->party('Gold Supplier', ['type' => 2, 'trn' => '100999888700003', 'vat_registered' => 1]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    public function test_the_rules(): void
    {
        $dealer = ['country' => 'AE', 'trn' => self::TRN, 'vat_registered' => 1, 'rc_declaration_date' => '2031-01-01'];

        // sales
        $this->assertSame('SR', R::resolve(R::SALE, true, 5.0, 'SR', 1, null, self::DATE));
        $this->assertSame('ZR', R::resolve(R::SALE, true, 0.0, 'ZR', 2, null, self::DATE));
        $this->assertSame('EX', R::resolve(R::SALE, false, 0.0, 'EX', 2, $dealer, self::DATE));
        $this->assertSame('RC', R::resolve(R::SALE, false, 0.0, 'SR', 1, $dealer, self::DATE));
        $this->assertSame('ZR', R::resolve(R::SALE, false, 0.0, 'SR', 1, $dealer, '2030-12-31'), 'before the declaration');
        $this->assertSame('IG', R::resolve(R::SALE, false, 0.0, 'SR', 1, ['country' => 'SA', 'vat_registered' => 1], self::DATE));
        $this->assertSame('ZR', R::resolve(R::SALE, false, 0.0, 'SR', 1, ['country' => 'SA'], self::DATE), 'an export');
        $this->assertSame('ZR', R::resolve(R::SALE, false, 0.0, 'SR', 1, ['country' => 'AE'], self::DATE), 'the tax-free setting');
        $this->assertSame('SR', R::resolve(R::SALE, true, 0.0, 'SR', 1, null, self::DATE), 'a taxable line with no making');

        // purchases
        $this->assertSame('SR', R::resolve(R::PURCHASE, true, 5.0, 'SR', 1, null, self::DATE));
        $this->assertSame('RC', R::resolve(R::PURCHASE, false, 0.0, 'SR', 1, ['country' => 'CH'], self::DATE), 'an import');
        $this->assertSame('RC', R::resolve(R::PURCHASE, false, 0.0, 'SR', 1, $dealer, self::DATE));
        $this->assertSame('OS', R::resolve(R::PURCHASE, false, 0.0, 'SR', 1, ['country' => 'AE'], self::DATE), 'an unregistered supplier');

        // expenses
        $this->assertSame('SR', R::resolve(R::EXPENSE, true, 15.0, null, null, null, self::DATE));
        $this->assertSame('OS', R::resolve(R::EXPENSE, false, 0.0, null, null, null, self::DATE));

        // the settings
        DB::table('tbl_config')->where('id', 1)->update(['vat_tax_free_sales_code' => 'OS', 'vat_rc_purchases' => 0]);
        app(SiteConfig::class)->refresh();
        $this->assertSame('OS', R::resolve(R::SALE, false, 0.0, 'SR', 1, ['country' => 'AE'], self::DATE));
        $this->assertSame('ZR', R::resolve(R::PURCHASE, false, 0.0, 'SR', 1, $dealer, self::DATE));
        $this->assertSame([5.0, 5.0, 0.0], [R::rateOf('SR'), R::rateOf('RC'), R::rateOf('ZR')]);
    }

    /** The audit record of a save — what every save path of both UIs calls — stamps the lines. */
    public function test_saving_a_document_stamps_its_lines(): void
    {
        $mixed = $this->document('invoice', $this->id['retail'], 1, [[$this->id['jewellery'], 1000, 50], [$this->id['bullion'], 2000, 0]]);
        $rc = $this->document('invoice', $this->id['dealer'], 2, [[$this->id['jewellery'], 1000, 0]]);
        $gcc = $this->document('invoice', $this->id['saudi'], 2, [[$this->id['jewellery'], 1000, 0]]);
        $export = $this->document('invoice', $this->id['india'], 2, [[$this->id['jewellery'], 1000, 0]]);
        $return = $this->document('salesreturn', $this->id['retail'], 1, [[$this->id['jewellery'], 100, 5]]);
        $bill = $this->document('bill', $this->id['supplier'], 2, [[$this->id['jewellery'], 5000, 0]]);
        $taxedBill = $this->document('bill', $this->id['supplier'], 1, [[$this->id['jewellery'], 500, 25]]);
        $cheque = $this->cheque([[100, 5], [40, 0]]);

        $this->assertNull(DB::table('tbl_invoice_details')->where('invoice_id', $mixed)->value('vat_code'), 'nothing stamped before the save');

        foreach ([$mixed, $rc, $gcc, $export] as $id) {
            recordinvoiceaudit($id, 'Added', $this->admin->userid);
        }
        recordsalesreturnaudit($return, 'Added', $this->admin->userid);
        recordbillaudit($bill, 'Added', $this->admin->userid);
        recordbillaudit($taxedBill, 'Added', $this->admin->userid);
        recordChequeAudit($cheque, 'Added', $this->admin->userid);

        $this->assertSame([['SR', '5.00'], ['ZR', '0.00']], $this->codes('tbl_invoice_details', 'invoice_id', $mixed));
        $this->assertSame([['RC', '5.00']], $this->codes('tbl_invoice_details', 'invoice_id', $rc));
        $this->assertSame([['IG', '0.00']], $this->codes('tbl_invoice_details', 'invoice_id', $gcc));
        $this->assertSame([['ZR', '0.00']], $this->codes('tbl_invoice_details', 'invoice_id', $export));
        $this->assertSame([['SR', '5.00']], $this->codes('tbl_sales_return_details', 'salesreturn_id', $return));
        $this->assertSame([['RC', '5.00']], $this->codes('tbl_bill_details', 'bill_id', $bill));
        $this->assertSame([['SR', '5.00']], $this->codes('tbl_bill_details', 'bill_id', $taxedBill));
        $this->assertSame([['SR', '5.00'], ['OS', '0.00']], $this->codes('tbl_expense', 'expense_id', $cheque));
        $this->assertSame([1, 1], DB::table('tbl_expense')->where('expense_id', $cheque)->orderBy('id')->pluck('vat_recoverable')->map(fn ($v) => (int) $v)->all());

        // the registers read the stamped code: re-coding the item later leaves the history alone
        $zero = DB::table('tbl_vat_code')->where('code', 'ZR')->value('id');
        DB::table('tbl_item')->where('id', $this->id['jewellery'])->update(['vat_code_id' => $zero]);
        $lines = app(VatRegisterService::class)->lines('sales', self::DATE, self::DATE, self::BRANCH)['rows'];
        $this->assertSame(['SR'], array_values(array_unique(array_column(array_filter($lines, fn ($l) => $l['id'] === $mixed && $l['vat'] != 0), 'vatcode'))));

        // ... until the document is saved again
        recordinvoiceaudit($mixed, 'Edited', $this->admin->userid, captureInvoiceState($mixed));
        $this->assertSame([['SR', '5.00'], ['ZR', '0.00']], $this->codes('tbl_invoice_details', 'invoice_id', $mixed), 'VAT charged stays SR');
        recordinvoiceaudit($rc, 'Edited', $this->admin->userid, captureInvoiceState($rc));
        $this->assertSame([['RC', '5.00']], $this->codes('tbl_invoice_details', 'invoice_id', $rc));
    }

    public function test_the_command_stamps_the_unstamped_lines(): void
    {
        $id = $this->document('invoice', $this->id['dealer'], 2, [[$this->id['jewellery'], 1000, 0]]);

        $this->artisan('ej:fta:stamp-tax-codes', ['--kind' => ['invoice']])->assertSuccessful();
        $this->assertSame([['RC', '5.00']], $this->codes('tbl_invoice_details', 'invoice_id', $id));

        $this->assertSame(0, TaxCodeStamper::stampMissing('invoice'), 'nothing left to stamp');
        $this->artisan('ej:fta:stamp-tax-codes', ['--kind' => ['nonsense']])->assertFailed();
    }

    public function test_the_fta_codes_are_protected_and_items_offer_only_item_codes(): void
    {
        $this->assertSame(['EX', 'OS', 'SR', 'ZR'], array_values(array_intersect(['EX', 'OS', 'SR', 'ZR', 'RC', 'IG', 'OA', 'IA'],
            array_map(fn ($label) => strtok($label, ' '), VatCode::options()))));
        $this->assertNotContains('RC', array_map(fn ($label) => strtok($label, ' '), VatCode::options()));

        $rc = (int) DB::table('tbl_vat_code')->where('code', 'RC')->value('id');
        $this->actingAs($this->admin)->get('/ajax/ajaxdelete?type=43&id='.$rc);
        $this->assertTrue(DB::table('tbl_vat_code')->where('id', $rc)->exists(), 'an FTA code is not deleted');

        $this->actingAs($this->admin)->post('/modals/modaleditvatcode', ['editvatcodeid' => $rc, 'codeeditvatcode' => 'XX', 'nameeditvatcode' => 'Reverse Charge', 'rateeditvatcode' => 5, 'saveeditvatcode' => 1]);
        $this->assertSame('RC', DB::table('tbl_vat_code')->where('id', $rc)->value('code'), 'an FTA code keeps its code');

        $this->actingAs($this->admin)->get('/branch')->assertOk()->assertDontSee('RC — Reverse Charge');
    }

    /** The wholesale VAT on the making is in the document currency, like its subtotal and total. */
    public function test_the_wholesale_vat_is_in_the_document_currency(): void
    {
        // AED: unchanged
        $this->assertSame([300.0, 10.0, 310.0], InvoiceMath::wholesaleAmounts(200, 0, 0, 0, 1, 5.0, 100.0));
        // USD at 3.6725: making 367.25 AED = 100 USD, VAT 5 USD
        [$subtotal, $vat, $total] = InvoiceMath::wholesaleAmounts(367.25, 0, 0, 0, 3.6725, 5.0, 3672.5);
        $this->assertSame([1100.0, 5.0, 1105.0], [$subtotal, $vat, $total]);

        $this->assertSame(['subtotal' => 1100.0, 'vat' => 5.0, 'total' => 1105.0], ReturnMath::purchaseAmounts(367.25, 3672.5, 3.6725, 5.0, true));

        foreach (['createinvoicewholesale', 'entersalesreturn1', 'entersalesreturn2', 'editpurchasereturn', 'viewpurchasereturn'] as $page) {
            $this->assertStringNotContainsString('var vat = Number(totalmaking) *  (vat_rate/100);', file_get_contents(resource_path("views/pages/{$page}.blade.php")), $page);
        }
    }

    public function test_both_settings_pages_save_the_vat_rules(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($this->admin)
            ->test(GeneralSettings::class)
            ->fillForm(['vat_tax_free_sales_code' => 'EX', 'vat_rc_purchases' => false])
            ->call('save')
            ->assertHasNoFormErrors();
        app(SiteConfig::class)->refresh();
        $this->assertSame(['EX', false], [R::taxFreeSalesCode(), R::rcPurchases()]);

        $row = DB::table('tbl_config')->where('id', 1)->first();
        $this->actingAs($this->admin)->get('/generalset')->assertOk()->assertSee('name="vat_tax_free_sales_code"', false);
        $this->actingAs($this->admin)->post('/generalset', [
            'save' => 1, 'company_name' => $row->company_name, 'trn' => $row->trn, 'website' => $row->website,
            'cookie_lifetime' => 24, 'exchange_rate_accuracy' => 4, 'weight_accuracy' => 3, 'amount_accuracy' => 2,
            'print_language' => 'en', 'country' => 'AE', 'vat_tax_free_sales_code' => 'OS', 'vat_rc_purchases' => '1',
        ])->assertRedirect('/generalset');
        app(SiteConfig::class)->refresh();
        $this->assertSame(['OS', true], [R::taxFreeSalesCode(), R::rcPurchases()]);
    }

    // ------------------------------------------------------------------ data

    private function party(string $name, array $columns): int
    {
        return $this->row('tbl_party', $columns + ['party_name' => 'TC '.$name, 'contact_number' => '05'.random_int(10000000, 99999999), 'currency' => 1, 'branch' => self::BRANCH]);
    }

    /** $lines = [[item, subtotal, vat]]; Fix documents (VAT on the subtotal). */
    private function document(string $kind, int $party, int $tax, array $lines): int
    {
        [$header, $details, $parent, $typeColumn, $taxColumn] = VatRegisterService::DOCUMENTS[$kind];
        $subtotal = array_sum(array_column($lines, 1));
        $vat = array_sum(array_column($lines, 2));

        $id = $this->row($header, [
            $typeColumn => 2, $taxColumn => $tax, 'date' => self::DATE, 'party' => $party, 'currency' => 1, 'exchangerate' => 1,
            'subtotal' => $subtotal, 'vat' => $vat, 'total' => $subtotal + $vat, 'subtotalmaking' => 0, 'totalmaking' => 0, 'branch' => self::BRANCH,
        ]);
        foreach ($lines as [$item, $lineSubtotal, $lineVat]) {
            $this->row($details, [
                $parent => $id, 'item_id' => $item, 'quantity' => 1, 'gweight' => 1, 'pweight' => 1,
                'subtotal' => $lineSubtotal, 'totalmaking' => 0, 'vat' => $lineVat, 'total' => $lineSubtotal + $lineVat, 'branch' => self::BRANCH,
            ]);
        }

        return $id;
    }

    /** $lines = [[amount, vat]] */
    private function cheque(array $lines): int
    {
        $subtotal = array_sum(array_column($lines, 0));
        $vat = array_sum(array_column($lines, 1));
        $id = $this->row('tbl_expense_main', [
            'taxtype' => 1, 'date' => self::DATE, 'party' => $this->id['supplier'], 'currency' => 1, 'exchangerate' => 1,
            'subtotal' => $subtotal, 'vat' => $vat, 'total' => $subtotal + $vat, 'branch' => self::BRANCH,
        ]);
        foreach ($lines as [$amount, $lineVat]) {
            $this->row('tbl_expense', [
                'expense_id' => $id, 'taxtype' => 1, 'date' => self::DATE, 'party' => $this->id['supplier'], 'currency' => 1, 'exchangerate' => 1,
                'subtotal' => $amount, 'vat' => $lineVat, 'total' => $amount + $lineVat,
            ]);
        }

        return $id;
    }

    /** @return array<int, array{0: string|null, 1: string|null}> [code, rate] per line */
    private function codes(string $table, string $key, int $id): array
    {
        return DB::table($table)->where($key, $id)->orderBy('id')->get(['vat_code', 'vat_rate'])
            ->map(fn ($line) => [$line->vat_code, $line->vat_rate === null ? null : number_format((float) $line->vat_rate, 2, '.', '')])->all();
    }
}
