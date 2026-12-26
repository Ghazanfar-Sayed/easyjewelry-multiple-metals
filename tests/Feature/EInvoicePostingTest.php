<?php

namespace Tests\Feature;

use App\Exceptions\PostedDocumentException;
use App\Filament\Pages\GeneralSettings;
use App\Filament\Resources\Bills\Pages\EditBill;
use App\Filament\Resources\Expenses\Pages\EditExpense;
use App\Filament\Resources\Expenses\Pages\ListExpenses;
use App\Filament\Resources\Expenses\Pages\ViewExpense;
use App\Filament\Resources\Invoices\Pages\EditInvoice;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\PurchaseReturns\Pages\EditPurchaseReturn;
use App\Filament\Resources\SalesReturns\Pages\EditSalesReturn;
use App\Models\EInvoiceRegisterRow;
use App\Models\ExpenseMain;
use App\Models\Invoice;
use App\Models\Role;
use App\Models\User;
use App\Services\Deletion\LegacyDeleter;
use App\Services\EInvoice\PostingService;
use App\Services\SiteConfig;
use App\Support\ClosingDate;
use App\Support\LegacyAccess;
use App\Support\Permissions;
use App\Support\PostedDocument;
use App\Support\TaxCodeStamper;
use App\Support\VoidedDocument;
use App\Support\VoidRegister;
use Filament\Facades\Filament;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * E-invoicing register B1: the start date, the scope of the register, the deadline and status maths,
 * posting (header columns, tbl_einvoice with its snapshot and hash, the "Posted" audit), late posting with
 * a reason, and the lock: a posted document is refused on every write path of both UIs — for an
 * administrator (role 1) too — while drafts stay editable and deletable as before.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/EInvoicePostingTest.php
 */
class EInvoicePostingTest extends TestCase
{
    use InsertsLegacyRows;

    private User $admin;

    private int $customer;

    private int $supplier;

    private int $item;

    private string $today;

    private string $start;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        $this->today = date('Y-m-d');
        $this->start = date('Y-m-d', strtotime('-60 days'));
        // a closing date or a filed VAT return of the development database must not refuse these writes (rolled back)
        DB::table('tbl_config')->where('id', 1)->update(['closing_date' => null, 'einvoice_start_date' => $this->start]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        DB::table('tbl_vat_return')->delete();
        $this->refreshCaches();

        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);

