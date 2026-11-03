<?php

namespace App\Services\Ai;

use App\Support\Legacy;
use App\Support\LegacyAccess;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The AI Assistant's audit trail (tbl_ai_audit). Append-only: the application never updates or
 * deletes a row. Events:
 *
 *   question · answer · tool · blocked · refusal · error · report.created · report.opened ·
 *   navigate · conversation.deleted · settings.changed · policy.changed
 *
 * Recording never breaks the chat: a failure to write is reported and swallowed.
 */
class AiAudit
{
    public const EVENTS = [
        'question' => 'Question asked',
        'answer' => 'Answer given',
        'tool' => 'Tool used',
        'blocked' => 'Stopped by a budget',
        'refusal' => 'Declined',
        'error' => 'Error',
        'report.created' => 'Report created',
        'report.opened' => 'Report printed / downloaded',
        'navigate' => 'Page opened with /go',
        'draft.created' => 'Draft prepared',
        'draft.opened' => 'Draft opened in its form',
        'draft.saved' => 'Draft saved by the user',
        'draft.discarded' => 'Draft discarded',
        'security.flagged' => 'Security warning (possible misuse)',
        'reminder.created' => 'Reminder added',
        'reminder.undone' => 'Reminder undone',
        'file.uploaded' => 'File attached',
        'file.opened' => 'Attached file viewed',
        'conversation.deleted' => 'Chat deleted (hidden)',
        'settings.changed' => 'AI settings changed',
        'policy.changed' => 'Privacy & policy changed',
    ];

    /** @param  array<string, mixed>|string|null  $detail */
    public static function log(string $event, ?string $subject = null, array|string|null $detail = null, string $outcome = 'ok', ?int $conversationId = null, ?int $durationMs = null): void
    {
        try {
            DB::table('tbl_ai_audit')->insert([
                'userid' => Legacy::userId(),
                'conversation_id' => $conversationId,
                'event' => $event,
                'subject' => $subject !== null ? mb_substr($subject, 0, 120) : null,
                'outcome' => $outcome,
                'detail' => $detail === null ? null : (is_string($detail) ? $detail : json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR)),
                'duration_ms' => $durationMs,
                'ip' => request()?->ip(),
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * The AI Audit Log page of both UIs, newest first (oldest first for one conversation: its transcript).
     *
     * @param  array{from?: ?string, to?: ?string, user?: ?int, event?: ?string, conversation?: ?int, outcome?: ?string}  $filters
     */
    public static function search(array $filters, int $perPage = 50): LengthAwarePaginator
    {
        $conversation = (int) ($filters['conversation'] ?? 0);
        $users = DB::table('tbl_user')->pluck('username', 'userid');

        return DB::table('tbl_ai_audit')
            ->when($conversation > 0, fn ($q) => $q->where('conversation_id', $conversation)->orderBy('id'),
                fn ($q) => $q->whereBetween('created_at', [($filters['from'] ?? now()->subDays(30)->format('Y-m-d')).' 00:00:00', ($filters['to'] ?? now()->format('Y-m-d')).' 23:59:59'])->orderByDesc('id'))
            ->when(filled($filters['user'] ?? null), fn ($q) => $q->where('userid', (int) $filters['user']))
            ->when(filled($filters['event'] ?? null), fn ($q) => $q->where('event', (string) $filters['event']))
            ->when(filled($filters['outcome'] ?? null), fn ($q) => $q->where('outcome', (string) $filters['outcome']))
            ->paginate($perPage)
            ->through(function ($row) use ($users) {
                $row->username = $users[$row->userid] ?? ('#'.$row->userid);
                $row->event_label = self::EVENTS[$row->event] ?? $row->event;
                $row->detail_data = $row->detail !== null ? json_decode($row->detail, true) : null;

                return $row;
            });
    }

    /** Who may open the AI Audit Log: admins and roles given page.aiaudit. */
    public static function allowed(): bool
    {
        return LegacyAccess::allows('aiaudit');
    }

    /**
     * What changed between two settings snapshots (the policy text is logged in full, as its own event).
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public static function settingsChanged(array $before, array $after): void
    {
        $changes = [];
        foreach ($after as $key => $value) {
            if ($key === 'ai_policy_text') {
                continue;
            }
            $old = $before[$key] ?? null;
            if ((string) json_encode($old) !== (string) json_encode($value) && ! ($old == $value && is_numeric($old) && is_numeric($value))) {
                $changes[$key] = ['from' => $old, 'to' => $value];
            }
        }
        if ($changes !== []) {
            self::log('settings.changed', implode(', ', array_keys($changes)), $changes);
        }

        $oldPolicy = (string) ($before['ai_policy_text'] ?? '');
        $newPolicy = (string) ($after['ai_policy_text'] ?? '');
        if (array_key_exists('ai_policy_text', $after) && $oldPolicy !== $newPolicy) {
            self::log('policy.changed', $newPolicy === '' ? 'removed' : 'updated', ['from' => $oldPolicy, 'to' => $newPolicy]);
        }
    }
}
