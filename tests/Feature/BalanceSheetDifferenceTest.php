<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\BalanceSheet;
use App\Models\Role;
use App\Models\User;
use App\Services\BalanceSheetDifference;
use App\Support\BalanceCache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * "How the Difference is made up" on the Balance Sheet: the amount received on sales, tax included,
 * down to the sheet's Difference. The dev database has documents of its own, so each case compares
 * the sheet before and after its own documents.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/BalanceSheetDifferenceTest.php
 */
class BalanceSheetDifferenceTest extends TestCase
{
    use InsertsLegacyRows;

    private const RECEIVED = 'Received on sales, including tax';

    private const CREDIT = 'Sold on credit, not yet received';

    private const MAKING = 'Making cost of pieces sold';

    private const EXPENSES = 'Expenses';

    private const OTHER = 'Other: gold bought, returns, fixings, rounding';

    private int $branch;

    private int $party;

    private int $bank;

    private int $item;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();

        $this->actingAs(User::where('role', Role::ADMIN)->firstOrFail());

        $this->branch = $this->row('tbl_branch', ['name' => 'BD Branch']);
        $this->party = $this->row('tbl_party', ['party_name' => 'BD Party', 'branch' => $this->branch, 'currency' => 1, 'contact_number' => '0507771234', 'type' => 1]);
        $this->bank = $this->row('tbl_account', ['name' => 'BD Bank', 'branch' => $this->branch, 'currency' => 1, 'type' => 1, 'parentcategory' => 1]);
        $this->item = $this->row('tbl_item', ['karat' => '24', 'item_code' => 'BD-ITEM', 'description' => 'BD item', 'standard_purity' => 1, 'actual_purity' => 1, 'barcodeable' => 1]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();

        parent::tearDown();
    }

    /** The classic sheet: its Difference, and its lines by label. */
    private function classic(): array
    {
        BalanceCache::flush();
        $data = $this->get('/balancesheet1?metal=gold')->assertOk()->original->getData();

        return [
            'difference' => $data['ttotalcurrencybalance'] + $data['tttcurrencybalance'],
            'metal' => $data['ttotalmetalbalance'] + $data['tttmetalbalance'],
            'lines' => array_column($data['differencelines'], 'amount', 'label'),
        ];
    }

    /** What a line moved between two sheets; a line that is not there is 0. */
    private function moved(array $before, array $after, string $label): float
    {
        return ($after['lines'][$label] ?? 0.0) - ($before['lines'][$label] ?? 0.0);
    }

    /** A piece in stock: on the sheet's Metal Stock and Metal Stock Making until it is sold. */
    private function piece(float $makingCost, float $grams): int
    {
        return $this->row('tbl_item_barcode', [
            'item_id' => $this->item, 'barcode' => 'BD-'.uniqid(), 'in_type' => 4, 'in_ref_id' => 1, 'gweight' => $grams, 'pweight' => $grams,
            'purity' => 1, 'unitmaking' => $makingCost / $grams, 'branch' => $this->branch, 'available' => 0,
        ]);
    }

    /** A Fix invoice selling a piece, which leaves stock. */
    private function sale(int $piece, float $total, float $vat): int
    {
        $grams = (float) DB::table('tbl_item_barcode')->where('id', $piece)->value('gweight');

        $invoice = $this->row('tbl_invoice', [
            'party' => $this->party, 'branch' => $this->branch, 'invoicetype' => 2, 'invoicetax' => 1, 'currency' => 1, 'exchangerate' => 1,
            'date' => date('Y-m-d'), 'subtotal' => $total - $vat, 'total' => $total, 'vat' => $vat, 'roundoff' => 0,
            'totalgweight' => $grams, 'totalpweight' => $grams,
        ]);

        DB::table('tbl_item_barcode')->where('id', $piece)->update(['available' => 1, 'out_type' => 2, 'out_ref_id' => $invoice]);

        $this->row('tbl_invoice_details', [
            'invoice_id' => $invoice, 'item_id' => $this->item, 'item_details_id' => $piece, 'description' => 'BD', 'quantity' => 1,
            'gweight' => $grams, 'pweight' => $grams, 'subtotal' => $total - $vat, 'vat' => $vat, 'total' => $total, 'branch' => $this->branch,
        ]);

        return $invoice;
    }

    private function receive(int $invoice, float $amount): void
    {
        $this->row('tbl_transaction_currency', [
            'type' => 2, 'method' => 1, 'date' => date('Y-m-d'), 'party' => $this->party, 'currency' => 1, 'bank_account' => $this->bank,
            'amount' => $amount, 'invoiceidpaid' => $invoice, 'branch' => $this->branch,
        ]);
    }

    public function test_the_lines_always_add_up_to_the_difference(): void
    {
        $sheet = $this->classic();

        $this->assertEqualsWithDelta($sheet['difference'], array_sum($sheet['lines']), 0.001);
        $this->assertArrayHasKey(self::RECEIVED, $sheet['lines']);
    }