        $this->customer = $this->row('tbl_party', ['party_name' => 'EInv Customer', 'type' => 1, 'contact_number' => '0501', 'currency' => 1, 'branch' => 1, 'trn' => '100200300400500']);
        $this->supplier = $this->row('tbl_party', ['party_name' => 'EInv Supplier', 'type' => 2, 'contact_number' => '0601', 'currency' => 1, 'branch' => 1]);
        $this->item = $this->row('tbl_item', ['item_code' => 'EINV-GRAMS', 'description' => 'Loose gold', 'barcodeable' => 2, 'taxable' => 1, 'standard_purity' => 1, 'actual_purity' => 1]);
        $this->row('tbl_item_nonbarcode', ['item_id' => $this->item, 'branch' => 1, 'rem_qty' => 10, 'rem_gweight' => 100, 'rem_pweight' => 100, 'unitmaking' => 5]);
    }

    protected function tearDown(): void
    {
        VoidRegister::setReason(null);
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

    private function setStart(?string $date): void
    {
        DB::table('tbl_config')->where('id', 1)->update(['einvoice_start_date' => $date]);
        $this->refreshCaches();
    }

    private function panel(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    // ---------------------------------------------------------------- fixtures

    /** A Fix invoice of 10 g, VAT 50, its line coded $code (SR / ZR / EX ...). */
    private function invoice(?string $date = null, string $code = 'SR', array $extra = []): int
    {
        $vat = $code === 'SR' ? 50 : 0;
        $id = $this->row('tbl_invoice', $extra + ['invoicetype' => 2, 'invoicetax' => $code === 'SR' ? 1 : 2, 'date' => $date ?? $this->today, 'party' => $this->customer,
            'currency' => 1, 'exchangerate' => 1, 'totalquantity' => 1, 'totalgweight' => 10, 'totalpweight' => 10, 'subtotal' => 1000, 'vat' => $vat, 'total' => 1000 + $vat,
            'subtotalmaking' => 100, 'totalmaking' => 100, 'roundoff' => 0, 'branch' => 1, 'invoicerefnumber' => 'EINV', 'memo' => 'first memo']);
        $this->row('tbl_invoice_details', ['invoice_id' => $id, 'item_id' => $this->item, 'item_details_id' => 0, 'description' => 'Loose gold 10 g', 'quantity' => 1,
            'gweight' => 10, 'pweight' => 10, 'subtotal' => 1000, 'vat' => $vat, 'total' => 1000 + $vat, 'totalmaking' => 100, 'branch' => 1, 'vat_code' => $code, 'vat_rate' => $vat ? 5 : 0]);

        return $id;
    }

    private function bill(?string $date = null): int
    {
        $id = $this->row('tbl_bill', ['billtype' => 1, 'billtax' => 1, 'date' => $date ?? $this->today, 'party' => $this->supplier, 'currency' => 1, 'exchangerate' => 1,
            'totalgweight' => 10, 'subtotal' => 400, 'vat' => 20, 'total' => 420, 'subtotalmaking' => 400, 'totalmaking' => 420, 'roundoff' => 0, 'branch' => 1, 'billrefnumber' => 'SUP-9']);
        $this->row('tbl_bill_details', ['bill_id' => $id, 'item_id' => $this->item, 'description' => 'Grams bought', 'quantity' => 1, 'gweight' => 10, 'pweight' => 10,
            'subtotal' => 400, 'vat' => 20, 'total' => 420, 'totalmaking' => 400, 'branch' => 1, 'vat_code' => 'SR', 'vat_rate' => 5]);

        return $id;
    }

    private function salesReturn(?string $date = null): int
    {
        $id = $this->row('tbl_sales_return', ['salesreturntype' => 2, 'salesreturntax' => 1, 'date' => $date ?? $this->today, 'party' => $this->customer, 'currency' => 1, 'exchangerate' => 1,
            'totalgweight' => 4, 'subtotal' => 200, 'vat' => 10, 'total' => 210, 'subtotalmaking' => 0, 'totalmaking' => 0, 'roundoff' => 0, 'branch' => 1]);
        $this->row('tbl_sales_return_details', ['salesreturn_id' => $id, 'item_id' => $this->item, 'description' => 'Grams back', 'quantity' => 1, 'gweight' => 4, 'pweight' => 4,
            'subtotal' => 200, 'vat' => 10, 'total' => 210, 'branch' => 1, 'vat_code' => 'SR', 'vat_rate' => 5]);

        return $id;
    }

    private function purchaseReturn(?string $date = null): int
    {
        $id = $this->row('tbl_purchase_return', ['purchasereturntype' => 1, 'purchasereturntax' => 1, 'date' => $date ?? $this->today, 'party' => $this->supplier, 'currency' => 1, 'exchangerate' => 1,
            'totalgweight' => 3, 'subtotal' => 150, 'vat' => 7.5, 'total' => 157.5, 'subtotalmaking' => 150, 'totalmaking' => 157.5, 'roundoff' => 0, 'branch' => 1]);
        $this->row('tbl_purchase_return_details', ['purchasereturn_id' => $id, 'item_id' => $this->item, 'item_details_id' => 0, 'description' => 'Grams to supplier', 'quantity' => 1,
            'gweight' => 3, 'pweight' => 3, 'subtotal' => 150, 'vat' => 7.5, 'total' => 157.5, 'totalmaking' => 150, 'branch' => 1, 'vat_code' => 'SR', 'vat_rate' => 5]);

        return $id;
    }

    /** An expense cheque of 100 + $vat VAT; returns [cheque id, line id]. */
    private function expense(float $vat = 5, ?string $date = null): array
    {
        $id = $this->row('tbl_expense_main', ['taxtype' => $vat ? 1 : 2, 'date' => $date ?? $this->today, 'party' => $this->supplier, 'currency' => 1, 'exchangerate' => 1,
            'memo' => 'Rent', 'subtotal' => 100, 'vat' => $vat, 'total' => 100 + $vat, 'branch' => 1, 'expense_account' => 1, 'closeschemedetailsidpaid' => 0]);
        $line = $this->row('tbl_expense', ['expense_id' => $id, 'taxtype' => $vat ? 1 : 2, 'date' => $date ?? $this->today, 'party' => $this->supplier, 'currency' => 1, 'exchangerate' => 1,
            'bank_account' => 1, 'memo' => 'Rent', 'subtotal' => 100, 'vat' => $vat, 'total' => 100 + $vat, 'vat_code' => $vat ? 'SR' : 'OS', 'vat_rate' => $vat ? 5 : 0, 'closeschemedetailsidpaid' => 0]);

        return [$id, $line];
    }

    private function postDoc(string $type, int $id, ?string $reason = null): object
    {
        return app(PostingService::class)->post($type, $id, (int) $this->admin->userid, $reason);
    }

    /** A user whose role may view invoices and, with $mayPost, post tax documents. */
    private function clerk(bool $mayPost): User
    {
        $role = Role::create(['name' => 'EInv clerk '.(int) $mayPost, 'allowedurls' => 'viewinvoices.php']);
        DB::table('tbl_role_permission')->insert(['role_id' => $role->id, 'permission' => 'invoice.view']);
        if ($mayPost) {
            DB::table('tbl_role_permission')->insert(['role_id' => $role->id, 'permission' => Permissions::EINVOICE_POST]);
        }
        LegacyAccess::flush();

        return User::create([
            'username' => 'einv.clerk'.(int) $mayPost, 'useremail' => 'einv.clerk'.(int) $mayPost.'@example.com', 'password' => Hash::make('secret'),
            'role' => $role->id, 'branch' => 0, 'deleted' => 0, 'last_activity' => now(),
            'ipv4' => '', 'info' => '', 'notes' => '', 'color' => '', 'dppicid' => 0,
        ]);
    }

    // ---------------------------------------------------------------- scope

    public function test_the_register_holds_documents_with_vat_from_the_start_date_on(): void
    {
        $sr = $this->invoice();
        $zr = $this->invoice(null, 'ZR');
        $ex = $this->invoice(null, 'EX');
        $before = $this->invoice(date('Y-m-d', strtotime($this->start.' -1 day')));
        $voided = $this->invoice(null, 'SR', ['voided_at' => now(), 'voided_by' => 1, 'void_reason' => 'x']);
        $note = $this->invoice(null, 'SR', ['debit_note_of' => $sr]);
        $bill = $this->bill();
        $salesReturn = $this->salesReturn();
        $purchaseReturn = $this->purchaseReturn();
        [$expense] = $this->expense(5);
        [$noVat] = $this->expense(0);

        $this->assertTrue(PostedDocument::inScope('invoice', $sr));
        $this->assertTrue(PostedDocument::inScope('invoice', $zr), 'zero-rated is in');
        $this->assertFalse(PostedDocument::inScope('invoice', $ex), 'exempt only is out');
        $this->assertFalse(PostedDocument::inScope('invoice', $before), 'before the start date is out');
        $this->assertFalse(PostedDocument::inScope('invoice', $voided), 'voided is out');
        $this->assertTrue(PostedDocument::inScope('debitnote', $note));
        $this->assertSame(PostedDocument::DEBIT_NOTE, PostedDocument::typeOfRow('invoice', PostedDocument::row('invoice', $note)));
        $this->assertTrue(PostedDocument::inScope('bill', $bill));
        $this->assertTrue(PostedDocument::inScope('salesreturn', $salesReturn));
        $this->assertTrue(PostedDocument::inScope('purchasereturn', $purchaseReturn));
        $this->assertTrue(PostedDocument::inScope('expense', $expense));
        $this->assertFalse(PostedDocument::inScope('expense', $noVat), 'an expense without VAT is out');
        $this->assertSame(PostedDocument::NOT_IN_REGISTER, PostedDocument::status('invoice', $ex));

        // the register query agrees, one row per document, typed and numbered
        $rows = PostingService::registerQuery(['party' => $this->customer])->get()->keyBy('reg_key');
        $this->assertEqualsCanonicalizing(['invoice-'.$sr, 'invoice-'.$zr, 'debitnote-'.$note, 'salesreturn-'.$salesReturn], $rows->keys()->all());
        $this->assertSame('MSF-'.$sr, $rows['invoice-'.$sr]->doc_number);
        $this->assertSame('MSDN-'.$note, $rows['debitnote-'.$note]->doc_number);
        $this->assertSame('MSRF-'.$salesReturn, $rows['salesreturn-'.$salesReturn]->doc_number);
        $this->assertSame('100200300400500', $rows['invoice-'.$sr]->party_trn);
        $this->assertEquals([1000, 50, 1050], [(float) $rows['invoice-'.$sr]->net, (float) $rows['invoice-'.$sr]->vat, (float) $rows['invoice-'.$sr]->total]);
        $supplierRows = EInvoiceRegisterRow::register(['party' => $this->supplier])->get()->keyBy('reg_key');
        $this->assertEqualsCanonicalizing(['bill-'.$bill, 'purchasereturn-'.$purchaseReturn, 'expense-'.$expense], $supplierRows->keys()->all());
        $this->assertSame('MPU-'.$bill, $supplierRows['bill-'.$bill]->doc_number);
        $this->assertSame('MPRU-'.$purchaseReturn, $supplierRows['purchasereturn-'.$purchaseReturn]->doc_number);
        $this->assertSame('Cheque #'.$expense, $supplierRows['expense-'.$expense]->doc_number);
        $this->assertEquals(5.0, $supplierRows['expense-'.$expense]->vat);

        // no start date: the feature is off, nothing is in scope, nothing locks
        $this->setStart(null);
        $this->assertFalse(PostedDocument::enabled());
        $this->assertFalse(PostedDocument::inScope('invoice', $sr));
        $this->assertSame(0, PostingService::registerQuery(['party' => $this->customer])->count());
        $this->expectException(PostedDocumentException::class);
        $this->postDoc('invoice', $sr);
    }

    public function test_the_deadline_is_13_days_and_the_status_follows_the_days_left(): void
    {
        $this->assertSame('2026-11-14', PostedDocument::deadline('2026-11-01'));
        $this->assertSame('2026-11-14', PostedDocument::deadline('01/11/2026'));
        $this->assertSame(13, PostedDocument::daysLeft('2026-11-01', '2026-11-01'));
        $this->assertSame(0, PostedDocument::daysLeft('2026-11-01', '2026-11-14'));
        $this->assertSame(-3, PostedDocument::daysLeft('2026-11-01', '2026-11-17'));
        $this->assertSame(3, PostedDocument::lateDays('2026-11-01', '2026-11-17'));
        $this->assertSame(0, PostedDocument::lateDays('2026-11-01', '2026-11-14'));
        $this->assertSame(PostedDocument::DRAFT, PostedDocument::draftStatus(4));
        $this->assertSame(PostedDocument::DUE_SOON, PostedDocument::draftStatus(3));
        $this->assertSame(PostedDocument::DUE_SOON, PostedDocument::draftStatus(0));
        $this->assertSame(PostedDocument::OVERDUE, PostedDocument::draftStatus(-1));

        $fresh = $this->invoice($this->today);
        $soon = $this->invoice(date('Y-m-d', strtotime('-10 days')));
        $late = $this->invoice(date('Y-m-d', strtotime('-14 days')));
        $this->assertSame(PostedDocument::DRAFT, PostedDocument::status('invoice', $fresh));
        $this->assertSame(PostedDocument::DUE_SOON, PostedDocument::status('invoice', $soon));
        $this->assertSame(PostedDocument::OVERDUE, PostedDocument::status('invoice', $late));

        $rows = PostingService::registerQuery(['party' => $this->customer])->get()->keyBy('doc_id');
        $this->assertSame([13, 3, -1], [(int) $rows[$fresh]->days_left, (int) $rows[$soon]->days_left, (int) $rows[$late]->days_left]);
        $this->assertSame([PostedDocument::DRAFT, PostedDocument::DUE_SOON, PostedDocument::OVERDUE], [$rows[$fresh]->status, $rows[$soon]->status, $rows[$late]->status]);
        $this->assertSame(1, PostingService::registerQuery(['party' => $this->customer, 'status' => PostedDocument::OVERDUE])->count());
        $this->assertSame(PostedDocument::deadline($this->today), (string) $rows[$fresh]->deadline);
    }

    // ---------------------------------------------------------------- posting

    public function test_posting_writes_the_header_the_register_row_its_snapshot_and_the_audit(): void
    {
        $id = $this->invoice();
        $einvoice = $this->postDoc('invoice', $id);

        $header = DB::table('tbl_invoice')->where('id', $id)->first();
        $this->assertNotNull($header->posted_at);
        $this->assertSame((int) $this->admin->userid, (int) $header->posted_by);
        $this->assertTrue(PostedDocument::isPosted('invoice', $id));
        $this->assertSame(PostedDocument::POSTED, PostedDocument::status('invoice', $id));

        $row = DB::table('tbl_einvoice')->where('doc_type', 'invoice')->where('doc_id', $id)->first();
        $this->assertSame((int) $einvoice->id, (int) $row->id);
        $this->assertSame('MSF-'.$id, $row->doc_number);
        $this->assertSame($this->today, $row->issue_date);
        $this->assertSame(PostedDocument::deadline($this->today), $row->deadline);
        $this->assertEquals([1000, 50, 1050], [(float) $row->net, (float) $row->vat, (float) $row->total]);
        $this->assertSame('100200300400500', $row->party_trn);
        $this->assertSame(0, (int) $row->late_days);
        $this->assertNull($row->late_reason);
        $this->assertSame('ready', $row->fta_status);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $row->uuid);
        $this->assertSame(hash('sha256', $row->snapshot), $row->snapshot_hash);
        $snapshot = json_decode($row->snapshot, true);
        $this->assertSame('MSF-'.$id, $snapshot['doc_number']);
        $this->assertSame($id, (int) $snapshot['header']['id']);
        $this->assertCount(1, $snapshot['lines']);
        $this->assertSame('SR', $snapshot['lines'][0]['vat_code']);

        $audit = DB::table('tbl_invoice_audit')->where('invoice_id', $id)->where('action', 'Posted')->first();
        $this->assertNotNull($audit);
        $this->assertSame('Invoice posted for e-invoicing', $audit->summary);

        $reg = PostingService::registerQuery(['type' => 'invoice', 'id' => $id])->first();
        $this->assertSame(PostedDocument::POSTED, $reg->status);
        $this->assertSame($this->admin->username, $reg->posted_by_name);
        $this->assertSame('ready', $reg->fta_status);

        // an expense posts through the cheque audit log
        [$expense] = $this->expense(5);
        $this->postDoc('expense', $expense);
        $this->assertSame(1, DB::table('tbl_cheque_audit')->where('cheque_id', $expense)->where('action', 'Posted')->count());
        $this->assertSame('Cheque #'.$expense, DB::table('tbl_einvoice')->where('doc_type', 'expense')->where('doc_id', $expense)->value('doc_number'));
    }

    public function test_a_late_post_needs_a_reason_and_records_the_days(): void
    {
        $id = $this->invoice(date('Y-m-d', strtotime('-20 days'))); // deadline 7 days ago
        $this->assertTrue(PostingService::needsReason('invoice', $id));
        try {
            $this->postDoc('invoice', $id);
            $this->fail('A late document was posted without a reason');
        } catch (PostedDocumentException $e) {
            $this->assertStringContainsString('7 days past its deadline', $e->getMessage());
        }
        $this->assertFalse(PostedDocument::isPosted('invoice', $id));
        $this->assertSame(0, DB::table('tbl_einvoice')->where('doc_id', $id)->where('doc_type', 'invoice')->count());

        $this->postDoc('invoice', $id, 'Customer TRN arrived late');
        $row = DB::table('tbl_einvoice')->where('doc_type', 'invoice')->where('doc_id', $id)->first();
        $this->assertSame(7, (int) $row->late_days);
        $this->assertSame('Customer TRN arrived late', $row->late_reason);
        $this->assertSame(PostedDocument::POSTED_LATE, PostedDocument::status('invoice', $id));
        $this->assertSame(PostedDocument::POSTED_LATE, PostingService::registerQuery(['type' => 'invoice', 'id' => $id])->value('status'));
        $this->assertSame('Invoice posted for e-invoicing — 7 days late: Customer TRN arrived late',
            DB::table('tbl_invoice_audit')->where('invoice_id', $id)->where('action', 'Posted')->value('summary'));

        // postMany: one reason for the late ones, a refusal does not stop the others
        $a = $this->invoice(date('Y-m-d', strtotime('-30 days')));
        $b = $this->invoice();
        $result = app(PostingService::class)->postMany(['invoice:'.$a, ['type' => 'invoice', 'id' => $b], 'invoice:'.$id], (int) $this->admin->userid, 'Backlog');
        $this->assertSame(['invoice:'.$a, 'invoice:'.$b], array_keys($result['posted']));
        $this->assertArrayHasKey('invoice:'.$id, $result['failed']);
        $this->assertSame(17, (int) DB::table('tbl_einvoice')->where('doc_type', 'invoice')->where('doc_id', $a)->value('late_days'));
        $this->assertNull(DB::table('tbl_einvoice')->where('doc_type', 'invoice')->where('doc_id', $b)->value('late_reason'));
    }

    public function test_a_document_is_posted_once_by_someone_allowed_and_only_when_in_the_register(): void
    {
        $id = $this->invoice();
        $this->postDoc('invoice', $id);
        try {
            $this->postDoc('invoice', $id);
            $this->fail('A document was posted twice');
        } catch (PostedDocumentException $e) {
            $this->assertSame('MSF-'.$id.' is posted already.', $e->getMessage());
        }
        $this->assertSame(1, DB::table('tbl_einvoice')->where('doc_type', 'invoice')->where('doc_id', $id)->count());

        // the permission: role 1 has it, a role needs einvoice_post
        $this->assertTrue(PostingService::canPost($this->admin));
        $other = $this->invoice();
        $clerk = $this->clerk(false);
        $this->assertFalse(PostingService::canPost($clerk));
        try {
            app(PostingService::class)->post('invoice', $other, (int) $clerk->userid);
            $this->fail('A user without the permission posted');
        } catch (PostedDocumentException $e) {
            $this->assertStringContainsString('not allowed', $e->getMessage());
        }
        $poster = $this->clerk(true);
        $this->assertTrue(PostingService::canPost($poster));
        app(PostingService::class)->post('invoice', $other, (int) $poster->userid);
        $this->assertTrue(PostedDocument::isPosted('invoice', $other));
        $this->assertArrayHasKey(Permissions::EINVOICE_POST, Permissions::SPECIAL);

        // out of the register, voided: refused
        foreach ([$this->invoice(null, 'EX'), $this->invoice(null, 'SR', ['voided_at' => now(), 'voided_by' => 1, 'void_reason' => 'x'])] as $refused) {
            try {
                $this->postDoc('invoice', $refused);
                $this->fail('A document outside the register was posted');
            } catch (PostedDocumentException) {
            }
            $this->assertFalse(PostedDocument::isPosted('invoice', $refused));
        }
        $this->assertNotNull(app(PostingService::class)->postError('invoice', $id));
        $this->assertNull(app(PostingService::class)->postError('invoice', $this->invoice()));
    }

    // ---------------------------------------------------------------- the lock

    /** Every write path refuses a posted document — for an administrator (role 1). */
    public function test_a_posted_document_is_final_on_every_path_even_for_an_administrator(): void
    {
        $this->assertSame(1, (int) $this->admin->role);
        $invoice = $this->invoice();
        $bill = $this->bill();
        $salesReturn = $this->salesReturn();
        $purchaseReturn = $this->purchaseReturn();
        [$expense, $line] = $this->expense(5);
        foreach (['invoice' => $invoice, 'bill' => $bill, 'salesreturn' => $salesReturn, 'purchasereturn' => $purchaseReturn, 'expense' => $expense] as $type => $id) {
            $this->postDoc($type, $id);
        }
        $message = 'MSF-'.$invoice.' is posted for e-invoicing and can no longer be changed, deleted or voided. Correct it with a credit note / debit note.';
        $this->assertSame($message, PostedDocument::editError('invoice', $invoice));

        // classic edit pages (opening and saving) go back to the view page
        $this->get('/editinvoice?id='.$invoice)->assertRedirect('/viewinvoice?id='.$invoice);
        $this->post('/editinvoice?id='.$invoice, ['party' => $this->customer])->assertRedirect('/viewinvoice?id='.$invoice);
        $this->get('/editinvoice1?id='.$invoice)->assertRedirect('/viewinvoice1?id='.$invoice);
        $this->get('/editbill?id='.$bill)->assertRedirect('/viewbill?id='.$bill);
        $this->get('/editbillwholesale?id='.$bill)->assertRedirect('/viewbillwholesale?id='.$bill);
        $this->get('/editsalesreturn?id='.$salesReturn)->assertRedirect('/viewsalesreturn?id='.$salesReturn);
        $this->get('/editpurchasereturn?id='.$purchaseReturn)->assertRedirect('/viewpurchasereturn?id='.$purchaseReturn);
        $this->get('/editexpense?id='.$expense)->assertRedirect('/viewexpense?id='.$expense);
        $this->post('/editexpense?id='.$expense, ['saveeditexpense' => 1])->assertRedirect('/viewexpense?id='.$expense);
        $this->get('/editexpense1?id='.$line)->assertRedirect('/viewexpense1?id='.$line);
        $this->post('/viewexpense1?id='.$line, ['saveeditexpense' => 1, 'subtotal' => 1, 'total' => 1])->assertRedirect('/viewexpense1?id='.$line);
        $this->get('/viewexpense1?id='.$line)->assertOk(); // viewing stays allowed
        $this->assertEquals(100, (float) DB::table('tbl_expense')->where('id', $line)->value('subtotal'));

        // classic ajaxdelete (each document case), ajaxvoid, the memo box
        foreach ([LegacyDeleter::INVOICE => $invoice, LegacyDeleter::EXPENSE => $expense, LegacyDeleter::BILL => $bill,
            LegacyDeleter::SALES_RETURN => $salesReturn, LegacyDeleter::PURCHASE_RETURN => $purchaseReturn] as $type => $id) {
            $this->postJson('/ajax/ajaxdelete', ['id' => $id, 'type' => $type, 'void_reason' => 'remove'])
                ->assertStatus(422)->assertJsonFragment(['title' => 'Not deleted !']);
            $this->assertTrue(DB::table(PostedDocument::table(PostedDocument::typeOfLegacy($type)))->where('id', $id)->exists(), 'ajaxdelete type '.$type);
        }
        foreach ([LegacyDeleter::INVOICE => $invoice, LegacyDeleter::BILL => $bill, LegacyDeleter::SALES_RETURN => $salesReturn, LegacyDeleter::PURCHASE_RETURN => $purchaseReturn] as $type => $id) {
            $this->postJson('/ajax/ajaxvoid', ['id' => $id, 'type' => $type, 'void_reason' => 'cancel'])
                ->assertStatus(422)->assertJsonFragment(['message' => PostedDocument::legacyTypeError($type, $id)]);
            $this->assertFalse(VoidedDocument::isVoided(VoidedDocument::TYPES[$type][0], $id), 'ajaxvoid type '.$type);
        }
        $this->post('/ajax/ajaxupdateinvoicememo', ['id' => $invoice, 'memo' => 'changed'])->assertStatus(422);
        $this->assertSame('first memo', DB::table('tbl_invoice')->where('id', $invoice)->value('memo'));

        // LegacyDeleter (the panel's Delete / Void): delete, void and voidNow
        VoidRegister::setReason('remove');
        foreach ([LegacyDeleter::INVOICE => $invoice, LegacyDeleter::EXPENSE => $expense, LegacyDeleter::BILL => $bill] as $type => $id) {
            try {
                app(LegacyDeleter::class)->delete($type, $id, (int) $this->admin->userid);
                $this->fail('A posted document was deleted (type '.$type.')');
            } catch (Halt) {
            }
        }
        VoidRegister::setReason('cancel');
        try {
            app(LegacyDeleter::class)->void(LegacyDeleter::SALES_RETURN, $salesReturn, (int) $this->admin->userid);
            $this->fail('A posted document was voided');
        } catch (Halt) {
        }
        VoidRegister::setReason('cancel');
        try {
            app(LegacyDeleter::class)->voidNow(LegacyDeleter::PURCHASE_RETURN, $purchaseReturn, (int) $this->admin->userid);
            $this->fail('A posted document was voided');
        } catch (PostedDocumentException $e) {
            $this->assertStringContainsString('is posted for e-invoicing', $e->getMessage());
        }
        VoidRegister::setReason(null);
        $this->assertTrue(DB::table('tbl_invoice')->where('id', $invoice)->exists());
        $this->assertTrue(DB::table('tbl_expense_main')->where('id', $expense)->exists());
        $this->assertFalse(VoidedDocument::isVoided('salesreturn', $salesReturn));

        // panel: the edit pages go back; Edit / Void / Delete / Memo are gone (a debit note on it stays allowed)
        $this->panel();
        Livewire::test(EditInvoice::class, ['record' => $invoice])->assertRedirect();
        Livewire::test(EditBill::class, ['record' => $bill])->assertRedirect();
        Livewire::test(EditSalesReturn::class, ['record' => $salesReturn])->assertRedirect();
        Livewire::test(EditPurchaseReturn::class, ['record' => $purchaseReturn])->assertRedirect();
        Livewire::test(EditExpense::class, ['record' => $expense])->assertRedirect();
        Livewire::test(ViewInvoice::class, ['record' => $invoice])
            ->assertActionHidden('edit')->assertActionHidden('void')->assertActionHidden('memo')->assertActionVisible('debitNote');
        Livewire::test(ViewExpense::class, ['record' => $expense])->assertActionHidden('edit');
        Livewire::test(ListInvoices::class)
            ->assertTableActionHidden('edit', Invoice::find($invoice))
            ->assertTableActionHidden('void', Invoice::find($invoice))
            ->assertTableActionHidden('delete', Invoice::find($invoice));
        Livewire::test(ListExpenses::class)
            ->assertTableActionHidden('edit', ExpenseMain::find($expense))
            ->assertTableActionHidden('delete', ExpenseMain::find($expense));

        // the classic lists show POSTED instead of the buttons
        $this->get('/viewinvoices')->assertOk()->assertSee('POSTED');
        $this->get('/viewexpenses')->assertOk()->assertSee('POSTED');

        // the tax-code stamp never rewrites a posted document's lines
        DB::table('tbl_invoice_details')->where('invoice_id', $invoice)->update(['vat_code' => 'ZR']);
        $this->assertSame(0, TaxCodeStamper::stamp('invoice', $invoice));
        $this->assertSame('ZR', DB::table('tbl_invoice_details')->where('invoice_id', $invoice)->value('vat_code'));

        // nothing above changed the posted record
        $this->assertSame(5, DB::table('tbl_einvoice')->whereIn('doc_id', [$invoice, $bill, $salesReturn, $purchaseReturn, $expense])->count());
    }

    public function test_drafts_stay_editable_and_deletable_as_before(): void
    {
        $invoice = $this->invoice();
        $bill = $this->bill();
        [$expense] = $this->expense(5);
        $this->assertNull(PostedDocument::editError('invoice', $invoice));
        $this->assertSame(PostedDocument::DRAFT, PostedDocument::status('invoice', $invoice));

        $this->get('/editinvoice?id='.$invoice)->assertOk();
        $this->get('/editexpense?id='.$expense)->assertOk();
        $this->post('/ajax/ajaxupdateinvoicememo', ['id' => $invoice, 'memo' => 'changed'])->assertOk();
        $this->assertSame('changed', DB::table('tbl_invoice')->where('id', $invoice)->value('memo'));

        $this->panel();
        Livewire::test(ViewInvoice::class, ['record' => $invoice])->assertActionVisible('edit')->assertActionVisible('memo')->assertActionVisible('void');
        Livewire::test(EditInvoice::class, ['record' => $invoice])->assertNoRedirect();
        Livewire::test(EditExpense::class, ['record' => $expense])->assertNoRedirect();
        Livewire::test(EditBill::class, ['record' => $bill])->assertNoRedirect();
        Livewire::test(ListInvoices::class)->assertTableActionVisible('delete', Invoice::find($invoice));

        $this->postJson('/ajax/ajaxdelete', ['id' => $expense, 'type' => LegacyDeleter::EXPENSE, 'void_reason' => 'Draft removed'])->assertOk();
        $this->assertFalse(DB::table('tbl_expense_main')->where('id', $expense)->exists());
        $this->postJson('/ajax/ajaxvoid', ['id' => $bill, 'type' => LegacyDeleter::BILL, 'void_reason' => 'Draft voided'])->assertOk();
        $this->assertTrue(VoidedDocument::isVoided('bill', $bill));
        $this->postJson('/ajax/ajaxdelete', ['id' => $invoice, 'type' => LegacyDeleter::INVOICE, 'void_reason' => 'Draft removed'])->assertOk();
        $this->assertFalse(DB::table('tbl_invoice')->where('id', $invoice)->exists());
    }

    // ---------------------------------------------------------------- the setting

    public function test_the_start_date_is_set_on_the_tax_tab_of_both_uis(): void
    {
        $this->panel();
        Livewire::actingAs($this->admin)->test(GeneralSettings::class)
            ->assertSet('data.einvoice_start_date', fn ($state) => str_starts_with((string) $state, $this->start))
            ->set('data.einvoice_start_date', '2026-03-01')
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('2026-03-01', DB::table('tbl_config')->where('id', 1)->value('einvoice_start_date'));

        $this->post('/generalset', ['save' => 'save', 'company_name' => cfg('company_name'), 'cookie_lifetime' => 24, 'exchange_rate_accuracy' => 4,
            'weight_accuracy' => 3, 'amount_accuracy' => 2, 'print_language' => 'en', 'country' => 'AE', 'emirate' => 'DXB', 'einvoice_start_date' => ''])
            ->assertRedirect('/generalset');
        $this->assertNull(DB::table('tbl_config')->where('id', 1)->value('einvoice_start_date'));
        $this->get('/generalset')->assertOk()->assertSee('E-invoicing start date');

        $this->post('/generalset', ['save' => 'save', 'company_name' => 'x', 'einvoice_start_date' => 'not a date'])
            ->assertRedirect('/generalset#tax')->assertSessionHas('generalset_error', 'einvoice_start_date');
    }
}
