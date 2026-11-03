<?php

namespace App\Services\Ai;

use App\Filament\Resources\Bills\Pages\CreateBill;
use App\Filament\Resources\Bills\Pages\CreateBillWholesale;
use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Resources\TransactionCurrencies\TransactionCurrencyResource;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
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
        'purchase_bill' => ['Purchase bill', 'bill.create', 'bill'],
    ];

    /** Words a supplier's printed name carries that say nothing about which party it is. */
    private const NAME_NOISE = ['gold', 'jewellery', 'jewelry', 'jewellers', 'jewelers', 'trading', 'llc', 'l.l.c', 'ltd', 'co', 'company', 'est', 'establishment', 'fze', 'fzc', 'fzco', 'dmcc', 'the', 'and', 'for', 'of', 'general', 'refinery', 'international', 'group'];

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
            // a draft read from a supplier's invoice: the original goes with the document's attachments
            AiFiles::attachToDocument($draft->payload['source_file'] ?? null, $table, $id);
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
     * The party a draft is for: by its id (tbl_party.id, from list_records or the user — the only way
     * to tell two parties of the same name apart), else from the name the user said or the supplier
     * printed: an exact name, then a name containing it, then (for a printed company name) every
     * distinctive word of it. As in the forms, a document's party belongs to the document's branch.
     * Several or none is an error the assistant passes on, so it asks the user instead of guessing.
     *
     * @return array{0: object, 1: int} the party row and the branch of the document
     */
    public static function party(string $name, ?int $branch, int $id = 0): array
    {
        $name = trim($name);
        $columns = ['id', 'party_name', 'branch', 'currency'];
        // "1347" or "#1347" given as the name is an id too
        if ($id <= 0 && preg_match('/^#?\s*(\d+)$/', $name, $m)) {
            $id = (int) $m[1];
        }

        if ($id > 0) {
            $party = DB::table('tbl_party')->where('id', $id)->first($columns);
            if ($party === null) {
                throw new RuntimeException("No party has id $id. Ask the user for the party (list_records parties shows the ids).");
            }
            if ($branch !== null && (int) $party->branch !== $branch) {
                throw new RuntimeException('Party '.self::partyLabel($party).' belongs to branch '.fetchbranchname($party->branch).', not '.fetchbranchname($branch)
                    .': a document of a branch is only for that branch\'s parties. Ask the user whether to make it in '.fetchbranchname($party->branch).' (branch '.$party->branch.'), or which party of '.fetchbranchname($branch).' to use.');
            }

            return [$party, $branch ?? (int) $party->branch];
        }

        if ($name === '') {
            throw new RuntimeException('Which customer / supplier? Ask the user for the party name.');
        }

        $query = fn () => DB::table('tbl_party')->when($branch !== null, fn ($q) => $q->where('branch', $branch));
        $like = fn (string $s) => '%'.str_replace(['%', '_'], ['\%', '\_'], $s).'%';

        $found = $query()->whereRaw('LOWER(party_name) = ?', [mb_strtolower($name)])->get($columns);
        if ($found->isEmpty()) {
            $found = $query()->where('party_name', 'like', $like($name))->limit(9)->get($columns);
        }
        if ($found->isEmpty()) {
            $words = array_values(array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($name)) ?: [], fn ($w) => mb_strlen($w) >= 3 && ! in_array($w, self::NAME_NOISE, true)));
            if ($words !== []) {
                $found = $query()->where(function ($q) use ($words, $like) {
                    foreach ($words as $word) {
                        $q->where('party_name', 'like', $like($word));
                    }
                })->limit(9)->get($columns);
            }
        }

        if ($found->isEmpty()) {
            // the name may exist in another branch: say where, instead of "not found" (only to a user
            // who sees every branch; a branch user learns nothing about other branches' parties)
            $elsewhere = $branch === null || Legacy::branch() !== 0 ? collect() : DB::table('tbl_party')->where('branch', '!=', $branch)
                ->where('party_name', 'like', $like($name))->limit(6)->get($columns);
            throw new RuntimeException("No party matches \"$name\"".($branch !== null ? ' in branch '.fetchbranchname($branch) : '').'.'
                .($elsewhere->isNotEmpty() ? ' Other branches have: '.$elsewhere->map(fn ($p) => self::partyLabel($p))->implode('; ').'. A document of a branch is only for that branch\'s parties: ask the user which branch to use.' : ' Ask the user for the exact name, or to add the party first.'));
        }
        if ($found->count() > 1) {
            throw new RuntimeException("\"$name\" matches several parties: ".$found->take(8)->map(fn ($p) => self::partyLabel($p))->implode('; ')
                .'. Ask the user which one (same names differ only by id), then pass its party id.');
        }

        $party = $found->first();

        return [$party, $branch ?? (int) $party->branch];
    }

    /** "FARHAD SAYED (id 1347, BR3-SRC, AED)": what tells two parties of the same name apart. */
    private static function partyLabel(object $party): string
    {
        return $party->party_name.' (id '.$party->id.', '.fetchbranchname($party->branch).', '.fetchcurrencyabb($party->currency).')';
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
        } elseif ($form === 'bill') {
            // Enter Bill Wholesale (making per gram) or Enter Bill (a price per line), in the panel for both UIs
            $wholesale = (json_decode((string) $draft->payload, true)['form'] ?? 'wholesale') === 'wholesale';
            $url = $wholesale
                ? CreateBillWholesale::getUrl(['branch' => $draft->branch, 'ai_draft' => $uuid])
                : CreateBill::getUrl(['branch' => $draft->branch, 'ai_draft' => $uuid]);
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
            'tbl_bill' => 'Bill #'.$id,
            'tbl_transaction_currency' => 'Transaction #'.$id,
            default => $table.' #'.$id,
        };
    }
}
