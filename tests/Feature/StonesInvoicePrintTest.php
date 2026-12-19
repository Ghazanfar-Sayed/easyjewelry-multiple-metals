<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SiteConfig;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Stones on sales invoices (App\Support\Stones): every invoice print of both UIs and the Classic view
 * pages show a Stone Wt and a Stone Value column per line and the stone totals, but only on an
 * invoice that has stones; an invoice without stones prints as before.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/StonesInvoicePrintTest.php
 */
class StonesInvoicePrintTest extends TestCase
{
    use InsertsLegacyRows;

    /** Every print and view page of an invoice. */
    private const PAGES = [
        '/admin/print/invoice/%d', '/admin/print/invoice/%d?layout=1', '/admin/print/invoice/%d?layout=2', '/admin/print/invoice/%d?layout=wholesale',
        '/invoice?id=%d', '/invoice1?id=%d', '/invoice2?id=%d', '/invoice?id=%d&layout=wholesale',
        '/viewinvoice?id=%d', '/viewinvoice1?id=%d',
    ];

    private User $admin;

    private int $branch;

    private int $item;

    private int $party;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->admin = User::where('role', 1)->firstOrFail();
        $this->branch = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        // the built-in sheets, not a designed template; weights and amounts with 3 and 2 decimals
        DB::table('tbl_config')->where('id', 1)->update([
            'invoice_retail_template' => null, 'invoice_wholesale_template' => null, 'weight_accuracy' => 3, 'amount_accuracy' => 2,
        ]);
        app(SiteConfig::class)->refresh();

        $this->item = $this->row('tbl_item', ['item_code' => 'ST-18', 'description' => 'Diamond Ring 18K', 'karat' => '18', 'barcodeable' => 2, 'taxable' => 1]);
        $this->party = $this->row('tbl_party', ['party_name' => 'Stone Buyer', 'contact_number' => '05'.random_int(10000000, 99999999), 'currency' => 1, 'branch' => $this->branch]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    public function test_an_invoice_with_stones_prints_the_stone_columns_and_totals(): void
    {
        $id = $this->invoice(stoneWeight: 5, stoneRate: 50, stoneValue: 250);

        foreach (self::PAGES as $url) {
            $this->actingAs($this->admin)->get(sprintf($url, $id))->assertOk()
                ->assertSee('Stone Wt')->assertSee('Stone Value')
                ->assertSee('5.000')->assertSee('250.00');
        }

        // the wholesale sheets leave the stones out of the metal amount: 2,000 − 500 making − 250 stones
        foreach (['/admin/print/invoice/%d?layout=wholesale', '/invoice?id=%d&layout=wholesale'] as $url) {
            $this->actingAs($this->admin)->get(sprintf($url, $id))->assertOk()->assertSee('1,250.00')->assertSee('Total Stone Value');
        }
    }

    public function test_an_invoice_without_stones_prints_no_stone_columns(): void
    {
        $id = $this->invoice(stoneWeight: 0, stoneRate: 0, stoneValue: 0);

        foreach (self::PAGES as $url) {
            $this->actingAs($this->admin)->get(sprintf($url, $id))->assertOk()
                ->assertDontSee('Stone Wt')->assertDontSee('Stone Value');
        }
    }

    /** A Fix invoice of one 20 g line: 500 making, the given stones, the rest metal; 5% VAT on subtotal − stones. */
    private function invoice(float $stoneWeight, float $stoneRate, float $stoneValue): int
    {
        $subtotal = 2000.0;
        $vat = round(($subtotal - $stoneValue) * 0.05, 2);
        $id = $this->row('tbl_invoice', [
            'invoicetype' => 2, 'invoicetax' => 1, 'date' => '2031-06-15', 'party' => $this->party, 'currency' => 1, 'exchangerate' => 1,
            'subtotal' => $subtotal, 'vat' => $vat, 'total' => $subtotal + $vat, 'subtotalmaking' => 500, 'totalmaking' => 0,
            'totalgweight' => 20, 'totalpweight' => 11.25, 'totalstoneweight' => $stoneWeight, 'totalstonevalue' => $stoneValue,
            'branch' => $this->branch, 'creator' => $this->admin->userid,
        ]);
        $this->row('tbl_invoice_details', [
            'invoice_id' => $id, 'item_id' => $this->item, 'description' => 'Diamond Ring 18K', 'quantity' => 1, 'gweight' => 20, 'purity' => 0.75,
            'pweight' => 11.25, 'unitmaking' => 25, 'subtotal' => $subtotal, 'totalmaking' => 500, 'vat' => $vat, 'total' => $subtotal + $vat,
            'stone_weight' => $stoneWeight, 'stone_rate' => $stoneRate, 'stone_value' => $stoneValue, 'branch' => $this->branch,
        ]);

        return $id;
    }
}
