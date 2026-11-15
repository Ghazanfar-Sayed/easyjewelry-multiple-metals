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
        if ($action !== 'Deleted' || ! isset(self::AUDITS[$auditClass]) || $id <= 0 || ! $before) {
            return;
        }
        [$kind, $label, $fix, $unfix] = self::AUDITS[$auditClass];
        $reason = self::reason();
        if ($reason === null) {
            throw new RuntimeException('Enter the reason for voiding the '.strtolower($label).'.');
        }

        $isFix = ($before['type'] ?? null) === 'Fix' || (string) ($before['type'] ?? '') === '2';
        DB::table('tbl_voided_document')->updateOrInsert(['kind' => $kind, 'document_id' => $id], [
            'number' => ($isFix ? $fix : $unfix).'-'.$id,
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
        self::$reason = null; // one reason, one void
    }

    /** The label of a kind ('Invoice', 'Bill', ...). */
    public static function label(string $kind): string
    {
        foreach (self::AUDITS as [$k, $label]) {
            if ($k === $kind) {
                return $label;
            }
        }

        return $kind;
    }

    /**
     * The register, newest first.
     *
     * @return list<object>
     */
    public static function list(?string $from = null, ?string $to = null, ?int $branch = null): array
    {
        return DB::table('tbl_voided_document as v')
            ->leftJoin('tbl_user as u', 'u.userid', '=', 'v.voided_by')
            ->when($from, fn ($q) => $q->where('v.voided_at', '>=', $from.' 00:00:00'))
            ->when($to, fn ($q) => $q->where('v.voided_at', '<=', $to.' 23:59:59'))
            ->when($branch, fn ($q) => $q->where('v.branch', $branch))
            ->orderByDesc('v.voided_at')->orderByDesc('v.id')
            ->get(['v.*', 'u.username'])->all();
    }
}
