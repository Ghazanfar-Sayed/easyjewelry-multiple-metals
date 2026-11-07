<?php

namespace Tests\Feature;

use App\Filament\Resources\Bills\Schemas\BillForm;
use App\Filament\Resources\Bills\Support\BillWriter;
use App\Filament\Support\BillMath;
use App\Models\BillNumber;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Bill numbers: tbl_bill.id is unique across every branch while each branch has its own counter, and
 * the counters all start at 1. A branch whose counter pointed at a number another branch had used
 * could not save a bill: Classic reloaded an empty form without a word, Filament failed.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/BillNumberTest.php
 */
class BillNumberTest extends TestCase
{
    use InsertsLegacyRows;

    /** Far above the bills of the dev database, so the numbers in a test are its own. */
    private const BASE = 500000;

    private int $party;

    private int $item;

    private string $sqlMode = '';

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->actingAs(User::where('role', Role::ADMIN)->firstOrFail());

        $this->party = $this->row('tbl_party', ['party_name' => 'BN Party', 'branch' => 1, 'currency' => 1, 'contact_number' => '0501234987', 'type' => 1]);
        $this->item = $this->row('tbl_item', ['karat' => '18', 'item_code' => 'BN-ITEM', 'description' => 'BN item', 'standard_purity' => 0.75, 'actual_purity' => 0.75, 'barcodeable' => 1]);

