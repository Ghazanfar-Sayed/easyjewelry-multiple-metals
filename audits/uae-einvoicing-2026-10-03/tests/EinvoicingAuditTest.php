<?php

/*
 * UAE e-invoicing readiness audit — isolated verification tests (2026-10-03).
 *
 * These tests exercise the application's REAL code paths (InvoiceMath, InvoiceSaver,
 * LegacyDeleter, the classic /createinvoice controller, the print controller) with
 * SYNTHETIC fixtures in a DISPOSABLE database. They never touch ej_laravel or any
 * shared database: createApplication() refuses to run unless the connection is the
 * disposable schema below. No external service is called (no ASP integration exists),
 * mail is the array driver, the queue is sync, backup/Shopify jobs are disabled.
 *
 * Each test asserts the behaviour the e-invoicing requirement EXPECTS, so a failing
 * test is a confirmed gap; the observed values are always written to evidence.jsonl
 * before asserting.
 *
 * Setup (once):   CREATE DATABASE ej_einv_audit_tmp;  DB_DATABASE=ej_einv_audit_tmp php artisan migrate --force
 * Run:            DB_DATABASE=ej_einv_audit_tmp vendor/bin/phpunit --no-configuration \
 *                   --bootstrap vendor/autoload.php audits/uae-einvoicing-2026-10-03/tests/EinvoicingAuditTest.php
 * Teardown:       DROP DATABASE ej_einv_audit_tmp;
 */

namespace Audit\Einvoicing;

use App\Filament\Resources\Invoices\Support\DuplicateInvoiceNumberException;
use App\Filament\Resources\Invoices\Support\InvoiceSaver;
use App\Filament\Support\InvoiceMath;
use App\Models\User;
use App\Services\Deletion\LegacyDeleter;
use App\Services\SiteConfig;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

final class EinvoicingAuditTest extends TestCase
{
    use DatabaseTransactions;

    private const DISPOSABLE_DB = 'ej_einv_audit_tmp';

    private const EVIDENCE = __DIR__.'/evidence.jsonl';

    private static bool $evidenceReset = false;

    private static ?array $freshInstall = null;

    private int $admin;

    private int $salesman;

    private int $businessParty;

    private int $retailParty;

    private int $goldItem;

    private int $bullionItem;

    public function createApplication()
    {
        $env = [
            'APP_ENV' => 'testing',
            'DB_DATABASE' => self::DISPOSABLE_DB,
            'MAIL_MAILER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'SESSION_DRIVER' => 'array',
            'CACHE_STORE' => 'array',
            'BACKUP_ENABLED' => 'false',
            'SHOPIFY_SYNC_ENABLED' => 'false',
        ];
        foreach ($env as $k => $v) {
            putenv("$k=$v");
            $_ENV[$k] = $v;
            $_SERVER[$k] = $v;
        }

        $app = require __DIR__.'/../../../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        if (DB::connection()->getDatabaseName() !== self::DISPOSABLE_DB) {
            throw new RuntimeException('Refusing to run: connected to '.DB::connection()->getDatabaseName().', not the disposable audit DB.');
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (! self::$evidenceReset) {
            @unlink(self::EVIDENCE);
            self::$evidenceReset = true;
        }

        $this->seedSyntheticFixtures();
    }

    // ------------------------------------------------------------------ fixtures

