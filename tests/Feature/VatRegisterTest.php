<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\VatRegisters;
use App\Filament\Pages\Reports\VatReport;
use App\Models\User;
use App\Services\VatRegisterService;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The VAT registers on a branch and a date of their own: a mixed invoice (a taxable and a
 * non-taxable line), an Unfix invoice whose line subtotal still carries a metal value, a tax-free
 * USD invoice and a sales return; a taxable and a tax-free bill and a purchase return; a cheque
 * charging two accounts and one without VAT; a VAT payment and a refund. Every figure below is
 * worked out by hand, and each register's VAT must equal its lines of the VAT Report.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/VatRegisterTest.php
 */
class VatRegisterTest extends TestCase
{
    use InsertsLegacyRows;

    private const BRANCH = 9;

    private const DATE = '2031-06-15';

    private const USD_RATE = 3.6725;

    /** @var array<string, int> */
    private array $id = [];

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->documents();
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    public function test_vat_on_sales_lists_the_invoices_with_vat_and_the_sales_returns(): void
    {
        $report = app(VatRegisterService::class)->sales(self::DATE, self::DATE, self::BRANCH);

        $this->assertSame(
            [
                // the taxable line of the mixed invoice; the other line is zero rated
                ['invoice', $this->id['mixed'], 'VR Customer 0501', 'TRN-C-100', 'Fix', 1000.0, 50.0, 1050.0],
                // Unfix: the making (300), not the line subtotal that still carries a metal value
                ['invoice', $this->id['unfix'], 'VR Customer 0501', 'TRN-C-100', 'Unfix', 300.0, 15.0, 315.0],
                ['salesreturn', $this->id['salesreturn'], 'VR Customer 0501', 'TRN-C-100', 'Fix', -200.0, -10.0, -210.0],
            ],
            $this->shape($report['rows'], ['kind', 'id', 'label', 'trn', 'fix', 'standard', 'vat', 'total'])
        );

        $this->assertSame(['standard' => 1300.0, 'vat' => 65.0, 'total' => 1365.0], $report['totals']['documents']);
        $this->assertSame(['standard' => 1100.0, 'vat' => 55.0, 'total' => 1155.0], $report['totals']['net']);

        // = VAT on Sales and VAT on Sales Return of the VAT Report
        $this->assertSame([65.0, 10.0], [$this->vatReport('VAT on Sales'), $this->vatReport('VAT on Sales Return')]);
    }

    public function test_zero_rated_sales_take_the_lines_without_vat(): void
    {
        $report = app(VatRegisterService::class)->zeroRated(self::DATE, self::DATE, self::BRANCH);

        $this->assertSame(
            [
                ['invoice', $this->id['mixed'], 'Non-taxable items', 500.0],
                ['invoice', $this->id['taxfree'], 'Tax-free invoice', 3672.5],
            ],
            $this->shape($report['rows'], ['kind', 'id', 'reason', 'zero'])
        );
        $this->assertSame(['zero' => 4172.5], $report['totals']['net']);
    }

    public function test_vat_on_purchases_lists_the_bills_with_vat_and_the_purchase_returns(): void
    {
        $report = app(VatRegisterService::class)->purchases(self::DATE, self::DATE, self::BRANCH);

        $this->assertSame(
            [
                ['bill', $this->id['bill'], 'VR Supplier 0601', 'TRN-S-200', 2000.0, 100.0],
                ['purchasereturn', $this->id['purchasereturn'], 'VR Supplier 0601', 'TRN-S-200', -400.0, -20.0],
            ],
            $this->shape($report['rows'], ['kind', 'id', 'label', 'trn', 'standard', 'vat'])
        );
        $this->assertSame(80.0, $report['totals']['net']['vat']);
        $this->assertSame([100.0, 20.0], [$this->vatReport('VAT on Purchase'), $this->vatReport('VAT on Purchase Return')]);
    }

    public function test_vat_on_expenses_lists_the_cheques_with_vat(): void
    {
        $report = app(VatRegisterService::class)->expenses(self::DATE, self::DATE, self::BRANCH);

        $this->assertSame(
            [['expense', $this->id['cheque'], 'VR Supplier 0601', 'VR Rent, VR Utilities', 500.0, 25.0, 525.0]],
            $this->shape($report['rows'], ['kind', 'id', 'label', 'accounts', 'net', 'vat', 'total'])
        );
        $this->assertSame(25.0, $this->vatReport('VAT on Expense'));
    }

