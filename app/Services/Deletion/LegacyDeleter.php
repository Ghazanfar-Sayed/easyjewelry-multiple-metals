<?php

namespace App\Services\Deletion;

use App\Exceptions\ClosedPeriodException;
use App\Exceptions\EditConflictException;
use App\Exceptions\JournalEntryException;
use App\Services\CorporateTaxService;
use App\Services\JournalEntryService;
use App\Services\MetalRevaluationWriter;
use App\Support\BillStones;
use App\Support\ClosingDate;
use App\Support\DeletedTransaction;
use App\Support\DocumentFixing;
use App\Support\EditGuard;
use App\Support\EditGuardRules;
use App\Support\MetalTransactionKind;
use App\Support\OpeningPricing;
use App\Support\PostedDocument;
use App\Support\PurchaseFixingHedge;
use App\Support\PurityDifference;
use App\Support\StoneStock;
use App\Support\VoidedDocument;
use App\Support\VoidRegister;
use Closure;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Facades\DB;

/**
 * The transactional-document branches of ajax/ajaxdelete.php (ported in
 * App\Http\Controllers\Ajax\AjaxController::ajaxdelete), copied verbatim so
 * the Filament panel's Delete actions reverse inventory exactly like the
 * legacy list pages did. Type codes are the legacy `ptype` values.
 */
class LegacyDeleter
{
    public const INVOICE = 9;

    public const TRANSACTION_CURRENCY = 10;

    public const TRANSACTION_METAL = 11;

    public const EXPENSE = 15;

    public const BILL = 16;

    public const EXCHANGE_METAL = 17;

    public const BANK_TRANSFER = 18;

    public const FIX_METAL = 19;

    public const SALES_RETURN = 21;

    public const PURCHASE_RETURN = 22;

    public const ORDER = 23;

    public const JOURNAL = 37;

    public const OPENING = 14;

    public const METAL_STOCKTAKING = 20;

    public const METAL_REVALUATION = 42;

    public const PURCHASE_FIXING = 45;

    /** Run the legacy delete for a (type, id) pair inside one transaction. */
    public function delete(int $type, int $id, int $userId = 0): void
    {
        $this->guardAdminDelete($type);
        $this->guardCorporateTax($type, $id);
        $this->guardClosingDate($type, $id);
        $this->guardEditLock($type, $id, $userId);
        $this->guardReason($type);
        $this->guardVoided($type, $id, 'Not deleted !');
        $this->guardPosted($type, $id, 'Not deleted !');
        $this->guardDocumentFixing($type, $id);

        $this->run($type, $id, $userId, fn () => match ($type) {
            self::INVOICE => $this->deleteInvoice($id, $userId),
            self::TRANSACTION_CURRENCY => $this->deleteTransactionCurrency($id, $userId),
            self::TRANSACTION_METAL => $this->deleteTransactionMetal($id, $userId),
            self::EXPENSE => $this->deleteExpense($id, $userId),
            self::BILL => $this->deleteBill($id, $userId),
            self::EXCHANGE_METAL => $this->deleteExchangeMetal($id, $userId),
            self::BANK_TRANSFER => $this->deleteBankTransfer($id, $userId),
            self::FIX_METAL => $this->deleteFixMetal($id, $userId),
            self::SALES_RETURN => $this->deleteSalesReturn($id, $userId),
            self::PURCHASE_RETURN => $this->deletePurchaseReturn($id, $userId),
            self::ORDER => $this->deleteOrder($id),
            self::JOURNAL => $this->deleteJournal($id, $userId),
            self::OPENING => $this->deleteOpening($id, $userId),
            self::METAL_STOCKTAKING => $this->deleteStocktaking($id),
            self::METAL_REVALUATION => $this->deleteMetalRevaluation($id, $userId),
            self::PURCHASE_FIXING => $this->deletePurchaseFixing($id, $userId),
            default => throw new \InvalidArgumentException('Unsupported legacy delete type '.$type),
        });
    }

    /** The delete in one transaction, kept in the register with its reason; one reason, one delete. */
    private function run(int $type, int $id, int $userId, Closure $delete): void
    {
        try {
            DB::transaction(fn () => DeletedTransaction::during($type, $id, $userId, $delete));
        } finally {
            VoidRegister::setReason(null);
        }
    }

