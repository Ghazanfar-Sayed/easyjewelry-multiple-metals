<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\EInvoicing;
use App\Models\Role;
use App\Models\User;
use App\Services\EInvoice\Connection;
use App\Services\EInvoice\DocumentSender;
use App\Services\EInvoice\Inbound\InboundSync;
use App\Services\EInvoice\PostingService;
use App\Services\EInvoice\Provider\ProviderFactory;
use App\Services\EInvoice\Provider\VyaparProvider;
use App\Services\EInvoice\Provider\VyaparSignature;
use App\Services\SiteConfig;
use App\Support\ClosingDate;
use App\Support\LegacyAccess;
use App\Support\PostedDocument;
use Filament\Facades\Filament;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Sending posted documents to the ASP (VyaparProvider + DocumentSender), against HTTP fakes shaped like its
 * documentation: the request signature, the lines and amounts of each kind of invoice, the customer, a refusal, a lost
 * answer (never sent twice), a duplicate number, and the register's buttons in both UIs.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/EInvoiceVyaparSendTest.php
 */
class EInvoiceVyaparSendTest extends TestCase
{
    use InsertsLegacyRows;

    private const KEY = 'vk_test_8f2a91c3d4e5';

    private const SECRET = 'vsk_test_abcdefghijklmnopqrstuvwxyz0123456789ABCDEFG';

    private const TRN = '100200300400503';

    private User $admin;

    private int $customer;

    private int $item;

    /** The customer as the ASP knows it (null = not there yet). */
    private ?array $aspParty = ['id' => 77, 'tin_number' => self::TRN];

    /** The answers of POST /transactions, in order: the `data` of a 200, 'lost' = no answer. */
    private array $answers = [];