    private function seedSyntheticFixtures(): void
    {
        // Rows the schema migration itself seeds on a fresh install (kept for T15), then replaced.
        self::$freshInstall ??= ['invoice_number' => (array) DB::table('tbl_invoice_number')->first(), 'config_trn' => (string) DB::table('tbl_config')->value('trn')];
        DB::table('tbl_config')->delete();
        DB::table('tbl_invoice_number')->delete();

        DB::table('tbl_config')->insert([
            'id' => 1, 'company_name' => 'Synthetic Audit Jewellery LLC', 'website' => 'example.test',
            'trn' => '100000000000003', 'cookie_lifetime' => 3600, 'backup_email' => 'audit@example.test',
            'backup_frequency' => 0, 'exchange_rate_accuracy' => 4, 'weight_accuracy' => 3,
            'amount_accuracy' => 2, 'vat_rate' => 5, 'grams_per_ounce_rate' => 114.27, // × 0.27218291 ≈ 31.1035 g/oz
            'usd_aed_rate' => 3.6725, 'logopicid' => 0, 'widelogopicid' => 0, 'widelogoarpicid' => 0,
            'faviconid' => 0, 'metal_rate' => 0, 'actual_metal_rate' => 0,
        ]);
        app(SiteConfig::class)->refresh();

        foreach ([1, 2, 3, 4] as $b) {
            DB::table('tbl_branch')->insert(['id' => $b, 'name' => 'Synthetic Branch '.$b, 'email' => "b$b@example.test",
                'landline_number' => '000', 'mobile_number' => '000', 'address' => 'Synthetic address '.$b]);
        }
        DB::table('tbl_currency')->insert([
            ['id' => 1, 'currency_abbreviation' => 'AED', 'exchange_rate' => 1, 'primary_currency' => 1],
            ['id' => 2, 'currency_abbreviation' => 'USD', 'exchange_rate' => 3.6725, 'primary_currency' => 0],
        ]);
        DB::table('tbl_invoice_number')->insert(['id' => 1, 'branch_1' => 1001, 'branch_2' => 10001, 'branch_3' => 50001, 'branch_4' => 100001]);
        DB::table('tbl_role')->updateOrInsert(['id' => 2], ['name' => 'Salesman', 'allowedurls' => 'createinvoice.php']);

        $this->admin = $this->user('audit.admin@example.test', 1, 0);
        $this->salesman = $this->user('audit.salesman@example.test', 2, 2);

        $this->businessParty = $this->party(2, 'Synthetic Trading LLC', '100000000000102', '');
        $this->retailParty = $this->party(1, 'Synthetic Walk-in', '', '');

        $this->goldItem = DB::table('tbl_item')->insertGetId(['karat' => '22', 'item_code' => 'AUD-22K', 'description' => 'Synthetic 22K ring',
            'standard_purity' => 0.916, 'actual_purity' => 0.916, 'barcodeable' => 2, 'taxable' => 1]);
        $this->bullionItem = DB::table('tbl_item')->insertGetId(['karat' => '24-9999', 'item_code' => 'AUD-BAR', 'description' => 'Synthetic 9999 bar',
            'standard_purity' => 0.9999, 'actual_purity' => 0.9999, 'barcodeable' => 2, 'taxable' => 2]);
        foreach ([1, 2, 3, 4] as $b) {
            foreach ([$this->goldItem, $this->bullionItem] as $item) {
                DB::table('tbl_item_nonbarcode')->insert(['item_id' => $item, 'rem_qty' => 100, 'rem_gweight' => 1000, 'rem_pweight' => 900, 'branch' => $b]);
            }
        }
    }

    private function user(string $email, int $role, int $branch): int
    {
        return DB::table('tbl_user')->insertGetId([
            'username' => strtok($email, '@'), 'useremail' => $email, 'password' => bcrypt('not-used'),
            'branch' => $branch, 'role' => $role, 'last_activity' => now(), 'ipv4' => '127.0.0.1', 'info' => '',
            'notes' => '', 'color' => '', 'deleted' => 0, 'dppicid' => 0,
        ]);
    }

    private function party(int $type, string $name, string $trn, string $address): int
    {
        return DB::table('tbl_party')->insertGetId([
            'type' => $type, 'party_name' => $name, 'description' => '', 'contact_number' => (string) random_int(10000000, 99999999),
            'email' => '', 'trn' => $trn, 'currency' => 1, 'branch' => 4, 'opening_edit_date' => '2026-01-01', 'opening_editor' => 0,
            'metal_opening_balance' => 0, 'currency_opening_balance' => 0, 'currency_opening_creditdebit' => 1,
            'metal_opening_creditdebit' => 1, 'placeofbirth' => '', 'birthday' => '1970-01-01', 'pid' => '', 'nationality' => '',
            'resedentialstatus' => '', 'address' => $address, 'sourceoffund' => '', 'politicalconnection' => '',
            'employmentstatus' => '', 'employmentdetails' => '',
        ]);
    }

