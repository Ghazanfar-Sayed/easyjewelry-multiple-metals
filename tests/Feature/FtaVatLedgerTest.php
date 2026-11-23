<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\AssetsAndLiabilities;
use App\Filament\Pages\Reports\BalanceSheet;
use App\Filament\Pages\Reports\CompanyBalanceSheetReport;
use App\Filament\Pages\Reports\VatReport;
use App\Models\User;
use App\Services\TrialBalanceService;
use App\Services\VatLedger;
use App\Services\VatRegisterService;
use App\Support\AccountCodes;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * FTA plan F11: one VAT engine (App\Services\VatLedger). The VAT Report of both UIs shows the real
 * taxable amounts (not VAT ÷ 0.05) and every line without VAT as zero rated (Tax-Free is 2, which the
 * legacy filter on invoicetax = 0 never matched); Assets & Liabilities, the Balance Sheet, the Company
 * Balance Sheet and the Chart of Accounts show the same VAT balance, and so does the Trial Balance.
 *
 * A branch and a date of their own, every figure worked out by hand:
 *   sales      Fix 1000 + 50 VAT, Unfix making 200 + 10 VAT, tax-free USD 500 @ 2 = 1000 zero rated
 *   returns    sales return 100 + 5, purchase return 40 + 2
 *   purchases  bill 400 + 20, cheque 300 + 15
 *   FTA        VAT paid 30, refunded 4
 *   balance    60 − 5 − 20 + 2 − 15 − 30 + 4 = −4 (refundable)
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FtaVatLedgerTest.php
 */
class FtaVatLedgerTest extends TestCase
{
    use InsertsLegacyRows;

    private const BRANCH = 9;

    private const DATE = '2031-06-15';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->admin = User::where('role', 1)->firstOrFail();
        $this->documents();
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    public function test_the_ledger_adds_the_registers_up(): void
    {
        $summary = app(VatLedger::class)->summary(self::DATE, self::DATE, self::BRANCH);

        $this->assertSame([
            'sales' => ['net' => 1200.0, 'vat' => 60.0],
            'salesreturns' => ['net' => 100.0, 'vat' => 5.0],
            'purchases' => ['net' => 400.0, 'vat' => 20.0],
            'purchasereturns' => ['net' => 40.0, 'vat' => 2.0],
            'expenses' => ['net' => 300.0, 'vat' => 15.0],
            'zero_rated' => 1000.0,
            'paid' => 30.0,
            'received' => 4.0,
            'balance' => -4.0,
        ], array_map(fn ($v) => is_array($v) ? array_map(fn ($f) => round($f, 6), $v) : round($v, 6), $summary));
    }

    public function test_the_vat_report_of_both_uis_shows_the_ledger(): void
    {
        $report = VatReport::build(self::DATE, self::DATE, self::BRANCH);
        $figure = fn (string $html): float => (float) str_replace(',', '', explode(' ', strip_tags($html))[0]);
        $row = fn (string $type) => collect($report['rows'])->firstWhere('type', $type);

        $this->assertSame(-4.0, round($report['vatbalance'], 6));
        $this->assertSame([60.0, 1200.0, 1260.0], [$figure($row('VAT on Sales')['vat']), $figure($row('VAT on Sales')['net']), $figure($row('VAT on Sales')['total'])], 'net = taxable amount, not VAT / 0.05');
        $this->assertSame(1000.0, $figure($row('Zero Rated Sales')['net']), 'the tax-free invoice is zero rated');
        $this->assertSame([15.0, 300.0], [$figure($row('VAT on Expense')['vat']), $figure($row('VAT on Expense')['net'])]);
        $this->assertSame('-', $row('VAT Received')['net']);
        $this->assertSame(['1,200.00', '1,000.00'], [explode(' ', $report['boxes'][2][1])[0], explode(' ', $report['boxes'][3][1])[0]]);

        $this->actingAs($this->admin)->get('/vatreport?fromdate=15/06/2031&todate=15/06/2031&branch='.self::BRANCH)->assertOk()
            ->assertSee('1,260.00')->assertSee('-4.00');
    }