    /** ajaxdelete type 9 */
    public function deleteInvoice(int $id, int $userId): void
    {
        $this->guardAdminDelete(self::INVOICE);
        $before = captureInvoiceState($id);
        $this->reverseInvoiceStock($id);
        DB::table('tbl_invoice')->where('id', $id)->delete();
        recordInvoiceAudit($id, 'Deleted', $userId, $before);
        DB::table('tbl_invoice_details')->where('invoice_id', $id)->delete();
        $this->dropInvoiceLinks($id);
    }

    /** The invoice's stock back: its barcodes available again, its non-barcode grams back on hand (delete + void). */
    protected function reverseInvoiceStock(int $id): void
    {
        foreach (DB::table('tbl_invoice_details')->where('invoice_id', $id)->get() as $detail) {
            $this->releaseOutDetail($detail, $detail->item_details_id);
        }
    }

    /** The invoice's payments (amount and VAT) and fixings removed (delete + void). */
    protected function dropInvoiceLinks(int $id): void
    {
        DB::table('tbl_transaction_currency')->where('invoiceidpaid', $id)->delete();
        DB::table('tbl_transaction_currency')->where('invoiceidpaidvat', $id)->delete();
        DB::table('tbl_fix_metal')->where('invoice_id', $id)->delete();
    }

    /** ajaxdelete type 10 (and 24) */
    public function deleteTransactionCurrency(int $id, int $userId = 0): void
    {
        $before = captureTransactionCurrencyState($id);
        DB::table('tbl_transaction_currency')->where('id', $id)->delete();
        recordTransactionCurrencyAudit($id, 'Deleted', $userId, $before);
    }

    /** ajaxdelete type 11 */
    public function deleteTransactionMetal(int $id, int $userId = 0): void
    {
        $before = captureTransactionMetalState($id);
        foreach (DB::table('tbl_transaction_metal')->where('transaction_metal_id', $id)->get() as $t) {
            // A P2P never moved the stock (an older one keeps the effect it had), so nothing is reverted.
            if (! MetalTransactionKind::movesStock($t->to_party)) {
                continue;
            }
            if ((int) $t->type === 1) {
                $this->adjustNonBarcode($t->item_id, $t->branch, +$t->quantity, +$t->gweight, +$t->pweight, fetchnonbarcodemakingrate($t->item_id, $t->branch));
            } elseif ((int) $t->type === 2) {
                $this->adjustNonBarcode($t->item_id, $t->branch, -$t->quantity, -$t->gweight, -$t->pweight);
            }
        }
        DB::table('tbl_transaction_metal_main')->where('id', $id)->delete();
        recordTransactionMetalAudit($id, 'Deleted', $userId, $before);
        DB::table('tbl_transaction_metal')->where('transaction_metal_id', $id)->delete();
    }

    /** ajaxdelete type 15 */
    public function deleteExpense(int $id, int $userId = 0): void
    {
        $before = captureChequeState($id);
        DB::table('tbl_expense_main')->where('id', $id)->delete();
        recordChequeAudit($id, 'Deleted', $userId, $before);
        DB::table('tbl_expense')->where('expense_id', $id)->delete();
    }

    /** ajaxdelete type 16 */
    public function deleteBill(int $id, int $userId = 0): void
    {
        $this->guardAdminDelete(self::BILL);
        $before = captureBillState($id);
        $this->reverseBillStock($id);
        DB::table('tbl_bill')->where('id', $id)->delete();
        recordBillAudit($id, 'Deleted', $userId, $before);
        DB::table('tbl_bill_details')->where('bill_id', $id)->delete();
        $this->dropBillLinks($id);
    }

