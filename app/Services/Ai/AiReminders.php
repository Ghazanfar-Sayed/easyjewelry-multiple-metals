<?php

namespace App\Services\Ai;

use App\Filament\Resources\Reminders\ReminderResource;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Reminders the AI Assistant adds (tbl_reminder, the same rows as Reminders > Add Reminder: a date
 * and a memo every user sees in the top bar until that date). A reminder is not money, so it is
 * created directly — with the user's own reminder.create permission, in the audit trail
 * (reminder.created → reminder.undone) and with an Undo on its chat card while nobody changed it.
 */
class AiReminders
{
    /** How far ahead a reminder may be set (a typo in the year should not hide it for decades). */
    public const MAX_YEARS = 5;

    public static function mayCreate(): bool
    {
        return LegacyAccess::can('reminder.create');
    }

    /** @return array<string, mixed> the card */
    public static function create(string $date, string $memo, ?int $conversationId): array
    {
        if (! self::mayCreate()) {
            throw new RuntimeException('This user\'s role may not add reminders (permission reminder.create). Tell the user to ask an admin.');
        }
        $time = strtotime($date);
        if ($time === false || date('Y-m-d', $time) !== $date) {
            throw new RuntimeException('Give the reminder date as YYYY-MM-DD.');
        }
        if ($date < date('Y-m-d')) {
            throw new RuntimeException('That date is in the past; a reminder shows until its date. Ask the user which date they mean.');
        }
        if ($date > date('Y-m-d', strtotime('+'.self::MAX_YEARS.' years'))) {
            throw new RuntimeException('That date is more than '.self::MAX_YEARS.' years ahead. Ask the user to confirm the date.');
        }
        $memo = trim(preg_replace('/\s+/u', ' ', $memo) ?? $memo);
        if ($memo === '') {
            throw new RuntimeException('What should the reminder say? Ask the user.');
        }
        $memo = mb_substr($memo, 0, 1000);

        // the same reminder twice (a repeated question) is not added again
        $existing = DB::table('tbl_reminder')->where('date', $date)->where('memo', $memo)->value('id');
        if ($existing !== null) {
            return self::card((int) $existing) + ['already' => true];
        }

        $id = (int) DB::table('tbl_reminder')->insertGetId([
            'date' => $date,
            'memo' => $memo,
            'creator' => Legacy::userId(),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        AiAudit::log('reminder.created', self::subject($id), ['id' => $id, 'date' => $date, 'memo' => $memo], 'ok', $conversationId);

        return self::card($id);
    }

    /**
     * What the chat shows. status: set (Undo offered while it is as the assistant wrote it and the
     * user is the one who asked), changed (edited since), undone, deleted.
     *
     * @return array{id: int, date: string, label: string, memo: string, status: string, undo: bool, urls: array{classic: string, filament: string}}
     */
    public static function card(int $id): array
    {
        $created = self::created($id);
        $row = DB::table('tbl_reminder')->where('id', $id)->first(['date', 'memo']);
        $date = (string) ($row->date ?? ($created['date'] ?? ''));
        $memo = (string) ($row->memo ?? ($created['memo'] ?? ''));

        $undone = DB::table('tbl_ai_audit')->where('event', 'reminder.undone')->where('subject', self::subject($id))->exists();
        $status = match (true) {
            $undone => 'undone',
            $row === null => 'deleted',
            $created !== null && ($row->date !== $created['date'] || $row->memo !== $created['memo']) => 'changed',
            default => 'set',
        };

        return [
            'id' => $id,
            'date' => $date,
            'label' => $date !== '' ? date('D d/m/Y', strtotime($date)) : '',
            'memo' => $memo,
            'status' => $status,
            'undo' => $status === 'set' && $created !== null && (int) $created['userid'] === Legacy::userId(),
            'urls' => ['classic' => url('/viewreminders'), 'filament' => ReminderResource::getUrl('index')],
        ];
    }

    /** "Undo" on the card: removes the reminder the assistant added for this user, if nobody changed it. */
    public static function undo(int $id): ?array
    {
        $card = self::card($id);
        if (! $card['undo']) {
            return null;
        }
        $created = self::created($id);
        DB::table('tbl_reminder')->where('id', $id)->where('date', $created['date'])->where('memo', $created['memo'])->delete();
        AiAudit::log('reminder.undone', self::subject($id), ['id' => $id, 'date' => $created['date'], 'memo' => $created['memo']], 'ok', $created['conversation_id']);

        return self::card($id);
    }

    /** The reminders the assistant added in a conversation (id + when), for its saved chat. */
    public static function inConversation(int $conversationId): array
    {
        return DB::table('tbl_ai_audit')->where('conversation_id', $conversationId)->where('event', 'reminder.created')
            ->orderBy('id')->get(['detail', 'created_at'])
            ->map(fn ($r) => ['id' => (int) (json_decode((string) $r->detail, true)['id'] ?? 0), 'created_at' => $r->created_at])
            ->all();
    }

    /** @return array{date: string, memo: string, userid: int, conversation_id: ?int}|null as the assistant created it */
    private static function created(int $id): ?array
    {
        $row = DB::table('tbl_ai_audit')->where('event', 'reminder.created')->where('subject', self::subject($id))->orderBy('id')->first(['userid', 'conversation_id', 'detail']);
        if ($row === null) {
            return null;
        }
        $detail = json_decode((string) $row->detail, true) ?: [];

        return ['date' => (string) ($detail['date'] ?? ''), 'memo' => (string) ($detail['memo'] ?? ''), 'userid' => (int) $row->userid, 'conversation_id' => $row->conversation_id !== null ? (int) $row->conversation_id : null];
    }

    private static function subject(int $id): string
    {
        return 'Reminder #'.$id;
    }
}