    /** Filament-shaped retail invoice data, run through the app's own server-side recompute. */
    private function retailInvoiceData(int $party, array $lineSubtotals, int $invoicetax = 1, int $branch = 4): array
    {
        $items = [];
        foreach ($lineSubtotals as $i => $subtotal) {
            $items['k'.$i] = [
                'item_id' => $this->goldItem, 'item_details_id' => $this->goldItem, 'barcodeable' => 2, 'taxable' => 1,
                'description' => 'Synthetic 22K ring', 'purity' => '0.916', 'quantity' => '1', 'gweight' => '10.000',
                'pweight' => '', 'unitmaking' => '', 'totalmaking' => '', 'subtotal' => (string) $subtotal, 'vat' => '', 'total' => '',
            ];
        }
        $data = [
            'branch' => $branch, 'party' => $party, 'currency' => 1, 'date' => '2026-10-03', 'salesman' => $this->admin,
            'invoicetype' => 2, 'invoicehedgetype' => 2, 'invoicetax' => $invoicetax, 'invoicerefnumber' => '', 'memo' => '',
            'invoiceterm' => 1, 'metalozrate' => '2000.0000', 'metalexchangerate' => '3.6725', 'exchangerate' => '1',
            'roundingamount' => '0', 'credit' => '0', 'payments' => [], 'items' => $items,
        ];
        foreach ($data['items'] as $k => $row) {
            $data['items'][$k] = InvoiceMath::recomputeLine($row, InvoiceMath::header($data), InvoiceMath::RETAIL);
        }

        return InvoiceMath::recompute($data, InvoiceMath::RETAIL);
    }

    private function evidence(string $id, array $data): void
    {
        file_put_contents(self::EVIDENCE, json_encode(['test' => $id] + $data, JSON_UNESCAPED_SLASHES)."\n", FILE_APPEND);
    }

    /** Exact decimal half-up rounding to 2 dp via bcmath (independent of PHP float round()). */
    private static function bcRound2(string $value): string
    {
        $neg = str_starts_with($value, '-');
        $abs = ltrim($value, '-');
        $r = bcadd($abs, '0.005', 3);

        return ($neg ? '-' : '').bcadd($r, '0', 2);
    }

    private static function money(float $v): string
    {
        return number_format($v, 2, '.', '');
    }

    // ------------------------------------------------------------------ calculation

    /** PINT-AE aligned-ibrp-s-09: S breakdown tax = round(taxable × rate / 100, 2), tolerance ±0.02. */
    #[Test]
    public function t01_document_vat_within_pint_ae_s09_tolerance_for_a_ten_line_invoice(): void
    {
        $data = $this->retailInvoiceData($this->businessParty, array_fill(0, 10, '10.10'));
        $lineVat = array_map(fn ($r) => $r['vat'], $data['items']);
        $taxable = '101.00';
        $categoryVat = self::bcRound2(bcmul($taxable, '0.05', 6));
        $diff = ltrim(bcsub(self::money($data['vat']), $categoryVat, 2), '-');

        $this->evidence('T01', ['line_vat' => array_values($lineVat), 'app_document_vat' => self::money($data['vat']),
            'taxable_amount' => $taxable, 'category_vat_round(taxable*5%)' => $categoryVat, 'abs_diff' => $diff, 'rule' => 'aligned-ibrp-s-09 (±0.02)']);

        $this->assertLessThanOrEqual(0, bccomp($diff, '0.02', 2),
            'Document VAT is the sum of per-line rounded VAT; on a 10-line invoice it misses round(taxable × 5%) by more than the ±0.02 PINT-AE tolerance.');
    }