    private array $aspTransactions = [];

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        DB::table('tbl_config')->where('id', 1)->update([
            'closing_date' => null, 'classic_ui' => 1, 'amount_accuracy' => 2, 'einvoice_start_date' => date('Y-m-d', strtotime('-60 days')), 'einvoice_taxpayer_id' => '123',
            'einvoice_payment_means' => '10', 'einvoice_payment_terms' => 30,
        ]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        DB::table('tbl_vat_return')->delete();
        config(['einvoice.provider' => 'vyapar', 'einvoice.asp.api_key' => self::KEY, 'einvoice.asp.api_secret' => self::SECRET, 'einvoice.asp.base_url' => '']);
        ProviderFactory::swap(null);
        $this->refreshCaches();

        $this->admin = User::where('role', Role::ADMIN)->firstOrFail();
        $this->actingAs($this->admin);
        $this->customer = $this->row('tbl_party', ['party_name' => 'Vyapar Customer LLC', 'type' => 1, 'contact_number' => '0501234567', 'currency' => 1, 'branch' => 1,
            'trn' => self::TRN, 'address' => 'Shop 1, Gold Souk', 'city' => 'Dubai', 'country' => 'AE', 'emirate' => 'DXB',
            'legal_reg_type' => 'TL', 'legal_reg_id' => 'CN-1', 'legal_reg_authority' => 'DET']);
        $this->item = $this->row('tbl_item', ['item_code' => 'VY-BANGLE', 'description' => '21K Bangle', 'barcodeable' => 2, 'taxable' => 1, 'standard_purity' => 0.875, 'actual_purity' => 0.875]);

        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            if (str_ends_with($path, '/parties')) {
                if ($request->method() === 'POST') {
                    $this->aspParty = ['id' => 78, 'tin_number' => $request->data()['parties'][0]['tin_number'] ?? null];

                    return Http::response(['data' => ['created_parties' => [['index' => 0, 'id' => 78, 'name' => 'x']], 'failed_parties' => []]]);
                }

                return Http::response(['meta' => ['has_more' => false], 'data' => ['parties' => array_values(array_filter([$this->aspParty])), 'deleted_party_ids' => []]]);
            }
            if (str_ends_with($path, '/transactions')) {
                if ($request->method() === 'GET') {
                    return Http::response(['meta' => ['has_more' => false], 'data' => ['transactions' => $this->aspTransactions, 'deleted_transaction_ids' => []]]);
                }
                $answer = array_shift($this->answers) ?? $this->created();
                if ($answer === 'lost') {
                    throw new ConnectionException('timed out');
                }

                return Http::response(['data' => $answer]);
            }

            return Http::response(['keyId' => self::KEY, 'vendorId' => 'v', 'companyIdentifier' => 123, 'status' => 'active', 'expiresAt' => '2027-12-31T00:00:00Z', 'createdAt' => '2026-12-01T00:00:00Z']);
        });
    }

    protected function tearDown(): void
    {
        DB::rollBack();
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

    private function created(int $id = 901): array
    {
        return ['created_transactions' => [['index' => 0, 'id' => $id, 'ref_number' => 'x']], 'failed_transactions' => []];
    }

    private function refused(string $code, string $reason): array
    {
        return ['created_transactions' => [], 'failed_transactions' => [['index' => 0, 'ref_number' => 'x', 'issue_code' => $code, 'reason' => $reason, 'is_client_issue' => true]]];
    }

    /** One line: making 100, metal 850, stones 50 (subtotal 1000), VAT 5%. */
    private function invoice(array $header, array $line = []): int
    {
        $id = $this->row('tbl_invoice', $header + ['invoicetype' => 2, 'invoicehedgetype' => 2, 'invoicetax' => 1, 'date' => date('Y-m-d'), 'due_date' => date('Y-m-d', strtotime('+30 days')),
            'party' => $this->customer, 'currency' => 1, 'exchangerate' => 1, 'totalgweight' => 10, 'totalpweight' => 8, 'subtotal' => 1000, 'subtotalmaking' => 100,
            'totalstonevalue' => 50, 'roundoff' => 0, 'branch' => 1]);
        $this->row('tbl_invoice_details', $line + ['invoice_id' => $id, 'item_id' => $this->item, 'description' => 'Bangle set', 'purity' => 0.875, 'quantity' => 2, 'gweight' => 10, 'pweight' => 8,
            'subtotal' => 1000, 'totalmaking' => 100, 'stone_value' => 50, 'branch' => 1, 'vat_code' => 'SR', 'vat_rate' => 5]);

        return $id;
    }

    private function fix(): int
    {
        return $this->invoice(['vat' => 47.5, 'total' => 1047.5, 'totalmaking' => 155]);
    }

    private function postDoc(int $id, string $type = PostedDocument::INVOICE): array
    {
        return app(PostingService::class)->postMany([$type.':'.$id], (int) $this->admin->userid);
    }

    private function einvoice(int $id, string $type = PostedDocument::INVOICE): object
    {
        return DB::table('tbl_einvoice')->where('doc_type', $type)->where('doc_id', $id)->first();
    }

    /** @return list<Request> the POST /transactions requests */
    private function sent(): array
    {
        return Http::recorded(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/transactions'))->map(fn ($pair) => $pair[0])->values()->all();
    }

    private function send(int $id): array
    {
        return app(DocumentSender::class)->run(PostedDocument::INVOICE, $id, (int) $this->admin->userid);
    }

    public function test_the_signature_covers_the_documented_components(): void
    {
        $headers = VyaparSignature::headers('POST', 'https://staging.vyaparapp.in/api/ns/public/transactions', '2', self::KEY, self::SECRET, '{"a":1}', 'key-1', 1761580800, '2f9c1b7e4a6d8c03');
        $digest = 'sha-256=:'.base64_encode(hash('sha256', '{"a":1}', true)).':';
        $params = '("@method" "@authority" "@path" "@query" "x-api-version" "content-digest" "idempotency-key");created=1761580800;expires=1761581040;nonce="2f9c1b7e4a6d8c03";keyid="'.self::KEY.'"';
        $base = "\"@method\": POST\n\"@authority\": staging.vyaparapp.in\n\"@path\": /api/ns/public/transactions\n\"@query\": ?\n\"x-api-version\": 2\n"
            ."\"content-digest\": {$digest}\n\"idempotency-key\": key-1\n\"@signature-params\": {$params}";
        $this->assertSame('sig1='.$params, $headers['Signature-Input']);
        $this->assertSame('sig1=:'.base64_encode(hash_hmac('sha256', $base, self::SECRET, true)).':', $headers['Signature']);

        $read = VyaparSignature::headers('GET', 'https://staging.vyaparapp.in/x?name=A%20B', '2', self::KEY, self::SECRET, null, null, 1761580800, 'n');
        $this->assertStringStartsWith('sig1=("@method" "@authority" "@path" "@query" "x-api-version");', $read['Signature-Input']);
        $this->assertArrayNotHasKey('Content-Digest', $read);
    }

    public function test_the_connection_test_and_what_is_missing(): void
    {
        $this->assertSame(['ok' => true, 'mode' => 'sandbox', 'name' => 'company 123, key valid until 31/12/2027'], (new VyaparProvider)->testConnection());
        $this->assertFalse(InboundSync::shouldSchedule());

        config(['einvoice.asp.api_key' => 'vk_live_8f2a91c3d4e5']);
        $this->assertTrue((new VyaparProvider)->testConnection()['ok']);
        $this->assertStringStartsWith(VyaparProvider::LIVE_URL.'/credentials/me?', Http::recorded()->last()[0]->url());
        config(['einvoice.asp.api_key' => self::KEY, 'einvoice.asp.api_secret' => '']);
        $this->assertStringContainsString('EINVOICE_ASP_API_SECRET', (new VyaparProvider)->testConnection()['error']);
        config(['einvoice.asp.api_secret' => self::SECRET]);
        Connection::save(['einvoice_taxpayer_id' => 'abc']);
        $this->assertFalse((new VyaparProvider)->isConfigured());
    }

    public function test_posting_sends_a_fix_invoice_with_its_own_number_and_amounts(): void
    {
        $id = $this->fix();
        $result = $this->postDoc($id);

        $this->assertSame([], $result['failed']);
        $this->assertTrue($result['asp'][0]['ok'], $result['asp'][0]['message']);
        $row = $this->einvoice($id);
        $this->assertSame([DocumentSender::SENT, '901', 'vyapar'], [$row->fta_status, $row->asp_document_id, $row->asp_provider]);

        [$request] = $this->sent();
        $this->assertSame('sha-256=:'.base64_encode(hash('sha256', $request->body(), true)).':', $request->header('Content-Digest')[0]);
        $this->assertSame(123, $request->data()['user_data_identifier_id']);
        $txn = $request->data()['transactions'][0];
        $this->assertSame([1, 2, 'MSF-'.$id, ['id' => 77], date('Y-m-d', strtotime('+30 days'))], [$txn['txn_type'], $txn['txn_sub_type'], $txn['ref_number'], $txn['party'], $txn['due_date']]);
        $this->assertEquals([1047.5, 0], [$txn['total_amount'], $txn['round_off_amount']]);
        $this->assertSame(['21K Bangle', '21K Bangle - stones'], array_column(array_column($txn['lineitems'], 'item'), 'name'));
        $this->assertEquals([950, 50], array_column($txn['lineitems'], 'price_per_unit'));
        $this->assertEquals(['rate' => 5, 'rate_type' => 4, 'amount' => 47.5], $txn['lineitems'][0]['item_tax']);
        $this->assertArrayNotHasKey('item_tax', $txn['lineitems'][1]);
        $this->assertStringContainsString('Bangle set, 2 pcs, gross weight 10', $txn['lineitems'][0]['description']);

        $log = DB::table('tbl_einvoice_event')->where('provider', 'vyapar')->get()->toJson();
        $this->assertStringNotContainsString(self::SECRET, $log);
    }

    public function test_hedged_and_unfix_invoices_are_taxed_on_the_making_only(): void
    {
        $hedged = $this->invoice(['invoicehedgetype' => 1, 'vat' => 5, 'total' => 1005, 'totalmaking' => 155]);
        $unfix = $this->invoice(['invoicetype' => 1, 'vat' => 5, 'total' => 1005, 'totalmaking' => 155]);
        $this->assertTrue($this->postDoc($hedged)['asp'][0]['ok']);
        $this->assertTrue($this->postDoc($unfix)['asp'][0]['ok']);

        [$a, $b] = array_map(fn (Request $r) => $r->data()['transactions'][0], $this->sent());
        $this->assertEquals([1005, [100, 850, 50]], [$a['total_amount'], array_column($a['lineitems'], 'price_per_unit')]);
        $this->assertEquals([155, [100, 50]], [$b['total_amount'], array_column($b['lineitems'], 'price_per_unit')]);
        $this->assertCount(1, array_column($a['lineitems'], 'item_tax'));
        $this->assertCount(1, array_column($b['lineitems'], 'item_tax'));
    }

    public function test_a_credit_note_names_the_invoice_it_corrects(): void
    {
        $invoice = $this->fix();
        $id = $this->row('tbl_sales_return', ['salesreturntype' => 2, 'salesreturntax' => 1, 'date' => date('Y-m-d'), 'party' => $this->customer, 'currency' => 1, 'exchangerate' => 1,
            'subtotal' => 200, 'vat' => 10, 'total' => 210, 'branch' => 1, 'original_invoice_id' => $invoice, 'credit_note_reason_code' => 'DL8.61.1.D']);
        $this->row('tbl_sales_return_details', ['salesreturn_id' => $id, 'item_id' => $this->item, 'quantity' => 1, 'gweight' => 4, 'subtotal' => 200, 'vat' => 10, 'total' => 210, 'branch' => 1, 'vat_code' => 'SR', 'vat_rate' => 5]);

        $result = $this->postDoc($id, PostedDocument::SALES_RETURN);
        $this->assertTrue($result['asp'][0]['ok'] ?? false, json_encode($result));
        $txn = $this->sent()[0]->data()['transactions'][0];
        $this->assertSame([21, 'MSF-'.$invoice], [$txn['txn_type'], $txn['originating_ref_number']]);
        $this->assertStringContainsString('Goods returned', $txn['description']);
        $this->assertArrayNotHasKey('due_date', $txn);
    }

    public function test_a_new_customer_is_created_and_one_with_another_trn_is_refused(): void
    {
        $this->aspParty = null;
        $id = $this->fix();
        $this->postDoc($id);
        $party = Http::recorded(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/parties'))->first()[0]->data()['parties'][0];
        $this->assertSame(['Vyapar Customer LLC', self::TRN, 'Dubai'], [$party['full_name'], $party['tin_number'], $party['state']]);
        $this->assertSame(['id' => 78], $this->sent()[0]->data()['transactions'][0]['party']);

        $this->aspParty = ['id' => 77, 'tin_number' => '100999999999999'];
        $other = $this->fix();
        $this->assertStringContainsString('another TRN', $this->postDoc($other)['asp'][0]['message']);
        $this->assertCount(1, $this->sent());
        $this->assertSame(DocumentSender::FAILED, $this->einvoice($other)->fta_status);
    }

    public function test_a_document_that_is_not_ready_is_not_posted(): void
    {
        DB::table('tbl_party')->where('id', $this->customer)->update(['city' => '']);
        $id = $this->fix();
        $this->assertStringContainsString('missing the city', implode($this->postDoc($id)['failed']));
        $this->assertNull(DB::table('tbl_invoice')->where('id', $id)->value('posted_at'));
        Http::assertNothingSent();
    }

    public function test_a_trn_of_the_wrong_form_is_refused_before_posting(): void
    {
        foreach (['200200300400503', '100200300400500'] as $trn) {
            DB::table('tbl_party')->where('id', $this->customer)->update(['trn' => $trn]);
            $id = $this->fix();
            $this->assertStringContainsString('ends in 01 or 03', implode($this->postDoc($id)['failed']));
            $this->assertNull(DB::table('tbl_invoice')->where('id', $id)->value('posted_at'));
        }
        Http::assertNothingSent();
    }

    public function test_a_zero_rated_line_is_sent_with_a_rate_of_zero(): void
    {
        $id = $this->invoice(['vat' => 0, 'total' => 1000, 'totalmaking' => 150], ['vat_code' => 'ZR', 'vat_rate' => 0]);
        $this->assertTrue($this->postDoc($id)['asp'][0]['ok']);
        $this->assertEquals(['rate' => 0, 'rate_type' => 4, 'amount' => 0], $this->sent()[0]->data()['transactions'][0]['lineitems'][0]['item_tax']);
    }

    public function test_lines_that_do_not_add_up_are_not_sent(): void
    {
        $id = $this->invoice(['vat' => 47.5, 'total' => 1147.5, 'subtotal' => 1100, 'totalmaking' => 155]);
        $this->assertStringContainsString('its lines add up to 1,047.50', $this->postDoc($id)['asp'][0]['message']);
        $this->assertSame([], $this->sent());
    }

    public function test_a_refused_document_is_sent_again_with_a_new_key(): void
    {
        $this->answers = [$this->refused('VALIDATION_ERROR', 'Unknown invoice prefix'), $this->created()];
        $id = $this->fix();
        $this->assertStringContainsString('Unknown invoice prefix', $this->postDoc($id)['asp'][0]['message']);
        $row = $this->einvoice($id);
        $this->assertSame([DocumentSender::FAILED, null], [$row->fta_status, $row->asp_key]);

        $this->assertTrue($this->send($id)['ok']);
        [$first, $second] = $this->sent();
        $this->assertNotSame($first->header('Idempotency-Key'), $second->header('Idempotency-Key'));
    }

    public function test_a_lost_answer_is_repeated_with_the_same_key_and_body(): void
    {
        $this->answers = ['lost', $this->created()];
        $id = $this->fix();
        $this->assertFalse($this->postDoc($id)['asp'][0]['ok']);
        // the customer changing meanwhile must not change the repeated request
        DB::table('tbl_item')->where('id', $this->item)->update(['description' => 'Renamed']);

        $this->assertTrue($this->send($id)['ok']);
        $first = $this->einvoice($id);
        $this->assertSame(DocumentSender::SENT, $first->fta_status);
        $repeat = $this->sent();
        $this->assertSame([$first->asp_request, [$first->asp_key]], [end($repeat)->body(), end($repeat)->header('Idempotency-Key')]);
        $this->assertStringContainsString('21K Bangle', $first->asp_request);
    }

    public function test_a_number_already_there_is_taken_only_for_the_same_document(): void
    {
        $id = $this->fix();
        $this->answers = [$this->refused('DUPLICATE_REF_NUMBER', 'used'), $this->refused('DUPLICATE_REF_NUMBER', 'used')];
        $this->aspTransactions = [['id' => 555, 'ref_number' => 'MSF-'.$id, 'total_amount' => 9.0]];
        $this->assertStringContainsString('another document with the number', $this->postDoc($id)['asp'][0]['message']);

        $this->aspTransactions[0]['total_amount'] = 1047.5;
        $this->assertTrue($this->send($id)['ok']);
        $this->assertSame('555', $this->einvoice($id)->asp_document_id);
    }

    public function test_the_register_checks_and_sends_in_both_uis(): void
    {
        $id = $this->fix();
        $this->answers = [$this->refused('VALIDATION_ERROR', 'Unknown invoice prefix')];
        $this->postDoc($id);

        $this->get('/einvoicing?status=posted&search=MSF-'.$id)->assertOk()->assertSee('Send to ASP')->assertSee('Unknown invoice prefix');
        $this->post('/einvoicesend', ['doc' => 'invoice:'.$id])->assertRedirect();
        $this->assertSame(DocumentSender::SENT, $this->einvoice($id)->fta_status);

        // the ASP does not fill the e-invoice fields for the UAE: whatever they hold is not a status
        $this->aspTransactions = [['id' => 901, 'irn_number' => 'IRN1', 'einvoice_cancelled_at' => '2026-12-24']];
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $page = Livewire::test(EInvoicing::class, ['status' => 'posted']);
        $page->set('search', 'MSF-'.$id)->callTableAction('asp', 'invoice-'.$id);
        $this->assertSame(DocumentSender::SENT, $this->einvoice($id)->fta_status);

        // a sent document is never sent again
        $this->assertFalse(app(DocumentSender::class)->send((int) $this->einvoice($id)->id, 1)['ok']);
        $this->assertCount(2, $this->sent());
    }
}
