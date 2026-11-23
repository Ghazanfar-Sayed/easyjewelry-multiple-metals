<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SiteConfig;
use App\Support\ClassicDocumentInput;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * FTA plan F19: the classic bill and return pages check the post and work the VAT and totals out on the
 * server (App\Support\ClassicDocumentInput) — a VAT the browser left out or changed is not stored.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FtaClassicDocumentInputTest.php
 */
class FtaClassicDocumentInputTest extends TestCase
{
    private int $party;

    private int $item;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->actingAs(User::where('role', 1)->firstOrFail());
        DB::table('tbl_config')->where('id', 1)->update(['vat_rate' => 5, 'amount_accuracy' => 2]);
        app(SiteConfig::class)->refresh();

        $this->party = (int) DB::table('tbl_party')->min('id');
        $this->item = (int) DB::table('tbl_item')->insertGetId([
            'karat' => '22', 'item_code' => 'CDI'.uniqid(), 'description' => 'CDI ring', 'standard_purity' => 0.916,
            'actual_purity' => 0.916, 'barcodeable' => 1, 'taxable' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    private function bill(int $id, array $extra = []): array
    {
        return $extra + [
            'saveenterbill' => 1, 'billnumber' => $id, 'enterbillbranch' => 1,
            'billtype' => 2, 'billhedgetype' => 2, 'billtax' => 1, 'billrefnumber' => 'CDI-'.$id,
            'metalozrate' => 2400, 'metalgrate' => 0, 'metalexchangerate' => 3.6725,
            'date' => date('d/m/Y'), 'party' => $this->party, 'currency' => 1, 'exchangerateenterbill' => 1,
            'billpurchaser' => 0, 'roundingamount' => 0,
            'totalquantityshow' => 1, 'totalgweightshow' => 9.8, 'totalpweightshow' => 8.977,
            'subtotalamountshow' => 3000, 'vatamountshow' => 0, 'totalamountshow' => 3000,
            'item_id' => [$this->item], 'productdesc' => ['Ring'], 'productpurity' => [0.916], 'productqty' => [1],
            'productgweight' => [9.8], 'productpweight' => [8.977], 'productunitmaking' => [12.24], 'producttotalmaking' => [120],
            'productsubtotal' => [3000], 'productvat' => [0], 'producttotal' => [3000], 'productbarcodeable' => [1],
            'dproductid' => [$this->item], 'countrowtypes' => [0], 'dgweight' => [9.8], 'dgweighttag' => [9.8],
            'dremarks' => [''], 'dlocation' => [0],
        ];
    }

    public function test_a_classic_bill_stores_the_vat_the_server_works_out(): void
    {
        // a taxable bill posted with no VAT: 5 % of 3,000 is stored
        $id = (int) DB::table('tbl_bill')->max('id') + 1;
        $this->post('/enterbill?branch=1', $this->bill($id))->assertRedirect();
        $bill = DB::table('tbl_bill')->where('id', $id)->first();
        $this->assertNotNull($bill);
        $this->assertSame([3000.0, 150.0, 3150.0], [(float) $bill->subtotal, (float) $bill->vat, (float) $bill->total]);
        $line = DB::table('tbl_bill_details')->where('bill_id', $id)->first();
        $this->assertSame([150.0, 3150.0, 120.0], [(float) $line->vat, (float) $line->total, (float) $line->totalmaking], 'the making stays as entered');

        // refused: no party, a weight that is not a number
        $next = $id + 1;
        $this->post('/enterbill?branch=1', $this->bill($next, ['party' => 0]))
            ->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'Choose the party of the bill'));
        $this->post('/enterbill?branch=1', $this->bill($next, ['productgweight' => ['9,8kg']]))
            ->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'is not a number'));
        $this->assertFalse(DB::table('tbl_bill')->where('id', $next)->exists());
    }

    public function test_the_vat_rules_of_the_returns(): void
    {
        $post = fn (array $extra) => Request::create('/x', 'POST', $extra + [
            'item_id' => [$this->item], 'productsubtotal' => [1000], 'producttotalmaking' => [200], 'productvat' => [0], 'producttotal' => [1000],
            'roundingamount' => 0, 'exchangerateeditpurchasereturn' => 1, 'purchasereturntax' => 1, 'salesreturntax' => 1,
        ]);

        // a sales return: 5 % of the subtotal
        $request = $post([]);
        ClassicDocumentInput::normalize($request, 'salesreturn', 'exchangerateentersalesreturn');
        $this->assertSame(['50', '1050', '50', '1050'], [$request->input('productvat')[0], $request->input('producttotal')[0], $request->input('vatamountshow'), $request->input('totalamountshow')]);

        // the purchase-return edit page taxes the making only (200 × 5 % = 10)
        $request = $post([]);
        ClassicDocumentInput::normalize($request, 'purchasereturn', 'exchangerateeditpurchasereturn', vatOnMaking: true);
        $this->assertSame(['10', '1010'], [$request->input('productvat')[0], $request->input('producttotal')[0]]);

        // tax-free: no VAT; the rounding comes off the total; the page's own rounding of the same VAT is kept
        $request = $post(['salesreturntax' => 2, 'roundingamount' => 0.5]);
        ClassicDocumentInput::normalize($request, 'salesreturn', 'exchangerateentersalesreturn');
        $this->assertSame(['0', '999.5'], [$request->input('vatamountshow'), $request->input('totalamountshow')]);

        $request = $post(['productsubtotal' => [33.3], 'productvat' => [1.67], 'producttotal' => [34.97]]);
        ClassicDocumentInput::normalize($request, 'salesreturn', 'exchangerateentersalesreturn');
        $this->assertSame(['1.67', '34.97'], [$request->input('productvat')[0], $request->input('producttotal')[0]], '33.30 × 5 % = 1.665: the page rounded up, kept');
    }

    public function test_a_classic_sales_return_is_checked(): void
    {
        $this->post('/entersalesreturn?branch=1', [
            'saveentersalesreturn' => 1, 'party' => $this->party, 'date' => '31/02/2026', 'salesreturntax' => 2, 'salesreturntype' => 2,
            'item_id' => [$this->item], 'productqty' => [1], 'productsubtotal' => [100], 'exchangerateentersalesreturn' => 1,
        ])->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'Enter the date of the sales return'));

        $this->post('/entersalesreturn?branch=1', [
            'saveentersalesreturn' => 1, 'party' => $this->party, 'date' => date('d/m/Y'), 'salesreturntax' => 2, 'salesreturntype' => 2,
            'item_id' => [], 'exchangerateentersalesreturn' => 1,
        ])->assertSessionHas('swal', fn ($swal) => str_contains($swal['text'], 'Add at least one line to the sales return'));
    }
}