        $this->counters(self::BASE, 1, self::BASE + 500, 1);
        $this->sqlMode = (string) DB::selectOne('select @@session.sql_mode as mode')->mode;
    }

    protected function tearDown(): void
    {
        DB::statement('set session sql_mode = ?', [$this->sqlMode]);
        DB::rollBack();

        parent::tearDown();
    }

    private function counters(int $one, int $two, int $three, int $four): void
    {
        DB::table('tbl_bill_number')->where('id', 1)->update(['branch_1' => $one, 'branch_2' => $two, 'branch_3' => $three, 'branch_4' => $four]);
    }

    private function counter(int $branch): int
    {
        return (int) DB::table('tbl_bill_number')->where('id', 1)->value('branch_'.$branch);
    }

    private function bill(int $id, int $branch): void
    {
        $this->row('tbl_bill', ['id' => $id, 'branch' => $branch, 'party' => $this->party, 'billtype' => 2, 'currency' => 1, 'exchangerate' => 1, 'billrefnumber' => 'OTHER-BRANCH', 'date' => date('Y-m-d')]);
    }

    /** What the Classic bill pages post for one barcodeable line with one piece. */
    private function form(int $number, string $ref = 'BN-NEW'): array
    {
        return [
            'saveenterbill' => 1, 'billnumber' => $number, 'enterbillbranch' => 1,
            'billtype' => 1, 'billhedgetype' => 2, 'billtax' => 2, 'billrefnumber' => $ref,
            'metalozrate' => 0, 'metalgrate' => 0, 'metalexchangerate' => 3.674,
            'date' => date('d/m/Y'), 'party' => $this->party, 'currency' => 1, 'exchangerateenterbill' => 1,
            'billpurchaser' => 1, 'roundingamount' => 0,
            'totalquantityshow' => 1, 'totalgweightshow' => 10, 'totalpweightshow' => 7.5,
            'subtotalamountshow' => 50, 'vatamountshow' => 0, 'totalamountshow' => 50,
            'item_id' => [$this->item], 'productdesc' => ['BN'], 'productpurity' => [0.75], 'productqty' => [1],
            'productgweight' => [10], 'productpweight' => [7.5], 'productunitmaking' => [5], 'producttotalmaking' => [50],
            'productsubtotal' => [50], 'productvat' => [0], 'producttotal' => [50], 'productbarcodeable' => [1],
            'dproductid' => [$this->item], 'countrowtypes' => [0], 'dgweight' => [10], 'dgweighttag' => [10], 'dremarks' => [''], 'dlocation' => [0],
        ];
    }

    public static function classicPages(): array
    {
        return [
            'Enter Bill Wholesale' => ['/enterbillwholesale'],
            'Enter Bill' => ['/enterbill'],
            'Enter Bill 1' => ['/enterbill1'],
        ];
    }

    // ------------------------------------------------------------------ the number

    public function test_the_next_number_is_the_counter_while_it_is_free(): void
    {
        $this->assertSame(self::BASE, BillNumber::next(1));
        $this->assertSame(self::BASE, BillForm::nextBillNumber(1));
    }

    public function test_the_next_number_skips_the_numbers_other_branches_have_used(): void
    {
        $this->bill(self::BASE, 3);
        $this->bill(self::BASE + 1, 3);
        $this->bill(self::BASE + 3, 3);

        $this->assertSame(self::BASE + 2, BillNumber::next(1), 'after the run of used numbers, not after the highest');
    }

    public function test_there_is_no_number_without_a_branch(): void
    {
        $this->assertNull(BillNumber::next(0));
        $this->assertNull(BillNumber::next(null));
        $this->assertNull(BillForm::nextBillNumber(''));
    }

    public function test_a_branch_without_a_counter_takes_the_number_after_the_highest(): void
    {
        $this->bill(self::BASE + 900, 1);

        $this->assertSame(self::BASE + 901, BillNumber::next(5));
        $this->assertSame(self::BASE + 901, BillNumber::take(5));
    }

    public function test_taking_moves_the_counter_past_the_number(): void
    {
        $this->bill(self::BASE, 3);

        $this->assertSame(self::BASE + 1, BillNumber::take(1));
        $this->assertSame(self::BASE + 2, $this->counter(1));
    }

    public function test_taking_keeps_the_number_the_page_showed_while_it_is_free(): void
    {
        $this->assertSame(self::BASE + 40, BillNumber::take(1, self::BASE + 40));
        $this->assertSame(self::BASE + 41, $this->counter(1));

        // an older number still free does not pull the counter back
        $this->assertSame(self::BASE + 10, BillNumber::take(1, self::BASE + 10));
        $this->assertSame(self::BASE + 41, $this->counter(1));
    }

    public function test_every_branch_starting_at_one_can_save_its_first_bill(): void
    {
        // what the migration sets on a new install; the dev bills are moved out of the way for the test
        DB::table('tbl_bill')->where('id', '<', 100)->update(['id' => DB::raw('id + '.(self::BASE + 1000))]);
        $this->counters(1, 1, 1, 1);

        $first = BillNumber::take(1);
        $this->bill($first, 1);

        $second = BillNumber::take(2);
        $this->bill($second, 2);

        $this->assertSame([1, 2], [$first, $second]);
        $this->assertSame(3, $this->counter(2));
        $this->assertSame(2, $this->counter(1));
        $this->assertSame(3, BillNumber::next(1), 'its own counter is behind now: it skips the number Branch 2 took');
    }

    // ------------------------------------------------------------------ the Classic pages

    #[DataProvider('classicPages')]
    public function test_the_page_shows_the_number_the_bill_will_get(string $page): void
    {
        $this->bill(self::BASE, 3);

        $this->get($page.'?branch=1')->assertOk()->assertSee('name="billnumber" id="billnumber"  value="'.(self::BASE + 1).'"', false);
    }

    #[DataProvider('classicPages')]
    public function test_the_page_opens_without_a_branch(string $page): void
    {
        $this->get($page.'?branch=0')->assertOk()->assertSee('name="billnumber" id="billnumber"  value=""', false);
    }

    #[DataProvider('classicPages')]
    public function test_a_number_used_by_another_branch_no_longer_loses_the_bill(string $page): void
    {
        $this->bill(self::BASE, 3);

        $response = $this->from($page.'?branch=1')->post($page.'?branch=1', $this->form(self::BASE));

        $saved = DB::table('tbl_bill')->where('billrefnumber', 'BN-NEW')->first();
        $this->assertNotNull($saved, 'the bill was lost');
        $this->assertSame(self::BASE + 1, (int) $saved->id);
        $this->assertSame(1, (int) $saved->branch);
        $response->assertRedirect('/barcodeitemsshow?type=1&id='.$saved->id);

        // its lines and pieces went with the new number, and the other branch's bill is untouched
        $this->assertSame(1, DB::table('tbl_bill_details')->where('bill_id', $saved->id)->count());
        $this->assertSame(1, DB::table('tbl_item_barcode')->where('in_type', 1)->where('in_ref_id', $saved->id)->count());
        $this->assertSame(0, DB::table('tbl_bill_details')->where('bill_id', self::BASE)->count());
        $this->assertSame(3, (int) DB::table('tbl_bill')->where('id', self::BASE)->value('branch'));
        $this->assertSame('OTHER-BRANCH', DB::table('tbl_bill')->where('id', self::BASE)->value('billrefnumber'));
        $this->assertSame(self::BASE + 2, $this->counter(1));
    }

    #[DataProvider('classicPages')]
    public function test_the_number_shown_is_kept_when_it_is_free(string $page): void
    {
        $this->from($page.'?branch=1')->post($page.'?branch=1', $this->form(self::BASE))
            ->assertRedirect('/barcodeitemsshow?type=1&id='.self::BASE);

        $this->assertSame(self::BASE + 1, $this->counter(1));
        $this->assertSame(self::BASE + 500, $this->counter(3), 'the other branch keeps its counter');
    }

    #[DataProvider('classicPages')]
    public function test_a_save_that_fails_says_so(string $page): void
    {
        // anything else the database refuses: in strict mode, a reference too long for its column
        DB::statement("set session sql_mode = 'STRICT_ALL_TABLES'");
        $before = $this->counter(1);

        $this->from($page.'?branch=1')->post($page.'?branch=1', $this->form(self::BASE, str_repeat('x', 5000)))
            ->assertRedirect($page.'?branch=1')
            ->assertSessionHas('swal', fn (array $swal) => $swal['title'] === 'Bill not saved' && $swal['icon'] === 'error');

        $this->assertNull(DB::table('tbl_bill')->where('id', self::BASE)->first());
        $this->assertSame($before, $this->counter(1), 'the counter went back with the rest');
    }

    // ------------------------------------------------------------------ Filament

    public function test_the_filament_form_skips_a_used_number_too(): void
    {
        $this->bill(self::BASE, 3);

        $data = BillWriter::normalize([
            'branch' => 1, 'billtype' => 2, 'billhedgetype' => 2, 'billtax' => 2, 'billrefnumber' => 'BN-PANEL',
            'metalozrate' => 2400, 'metalgrate' => 0, 'metalexchangerate' => 3.6725, 'date' => date('d/m/Y'),
            'party' => $this->party, 'currency' => 1, 'exchangerate' => 1, 'purchaser' => 1, 'roundoff' => 0, 'payments' => [],
            'details' => [[
                'item_id' => $this->item, 'description' => 'BN', 'purity' => 0.75, 'quantity' => 1, 'gweight' => 10,
                'taxable' => 1, 'subtotal' => 50, 'totalmaking' => 50, 'barcodeable' => 1,
                'pieces' => [['dbarcode' => 'NEW', 'dgweight' => 10, 'dgweighttag' => 10, 'dremarks' => '', 'dlocation' => 0]],
            ]],
        ], BillMath::WHOLESALE, 'create');

        $result = BillWriter::create($data, 1);

        $this->assertSame(self::BASE + 1, $result['id']);
        $this->assertSame('BN-PANEL', DB::table('tbl_bill')->where('id', self::BASE + 1)->value('billrefnumber'));
        $this->assertSame(self::BASE + 2, $this->counter(1));
    }
}
