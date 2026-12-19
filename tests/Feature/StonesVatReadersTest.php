<?php

namespace Tests\Feature;

use App\Services\EInvoice\PostingService;
use App\Services\FafExportService;
use App\Services\SiteConfig;
use App\Services\VatRegisterService;
use App\Services\VatReturnService;
use App\Support\PostedDocument;
use App\Support\TaxInvoice;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Stones are never taxed (App\Support\Stones, user's choice 2026-12-19): the VAT readers take the VAT of
 * an Unfix document as totalmaking − subtotalmaking − totalstonevalue (its header totalmaking carries the
 * stones), tax a Fix line W/O Hedge on subtotal − stone value, and report the stones as zero rated.
 *
 * On a branch in Sharjah and a month nothing else uses:
 *   Unfix invoice  line subtotal 2000 = metal 1500 + making 300 + stones 200, VAT 15 (5 % of the making);
 *                  header totalmaking 515 = 300 + 15 + 200
 *   Fix invoice    line subtotal 1100 = metal 800 + making 200 + stones 100, VAT 50 (5 % of 1000)
 *   Fix bill       the same figures as the Fix invoice
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/StonesVatReadersTest.php
 */
class StonesVatReadersTest extends TestCase
{
    use InsertsLegacyRows;

    private const FROM = '2033-04-01';

    private const TO = '2033-04-30';

    private const DATE = '2033-04-15';

    private int $branch;

    /** @var array<string, int> */
    private array $id = [];

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        DB::table('tbl_config')->where('id', 1)->update(['trn' => '100555666700003', 'emirate' => 'DXB', 'vat_rate' => 5, 'einvoice_start_date' => '2033-01-01']);
        app(SiteConfig::class)->refresh();
        $this->documents();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    public function test_the_vat_registers_tax_the_making_and_the_metal_but_never_the_stones(): void
    {
        $registers = app(VatRegisterService::class);

        $sales = $registers->report('sales', self::DATE, self::DATE, $this->branch);
        $this->assertSame(
            [[$this->id['unfix'], 300.0, 15.0], [$this->id['fix'], 1000.0, 50.0]],
            $this->shape($sales['rows'], ['id', 'standard', 'vat'])
        );

        $purchases = $registers->report('purchases', self::DATE, self::DATE, $this->branch);
        $this->assertSame([[$this->id['bill'], 1000.0, 50.0]], $this->shape($purchases['rows'], ['id', 'standard', 'vat']));

        // the stones are the zero-rated part of each invoice
        $zero = $registers->zeroRated(self::DATE, self::DATE, $this->branch);
        $this->assertSame(
            [[$this->id['unfix'], 'Stones (no VAT)', 200.0], [$this->id['fix'], 'Stones (no VAT)', 100.0]],
            $this->shape($zero['rows'], ['id', 'reason', 'zero'])
        );

        // the line view: the line's VAT rate is worked out on its taxable value, 5 %
        $lines = $registers->lines('sales', self::DATE, self::DATE, $this->branch);
        $this->assertSame(
            [[$this->id['unfix'], 300.0, 200.0, 15.0, '5%'], [$this->id['fix'], 1000.0, 100.0, 50.0, '5%']],
            $this->shape($lines['rows'], ['id', 'standard', 'zero', 'vat', 'vatrate'])
        );
    }

    public function test_the_vat_return_puts_the_sold_stones_in_box_4(): void
    {
        $return = app(VatReturnService::class)->compute(self::FROM, self::TO);
        $box = fn (string $key): array => [round($return['boxes'][$key]['amount'], 2), round($return['boxes'][$key]['vat'], 2)];

        $this->assertSame([1300.0, 65.0], $box('1c'));
        $this->assertSame([300.0, 0.0], $box('4'));
        // bought stones are not reported, like any zero-rated purchase
        $this->assertSame([1000.0, 50.0], $box('9'));
        $this->assertSame(['Stones (no VAT): Ring', 'Stones (no VAT): Ring'], array_column($return['lines']['4'], 'description'));
    }

    public function test_the_tax_invoice_prints_the_stones_as_a_zero_rated_row(): void
    {
        $tax = TaxInvoice::for('invoice', DB::table('tbl_invoice')->where('id', $this->id['fix'])->first());

        $this->assertSame(
            [['Ring', 1000.0, '', 5.0, 50.0], ['Ring — Stones (no VAT)', 100.0, 'ZR', 0.0, 0.0]],
            array_map(fn (array $l) => [$l['description'], round($l['taxable'], 2), $l['code'] === 'ZR' ? 'ZR' : '', round($l['rate'], 2), round($l['vat'], 2)], $tax->lines)
        );
        $this->assertSame(1100.0, round($tax->taxable, 2));
    }

    public function test_the_einvoice_register_and_the_audit_file_leave_the_stones_out_of_the_vat(): void
    {
        $row = PostingService::registerQuery(['type' => [PostedDocument::INVOICE], 'id' => $this->id['unfix']])->first();
        $this->assertSame([500.0, 15.0, 515.0], [round((float) $row->net, 2), round((float) $row->vat, 2), round((float) $row->total, 2)]);

        $data = app(FafExportService::class)->build(self::FROM, self::TO);
        $supplies = array_values(array_filter($data['supplies'], fn (array $l) => str_starts_with((string) $l['ProductDescription'], 'Ring')));
        $this->assertSame(
            [['Ring', 300.0, 15.0], ['Ring — Stones (no VAT)', 200.0, 0.0], ['Ring', 1000.0, 50.0], ['Ring — Stones (no VAT)', 100.0, 0.0]],
            array_map(fn (array $l) => [$l['ProductDescription'], round($l['SupplyValueAED'], 2), round($l['VATValueAED'], 2)], $supplies)
        );
        $this->assertSame('ZR', $supplies[1]['TaxCode']);
    }

    private function documents(): void
    {
        $this->branch = $this->row('tbl_branch', ['name' => 'ST Sharjah '.uniqid(), 'email' => '', 'landline_number' => '', 'mobile_number' => '', 'address' => '', 'emirate' => 'SHJ']);
        $customer = $this->row('tbl_party', ['party_name' => 'ST Customer', 'contact_number' => '05'.random_int(10000000, 99999999), 'currency' => 1, 'branch' => $this->branch]);
        $supplier = $this->row('tbl_party', ['party_name' => 'ST Supplier', 'type' => 2, 'trn' => '100999888700003', 'vat_registered' => 1, 'contact_number' => '05'.random_int(10000000, 99999999), 'currency' => 1, 'branch' => $this->branch]);
        $sr = DB::table('tbl_vat_code')->where('code', 'SR')->value('id');
        $item = $this->row('tbl_item', ['item_code' => 'ST-21'.uniqid(), 'description' => 'ST item', 'karat' => '21', 'barcodeable' => 2, 'taxable' => 1, 'vat_code_id' => $sr]);

        $this->id['unfix'] = $this->document('invoice', $customer, 1, $item, 2000, 300, 200, 15);
        $this->id['fix'] = $this->document('invoice', $customer, 2, $item, 1100, 200, 100, 50);
        $this->id['bill'] = $this->document('bill', $supplier, 2, $item, 1100, 200, 100, 50);
    }

    /** A taxable document of one line with stones; its header totalmaking as App\Support\MakingVat stores it. */
    private function document(string $kind, int $party, int $type, int $item, float $subtotal, float $making, float $stones, float $vat): int
    {
        [$header, $details, $key, $typeColumn, $taxColumn] = VatRegisterService::DOCUMENTS[$kind];
        $id = $this->row($header, [
            $typeColumn => $type, $taxColumn => 1, 'date' => self::DATE, 'party' => $party, 'currency' => 1, 'exchangerate' => 1,
            'subtotal' => $subtotal, 'vat' => $vat, 'total' => $subtotal + $vat, 'subtotalmaking' => $making,
            // Unfix: making + its VAT + the stones; Fix W/O Hedge: the making + the stones
            'totalmaking' => $making + ($type === 1 ? $vat : 0) + $stones,
            'totalstoneweight' => 2, 'totalstonevalue' => $stones, 'branch' => $this->branch,
        ]);
        $this->row($details, [
            $key => $id, 'item_id' => $item, 'description' => 'Ring', 'quantity' => 1, 'gweight' => 12, 'pweight' => 8.75,
            'subtotal' => $subtotal, 'totalmaking' => $making, 'vat' => $vat, 'total' => $subtotal + $vat, 'vat_code' => 'SR', 'vat_rate' => 5,
            'stone_weight' => 2, 'stone_rate' => $stones / 2, 'stone_value' => $stones, 'branch' => $this->branch,
        ]);

        return $id;
    }

    /** The named fields of each row, floats rounded so hand-worked figures compare exactly. */
    private function shape(array $rows, array $fields): array
    {
        return array_map(fn (array $row) => array_map(
            fn (string $field) => is_float($row[$field]) ? round($row[$field], 6) : $row[$field],
            $fields
        ), $rows);
    }
}