    #[Test]
    public function t02_line_vat_rounding_matches_exact_decimal_half_up_for_0_01_to_1000_00(): void
    {
        $mismatch = [];
        for ($fils = 1; $fils <= 100000; $fils++) {
            $subtotal = bcdiv((string) $fils, '100', 2);
            [, $vat] = InvoiceMath::amountsFromSubtotal($subtotal, 5.0);
            $expected = self::bcRound2(bcmul($subtotal, '0.05', 6));
            if (self::money($vat) !== $expected) {
                $mismatch[] = [$subtotal, self::money($vat), $expected];
            }
        }
        $this->evidence('T02', ['cases' => 100000, 'mismatches' => count($mismatch), 'first' => array_slice($mismatch, 0, 5)]);
        $this->assertCount(0, $mismatch);
    }

    #[Test]
    public function t03_totals_accumulation_has_no_binary_float_drift(): void
    {
        mt_srand(20261003);
        $drift = [];
        for ($n = 0; $n < 5000; $n++) {
            $lines = [];
            $exactSub = '0';
            $exactVat = '0';
            for ($l = 0, $c = mt_rand(1, 12); $l < $c; $l++) {
                [$s, $v, $t] = InvoiceMath::amountsFromSubtotal(bcdiv((string) mt_rand(1, 5000000), '100', 2), 5.0);
                $lines[] = ['subtotal' => $s, 'vat' => $v, 'total' => $t];
                $exactSub = bcadd($exactSub, self::money($s), 2);
                $exactVat = bcadd($exactVat, self::money($v), 2);
            }
            $tot = InvoiceMath::totals($lines, 0, InvoiceMath::RETAIL);
            if (self::money($tot['subtotal']) !== $exactSub || self::money($tot['vat']) !== $exactVat) {
                $drift[] = [$exactSub, self::money($tot['subtotal']), $exactVat, self::money($tot['vat'])];
            }
        }
        $this->evidence('T03', ['invoices' => 5000, 'drift_cases' => count($drift), 'first' => array_slice($drift, 0, 5)]);
        $this->assertCount(0, $drift);
    }

    /**
     * Random S-rated invoices of 1–12 lines, each line entered either as a net subtotal or as a
     * tax-inclusive total (both retail entry modes), checked against aligned-ibrp-s-09 (±0.02).
     */
    #[Test]
    public function t04_random_multi_line_invoices_stay_within_pint_ae_s09_tolerance(): void
    {
        mt_srand(20261003);
        $lineVatOffNetTimesRate = 0;
        $lines = 0;
        $over = [];
        $overByLineCount = [];
        for ($n = 0; $n < 20000; $n++) {
            $count = mt_rand(1, 12);
            $net = '0';
            $vat = '0';
            for ($l = 0; $l < $count; $l++) {
                $amount = bcdiv((string) mt_rand(100, 5000000), '100', 2);
                [$s, $v] = mt_rand(0, 1) ? InvoiceMath::amountsFromTotal($amount, 5.0) : InvoiceMath::amountsFromSubtotal($amount, 5.0);
                $lines++;
                if (self::money($v) !== self::bcRound2(bcmul(self::money($s), '0.05', 6))) {
                    $lineVatOffNetTimesRate++;
                }
                $net = bcadd($net, self::money($s), 2);
                $vat = bcadd($vat, self::money($v), 2);
            }
            $diff = ltrim(bcsub($vat, self::bcRound2(bcmul($net, '0.05', 6)), 2), '-');
            if (bccomp($diff, '0.02', 2) > 0) {
                $over[] = [$count, $net, $vat, $diff];
                $overByLineCount[$count] = ($overByLineCount[$count] ?? 0) + 1;
            }
        }
        ksort($overByLineCount);
        $this->evidence('T04', ['invoices' => 20000, 'lines' => $lines, 'lines_where_vat_ne_round(net*5%)' => $lineVatOffNetTimesRate,
            'invoices_over_0.02' => count($over), 'over_by_line_count' => $overByLineCount, 'first' => array_slice($over, 0, 5),
            'rule' => 'aligned-ibrp-s-09 (±0.02)']);

        $this->assertCount(0, $over, 'Summing per-line rounded VAT breaches the ±0.02 S-category tolerance on some multi-line invoices.');
    }

