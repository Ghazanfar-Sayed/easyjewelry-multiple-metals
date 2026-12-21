<?php

namespace Tests\Feature;

use App\Models\PartyType;
use App\Models\Role;
use App\Models\User;
use App\Services\EInvoice\Connection;
use App\Services\EInvoice\Inbound\InboundDocument;
use App\Services\EInvoice\Inbound\InboundException;
use App\Services\EInvoice\Inbound\InboundMatcher;
use App\Services\EInvoice\Inbound\InboundSync;
use App\Services\EInvoice\Inbound\UblWriter;
use App\Services\EInvoice\Provider\ProviderAuthError;
use App\Services\EInvoice\Provider\ProviderError;
use App\Services\EInvoice\Provider\ProviderFactory;
use App\Services\EInvoice\Provider\ProviderNoCredit;
use App\Services\EInvoice\Provider\ProviderNotConfigured;
use App\Services\EInvoice\Provider\ProviderRateLimited;
use App\Services\EInvoice\Provider\SampleProvider;
use App\Services\EInvoice\Provider\WafeqProvider;
use App\Services\SiteConfig;
use App\Support\ClosingDate;
use App\Support\LegacyAccess;
use App\Support\Permissions;
use App\Support\PostedDocument;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * E-invoicing W3, received supplier e-invoices (backend): the Wafeq adapter against HTTP fakes shaped like the
 * documented responses (tests/Fixtures/einvoice/wafeq), the sample provider, the sync (idempotent, supplier
 * recognition by TRN / 0235: Peppol ID), the manual XML upload, the matcher (candidates, match / differences /
 * double match / unmatch lock / ignore / restore / link on create / prefill), the "purchases without a received
 * e-invoice" query and the permission.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/EInvoiceInboundTest.php
 */
class EInvoiceInboundTest extends TestCase
{
    use InsertsLegacyRows;

    private const SHOP_TRN = '100123456700003';

    private const KEY = 'pk_test_9f8e7d6c5b4a39281706f5e4d3c2b1a0';

    private const TAXPAYER = 'txpay_0123456789abcdef01234567';

    private const GRANT = 'tgr_0123456789abcdefghij';

    private const BASE = 'https://api.wafeq.com/ae/v1';

    private const DOWNLOAD = 'https://files.einvoicing-storage.example/xml/inv_01JD8Q3W5V7X9Z2B4C6E.xml';

    private const A = 'inv_01JD8Q3W5V7X9Z2B4C6E';

    private const B = 'inv_01JD8Q4A1B2C3D4E5F6G';

    private const C = 'inv_01JD8Q5K9L8M7N6P5Q4R';

    private const CN = 'inv_01JD8Q6T2U3V4W5X6Y7Z';

    private User $admin;

    private int $home;

    private int $item;

    /** Al Noor Gold Refinery LLC, TRN 100987654300003 (seller of fixtures A and CN). */
    private int $alNoor;

    /** Gulf Star Jewels Trading, TRN 100555000100003 (document B carries only its Peppol ID 0235:1005550001). */
    private int $gulfStar;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        DB::table('tbl_config')->where('id', 1)->update([
            'closing_date' => null, 'vat_rate' => 5, 'amount_accuracy' => 2, 'trn' => self::SHOP_TRN,
            'einvoice_start_date' => '2026-10-01', 'einvoice_taxpayer_id' => self::TAXPAYER, 'einvoice_grant_id' => '',
            'einvoice_inbound_cursor' => null, 'einvoice_inbound_last_sync' => null,
        ]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        DB::table('tbl_vat_return')->delete();
        DB::table('tbl_einvoice_inbound')->delete();
        config([
            'einvoice.provider' => 'wafeq',
            'einvoice.asp.api_key' => self::KEY,
            'einvoice.asp.base_url' => self::BASE,
            'einvoice.inbound.lookback_days' => 31,
            'einvoice.inbound.max_xml_bytes' => 5 * 1024 * 1024,
        ]);
        Storage::fake('local');
        Sleep::fake();
        ProviderFactory::swap(null);
        $this->refreshCaches();

        $this->admin = User::where('role', Role::ADMIN)->firstOrFail();
        $this->actingAs($this->admin);
        $this->home = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        $this->item = $this->row('tbl_item', ['karat' => '', 'item_code' => 'EIN-BAR', 'description' => 'EIN bar', 'standard_purity' => 0.999, 'actual_purity' => 0.999, 'barcodeable' => 2, 'taxable' => 1]);
        $this->alNoor = $this->party('Al Noor Gold Refinery LLC', '100987654300003');
        $this->gulfStar = $this->party('Gulf Star Jewels Trading', '100555000100003');
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        ProviderFactory::swap(null);
        $this->refreshCaches();

        parent::tearDown();
    }

    private function refreshCaches(): void
    {
        app(SiteConfig::class)->refresh();
        ClosingDate::instance()->refresh();
        ClosingDate::instance()->refreshFiled();
        PostedDocument::forget();
        LegacyAccess::flush();
    }

    // ---- helpers --------------------------------------------------------------------------------

    private function party(string $name, string $trn, array $extra = []): int
    {
        return $this->row('tbl_party', $extra + ['party_name' => $name, 'type' => PartyType::BUSINESS, 'contact_number' => 'EIN-'.uniqid(), 'currency' => 1,
            'branch' => $this->home, 'trn' => $trn, 'country' => 'AE', 'vat_registered' => $trn !== '' ? 1 : 0]);
    }