    /** The stock the bill brought in taken out again: its barcodes removed, its non-barcode grams off hand. */
    protected function reverseBillStock(int $id): void
    {
        foreach (DB::table('tbl_bill_details')->where('bill_id', $id)->get() as $d) {
            $barcodeable = (int) DB::table('tbl_item')->where('id', $d->item_id)->value('barcodeable');
            if ($barcodeable === 1) {
                DB::table('tbl_item_barcode')->where('in_type', 1)->where('in_ref_id', $id)->delete();
            } elseif ($barcodeable === 2) {
                $this->adjustNonBarcode($d->item_id, $d->branch, -$d->quantity, -$d->gweight, -PurityDifference::stockWeight($d));
                // its stones off the stock row too (App\Support\StoneStock)
                BillStones::stockOut($d);
            }
        }
    }

    /** The bill's payments (amount and VAT) and fixings removed (delete + void). */
    protected function dropBillLinks(int $id): void
    {
        DB::table('tbl_transaction_currency')->where('billidpaidvat', $id)->delete();
        DB::table('tbl_fix_metal')->where('bill_id', $id)->delete();
        DB::table('tbl_transaction_currency')->where('billidpaid', $id)->delete();
    }

    /** ajaxdelete type 17 */
    public function deleteExchangeMetal(int $id, int $userId = 0): void
    {
        $before = captureExchangeMetalState($id);
        foreach (DB::table('tbl_exchange_metal_details')->where('exchange_metal_id', $id)->get() as $d) {
            $barcodeable = (int) DB::table('tbl_item')->where('id', $d->item_id)->value('barcodeable');
            if ($barcodeable === 1) {
                if ((int) $d->type === 1) {
                    $this->releaseBarcode($d->item_details_id);
                } elseif ((int) $d->type === 2) {
                    DB::table('tbl_item_barcode')->where('in_type', 3)->where('in_ref_id', $id)->delete();
                }
            } elseif ($barcodeable === 2) {
                if ((int) $d->type === 1) {
                    $this->adjustNonBarcode($d->item_id, $d->branch, +$d->quantity, +$d->gweight, +$d->pweight, (float) $d->unitmaking);
                } elseif ((int) $d->type === 2) {
                    $this->adjustNonBarcode($d->item_id, $d->branch, -$d->quantity, -$d->gweight, -$d->pweight);
                }
            }
        }
        DB::table('tbl_exchange_metal')->where('id', $id)->delete();
        recordExchangeMetalAudit($id, 'Deleted', $userId, $before);
        DB::table('tbl_exchange_metal_details')->where('exchange_metal_id', $id)->delete();
    }

    /** ajaxdelete type 18 */
    public function deleteBankTransfer(int $id, int $userId = 0): void
    {
        $before = captureBankTransferState($id);
        DB::table('tbl_bank_transfer')->where('id', $id)->delete();
        recordBankTransferAudit($id, 'Deleted', $userId, $before);
    }

    /** ajaxdelete type 19 */
    public function deleteFixMetal(int $id, int $userId = 0): void
    {
        $before = captureFixMetalState($id);
        DB::table('tbl_fix_metal')->where('id', $id)->delete();
        recordFixMetalAudit($id, 'Deleted', $userId, $before);
    }

    /**
     * ajaxdelete type 45: the Purchase Fixing voucher's delete — its payments and the fixing its
     * Hedge type raised (App\Support\PurchaseFixingHedge) go with it.
     */
    public function deletePurchaseFixing(int $id, int $userId = 0): void
    {
        $before = capturePurchaseFixingState($id);
        DB::table('tbl_purchase_fixing')->where('id', $id)->delete();
        recordPurchaseFixingAudit($id, 'Deleted', $userId, $before);
        DB::table('tbl_transaction_currency')->where('purchasefixingidpaid', $id)->delete();
        PurchaseFixingHedge::drop($id);
    }

    /** ajaxdelete type 21 */
    public function deleteSalesReturn(int $id, int $userId = 0): void
    {
        $this->guardAdminDelete(self::SALES_RETURN);
        $before = captureSalesReturnState($id);
        $this->reverseSalesReturnStock($id);
        DB::table('tbl_sales_return')->where('id', $id)->delete();
        recordSalesReturnAudit($id, 'Deleted', $userId, $before);
        DB::table('tbl_sales_return_details')->where('salesreturn_id', $id)->delete();
    }

