<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SiteConfig;
use App\Support\BalanceCache;
use App\Support\LegacyAccess;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The purchase bill prints (retail, wholesale and removed part; Classic /bill… and panel
 * /admin/print/bill/{id}…) show the company's TRN (Settings > General) under the Due Date, and no
 * empty line without a TRN.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/BillPrintCompanyTrnTest.php
 */
class BillPrintCompanyTrnTest extends TestCase
{
    use InsertsLegacyRows;

    private const TRN = '100123456700003';

    private int $bill;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        LegacyAccess::flush();

        DB::table('tbl_config')->where('id', 1)->update(['trn' => self::TRN]);
        app(SiteConfig::class)->refresh();

        $this->admin = User::where('role', 1)->firstOrFail();
        $branch = (int) DB::table('tbl_branch')->min('id');
        $party = $this->row('tbl_party', ['party_name' => 'TRN Print Supplier', 'contact_number' => '971-4-'.random_int(1000000, 9999999), 'type' => 2, 'currency' => 1, 'branch' => $branch]);
        $this->bill = $this->row('tbl_bill', ['party' => $party, 'branch' => $branch, 'date' => date('Y-m-d'), 'currency' => 1, 'exchangerate' => 1,
            'billtype' => 2, 'billtax' => 1, 'creator' => (int) $this->admin->userid]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    public function test_the_company_trn_shows_under_the_due_date_on_every_bill_print(): void
    {
        $urls = [
            '/bill?id='.$this->bill,
            '/bill?id='.$this->bill.'&layout=wholesale',
            '/billremovedpart?id='.$this->bill,
            '/admin/print/bill/'.$this->bill,
            '/admin/print/bill/'.$this->bill.'?layout=wholesale',
            '/admin/print/bill/'.$this->bill.'/removed-part',
        ];

        foreach ($urls as $url) {
            $html = $this->actingAs($this->admin)->get($url)->assertOk()->getContent();
            $due = strpos($html, 'Due Date');
            $this->assertNotFalse($due, $url);
            $trn = strpos($html, self::TRN, $due);
            $this->assertNotFalse($trn, $url.': no company TRN after the Due Date');
        }

        // no TRN set: no empty line
        DB::table('tbl_config')->where('id', 1)->update(['trn' => '']);
        app(SiteConfig::class)->refresh();
        $this->actingAs($this->admin)->get('/admin/print/bill/'.$this->bill)->assertOk()->assertDontSee('<b>TRN</b> :', false);
    }
}
