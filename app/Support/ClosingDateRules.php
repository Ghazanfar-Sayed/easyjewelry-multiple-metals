<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Closing date on the classic UI: which [date, branch] pairs each classic write route touches
 * (App\Http\Middleware\EnsureOpenPeriod refuses it when one is closed, AjaxController::ajaxclosingcheck
 * lets the page ask for the closing-date password first — see partials/closing-date).
 *
 * path => rule:
 *  - 'doc' + 'id'  the stored document an edit changes (kind of ClosingDate::DOCUMENTS, where its id is)
 *  - 'date'        the new date input ([field, 'today'] = today when blank, as the controller does)
 *  - 'branch'      the new branch: an input; 'query:x'; 'record' (an edit keeps the stored branch);
 *                  'account:x' (tbl_account.branch); 'barcode:x' (tbl_item_barcode.branch, also x[]);
 *                  'doc:<kind>:<id spec>' (that document's branch); a list = every one of them;
 *                  missing = a document without a branch (global closing date only)
 *  - 'when'        only when this submit button is posted (the controller's $request->has(...))
 *  - 'delete'      ajaxdelete: the document is DELETE_TYPES[type] / id
 *  - 'methods'     default POST
 * Specs are request inputs unless prefixed 'query:' (the form posts to ?id= / ?branch=).
 *
 * A new classic transaction write route must be listed here (PORTING_GUIDE.md).
 */
class ClosingDateRules
{
    public const FORMS = [
        // invoices (the payment rows use ?branch=)
        'createinvoice' => ['date' => 'date', 'branch' => ['createinvoicebranch', 'query:branch'], 'when' => 'savecreateinvoice'],
        'createinvoice1' => ['date' => 'date', 'branch' => ['createinvoicebranch', 'query:branch'], 'when' => 'savecreateinvoice'],
        'createinvoice2' => ['date' => 'date', 'branch' => ['createinvoicebranch', 'query:branch'], 'when' => 'savecreateinvoice'],
        'createinvoicewholesale' => ['date' => ['date', 'today'], 'branch' => 'createinvoicebranch', 'when' => 'savecreateinvoice'],
        'editinvoice' => ['doc' => 'invoice', 'id' => 'query:id', 'date' => 'date', 'branch' => 'record', 'when' => 'saveeditinvoice'],
        // FTA plan F8: a debit note is dated in the branch of its invoice
        'debitnote' => ['date' => 'date', 'branch' => 'doc:invoice:query:invoice', 'when' => 'savedebitnote'],
        'editinvoice1' => ['doc' => 'invoice', 'id' => 'query:id', 'date' => 'date', 'branch' => 'record', 'when' => 'saveeditinvoice'],
        'editinvoice2' => ['doc' => 'invoice', 'id' => 'query:id', 'date' => 'date', 'branch' => 'record', 'when' => 'saveeditinvoice'],
        // bills
        'enterbill' => ['date' => 'date', 'branch' => ['enterbillbranch', 'query:branch'], 'when' => 'saveenterbill'],
        'enterbill1' => ['date' => 'date', 'branch' => ['enterbillbranch', 'query:branch'], 'when' => 'saveenterbill'],
        'enterbillwholesale' => ['date' => ['date', 'today'], 'branch' => ['enterbillbranch', 'query:branch'], 'when' => 'saveenterbill'],
        'editbill' => ['doc' => 'bill', 'id' => 'query:id', 'date' => 'date', 'branch' => 'record', 'when' => 'saveeditbill'],
        'editbillwholesale' => ['doc' => 'bill', 'id' => 'query:id', 'date' => ['date', 'today'], 'branch' => 'record', 'when' => 'saveeditbill'],
        // supplier credit applied to a saved bill from its view page: the bill's own date and branch
        'applysuppliercredit' => ['doc' => 'bill', 'id' => 'id', 'when' => 'saveapplysuppliercredit'],
        // returns
        'entersalesreturn' => ['date' => 'date', 'branch' => 'entersalesreturnbranch', 'when' => 'saveentersalesreturn'],
        'entersalesreturn1' => ['date' => 'date', 'branch' => 'entersalesreturnbranch', 'when' => 'saveentersalesreturn'],
        'entersalesreturn2' => ['date' => 'date', 'branch' => 'entersalesreturnbranch', 'when' => 'saveentersalesreturn'],
        'editsalesreturn' => ['doc' => 'sales_return', 'id' => 'query:id', 'date' => 'date', 'branch' => 'record', 'when' => 'saveeditsalesreturn'],
        'enterpurchasereturn' => ['date' => 'date', 'branch' => 'createpurchasereturnbranch', 'when' => 'savecreatepurchasereturn'],
        'editpurchasereturn' => ['doc' => 'purchase_return', 'id' => 'query:id', 'date' => 'date', 'branch' => 'record', 'when' => 'saveeditpurchasereturn'],
        // metal exchanges, fixings
        'exchangemetal' => ['date' => 'date', 'branch' => 'exchangemetalbranch', 'when' => 'saveexchangemetal'],
        // metal revaluation: saving a DRAFT and posting it are both dated writes
        'metalrevaluation' => ['date' => 'date', 'branch' => 'metalrevaluationbranch', 'when' => 'savemetalrevaluation'],
        'metalrevaluationnonbarcode' => ['date' => 'date', 'branch' => 'metalrevaluationbranch', 'when' => 'savemetalrevaluation'],
        'postmetalrevaluation' => ['doc' => 'metal_revaluation', 'id' => 'query:id', 'date' => 'date', 'branch' => 'record', 'when' => 'postmetalrevaluation'],
        'editexchangemetal' => ['doc' => 'exchange_metal', 'id' => 'query:id', 'date' => 'date', 'branch' => 'record', 'when' => 'saveeditexchangemetal'],
        'fixmetal' => ['date' => 'date', 'branch' => 'fixmetalbranch', 'when' => 'savefixmetal'],
        'editfixing' => ['doc' => 'fix_metal', 'id' => 'query:id', 'date' => 'date', 'branch' => 'fixmetalbranch', 'when' => 'saveeditfixmetal'],
        // Purchase Fixing voucher (new, WinGold Next inspired; no legacy file)
        'purchasefixing' => ['date' => 'date', 'branch' => 'purchasefixingbranch', 'when' => 'savepurchasefixing'],
        'editpurchasefixing' => ['doc' => 'purchase_fixing', 'id' => 'query:id', 'date' => 'date', 'branch' => 'record', 'when' => 'saveeditpurchasefixing'],
        // currency / metal transactions, bank transfers
        'entertransactionc' => ['date' => 'date', 'branch' => 'entertransactioncbranch', 'when' => 'saveentertransaction'],
        'edittransactionc' => ['doc' => 'transaction_currency', 'id' => 'query:id', 'date' => 'date', 'branch' => 'record', 'when' => 'saveedittransaction'],
        'entertransactionm' => ['date' => 'date', 'branch' => 'entertransactionmbranch', 'when' => 'saveentertransaction'],
        'edittransactionm' => ['doc' => 'transaction_metal', 'id' => 'query:id', 'date' => 'date', 'branch' => 'edittransactionmbranch', 'when' => 'saveedittransaction'],
        'entertransferbt' => ['date' => 'date', 'branch' => 'account:from_bank_account', 'when' => 'saveenterbanktransfer'],
        'edittransferbt' => ['doc' => 'bank_transfer', 'id' => 'query:id', 'date' => 'date', 'branch' => 'account:from_bank_account', 'when' => 'saveeditbanktransfer'],
        // cheques (editexpense1 / viewexpense1 edit one tbl_expense line: ?id= is the line id)
        'enterexpense' => ['date' => 'date', 'branch' => 'enterexpensebranch', 'when' => 'saveenterexpense'],
        'enterexpense1' => ['date' => 'date', 'branch' => 'enterexpensebranch', 'when' => 'saveenterexpense'],
        'editexpense' => ['doc' => 'expense', 'id' => 'query:id', 'date' => 'date', 'branch' => 'record', 'when' => 'saveeditexpense'],
        'editexpense1' => ['doc' => 'expense_line', 'id' => 'query:id', 'date' => 'date', 'branch' => 'record', 'when' => 'saveeditexpense'],
        'viewexpense1' => ['doc' => 'expense_line', 'id' => 'query:id', 'date' => 'date', 'branch' => 'record', 'when' => 'saveeditexpense'],
        // Income Debit / Credit (port-era, App\Support\IncomeDocument)
        'enterincome' => ['date' => 'date', 'branch' => 'enterincomebranch', 'when' => 'saveenterincome'],
        'editincome' => ['doc' => 'income', 'id' => 'query:id', 'date' => 'date', 'branch' => 'record', 'when' => 'saveeditincome'],
        // journals, metal openings
        'enterjournal' => ['date' => 'date', 'branch' => 'enterjournalbranch', 'when' => 'saveenterjournal'],
        'editjournal' => ['doc' => 'journal', 'id' => 'query:id', 'date' => 'date', 'branch' => 'record', 'when' => 'saveeditjournal'],
        'openmetal' => ['date' => 'date', 'branch' => 'openmetalbranch', 'when' => 'saveopenmetal'],
        'editopening' => ['doc' => 'opening', 'id' => 'query:id', 'date' => 'date', 'branch' => 'record', 'when' => 'saveeditopenning'],
        // orders, stocktakings
        'enterorder' => ['date' => 'date', 'branch' => 'enterorderbranch', 'when' => 'saveenterorder'],
        'editorder' => ['doc' => 'order', 'id' => 'query:id', 'date' => 'date', 'branch' => 'record', 'when' => 'saveeditorder'],
        'newstocktaking' => ['date' => ['date', 'today'], 'branch' => 'query:branch', 'when' => 'savenewstocktaking'],
        'editstocktaking' => ['doc' => 'metal_stocktaking', 'id' => 'query:id', 'date' => ['date', 'today'], 'branch' => 'record', 'when' => 'saveeditstocktaking'],
        // metal transfers (closed when either branch is)
        'modals/modaltransfermetal' => ['date' => 'transfermetaldate', 'branch' => ['frombranchtransfermetal', 'tobranchtransfermetal'], 'when' => 'savetransfermetal'],
        'modals/modaltransfermetalmultiple' => ['date' => 'transfermetalmultipledate', 'branch' => ['barcode:itemdetailsidtransfermetalmultiple', 'tobranchtransfermetalmultiple'], 'when' => 'savetransfermetalmultiple'],
        // layaways, schemes
        'modals/modalenterlayaway' => ['date' => 'enterlayawaydate', 'branch' => 'barcode:itemdetailsidenterlayaway'],
        'modals/modalenterlayawaypayment' => ['date' => 'layawaypaymentdate', 'branch' => 'doc:layaway:query:id'],
        'createscheme' => ['date' => ['date', 'today'], 'branch' => 'createschemecbranch', 'when' => 'savecreatescheme'],
        'modals/modaladdschemepayment' => ['date' => 'datereceivepayment', 'branch' => 'doc:scheme:query:id'],
        'schemeparticipantdetail' => ['date' => ['', 'today'], 'branch' => 'doc:scheme:query:id', 'when' => 'closeparticipant'],
        // loans, positions, sales fixings: no branch (global closing date only)
        'enterloan' => ['date' => ['date', 'today'], 'when' => 'saveenterloan'],
        'editloan' => ['doc' => 'loan', 'id' => 'query:id', 'date' => ['date', 'today'], 'when' => 'saveenterloan'],
        'modals/modalenterloanrepayment' => ['date' => 'loanrepaymentdate'],
        'modals/modalopenposition' => ['date' => 'dateopenposition'],
        'modals/modalcloseposition' => ['date' => 'datecloseposition'],
        // Sales Fixing switched off 2026-12-05 (user request) — un-comment to bring it back
        // 'modals/modalsalesfixing' => ['date' => 'datesalesfixing'],
        // ajax writers
        'ajax/ajaxdelete' => ['delete' => true, 'methods' => ['GET', 'POST']],
        'ajax/ajaxvoid' => ['delete' => true], // FTA plan R1.6: a void is guarded exactly like a delete
        'ajax/ajaxsetpartymetalexchange' => ['doc' => 'exchange_metal', 'id' => 'id', 'methods' => ['GET', 'POST']],
    ];

    /**
     * ajaxdelete / LegacyDeleter type => the document it deletes (types not listed are not dated
     * transactions: users, parties, items, locations, a scheme participant row ...).
     */
    public const DELETE_TYPES = [
        9 => 'invoice',
        10 => 'transaction_currency', // currency transactions and layaway payments
        11 => 'transaction_metal',
        12 => 'transfer_metal',
        14 => 'opening',
        15 => 'expense',
        16 => 'bill',
        17 => 'exchange_metal',
        42 => 'metal_revaluation',
        18 => 'bank_transfer',
        19 => 'fix_metal',
        20 => 'metal_stocktaking',
        21 => 'sales_return',
        22 => 'purchase_return',
        23 => 'order',
        24 => 'transaction_currency', // scheme participant payment
        25 => 'scheme_close', // reopen a participant = delete its closing payout
        26 => 'scheme',
        28 => 'layaway',
        29 => 'loan',
        30 => 'loan_repayment',
        32 => 'position',
        33 => 'closed_position',
        36 => 'sold_metal_fixing',
        37 => 'journal',
        45 => 'purchase_fixing',
        46 => 'income', // Income Debit / Credit (App\Support\IncomeDocument)
    ];

    public static function rule(string $path): ?array
    {
        return self::FORMS[trim($path, '/')] ?? null;
    }

    /** The guarded paths classic forms post to (the ajax writers answer 423 instead). */
    public static function formPaths(): array
    {
        return array_values(array_filter(array_keys(self::FORMS), fn ($p) => ! str_starts_with($p, 'ajax/')));
    }

    /**
     * The [date, branch] checks of one classic write request.
     *
     * @param  array<string, mixed>  $input  the posted fields (+ query)
     * @param  array<string, mixed>  $query  the query string
     * @return list<array{0: ?string, 1: ?int}>
     */
    public static function checksFor(string $path, array $input, array $query): array
    {
        $rule = self::rule($path);
        if ($rule === null) {
            return [];
        }
        $closing = ClosingDate::instance();

        if (! empty($rule['delete'])) {
            $kind = self::DELETE_TYPES[(int) ($input['type'] ?? 0)] ?? null;

            return $kind ? $closing->documentChecks($kind, $input['id'] ?? 0) : [];
        }
        if (isset($rule['when']) && ! array_key_exists($rule['when'], $input)) {
            return []; // the controller writes nothing without its save button
        }

        $stored = isset($rule['doc']) ? $closing->documentChecks($rule['doc'], self::value($rule['id'], $input, $query)) : [];
        if (! isset($rule['date'])) {
            return $stored;
        }

        [$field, $fallback] = array_pad((array) $rule['date'], 2, null);
        $date = $field === '' ? null : self::value($field, $input, $query);
        if (blank($date) && $fallback === 'today') {
            $date = date('Y-m-d');
        }

        return array_merge($stored, ClosingDate::at($date, self::branches($rule['branch'] ?? null, $input, $query, $stored)));
    }

    /**
     * @param  list<array{0: ?string, 1: ?int}>  $stored
     * @return array<int|null>
     */
    protected static function branches(string|array|null $spec, array $input, array $query, array $stored): array
    {
        if ($spec === null) {
            return [null];
        }
        $closing = ClosingDate::instance();

        $out = [];
        foreach ((array) $spec as $s) {
            if ($s === 'record') {
                array_push($out, ...array_column($stored, 1));
            } elseif (str_starts_with($s, 'account:')) {
                $out[] = $closing->accountBranch(self::value(substr($s, 8), $input, $query));
            } elseif (str_starts_with($s, 'barcode:')) {
                foreach ((array) self::value(substr($s, 8), $input, $query) as $id) {
                    $out[] = (int) DB::table('tbl_item_barcode')->where('id', (int) $id)->value('branch');
                }
            } elseif (str_starts_with($s, 'doc:')) {
                [, $kind, $idSpec] = explode(':', $s, 3);
                array_push($out, ...array_column($closing->documentChecks($kind, self::value($idSpec, $input, $query)), 1));
            } else {
                $out[] = (int) self::value($s, $input, $query);
            }
        }

        return array_values(array_unique(array_map(fn ($b) => $b ?: null, $out), SORT_REGULAR)) ?: [null];
    }

    public static function value(string $spec, array $input, array $query): mixed
    {
        return str_starts_with($spec, 'query:') ? ($query[substr($spec, 6)] ?? null) : ($input[$spec] ?? null);
    }
}