    /** The stock the sales return took back taken out again (delete + void). */
    protected function reverseSalesReturnStock(int $id): void
    {
        foreach (DB::table('tbl_sales_return_details')->where('salesreturn_id', $id)->get() as $d) {
            $barcodeable = (int) DB::table('tbl_item')->where('id', $d->item_id)->value('barcodeable');
            if ($barcodeable === 1) {
                DB::table('tbl_item_barcode')->where('in_type', 7)->where('in_ref_id', $id)->delete();
            } elseif ($barcodeable === 2) {
                $this->adjustNonBarcode($d->item_id, $d->branch, -$d->quantity, -$d->gweight, -$d->pweight);
            }
        }
    }

    /** ajaxdelete type 22 */
    public function deletePurchaseReturn(int $id, int $userId = 0): void
    {
        $this->guardAdminDelete(self::PURCHASE_RETURN);
        $before = capturePurchaseReturnState($id);
        $this->reversePurchaseReturnStock($id);
        DB::table('tbl_purchase_return')->where('id', $id)->delete();
        recordPurchaseReturnAudit($id, 'Deleted', $userId, $before);
        DB::table('tbl_purchase_return_details')->where('purchasereturn_id', $id)->delete();
    }

    /** The stock the purchase return sent back to the supplier back on hand (delete + void). */
    protected function reversePurchaseReturnStock(int $id): void
    {
        foreach (DB::table('tbl_purchase_return_details')->where('purchasereturn_id', $id)->get() as $d) {
            $this->releaseOutDetail($d, $d->item_details_id);
        }
    }

    // ------------------------------------------------------------------
    // FTA plan R1.6: Void (QuickBooks) - the document stays under its number at zero.
    // ------------------------------------------------------------------

    /**
     * Void a numbered sales / purchase document from the panel: the same guards as delete() (closing date,
     * filed VAT period, edit lock, a reason), then voidNow(). The reason is VoidRegister::setReason()'s.
     */
    public function void(int $type, int $id, int $userId = 0): void
    {
        if (! VoidedDocument::voidable($type)) {
            throw new \InvalidArgumentException('Unsupported void type '.$type);
        }
        $this->guardClosingDate($type, $id);
        $this->guardEditLock($type, $id, $userId);
        if (VoidRegister::reason() === null) {
            Notification::make()->danger()->title('Not voided !')->body('Enter the reason for voiding it.')->persistent()->send();

            throw new Halt;
        }
        $this->guardVoided($type, $id, 'Not voided !');
        $this->guardPosted($type, $id, 'Not voided !');

        try {
            $this->voidNow($type, $id, $userId);
        } catch (\RuntimeException $e) {
            Notification::make()->danger()->title('Not voided !')->body($e->getMessage())->persistent()->send();

            throw new Halt;
        }
    }

