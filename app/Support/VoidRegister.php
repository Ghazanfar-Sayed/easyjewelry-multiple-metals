<?php

namespace App\Support;

use App\Services\BillAuditService;
use App\Services\Deletion\LegacyDeleter;
use App\Services\InvoiceAuditService;
use App\Services\PurchaseReturnAuditService;
use App\Services\SalesReturnAuditService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * FTA plan F16: voiding a numbered tax document. An invoice, sales return, bill or purchase return is
 * never deleted silently: the delete (Filament delete actions, classic ajaxdelete) asks for a reason, and
 * the document's number, date, party, amounts, reason, user and time are kept in tbl_voided_document — so
 * a number is never reused and every gap in a sequence is explained (QuickBooks: Void keeps the number).
 * The delete itself still reverses stock, payments and fixings as before (LegacyDeleter / ajaxdelete),
 * and the audit log keeps the full document as it was.
 *
 * Since 2026-12-26 every other transaction needs a reason too and is kept in the same register
 * (App\Support\DeletedTransaction): it is QuickBooks' "Voided/Deleted Transactions" report.
 *
 * The row is written from the "Deleted" audit record, inside the delete's transaction: if it cannot be
 * written the delete is rolled back.
 */
class VoidRegister
{
    /** ajaxdelete / LegacyDeleter type => kind */
    public const TYPES = [
        LegacyDeleter::INVOICE => 'invoice',
        LegacyDeleter::BILL => 'bill',
        LegacyDeleter::SALES_RETURN => 'salesreturn',
        LegacyDeleter::PURCHASE_RETURN => 'purchasereturn',
    ];

    /** audit service => [kind, label, number prefix of a Fix document, of an Unfix one] */
    public const AUDITS = [
        InvoiceAuditService::class => ['invoice', 'Invoice', 'MSF', 'MSU'],
        SalesReturnAuditService::class => ['salesreturn', 'Sales return (tax credit note)', 'MSRF', 'MSRU'],
        BillAuditService::class => ['bill', 'Bill', 'MPF', 'MPU'],
        PurchaseReturnAuditService::class => ['purchasereturn', 'Purchase return (debit note)', 'MPRF', 'MPRU'],
    ];

    public const MAX_REASON = 255;

    private static ?string $reason = null;

    /** Does deleting this ajaxdelete / LegacyDeleter type void a numbered document (and need a reason)? */
    public static function voids(int $type): bool
    {
        return isset(self::TYPES[$type]);
    }

    /** Is this ajaxdelete / LegacyDeleter type a transaction? Then it is not deleted without a reason. */
    public static function needsReason(int $type): bool
    {
        return self::voids($type) || isset(DeletedTransaction::TYPES[$type]);
    }

    /** Why this delete is refused for want of a reason, or null when it has one (or needs none). */
    public static function missingReason(int $type): ?string
    {
        if (! self::needsReason($type) || self::reason() !== null) {
            return null;
        }

        return self::voids($type) ? 'Enter the reason for voiding it.' : 'Enter the reason for deleting it.';
    }

    /** The reason given for the void about to happen (Filament delete actions, classic ajaxdelete). */
    public static function setReason(?string $reason): void
    {
        self::$reason = trim((string) $reason) !== '' ? mb_substr(trim((string) $reason), 0, self::MAX_REASON) : null;
    }

    /** The reason given for this delete (set by the Filament delete action or classic ajaxdelete), or null. */
    public static function reason(): ?string
    {
        return self::$reason;
    }

