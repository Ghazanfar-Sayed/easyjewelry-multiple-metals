<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\PurchaseReportPartyDetail;
use App\Filament\Pages\Reports\SalesReportPartyDetail;
use App\Filament\Resources\Bills\Pages\ListBills;
use App\Filament\Resources\Bills\Pages\ViewBill;
use App\Filament\Resources\Invoices\Pages\EditInvoice;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\PurchaseReturns\Pages\ListPurchaseReturns;
use App\Filament\Resources\PurchaseReturns\Pages\ViewPurchaseReturn;
use App\Filament\Resources\SalesReturns\Pages\ListSalesReturns;
use App\Filament\Resources\SalesReturns\Pages\ViewSalesReturn;
use App\Models\Bill;
use App\Models\Invoice;
use App\Models\PurchaseReturn;
use App\Models\Role;
use App\Models\SalesReturn;
use App\Models\User;
use App\Services\Deletion\LegacyDeleter;
use App\Services\FafExportService;
use App\Services\SiteConfig;
use App\Services\VatReturnService;
use App\Support\ClosingDate;
use App\Support\DebitNote;
use App\Support\Permissions;
use App\Support\ReturnNote;
use App\Support\VoidedDocument;
use App\Support\VoidRegister;
use Filament\Facades\Filament;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Js;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * FTA plan R1.6: Void (QuickBooks) — an invoice, debit note, sales return, bill or purchase return stays
 * under its number with every amount at zero, marked VOID with the reason; its stock and payments are
 * undone the way a delete undoes them; the register and the audit log keep it; every report counts it
 * zero; it cannot be edited, voided again or deleted; the closing date and a filed VAT period guard it
 * like a delete. Both UIs (classic /ajax/ajaxvoid, the panel's Void action).
 *
 * The first quarter of 2034 is filed; April–June 2034 is open.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FtaVoidDocumentTest.php
 */
class FtaVoidDocumentTest extends TestCase
{
    use InsertsLegacyRows;

    private User $admin;

    private int $customer;

    private int $supplier;

    private int $barcodeItem;

    private int $gramItem;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        DB::table('tbl_config')->where('id', 1)->update(['closing_date' => null]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        app(SiteConfig::class)->refresh();
        ClosingDate::instance()->refresh();

        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);
        $this->row('tbl_vat_return', ['period_from' => '2034-01-01', 'period_to' => '2034-03-31', 'status' => 'filed', 'fta_reference' => 'FTA-2034Q1',
            'filed_on' => '2034-04-20', 'manual_json' => '{}', 'boxes_json' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        ClosingDate::instance()->refreshFiled();

        $this->customer = $this->row('tbl_party', ['party_name' => 'Void Customer', 'type' => 1, 'contact_number' => '0512', 'currency' => 1, 'branch' => 1]);
        $this->supplier = $this->row('tbl_party', ['party_name' => 'Void Supplier', 'type' => 2, 'contact_number' => '0612', 'currency' => 1, 'branch' => 1]);
        $this->barcodeItem = $this->row('tbl_item', ['item_code' => 'VOID-RING', 'description' => 'Ring', 'barcodeable' => 1, 'taxable' => 1, 'standard_purity' => 0.75, 'actual_purity' => 0.75]);
        $this->gramItem = $this->row('tbl_item', ['item_code' => 'VOID-GRAMS', 'description' => 'Loose gold', 'barcodeable' => 2, 'taxable' => 1, 'standard_purity' => 1, 'actual_purity' => 1]);
        $this->row('tbl_item_nonbarcode', ['item_id' => $this->gramItem, 'branch' => 1, 'rem_qty' => 10, 'rem_gweight' => 100, 'rem_pweight' => 100, 'unitmaking' => 5]);
    }

    protected function tearDown(): void
    {
        VoidRegister::setReason(null);
        DB::rollBack();
        app(SiteConfig::class)->refresh();
        ClosingDate::instance()->refresh();
        ClosingDate::instance()->refreshFiled();

        parent::tearDown();
    }

    // ---------------------------------------------------------------- fixtures

    private function grams(): float
    {
        return (float) DB::table('tbl_item_nonbarcode')->where('item_id', $this->gramItem)->where('branch', 1)->value('rem_gweight');
    }

    /** A Fix invoice of a sold barcode and 10 g of loose gold, paid 500, with its VAT. */
    private function invoice(string $date = '2034-04-10', array $extra = []): array
    {
        $id = $this->row('tbl_invoice', $extra + ['invoicetype' => 2, 'invoicetax' => 1, 'date' => $date, 'party' => $this->customer, 'currency' => 1, 'exchangerate' => 1,
            'totalquantity' => 2, 'totalgweight' => 15, 'totalpweight' => 13.75, 'subtotal' => 1000, 'vat' => 50, 'total' => 1050, 'subtotalmaking' => 100, 'totalmaking' => 105,
            'roundoff' => 0, 'branch' => 1, 'invoicerefnumber' => 'VOID-INV']);
        $barcode = $this->row('tbl_item_barcode', ['in_type' => 1, 'in_ref_id' => 0, 'item_id' => $this->barcodeItem, 'barcode' => 'VB'.$id, 'gweight' => 5, 'pweight' => 3.75,
            'branch' => 1, 'available' => 1, 'out_type' => 2, 'out_ref_id' => $id]);
        $this->row('tbl_invoice_details', ['invoice_id' => $id, 'item_id' => $this->barcodeItem, 'item_details_id' => $barcode, 'description' => '', 'quantity' => 1,
            'gweight' => 5, 'pweight' => 3.75, 'subtotal' => 600, 'vat' => 30, 'total' => 630, 'totalmaking' => 60, 'branch' => 1, 'vat_code' => 'SR', 'vat_rate' => 5]);
        $this->row('tbl_invoice_details', ['invoice_id' => $id, 'item_id' => $this->gramItem, 'item_details_id' => 0, 'description' => 'Loose gold 10 g', 'quantity' => 1,
            'gweight' => 10, 'pweight' => 10, 'subtotal' => 400, 'vat' => 20, 'total' => 420, 'totalmaking' => 40, 'branch' => 1, 'vat_code' => 'SR', 'vat_rate' => 5]);
        DB::table('tbl_item_nonbarcode')->where('item_id', $this->gramItem)->where('branch', 1)->decrement('rem_gweight', 10);
        $payment = $this->row('tbl_transaction_currency', ['type' => 1, 'party' => $this->customer, 'amount' => 500, 'currency' => 1, 'method' => 1, 'date' => $date, 'branch' => 1, 'invoiceidpaid' => $id]);

        return [$id, $barcode, $payment];
    }

    private function bill(string $date = '2034-04-11'): array
    {
        $id = $this->row('tbl_bill', ['billtype' => 1, 'billtax' => 1, 'date' => $date, 'party' => $this->supplier, 'currency' => 1, 'exchangerate' => 1,
            'totalgweight' => 10, 'subtotal' => 400, 'vat' => 20, 'total' => 420, 'subtotalmaking' => 400, 'totalmaking' => 420, 'roundoff' => 0, 'branch' => 1, 'billrefnumber' => 'SUP-77']);
        $this->row('tbl_bill_details', ['bill_id' => $id, 'item_id' => $this->gramItem, 'description' => 'Grams bought', 'quantity' => 1, 'gweight' => 10, 'pweight' => 10,
            'subtotal' => 400, 'vat' => 20, 'total' => 420, 'totalmaking' => 400, 'branch' => 1, 'vat_code' => 'SR', 'vat_rate' => 5]);
        DB::table('tbl_item_nonbarcode')->where('item_id', $this->gramItem)->where('branch', 1)->increment('rem_gweight', 10);
        $barcode = $this->row('tbl_item_barcode', ['in_type' => 1, 'in_ref_id' => $id, 'item_id' => $this->barcodeItem, 'barcode' => 'BB'.$id, 'gweight' => 4, 'branch' => 1, 'available' => 0]);
        $this->row('tbl_bill_details', ['bill_id' => $id, 'item_id' => $this->barcodeItem, 'description' => 'Ring bought', 'quantity' => 1, 'gweight' => 4, 'pweight' => 3,
            'subtotal' => 0, 'vat' => 0, 'total' => 0, 'totalmaking' => 0, 'branch' => 1, 'vat_code' => 'SR', 'vat_rate' => 5]);
        $payment = $this->row('tbl_transaction_currency', ['type' => 2, 'party' => $this->supplier, 'amount' => 420, 'currency' => 1, 'method' => 1, 'date' => $date, 'branch' => 1, 'billidpaid' => $id]);

        return [$id, $barcode, $payment];
    }

    private function salesReturn(string $date = '2034-04-12'): array
    {
        $id = $this->row('tbl_sales_return', ['salesreturntype' => 2, 'salesreturntax' => 1, 'date' => $date, 'party' => $this->customer, 'currency' => 1, 'exchangerate' => 1,
            'totalgweight' => 4, 'subtotal' => 200, 'vat' => 10, 'total' => 210, 'subtotalmaking' => 0, 'totalmaking' => 0, 'roundoff' => 0, 'branch' => 1]);
        $this->row('tbl_sales_return_details', ['salesreturn_id' => $id, 'item_id' => $this->gramItem, 'description' => 'Grams back', 'quantity' => 1, 'gweight' => 4, 'pweight' => 4,
            'subtotal' => 200, 'vat' => 10, 'total' => 210, 'branch' => 1, 'vat_code' => 'SR', 'vat_rate' => 5]);
        DB::table('tbl_item_nonbarcode')->where('item_id', $this->gramItem)->where('branch', 1)->increment('rem_gweight', 4);

        return [$id];
    }

    private function purchaseReturn(string $date = '2034-04-13'): array
    {
        $id = $this->row('tbl_purchase_return', ['purchasereturntype' => 1, 'purchasereturntax' => 1, 'date' => $date, 'party' => $this->supplier, 'currency' => 1, 'exchangerate' => 1,
            'totalgweight' => 3, 'subtotal' => 150, 'vat' => 7.5, 'total' => 157.5, 'subtotalmaking' => 150, 'totalmaking' => 157.5, 'roundoff' => 0, 'branch' => 1]);
        $this->row('tbl_purchase_return_details', ['purchasereturn_id' => $id, 'item_id' => $this->gramItem, 'item_details_id' => 0, 'description' => 'Grams to supplier', 'quantity' => 1,
            'gweight' => 3, 'pweight' => 3, 'subtotal' => 150, 'vat' => 7.5, 'total' => 157.5, 'totalmaking' => 150, 'branch' => 1, 'vat_code' => 'SR', 'vat_rate' => 5]);
        DB::table('tbl_item_nonbarcode')->where('item_id', $this->gramItem)->where('branch', 1)->decrement('rem_gweight', 3);

        return [$id];
    }

    private function panel(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    // ---------------------------------------------------------------- tests

    public function test_the_classic_void_keeps_the_invoice_at_zero_and_undoes_stock_and_payments(): void
    {
        [$id, $barcode, $payment] = $this->invoice();
        $gramsBefore = $this->grams();

        // a reason is required
        $this->postJson('/ajax/ajaxvoid', ['id' => $id, 'type' => LegacyDeleter::INVOICE])->assertStatus(422);
        $this->assertNull(DB::table('tbl_invoice')->where('id', $id)->value('voided_at'));

        $this->postJson('/ajax/ajaxvoid', ['id' => $id, 'type' => LegacyDeleter::INVOICE, 'void_reason' => 'Customer cancelled'])->assertOk()->assertJson(['voided' => true]);

        $header = DB::table('tbl_invoice')->where('id', $id)->first();
        $this->assertNotNull($header, 'the number is kept');
        $this->assertSame([0.0, 0.0, 0.0, 0.0, 0.0], [(float) $header->total, (float) $header->vat, (float) $header->subtotal, (float) $header->totalmaking, (float) $header->totalgweight]);
        $this->assertSame(['Customer cancelled', (int) $this->admin->userid], [$header->void_reason, (int) $header->voided_by]);
        $this->assertNotNull($header->voided_at);
        $this->assertSame('VOID-INV', $header->invoicerefnumber);

        // the lines stay with their description, every amount at zero; the barcode line names the piece
        $lines = DB::table('tbl_invoice_details')->where('invoice_id', $id)->orderBy('id')->get();
        $this->assertCount(2, $lines);
        $this->assertSame('VOID-RING (VB'.$id.')', $lines[0]->description);
        $this->assertSame('Loose gold 10 g', $lines[1]->description);
        foreach ($lines as $line) {
            $this->assertSame([0.0, 0.0, 0.0, 0], [(float) $line->total, (float) $line->vat, (float) $line->gweight, (int) $line->item_details_id]);
        }

        // stock back, payment gone
        $this->assertSame(0, (int) DB::table('tbl_item_barcode')->where('id', $barcode)->value('available'));
        $this->assertSame(0, (int) DB::table('tbl_item_barcode')->where('id', $barcode)->value('out_ref_id'));
        $this->assertEqualsWithDelta($gramsBefore + 10, $this->grams(), 0.0001);
        $this->assertFalse(DB::table('tbl_transaction_currency')->where('id', $payment)->exists());

        // the register keeps the number and the amounts as they were; the audit log says Voided
        $void = DB::table('tbl_voided_document')->where('kind', 'invoice')->where('document_id', $id)->first();
        $this->assertSame(['MSF-'.$id, 'Customer cancelled', 1050.0, 50.0], [$void->number, $void->reason, (float) $void->total, (float) $void->vat]);
        $this->assertSame('Void (kept at zero)', VoidRegister::status($void));
        $audit = DB::table('tbl_invoice_audit')->where('invoice_id', $id)->orderByDesc('id')->first();
        $this->assertSame('Voided', $audit->action);
        $this->assertStringContainsString('Invoice voided: Customer cancelled', $audit->summary);
        $this->assertSame(1050.0, (float) str_replace(',', '', (string) json_decode($audit->previous_json, true)['total']), 'the audit keeps it as it was');

        // voided once: not again, not deleted
        $this->postJson('/ajax/ajaxvoid', ['id' => $id, 'type' => LegacyDeleter::INVOICE, 'void_reason' => 'again'])->assertStatus(422);
        $this->postJson('/ajax/ajaxdelete', ['id' => $id, 'type' => LegacyDeleter::INVOICE, 'void_reason' => 'remove'])->assertStatus(422);
        $this->assertTrue(DB::table('tbl_invoice')->where('id', $id)->exists());
    }

    public function test_a_voided_document_counts_zero_in_the_reports(): void
    {
        [$keep] = $this->invoice('2034-05-02');
        [$void] = $this->invoice('2034-05-03');
        [$bill] = $this->bill('2034-05-04');

        $service = app(VatReturnService::class);
        $before = $service->compute('2034-04-01', '2034-06-30');

        VoidRegister::setReason('Entered twice');
        app(LegacyDeleter::class)->voidNow(LegacyDeleter::INVOICE, $void, $this->admin->userid);
        VoidRegister::setReason('Wrong supplier');
        app(LegacyDeleter::class)->voidNow(LegacyDeleter::BILL, $bill, $this->admin->userid);

        // VAT return: the voided invoice and bill are left out, the kept invoice stays
        $after = $service->compute('2034-04-01', '2034-06-30');
        $this->assertEqualsWithDelta($before['due'] - 50, $after['due'], 0.01);
        $this->assertEqualsWithDelta($before['recoverable'] - 20, $after['recoverable'], 0.01);
        $documents = collect($after['lines'])->flatten(1)->pluck('id', 'document')->all();
        $this->assertArrayHasKey('Invoice #'.$keep, $documents);
        $this->assertArrayNotHasKey('Invoice #'.$void, $documents);
        $this->assertArrayNotHasKey('Bill #'.$bill, $documents);

        // FTA Audit File: no supply line of the voided invoice
        $faf = app(FafExportService::class)->build('2034-04-01', '2034-06-30');
        $numbers = array_column($faf['supplies'] ?? [], 'InvoiceNo');
        $this->assertNotContains('MSF-'.$void, $numbers);

        // what the customer owes and every sales total: zero for the voided invoice
        $this->assertSame(0.0, (float) DB::table('tbl_invoice')->where('id', $void)->sum('total'));
        $this->assertSame(0.0, (float) DB::table('tbl_invoice_details')->where('invoice_id', $void)->sum('subtotal'));
        $this->assertSame(0, DB::table('tbl_transaction_currency')->where('invoiceidpaid', $void)->count());
        $this->assertSame(0.0, (float) DB::table('tbl_bill')->where('id', $bill)->value('total'));
    }

    public function test_every_kind_is_voided_from_the_panel_with_its_stock_undone(): void
    {
        $this->panel();
        [$invoice, $barcode] = $this->invoice();
        [$bill, $billBarcode, $billPayment] = $this->bill();
        [$salesReturn] = $this->salesReturn();
        [$purchaseReturn] = $this->purchaseReturn();
        $grams = $this->grams();

        Livewire::test(ListInvoices::class)->callTableAction('void', Invoice::find($invoice), data: ['void_reason' => ''])
            ->assertHasTableActionErrors(['void_reason' => 'required']);
        $this->assertFalse(VoidedDocument::isVoided('invoice', $invoice));

        Livewire::test(ListInvoices::class)->callTableAction('void', Invoice::find($invoice), data: ['void_reason' => 'Wrong customer'])->assertHasNoTableActionErrors();
        Livewire::test(ListBills::class)->callTableAction('void', Bill::find($bill), data: ['void_reason' => 'Supplier cancelled'])->assertHasNoTableActionErrors();
        Livewire::test(ListSalesReturns::class)->callTableAction('void', SalesReturn::find($salesReturn), data: ['void_reason' => 'Return refused'])->assertHasNoTableActionErrors();
        Livewire::test(ListPurchaseReturns::class)->callTableAction('void', PurchaseReturn::find($purchaseReturn), data: ['void_reason' => 'Goods kept'])->assertHasNoTableActionErrors();

        foreach (['invoice' => $invoice, 'bill' => $bill, 'salesreturn' => $salesReturn, 'purchasereturn' => $purchaseReturn] as $kind => $id) {
            $this->assertTrue(VoidedDocument::isVoided($kind, $id), $kind.' voided');
            $table = VoidedDocument::TYPES[VoidedDocument::typeOf($kind)][1];
            $this->assertSame(0.0, (float) DB::table($table)->where('id', $id)->value('total'), $kind.' at zero');
            $this->assertTrue(DB::table('tbl_voided_document')->where('kind', $kind)->where('document_id', $id)->exists(), $kind.' in the register');
        }
        $this->assertSame(['MPU-'.$bill, 'MSRF-'.$salesReturn, 'MPRU-'.$purchaseReturn], [
            DB::table('tbl_voided_document')->where('kind', 'bill')->where('document_id', $bill)->value('number'),
            DB::table('tbl_voided_document')->where('kind', 'salesreturn')->where('document_id', $salesReturn)->value('number'),
            DB::table('tbl_voided_document')->where('kind', 'purchasereturn')->where('document_id', $purchaseReturn)->value('number'),
        ]);
        $this->assertSame('Voided', DB::table('tbl_bill_audit')->where('bill_id', $bill)->orderByDesc('id')->value('action'));

        // stock: invoice +10 g, bill -10 g (its barcode removed), sales return -4 g, purchase return +3 g
        $this->assertEqualsWithDelta($grams + 10 - 10 - 4 + 3, $this->grams(), 0.0001);
        $this->assertSame(0, (int) DB::table('tbl_item_barcode')->where('id', $barcode)->value('available'));
        $this->assertFalse(DB::table('tbl_item_barcode')->where('id', $billBarcode)->exists());
        $this->assertFalse(DB::table('tbl_transaction_currency')->where('id', $billPayment)->exists());

        // the list hides Edit, Void and Delete of a voided row
        Livewire::test(ListInvoices::class)
            ->assertTableActionHidden('void', Invoice::find($invoice))
            ->assertTableActionHidden('delete', Invoice::find($invoice))
            ->assertTableActionHidden('edit', Invoice::find($invoice));

        // every view page and print says VOID (panel and classic)
        Livewire::test(ViewBill::class, ['record' => $bill])->assertSee('Supplier cancelled')->assertActionHidden('void')->assertActionHidden('edit');
        Livewire::test(ViewSalesReturn::class, ['record' => $salesReturn])->assertSee('Return refused')->assertActionHidden('void')->assertActionHidden('edit');
        Livewire::test(ViewPurchaseReturn::class, ['record' => $purchaseReturn])->assertSee('Goods kept')->assertActionHidden('void')->assertActionHidden('edit');
        $this->get('/viewsalesreturn?id='.$salesReturn)->assertOk()->assertSee('Return refused');
        $this->get('/viewpurchasereturn?id='.$purchaseReturn)->assertOk()->assertSee('Goods kept');
        $this->get('/admin/print/credit-note/'.$salesReturn)->assertOk()->assertSee('ej-void-stamp', false);
        $this->get('/admin/print/debit-note/'.$purchaseReturn)->assertOk()->assertSee('ej-void-stamp', false);
        $this->get('/editsalesreturn?id='.$salesReturn)->assertRedirect('/viewsalesreturn?id='.$salesReturn);
        $this->get('/editpurchasereturn?id='.$purchaseReturn)->assertRedirect('/viewpurchasereturn?id='.$purchaseReturn);
        $this->get('/viewbills')->assertOk()->assertSee('Supplier cancelled');
        $this->get('/viewsalesreturns')->assertOk()->assertSee('Return refused');
        $this->get('/viewpurchasereturns')->assertOk()->assertSee('Goods kept');
    }

    public function test_a_debit_note_is_voided_under_its_own_number(): void
    {
        [$invoice] = $this->invoice();
        $note = $this->row('tbl_invoice', ['invoicetype' => 2, 'invoicetax' => 1, 'date' => '2034-04-20', 'party' => $this->customer, 'currency' => 1, 'exchangerate' => 1,
            'subtotal' => 100, 'vat' => 5, 'total' => 105, 'subtotalmaking' => 100, 'totalmaking' => 105, 'roundoff' => 0, 'branch' => 1,
            'debit_note_of' => $invoice, 'debit_note_reason' => 'Price agreed later']);
        $this->row('tbl_invoice_details', ['invoice_id' => $note, 'item_id' => 0, 'description' => 'Extra charge', 'subtotal' => 100, 'totalmaking' => 100, 'vat' => 5, 'total' => 105, 'branch' => 1, 'vat_code' => 'SR']);

        // the panel's Void window names the kind of document: a debit note on the invoice list is not "this invoice"
        $this->panel();
        Livewire::test(ListInvoices::class)->mountTableAction('void', Invoice::find($note))
            ->assertMountedActionModalSee('Void this debit note?')->assertMountedActionModalDontSee('Void this invoice?');
        Livewire::test(ListInvoices::class)->mountTableAction('void', Invoice::find($invoice))->assertMountedActionModalSee('Void this invoice?');
        Livewire::test(ViewInvoice::class, ['record' => $note])->mountAction('void')->assertMountedActionModalSee('Void this debit note?');

        $this->postJson('/ajax/ajaxvoid', ['id' => $note, 'type' => LegacyDeleter::INVOICE, 'void_reason' => 'Issued in error'])->assertOk();
        $this->assertSame('MSDN-'.$note, DB::table('tbl_voided_document')->where('kind', 'invoice')->where('document_id', $note)->value('number'));
        $this->assertSame('Extra charge', DB::table('tbl_invoice_details')->where('invoice_id', $note)->value('description'));

        // a voided invoice takes no debit note and no sales return
        $this->postJson('/ajax/ajaxvoid', ['id' => $invoice, 'type' => LegacyDeleter::INVOICE, 'void_reason' => 'Cancelled'])->assertOk();
        $this->assertStringContainsString('voided', (string) DebitNote::originalError(DB::table('tbl_invoice')->where('id', $invoice)->first()));
        $this->assertStringContainsString('voided', (string) ReturnNote::salesReturnError(['original_invoice_id' => $invoice], $this->customer));
    }

    public function test_a_voided_document_shows_void_and_cannot_be_edited_in_either_ui(): void
    {
        [$invoice] = $this->invoice();
        [$bill] = $this->bill();
        VoidRegister::setReason('Duplicate');
        app(LegacyDeleter::class)->voidNow(LegacyDeleter::INVOICE, $invoice, $this->admin->userid);
        VoidRegister::setReason('Duplicate bill');
        app(LegacyDeleter::class)->voidNow(LegacyDeleter::BILL, $bill, $this->admin->userid);

        // classic: the view page and the print say VOID; the edit pages send the user to the view page
        $this->get('/viewinvoice?id='.$invoice)->assertOk()->assertSee('VOID')->assertSee('Duplicate');
        $this->get('/admin/print/invoice/'.$invoice)->assertOk()->assertSee('ej-void-stamp', false)->assertSee('Duplicate');
        $this->get('/admin/print/bill/'.$bill)->assertOk()->assertSee('ej-void-stamp', false);
        $this->get('/viewbill?id='.$bill)->assertOk()->assertSee('Duplicate bill');
        $this->get('/editinvoice?id='.$invoice)->assertRedirect('/viewinvoice?id='.$invoice);
        $this->post('/editinvoice?id='.$invoice, ['party' => $this->customer])->assertRedirect('/viewinvoice?id='.$invoice);
        $this->get('/editbill?id='.$bill)->assertRedirect('/viewbill?id='.$bill);
        $this->get('/viewinvoices')->assertOk()->assertSee('VOID');

        // panel: the view page says VOID, Edit / Void / Debit note are gone, the edit page goes back
        $this->panel();
        Livewire::test(ViewInvoice::class, ['record' => $invoice])->assertSee('VOID')->assertSee('Duplicate')
            ->assertActionHidden('edit')->assertActionHidden('void')->assertActionHidden('debitNote');
        Livewire::test(EditInvoice::class, ['record' => $invoice])->assertRedirect();
    }

    public function test_the_closing_date_and_a_filed_period_guard_a_void_like_a_delete(): void
    {
        [$filed] = $this->invoice('2034-02-10');

        // a filed VAT period: refused in both UIs, with no password to ask
        $this->postJson('/ajax/ajaxvoid', ['id' => $filed, 'type' => LegacyDeleter::INVOICE, 'void_reason' => 'late'])
            ->assertStatus(423)->assertJson(['closing' => true, 'passwordSet' => false]);
        VoidRegister::setReason('late');
        try {
            app(LegacyDeleter::class)->void(LegacyDeleter::INVOICE, $filed, $this->admin->userid);
            $this->fail('A document of a filed period was voided');
        } catch (Halt) {
        }
        $this->assertFalse(VoidedDocument::isVoided('invoice', $filed));

        // past the closing date (the yearly closing day last passed): only with the closing-date password
        $closingDay = ClosingDate::lastPassed('01-01');
        ClosingDate::instance()->saveSettings('01/01', 'void-secret');
        ClosingDate::instance()->refresh();
        [$closed] = $this->invoice(date('Y-m-d', strtotime($closingDay.' -10 days')));
        $this->postJson('/ajax/ajaxvoid', ['id' => $closed, 'type' => LegacyDeleter::INVOICE, 'void_reason' => 'x'])->assertStatus(423)->assertJson(['passwordSet' => true]);
        $this->assertFalse(VoidedDocument::isVoided('invoice', $closed));
        $this->postJson('/ajax/ajaxvoid', ['id' => $closed, 'type' => LegacyDeleter::INVOICE, 'void_reason' => 'x', 'closing_password' => 'void-secret'])->assertOk();
        $this->assertTrue(VoidedDocument::isVoided('invoice', $closed));
    }

    // ---------------------------------------------------------------- 2026-11-18: Delete for admins, reports

    /** A clerk who may view and delete the four documents (and so void them) but is no administrator. */
    private function clerk(): User
    {
        $role = Role::create(['name' => 'Void clerk', 'allowedurls' => 'viewinvoices.php,viewbills.php,viewsalesreturns.php,viewpurchasereturns.php']);
        DB::table('tbl_role_permission')->insert(['role_id' => $role->id, 'permission' => Permissions::ALL_USERS]); // sees the admin's documents
        foreach (['invoice', 'bill', 'sales_return', 'purchase_return'] as $group) {
            foreach (['view', 'delete'] as $action) {
                DB::table('tbl_role_permission')->insert(['role_id' => $role->id, 'permission' => $group.'.'.$action]);
            }
        }

        return User::create([
            'username' => 'void.clerk', 'useremail' => 'void.clerk@example.com', 'password' => Hash::make('secret'),
            'role' => $role->id, 'branch' => 0, 'deleted' => 0, 'last_activity' => now(),
            'ipv4' => '', 'info' => '', 'notes' => '', 'color' => '', 'dppicid' => 0,
        ]);
    }

    public function test_only_an_administrator_deletes_a_numbered_document_others_void_it(): void
    {
        [$invoice] = $this->invoice();
        [$bill] = $this->bill();
        [$salesReturn] = $this->salesReturn();
        [$purchaseReturn] = $this->purchaseReturn();
        $clerk = $this->clerk();
        $this->actingAs($clerk);

        // classic: the Delete button is disabled with the reason, Void is there; the server refuses Delete
        $this->get('/viewinvoices')->assertOk()->assertSee(VoidedDocument::ADMIN_ONLY_DELETE)->assertSee('btnvoid', false)
            ->assertDontSee('btn btn-danger btndeleteviewinvoice', false);
        $this->get('/viewbills')->assertOk()->assertSee(VoidedDocument::ADMIN_ONLY_DELETE);
        foreach ([LegacyDeleter::INVOICE => $invoice, LegacyDeleter::BILL => $bill, LegacyDeleter::SALES_RETURN => $salesReturn, LegacyDeleter::PURCHASE_RETURN => $purchaseReturn] as $type => $id) {
            $this->postJson('/ajax/ajaxdelete', ['id' => $id, 'type' => $type, 'void_reason' => 'remove it'])
                ->assertStatus(403)->assertJson(['message' => VoidedDocument::ADMIN_ONLY_DELETE.'.']);
            $this->assertTrue(DB::table(VoidedDocument::TYPES[$type][1])->where('id', $id)->exists(), 'type '.$type.' kept');
        }

        // LegacyDeleter refuses too (delete() and the kind's own method)
        VoidRegister::setReason('remove it');
        foreach ([fn () => app(LegacyDeleter::class)->delete(LegacyDeleter::INVOICE, $invoice, $clerk->userid),
            fn () => app(LegacyDeleter::class)->deleteBill($bill, $clerk->userid)] as $call) {
            try {
                $call();
                $this->fail('A non-administrator deleted a numbered document');
            } catch (Halt) {
            }
        }
        $this->assertTrue(DB::table('tbl_invoice')->where('id', $invoice)->exists());
        $this->assertTrue(DB::table('tbl_bill')->where('id', $bill)->exists());
        VoidRegister::setReason(null);

        // panel: Delete disabled with the tooltip, Void still works
        $this->panel();
        Livewire::test(ListInvoices::class)
            ->assertTableActionDisabled('delete', Invoice::find($invoice))
            ->assertTableActionVisible('void', Invoice::find($invoice))
            ->callTableAction('delete', Invoice::find($invoice), data: ['void_reason' => 'remove it']);
        $this->assertTrue(DB::table('tbl_invoice')->where('id', $invoice)->exists(), 'a disabled panel Delete does nothing');
        Livewire::test(ListBills::class)->assertTableActionDisabled('delete', Bill::find($bill));
        Livewire::test(ListSalesReturns::class)->assertTableActionDisabled('delete', SalesReturn::find($salesReturn));
        Livewire::test(ListPurchaseReturns::class)->assertTableActionDisabled('delete', PurchaseReturn::find($purchaseReturn));

        Livewire::test(ListBills::class)->callTableAction('void', Bill::find($bill), data: ['void_reason' => 'Clerk voids'])->assertHasNoTableActionErrors();
        $this->assertTrue(VoidedDocument::isVoided('bill', $bill));
        $this->postJson('/ajax/ajaxvoid', ['id' => $invoice, 'type' => LegacyDeleter::INVOICE, 'void_reason' => 'Clerk voids'])->assertOk();
        $this->assertTrue(VoidedDocument::isVoided('invoice', $invoice));

        // other deletes are not concerned
        $this->assertTrue(VoidedDocument::canDelete(LegacyDeleter::JOURNAL));
        $this->assertTrue(VoidedDocument::canDelete(5));
    }

    /**
     * 2026-11-18: the classic VIEW page of each document has Void too (partials/void-actions with
     * onViewPage, ejVoid → POST /ajax/ajaxvoid → reload), for a user with the list's delete permission,
     * gone once voided (the VOID banner shows); a view page has no Delete.
     */
    public function test_each_classic_view_page_voids_its_document(): void
    {
        [$invoice] = $this->invoice();
        $note = $this->row('tbl_invoice', ['invoicetype' => 2, 'invoicetax' => 1, 'date' => '2034-04-20', 'party' => $this->customer, 'currency' => 1, 'exchangerate' => 1,
            'subtotal' => 100, 'vat' => 5, 'total' => 105, 'subtotalmaking' => 100, 'totalmaking' => 105, 'roundoff' => 0, 'branch' => 1,
            'debit_note_of' => $invoice, 'debit_note_reason' => 'Price agreed later']);
        [$bill] = $this->bill();
        [$wholesale] = $this->bill('2034-04-14');
        [$salesReturn] = $this->salesReturn();
        [$purchaseReturn] = $this->purchaseReturn();

        $pages = [
            ['/viewinvoice?id='.$invoice, LegacyDeleter::INVOICE, $invoice, 'invoice'],
            ['/viewinvoice?id='.$note, LegacyDeleter::INVOICE, $note, 'debit note'],
            ['/viewbill?id='.$bill, LegacyDeleter::BILL, $bill, 'bill'],
            ['/viewbillwholesale?id='.$wholesale, LegacyDeleter::BILL, $wholesale, 'bill'],
            ['/viewsalesreturn?id='.$salesReturn, LegacyDeleter::SALES_RETURN, $salesReturn, 'sales return'],
            ['/viewpurchasereturn?id='.$purchaseReturn, LegacyDeleter::PURCHASE_RETURN, $purchaseReturn, 'purchase return'],
        ];
        $button = fn (int $type, int $id, string $noun): string => 'onclick="ejVoid('.$type.', '.$id.', '.Js::from($noun)->toHtml().')"';

        // a user who may view but not delete sees no Void (ajaxvoid would refuse them)
        $this->actingAs($this->viewPagesUser('view.clerk', ['view']));
        foreach ($pages as [$url, $type, $id]) {
            $this->get($url)->assertOk()->assertDontSee('ejVoid('.$type.', '.$id.',', false);
        }

        // a user with the delete permission (no administrator) voids from each view page
        $this->actingAs($this->viewPagesUser('void.viewer', ['view', 'delete']));
        foreach ($pages as [$url, $type, $id, $noun]) {
            $this->get($url)->assertOk()->assertSee($button($type, $id, $noun), false)
                ->assertDontSee('btndeleteview', false); // no Delete on a view page
            $this->postJson('/ajax/ajaxvoid', ['id' => $id, 'type' => $type, 'void_reason' => 'Voided from '.$url])->assertOk()->assertJson(['voided' => true]);
            // the reload: the VOID banner with the reason, no Void any more
            $this->get($url)->assertOk()->assertSee('Voided from '.$url)->assertDontSee('ejVoid('.$type.', '.$id.',', false);
        }
        $this->assertTrue(VoidedDocument::isVoided('invoice', $note));
        $this->assertTrue(VoidedDocument::isVoided('purchasereturn', $purchaseReturn));

        // the variant view of an invoice (viewinvoice1) has it too
        [$other] = $this->invoice('2034-04-21');
        $this->actingAs($this->admin);
        $this->get('/viewinvoice1?id='.$other)->assertOk()->assertSee($button(LegacyDeleter::INVOICE, $other, 'invoice'), false);

        // a document of a filed VAT period: the view page offers Void, the server refuses with no password
        [$filed] = $this->invoice('2034-02-10');
        $this->get('/viewinvoice?id='.$filed)->assertOk()->assertSee($button(LegacyDeleter::INVOICE, $filed, 'invoice'), false);
        $this->postJson('/ajax/ajaxvoid', ['id' => $filed, 'type' => LegacyDeleter::INVOICE, 'void_reason' => 'late'])
            ->assertStatus(423)->assertJson(['closing' => true, 'passwordSet' => false]);
        $this->assertFalse(VoidedDocument::isVoided('invoice', $filed));
    }

    /** A user (no administrator) who opens the four lists and view pages with these permissions of each document. */
    private function viewPagesUser(string $name, array $actions): User
    {
        $role = Role::create(['name' => $name, 'allowedurls' => 'viewinvoices.php,viewinvoice.php,viewinvoice1.php,viewbills.php,viewbill.php,viewbillwholesale.php,'
            .'viewsalesreturns.php,viewsalesreturn.php,viewpurchasereturns.php,viewpurchasereturn.php']);
        DB::table('tbl_role_permission')->insert(['role_id' => $role->id, 'permission' => Permissions::ALL_USERS]);
        foreach (['invoice', 'bill', 'sales_return', 'purchase_return'] as $group) {
            foreach ($actions as $action) {
                DB::table('tbl_role_permission')->insert(['role_id' => $role->id, 'permission' => $group.'.'.$action]);
            }
        }

        return User::create(['username' => $name, 'useremail' => $name.'@example.com', 'password' => Hash::make('secret'),
            'role' => $role->id, 'branch' => 0, 'deleted' => 0, 'last_activity' => now(), 'ipv4' => '', 'info' => '', 'notes' => '', 'color' => '', 'dppicid' => 0]);
    }

    public function test_an_administrator_still_deletes_in_both_uis(): void
    {
        [$invoice] = $this->invoice();
        [$bill] = $this->bill();

        $this->get('/viewinvoices')->assertOk()->assertSee('btndeleteviewinvoice', false)->assertDontSee(VoidedDocument::ADMIN_ONLY_DELETE);
        $this->postJson('/ajax/ajaxdelete', ['id' => $invoice, 'type' => LegacyDeleter::INVOICE, 'void_reason' => 'Never issued'])->assertOk();
        $this->assertFalse(DB::table('tbl_invoice')->where('id', $invoice)->exists());
        $this->assertSame('Never issued', DB::table('tbl_voided_document')->where('kind', 'invoice')->where('document_id', $invoice)->value('reason'));

        $this->panel();
        Livewire::test(ListBills::class)
            ->assertTableActionEnabled('delete', Bill::find($bill))
            ->callTableAction('delete', Bill::find($bill), data: ['void_reason' => 'Entered by mistake'])->assertHasNoTableActionErrors();
        $this->assertFalse(DB::table('tbl_bill')->where('id', $bill)->exists());
    }

    public function test_a_voided_document_is_left_out_of_the_sales_and_purchase_reports_but_stays_on_its_list(): void
    {
        [$keep] = $this->invoice('2034-05-02');
        [$void] = $this->invoice('2034-05-03');
        [$keepBill] = $this->bill('2034-05-04');
        [$voidBill] = $this->bill('2034-05-05');
        VoidRegister::setReason('Entered twice');
        app(LegacyDeleter::class)->voidNow(LegacyDeleter::INVOICE, $void, $this->admin->userid);
        VoidRegister::setReason('Wrong supplier');
        app(LegacyDeleter::class)->voidNow(LegacyDeleter::BILL, $voidBill, $this->admin->userid);

        $range = ['fromdate' => '01/05/2034', 'todate' => '31/05/2034'];

        // classic Sales / Purchase Report party detail
        $sales = collect($this->get('/salesreportbypartydetail?'.http_build_query(['id' => $this->customer] + $range))->assertOk()->viewData('rows'))
            ->map(fn ($row) => (int) $row['rowinvoice']->id)->all();
        $this->assertContains($keep, $sales);
        $this->assertNotContains($void, $sales);
        $purchases = collect($this->get('/purchasereportbypartydetail?'.http_build_query(['id' => $this->supplier] + $range))->assertOk()->viewData('rows'))
            ->map(fn ($row) => (int) $row['rowbill']->id)->all();
        $this->assertContains($keepBill, $purchases);
        $this->assertNotContains($voidBill, $purchases);

        // panel: the same detail pages
        $this->panel();
        $panelSales = array_column(Livewire::withQueryParams(['id' => $this->customer] + $range)->test(SalesReportPartyDetail::class)->instance()->rows(), '_invoice');
        $this->assertContains($keep, $panelSales);
        $this->assertNotContains($void, $panelSales);
        $panelPurchases = array_column(Livewire::withQueryParams(['id' => $this->supplier] + $range)->test(PurchaseReportPartyDetail::class)->instance()->rows(), '_bill');
        $this->assertContains($keepBill, $panelPurchases);
        $this->assertNotContains($voidBill, $panelPurchases);

        // the list pages keep it, with its VOID badge (classic and panel)
        $this->get('/viewinvoices')->assertOk()->assertSee('Entered twice')->assertSee('>VOID<', false);
        $this->get('/viewbills')->assertOk()->assertSee('Wrong supplier');
        Livewire::test(ListInvoices::class)->assertCanSeeTableRecords([Invoice::find($void), Invoice::find($keep)])->assertSee('VOID');
        Livewire::test(ListBills::class)->assertCanSeeTableRecords([Bill::find($voidBill)]);
    }
}