    /**
     * The void itself (the classic /ajax/ajaxvoid and void() above), in one transaction: the stock and the
     * payments are undone exactly as a delete undoes them, then the amounts are zeroed and the document is
     * marked voided (VoidedDocument::zero), the audit log records "Voided" (with the document as it was)
     * and the register of voided documents keeps its number and reason.
     *
     * @throws \RuntimeException when it cannot be voided (no reason, voided already, gone)
     * @throws ClosedPeriodException in a closed period not unlocked, or a filed VAT period
     */
    public function voidNow(int $type, int $id, int $userId = 0): void
    {
        if (! VoidedDocument::voidable($type)) {
            throw new \InvalidArgumentException('Unsupported void type '.$type);
        }
        [$kind, $table] = VoidedDocument::TYPES[$type];
        $reason = VoidRegister::reason();
        if ($reason === null) {
            throw new \RuntimeException('Enter the reason for voiding it.');
        }
        if (! DB::table($table)->where('id', $id)->exists()) {
            throw new \RuntimeException('The '.VoidedDocument::noun($kind).' does not exist.');
        }
        if (VoidedDocument::isVoided($kind, $id)) {
            throw new \RuntimeException('The '.VoidedDocument::noun($kind).' is voided already.');
        }
        PostedDocument::guardLegacy($type, $id); // e-invoicing register: posted is final (a RuntimeException)
        // a bill / sales return whose barcodes have gone on (sold, on layaway, on Shopify) keeps them (the
        // list pages disable its Delete for the same reason)
        $inType = [self::BILL => 1, self::SALES_RETURN => 7][$type] ?? null;
        if ($inType !== null && validateeditanddeletein($inType, $id)) {
            throw new \RuntimeException('Items of this '.VoidedDocument::noun($kind).' have been sold, put on layaway or listed on Shopify: it cannot be voided.');
        }
        $closing = ClosingDate::instance();
        $closing->guard($closing->deleteChecks($type, $id)); // backstop: open, or this request was unlocked

        DB::transaction(function () use ($type, $id, $userId, $reason) {
            [$capture, $reverse, $links, $record] = match ($type) {
                self::INVOICE => ['captureInvoiceState', 'reverseInvoiceStock', 'dropInvoiceLinks', 'recordInvoiceAudit'],
                self::BILL => ['captureBillState', 'reverseBillStock', 'dropBillLinks', 'recordBillAudit'],
                self::SALES_RETURN => ['captureSalesReturnState', 'reverseSalesReturnStock', null, 'recordSalesReturnAudit'],
                self::PURCHASE_RETURN => ['capturePurchaseReturnState', 'reversePurchaseReturnStock', null, 'recordPurchaseReturnAudit'],
            };
            $before = $capture($id);
            $this->{$reverse}($id);
            if ($links !== null) {
                $this->{$links}($id);
            }
            VoidedDocument::zero($type, $id, $userId, $reason);
            $record($id, 'Voided', $userId, $before);
        });
        VoidRegister::setReason(null); // one reason, one void
    }

    /**
     * The decision of 2026-11-18: a numbered invoice (debit note), sales return, bill or purchase return is
     * deleted by an administrator (role 1) only; everyone else voids it (the delete actions are disabled
     * for them, this is the backstop).
     */
    protected function guardAdminDelete(int $type): void
    {
        if (! VoidedDocument::canDelete($type)) {
            Notification::make()->danger()->title('Not deleted !')->body(VoidedDocument::ADMIN_ONLY_DELETE.'.')->persistent()->send();

            throw new Halt;
        }
    }

    /** A voided document is kept under its number: it is not voided again, nor deleted. */
    protected function guardVoided(int $type, int $id, string $title): void
    {
        if (VoidedDocument::voidable($type) && VoidedDocument::isVoided(VoidedDocument::TYPES[$type][0], $id)) {
            Notification::make()->danger()->title($title)
                ->body('This '.VoidedDocument::TYPES[$type][4].' is voided: it is kept under its number with every amount at zero.')
                ->persistent()->send();

            throw new Halt;
        }
    }

    /** E-invoicing register: a posted document is final for everyone — not deleted, not voided. */
    protected function guardPosted(int $type, int $id, string $title): void
    {
        if (($error = PostedDocument::legacyTypeError($type, $id)) !== null) {
            Notification::make()->danger()->title($title)->body($error)->persistent()->send();

            throw new Halt;
        }
    }

    /** A fixing raised by a bill / invoice / opening goes with that document only (DocumentFixing::owner()). */
    protected function guardDocumentFixing(int $type, int $id): void
    {
        if ($type === self::FIX_METAL && ($owner = DocumentFixing::ownerOf($id)) !== null) {
            Notification::make()->danger()->title('Not deleted !')->body(DocumentFixing::lockMessage($owner))->persistent()->send();

            throw new Halt;
        }
    }

    /** ajaxdelete type 23 */
    public function deleteOrder(int $id): void
    {
        DB::table('tbl_order')->where('id', $id)->delete();
    }

    /** ajaxdelete type 37: the whole journal entry the row belongs to (JournalEntryService::delete()). */
    public function deleteJournal(int $id, int $userId = 0): void
    {
        try {
            app(JournalEntryService::class)->delete($id, $userId);
        } catch (JournalEntryException|EditConflictException|ClosedPeriodException $e) {
            if ($e instanceof JournalEntryException && $e->ctYear !== null) {
                CorporateTaxService::notifyLocked($e->ctYear, 'Not deleted !');
            } else {
                Notification::make()->danger()->title('Not deleted !')->body($e->getMessage())->persistent()->send();
            }

            throw new Halt;
        }
    }

