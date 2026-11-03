<?php

namespace App\Services\Ai\Tools;

use App\Services\Ai\AiReminders;

/**
 * Adds a reminder (Reminders > Add Reminder): a date and a memo every user sees in the top bar until
 * that date. Not money, so it is created directly — with the user's reminder.create permission, in
 * the audit trail, and with an Undo on the chat card (App\Services\Ai\AiReminders).
 */
class CreateReminder extends Tool
{
    public function name(): string
    {
        return 'create_reminder';
    }

    public function description(): string
    {
        return 'Add a company reminder: a dated note every user sees in the top bar, counting down to its date (a date only, no time). Use it when the user asks to be reminded or to set a reminder. '
            .'date: the day it is due, YYYY-MM-DD, today or later (work relative days such as "next Monday" out from the date in the context line and say the date in your answer). '
            .'memo: what to remember, in the user\'s words, including names, amounts or document numbers they gave. One call per reminder. The user gets a card with Undo.';
    }

    protected function properties(): array
    {
        return [
            'date' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
            'memo' => ['type' => 'string'],
        ];
    }

    /** It adds a reminder row (tbl_reminder) — not money, undoable — besides its own audit row. */
    public function readOnly(): bool
    {
        return false;
    }

    public function insertsInto(): array
    {
        return ['tbl_reminder'];
    }

    public function status(array $input): string
    {
        return 'Adding the reminder…';
    }

    public function run(array $input, ToolContext $context): string
    {
        $card = AiReminders::create(trim((string) ($input['date'] ?? '')), (string) ($input['memo'] ?? ''), $context->conversationId);
        $context->reminders[] = $card;

        return (! empty($card['already']) ? 'This reminder already exists (not added twice): ' : 'Reminder added: ')
            .$card['label'].' — '.$card['memo']
            .'. Every user sees it in the top bar until that date; the user has a card with Undo. Confirm the date in your answer.';
    }
}