    public function test_a_paid_sale_with_vat_shows_all_of_it_and_where_it_goes(): void
    {
        $piece = $this->piece(24.50, 4.508);
        $before = $this->classic();

        // invoice #10869 on awjb12: 2,585.00 received, 123.10 of it VAT, a piece that cost 24.50
        $this->receive($this->sale($piece, 2585, 123.10), 2585);

        $after = $this->classic();

        $this->assertEqualsWithDelta(2585, $this->moved($before, $after, self::RECEIVED), 0.001);
        $this->assertEqualsWithDelta(-24.5, $this->moved($before, $after, self::MAKING), 0.001);
        $this->assertEqualsWithDelta(0, $this->moved($before, $after, self::CREDIT), 0.001);
        $this->assertEqualsWithDelta(0, $this->moved($before, $after, self::OTHER), 0.001);

        // the VAT line is the sheet's VAT Liability, so it moved by the VAT of this invoice
        $vatBefore = ($before['lines']['VAT owed'] ?? 0) + ($before['lines']['VAT to reclaim'] ?? 0);
        $vatAfter = ($after['lines']['VAT owed'] ?? 0) + ($after['lines']['VAT to reclaim'] ?? 0);
        $this->assertEqualsWithDelta(-123.10, $vatAfter - $vatBefore, 0.001);

        // and the Difference itself is what it always was: the money less VAT and making, and the grams went down
        $this->assertEqualsWithDelta(2437.40, $after['difference'] - $before['difference'], 0.001);
        $this->assertEqualsWithDelta(-4.508, $after['metal'] - $before['metal'], 0.001);
    }

    public function test_a_sale_with_no_vat_shows_the_screenshot_case(): void
    {
        $piece = $this->piece(122, 10);
        $before = $this->classic();

        // invoice #10868 on awjb12: 4,870.00 received, no VAT, pieces that cost 122.00
        $this->receive($this->sale($piece, 4870, 0), 4870);

        $after = $this->classic();

        $this->assertEqualsWithDelta(4870, $this->moved($before, $after, self::RECEIVED), 0.001);
        $this->assertEqualsWithDelta(-122, $this->moved($before, $after, self::MAKING), 0.001);
        $this->assertEqualsWithDelta(4748, $after['difference'] - $before['difference'], 0.001);
    }

    public function test_a_sale_not_yet_paid_is_not_called_received(): void
    {
        $piece = $this->piece(0, 2);
        $before = $this->classic();

        $this->receive($this->sale($piece, 1000, 0), 400);

        $after = $this->classic();

        $this->assertEqualsWithDelta(400, $this->moved($before, $after, self::RECEIVED), 0.001);
        $this->assertEqualsWithDelta(600, $this->moved($before, $after, self::CREDIT), 0.001);
        $this->assertEqualsWithDelta(1000, $after['difference'] - $before['difference'], 0.001);
    }

    public function test_a_payment_not_tied_to_an_invoice_moves_nothing(): void
    {
        $before = $this->classic();

        $this->row('tbl_transaction_currency', ['type' => 2, 'method' => 1, 'date' => date('Y-m-d'), 'party' => $this->party, 'currency' => 1, 'bank_account' => $this->bank, 'amount' => 900, 'branch' => $this->branch]);

        $after = $this->classic();

        $this->assertEqualsWithDelta(0, $this->moved($before, $after, self::RECEIVED), 0.001);
        $this->assertEqualsWithDelta(0, $after['difference'] - $before['difference'], 0.001);
    }

    public function test_an_expense_is_its_own_line_and_its_vat_comes_back_on_the_vat_line(): void
    {
        $before = $this->classic();

        $expenseAccount = $this->row('tbl_account', ['name' => 'BD Rent', 'branch' => $this->branch, 'currency' => 1, 'type' => 2, 'parentcategory' => 2]);
        $cheque = $this->row('tbl_expense_main', ['branch' => $this->branch, 'currency' => 1, 'exchangerate' => 1, 'subtotal' => 700, 'total' => 735, 'date' => date('Y-m-d')]);
        $this->row('tbl_expense', ['expense_id' => $cheque, 'bank_account' => $expenseAccount, 'expense_account' => $this->bank, 'subtotal' => 700, 'total' => 735, 'date' => date('Y-m-d')]);

        $after = $this->classic();

        $this->assertEqualsWithDelta(-735, $this->moved($before, $after, self::EXPENSES), 0.001);
        $this->assertEqualsWithDelta(0, $this->moved($before, $after, self::OTHER), 0.001);
        $this->assertEqualsWithDelta(-700, $after['difference'] - $before['difference'], 0.001);
    }

    public function test_the_classic_page_prints_the_section(): void
    {
        $this->receive($this->sale($this->piece(122, 10), 4870, 0), 4870);

        $this->get('/balancesheet1')->assertOk()
            ->assertSee(BalanceSheetDifference::TITLE)
            ->assertSee(self::RECEIVED)
            ->assertSee(self::MAKING);
    }

    public function test_the_filament_page_shows_the_same_lines_and_still_ends_on_the_difference(): void
    {
        $this->receive($this->sale($this->piece(24.50, 4.508), 2585, 123.10), 2585);

        $classic = $this->classic();
        BalanceCache::flush();
        // the Gold tab: the grams of the metal column (the default "All metals" tab shows their value)
        $page = new BalanceSheet;
        $page->metal = 'gold';
        $rows = $page->build(null, null);

        $labels = array_map(fn (array $row): string => strip_tags((string) $row['type']), $rows);
        $this->assertContains(BalanceSheetDifference::TITLE, $labels);

        foreach ($classic['lines'] as $label => $amount) {
            $at = array_search($label, $labels, true);
            $this->assertNotFalse($at, $label);
            $this->assertStringContainsString(number_format($amount, (int) cfg('amount_accuracy')), $rows[$at]['currency'], $label);
        }

        // what else reads the sheet takes its last row as the Difference
        $last = end($rows);
        $this->assertSame('Difference', strip_tags((string) $last['type']));
        $this->assertStringContainsString(number_format($classic['difference'], (int) cfg('amount_accuracy')), $last['currency']);
        $this->assertStringContainsString(number_format($classic['metal'], (int) cfg('weight_accuracy')), $last['metal']);
    }
}