    public function test_vat_paid_lists_the_payments_and_refunds_without_a_party(): void
    {
        $report = app(VatRegisterService::class)->payments(self::DATE, self::DATE, self::BRANCH);

        $this->assertSame(
            [
                ['VAT Payment', 'VR Bank', 1000.0, 0.0],
                ['VAT Refund', 'VR Bank', 0.0, 200.0],
            ],
            $this->shape($report['rows'], ['document', 'bank', 'paid', 'refunded'])
        );
        $this->assertSame(['paid' => 1000.0, 'refunded' => 200.0, 'net' => 800.0], $report['totals']['net']);
        $this->assertSame([1000.0, 200.0], [$this->vatReport('VAT Paid'), $this->vatReport('VAT Received')]);
    }

    public function test_the_classic_pages_render_the_registers(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $query = 'fromdate=15/06/2031&todate=15/06/2031&branch='.self::BRANCH;

        $this->actingAs($admin)
            ->get('/vatreportsales?'.$query)
            ->assertOk()
            ->assertSee('TRN-C-100')
            ->assertSee('<i>Sales Return #'.$this->id['salesreturn'].'</i>', false)
            ->assertSee('1,155.00')
            ->assertSee('viewinvoice?id='.$this->id['mixed'], false)
            ->assertSee('vatreportzerorated?fromdate=15%2F06%2F2031&amp;todate=15%2F06%2F2031&amp;branch='.self::BRANCH, false);

        $this->actingAs($admin)->get('/vatreportzerorated?'.$query)->assertOk()->assertSee('4,172.50')->assertSee('Tax-free invoice');
        $this->actingAs($admin)->get('/vatreportpurchases?'.$query)->assertOk()->assertSee('TRN-S-200')->assertSee('viewpurchasereturn?id='.$this->id['purchasereturn'], false);
        $this->actingAs($admin)->get('/vatreportexpenses?'.$query)->assertOk()->assertSee('VR Rent, VR Utilities')->assertSee('viewexpense?id='.$this->id['cheque'], false);
        $this->actingAs($admin)->get('/vatreportpaid?'.$query)->assertOk()->assertSee('VAT Refund')->assertSee('800.00');
    }

    public function test_the_filament_page_renders_the_registers(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $filters = ['fromdate' => self::DATE, 'todate' => self::DATE, 'branch' => self::BRANCH];

        Livewire::actingAs($admin)
            ->test(VatRegisters::class, ['tab' => 'sales', 'filters' => $filters])
            ->assertOk()
            ->assertSee('TRN-C-100')
            ->assertSee('1,155.00');

        Livewire::actingAs($admin)
            ->test(VatRegisters::class, ['tab' => 'zerorated', 'filters' => $filters])
            ->assertOk()
            ->assertSee('Non-taxable items')
            ->assertSee('4,172.50');

        Livewire::actingAs($admin)
            ->test(VatRegisters::class, ['tab' => 'paid', 'filters' => $filters])
            ->assertOk()
            ->assertSee('VR Bank')
            ->assertSee('800.00');
    }

    // ------------------------------------------------------------------ data

    /** The VAT Amount of one line of the VAT Report on DATE and BRANCH. */
    private function vatReport(string $line): float
    {
        foreach (VatReport::build(self::DATE, self::DATE, self::BRANCH)['rows'] as $row) {
            if ($row['type'] === $line) {
                return (float) str_replace(',', '', strip_tags(explode(' ', $row['vat'])[0]));
            }
        }

        return NAN;
    }

