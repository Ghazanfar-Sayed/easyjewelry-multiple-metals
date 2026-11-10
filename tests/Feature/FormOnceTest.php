<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Support\FormOnce;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * One save per opened Classic bill form (App\Support\FormOnce). A double click on Save posted the
 * same Enter Bill form twice and both were saved, the second under the next bill number.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FormOnceTest.php
 */
class FormOnceTest extends TestCase
{
    use InsertsLegacyRows;

    /** Far above the bills of the dev database, so the numbers in a test are its own. */
    private const BASE = 510000;

    private int $party;

    private int $item;

    private User $user;

    private string $sqlMode = '';

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        config(['cache.default' => 'array']);
        FormOnce::$waitMs = 20000;

        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->user = User::where('role', Role::ADMIN)->firstOrFail();
        $this->actingAs($this->user);

        $this->party = $this->row('tbl_party', ['party_name' => 'FO Party', 'branch' => 1, 'currency' => 1, 'contact_number' => '0501234986', 'type' => 1]);
        $this->item = $this->row('tbl_item', ['karat' => '18', 'item_code' => 'FO-ITEM', 'description' => 'FO item', 'standard_purity' => 0.75, 'actual_purity' => 0.75, 'barcodeable' => 1]);

        DB::table('tbl_bill_number')->where('id', 1)->update(['branch_1' => self::BASE]);
        $this->sqlMode = (string) DB::selectOne('select @@session.sql_mode as mode')->mode;
    }

    protected function tearDown(): void
    {
        DB::statement('set session sql_mode = ?', [$this->sqlMode]);
        DB::rollBack();
        FormOnce::$waitMs = 20000;

        parent::tearDown();
    }

    public static function classicPages(): array
    {
        return [
            'Enter Bill' => ['/enterbill'],
            'Enter Bill 1' => ['/enterbill1'],
            'Enter Bill Wholesale' => ['/enterbillwholesale'],
        ];
    }

    /** What the Classic bill pages post for one barcodeable line with one piece. */
    private function form(?string $token, string $ref = 'FO-NEW'): array
    {
        return array_filter([FormOnce::FIELD => $token]) + [
            'saveenterbill' => 1, 'billnumber' => self::BASE, 'enterbillbranch' => 1,
            'billtype' => 1, 'billhedgetype' => 2, 'billtax' => 2, 'billrefnumber' => $ref,
            'metalozrate' => 0, 'metalgrate' => 0, 'metalexchangerate' => 3.674,
            'date' => date('d/m/Y'), 'party' => $this->party, 'currency' => 1, 'exchangerateenterbill' => 1,
            'billpurchaser' => 1, 'roundingamount' => 0,
            'totalquantityshow' => 1, 'totalgweightshow' => 10, 'totalpweightshow' => 7.5,
            'subtotalamountshow' => 50, 'vatamountshow' => 0, 'totalamountshow' => 50,
            'item_id' => [$this->item], 'productdesc' => ['FO'], 'productpurity' => [0.75], 'productqty' => [1],
            'productgweight' => [10], 'productpweight' => [7.5], 'productunitmaking' => [5], 'producttotalmaking' => [50],
            'productsubtotal' => [50], 'productvat' => [0], 'producttotal' => [50], 'productbarcodeable' => [1],
            'dproductid' => [$this->item], 'countrowtypes' => [0], 'dgweight' => [10], 'dgweighttag' => [10], 'dremarks' => [''], 'dlocation' => [0],
        ];
    }

    private function bills(string $ref = 'FO-NEW'): array
    {
        return DB::table('tbl_bill')->where('billrefnumber', $ref)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    #[DataProvider('classicPages')]
    public function test_the_page_has_the_submit_guard(string $page): void
    {
        // the layout script (partials/single-save) adds the token on the first submit
        $this->get($page.'?branch=1')->assertOk()
            ->assertSee("data('ejSaving')", false)
            ->assertSee('"'.ltrim($page, '/').'"', false);
    }

    #[DataProvider('classicPages')]
    public function test_a_second_post_of_the_same_form_saves_nothing(string $page): void
    {
        $token = (string) Str::uuid();

        $this->from($page.'?branch=1')->post($page.'?branch=1', $this->form($token))
            ->assertRedirect('/barcodeitemsshow?type=1&id='.self::BASE);

        $this->from($page.'?branch=1')->post($page.'?branch=1', $this->form($token))
            ->assertRedirect('/barcodeitemsshow?type=1&id='.self::BASE)
            ->assertSessionHas('swal', fn (array $swal) => $swal['title'] === 'Already saved'
                && $swal['icon'] === 'info' && str_contains($swal['text'], 'Bill #'.self::BASE));

        $this->assertSame([self::BASE], $this->bills(), 'the second click saved the bill again');
        $this->assertSame(1, DB::table('tbl_item_barcode')->where('in_type', 1)->where('in_ref_id', self::BASE)->count());
        $this->assertSame(self::BASE + 1, (int) DB::table('tbl_bill_number')->where('id', 1)->value('branch_1'));
    }

    #[DataProvider('classicPages')]
    public function test_a_newly_opened_form_saves_another_bill(string $page): void
    {
        $this->post($page.'?branch=1', $this->form((string) Str::uuid()));
        // another purchase from the supplier carries its own invoice number (FTA plan F10 refuses a repeated one)
        $this->post($page.'?branch=1', $this->form((string) Str::uuid(), 'FO-NEW-2'));

        $this->assertSame([self::BASE, self::BASE + 1], array_merge($this->bills(), $this->bills('FO-NEW-2')));
    }

    #[DataProvider('classicPages')]
    public function test_a_page_opened_before_the_guard_still_saves(string $page): void
    {
        $this->post($page.'?branch=1', $this->form(null))->assertRedirect('/barcodeitemsshow?type=1&id='.self::BASE);

        $this->assertSame([self::BASE], $this->bills());
    }

    #[DataProvider('classicPages')]
    public function test_a_failed_save_gives_the_token_back(string $page): void
    {
        $token = (string) Str::uuid();

        // the database refuses the first post (strict mode, a reference too long for its column)
        DB::statement("set session sql_mode = 'STRICT_ALL_TABLES'");
        $this->from($page.'?branch=1')->post($page.'?branch=1', $this->form($token, str_repeat('x', 5000)))
            ->assertSessionHas('swal', fn (array $swal) => $swal['title'] === 'Bill not saved');
        DB::statement('set session sql_mode = ?', [$this->sqlMode]);

        $this->post($page.'?branch=1', $this->form($token))->assertRedirect('/barcodeitemsshow?type=1&id='.self::BASE);

        $this->assertSame([self::BASE], $this->bills());
    }

    #[DataProvider('classicPages')]
    public function test_a_repeat_while_the_first_is_still_saving_saves_nothing(string $page): void
    {
        $token = (string) Str::uuid();
        $form = ltrim($page, '/');
        Cache::add(FormOnce::cacheKey($form, (int) $this->user->userid, $token), ['state' => 'pending'], 60);
        FormOnce::$waitMs = 0;

        $this->post($page.'?branch=1', $this->form($token))
            ->assertRedirect('/viewbills')
            ->assertSessionHas('swal', fn (array $swal) => $swal['title'] === 'Still saving');

        $this->assertSame([], $this->bills());
    }
}