    /** A VAT bill (Unfix: VAT = totalmaking − subtotalmaking) with one SR line. */
    private function bill(int $party, float $net, float $vat, string $date, string $ref = ''): int
    {
        $id = $this->row('tbl_bill', ['billtype' => 1, 'billtax' => 1, 'date' => $date, 'party' => $party, 'currency' => 1, 'exchangerate' => 1,
            'totalgweight' => 10, 'subtotal' => $net, 'vat' => $vat, 'total' => $net + $vat, 'subtotalmaking' => $net, 'totalmaking' => $net + $vat,
            'roundoff' => 0, 'branch' => $this->home, 'billrefnumber' => $ref]);
        $this->row('tbl_bill_details', ['bill_id' => $id, 'item_id' => $this->item, 'description' => 'Grams bought', 'quantity' => 1, 'gweight' => 10, 'pweight' => 10,
            'subtotal' => $net, 'vat' => $vat, 'total' => $net + $vat, 'totalmaking' => $net, 'branch' => $this->home, 'vat_code' => 'SR', 'vat_rate' => 5]);

        return $id;
    }

    private function expense(int $party, float $net, float $vat, string $date, string $memo): int
    {
        $id = $this->row('tbl_expense_main', ['taxtype' => 1, 'date' => $date, 'party' => $party, 'currency' => 1, 'exchangerate' => 1,
            'memo' => $memo, 'subtotal' => $net, 'vat' => $vat, 'total' => $net + $vat, 'branch' => $this->home, 'expense_account' => 1, 'closeschemedetailsidpaid' => 0]);
        $this->row('tbl_expense', ['expense_id' => $id, 'taxtype' => 1, 'date' => $date, 'party' => $party, 'currency' => 1, 'exchangerate' => 1,
            'bank_account' => 1, 'memo' => $memo, 'subtotal' => $net, 'vat' => $vat, 'total' => $net + $vat, 'vat_code' => 'SR', 'vat_rate' => 5, 'closeschemedetailsidpaid' => 0]);

        return $id;
    }

    private function purchaseReturn(int $party, float $net, float $vat, string $date, string $ref = '', int $bill = 0): int
    {
        $id = $this->row('tbl_purchase_return', ['purchasereturntype' => 1, 'purchasereturntax' => 1, 'date' => $date, 'party' => $party, 'currency' => 1, 'exchangerate' => 1,
            'totalgweight' => 3, 'subtotal' => $net, 'vat' => $vat, 'total' => $net + $vat, 'subtotalmaking' => $net, 'totalmaking' => $net + $vat, 'roundoff' => 0,
            'branch' => $this->home, 'original_bill_id' => $bill, 'purchasereturnrefnumber' => $ref]);
        $this->row('tbl_purchase_return_details', ['purchasereturn_id' => $id, 'item_id' => $this->item, 'item_details_id' => 0, 'description' => 'Grams to supplier', 'quantity' => 1,
            'gweight' => 3, 'pweight' => 3, 'subtotal' => $net, 'vat' => $vat, 'total' => $net + $vat, 'totalmaking' => $net, 'branch' => $this->home, 'vat_code' => 'SR', 'vat_rate' => 5]);

        return $id;
    }

    private function fixture(string $path): string
    {
        return (string) file_get_contents(base_path('tests/Fixtures/einvoice/'.$path));
    }

    private function wafeqJson(string $name): array
    {
        return json_decode($this->fixture('wafeq/'.$name), true);
    }

    /** The XML of a fixture summary, written with UblWriter (B: no seller TRN, only its Peppol ID; C: an unknown TRN). */
    private function xmlOf(string $id): string
    {
        $summary = collect(array_merge($this->wafeqJson('list-invoices-page1.json')['items'], $this->wafeqJson('list-invoices-page2.json')['items']))->firstWhere('id', $id);
        $seller = $id === self::B
            ? ['name' => $summary['seller_name'], 'peppol_id' => $summary['seller_id'], 'city' => 'Sharjah', 'emirate' => 'SHJ', 'country' => 'AE']
            : ['trn' => '100777888900003', 'name' => $summary['seller_name'], 'peppol_id' => $summary['seller_id'], 'address' => 'Office 5, Almas Tower', 'city' => 'Dubai', 'emirate' => 'DXB', 'country' => 'AE'];
        $net = (float) $summary['tax_exclusive_amount'];

        return UblWriter::write(new InboundDocument(
            number: $summary['invoice_number'], issueDate: $summary['issue_date'], dueDate: $summary['due_date'], seller: $seller,
            buyerTrn: self::SHOP_TRN, buyerPeppolId: '0235:1001234567', net: $net, vat: (float) $summary['tax_total'], total: (float) $summary['total'],
            lines: [['description' => 'Supply', 'quantity' => 1.0, 'unit_code' => 'H87', 'unit_price' => $net, 'net' => $net, 'vat_category' => 'S', 'vat_rate' => 5.0, 'vat' => (float) $summary['tax_total']]],
        ));
    }

    /**
     * Fake the documented Wafeq API. $override(path, query, Request) may return a response first.
     */
    private function fakeWafeq(?callable $override = null): void
    {
        $page1 = $this->wafeqJson('list-invoices-page1.json');
        $page2 = $this->wafeqJson('list-invoices-page2.json');
        Http::fake(function (Request $request) use ($override, $page1, $page2) {
            $url = $request->url();
            if (str_starts_with($url, self::DOWNLOAD)) {
                return Http::response($this->fixture('ubl/invoice.xml'), 200, ['Content-Type' => 'application/xml']);
            }
            $parts = parse_url($url);
            $path = substr($parts['path'] ?? '', strlen('/ae/v1'));
            parse_str($parts['query'] ?? '', $query);
            if ($override !== null && ($response = $override($path, $query, $request)) !== null) {
                return $response;
            }

            return match (true) {
                $path === '/invoices' => Http::response((int) ($query['offset'] ?? 0) >= 2 ? $page2 : $page1),
                $path === '/credit-notes' => Http::response($this->wafeqJson('list-credit-notes.json')),
                in_array($path, ['/self-billing/invoices', '/self-billing/credit-notes'], true) => Http::response($this->wafeqJson('list-empty.json')),
                $path === '/invoices/'.self::A => Http::response($this->wafeqJson('invoice-detail.json')),
                $path === '/invoices/'.self::CN => Http::response($this->wafeqJson('credit-note-detail.json')),
                $path === '/invoices/'.self::B => Http::response($page1['items'][1]),
                $path === '/invoices/'.self::C => Http::response($page2['items'][0]),
                $path === '/invoices/'.self::A.'/xml' => Http::response('', 302, ['Location' => self::DOWNLOAD.'?X-Amz-Signature=secret123&X-Amz-Expires=900']),
                $path === '/invoices/'.self::B.'/xml' => Http::response($this->xmlOf(self::B), 200, ['Content-Type' => 'application/xml']),
                $path === '/invoices/'.self::C.'/xml' => Http::response($this->xmlOf(self::C), 200, ['Content-Type' => 'application/xml']),
                $path === '/invoices/'.self::CN.'/xml' => Http::response($this->fixture('ubl/credit-note.xml'), 200, ['Content-Type' => 'application/xml']),
                $path === '/settings/profile' => Http::response($this->wafeqJson('profile.json')),
                default => Http::response(['detail' => 'Not Found'], 404),
            };
        });
    }