    /** ajaxdelete type 14 (metal opening: drop created barcodes, reverse non-barcode stock). */
    public function deleteOpening(int $id, int $userId = 0): void
    {
        // an opening holding tagged stock is locked
        if (DB::table('tbl_opening')->where('id', $id)->value('locked')) {
            return;
        }

        $before = captureOpeningState($id);
        foreach (DB::table('tbl_opening_details')->where('opening_id', $id)->get() as $d) {
            $barcodeable = (int) DB::table('tbl_item')->where('id', $d->item_id)->value('barcodeable');
            if ($barcodeable === 1) {
                DB::table('tbl_item_barcode')->where('in_type', 4)->where('in_ref_id', $id)->delete();
            } elseif ($barcodeable === 2) {
                $this->adjustNonBarcode($d->item_id, $d->branch, -$d->quantity, -$d->gweight, -$d->pweight);
            }
        }
        DB::table('tbl_opening')->where('id', $id)->delete();
        recordOpeningAudit($id, 'Deleted', $userId, $before);
        DB::table('tbl_opening_details')->where('opening_id', $id)->delete();
        // the hedge fixings go with the opening, as a bill's do (App\Support\OpeningPricing)
        OpeningPricing::dropHedge($id);
    }

    /** ajaxdelete type 20 (metal stocktaking) */
    public function deleteStocktaking(int $id): void
    {
        DB::table('tbl_metal_stocktaking')->where('id', $id)->delete();
    }

    /**
     * ajaxdelete type 42 — a metal revaluation DRAFT.
     *
     * A posted revaluation has already moved stock and is immutable: it is corrected by entering
     * another revaluation, never by deleting the record of what was done. So this is a no-op for
     * anything that is not still a draft, and the audit entry is written before the rows go.
     */
    public function deleteMetalRevaluation(int $id, int $userId): void
    {
        $status = DB::table('tbl_metal_revaluation')->where('id', $id)->value('status');

        if ($status === null || (int) $status !== MetalRevaluationWriter::STATUS_DRAFT) {
            return;
        }

        $before = captureMetalRevaluationState($id);

        DB::table('tbl_metal_revaluation_details')->where('revaluation_id', $id)->delete();
        DB::table('tbl_metal_revaluation')->where('id', $id)->delete();

        recordMetalRevaluationAudit($id, 'Deleted', $userId, $before);
    }

    /** Reset a barcode that was consumed by an "out" document so it is available again. */
    protected function releaseBarcode(int|string $itemDetailsId): void
    {
        DB::table('tbl_item_barcode')->where('id', (int) $itemDetailsId)->update([
            'out_type' => 0,
            'out_ref_id' => 0,
            'out_ref_details_id' => 0,
            'available' => 0,
        ]);
    }

    /** Reverse an out-line (invoice / purchase return detail) for barcode or non-barcode items. */
    protected function releaseOutDetail(object $detail, int|string $itemDetailsId): void
    {
        $barcodeable = (int) DB::table('tbl_item')->where('id', $detail->item_id)->value('barcodeable');
        if ($barcodeable === 1) {
            $this->releaseBarcode($itemDetailsId);
        } elseif ($barcodeable === 2) {
            // no rate: the grams come back at the rate they left at, never at the line's making,
            // which is a price agreed with the party (a sale's making is not what the stock cost)
            // (a purchase return left at the standard purity: App\Support\PurityDifference)
            $this->adjustNonBarcode($detail->item_id, $detail->branch, +$detail->quantity, +$detail->gweight, PurityDifference::stockWeight($detail));
            // a sale's stones back in stock too (App\Support\StoneStock; a return line carries none yet)
            StoneStock::back((int) $detail->item_id, (int) $detail->branch, (float) ($detail->stone_weight ?? 0), (float) ($detail->stone_rate ?? 0));
        }
    }

