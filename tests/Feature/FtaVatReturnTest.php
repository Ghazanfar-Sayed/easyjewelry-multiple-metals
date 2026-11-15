<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\VatReturn;
use App\Models\User;
use App\Services\SiteConfig;
use App\Services\VatRegisterService;
use App\Services\VatReturnService;
use App\Support\VatPeriods;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use RuntimeException;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * FTA plan F12: the VAT 201 return of a period, from the tax codes of the lines, in both UIs; a draft
 * keeps the hand-entered figures and "Mark as filed" freezes it and files the period.
 *
 * June 2031 on a branch in Sharjah, every figure worked out by hand:
 *   1c  SR invoice 1000 + 50, its credit note −100 − 5, RC gold to a dealer 2000 (no VAT) → 2900 / 45
 *   4   export 400 (zero rated)
 *   3   RC bill from Switzerland 1000 → the company's VAT 50 (also in 10)
 *   6   bill through customs 500, import VAT 25 (also in 10)
 *   8   4800 / 120
 *   9   SR bill 600 + 30, recoverable expense 300 + 15, debit note −60 − 3 → 840 / 42
 *       (a non-recoverable expense 100 + 5 is left out)
 *   10  1500 / 75;  11  2340 / 117
 *   12 due 120, 13 recoverable 117, 14 net 3
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FtaVatReturnTest.php
 */
class FtaVatReturnTest extends TestCase
{
    use InsertsLegacyRows;

    private const FROM = '2031-06-01';

    private const TO = '2031-06-30';

    private const DATE = '2031-06-15';

    private User $admin;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->admin = User::where('role', 1)->firstOrFail();
        DB::table('tbl_config')->where('id', 1)->update(['trn' => '100555666700003', 'emirate' => 'DXB', 'vat_rate' => 5, 'vat_rc_purchases' => 1, 'closing_date' => '12-31']);
        app(SiteConfig::class)->refresh();
        $this->documents();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    public function test_the_boxes(): void
    {
        $return = app(VatReturnService::class)->compute(self::FROM, self::TO);
        $box = fn (string $key) => [$return['boxes'][$key]['amount'], $return['boxes'][$key]['vat']];

        $this->assertSame([2900.0, 45.0], $box('1c'));
        $this->assertSame([0.0, 0.0], $box('1b'), 'the branch is in Sharjah, not the company emirate');
        $this->assertSame([400.0, 0.0], $box('4'));
        $this->assertSame([1000.0, 50.0], $box('3'));
        $this->assertSame([500.0, 25.0], $box('6'));
        $this->assertSame([4800.0, 120.0], $box('8'));
        $this->assertSame([840.0, 42.0], $box('9'));
        $this->assertSame([1500.0, 75.0], $box('10'));
        $this->assertSame([2340.0, 117.0], $box('11'));
        $this->assertSame([120.0, 117.0, 3.0], [$return['due'], $return['recoverable'], $return['net']]);
        $this->assertSame([], $return['warnings']);

        // the lines behind a box
        // the invoices first, then the credit note
        $this->assertSame(['SR', 'RC', 'SR'], array_column($return['lines']['1c'], 'code'));
        $this->assertCount(3, $return['lines']['9']);

        // hand-entered boxes and adjustments
        $manual = ['boxes' => ['2' => ['amount' => -200, 'vat' => -10]], 'adjustments' => ['1c' => -1.5]];
        $adjusted = app(VatReturnService::class)->compute(self::FROM, self::TO, $manual);
        $this->assertSame([4600.0, 110.0, -1.5], array_values($adjusted['boxes']['8']));
        $this->assertSame(108.5, $adjusted['due']);
    }

    public function test_a_draft_then_filing_freezes_the_return_and_files_the_period(): void
    {
        $service = app(VatReturnService::class);
        $service->saveDraft(self::FROM, self::TO, ['adjustments' => ['9' => 2]], (int) $this->admin->userid);
        $this->assertEquals(['boxes' => ['2' => ['amount' => 0, 'vat' => 0], '7' => ['amount' => 0, 'vat' => 0]], 'adjustments' => ['9' => 2]], $service->manual(self::FROM, self::TO));
        $this->assertFalse(VatReturnService::isFiled(self::DATE));

        $snapshot = $service->markFiled(self::FROM, self::TO, $service->manual(self::FROM, self::TO), '2031-07-20', 'VAT201-2031-06', (int) $this->admin->userid);
        $this->assertSame([120.0, 119.0, 1.0], [$snapshot['due'], $snapshot['recoverable'], $snapshot['net']]);
        $this->assertTrue(VatReturnService::isFiled(self::DATE));
        $this->assertFalse(VatReturnService::isFiled('2031-07-01'));

        $row = $service->find(self::FROM, self::TO);
        $this->assertSame(['filed', 'VAT201-2031-06', '2031-07-20'], [$row->status, $row->fta_reference, (string) $row->filed_on]);

        $this->expectException(RuntimeException::class);
        $service->saveDraft(self::FROM, self::TO, [], (int) $this->admin->userid);
    }