    private function documents(): void
    {
        $customer = $this->row('tbl_party', ['party_name' => 'VR Customer', 'contact_number' => '0501', 'trn' => 'TRN-C-100', 'currency' => 1]);
        $supplier = $this->row('tbl_party', ['party_name' => 'VR Supplier', 'contact_number' => '0601', 'trn' => 'TRN-S-200', 'currency' => 1]);
        $item = $this->row('tbl_item', ['item_code' => 'VR-22', 'description' => 'VR item', 'karat' => '22', 'barcodeable' => 2, 'taxable' => 1]);

        // [subtotal, totalmaking, vat] per line; the header carries their sums
        $this->id['mixed'] = $this->document('invoice', $customer, 2, 1, 1.0, $item, [[1000, 200, 50], [500, 100, 0]]);
        $this->id['unfix'] = $this->document('invoice', $customer, 1, 1, 1.0, $item, [[2300, 300, 15]]);
        $this->id['taxfree'] = $this->document('invoice', $customer, 2, 2, self::USD_RATE, $item, [[1000, 100, 0]]);
        $this->id['salesreturn'] = $this->document('salesreturn', $customer, 2, 1, 1.0, $item, [[200, 50, 10]]);
        $this->document('invoice', $customer, 2, 1, 1.0, $item, [[999, 0, 49.95]], '2031-06-16');
        $this->document('invoice', $customer, 2, 1, 1.0, $item, [[999, 0, 49.95]], self::DATE, 8);

        $this->id['bill'] = $this->document('bill', $supplier, 2, 1, 1.0, $item, [[2000, 300, 100]]);
        $this->document('bill', $supplier, 2, 2, 1.0, $item, [[700, 0, 0]]);
        $this->id['purchasereturn'] = $this->document('purchasereturn', $supplier, 2, 1, 1.0, $item, [[400, 0, 20]]);

        $bank = $this->row('tbl_account', ['name' => 'VR Bank', 'type' => 1, 'currency' => 1]);
        $rent = $this->row('tbl_account', ['name' => 'VR Rent', 'type' => 2, 'currency' => 1]);
        $utilities = $this->row('tbl_account', ['name' => 'VR Utilities', 'type' => 2, 'currency' => 1]);
        $this->id['cheque'] = $this->cheque($supplier, $bank, [[$rent, 300, 15], [$utilities, 200, 10]]);
        $this->cheque($supplier, $bank, [[$rent, 50, 0]]);

        foreach ([[1, 0, 1000], [2, 0, 200], [2, $customer, 5000]] as [$type, $party, $amount]) {
            $this->row('tbl_transaction_currency', ['type' => $type, 'party' => $party, 'amount' => $amount, 'currency' => 1, 'bank_account' => $bank, 'date' => self::DATE, 'branch' => self::BRANCH]);
        }
    }

    /** A document of VatRegisterService::DOCUMENTS whose header carries the sums of its lines. */
    private function document(string $kind, int $party, int $type, int $tax, float $rate, int $item, array $lines, string $date = self::DATE, int $branch = self::BRANCH): int
    {
        [$header, $details, $parent, $typeColumn, $taxColumn] = VatRegisterService::DOCUMENTS[$kind];
        $subtotal = array_sum(array_column($lines, 0));
        $making = array_sum(array_column($lines, 1));
        $vat = array_sum(array_column($lines, 2));

        $id = $this->row($header, [
            $typeColumn => $type, $taxColumn => $tax, 'date' => $date, 'party' => $party, 'currency' => 1, 'exchangerate' => $rate,
            'subtotal' => $subtotal, 'vat' => $vat, 'total' => $subtotal + $vat,
            // an Unfix document's VAT is on its making: totalmaking = subtotalmaking + that VAT
            'subtotalmaking' => $making, 'totalmaking' => $making + ($type === 1 ? $vat : 0), 'branch' => $branch,
        ]);

        foreach ($lines as [$lineSubtotal, $lineMaking, $lineVat]) {
            $this->row($details, [
                $parent => $id, 'item_id' => $item, 'quantity' => 1, 'gweight' => 1, 'pweight' => 0.92,
                'subtotal' => $lineSubtotal, 'totalmaking' => $lineMaking, 'vat' => $lineVat, 'total' => $lineSubtotal + $lineVat, 'branch' => $branch,
            ]);
        }

        return $id;
    }

    /** An expense cheque on DATE; $lines = [[account charged, VAT-free amount, VAT]] (`bank_account` is the account charged). */
    private function cheque(int $party, int $bank, array $lines): int
    {
        $subtotal = array_sum(array_column($lines, 1));
        $vat = array_sum(array_column($lines, 2));

        $id = $this->row('tbl_expense_main', [
            'date' => self::DATE, 'party' => $party, 'expense_account' => $bank, 'currency' => 1, 'exchangerate' => 1,
            'subtotal' => $subtotal, 'vat' => $vat, 'total' => $subtotal + $vat, 'branch' => self::BRANCH,
        ]);

        foreach ($lines as [$account, $amount, $lineVat]) {
            $this->row('tbl_expense', [
                'expense_id' => $id, 'date' => self::DATE, 'party' => $party, 'currency' => 1, 'exchangerate' => 1,
                'expense_account' => $bank, 'bank_account' => $account, 'subtotal' => $amount, 'vat' => $lineVat, 'total' => $amount + $lineVat,
            ]);
        }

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