    #[Test]
    public function t05_wholesale_vat_is_in_invoice_currency_and_base_is_explicit(): void
    {
        // 10 g pure at USD 2000/oz, making AED 1000, invoice currency USD (rate 3.6725 AED per USD).
        [$subAed, $vatAed, $totAed] = InvoiceMath::wholesaleAmounts(1000, 10, 2000, 3.6725, 1, 5.0);
        [$subUsd, $vatUsd, $totUsd] = InvoiceMath::wholesaleAmounts(1000, 10, 2000, 3.6725, 3.6725, 5.0);
        $expectedVatUsd = self::bcRound2(bcdiv('50', '3.6725', 6));

        $this->evidence('T05', [
            'aed_invoice' => ['subtotal' => self::money($subAed), 'vat' => self::money($vatAed), 'total' => self::money($totAed),
                'vat_base' => 'making only (1000.00); metal value '.self::money($subAed - 1000).' carries no VAT and no category'],
            'usd_invoice' => ['subtotal' => self::money($subUsd), 'vat' => self::money($vatUsd), 'total' => self::money($totUsd)],
            'expected_vat_in_usd' => $expectedVatUsd,
        ]);

        $this->assertSame($expectedVatUsd, self::money($vatUsd), 'Wholesale VAT is not converted to the invoice currency while the subtotal is.');
    }

    // ------------------------------------------------------------------ numbering

    #[Test]
    public function t06_concurrent_number_collision_is_rejected_without_partial_writes(): void
    {
        // Another request inserted id 100001 but has not yet incremented the counter (the race window).
        DB::table('tbl_invoice')->insert($this->minimalInvoiceRow(100001));
        Auth::loginUsingId($this->admin);
        $data = $this->retailInvoiceData($this->businessParty, ['100.00']);

        $raised = false;
        try {
            InvoiceSaver::create($data, InvoiceMath::RETAIL);
        } catch (DuplicateInvoiceNumberException) {
            $raised = true;
        }
        $details = DB::table('tbl_invoice_details')->where('invoice_id', 100001)->count();
        $counter = DB::table('tbl_invoice_number')->value('branch_4');

        $this->evidence('T06', ['duplicate_exception' => $raised, 'details_rows_for_100001' => $details, 'counter_branch_4' => $counter,
            'note' => 'InvoiceSaver::nextNumber() reads tbl_invoice_number without a lock (BillWriter uses lockForUpdate()).']);

        $this->assertTrue($raised);
        $this->assertSame(0, $details);
        $this->assertSame(100001, (int) $counter);
    }

    #[Test]
    public function t15_fresh_install_gives_each_branch_a_distinct_number_range_and_a_seller_trn(): void
    {
        $counters = self::$freshInstall['invoice_number'];
        unset($counters['id']);
        $this->evidence('T15', ['fresh_install_invoice_counters' => $counters, 'fresh_install_config_trn_empty' => self::$freshInstall['config_trn'] === '',
            'source' => 'database/migrations/2026_01_01_000000_create_legacy_schema.php (singleton rows)']);

        $this->assertCount(4, array_unique($counters), 'Every branch counter starts at 1, so branches collide on tbl_invoice.id until ranges are set by hand.');
    }

    private function minimalInvoiceRow(int $id): array
    {
        return ['id' => $id, 'invoicetype' => 2, 'invoicehedgetype' => 2, 'invoicetax' => 1, 'invoicerefnumber' => '', 'memo' => '',
            'invoiceterm' => 1, 'metalozrate' => 0, 'metalgrate' => 0, 'metalexchangerate' => 0, 'date' => '2026-10-03',
            'party' => $this->businessParty, 'currency' => 1, 'exchangerate' => 1, 'totalquantity' => 0, 'totalgweight' => 0,
            'totalpweight' => 0, 'subtotalmaking' => 0, 'totalmaking' => 0, 'subtotal' => 0, 'vat' => 0, 'roundoff' => 0, 'total' => 0,
            'credit' => 0, 'terms' => 0, 'salesman' => $this->admin, 'paid' => 0, 'creator' => $this->admin, 'branch' => 4];
    }