    public function test_both_pages_show_the_return_and_open_a_box(): void
    {
        VatPeriods::save(VatPeriods::MONTHLY);
        $june = 5;

        $this->actingAs($this->admin)->get('/vatreturn?year=2031&period='.$june.'&box=1c')->assertOk()
            ->assertSee('VAT Return (VAT 201)')->assertSee('2,900.00')->assertSee('4,800.00')
            ->assertSee('Box 1c')->assertSee('Invoice #');

        // Classic: save a draft, then mark it filed
        $this->actingAs($this->admin)->post('/vatreturn', ['year' => 2031, 'period' => $june, 'savedraft' => 1, 'manual' => ['adjustments' => ['1c' => '-1']]])
            ->assertRedirect('/vatreturn?year=2031&period='.$june);
        $this->assertSame(['1c' => -1], app(VatReturnService::class)->manual(self::FROM, self::TO)['adjustments']);
        $this->actingAs($this->admin)->post('/vatreturn', ['year' => 2031, 'period' => $june, 'markfiled' => 1, 'filed_on' => '2031-07-20', 'fta_reference' => 'REF-1', 'manual' => ['adjustments' => ['1c' => '-1']]]);
        $this->assertTrue(VatReturnService::isFiled(self::DATE));
        $this->actingAs($this->admin)->get('/vatreturn?year=2031&period='.$june)->assertOk()->assertSee('Filed 20/07/2031')->assertDontSee('Save draft');

        // the panel
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($this->admin)->test(VatReturn::class)
            ->set('year', 2031)->set('period', $june)
            ->assertSee('2,900.00')->assertSee('REF-1')
            ->call('open', '6')->assertSee('Customs declaration DXB-77')
            ->assertActionHidden('markFiled');
    }

    // ------------------------------------------------------------------ data

    private function documents(): void
    {
        $this->branch = $this->row('tbl_branch', ['name' => 'VR Sharjah '.uniqid(), 'email' => '', 'landline_number' => '', 'mobile_number' => '', 'address' => '', 'emirate' => 'SHJ']);
        $retail = $this->party(['party_name' => 'VR Walk-in']);
        $dealer = $this->party(['party_name' => 'VR Dealer', 'type' => 2, 'trn' => '100123456700003', 'vat_registered' => 1, 'rc_declaration_date' => '2031-01-01']);
        $export = $this->party(['party_name' => 'VR Mumbai', 'country' => 'IN']);
        $supplier = $this->party(['party_name' => 'VR Supplier', 'type' => 2, 'trn' => '100999888700003', 'vat_registered' => 1]);
        $swiss = $this->party(['party_name' => 'VR Refinery CH', 'country' => 'CH']);
        $sr = DB::table('tbl_vat_code')->where('code', 'SR')->value('id');
        $item = $this->row('tbl_item', ['item_code' => 'VR-22'.uniqid(), 'description' => 'VR item', 'karat' => '22', 'barcodeable' => 2, 'taxable' => 1, 'vat_code_id' => $sr]);

        $this->document('invoice', $retail, 1, $item, 1000, 50);
        $this->document('salesreturn', $retail, 1, $item, 100, 5);
        $this->document('invoice', $dealer, 2, $item, 2000, 0);
        $this->document('invoice', $export, 2, $item, 400, 0);
        $this->document('bill', $supplier, 1, $item, 600, 30);
        $this->document('purchasereturn', $supplier, 1, $item, 60, 3);
        $this->document('bill', $swiss, 2, $item, 1000, 0);
        $this->document('bill', $swiss, 2, $item, 500, 0, ['customs_declaration_no' => 'DXB-77', 'import_vat_paid' => 25, 'country_of_origin' => 'CH']);

        $bank = $this->row('tbl_account', ['name' => 'VR Bank', 'type' => 1, 'currency' => 1]);
        foreach ([[300, 15, 1], [100, 5, 0]] as [$amount, $vat, $recoverable]) {
            $cheque = $this->row('tbl_expense_main', ['taxtype' => 1, 'date' => self::DATE, 'party' => $supplier, 'expense_account' => $bank, 'currency' => 1, 'exchangerate' => 1, 'subtotal' => $amount, 'vat' => $vat, 'total' => $amount + $vat, 'branch' => $this->branch]);
            $this->row('tbl_expense', ['expense_id' => $cheque, 'taxtype' => 1, 'date' => self::DATE, 'party' => $supplier, 'currency' => 1, 'exchangerate' => 1, 'expense_account' => $bank, 'bank_account' => $bank, 'memo' => 'Rent', 'subtotal' => $amount, 'vat' => $vat, 'total' => $amount + $vat, 'vat_recoverable' => $recoverable]);
        }
    }

    private function party(array $columns): int
    {
        return $this->row('tbl_party', $columns + ['contact_number' => '05'.random_int(10000000, 99999999), 'currency' => 1, 'branch' => $this->branch]);
    }

    /** A Fix document of one line: $subtotal + $vat, taxable when it carries VAT. */
    private function document(string $kind, int $party, int $tax, int $item, float $subtotal, float $vat, array $extra = []): int
    {
        [$header, $details, $key, $typeColumn, $taxColumn] = VatRegisterService::DOCUMENTS[$kind];
        $id = $this->row($header, $extra + [
            $typeColumn => 2, $taxColumn => $tax, 'date' => self::DATE, 'party' => $party, 'currency' => 1, 'exchangerate' => 1,
            'subtotal' => $subtotal, 'vat' => $vat, 'total' => $subtotal + $vat, 'subtotalmaking' => 0, 'totalmaking' => 0, 'branch' => $this->branch,
        ]);
        $this->row($details, [
            $key => $id, 'item_id' => $item, 'description' => 'VR line', 'quantity' => 1, 'gweight' => 1, 'pweight' => 1,
            'subtotal' => $subtotal, 'totalmaking' => 0, 'vat' => $vat, 'total' => $subtotal + $vat, 'branch' => $this->branch,
        ]);

        return $id;
    }
}
