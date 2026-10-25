<?php

namespace Tests\Feature\GoldLedger;

use App\Filament\Resources\FixMetals\Pages\CreateFixMetal;
use App\Filament\Resources\Invoices\Support\InvoiceSaver;
use App\Filament\Support\InvoiceMath;
use App\Models\User;
use App\Services\Deletion\LegacyDeleter;
use App\Support\GoldLedger\Dec;
use App\Support\GoldLedger\EventKind;
use App\Support\GoldLedger\ItemMetal;
use App\Support\GoldLedger\Ledger;
use App\Support\GoldLedger\LedgerRefusedException;
use App\Support\GoldLedger\SourceType;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/**
 * The panel side of the gold ledger hooks (README "Gold ledger"): a document saved through a Filament
 * writer / page is posted, a document a live ledger refuses leaves nothing behind (and the page shows
 * the refusal through App\Filament\Support\ReportsLedgerRefusal), and LegacyDeleter reverses the
 * posting of what it deletes or halts with a notification when the ledger refuses the delete.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/GoldLedger/FilamentHooksTest.php
 */
class FilamentHooksTest extends GoldLedgerTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::query()->where('role', 1)->firstOrFail());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    // ------------------------------------------------------------------ fixings (Livewire)

    public function test_a_fixing_saved_in_the_panel_is_posted(): void
    {
        $ref = 'LEDGER-HOOK-'.uniqid();

        $this->createFixing(0, 5, 1000, $ref)->assertHasNoFormErrors();

        $id = (int) DB::table('tbl_fix_metal')->where('fixingrefnumber', $ref)->value('id');
        $this->assertGreaterThan(0, $id, 'the fixing was saved');
        $this->assertNotNull($this->currentPosting(SourceType::FIXING, $id), 'the fixing was posted');
        $this->assertSame('5.000', $this->pricedOnHand());
        $this->assertSame('5.000', $this->obligationBalance($this->party));
    }

    public function test_a_fixing_the_live_ledger_refuses_is_not_saved_and_the_page_keeps_its_data(): void
    {
        $this->goLive();
        $ref = 'LEDGER-REFUSED-'.uniqid();

        // a sell fixing with no priced gold on hand
        $this->createFixing(1, 5, 1000, $ref)
            ->assertHasNoFormErrors()
            ->assertNotified('Not enough priced gold')
            ->assertSchemaStateSet(['fixingrefnumber' => $ref, 'pweight' => 5]);

        $this->assertFalse(DB::table('tbl_fix_metal')->where('fixingrefnumber', $ref)->exists(), 'nothing of the fixing is saved');
        $this->assertSame(0, DB::table('tbl_ledger_document')->where('source_type', SourceType::FIXING)->count());
    }

    // ------------------------------------------------------------------ invoices (InvoiceSaver)

    public function test_an_invoice_saved_by_the_invoice_saver_is_posted_and_its_delete_reverses_it(): void
    {
        $bar = $this->item(2, ItemMetal::GOLD, 1.0, '24');
        $this->sync(SourceType::BILL, $this->bill(date('Y-m-d'), [[$bar, 100, 100, 10000, 0]]));

        $invoice = InvoiceSaver::create($this->invoiceData($bar, 40, 4800), InvoiceMath::RETAIL);

        $sale = $this->events(EventKind::FIX_SALE, SourceType::INVOICE, $invoice);
        $this->assertCount(1, $sale);
        $this->assertMoney(4800, $sale[0]->revenue);
        $this->assertMoney(4000, $sale[0]->cost);
        $this->assertSame('60.000', $this->pricedOnHand());

        app(LegacyDeleter::class)->delete(LegacyDeleter::INVOICE, $invoice, 0);

        $this->assertFalse(DB::table('tbl_invoice')->where('id', $invoice)->exists());
        $this->assertSame(0, DB::table('tbl_ledger_event')->where('source_type', SourceType::INVOICE)->where('source_id', $invoice)
            ->where('status', Ledger::ACTIVE)->count(), 'no active ledger event is left for the deleted invoice');
        $this->assertNull($this->currentPosting(SourceType::INVOICE, $invoice));
        $this->assertSame('100.000', $this->pricedOnHand(), 'the gold it took is back on hand');
    }

    public function test_an_invoice_the_live_ledger_refuses_leaves_nothing_behind(): void
    {
        $bar = $this->item(2, ItemMetal::GOLD, 1.0, '24');
        $this->goLive();
        $number = $this->nextInvoiceNumber();
        $details = DB::table('tbl_invoice_details')->count();

        try {
            InvoiceSaver::create($this->invoiceData($bar, 5, 600), InvoiceMath::RETAIL);
            $this->fail('the ledger should have refused the invoice');
        } catch (LedgerRefusedException $e) {
            $this->assertSame('Not enough priced gold', $e->title);
        }

        $this->assertFalse(DB::table('tbl_invoice')->where('id', $number)->exists(), 'no invoice row');
        $this->assertSame($details, DB::table('tbl_invoice_details')->count(), 'no invoice lines');
        $this->assertSame($number, InvoiceSaver::nextNumber($this->branch), 'the invoice number is not used up');
    }

    // ------------------------------------------------------------------ LegacyDeleter

    public function test_a_delete_the_live_ledger_refuses_halts_with_a_notification_and_keeps_the_document(): void
    {
        $bar = $this->item(2, ItemMetal::GOLD, 1.0, '24');
        $this->sync(SourceType::BILL, $bill = $this->bill(date('Y-m-d'), [[$bar, 10, 10, 1000, 0]]));
        $this->sync(SourceType::INVOICE, $this->invoice(date('Y-m-d'), [[$bar, 5, 5, 600, 0]]));
        $this->goLive();

        try {
            app(LegacyDeleter::class)->delete(LegacyDeleter::BILL, $bill, 0);
            $this->fail('the delete should have been refused');
        } catch (Halt $e) {
            $this->assertTrue($e->shouldRollbackDatabaseTransaction());
        }

        Notification::assertNotified('Priced gold already used');
        $this->assertTrue(DB::table('tbl_bill')->where('id', $bill)->exists(), 'the bill is kept');
        $this->assertSame(1, DB::table('tbl_bill_details')->where('bill_id', $bill)->count(), 'with its lines');
        $this->assertNotNull($this->currentPosting(SourceType::BILL, $bill));
    }

    public function test_deleting_a_hedge_fixing_reposts_its_invoice(): void
    {
        $chain = $this->item();
        $this->sync(SourceType::BILL, $this->bill(date('Y-m-d'), [[$chain, 100, 91.6, 9160, 0]]));
        $invoice = $this->invoice(date('Y-m-d'), [[$chain, 50, 45.8, 4800, 200]], hedge: 1);
        $fixing = $this->fixing(date('Y-m-d'), 0, 45.8, 4800, invoiceId: $invoice);
        $this->sync(SourceType::INVOICE, $invoice);
        $this->assertSame([], $this->events(EventKind::FIX_SALE, SourceType::INVOICE, $invoice), 'a hedged sale realises no gold');

        app(LegacyDeleter::class)->delete(LegacyDeleter::FIX_METAL, $fixing, 0);

        $this->assertCount(1, $this->events(EventKind::FIX_SALE, SourceType::INVOICE, $invoice), 'without its hedge the invoice is a priced sale');
        $this->assertSame('0.000', $this->obligationBalance($this->party));
    }

    // ------------------------------------------------------------------ helpers

    private function createFixing(int $type, float $pweight, float $amount, string $ref)
    {
        return Livewire::test(CreateFixMetal::class)
            ->fillForm([
                'branch' => $this->branch,
                'type' => $type,
                'fixingrefnumber' => $ref,
                'metalozrate' => 2000,
                'date' => date('Y-m-d'),
                'party' => $this->party,
                'currency' => 1,
                'exchangerate' => 1,
                'pweight' => $pweight,
                'amount' => $amount,
            ])
            ->call('create');
    }

    /** A one-line retail Fix invoice of a 24k non-barcode item, the form state InvoiceSaver reads. */
    private function invoiceData(int $item, float $grams, float $gold): array
    {
        $this->nextInvoiceNumber();

        return [
            'branch' => $this->branch, 'party' => $this->party, 'currency' => 1, 'exchangerate' => 1,
            'invoicetype' => 2, 'invoicehedgetype' => 2, 'invoicetax' => 2, 'invoiceterm' => 1, 'invoicerefnumber' => '', 'memo' => '',
            'date' => date('Y-m-d'), 'metalozrate' => 1, 'metalgrate' => 0, 'metalexchangerate' => 1,
            'totalquantity' => 1, 'totalgweight' => $grams, 'totalpweight' => $grams,
            'subtotal' => $gold, 'vat' => 0, 'roundingamount' => 0, 'total' => $gold, 'credit' => 0, 'salesman' => 0,
            'items' => [[
                'item_id' => $item, 'item_details_id' => 0, 'barcodeable' => 2, 'description' => 'Ledger hook line',
                'purity' => 1, 'quantity' => 1, 'gweight' => $grams, 'pweight' => $grams,
                'unitmaking' => 0, 'totalmaking' => 0, 'subtotal' => $gold, 'vat' => 0, 'total' => $gold,
            ]],
        ];
    }

    /** Point the branch counter past every invoice id (rolled back with the test), so the number is free. */
    private function nextInvoiceNumber(): int
    {
        $number = max((int) InvoiceSaver::nextNumber($this->branch), (int) DB::table('tbl_invoice')->max('id') + 1);
        DB::table('tbl_invoice_number')->where('id', 1)->update([InvoiceSaver::branchColumn($this->branch) => $number]);

        return $number;
    }

    private function currentPosting(string $type, int $id): ?int
    {
        $posting = DB::table('tbl_ledger_document')->where('source_type', $type)->where('source_id', $id)->value('current_posting_id');

        return $posting === null ? null : (int) $posting;
    }

    private function pricedOnHand(): string
    {
        return Dec::str(DB::table('tbl_ledger_layer')->where('pool_kind', Ledger::POOL_PRICED)->where('status', Ledger::ACTIVE)->sum('remaining_qty'), 3);
    }
}
