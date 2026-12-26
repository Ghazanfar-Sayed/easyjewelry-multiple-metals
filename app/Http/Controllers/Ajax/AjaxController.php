<?php

namespace App\Http\Controllers\Ajax;

use App\Exceptions\ClosedPeriodException;
use App\Exceptions\EditConflictException;
use App\Exceptions\JournalEntryException;
use App\Filament\Support\LegacyOptions;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\MetalType;
use App\Models\Party;
use App\Models\PartyType;
use App\Models\Salesman;
use App\Models\SubAccount;
use App\Models\VatCode;
use App\Services\BranchStockPull;
use App\Services\CorporateTaxService;
use App\Services\Deletion\LegacyDeleter;
use App\Services\JournalEntryService;
use App\Services\MetalRates;
use App\Services\PartyBalanceService;
use App\Support\Attachments;
use App\Support\ChequeNumberCheck;
use App\Support\ChequePayment;
use App\Support\ClosingDate;
use App\Support\ClosingDateRules;
use App\Support\DeletedTransaction;
use App\Support\DocumentFixing;
use App\Support\EditGuard;
use App\Support\EditGuardRules;
use App\Support\IncomeDocument;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use App\Support\MetalTransactionKind;
use App\Support\OpeningPricing;
use App\Support\PhoneNumber;
use App\Support\PostedDocument;
use App\Support\PurchaseFixingHedge;
use App\Support\PurchaseFixingMath;
use App\Support\PurityDifference;
use App\Support\ReturnNote;
use App\Support\StoneStock;
use App\Support\SupplierCredit;
use App\Support\VoidedDocument;
use App\Support\VoidRegister;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Port of every script in the legacy ajax/ directory. Each method keeps the
 * name of the file it replaces (ajax/ajaxedit.php -> /ajax/ajaxedit) and
 * accepts the same request fields so the page JavaScript is unchanged
 * except for the URL.
 */
class AjaxController extends Controller
{
    /**
     * ajaxdelete type -> the role permission(s) it needs (any of them). The legacy endpoint trusted
     * the lists to disable their buttons; unknown types are refused for everyone but role 1.
     */
    public const DELETE_PERMISSIONS = [
        1 => 'user.delete',
        2 => 'currency.delete',
        5 => 'party.delete',
        6 => 'branch.delete',
        7 => 'item.delete',
        9 => 'invoice.delete',
        10 => ['transaction_currency.delete', 'layaway.delete'], // currency transactions and layaway payments
        11 => 'transaction_metal.delete',
        12 => 'transfer_metal.delete',
        13 => 'account.delete',
        14 => 'opening.delete',
        15 => 'cheque.delete',
        16 => 'bill.delete',
        17 => 'exchange_metal.delete',
        18 => 'bank_transfer.delete',
        19 => 'fix_metal.delete',
        20 => 'metal_stocktaking.delete',
        21 => 'sales_return.delete',
        22 => 'purchase_return.delete',
        23 => 'order.delete',
        24 => 'scheme.delete', // scheme participant payment
        25 => 'scheme.edit', // reopen a scheme participant
        26 => 'scheme.delete',
        27 => 'scheme.delete',
        28 => 'layaway.delete',
        29 => 'loan.delete',
        30 => 'loan.delete',
        31 => 'location.delete',
        32 => 'position.delete',
        33 => 'position.delete',
        34 => 'field.delete',
        35 => 'location.delete',
        36 => 'sold_metal_fixing.delete',
        37 => 'journal.delete',
        38 => 'reminder.delete',
        39 => 'item_category.delete',
        40 => 'party_type.delete',
        41 => 'salesman.delete',
        42 => 'metal_revaluation.delete', // a DRAFT only; a posted revaluation is immutable
        43 => 'vat_code.delete',
        44 => 'metal_type.delete',
        45 => 'purchase_fixing.delete',
        46 => 'income.delete', // Income Debit / Credit (App\Support\IncomeDocument)
    ];