    /** The "Deleted" audit record of a numbered document: keep it in the register (else a no-op). */
    public static function record(string $auditClass, int $id, string $action, ?array $before, int $userId): void
    {
        // Deleted: the document is gone; Voided (FTA plan R1.6): it stays under its number at zero
        if (! in_array($action, ['Deleted', 'Voided'], true) || ! isset(self::AUDITS[$auditClass]) || $id <= 0 || ! $before) {
            return;
        }
        [$kind, $label, $fix, $unfix] = self::AUDITS[$auditClass];
        $reason = self::reason();
        if ($reason === null) {
            throw new RuntimeException('Enter the reason for voiding the '.strtolower($label).'.');
        }

        $isFix = ($before['type'] ?? null) === 'Fix' || (string) ($before['type'] ?? '') === '2';
        $number = ($isFix ? $fix : $unfix).'-'.$id;
        if ($kind === 'invoice' && $action === 'Voided' && DebitNote::isDebitNote(DB::table('tbl_invoice')->where('id', $id)->first())) {
            $number = DebitNote::number((object) ['id' => $id]); // FTA plan F8: its own series
        }
        DB::table('tbl_voided_document')->updateOrInsert(['kind' => $kind, 'document_id' => $id], [
            'number' => $number,
            'document_date' => ($before['date'] ?? '') ?: null,
            'party_name' => $before['party_name'] ?? null,
            'branch' => (int) ($before['branch_id'] ?? 0),
            'currency' => $before['currency'] ?? null,
            'total' => (float) ($before['total'] ?? 0),
            'vat' => (float) ($before['vat'] ?? 0),
            'reason' => $reason,
            'voided_by' => $userId,
            'voided_at' => date('Y-m-d H:i:s'),
            'snapshot_json' => json_encode($before),
        ]);
        // the reason is forgotten by the delete itself, once done: the audit summary reads it after this
    }

    /**
     * FTA plan R1.6: how the document was voided — kept under its number at zero (Void) or removed
     * (Delete; only this register and the audit log keep it).
     */
    public static function status(object $row): string
    {
        $type = VoidedDocument::typeOf((string) $row->kind);
        $kept = $type !== null && DB::table(VoidedDocument::TYPES[$type][1])->where('id', (int) $row->document_id)->whereNotNull('voided_at')->exists();

        return $kept ? 'Void (kept at zero)' : 'Deleted';
    }

    /** The label of a kind ('Invoice', 'Bill', ...). */
    public static function label(string $kind): string
    {
        foreach (self::AUDITS as [$k, $label]) {
            if ($k === $kind) {
                return $label;
            }
        }

        return DeletedTransaction::labels()[$kind] ?? $kind;
    }

    /** The kinds of numbered documents: the FTA's register. @return list<string> */
    public static function documentKinds(): array
    {
        return array_column(self::AUDITS, 0);
    }

    /**
     * The kinds the signed-in user finds in the register, for its Document filter: the numbered documents
     * and the transactions whose lists their role opens.
     *
     * @return array<string, string> kind => label
     */
    public static function kindOptions(): array
    {
        $options = [];
        foreach ([...self::documentKinds(), ...DeletedTransaction::visibleKinds()] as $kind) {
            $options[$kind] = self::label($kind);
        }

        return $options;
    }

    /** Is this kind a numbered tax document (and not another deleted transaction)? */
    public static function isDocument(string $kind): bool
    {
        return in_array($kind, self::documentKinds(), true);
    }

    /** The kinds to list for the Document filter: the one chosen, else every kind the user may see. @return list<string> */
    public static function kindsFor(?string $kind): array
    {
        $visible = array_keys(self::kindOptions());

        return (string) $kind === '' ? $visible : array_values(array_intersect($visible, [$kind]));
    }

    /** "AED 1,250.00", "12.500 g", or '' for a transaction without a figure of its own (an order). */
    public static function amount(object $row): string
    {
        $total = (float) $row->total;
        if ($row->currency === DeletedTransaction::GRAMS) {
            return number_format($total, (int) cfg('weight_accuracy', 3)).' g';
        }
        if ($total == 0.0 && (string) $row->currency === '') {
            return '';
        }

        return trim($row->currency.' '.number_format($total, (int) cfg('amount_accuracy', 2)));
    }

    /**
     * The register, newest first.
     *
     * @param  list<string>|null  $kinds  only these kinds (null = every kind)
     * @return list<object>
     */
    public static function list(?string $from = null, ?string $to = null, ?int $branch = null, ?array $kinds = null): array
    {
        return DB::table('tbl_voided_document as v')
            ->leftJoin('tbl_user as u', 'u.userid', '=', 'v.voided_by')
            ->when($from, fn ($q) => $q->where('v.voided_at', '>=', $from.' 00:00:00'))
            ->when($to, fn ($q) => $q->where('v.voided_at', '<=', $to.' 23:59:59'))
            ->when($branch, fn ($q) => $q->where('v.branch', $branch))
            ->when($kinds !== null, fn ($q) => $q->whereIn('v.kind', $kinds))
            ->orderByDesc('v.voided_at')->orderByDesc('v.id')
            ->get(['v.*', 'u.username'])->all();
    }
}