    /**
     * rem_qty/rem_gweight/rem_pweight += deltas for a non-barcode item in a branch.
     *
     * $unitmaking is the rate of the stock arriving, and the sign of $gweight is the direction: a
     * stock IN blends that rate into what is on hand, a stock OUT leaves the rate alone because
     * stock leaves at the prevailing rate. A null rate leaves it alone on an IN too: undoing a
     * stock OUT puts the grams back at the rate they left at. Its own statement, and first — see
     * nonbarcode_blend_rate() for why it must not be folded into the array below.
     */
    protected function adjustNonBarcode($itemId, $branch, $qty, $gweight, $pweight, ?float $unitmaking = null): void
    {
        if ((float) $gweight > 0 && $unitmaking !== null) {
            nonbarcode_blend_rate($itemId, $branch, (float) $gweight, (float) $unitmaking);
        }

        DB::table('tbl_item_nonbarcode')->where('item_id', $itemId)->where('branch', $branch)->update([
            'rem_qty' => DB::raw('rem_qty + ('.(float) $qty.')'),
            'rem_gweight' => DB::raw('rem_gweight + ('.(float) $gweight.')'),
            'rem_pweight' => DB::raw('rem_pweight + ('.(float) $pweight.')'),
        ]);
    }

    // ------------------------------------------------------------------
    // Appended: loan / scheme / layaway / trading / transfer / sales-fixing
    // branches of ajaxdelete.php (types 12, 25-30, 32, 33, 36).
    // ------------------------------------------------------------------

    public const TRANSFER_METAL = 12;

    public const SCHEME_PARTICIPANT_REOPEN = 25;

    public const SCHEME = 26;

    public const SCHEME_PARTICIPANT = 27;

    public const LAYAWAY = 28;

    public const LOAN = 29;

    public const LOAN_REPAYMENT = 30;

    public const POSITION = 32;

    public const CLOSED_POSITION = 33;

    public const SOLD_METAL_FIXING = 36;

    /**
     * Same as delete() but also knows the appended types; unknown types fall
     * back to delete() so existing callers keep working.
     */
    public function deleteByType(int $type, int $id, int $userId = 0): void
    {
        $handler = match ($type) {
            self::TRANSFER_METAL => fn () => $this->deleteTransferMetal($id, $userId),
            self::SCHEME_PARTICIPANT_REOPEN => fn () => $this->reopenSchemeParticipant($id),
            self::SCHEME => fn () => $this->deleteScheme($id),
            self::SCHEME_PARTICIPANT => fn () => $this->deleteSchemeParticipant($id),
            self::LAYAWAY => fn () => $this->deleteLayaway($id),
            self::LOAN => fn () => $this->deleteLoan($id),
            self::LOAN_REPAYMENT => fn () => $this->deleteLoanRepayment($id),
            self::POSITION => fn () => $this->deletePosition($id),
            self::CLOSED_POSITION => fn () => $this->deleteClosedPosition($id),
            self::SOLD_METAL_FIXING => fn () => $this->deleteSoldMetalFixing($id),
            default => null,
        };

        if ($handler === null) {
            $this->delete($type, $id, $userId);

            return;
        }

        $this->guardClosingDate($type, $id);
        $this->guardEditLock($type, $id, $userId);
        $this->guardReason($type);

        $this->run($type, $id, $userId, $handler);
    }

    /**
     * Edit lock backstop: a document somebody else has open in its edit form (App\Support\EditGuard)
     * is not deleted from under them.
     */
    protected function guardEditLock(int $type, int $id, int $userId): void
    {
        try {
            foreach (EditGuardRules::deleteDocs($type) as $doc) {
                EditGuard::guardLock($doc, $id, $userId ?: null, 'It was not deleted.');
            }
        } catch (EditConflictException $e) {
            Notification::make()->danger()->title('Not deleted !')->body($e->getMessage())->persistent()->send();

            throw new Halt;
        }
    }

    /**
     * The Corporate Tax provision journal of a year is changed or removed only by
     * CorporateTaxService::post() (the Corporate Tax page), never from a delete action.
     */
    protected function guardCorporateTax(int $type, int $id): void
    {
        if ($type === self::JOURNAL && ($year = CorporateTaxService::lockedJournal($id)) !== null) {
            CorporateTaxService::notifyLocked($year, 'Not deleted !');

            throw new Halt;
        }
    }