    public function test_every_report_shows_the_same_vat_balance(): void
    {
        $ledger = app(VatLedger::class);
        $money = fn (float $v): string => number_format($v, (int) cfg('amount_accuracy'));

        // Assets & Liabilities: the period and branch
        $this->actingAs($this->admin)->get('/assetsandliabilities?fromdate=15/06/2031&todate=15/06/2031&branch='.self::BRANCH)->assertOk()
            ->assertSee($money($ledger->balance(self::DATE, self::DATE, self::BRANCH)));
        // Company Balance Sheet: the same, its rows adding up to it
        $this->actingAs($this->admin)->get('/companybalancesheetreport?fromdate=15/06/2031&todate=15/06/2031&branch='.self::BRANCH)->assertOk()
            ->assertSee($money(60 - 5))->assertSee($money(20 - 2 + 15))->assertSee($money(-4));
        // Chart of Accounts: every branch, negative while due
        $this->actingAs($this->admin)->get('/chartofaccounts?fromdate=2031-06-15&todate=2031-06-15')->assertOk()
            ->assertSee($money(-1 * $ledger->balance(self::DATE, self::DATE)));
        // Balance Sheet: from the beginning to its date, every branch, negated
        $this->actingAs($this->admin)->get('/balancesheet1?todate=15/06/2031')->assertOk()
            ->assertSee($money(-1 * $ledger->balance(null, self::DATE)));

        // Trial Balance: its VAT Payable account (credit less debit) is the same balance
        $trial = app(TrialBalanceService::class)->build(self::DATE, self::DATE, self::BRANCH);
        $vat = collect($trial['rows'])->firstWhere('label', 'VAT Payable');
        $this->assertNotNull($vat);
        $this->assertSame(-4.0, round((float) ($vat['credit'] ?? 0) - (float) ($vat['debit'] ?? 0), 6));
    }

    public function test_every_report_names_it_vat_payable_in_both_uis(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $code = AccountCodes::system('vat');
        $signed = $code.' · VAT Payable (negative: refundable)';
        $text = fn (mixed $v): string => html_entity_decode(strip_tags(json_encode($v, JSON_UNESCAPED_UNICODE)));

        $this->assertSame($code.' · VAT Payable', AccountCodes::vatPayableLabel());
        $this->assertSame('VAT Payable (negative: refundable)', AccountCodes::vatPayableLabel(false, true));

        // Classic: Assets & Liabilities (the net due, negative = refundable), Balance Sheet (signed like
        // the Chart of Accounts), Company Balance Sheet and the VAT Report footers
        $this->get('/assetsandliabilities?fromdate=15/06/2031&todate=15/06/2031&branch='.self::BRANCH)->assertOk()
            ->assertSee($signed)->assertDontSee('VAT Balance');
        $this->get('/balancesheet1?todate=15/06/2031')->assertOk()
            ->assertSee('<b>'.$code.' · VAT Payable</b>', false)->assertDontSee('VAT Liability');
        $this->get('/companybalancesheetreport?fromdate=15/06/2031&todate=15/06/2031&branch='.self::BRANCH)->assertOk()
            ->assertSee('VAT Payable (negative: refundable)')->assertDontSee('VAT Balance');
        $this->get('/vatreport?fromdate=15/06/2031&todate=15/06/2031&branch='.self::BRANCH)->assertOk()
            ->assertSee('VAT Payable (negative: refundable)');

        // Panel: the same pages
        $al = new AssetsAndLiabilities;
        $al->branch = self::BRANCH;
        $liabilities = $al->build('15/06/2031', '15/06/2031')['liabilityrows'];
        $this->assertContains($signed, array_column($liabilities, 2));
        $this->assertStringNotContainsString('VAT Balance', $text($liabilities));

        $sheet = $text((new BalanceSheet)->build(null, '15/06/2031'));
        $this->assertStringContainsString($code.' · VAT Payable', $sheet);
        $this->assertStringNotContainsString('VAT Liability', $sheet);

        Livewire::test(CompanyBalanceSheetReport::class)->assertSee('VAT Payable (negative: refundable)')->assertDontSee('VAT Balance');

        $footer = collect(VatReport::build(self::DATE, self::DATE, self::BRANCH)['rows'])->last();
        $this->assertSame('VAT Payable (negative: refundable)', $footer['type']);
    }

