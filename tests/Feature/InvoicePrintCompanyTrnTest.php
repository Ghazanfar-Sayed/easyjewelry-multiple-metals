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
 * The wholesale invoice print (Classic /invoice?layout=wholesale, panel /admin/print/invoice/{id}?layout=wholesale)
 * shows the company's TRN (Settings > General) under the Due Date; not on the FTA layout, whose tax
 * particulars already carry it, and not without a TRN.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/InvoicePrintCompanyTrnTest.php
 */
class InvoicePrintCompanyTrnTest extends TestCase
{
    use InsertsLegacyRows;

    private const TRN = '100123456700003';

    private int $invoice;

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
        $party = $this->row('tbl_party', ['party_name' => 'TRN Print Customer', 'contact_number' => '971-4-'.random_int(1000000, 9999999), 'type' => 2, 'currency' => 1, 'branch' => $branch]);
        $this->invoice = $this->row('tbl_invoice', ['party' => $party, 'branch' => $branch, 'date' => date('Y-m-d'), 'currency' => 1, 'exchangerate' => 1,
            'invoicetype' => 2, 'invoicetax' => 1, 'invoiceterm' => 1, 'creator' => (int) $this->admin->userid]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    public function test_the_company_trn_shows_under_the_due_date_in_both_uis(): void
    {
        foreach (['/invoice?id='.$this->invoice.'&layout=wholesale', '/admin/print/invoice/'.$this->invoice.'?layout=wholesale'] as $url) {
            $html = $this->actingAs($this->admin)->get($url)->assertOk()->getContent();
            $due = strpos($html, 'Due Date');
            $trn = strpos($html, self::TRN);
            $this->assertNotFalse($due, $url);
            $this->assertNotFalse($trn, $url.': no company TRN');
            $this->assertGreaterThan($due, $trn, $url.': the TRN comes after the Due Date');
        }

        // no TRN set: no empty line
        DB::table('tbl_config')->where('id', 1)->update(['trn' => '']);
        app(SiteConfig::class)->refresh();
        $this->actingAs($this->admin)->get('/admin/print/invoice/'.$this->invoice.'?layout=wholesale')->assertOk()->assertDontSee('<b>TRN</b> :', false);
    }
}
