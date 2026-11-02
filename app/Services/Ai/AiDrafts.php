<?php

namespace App\Services\Ai;

use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Resources\TransactionCurrencies\TransactionCurrencyResource;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Transactions the AI Assistant prepares and a person approves (tbl_ai_draft). The assistant only
 * stores the draft; "Review & save" opens the software's own form with it filled in, and nothing
 * reaches the books until the user saves that form — with all of its usual checks and calculations.
 * The draft is then linked to the saved document. Every step is in the audit trail
 * (draft.created → draft.opened → draft.saved / draft.discarded).
 */
class AiDrafts
{
    /** kind => [label, permission to create it, the form it opens in] */
    public const KINDS = [
        'receive_money' => ['Receive money', 'transaction_currency.create', 'transaction'],
        'pay_money' => ['Pay money', 'transaction_currency.create', 'transaction'],
        'sales_invoice' => ['Sales invoice', 'invoice.create', 'invoice'],
    ];

    public const DAYS = 7;

    /** @param  array<string, mixed>  $payload  the form state to fill in */
    public static function create(string $kind, int $branch, string $summary, array $payload, ?int $conversationId): array
    {
        $uuid = (string) Str::uuid();
        DB::table('tbl_ai_draft')->insert([
            'uuid' => $uuid,
            'userid' => Legacy::userId(),
            'conversation_id' => $conversationId,
            'kind' => $kind,
            'branch' => $branch,
            'summary' => mb_substr($summary, 0, 255),
            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'status' => 'pending',
            'created_at' => now(),
            'expires_at' => now()->addDays(self::DAYS),
        ]);
        AiAudit::log('draft.created', $kind, ['uuid' => $uuid, 'summary' => $summary, 'payload' => $payload], 'ok', $conversationId);

        return self::card($uuid);
    }

    /** The current user's draft, while it can still be opened / saved (pending or opened, not expired). */
    public static function find(?string $uuid, ?string $kind = null): ?object
    {
        if (! is_string($uuid) || ! Str::isUuid($uuid)) {
            return null;
        }
        $draft = DB::table('tbl_ai_draft')->where('uuid', $uuid)->where('userid', Legacy::userId())
            ->whereIn('status', ['pending', 'opened'])->where('expires_at', '>', now())
            ->when($kind !== null, fn ($q) => $q->where('kind', $kind))->first();
        if ($draft !== null) {
            $draft->payload = json_decode($draft->payload, true) ?: [];
        }

        return $draft;
    }

    /** A form opened with the draft (recorded once). Returns the payload, or null when there is none to use. */
    public static function open(?string $uuid, array $kinds): ?array
    {
        $draft = self::find($uuid);
        if ($draft === null || ! in_array($draft->kind, $kinds, true)) {
            return null;
        }
        if ($draft->status === 'pending') {
            DB::table('tbl_ai_draft')->where('id', $draft->id)->update(['status' => 'opened', 'opened_at' => now()]);
            AiAudit::log('draft.opened', $draft->kind, ['uuid' => $draft->uuid], 'ok', $draft->conversation_id);
        }

        return ['kind' => $draft->kind] + $draft->payload;
    }

    /** The user saved the form the draft was opened in: link the document. */
    public static function saved(?string $uuid, string $table, int|string $id): void
    {
        try {
            $draft = self::find($uuid);
            if ($draft === null) {
                return;
            }
            DB::table('tbl_ai_draft')->where('id', $draft->id)->update(['status' => 'saved', 'decided_at' => now(), 'document_table' => $table, 'document_id' => (int) $id]);
            AiAudit::log('draft.saved', $draft->kind, ['uuid' => $draft->uuid, 'document' => $table.'#'.$id], 'ok', $draft->conversation_id);
        } catch (Throwable $e) {
            report($e); // never break the user's save
        }
    }

    public static function discard(string $uuid): bool
    {
        $draft = self::find($uuid);
        if ($draft === null) {
            return false;
        }
        DB::table('tbl_ai_draft')->where('id', $draft->id)->update(['status' => 'discarded', 'decided_at' => now()]);
        AiAudit::log('draft.discarded', $draft->kind, ['uuid' => $draft->uuid], 'ok', $draft->conversation_id);

        return true;
    }

    public static function mayCreate(string $kind): bool
    {
        return isset(self::KINDS[$kind]) && LegacyAccess::can(self::KINDS[$kind][1]);
    }

    /**
     * What the chat shows: the summary, the state and where "Review & save" goes in each UI.
     *
     * @return array{uuid: string, kind: string, label: string, summary: string, status: string, urls: array{classic: string, filament: string}, document: ?string}
     */
    public static function card(string $uuid): array
    {
        $draft = DB::table('tbl_ai_draft')->where('uuid', $uuid)->first();
        $form = self::KINDS[$draft->kind][2] ?? 'transaction';

        if ($form === 'invoice') {
            // the panel's invoice form computes every line and total itself; both UIs use it
            $url = CreateInvoice::getUrl(['branch' => $draft->branch, 'ai_draft' => $uuid]);
            $urls = ['classic' => $url, 'filament' => $url];
        } else {
            $urls = [
                'classic' => url('/entertransactionc?branch='.$draft->branch.'&ai_draft='.$uuid),
                'filament' => TransactionCurrencyResource::getUrl('index', ['ai_draft' => $uuid]),
            ];
        }

        $expired = $draft->expires_at !== null && $draft->expires_at < now() && in_array($draft->status, ['pending', 'opened'], true);

        return [
            'uuid' => $uuid,
            'kind' => $draft->kind,
            'label' => self::KINDS[$draft->kind][0] ?? $draft->kind,
            'summary' => $draft->summary,
            'status' => $expired ? 'expired' : $draft->status,
            'urls' => $urls,
            'document' => $draft->document_table ? self::documentLabel($draft->document_table, (int) $draft->document_id) : null,
        ];
    }

    private static function documentLabel(string $table, int $id): string
    {
        return match ($table) {
            'tbl_invoice' => 'Invoice #'.$id,
            'tbl_transaction_currency' => 'Transaction #'.$id,
            default => $table.' #'.$id,
        };
    }
}