    private function inbound(string $providerId, string $provider = 'wafeq'): object
    {
        return DB::table('tbl_einvoice_inbound')->where('provider', $provider)->where('provider_document_id', $providerId)->first();
    }

    /** A received document stored straight from the invoice fixture (upload pipeline). */
    private function uploadInvoice(): int
    {
        return (new InboundSync(new WafeqProvider))->importXml($this->fixture('ubl/invoice.xml'), (int) $this->admin->userid, 'invoice.xml')['id'];
    }

    // ---- the Wafeq adapter ----------------------------------------------------------------------

    public function test_the_mode_comes_from_the_key_and_nothing_is_called_unconfigured(): void
    {
        $this->assertSame('sandbox', (new WafeqProvider('pk_test_x'))->mode());
        $this->assertSame('live', (new WafeqProvider('pk_live_x'))->mode());
        $this->assertSame('unconfigured', (new WafeqProvider(''))->mode());
        $this->assertSame('unconfigured', (new WafeqProvider('sk_x'))->mode());
        $this->assertTrue((new WafeqProvider)->isConfigured());
        $this->assertInstanceOf(WafeqProvider::class, ProviderFactory::make());

        Http::fake();
        try {
            (new WafeqProvider(''))->listInbound(null);
            $this->fail('Called without a key.');
        } catch (ProviderNotConfigured $e) {
            $this->assertStringContainsString('EINVOICE_ASP_API_KEY', $e->getMessage());
        }
        Connection::save(['einvoice_taxpayer_id' => '']);
        $this->assertFalse((new WafeqProvider)->isConfigured());
        $this->expectException(ProviderNotConfigured::class);
        try {
            (new WafeqProvider)->listInbound(null);
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_it_sends_the_documented_headers_and_maps_the_pages(): void
    {
        Connection::save(['einvoice_grant_id' => self::GRANT]);
        $this->fakeWafeq();
        $wafeq = new WafeqProvider;

        $page = $wafeq->listInbound(null);
        $this->assertCount(2, $page->documents);
        $this->assertTrue($page->hasMore);
        $this->assertSame(['ep' => 0, 'offset' => 2], array_intersect_key(json_decode($page->nextCursor, true), ['ep' => 1, 'offset' => 1]));
        // the first sync starts at the e-invoicing start date (earlier than 31 days back)
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/invoices?') && str_contains($r->url(), 'direction=inbound')
            && str_contains($r->url(), 'date_from=2026-10-01') && str_contains($r->url(), 'limit=100') && str_contains($r->url(), 'offset=0')
            && $r->header('Authorization') === ['Api-Key '.self::KEY] && $r->header('x-ae-taxpayer-id') === [self::TAXPAYER]
            && $r->header('x-ae-grant-id') === [self::GRANT]);

        $a = $page->documents[0];
        $this->assertSame([InboundDocument::INVOICE, self::A, 'wafeq', 'received', 'AN-INV-2026-0142', '2026-11-18', '2026-12-18', 'AED', 9700.0, 485.0, 10185.0],
            [$a->kind, $a->providerDocumentId, $a->provider, $a->providerStatus, $a->number, $a->issueDate, $a->dueDate, $a->currency, $a->net, $a->vat, $a->total]);
        $this->assertSame('0235:1009876543', $a->seller['peppol_id']);
        $this->assertSame('Al Noor Gold Refinery LLC', $a->seller['name']);
        $this->assertNull($a->seller['trn']); // the summary has only the Peppol ID: the TRN comes from the XML

        $page2 = $wafeq->listInbound($page->nextCursor);
        $this->assertSame([self::C], array_map(fn ($d) => $d->providerDocumentId, $page2->documents));
        $credit = $wafeq->listInbound($page2->nextCursor);
        $this->assertSame(InboundDocument::CREDIT_NOTE, $credit->documents[0]->kind);
        $this->assertSame('AN-INV-2026-0142', $credit->documents[0]->previousNumber);
        $sb1 = $wafeq->listInbound($credit->nextCursor);
        $sb2 = $wafeq->listInbound($sb1->nextCursor);
        $this->assertTrue($sb1->hasMore);
        $this->assertFalse($sb2->hasMore);
        $this->assertSame(['from' => WafeqProvider::lookbackDate(), 'ep' => 0, 'offset' => 0], json_decode($sb2->nextCursor, true));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/self-billing/credit-notes?'));

        // detail: VAT-exclusive lines
        $detail = $wafeq->getInbound(self::A, InboundDocument::INVOICE);
        $this->assertCount(2, $detail->lines);
        $this->assertSame(['description' => 'Gold bar 999.9 making charges', 'quantity' => 100.0, 'unit_code' => 'GRM', 'unit_price' => 95.0, 'net' => 9500.0,
            'vat_category' => 'S', 'vat_rate' => 5.0, 'vat' => 475.0], $detail->lines[0]);

        // XML: 302 to a short-lived link, downloaded at once without our headers
        $xml = $wafeq->fetchXml(self::A, InboundDocument::INVOICE);
        $this->assertStringContainsString('AN-INV-2026-0142', (string) $xml);
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), self::DOWNLOAD) && $r->header('Authorization') === [] && $r->header('x-ae-taxpayer-id') === []);

        // the connection test reads the shop's profile
        $this->assertSame(['ok' => true, 'mode' => 'sandbox', 'name' => 'Easy Jewelry LLC', 'trn' => self::SHOP_TRN, 'peppol_id' => '0235:1001234567'],
            array_intersect_key($wafeq->testConnection(), array_flip(['ok', 'mode', 'name', 'trn', 'peppol_id'])));

        // each request is logged, never with the key or the link's signature
        $this->assertGreaterThanOrEqual(8, DB::table('tbl_einvoice_event')->where('event', 'http')->where('provider', 'wafeq')->where('created_at', '>=', date('Y-m-d 00:00:00'))->count());
        $logged = DB::table('tbl_einvoice_event')->where('created_at', '>=', date('Y-m-d 00:00:00'))->get()->toJson();
        $this->assertStringNotContainsString(self::KEY, $logged);
        $this->assertStringNotContainsString('secret123', $logged);
    }

    public function test_errors_become_typed_exceptions(): void
    {
        $answer = null;
        $this->fakeWafeq(function (string $path) use (&$answer) {
            return in_array($path, ['/invoices', '/settings/profile'], true) && $answer !== null ? $answer() : null;
        });
        $wafeq = new WafeqProvider;

        $answer = fn () => Http::response($this->wafeqJson('error-401.json'), 401);
        try {
            $wafeq->listInbound(null);
            $this->fail('401 passed.');
        } catch (ProviderAuthError $e) {
            $this->assertSame(401, $e->httpStatus);
            $this->assertStringContainsString('Invalid or expired API key', $e->getMessage());
        }

        $answer = fn () => Http::response($this->wafeqJson('error-403-grant.json'), 403);
        try {
            $wafeq->listInbound(null);
            $this->fail('403 passed.');
        } catch (ProviderAuthError $e) {
            $this->assertSame('grant_not_active', $e->errorCode);
        }

        $answer = fn () => Http::response($this->wafeqJson('error-402-no-credit.json'), 402);
        try {
            $wafeq->listInbound(null);
            $this->fail('402 passed.');
        } catch (ProviderNoCredit $e) {
            $this->assertSame(self::B, $e->documentId);
            $this->assertSame('wallet_insufficient_funds', $e->errorCode);
        }

        $answer = fn () => Http::response($this->wafeqJson('error-422.json'), 422);
        try {
            $wafeq->listInbound(null);
            $this->fail('422 passed.');
        } catch (ProviderError $e) {
            $this->assertStringContainsString('limit: Input should be less than or equal to 200', $e->getMessage());
        }

        // 429: backs off twice, then gives up
        $answer = fn () => Http::response($this->wafeqJson('error-429.json'), 429);
        try {
            $wafeq->listInbound(null);
            $this->fail('429 passed.');
        } catch (ProviderRateLimited $e) {
            $this->assertSame(60, $e->retryAfter);
        }
        Sleep::assertSleptTimes(2);

        // 429 once, then fine
        $calls = 0;
        $answer = function () use (&$calls) {
            return ++$calls === 1 ? Http::response($this->wafeqJson('error-429.json'), 429) : Http::response($this->wafeqJson('list-empty.json'));
        };
        $this->assertSame([], $wafeq->listInbound(null)->documents);
        $this->assertSame(2, $calls);

        // the connection test never throws: a 401 is reported
        $answer = fn () => Http::response($this->wafeqJson('error-401.json'), 401);
        $this->assertSame(['ok' => false, 'mode' => 'live'], array_intersect_key((new WafeqProvider('pk_live_wrong'))->testConnection(), ['ok' => 1, 'mode' => 1]));
    }

    /** The ASP can be changed: screens and messages say "ASP", never the company behind the connector. */
    public function test_the_asp_is_never_named_in_what_users_see(): void
    {
        $this->assertSame('ASP', (new WafeqProvider)->label());
        $this->assertSame('ASP', ProviderFactory::labelOf('wafeq'));
        $this->assertSame('Sample data', ProviderFactory::labelOf('sample'));

        $answer = null;
        $this->fakeWafeq(function () use (&$answer) {
            return $answer;
        });
        foreach (['error-401.json' => 401, 'error-403-grant.json' => 403, 'error-402-no-credit.json' => 402, 'error-422.json' => 422, 'error-429.json' => 429] as $file => $status) {
            $answer = Http::response($this->wafeqJson($file), $status);
            $message = (string) ((new WafeqProvider)->testConnection()['error'] ?? '');
            $this->assertStringContainsString('ASP', $message, $file);
            $this->assertStringNotContainsStringIgnoringCase('wafeq', $message, $file);
        }
    }

    public function test_the_asp_address_comes_from_env_or_from_the_connector(): void
    {
        Http::fake(['*' => Http::response($this->wafeqJson('list-empty.json'))]);
        config(['einvoice.asp.base_url' => '']);
        (new WafeqProvider)->listInbound(null);
        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), WafeqProvider::BASE_URL.'/'));

        config(['einvoice.asp.base_url' => 'https://asp.test/v1/']);
        (new WafeqProvider)->listInbound(null);
        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://asp.test/v1/invoices'));
    }

    // ---- the sync -------------------------------------------------------------------------------

    public function test_the_sync_stores_once_and_recognises_the_suppliers(): void
    {
        $this->fakeWafeq();
        $result = (new InboundSync)->run();

        $this->assertNull($result['error']);
        $this->assertTrue($result['finished']);
        $this->assertSame([4, 0, 0, 1, 5], [$result['new'], $result['updated'], $result['unchanged'], $result['unknown_suppliers'], $result['pages']]);
        $this->assertSame(4, DB::table('tbl_einvoice_inbound')->count());

        $a = $this->inbound(self::A);
        $this->assertSame([$this->alNoor, '100987654300003', 'AN-INV-2026-0142', 'new', 'provider', InboundDocument::INVOICE], [(int) $a->party_id, $a->seller_trn, $a->number, $a->status, $a->source, $a->doc_kind]);
        $this->assertSame(['9700.0000', '485.0000', '10185.0000'], [$a->net, $a->vat, $a->total]);
        $this->assertSame(self::SHOP_TRN, $a->buyer_trn);
        $this->assertSame(['street' => 'Warehouse 14, Al Quoz Industrial 3', 'city' => 'Dubai', 'emirate' => 'DXB', 'country' => 'AE'], json_decode($a->seller_address, true));
        $this->assertCount(2, json_decode($a->lines, true));
        $this->assertSame('received', json_decode($a->raw, true)['status']);
        Storage::disk('local')->assertExists($a->xml_path);
        $this->assertStringStartsWith('einvoices/inbound/'.date('Y/m').'/wafeq-'.self::A, $a->xml_path);
        $this->assertSame(hash('sha256', $this->fixture('ubl/invoice.xml')), $a->xml_sha256);

        $this->assertSame($this->gulfStar, (int) $this->inbound(self::B)->party_id); // by its 0235: Peppol ID
        $c = $this->inbound(self::C);
        $this->assertNull($c->party_id);
        $this->assertSame('100777888900003', $c->seller_trn);
        $cn = $this->inbound(self::CN);
        $this->assertSame([InboundDocument::CREDIT_NOTE, 'USD', '3.673000', 'AN-INV-2026-0142', $this->alNoor], [$cn->doc_kind, $cn->currency, $cn->fx_rate, $cn->previous_number, (int) $cn->party_id]);

        $this->assertNotNull(Connection::lastSync());
        $this->assertSame(WafeqProvider::lookbackDate(), json_decode(Connection::inboundCursor(), true)['from']);
        $receivedAt = $a->received_at;

        // again: nothing new, no detail or XML read again
        $details = fn () => collect(Http::recorded())->filter(fn ($pair) => preg_match('#/invoices/inv_[A-Za-z0-9]+$#', parse_url($pair[0]->url(), PHP_URL_PATH)))->count();
        $before = $details();
        $again = (new InboundSync)->run();
        $this->assertSame([0, 0, 4], [$again['new'], $again['updated'], $again['unchanged']]);
        $this->assertSame(4, DB::table('tbl_einvoice_inbound')->count());
        $this->assertSame($before, $details());
        $this->assertSame($receivedAt, $this->inbound(self::A)->received_at);
        $this->assertSame(1, DB::table('tbl_einvoice_event')->where('event', 'received')->where('inbound_id', $a->id)->count());
        $this->assertSame(2, DB::table('tbl_einvoice_event')->where('event', 'sync')->where('created_at', '>=', date('Y-m-d 00:00:00'))->whereNull('error')->count());

        // a party added later is recognised
        $this->party('New Sparkle Diamonds FZE', '100777888900003');
        $this->assertSame(1, InboundSync::recogniseUnknown());
    }

    public function test_the_sync_stops_on_no_credit_and_keeps_what_it_had(): void
    {
        $this->fakeWafeq(fn (string $path) => $path === '/invoices/'.self::B ? Http::response($this->wafeqJson('error-402-no-credit.json'), 402) : null);
        $result = (new InboundSync)->run();

        $this->assertSame('no_credit', $result['error_code']);
        $this->assertSame(self::B, $result['held_document_id']);
        $this->assertSame(1, $result['new']); // A came before B
        $this->assertNull(Connection::lastSync());
        $this->assertNull(Connection::inboundCursor()); // the page is read again next time
    }

    public function test_the_command_and_the_schedule_switch(): void
    {
        $this->fakeWafeq();
        $this->artisan('ej:einvoice:inbound')->expectsOutputToContain('ASP: 4 new')->assertSuccessful();
        $this->assertTrue(InboundSync::shouldSchedule());

        DB::table('tbl_config')->where('id', 1)->update(['einvoice_start_date' => null]);
        $this->refreshCaches();
        $this->assertFalse(InboundSync::shouldSchedule()); // e-invoicing off

        DB::table('tbl_config')->where('id', 1)->update(['einvoice_start_date' => '2026-10-01']);
        $this->refreshCaches();
        config(['einvoice.asp.api_key' => '']);
        $this->assertFalse(InboundSync::shouldSchedule()); // no key
        $this->artisan('ej:einvoice:inbound')->expectsOutputToContain('EINVOICE_ASP_API_KEY')->assertFailed();
    }

    public function test_the_sample_provider_needs_no_key_and_does_not_duplicate(): void
    {
        config(['einvoice.provider' => 'sample', 'einvoice.asp.api_key' => '']);
        Http::fake();
        $bill = $this->bill($this->alNoor, 1000, 50, date('Y-m-d', strtotime('-3 days')), 'ANG-7781');
        $sync = new InboundSync;
        $this->assertInstanceOf(SampleProvider::class, $sync->provider());
        $this->assertTrue($sync->provider()->isConfigured());
        $this->assertSame('sample', $sync->provider()->mode());

        $first = $sync->run();
        $this->assertNull($first['error']);
        $this->assertSame(5, $first['new']);
        $this->assertSame(1, $first['unknown_suppliers']);
        $second = (new InboundSync)->run();
        $this->assertSame([0, 5], [$second['new'], $second['unchanged']]);
        $this->assertSame(5, DB::table('tbl_einvoice_inbound')->where('provider', 'sample')->count());
        Http::assertNothingSent();

        $matching = $this->inbound('sample-'.date('Ymd').'-1', 'sample');
        $this->assertSame(['ANG-7781', '1050.0000', $this->alNoor], [$matching->number, $matching->total, (int) $matching->party_id]);
        Storage::disk('local')->assertExists($matching->xml_path);
        $top = InboundMatcher::candidates((int) $matching->id)[0];
        $this->assertSame([PostedDocument::BILL, $bill, 100], [$top['type'], $top['id'], $top['score']]);
        $credit = $this->inbound('sample-'.date('Ymd').'-3', 'sample');
        $this->assertSame([InboundDocument::CREDIT_NOTE, 'ANG-7781'], [$credit->doc_kind, $credit->previous_number]);
        $this->assertNull($this->inbound('sample-'.date('Ymd').'-4', 'sample')->party_id);
    }

    // ---- upload ---------------------------------------------------------------------------------

    public function test_an_uploaded_xml_goes_through_the_same_pipeline(): void
    {
        $sync = new InboundSync(new WafeqProvider);
        $file = UploadedFile::fake()->createWithContent('AN-INV-2026-0142.xml', $this->fixture('ubl/invoice.xml'));
        $result = $sync->importXml($file, (int) $this->admin->userid);
        $this->assertTrue($result['created']);
        $row = DB::table('tbl_einvoice_inbound')->find($result['id']);
        $this->assertSame(['upload', 'upload', hash('sha256', $this->fixture('ubl/invoice.xml')), $this->alNoor, 'uploaded'],
            [$row->provider, $row->source, $row->provider_document_id, (int) $row->party_id, $row->provider_status]);
        $this->assertSame('AN-INV-2026-0142.xml', json_decode($row->raw, true)['filename']);
        $this->assertSame(1, DB::table('tbl_einvoice_event')->where('event', 'imported')->where('inbound_id', $row->id)->count());

        $this->assertTrue($sync->importXml($this->fixture('ubl/invoice.xml'), (int) $this->admin->userid)['duplicate']);
        // the same document with another file (whitespace) is still the same supplier + number
        $twin = $sync->importXml(str_replace('<cbc:Note>', "\n<cbc:Note>", $this->fixture('ubl/invoice.xml')), (int) $this->admin->userid);
        $this->assertSame([false, true, $result['id']], [$twin['created'], $twin['duplicate'], $twin['id']]);
        $this->assertSame(1, DB::table('tbl_einvoice_inbound')->count());

        DB::table('tbl_config')->where('id', 1)->update(['trn' => '100999999900003']);
        $this->refreshCaches();
        try {
            $sync->importXml($this->fixture('ubl/credit-note.xml'), (int) $this->admin->userid);
            $this->fail('Imported a document for another TRN.');
        } catch (InboundException $e) {
            $this->assertStringContainsString('not addressed to this shop', $e->getMessage());
        }

        // without the permission
        $roleId = (int) DB::table('tbl_role')->insertGetId(['name' => 'EIN clerk', 'allowedurls' => '']);
        $clerk = (int) DB::table('tbl_user')->insertGetId(['username' => 'ein-clerk', 'useremail' => 'ein-clerk@example.com', 'password' => 'x', 'branch' => $this->home, 'role' => $roleId, 'deleted' => 0]);
        $this->expectException(InboundException::class);
        $this->expectExceptionMessage('not allowed');
        $sync->importXml($this->fixture('ubl/invoice.xml'), $clerk);
    }

    // ---- the matcher ----------------------------------------------------------------------------

    public function test_candidates_are_scored(): void
    {
        $id = $this->uploadInvoice(); // AN-INV-2026-0142, 2026-11-18, 9700 + 485 = 10185, Al Noor
        $exact = $this->bill($this->alNoor, 9700, 485, '2026-11-18', 'AN-INV-2026-0142');
        $close = $this->bill($this->alNoor, 9700, 485.50, '2026-11-20');
        $old = $this->bill($this->alNoor, 300, 15, '2026-06-01');
        $other = $this->bill($this->gulfStar, 9700, 485, '2026-11-18');
        $expense = $this->expense($this->alNoor, 9700, 485, '2026-11-17', 'Refinery invoice AN-INV-2026-0142');
        $return = $this->purchaseReturn($this->alNoor, 9700, 485, '2026-11-18', 'AN-INV-2026-0142');

        $candidates = InboundMatcher::candidates($id);
        $keys = array_map(fn ($c) => $c['type'].':'.$c['id'], $candidates);
        $this->assertSame('bill:'.$exact, $keys[0]);
        $this->assertSame(100, $candidates[0]['score']);
        $this->assertSame(['Same supplier', 'Supplier ref AN-INV-2026-0142 = AN-INV-2026-0142', 'Total matches', 'Same date'], $candidates[0]['reasons']);
        $this->assertSame([], $candidates[0]['differences']);
        $this->assertSame('expense:'.$expense, $keys[1]); // memo mentions the number, 1 day apart
        $this->assertContains('bill:'.$close, $keys);
        $closeRow = collect($candidates)->firstWhere('id', $close);
        $this->assertSame(40, $closeRow['score']); // supplier + date
        $this->assertSame(['vat', 'total', 'date'], array_column($closeRow['differences'], 'field'));
        $this->assertNotContains('bill:'.$old, $keys); // outside 90 days
        $this->assertNotContains('bill:'.$other, $keys); // another supplier, another ref
        $this->assertNotContains('purchasereturn:'.$return, $keys); // an invoice is not matched to a purchase return

        // once a bill is matched to another received document it is no longer offered
        $this->assertTrue(InboundMatcher::match($id, 'bill', $exact, (int) $this->admin->userid)['ok']);
        $second = (int) DB::table('tbl_einvoice_inbound')->insertGetId([
            'provider' => 'upload', 'provider_document_id' => str_repeat('a', 64), 'source' => 'upload', 'doc_kind' => 'invoice', 'number' => 'AN-INV-2026-0142',
            'issue_date' => '2026-11-18', 'seller_trn' => '100987654300003', 'party_id' => $this->alNoor, 'currency' => 'AED', 'net' => 9700, 'vat' => 485, 'total' => 10185,
            'status' => 'new', 'received_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertNotContains('bill:'.$exact, array_map(fn ($c) => $c['type'].':'.$c['id'], InboundMatcher::candidates($second)));
        $refused = InboundMatcher::match($second, 'bill', $exact, (int) $this->admin->userid, true);
        $this->assertFalse($refused['ok']);
        $this->assertStringContainsString('already matched', $refused['message']);
    }

    public function test_match_with_differences_needs_confirmation_and_is_audited(): void
    {
        $id = $this->uploadInvoice();
        $bill = $this->bill($this->alNoor, 9700, 485.50, '2026-11-19', 'AN-INV-2026-0142');

        $result = InboundMatcher::match($id, 'bill', $bill, (int) $this->admin->userid);
        $this->assertFalse($result['ok']);
        $this->assertTrue($result['needs_confirmation']);
        $this->assertSame(['vat', 'total', 'date'], array_column($result['differences'], 'field'));
        $this->assertSame(-0.5, collect($result['differences'])->firstWhere('field', 'total')['difference']);
        $this->assertSame('new', DB::table('tbl_einvoice_inbound')->where('id', $id)->value('status'));

        $result = InboundMatcher::match($id, 'bill', $bill, (int) $this->admin->userid, true);
        $this->assertTrue($result['ok']);
        $row = DB::table('tbl_einvoice_inbound')->find($id);
        $this->assertSame(['matched', 'bill', $bill, (int) $this->admin->userid], [$row->status, $row->match_type, (int) $row->match_id, (int) $row->matched_by]);
        $this->assertCount(3, json_decode($row->match_differences, true));
        $audit = DB::table('tbl_bill_audit')->where('bill_id', $bill)->where('action', InboundMatcher::AUDIT_MATCHED)->first();
        $this->assertNotNull($audit);
        $this->assertStringContainsString('Bill matched to the supplier e-invoice AN-INV-2026-0142', $audit->summary);
        $this->assertStringContainsString('differences confirmed', $audit->summary);
        $this->assertSame(1, DB::table('tbl_einvoice_event')->where('event', 'matched')->where('inbound_id', $id)->count());
        $this->assertSame($id, (int) InboundMatcher::receivedFor('bill', $bill)->id);
        $this->assertNull(InboundMatcher::receivedFor('bill', $bill + 1000000));

        // a matched received document is not matched again elsewhere, and is not ignored
        $this->assertFalse(InboundMatcher::match($id, 'bill', $this->bill($this->alNoor, 1, 0, '2026-11-19'), (int) $this->admin->userid, true)['ok']);
        $this->assertStringContainsString('unmatch it first', InboundMatcher::ignore($id, 'Duplicate', (int) $this->admin->userid)['message']);
        // a credit note cannot go to a bill
        $this->assertStringContainsString('cannot be matched', InboundMatcher::match($id, 'purchasereturn', 1, (int) $this->admin->userid)['message']);
    }

    public function test_a_match_to_a_posted_document_is_allowed_but_not_undone(): void
    {
        $id = $this->uploadInvoice();
        $bill = $this->bill($this->alNoor, 9700, 485, '2026-11-18', 'AN-INV-2026-0142');
        DB::table('tbl_bill')->where('id', $bill)->update(['posted_at' => now(), 'posted_by' => $this->admin->userid]);
        PostedDocument::forget();

        $this->assertTrue(InboundMatcher::match($id, 'bill', $bill, (int) $this->admin->userid)['ok']);
        $refused = InboundMatcher::unmatch($id, (int) $this->admin->userid);
        $this->assertFalse($refused['ok']);
        $this->assertStringContainsString('posted for e-invoicing', $refused['message']);
        $this->assertSame('matched', DB::table('tbl_einvoice_inbound')->where('id', $id)->value('status'));

        DB::table('tbl_bill')->where('id', $bill)->update(['posted_at' => null, 'posted_by' => null]);
        PostedDocument::forget();
        $this->assertTrue(InboundMatcher::unmatch($id, (int) $this->admin->userid)['ok']);
        $row = DB::table('tbl_einvoice_inbound')->find($id);
        $this->assertSame(['new', null, null], [$row->status, $row->match_type, $row->match_id]);
        $this->assertTrue(DB::table('tbl_bill_audit')->where('bill_id', $bill)->where('action', InboundMatcher::AUDIT_UNMATCHED)->exists());
        $this->assertFalse(InboundMatcher::unmatch($id, (int) $this->admin->userid)['ok']); // not matched any more
    }

    public function test_ignore_and_restore(): void
    {
        $id = $this->uploadInvoice();
        $this->assertFalse(InboundMatcher::ignore($id, '  ', (int) $this->admin->userid)['ok']);
        $this->assertTrue(InboundMatcher::ignore($id, 'Test document', (int) $this->admin->userid)['ok']);
        $row = DB::table('tbl_einvoice_inbound')->find($id);
        $this->assertSame(['ignored', 'Test document'], [$row->status, $row->ignore_reason]);
        $this->assertStringContainsString('restore it first', InboundMatcher::match($id, 'bill', $this->bill($this->alNoor, 9700, 485, '2026-11-18'), (int) $this->admin->userid)['message']);
        $this->assertSame(1, InboundMatcher::tiles()['ignored']);

        $this->assertTrue(InboundMatcher::restore($id, (int) $this->admin->userid)['ok']);
        $this->assertSame(['new', null], [DB::table('tbl_einvoice_inbound')->where('id', $id)->value('status'), DB::table('tbl_einvoice_inbound')->where('id', $id)->value('ignore_reason')]);
        $this->assertFalse(InboundMatcher::restore($id, (int) $this->admin->userid)['ok']);
        $this->assertSame(['ignored', 'restored'], DB::table('tbl_einvoice_event')->where('inbound_id', $id)->whereIn('event', ['ignored', 'restored'])->orderBy('id')->pluck('event')->all());
    }

    public function test_create_flow_prefill_and_link(): void
    {
        // an unknown supplier: the prefill carries the new party
        $this->fakeWafeq();
        (new InboundSync)->run();
        $unknown = (int) $this->inbound(self::C)->id;
        $prefill = InboundMatcher::prefill($unknown);
        $this->assertSame([PostedDocument::BILL, PostedDocument::EXPENSE], $prefill['target_types']);
        $this->assertNull($prefill['party_id']);
        $this->assertSame(['party_name' => 'New Sparkle Diamonds FZE', 'trn' => '100777888900003', 'address' => 'Office 5, Almas Tower', 'city' => 'Dubai',
            'emirate' => 'DXB', 'country' => 'AE', 'type' => 2, 'vat_registered' => 1], $prefill['new_party']);
        $this->assertSame(['party' => null, 'date' => '2026-11-20', 'currency' => 1, 'exchangerate' => 1.0, 'billrefnumber' => 'NS-0091'], $prefill['fields']['bill']);
        $this->assertStringContainsString('Supplier e-invoice NS-0091', $prefill['fields']['expense']['memo']);
        $this->assertStringContainsString('1. Supply — 1 H87 × 4,200.00 = 4,200.00 (S 5%: VAT 210.00)', $prefill['notes']);

        // the user creates the party, then the bill; the bill is linked on save
        $party = $this->party('New Sparkle Diamonds FZE', '100777888900003');
        $this->assertTrue(InboundMatcher::setParty($unknown, $party, (int) $this->admin->userid)['ok']);
        $bill = $this->bill($party, 4200, 210, '2026-11-20', 'NS-0091');
        $linked = InboundMatcher::linkOnCreate($unknown, 'bill', $bill, (int) $this->admin->userid);
        $this->assertTrue($linked['ok']);
        $this->assertSame(1, DB::table('tbl_einvoice_event')->where('event', 'linked')->where('inbound_id', $unknown)->count());

        // the credit note's prefill points at the bill its preceding invoice was matched to
        $a = (int) $this->inbound(self::A)->id;
        $billA = $this->bill($this->alNoor, 9700, 485, '2026-11-18', 'AN-INV-2026-0142');
        $this->assertTrue(InboundMatcher::match($a, 'bill', $billA, (int) $this->admin->userid)['ok']);
        $cn = InboundMatcher::prefill((int) $this->inbound(self::CN)->id);
        $this->assertSame([PostedDocument::PURCHASE_RETURN], $cn['target_types']);
        $this->assertSame($billA, $cn['original_bill_id']);
        $this->assertSame($this->alNoor, $cn['party_id']);
        $this->assertSame('AN-CN-2026-0007', $cn['fields']['purchasereturn']['purchasereturnrefnumber']);
        $this->assertSame('USD', $cn['currency']);
    }

    public function test_tiles_and_purchases_without_a_received_einvoice(): void
    {
        $this->fakeWafeq();
        (new InboundSync)->run();
        $plain = $this->bill($this->alNoor, 9700, 485, '2026-11-18', 'AN-INV-2026-0142');
        $waiting = $this->bill($this->gulfStar, 500, 25, '2026-11-10');
        $before = $this->bill($this->gulfStar, 500, 25, '2026-09-10'); // before the start date
        $selfBilledSupplier = $this->party('Self-billed Supplier LLC', '100444555600003', ['self_billing_ref' => 'SBA-1', 'self_billing_from' => '2026-10-01']);
        $selfBilled = $this->bill($selfBilledSupplier, 500, 25, '2026-11-10');
        $return = $this->purchaseReturn($this->alNoor, 100, 5, '2026-11-12');

        DB::table('tbl_einvoice_inbound')->where('provider_document_id', self::C)->update(['received_at' => date('Y-m-d H:i:s', strtotime('-10 days'))]);
        $this->assertTrue(InboundMatcher::match((int) $this->inbound(self::A)->id, 'bill', $plain, (int) $this->admin->userid)['ok']);

        $without = InboundMatcher::withoutReceivedQuery()->get()->map(fn ($r) => $r->doc_type.':'.$r->doc_id)->all();
        $this->assertContains('bill:'.$waiting, $without);
        $this->assertContains('purchasereturn:'.$return, $without);
        $this->assertNotContains('bill:'.$plain, $without); // matched
        $this->assertNotContains('bill:'.$before, $without); // before the start date
        $this->assertNotContains('bill:'.$selfBilled, $without); // we issue it (self-billing)

        $tiles = InboundMatcher::tiles();
        $this->assertSame(['for_review' => 3, 'matched' => 1, 'ignored' => 0, 'unmatched_old' => 1, 'unknown_suppliers' => 1],
            array_intersect_key($tiles, array_flip(['for_review', 'matched', 'ignored', 'unmatched_old', 'unknown_suppliers'])));
        $this->assertSame(count($without), $tiles['without_received']);

        $this->assertSame(1, InboundMatcher::listQuery(['status' => 'new', 'unknown' => true])->count());
        $this->assertSame(1, InboundMatcher::listQuery(['old' => true])->count());
        $this->assertSame(2, InboundMatcher::listQuery(['search' => 'Al Noor'])->count());
    }

    public function test_the_permission_exists(): void
    {
        $this->assertSame('einvoice_inbound', Permissions::EINVOICE_INBOUND);
        $this->assertArrayHasKey(Permissions::EINVOICE_INBOUND, Permissions::SPECIAL);
        $this->assertStringContainsString('Manage received e-invoices', Permissions::SPECIAL[Permissions::EINVOICE_INBOUND]);
        $this->assertTrue(InboundMatcher::canManage((int) $this->admin->userid));
    }
}