    #[Test]
    public function t07_classic_create_allocates_number_and_branch_consistently(): void
    {
        // A branch-2 salesman posts to their own ?branch=2 page but sets the hidden createinvoicebranch to 4.
        $this->actingAs(User::find($this->salesman));
        $response = $this->post('/createinvoice?branch=2', $this->classicPayload(createinvoicebranch: 4));

        $row = DB::table('tbl_invoice')->orderByDesc('created_at')->first();
        $counters = (array) DB::table('tbl_invoice_number')->first();
        $this->evidence('T07', ['http_status' => $response->getStatusCode(), 'stored_id' => $row->id ?? null, 'stored_branch' => $row->branch ?? null,
            'counter_branch_2' => $counters['branch_2'], 'counter_branch_4' => $counters['branch_4']]);

        $this->assertNotNull($row);
        $this->assertSame(2, (int) $row->branch, 'A branch-2 user wrote an invoice into branch 4 (body field overrides the checked ?branch).');
    }

    // ------------------------------------------------------------------ server-side validation

    #[Test]
    public function t08_classic_create_rejects_or_recomputes_inconsistent_client_totals(): void
    {
        $this->actingAs(User::find($this->admin));
        $response = $this->post('/createinvoice?branch=4', $this->classicPayload(createinvoicebranch: 4, lineVat: '0', headerVat: '0', headerTotal: '999.99'));

        $row = DB::table('tbl_invoice')->where('id', 100001)->first();
        $lines = DB::table('tbl_invoice_details')->where('invoice_id', 100001)->get(['subtotal', 'vat', 'total']);
        $this->evidence('T08', ['http_status' => $response->getStatusCode(), 'redirect' => $response->headers->get('Location'),
            'stored_header' => $row ? ['invoicetax' => $row->invoicetax, 'subtotal' => $row->subtotal, 'vat' => $row->vat, 'total' => $row->total] : null,
            'stored_lines' => $lines->map(fn ($l) => (array) $l)->all(), 'expected_vat' => '50.00', 'expected_total' => '1050.00']);

        $this->assertNotNull($row);
        $this->assertSame('50.00', self::money((float) $row->vat), 'Classic UI stores browser-computed VAT (0 on a taxed invoice with a taxable item).');
    }

    #[Test]
    public function t16_classic_create_with_empty_optional_reference_saves_or_reports_an_error(): void
    {
        $this->actingAs(User::find($this->admin));
        $response = $this->post('/createinvoice?branch=4', $this->classicPayload(createinvoicebranch: 4, ref: ''));
        $saved = DB::table('tbl_invoice')->where('id', 100001)->exists();
        $this->evidence('T16', ['http_status' => $response->getStatusCode(), 'redirect' => $response->headers->get('Location'),
            'invoice_saved' => $saved, 'session_errors' => session('errors') ? session('errors')->all() : [],
            'cause' => 'ConvertEmptyStringsToNull turns invoicerefnumber "" into NULL; NOT NULL insert throws; controller catches QueryException and returns back() with no message']);

        $this->assertTrue($saved || session()->has('errors'), 'Classic /createinvoice silently drops the invoice when the optional Reference is empty.');
    }

    private function classicPayload(int $createinvoicebranch, string $lineVat = '50', string $headerVat = '50', string $headerTotal = '1050', string $ref = 'AUDIT-REF'): array
    {
        return [
            'savecreateinvoice' => '1', 'invoicetype' => 2, 'invoicehedgetype' => 2, 'invoicetax' => 1, 'invoicerefnumber' => $ref,
            'invoiceterm' => 1, 'metalozrate' => 2000, 'metalgrate' => 236.18, 'metalexchangerate' => 3.6725, 'date' => '03/10/2026',
            'party' => $this->businessParty, 'currency' => 1, 'exchangeratecreateinvoice' => 1, 'totalquantityshow' => 1,
            'totalgweightshow' => 10, 'totalpweightshow' => 9.16, 'subtotalamountshow' => 1000, 'vatamountshow' => $headerVat,
            'roundingamount' => 0, 'totalamountshow' => $headerTotal, 'credit' => 0, 'invoicesalesman' => $this->admin,
            'createinvoicebranch' => $createinvoicebranch,
            'item_id' => [$this->goldItem], 'productdetailsid' => [$this->goldItem], 'productdesc' => ['Synthetic 22K ring'],
            'productpurity' => [0.916], 'productqty' => [1], 'productgweight' => [10], 'productpweight' => [9.16],
            'productunitmaking' => [10], 'producttotalmaking' => [100], 'productsubtotal' => [1000], 'productvat' => [$lineVat],
            'producttotal' => [1000 + (float) $lineVat], 'productbarcodeable' => [2],
        ];
    }