    // ------------------------------------------------------------------ data

    private function documents(): void
    {
        $customer = $this->row('tbl_party', ['party_name' => 'VL Customer', 'contact_number' => '0507', 'currency' => 1, 'branch' => self::BRANCH]);
        $supplier = $this->row('tbl_party', ['party_name' => 'VL Supplier', 'contact_number' => '0607', 'currency' => 1, 'branch' => self::BRANCH]);
        $item = $this->row('tbl_item', ['item_code' => 'VL-22', 'description' => 'VL item', 'karat' => '22', 'barcodeable' => 2, 'taxable' => 1]);

        // [subtotal, making, vat] per line
        $this->document('invoice', $customer, 2, 1, 1.0, $item, [[1000, 0, 50]]);
        $this->document('invoice', $customer, 1, 1, 1.0, $item, [[2000, 200, 10]]);
        $this->document('invoice', $customer, 2, 2, 2.0, $item, [[500, 0, 0]]);
        $this->document('salesreturn', $customer, 2, 1, 1.0, $item, [[100, 0, 5]]);
        $this->document('bill', $supplier, 2, 1, 1.0, $item, [[400, 0, 20]]);
        $this->document('purchasereturn', $supplier, 2, 1, 1.0, $item, [[40, 0, 2]]);

        $bank = $this->row('tbl_account', ['name' => 'VL Bank', 'type' => 1, 'currency' => 1]);
        $rent = $this->row('tbl_account', ['name' => 'VL Rent', 'type' => 2, 'currency' => 1]);
        $cheque = $this->row('tbl_expense_main', ['taxtype' => 1, 'date' => self::DATE, 'party' => $supplier, 'expense_account' => $bank, 'currency' => 1, 'exchangerate' => 1, 'subtotal' => 300, 'vat' => 15, 'total' => 315, 'branch' => self::BRANCH]);
        $this->row('tbl_expense', ['expense_id' => $cheque, 'taxtype' => 1, 'date' => self::DATE, 'party' => $supplier, 'currency' => 1, 'exchangerate' => 1, 'expense_account' => $bank, 'bank_account' => $rent, 'subtotal' => 300, 'vat' => 15, 'total' => 315]);

        foreach ([[1, 30], [2, 4]] as [$type, $amount]) {
            $this->row('tbl_transaction_currency', ['type' => $type, 'party' => 0, 'amount' => $amount, 'currency' => 1, 'method' => 1, 'bank_account' => $bank, 'date' => self::DATE, 'branch' => self::BRANCH]);
        }
    }

    private function document(string $kind, int $party, int $type, int $tax, float $rate, int $item, array $lines): int
    {
        [$header, $details, $parent, $typeColumn, $taxColumn] = VatRegisterService::DOCUMENTS[$kind];
        $subtotal = array_sum(array_column($lines, 0));
        $making = array_sum(array_column($lines, 1));
        $vat = array_sum(array_column($lines, 2));

        $id = $this->row($header, [
            $typeColumn => $type, $taxColumn => $tax, 'date' => self::DATE, 'party' => $party, 'currency' => 1, 'exchangerate' => $rate,
            'subtotal' => $subtotal, 'vat' => $vat, 'total' => $subtotal + $vat,
            'subtotalmaking' => $making, 'totalmaking' => $making + ($type === 1 ? $vat : 0), 'branch' => self::BRANCH,
        ]);
        foreach ($lines as [$lineSubtotal, $lineMaking, $lineVat]) {
            $this->row($details, [
                $parent => $id, 'item_id' => $item, 'quantity' => 1, 'gweight' => 1, 'pweight' => 0.92,
                'subtotal' => $lineSubtotal, 'totalmaking' => $lineMaking, 'vat' => $lineVat, 'total' => $lineSubtotal + $lineVat, 'branch' => self::BRANCH,
            ]);
        }

        return $id;
    }
}