    /** ajax/ajaxedit.php — fetch one row for the edit modals. */
    public function ajaxedit(Request $request)
    {
        $id = $request->input('id');
        $type = (int) $request->input('type');

        $map = [
            1 => ['tbl_user', 'userid'],
            2 => ['tbl_currency', 'id'],
            5 => ['tbl_party', 'id'],
            6 => ['tbl_branch', 'id'],
            7 => ['tbl_item', 'id'],
            8 => ['tbl_item_barcode', 'id'],
            13 => ['tbl_account', 'id'],
            14 => ['tbl_location', 'id'],
            15 => ['tbl_field', 'id'],
            38 => ['tbl_reminder', 'id'],
            39 => ['tbl_item_category', 'id'],
            40 => ['tbl_party_type', 'id'],
            41 => ['tbl_salesman', 'id'],
            43 => ['tbl_vat_code', 'id'],
            44 => ['tbl_metal_type', 'id'],
            166 => ['tbl_exchange_metal', 'id'],
        ];

        if (! isset($map[$type])) {
            return response()->json(null);
        }

        [$table, $key] = $map[$type];

        if ($type === 1) {
            // PORT-ERA FIX: the legacy page sent the whole tbl_user row (password hash, remember token, IP,
            // notes) to any signed-in user; only the edit-user modal reads it, and only these columns
            abort_unless(LegacyAccess::can('user.edit'), 403);
            $row = DB::table($table)->where($key, $id)->first(['userid', 'username', 'useremail', 'branch', 'role']);
        } else {
            $row = DB::table($table)->where($key, $id)->first();
        }

        if ($row && $type === 5) {
            // the edit modal keeps the branch while the party has records there
            $row->branchlocked = Party::branchLocked($row);
            // the dialling-code picker and the number after it ('' + the number as saved: no code)
            [$row->contact_country, $row->contact_local] = PhoneNumber::split($row->contact_number);
        }

        if ($row && ($type === 5 || $type === 13)) {
            // the "From" of the opening modals; a partner's own opening names no other shareholder
            $row->shareholders = $type === 5 && ! Party::takesOpeningFrom($row) ? [] : array_map(
                fn ($id, $name) => ['id' => $id, 'name' => $name],
                array_keys($options = Party::shareholderOptions($row->branch)),
                $options
            );
            $row->openingfromdefault = Party::openingFromDefault($row);
            $row->openingfromneeded = Party::openingNeedsFrom($row);
        }

        if ($row && $type === 13) {
            // the parent accounts the Classic edit modal offers (QuickBooks "Is sub-account")
            $row->parentoptions = array_map(
                fn ($id, $name) => ['id' => $id, 'name' => $name],
                array_keys($parents = Account::parentOptions($row->type, $row->branch, $row->id)),
                $parents
            );
        }

        if ($row && $type === 8) {
            // a barcode row carries no karat of its own; the entry pages need it to pick the
            // karat rate of the line (App\Services\MetalRates)
            // (and its metal, App\Support\Metal: only a Gold line takes a karat rate)
            $item = DB::table('tbl_item')->where('id', $row->item_id)->first(['karat', 'metal_type_id']);
            $row->karat = (string) ($item->karat ?? '');
            $row->metal_type_id = Metal::normalise($item->metal_type_id ?? null);
            // its stones (App\Support\Stones): the row's stone_weight, and their cost per gram (stone_value ÷
            // stone_weight, base currency) as the selling stone rate the page starts from (the user may change it)
            $stoneWeight = (float) ($row->stone_weight ?? 0);
            $row->stone_rate = $stoneWeight > 0 ? round((float) ($row->stone_value ?? 0) / $stoneWeight, 8) : 0.0;
            // what the piece was bought at, for the purchase return pages (App\Support\PurityDifference)
            $bought = PurityDifference::purchased($row);
            $row->purchase_purity = $bought['purity'];
            $row->purchase_pweight = $bought['pweight'];
        }

        // added: a document of one metal (App\Support\DocumentMetal) asks with ?metal= — an item (7) or a barcode (8)
        // of another metal is not found (null), as its pickers do not offer it
        if ($row && ($type === 7 || $type === 8) && filled($request->input('metal'))
            && Metal::normalise($type === 7 ? ($row->metal_type_id ?? null) : $row->metal_type_id) !== Metal::normalise($request->input('metal'))) {
            $row = null;
        }

        if ($row && $type === 6) {
            // the edit modal pre-selects the metals the branch trades
            $row->metal_types = DB::table('tbl_branch_metal_type')->where('branch_id', $row->id)->pluck('metal_type_id')->map(fn ($id) => (int) $id)->all();
        }

        if ($row && isset(EditGuardRules::AJAXEDIT_TYPES[$type])) {
            // the edit modals' <x-edit-guard modal> (partials/edit-guard fills them in; the modal's first
            // ping takes the edit lock or shows who holds it)
            $row->_edit_tokens = [];
            foreach (EditGuardRules::AJAXEDIT_TYPES[$type] as $doc) {
                $row->_edit_tokens[$doc] = EditGuard::token($doc, (int) $id);
            }
        }

        return response()->json($row ? (array) $row : null);
    }

