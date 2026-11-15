<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\GeneralLedger;
use App\Models\User;
use App\Services\TrialBalanceService;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * FTA plan F14: the General Ledger — the Trial Balance's postings line by line
 * (TrialBalanceService::ledger()), in both UIs. On a branch and dates of their own:
 *   15/06  invoice to a customer, Fix, 1000 + 50 VAT
 *   16/06  bill from a supplier, Fix, 400 + 20 VAT
 *   17/06  VAT paid to the FTA, 30
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FtaGeneralLedgerTest.php
 */
class FtaGeneralLedgerTest extends TestCase
{
    use InsertsLegacyRows;

    private const BRANCH = 9;

    private User $admin;

    private int $invoice;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->admin = User::where('role', 1)->firstOrFail();
        $customer = $this->row('tbl_party', ['party_name' => 'GL Customer', 'type' => 1, 'contact_number' => '0508', 'currency' => 1, 'branch' => self::BRANCH]);
        $supplier = $this->row('tbl_party', ['party_name' => 'GL Supplier', 'type' => 2, 'contact_number' => '0608', 'currency' => 1, 'branch' => self::BRANCH]);
        $bank = $this->row('tbl_account', ['name' => 'GL Bank', 'type' => 1, 'currency' => 1, 'branch' => self::BRANCH]);

        $this->invoice = $this->row('tbl_invoice', ['invoicetype' => 2, 'invoicetax' => 1, 'date' => '2031-06-15', 'party' => $customer, 'currency' => 1, 'exchangerate' => 1, 'subtotal' => 1000, 'vat' => 50, 'total' => 1050, 'subtotalmaking' => 100, 'totalmaking' => 100, 'roundoff' => 0, 'branch' => self::BRANCH]);
        $this->row('tbl_bill', ['billtype' => 2, 'billtax' => 1, 'date' => '2031-06-16', 'party' => $supplier, 'currency' => 1, 'exchangerate' => 1, 'subtotal' => 400, 'vat' => 20, 'total' => 420, 'subtotalmaking' => 0, 'totalmaking' => 0, 'roundoff' => 0, 'branch' => self::BRANCH]);
        $this->row('tbl_transaction_currency', ['type' => 1, 'party' => 0, 'amount' => 30, 'currency' => 1, 'method' => 1, 'bank_account' => $bank, 'date' => '2031-06-17', 'branch' => self::BRANCH]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    public function test_the_ledger_is_the_trial_balance_line_by_line(): void
    {
        $service = app(TrialBalanceService::class);
        $ledger = $service->ledger('2031-06-15', '2031-06-17', self::BRANCH);
        $account = fn (string $id) => collect($ledger['accounts'])->firstWhere('id', $id);

        $this->assertTrue($ledger['balanced']);
        $this->assertSame(1500.0, round($ledger['debit'], 2), '1050 + 420 + 30');
        $this->assertSame(round($ledger['debit'], 2), round($ledger['credit'], 2));

        // the invoice: the customer's control account debited, sales and VAT credited, each line named
        $vat = $account('SYS-51');
        $this->assertSame('VAT Payable', $vat['name']);
        $this->assertSame([[50.0, 0.0], [0.0, 20.0], [0.0, 30.0]], array_map(fn ($l) => [round($l['credit'], 2), round($l['debit'], 2)], $vat['lines']));
        $this->assertSame(0.0, round($vat['closing'], 2), 'VAT 50 due − 20 recoverable − 30 paid');
        $this->assertSame(['INVOICE-'.$this->invoice, 'AR', 'GL Customer', '2031-06-15'],
            [$vat['lines'][0]['transaction_id'], $vat['lines'][0]['source_type'], $vat['lines'][0]['name'], $vat['lines'][0]['date']]);
        $this->assertSame(['AP', 'GL Supplier'], [$vat['lines'][1]['source_type'], $vat['lines'][1]['name']]);
        $this->assertSame('Cash Book', $vat['lines'][2]['source_type']);

        $customers = $account('PTY-1');
        $this->assertSame([1050.0, 1050.0], [round($customers['debit'], 2), round($customers['closing'], 2)]);
        $this->assertSame([900.0, 100.0], [round($account('SYS-80')['credit'], 2), round($account('SYS-81')['credit'], 2)], 'Sales — Gold 1000 − 100 making, Sales — Making 100');

        // every closing balance is the Trial Balance's figure for the same dates
        $trial = $service->build('2031-06-15', '2031-06-17', self::BRANCH);
        $tb = collect($trial['rows'])->firstWhere('label', 'VAT Payable');
        $this->assertNull($tb, 'VAT is zero, so the Trial Balance leaves it out');
        $this->assertSame(round($trial['debit'], 2), round(collect($ledger['accounts'])->sum(fn ($a) => max($a['closing'], 0)), 2));

        // from a later date the invoice is in the opening balance
        $later = $service->ledger('2031-06-16', '2031-06-17', self::BRANCH);
        $this->assertSame([1050.0, []], [round(collect($later['accounts'])->firstWhere('id', 'PTY-1')['opening'], 2), collect($later['accounts'])->firstWhere('id', 'PTY-1')['lines']]);
        $this->assertSame(900.0, round(-collect($later['accounts'])->firstWhere('id', 'SYS-73')['opening'], 2) - 100, 'income before the From date is Retained Earnings');
    }

    public function test_both_pages_show_it(): void
    {
        $this->actingAs($this->admin)->get('/generalledger?fromdate=2031-06-15&todate=2031-06-17&branch='.self::BRANCH)->assertOk()
            ->assertSee('General Ledger')->assertSee('SYS-51 · VAT Payable')->assertSee('INVOICE-'.$this->invoice)->assertSee('GL Customer');
        $this->actingAs($this->admin)->get('/generalledger?fromdate=2031-06-15&todate=2031-06-17&branch='.self::BRANCH.'&account=SYS-51')->assertOk()
            ->assertDontSee('Sales — Gold</th>', false);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($this->admin)->test(GeneralLedger::class)
            ->set('fromdate', '2031-06-15')->set('todate', '2031-06-17')->set('branch', self::BRANCH)
            ->assertSee('SYS-51 · VAT Payable')->assertSee('INVOICE-'.$this->invoice);
    }
}