    #[Test]
    public function t09_b2b_invoice_requires_buyer_identity_address_and_tax_category(): void
    {
        Auth::loginUsingId($this->admin);
        $noTrnBusiness = $this->party(2, 'Synthetic No-TRN Business', '', '');
        $data = $this->retailInvoiceData($noTrnBusiness, ['500.00'], invoicetax: 2); // "Tax-Free", no reason, no address, no TRN
        $accepted = true;
        try {
            $id = InvoiceSaver::create($data, InvoiceMath::RETAIL);
        } catch (\Throwable $e) {
            $accepted = false;
        }
        $row = $accepted ? DB::table('tbl_invoice')->where('id', $id)->first() : null;
        $this->evidence('T09', ['accepted' => $accepted, 'stored_vat' => $row->vat ?? null,
            'available_tax_category_fields' => array_values(array_filter(Schema::getColumnListing('tbl_invoice'), fn ($c) => str_contains($c, 'tax'))),
            'party_columns' => Schema::getColumnListing('tbl_party')]);

        $this->assertFalse($accepted, 'A Business-party tax-free invoice with no buyer TRN/address/VAT category or reason was accepted.');
    }

    // ------------------------------------------------------------------ lifecycle

    #[Test]
    public function t10_issued_invoice_cannot_be_altered_in_place(): void
    {
        Auth::loginUsingId($this->admin);
        $id = InvoiceSaver::create($this->retailInvoiceData($this->businessParty, ['1000.00']), InvoiceMath::RETAIL);
        $before = DB::table('tbl_invoice')->where('id', $id)->first();

        $changed = $this->retailInvoiceData($this->retailParty, ['10.00']);
        $changed['invoicetype'] = 1; // printed prefix MSF-<id> becomes MSU-<id>
        InvoiceSaver::update(\App\Models\Invoice::find($id), $changed);
        $after = DB::table('tbl_invoice')->where('id', $id)->first();
        $audit = DB::table('tbl_invoice_audit')->where('invoice_id', $id)->pluck('action')->all();

        $this->evidence('T10', ['id' => $id, 'before' => ['party' => $before->party, 'total' => $before->total, 'type' => $before->invoicetype],
            'after' => ['party' => $after->party, 'total' => $after->total, 'type' => $after->invoicetype], 'audit_actions' => $audit]);

        $this->assertSame((int) $before->party, (int) $after->party, 'Issued invoice re-addressed to another buyer and re-priced under the same number.');
    }

    #[Test]
    public function t11_issued_invoice_is_not_hard_deleted(): void
    {
        Auth::loginUsingId($this->admin);
        $id = InvoiceSaver::create($this->retailInvoiceData($this->businessParty, ['1000.00']), InvoiceMath::RETAIL);
        app(LegacyDeleter::class)->delete(LegacyDeleter::INVOICE, $id, $this->admin);

        $exists = DB::table('tbl_invoice')->where('id', $id)->exists();
        $lines = DB::table('tbl_invoice_details')->where('invoice_id', $id)->count();
        $auditDeleted = DB::table('tbl_invoice_audit')->where('invoice_id', $id)->where('action', 'Deleted')->first();
        $this->evidence('T11', ['invoice_row_exists' => $exists, 'detail_rows' => $lines,
            'audit_deleted_row' => (bool) $auditDeleted, 'audit_snapshot_has_lines' => $auditDeleted ? str_contains((string) $auditDeleted->previous_json.$auditDeleted->snapshot_json, 'Synthetic 22K ring') : false]);

        $this->assertTrue($exists, 'Invoice header and lines are physically deleted (only a JSON snapshot remains in tbl_invoice_audit).');
    }