    /** ajax/ajaxdelete.php — delete a record and reverse its inventory effects. */
    public function ajaxdelete(Request $request)
    {
        $id = (int) $request->input('id');
        $type = (int) $request->input('type');

        abort_unless(LegacyAccess::can(self::DELETE_PERMISSIONS[$type] ?? []), 403);
        // 2026-11-18: a numbered invoice, return or bill is deleted by an administrator only; others void it
        if (! VoidedDocument::canDelete($type)) {
            return response()->json(['title' => 'Not deleted !', 'message' => VoidedDocument::ADMIN_ONLY_DELETE.'.'], 403);
        }
        // Only an admin may delete an admin account.
        abort_if($type === 1 && Legacy::role() !== 1 && (int) DB::table('tbl_user')->where('userid', $id)->value('role') === 1, 403);
        // An opening holding tagged stock is locked.
        abort_if($type === 14 && (int) DB::table('tbl_opening')->where('id', $id)->value('locked') === 1, 403);
        // A Shareholders account and a default shareholder can be edited but never deleted.
        abort_if($type === 13 && (int) DB::table('tbl_account')->where('id', $id)->value('type') === Account::SHAREHOLDERS, 403);
        abort_if($type === 5 && (int) DB::table('tbl_party')->where('id', $id)->value('is_system') === 1, 403);
        // The Corporate Tax provision journal (and its two accounts) change only from the Corporate Tax page.
        $ctYear = match ($type) {
            37 => CorporateTaxService::lockedJournal($id),
            13 => CorporateTaxService::lockedAccount($id),
            default => null,
        };
        if ($ctYear !== null) {
            return response()->json([
                'conflict' => true,
                'title' => 'Not deleted !',
                'message' => $type === 37 ? CorporateTaxService::lockMessage($ctYear)
                    : 'This account is used by the Corporate Tax provision for FY '.$ctYear.'. Change it from the Corporate Tax page.',
                'url' => CorporateTaxService::lockUrl($ctYear),
            ], 409);
        }
        // an account with transactions is not deleted (Account::deleteRefusal(); the Corporate Tax lock answered above)
        if ($type === 13 && ($refusal = Account::deleteRefusal($id)) !== null) {
            return response()->json(['title' => 'Not deleted !', 'message' => $refusal], 422);
        }
        // FTA plan R1.6: a voided document stays under its number — it is not deleted afterwards
        if (VoidedDocument::voidable($type) && VoidedDocument::isVoided(VoidedDocument::TYPES[$type][0], $id)) {
            return response()->json(['message' => 'This '.VoidedDocument::TYPES[$type][4].' is voided: it is kept under its number with every amount at zero.'], 422);
        }
        // E-invoicing register: a posted invoice, debit note, bill, expense or return is final, for everyone
        if (($postedError = PostedDocument::legacyTypeError($type, $id)) !== null) {
            return response()->json(['title' => 'Not deleted !', 'message' => $postedError], 422);
        }
        // a fixing raised by a bill / invoice / opening goes with that document only
        if ($type === LegacyDeleter::FIX_METAL && ($owner = DocumentFixing::ownerOf($id)) !== null) {
            return response()->json(['title' => 'Not deleted !', 'message' => DocumentFixing::lockMessage($owner)], 422);
        }
        // no transaction is deleted without a reason (kept in tbl_voided_document and the audit log)
        VoidRegister::setReason($request->input('void_reason'));
        if (($reasonError = VoidRegister::missingReason($type)) !== null) {
            return response()->json(['title' => 'Not deleted !', 'message' => $reasonError], 422);
        }
        $userId = (int) ($request->user()->userid ?? 0);

        // a journal: every row of its entry (JournalEntryService re-checks the CT lock, branch, closing date and edit lock)
        if ($type === 37) {
            try {
                DB::transaction(fn () => DeletedTransaction::during($type, $id, $userId, fn () => app(JournalEntryService::class)->delete($id, $userId)));
            } catch (JournalEntryException|EditConflictException|ClosedPeriodException $e) {
                $ct = $e instanceof JournalEntryException ? $e->ctYear : null;

                return response()->json(['conflict' => true, 'title' => 'Not deleted !', 'message' => $e->getMessage(),
                    'url' => $ct !== null ? CorporateTaxService::lockUrl($ct) : null], 409);
            } finally {
                VoidRegister::setReason(null);
            }

            return response('');
        }

        $delete = function () use ($id, $type, $request) {
            switch ($type) {
                case 1:
                    $user = DB::table('tbl_user')->where('userid', $id)->first();
                    if ($user) {
                        $path = public_path('assets/userdp/'.$user->username.'.jpeg');
                        if (file_exists($path)) {
                            @unlink($path);
                        }
                        DB::table('tbl_user')->where('userid', $id)->update([
                            'password' => Hash::make(Str::random(12)),
                            'deleted' => 1,
                        ]);
                    }
                    break;

                case 2:
                    DB::table('tbl_currency')->where('id', $id)->delete();
                    break;

                case 5:
                    DB::table('tbl_party')->where('id', $id)->delete();
                    break;

                case 6:
                    Party::removeUntouchedShareholder($id);
                    DB::table('tbl_branch')->where('id', $id)->delete();
                    DB::table('tbl_branch_metal_type')->where('branch_id', $id)->delete();
                    Metal::flush();
                    break;

                case 7:
                    $before = captureItemState($id);
                    DB::table('tbl_item')->where('id', $id)->delete();
                    recordItemAudit($id, 'Deleted', $request->user()->userid ?? 0, $before);
                    break;

                case 9:
                    $before = captureInvoiceState($id);
                    foreach (DB::table('tbl_invoice_details')->where('invoice_id', $id)->get() as $detail) {
                        $this->releaseOutDetail($detail, $detail->item_details_id);
                    }
                    DB::table('tbl_invoice')->where('id', $id)->delete();
                    recordInvoiceAudit($id, 'Deleted', $request->user()->userid ?? 0, $before);
                    DB::table('tbl_invoice_details')->where('invoice_id', $id)->delete();
                    DB::table('tbl_transaction_currency')->where('invoiceidpaid', $id)->delete();
                    DB::table('tbl_transaction_currency')->where('invoiceidpaidvat', $id)->delete();
                    DB::table('tbl_fix_metal')->where('invoice_id', $id)->delete();
                    break;

                case 10:
                case 24:
                    $before = captureTransactionCurrencyState($id);
                    DB::table('tbl_transaction_currency')->where('id', $id)->delete();
                    recordTransactionCurrencyAudit($id, 'Deleted', $request->user()->userid ?? 0, $before);
                    break;

                case 11:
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
                    recordTransactionMetalAudit($id, 'Deleted', $request->user()->userid ?? 0, $before);
                    DB::table('tbl_transaction_metal')->where('transaction_metal_id', $id)->delete();
                    break;

                case 12:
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
                    recordTransferMetalAudit($id, 'Deleted', $request->user()->userid ?? 0, $before);
                    break;

                case 13:
                    // QuickBooks: its sub-accounts move up one level
                    Account::releaseSubAccounts($id);
                    DB::table('tbl_account')->where('id', $id)->delete();
                    break;

                case 14:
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
                    recordOpeningAudit($id, 'Deleted', $request->user()->userid ?? 0, $before);
                    DB::table('tbl_opening_details')->where('opening_id', $id)->delete();
                    // the hedge fixings go with the opening, as a bill's do
                    OpeningPricing::dropHedge((int) $id);
                    break;

                case 15:
                    $before = captureChequeState($id);
                    DB::table('tbl_expense_main')->where('id', $id)->delete();
                    recordChequeAudit($id, 'Deleted', $request->user()->userid ?? 0, $before);
                    DB::table('tbl_expense')->where('expense_id', $id)->delete();
                    break;

                case 16:
                    $before = captureBillState($id);
                    foreach (DB::table('tbl_bill_details')->where('bill_id', $id)->get() as $d) {
                        $barcodeable = (int) DB::table('tbl_item')->where('id', $d->item_id)->value('barcodeable');
                        if ($barcodeable === 1) {
                            DB::table('tbl_item_barcode')->where('in_type', 1)->where('in_ref_id', $id)->delete();
                        } elseif ($barcodeable === 2) {
                            $this->adjustNonBarcode($d->item_id, $d->branch, -$d->quantity, -$d->gweight, -PurityDifference::stockWeight($d));
                        }
                    }
                    DB::table('tbl_bill')->where('id', $id)->delete();
                    recordBillAudit($id, 'Deleted', $request->user()->userid ?? 0, $before);
                    DB::table('tbl_bill_details')->where('bill_id', $id)->delete();
                    DB::table('tbl_transaction_currency')->where('billidpaidvat', $id)->delete();
                    DB::table('tbl_fix_metal')->where('bill_id', $id)->delete();
                    DB::table('tbl_transaction_currency')->where('billidpaid', $id)->delete();
                    break;

                case 17:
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
                    recordExchangeMetalAudit($id, 'Deleted', $request->user()->userid ?? 0, $before);
                    DB::table('tbl_exchange_metal_details')->where('exchange_metal_id', $id)->delete();
                    break;

                case 18:
                    $before = captureBankTransferState($id);
                    DB::table('tbl_bank_transfer')->where('id', $id)->delete();
                    recordBankTransferAudit($id, 'Deleted', $request->user()->userid ?? 0, $before);
                    break;

                case 19:
                    $before = captureFixMetalState($id);
                    DB::table('tbl_fix_metal')->where('id', $id)->delete();
                    recordFixMetalAudit($id, 'Deleted', $request->user()->userid ?? 0, $before);
                    break;

                case 20:
                    DB::table('tbl_metal_stocktaking')->where('id', $id)->delete();
                    break;

                case 21:
                    $before = captureSalesReturnState($id);
                    foreach (DB::table('tbl_sales_return_details')->where('salesreturn_id', $id)->get() as $d) {
                        $barcodeable = (int) DB::table('tbl_item')->where('id', $d->item_id)->value('barcodeable');
                        if ($barcodeable === 1) {
                            DB::table('tbl_item_barcode')->where('in_type', 7)->where('in_ref_id', $id)->delete();
                        } elseif ($barcodeable === 2) {
                            $this->adjustNonBarcode($d->item_id, $d->branch, -$d->quantity, -$d->gweight, -$d->pweight);
                        }
                    }
                    DB::table('tbl_sales_return')->where('id', $id)->delete();
                    recordSalesReturnAudit($id, 'Deleted', $request->user()->userid ?? 0, $before);
                    DB::table('tbl_sales_return_details')->where('salesreturn_id', $id)->delete();
                    break;

                case 22:
                    $before = capturePurchaseReturnState($id);
                    foreach (DB::table('tbl_purchase_return_details')->where('purchasereturn_id', $id)->get() as $d) {
                        $this->releaseOutDetail($d, $d->item_details_id);
                    }
                    DB::table('tbl_purchase_return')->where('id', $id)->delete();
                    recordPurchaseReturnAudit($id, 'Deleted', $request->user()->userid ?? 0, $before);
                    DB::table('tbl_purchase_return_details')->where('purchasereturn_id', $id)->delete();
                    break;

                case 23:
                    DB::table('tbl_order')->where('id', $id)->delete();
                    break;

                case 25:
                    DB::table('tbl_transaction_currency')->where('closeschemedetailsidpaid', $id)->delete();
                    DB::table('tbl_expense')->where('closeschemedetailsidpaid', $id)->delete();
                    DB::table('tbl_scheme_details')->where('id', $id)->update(['status' => 0]);
                    break;

                case 26:
                    DB::table('tbl_scheme')->where('id', $id)->delete();
                    break;

                case 27:
                    DB::table('tbl_scheme_details')->where('id', $id)->delete();
                    break;

                case 28:
                    $layaway = DB::table('tbl_layaway')->where('id', $id)->first();
                    if ($layaway) {
                        DB::table('tbl_item_barcode')->where('id', $layaway->item_details_id)->update(['layaway' => 0]);
                        DB::table('tbl_layaway')->where('id', $id)->delete();
                    }
                    break;

                case 29:
                    DB::table('tbl_loan')->where('id', $id)->delete();
                    break;

                case 30:
                    DB::table('tbl_loan_repayment')->where('id', $id)->delete();
                    break;

                case 31:
                    DB::table('tbl_location')->where('id', $id)->delete();
                    break;

                case 32:
                    DB::table('tbl_position')->where('id', $id)->delete();
                    break;

                case 33:
                    DB::table('tbl_closed_position')->where('id', $id)->delete();
                    break;

                case 34:
                    DB::table('tbl_field')->where('id', $id)->delete();
                    break;

                case 35:
                    DB::table('tbl_location_check')->where('id', $id)->delete();
                    break;

                case 36:
                    DB::table('tbl_sold_metal_fixing')->where('id', $id)->delete();
                    break;

                case 38:
                    DB::table('tbl_reminder')->where('id', $id)->delete();
                    break;

                case 39:
                    // A category still given to an item is kept (the list disables its button too).
                    if (! DB::table('tbl_item')->where('category_id', $id)->exists()) {
                        DB::table('tbl_item_category')->where('id', $id)->delete();
                    }
                    break;

                case 43:
                    // A VAT code still given to an item, and an FTA code (FTA plan F4), is kept (the list disables its button too).
                    if (! DB::table('tbl_item')->where('vat_code_id', $id)->exists()
                        && ! VatCode::isFtaCode(DB::table('tbl_vat_code')->where('id', $id)->value('code'))) {
                        DB::table('tbl_vat_code')->where('id', $id)->delete();
                    }
                    break;

                case 40:
                    // Built-in party types and types still given to a party are kept (the list disables their button too).
                    if (! in_array($id, PartyType::BUILT_IN, true) && ! DB::table('tbl_party')->where('type', $id)->exists()) {
                        DB::table('tbl_party_type')->where('id', $id)->delete();
                    }
                    break;

                case 41:
                    // A salesman an invoice uses is only made inactive (the list offers "Make Inactive" for it);
                    // a branch-restricted user only touches the salesmen of their branch.
                    if (Legacy::branch() === 0 || (int) DB::table('tbl_salesman')->where('id', $id)->value('branch') === Legacy::branch()) {
                        Salesman::deleteOrDeactivate($id);
                    }
                    break;

                case 42:
                    // Only a draft can be deleted: a POSTED revaluation has moved stock and is
                    // corrected by entering a new revaluation, never by removing the record of it.
                    app(LegacyDeleter::class)->deleteMetalRevaluation($id, Legacy::userId());
                    break;

                case 44:
                    // Gold and a metal type still in use are kept (the list disables their button too).
                    if (! MetalType::inUse($id)) {
                        DB::table('tbl_metal_type')->where('id', $id)->delete();
                        Metal::flush();
                    }
                    break;

                case 45:
                    $before = capturePurchaseFixingState($id);
                    DB::table('tbl_purchase_fixing')->where('id', $id)->delete();
                    recordPurchaseFixingAudit($id, 'Deleted', $request->user()->userid ?? 0, $before);
                    DB::table('tbl_transaction_currency')->where('purchasefixingidpaid', $id)->delete();
                    // the fixing the voucher raised when its Fixing Type was Hedge goes with it
                    PurchaseFixingHedge::drop($id);
                    break;

                case 46:
                    IncomeDocument::delete($id);
                    break;
            }
        };

        try {
            DB::transaction(fn () => DeletedTransaction::during($type, $id, $userId, $delete));
        } finally {
            VoidRegister::setReason(null); // one reason, one delete
        }

        return response('');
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

    /**
     * Closing date (new): would this classic form post touch a closed period, and does the given
     * closing-date password unlock it? Called by partials/closing-date before the form is submitted
     * (_path / _query = where the form posts, the other fields = the form); EnsureOpenPeriod checks again.
     */
    public function ajaxclosingcheck(Request $request)
    {
        parse_str((string) $request->input('_query'), $query);
        $input = $request->except(['_path', '_query', '_token', 'closing_password']);

        $closing = ClosingDate::instance();
        $blocking = $closing->blocking(ClosingDateRules::checksFor((string) $request->input('_path'), $input + $query, $query));
        if ($blocking === null) {
            return response()->json(['locked' => false]);
        }

        $filed = ! empty($blocking['filed']); // a filed VAT period (FTA plan F16) cannot be opened
        $password = (string) $request->input('closing_password');
        $ok = ! $filed && $password !== '' && $closing->checkPassword($password);

        return response()->json([
            'locked' => true,
            'ok' => $ok,
            'passwordSet' => $closing->passwordSet() && ! $filed,
            'title' => ClosedPeriodException::TITLE,
            'message' => $closing->message($blocking, $password !== '' && ! $ok),
        ]);
    }

    /** ajax/ajaxdeleteattachment.php */
    /**
     * FTA plan R1.6: Void an invoice / debit note, sales return, bill or purchase return (QuickBooks
     * "Void"): it stays under its number with every amount at zero, its stock and payments undone
     * (LegacyDeleter::voidNow, the delete's own reversal). Needs the delete permission and a reason; the
     * closing date and a filed VAT period are guarded by the closing.date middleware (ClosingDateRules).
     */
    public function ajaxvoid(Request $request)
    {
        $id = (int) $request->input('id');
        $type = (int) $request->input('type');

        abort_unless(VoidedDocument::voidable($type), 404);
        abort_unless(LegacyAccess::can(self::DELETE_PERMISSIONS[$type] ?? []), 403);

        try {
            foreach (EditGuardRules::deleteDocs($type) as $doc) {
                EditGuard::guardLock($doc, $id, Legacy::userId() ?: null, 'It was not voided.');
            }
        } catch (EditConflictException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        VoidRegister::setReason($request->input('void_reason'));
        try {
            app(LegacyDeleter::class)->voidNow($type, $id, (int) ($request->user()->userid ?? 0));
        } catch (ClosedPeriodException $e) {
            return response()->json(['closing' => true, 'title' => ClosedPeriodException::TITLE, 'message' => $e->getMessage(),
                'passwordSet' => ClosingDate::instance()->passwordSet() && empty($e->blocking['filed'])], 423);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } finally {
            VoidRegister::setReason(null);
        }

        return response()->json(['voided' => true]);
    }

    public function ajaxdeleteattachment(Request $request)
    {
        // shared with the Filament attachments action (App\Support\Attachments)
        Attachments::delete($request->input('type'), (string) $request->input('path'));

        return response('');
    }

    /** ajax/ajaxgetattachmentpath.php — list attachments of a record as download links. */
    public function ajaxgetattachmentpath(Request $request)
    {
        $id = (int) $request->input('id');
        $type = (int) $request->input('type');
        $folder = attachment_type_folder($type);
        if (! $folder) {
            return response('');
        }

        $dir = config('legacy.attachments_dir').'/'.$folder.'/'.$id;
        $output = '';
        foreach (Storage::disk('local')->files($dir) as $file) {
            $name = basename($file);
            $filepath = $id.'/'.$name;
            $output .= '<a href="'.url('/downloadattachment').'?file='.urlencode($filepath).'&type='.urlencode((string) $type).'">'.e($name).'</a> <button type="button" class="btn btn-danger btn-sm" file-path="'.e($filepath).'" attachmenttype="'.$type.'" onclick="deleteattachment(this)"  style="float:right"><i  data-toggle="tooltip" title="Remove" class="fas fa-trash"></i></button><br><br>';
        }

        return response($output);
    }

    /** ajax/ajaxfetchbarcodedetails.php */
    public function ajaxfetchbarcodedetails(Request $request)
    {
        $rows = DB::table('tbl_item_barcode as b')
            ->leftJoin('tbl_location as d', 'b.location', '=', 'd.id')
            ->where('b.in_ref_details_id', $request->input('indetailsid'))
            ->where('b.in_type', $request->input('intype'))
            ->where('b.in_ref_id', $request->input('inid'))
            ->orderBy('b.id')
            ->get(['b.id', 'b.barcode', 'b.gweight', 'b.stone_weight', 'b.gweighttag', 'b.remarks', 'b.location', 'b.available', 'b.layaway', 'b.soldtoshopify', 'd.code']); // stone_weight: App\Support\Stones

        return response()->json($rows->map(fn ($r) => (array) $r)->all());
    }

    /**
     * Transfer Metal "Item" search (Classic modal): the same options as the Filament page —
     * the first 50 available barcodes matching the search plus the matching non-barcode
     * items ("00<id>" => "*code*"), instead of rendering every barcode into the page.
     */
    public function ajaxsearchtransferitems(Request $request)
    {
        abort_unless(LegacyAccess::can('transfer_metal.create'), 403);

        $search = trim((string) $request->input('q', ''));
        $items = array_filter(LegacyOptions::nonBarcodeItems(), fn ($label) => $search === '' || stripos($label, $search) !== false);
        $options = LegacyOptions::searchAvailableBarcodes(Legacy::branch(), $search) + $items;

        $out = [];
        foreach ($options as $value => $text) {
            $out[] = ['value' => (string) $value, 'text' => $text];
        }

        return response()->json($out);
    }

    /**
     * PORT-ERA ADDITION (Create Invoice): a barcode typed in the item box that is not in the invoice
     * branch, in stock in other branches (App\Services\BranchStockPull; none without transfer_metal.create).
     * Offered with its own id, so the page fills the line as usual; the save transfers it.
     */
    public function ajaxfindbarcodeelsewhere(Request $request)
    {
        $out = [];
        foreach (BranchStockPull::elsewhere((string) $request->input('barcode', ''), $request->input('branch')) as $row) {
            $out[] = ['value' => (string) $row->id, 'text' => BranchStockPull::label($row), 'barcode' => $row->barcode, 'branchname' => $row->branchname];
        }

        return response()->json($out);
    }

    /** ajax/ajaxgetbank.php — bank and cash accounts of a currency in a branch. */
    public function ajaxgetbank(Request $request)
    {
        $rows = DB::table('tbl_account')
            ->whereIn('type', Account::MONEY_TYPES)
            ->where('currency', (int) $request->input('currency'))
            ->where('branch', (int) $request->input('branch'))
            ->get();

        // The legacy PDO fetchAll() returned both numeric and associative keys.
        $out = [];
        foreach ($rows as $row) {
            $assoc = (array) $row;
            $out[] = $assoc + array_values($assoc);
        }

        return response()->json($out);
    }

    /** ajax/ajaxgetbarcodegweight.php — total gross weight of selected barcodes. */
    public function ajaxgetbarcodegweight(Request $request)
    {
        $ids = $request->input('id');
        if (! is_array($ids) || empty($ids)) {
            return response()->json(['total_gweight' => 0]);
        }

        return response()->json([
            'total_gweight' => (float) DB::table('tbl_item_barcode')->whereIn('id', $ids)->sum('gweight'),
        ]);
    }

    /** ajax/ajaxgetfields.php — custom Shopify fields for a barcode. */
    public function ajaxgetfields(Request $request)
    {
        $barcode = (string) $request->input('barcode');
        $fields = DB::table('tbl_field as f')
            ->leftJoin('tbl_field_inputs as fi', function ($join) use ($barcode) {
                $join->on('f.id', '=', 'fi.field_id')->where('fi.barcode', '=', $barcode);
            })
            ->where('f.category', (int) $request->input('category'))
            ->get(['f.id', 'f.name', 'fi.value']);

        return response()->json(['fields' => $fields->map(fn ($r) => (array) $r)->all()]);
    }

    /** ajax/ajaxgetonlineusers.php — users active in the last two minutes. */
    public function ajaxgetonlineusers()
    {
        $output = '';
        foreach (DB::table('tbl_user')->get() as $user) {
            $diff = (time() - (int) strtotime((string) $user->last_activity)) / 60;
            if ($diff > 2) {
                continue;
            }

            $agent = (string) $user->info;
            $location = $this->ipLocation((string) $user->ipv4);

            $output .= '
             <div class="dropdown-divider"></div>
          <a href="#" class="dropdown-item">
            <div class="media">
              <img src="'.fetchdp($user->userid, 1).'"  class="img-size-50 img-circle" style="border-radius: 50%">
              <div class="media-body">
                <h3 class="dropdown-item-title">
                  &nbsp;&nbsp;'.e($user->username).'
                </h3>
                <p class="text-sm">&nbsp;&nbsp;&nbsp;'.e($location).'<br>&nbsp;&nbsp;&nbsp;'.$this->browserName($agent).', '.$this->osName($agent).'</p>
                <p class="text-sm text-muted">&nbsp;&nbsp;<i class="fas fa-globe-asia mr-1"></i>'.e($user->ipv4).'</p>
              </div>
            </div>
          </a>
            ';
        }

        return response($output);
    }

    protected function ipLocation(string $ip): string
    {
        if ($ip === '' || $ip === '127.0.0.1' || $ip === '::1') {
            return 'Local';
        }

        return cache()->remember('iploc:'.$ip, 3600, function () use ($ip) {
            try {
                $details = Http::timeout(2)->get('https://ipwho.is/'.$ip)->json();
                if (! empty($details['success'])) {
                    return trim(($details['city'] ?? '').',  '.($details['country'] ?? ''), ', ');
                }
            } catch (Throwable) {
                // ignore – location is decorative
            }

            return '';
        });
    }

    protected function osName(string $agent): string
    {
        $map = [
            '/windows nt 10/i' => 'Windows 10', '/windows nt 6.3/i' => 'Windows 8.1', '/windows nt 6.2/i' => 'Windows 8',
            '/windows nt 6.1/i' => 'Windows 7', '/windows nt 6.0/i' => 'Windows Vista', '/windows nt 5.2/i' => 'Windows Server 2003/XP x64',
            '/windows nt 5.1/i' => 'Windows XP', '/windows xp/i' => 'Windows XP', '/windows nt 5.0/i' => 'Windows 2000',
            '/windows me/i' => 'Windows ME', '/win98/i' => 'Windows 98', '/win95/i' => 'Windows 95', '/win16/i' => 'Windows 3.11',
            '/macintosh|mac os x/i' => 'Mac OS X', '/mac_powerpc/i' => 'Mac OS 9', '/linux/i' => 'Linux', '/ubuntu/i' => 'Ubuntu',
            '/iphone/i' => 'iPhone', '/ipod/i' => 'iPod', '/ipad/i' => 'iPad', '/android/i' => 'Android', '/blackberry/i' => 'BlackBerry',
            '/webos/i' => 'Mobile',
        ];
        $os = 'Unknown OS Platform';
        foreach ($map as $regex => $name) {
            if (preg_match($regex, $agent)) {
                $os = $name;
            }
        }

        return $os;
    }

    protected function browserName(string $agent): string
    {
        $map = [
            '/msie/i' => 'Internet Explorer', '/firefox/i' => 'Firefox', '/safari/i' => 'Safari', '/chrome/i' => 'Chrome',
            '/edge/i' => 'Edge', '/opera/i' => 'Opera', '/netscape/i' => 'Netscape', '/maxthon/i' => 'Maxthon',
            '/konqueror/i' => 'Konqueror', '/mobile/i' => 'Handheld Browser',
        ];
        $browser = 'Unknown Browser';
        foreach ($map as $regex => $name) {
            if (preg_match($regex, $agent)) {
                $browser = $name;
            }
        }

        return $browser;
    }

    /** ajax/ajaxgetpartybal.php */
    public function ajaxgetpartybal(Request $request)
    {
        return response()->json(fetchpartbal((int) $request->input('id')));
    }

    /**
     * New (no legacy file): one metal's pure grams on a party's metal account (positive = the party owes
     * us), for the "Party Balance" line of the Fixing & Premium form, which names the voucher's metal
     * like WinGold ("SILVER : GMS 0.000 Dr"). PartyBalanceService::metalBalances(), read-only.
     */
    public function ajaxpartymetalbal(Request $request)
    {
        $party = (int) $request->input('id');
        $metal = Metal::normalise($request->input('metal'));
        $grams = (float) ((PartyBalanceService::metalBalances([$party])[$party] ?? [])[$metal] ?? 0);

        return response()->json(['grams' => $grams, 'metal' => (string) (Metal::all()[$metal]->name ?? '')]);
    }

    /**
     * New (no legacy file): the Purchase Fixing pages' recalculation (App\Support\PurchaseFixingMath).
     * The browser shows exactly what the server will save — the same call the save makes, so the
     * two can never disagree.
     *
     * @return array{metal_rate_aed: float, premium_rate_aed: float, metal_value: float, premium_value: float, gross_amount: float, net_amount: float, outstanding: float, total: float}
     */
    public function ajaxpurchasefixingcalc(Request $request)
    {
        $num = fn (string $key) => (float) str_replace(',', '', (string) $request->input($key, 0));

        try {
            $metalRateAed = PurchaseFixingMath::metalRateAed($num('metal_rate'), $num('metal_rate_exch'), (string) $request->input('rate_uom', 'OZ'));
            $premiumRateAed = PurchaseFixingMath::premiumRateAed($num('premium_rate'), $num('premium_exch'), (string) $request->input('premium_uom', 'OZ'));
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'metal_rate_aed' => $metalRateAed,
            'premium_rate_aed' => $premiumRateAed,
        ] + PurchaseFixingMath::totals(
            $num('weight'), $metalRateAed, $premiumRateAed,
            rounding: $num('rounding'), discount: $num('discount'), additionalCharges: $num('additional_charges'),
            cashPayment: $num('cash_payment'), otherPayment: $num('other_payment'),
        ));
    }

    /**
     * New (no legacy file): Enter / Edit Cheque asks before it saves a cheque number already used on the bank
     * (App\Support\ChequeNumberCheck). ?bank=&number=&id= (the cheque being edited); warning null = not used.
     */
    public function ajaxchequenumberused(Request $request)
    {
        abort_unless(LegacyAccess::can(['cheque.create', 'cheque.edit']), 403);

        $bank = (int) $request->input('bank');
        $accountBranch = (int) DB::table('tbl_account')->where('id', $bank)->value('branch');
        abort_if(Legacy::branch() !== 0 && $accountBranch > 0 && $accountBranch !== Legacy::branch(), 403);

        return response()->json([
            'warning' => ChequeNumberCheck::warning(ChequePayment::BUY_AND_PAY, $bank, $request->input('number'), (int) $request->input('id') ?: null),
            'key' => ChequeNumberCheck::key($bank, $request->input('number')),
        ]);
    }

    /**
     * New (no legacy file): the supplier credit a purchase bill can use (App\Support\SupplierCredit) —
     * the classic bill pages' "Credit Available". ?party=&bill= (the saved bill on an edit page)&branch=
     * (the bill's branch: a party of another branch keeps its credit there).
     */
    public function ajaxgetsuppliercredit(Request $request)
    {
        $party = (int) $request->input('party');
        $bill = (int) $request->input('bill') ?: null;
        $branch = (int) $request->input('branch');
        $row = DB::table('tbl_party')->where('id', $party)->first();
        $currency = (string) fetchcurrencyabb((int) ($row->currency ?? 0));
        $available = $row ? SupplierCredit::available($party, $bill) : 0.0;

        if ($row && (int) $row->branch > 0 && $branch > 0 && (int) $row->branch !== $branch) {
            $available = 0.0;
            $message = 'the credit of this supplier belongs to branch '.fetchbranchname((int) $row->branch).', not to the branch of this bill.';
        } elseif ($available > 0) {
            $message = 'this supplier owes you '.SupplierCredit::fmt($available).' '.$currency.'. Apply some or all of it to the bill: no cash or bank moves.';
        } else {
            $message = 'this supplier has no money credit in your favour.';
        }

        return response()->json(['party' => $party, 'available' => $available, 'currency' => $currency, 'message' => $message]);
    }

    /**
     * New (no legacy file): adds a detail type (tbl_subaccount) from inside the classic Add / Edit
     * Account modals (QuickBooks "+ Add new" in the Detail Type list), so the half-filled account
     * form stays open. Same rules and permission as modals/modaladdsubaccount (account.create).
     * Answers the option the account select takes: value "type-id", label "Type > Name".
     */
    public function ajaxadddetailtype(Request $request)
    {
        abort_unless(LegacyAccess::can('account.create'), 403);

        $type = (int) $request->input('type');
        $added = SubAccount::addInline((string) $request->input('name'), $type);

        if (is_string($added)) {
            return response()->json(['message' => $added], 422);
        }

        $name = (string) DB::table('tbl_subaccount')->where('id', $added)->value('name');

        return response()->json([
            'id' => $added,
            'type' => $type,
            'name' => $name,
            'value' => $type.'-'.$added,
            'label' => accounttypename($type).' > '.$name,
        ]);
    }

    /**
     * New (no legacy file): the party's sales invoices (?document=invoice) or purchase bills
     * (?document=bill) for the "Original Invoice / Bill" select of the classic return pages.
     */
    public function ajaxreturnoriginaldocuments(Request $request)
    {
        $party = (int) $request->query('party');
        $options = $request->query('document') === 'bill'
            ? ReturnNote::billOptions($party, (string) $request->query('search', ''))
            : ReturnNote::invoiceOptions($party, (string) $request->query('search', ''));

        return response()->json(array_map(fn ($id, $label) => ['id' => $id, 'label' => $label], array_keys($options), $options));
    }

    /** ajax/ajaxgetpartymetalexchange.php was an empty file in the legacy app. */
    public function ajaxgetpartymetalexchange()
    {
        return response('');
    }

    /** ajax/ajaxmetalrate.php and ajax/ajaxupdatemetalrate.php */
    public function ajaxupdatemetalrate(Request $request)
    {
        $rate = (float) str_replace(',', '', (string) $request->input('qval'));

        // the navbar's 22K box and the karat 22 rate are the same price (App\Services\MetalRates)
        MetalRates::set(MetalRates::PRIMARY_KARAT, $rate, $request->user()->userid ?? 0);

        DB::table('tbl_config')->where('id', 1)->update(['metal_rate' => $rate]);

        return response('');
    }

    /** ajax/ajaxopenloan.php */
    public function ajaxopenloan(Request $request)
    {
        DB::table('tbl_loan')->where('id', (int) $request->input('id'))->update(['status' => 0]);

        return response('');
    }

    /** ajax/ajaxsetitemlocation.php */
    public function ajaxsetitemlocation(Request $request)
    {
        DB::table('tbl_item_barcode')->where('id', (int) $request->input('id'))->update(['location' => (int) $request->input('status')]);

        return response('');
    }

    /** ajax/ajaxsetorderstatus.php */
    public function ajaxsetorderstatus(Request $request)
    {
        DB::table('tbl_order')->where('id', (int) $request->input('id'))->update(['status' => (int) $request->input('status')]);

        return response('');
    }

    /** ajax/ajaxsetpartymetalexchange.php — no write / audit entry when the party is unchanged. */
    public function ajaxsetpartymetalexchange(Request $request)
    {
        $id = (int) $request->input('id');
        $party = (int) $request->input('party');

        $current = DB::table('tbl_exchange_metal')->where('id', $id)->value('party');

        if ($current === null || (int) $current === $party) {
            return response('');
        }

        $before = captureExchangeMetalState($id);
        DB::table('tbl_exchange_metal')->where('id', $id)->update(['party' => $party]);
        recordExchangeMetalAudit($id, 'Edited', $request->user()->userid ?? 0, $before);

        return response('');
    }

    /** ajax/ajaxsetsessions.php — legacy token bookkeeping; sessions are now handled by Laravel. */
    public function ajaxsetsessions()
    {
        DB::table('tbl_token_auth')->where('is_expired', 1)->delete();

        return response('');
    }

    /** ajax/ajaxthemecolor.php */
    public function ajaxthemecolor(Request $request)
    {
        $userid = (int) $request->input('useridd', $request->user()->userid);
        DB::table('tbl_user')->where('userid', $userid)->update(['color' => (string) $request->input('colorr')]);

        return response('');
    }

    /** ajax/ajaxupdateuserinfo.php — heartbeat for the online users list. */
    public function ajaxupdateuserinfo(Request $request)
    {
        $userid = (int) $request->input('quser', $request->user()->userid);
        DB::table('tbl_user')->where('userid', $userid)->update([
            'last_activity' => date('Y-m-d H:i:s'),
            'ipv4' => (string) $request->input('pip', $request->ip()),
            'info' => Str::limit((string) $request->userAgent(), 95, ''),
        ]);

        return response('');
    }

    /** ajax/ajaxusernotes.php */
    public function ajaxusernotes(Request $request)
    {
        $userid = (int) $request->input('qid', $request->user()->userid);
        DB::table('tbl_user')->where('userid', $userid)->update(['notes' => (string) $request->input('qval')]);

        return response('');
    }

    /** ajax/ajaxviewtransactionsc1.php — DataTables JSON for viewtransactionsc1. */
    public function ajaxviewtransactionsc1()
    {
        $amount_accuracy = (int) cfg('amount_accuracy');
        $data = [];

        foreach (DB::table('tbl_transaction_currency')->get() as $t) {
            $disabled = '';
            $linked = ['invoiceidpaidvat', 'billidpaidvat', 'billidpaid', 'invoiceidpaid', 'schemedetailsidpaid', 'closeschemedetailsidpaid', 'layawayidpaid', 'orderidpaid', 'salesreturnidpaid', 'purchasefixingidpaid'];
            foreach ($linked as $col) {
                if (isset($t->$col) && (int) $t->$col !== 0) {
                    $disabled = 'disabled';
                    break;
                }
            }

            $type = (int) $t->type === 1 ? "<font color='red'>Pay</font>" : "<font color='green'>Receive</font>";
            $method = ['Cash', 'Credit/Debit Card', 'Zelle', 'Cheque', 'Bank Wire', 'PDC'][(int) $t->method - 1] ?? '';

            $data[] = [
                'date' => date('d/M/Y', strtotime($t->date)),
                'id' => $t->id,
                'transactionrefnumber' => $t->transactionrefnumber,
                'type' => $type,
                'method' => $method,
                'partyname' => (int) $t->party === 0 ? 'Federal Tax Authority' : fetchpartyname($t->party),
                'amount' => number_format((float) $t->amount, $amount_accuracy).' <b>'.fetchcurrencyabb($t->currency).'</b>',
                'creator' => fetchusername($t->creator),
                'branch' => '<b>'.fetchbranchname($t->branch).'</b>',
                'printpermit' => '<a type="button" href="'.url('/voucherc?id='.$t->id).'" class="btn btn-success btnprintviewtransactionc" style="width:100%" '.$disabled.'><i style="color:#ffffff" class="fas fa-print"></i></a>',
                'view' => '<a type="button" href="'.url('/viewtransactionc?id='.$t->id).'" class="btn btn-primary btnviewviewtransactionc" style="width:100%" '.$disabled.'><i style="color:#ffffff" class="fas fa-eye"></i></a>',
                'edit' => '<a type="button" href="'.url('/edittransactionc?id='.$t->id).'" class="btn btn-warning btneditviewtransactionc" style="width:100%" '.$disabled.'><i style="color:#ffffff" class="fas fa-edit"></i></a>',
                'delete' => '<button type="button" id="'.$t->id.'" class="btn btn-danger btndeleteviewtransactionc" style="width:100%" '.$disabled.'><i style="color:#ffffff" class="far fa-window-close"></i></button>',
            ];
        }

        return response()->json($data);
    }
}