    /** No transaction is deleted without a reason (the delete actions ask for it). */
    protected function guardReason(int $type): void
    {
        if (($error = VoidRegister::missingReason($type)) !== null) {
            Notification::make()->danger()->title('Not deleted !')->body($error)->persistent()->send();

            throw new Halt;
        }
    }

    /**
     * Closing date backstop: a document in a closed period is deleted only when this request was
     * unlocked with the closing-date password (the delete actions ask for it — ClosingDateFields).
     */
    protected function guardClosingDate(int $type, int $id): void
    {
        $closing = ClosingDate::instance();

        try {
            $closing->guard($closing->deleteChecks($type, $id));
        } catch (ClosedPeriodException $e) {
            Notification::make()->danger()->title(ClosedPeriodException::TITLE)->body($e->getMessage())->persistent()->send();

            throw new Halt;
        }
    }

    /** ajaxdelete type 12: reverse a metal transfer (barcode copy or non-barcode stock). */
    public function deleteTransferMetal(int $id, int $userId = 0): void
    {
        $before = captureTransferMetalState($id);
        $transfer = DB::table('tbl_transfer_metal')->where('id', $id)->first();
        if ($transfer) {
            if ((int) $transfer->type === 1) {
                $this->releaseBarcode($transfer->item_details_id);
                DB::table('tbl_item_barcode')->where('in_type', 5)->where('in_ref_id', $id)->delete();
            } elseif ((int) $transfer->type === 2) {
                $this->adjustNonBarcode($transfer->item_id, $transfer->from_branch, +$transfer->quantity, +$transfer->gweight, +$transfer->pweight, fetchnonbarcodemakingrate($transfer->item_id, $transfer->to_branch));
                $this->adjustNonBarcode($transfer->item_id, $transfer->to_branch, -$transfer->quantity, -$transfer->gweight, -$transfer->pweight);
            }
        }
        DB::table('tbl_transfer_metal')->where('id', $id)->delete();
        recordTransferMetalAudit($id, 'Deleted', $userId, $before);
    }

    /** ajaxdelete type 25: reopen a closed scheme participant (drops its bonus payment + expense). */
    public function reopenSchemeParticipant(int $id): void
    {
        DB::table('tbl_transaction_currency')->where('closeschemedetailsidpaid', $id)->delete();
        DB::table('tbl_expense')->where('closeschemedetailsidpaid', $id)->delete();
        DB::table('tbl_scheme_details')->where('id', $id)->update(['status' => 0]);
    }

    /** ajaxdelete type 26 */
    public function deleteScheme(int $id): void
    {
        DB::table('tbl_scheme')->where('id', $id)->delete();
    }

    /** ajaxdelete type 27 */
    public function deleteSchemeParticipant(int $id): void
    {
        DB::table('tbl_scheme_details')->where('id', $id)->delete();
    }

    /** ajaxdelete type 28: release the barcode's layaway flag, then drop the layaway. */
    public function deleteLayaway(int $id): void
    {
        $layaway = DB::table('tbl_layaway')->where('id', $id)->first();
        if ($layaway) {
            DB::table('tbl_item_barcode')->where('id', $layaway->item_details_id)->update(['layaway' => 0]);
            DB::table('tbl_layaway')->where('id', $id)->delete();
        }
    }

    /** ajaxdelete type 29 */
    public function deleteLoan(int $id): void
    {
        DB::table('tbl_loan')->where('id', $id)->delete();
    }

    /** ajaxdelete type 30 */
    public function deleteLoanRepayment(int $id): void
    {
        DB::table('tbl_loan_repayment')->where('id', $id)->delete();
    }

    /** ajaxdelete type 32 */
    public function deletePosition(int $id): void
    {
        DB::table('tbl_position')->where('id', $id)->delete();
    }

    /** ajaxdelete type 33 */
    public function deleteClosedPosition(int $id): void
    {
        DB::table('tbl_closed_position')->where('id', $id)->delete();
    }

    /** ajaxdelete type 36 */
    public function deleteSoldMetalFixing(int $id): void
    {
        DB::table('tbl_sold_metal_fixing')->where('id', $id)->delete();
    }
}