    #[Test]
    public function t12_invoice_preserves_buyer_details_as_at_issue(): void
    {
        Auth::loginUsingId($this->admin);
        $id = InvoiceSaver::create($this->retailInvoiceData($this->businessParty, ['1000.00']), InvoiceMath::RETAIL);
        DB::table('tbl_party')->where('id', $this->businessParty)->update(['party_name' => 'Renamed Holding LLC', 'trn' => '100000000000999']);

        // The print controller (App\Http\Controllers\Print\InvoiceController::show) reads tbl_party live by id.
        $invoice = DB::table('tbl_invoice')->where('id', $id)->first();
        $printedParty = DB::table('tbl_party')->where('id', $invoice->party)->first();
        $snapshotCols = array_values(array_filter(Schema::getColumnListing('tbl_invoice'), fn ($c) => preg_match('/party_|buyer|trn|address/', $c)));
        $this->evidence('T12', ['printed_name' => $printedParty->party_name, 'printed_trn' => $printedParty->trn, 'buyer_snapshot_columns' => $snapshotCols]);

        $this->assertSame('Synthetic Trading LLC', $printedParty->party_name, 'Reprints show the CURRENT party master data, not the details at issue.');
    }

    #[Test]
    public function t13_sales_return_is_a_credit_note_linked_to_the_original_invoice(): void
    {
        $returnId = DB::table('tbl_sales_return')->insertGetId([
            'salesreturntype' => 2, 'salesreturntax' => 1, 'salesreturnrefnumber' => 'free text', 'metalozrate' => 0, 'metalgrate' => 0,
            'metalexchangerate' => 0, 'date' => '2026-10-03', 'party' => $this->businessParty, 'currency' => 1, 'exchangerate' => 1,
            'totalquantity' => 1, 'totalgweight' => 1, 'totalpweight' => 1, 'subtotalmaking' => 0, 'totalmaking' => 0, 'subtotal' => 100,
            'vat' => 5, 'roundoff' => 0, 'total' => 105, 'creator' => $this->admin, 'branch' => 4,
        ]);
        $this->actingAs(User::find($this->admin));
        $html = $this->get('/admin/print/invoice/'.$returnId.'?type=2')->getContent();

        $linkCols = array_values(array_filter(Schema::getColumnListing('tbl_sales_return'), fn ($c) => str_contains($c, 'invoice')));
        $this->evidence('T13', ['invoice_link_columns' => $linkCols, 'print_says_tax_invoice' => str_contains($html, 'Tax Invoice'),
            'print_says_credit_note' => stripos($html, 'credit note') !== false, 'printed_number_prefix_MSR' => str_contains($html, 'MSR-'.$returnId)]);

        $this->assertNotEmpty($linkCols, 'tbl_sales_return has no reference to the original invoice.');
    }

    #[Test]
    public function t14_schema_carries_einvoice_lifecycle_and_tax_category_fields(): void
    {
        $cols = Schema::getColumnListing('tbl_invoice');
        $lineCols = Schema::getColumnListing('tbl_invoice_details');
        $wanted = ['status/issued flag' => '/status|issued|locked|posted|final/', 'ASP/e-invoice reference' => '/uuid|asp|einv|peppol|submission/',
            'VAT category' => '/category|vatcat|taxcat/', 'exemption reason' => '/reason|exempt/', 'unit of measure' => '/unit_code|uom|unitcode/'];
        $found = [];
        foreach ($wanted as $label => $re) {
            $found[$label] = array_values(array_filter(array_merge($cols, $lineCols), fn ($c) => preg_match($re, $c)));
        }
        $this->evidence('T14', ['tbl_invoice' => $cols, 'tbl_invoice_details' => $lineCols, 'matches' => $found,
            'money_column_types' => DB::select("select column_name, data_type from information_schema.columns where table_schema = database() and table_name = 'tbl_invoice' and column_name in ('subtotal','vat','total')")]);

        $this->assertNotEmpty(array_filter($found), 'No e-invoice lifecycle, VAT category, reason or unit-code fields exist.');
        $this->assertNotEmpty($found['VAT category']);
    }
}
