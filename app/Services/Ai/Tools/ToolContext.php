<?php

namespace App\Services\Ai\Tools;

use App\Services\Ai\ResultStore;
use App\Support\Legacy;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * What a tool knows about the question it runs for: the conversation (and its saved results), the
 * user's branch limit, and the reports created during the question (the chat shows a card for each).
 */
class ToolContext
{
    /** @var array<int, array{uuid: string, title: string, rows: int}> */
    public array $reports = [];

    /** @var array<int, array<string, mixed>> drafts prepared during the question (a "Review & save" card each) */
    public array $drafts = [];

    /** @var array<int, array<string, mixed>> reminders created during the question (a card with Undo each) */
    public array $reminders = [];

    public readonly ResultStore $results;

    public function __construct(public readonly int $conversationId, public readonly int $userId)
    {
        $this->results = new ResultStore($conversationId);
    }

    /** A user tied to one branch always gets that branch; others the one asked for, or null = all. */
    public function branch(?int $requested): ?int
    {
        $own = Legacy::branch();
        if ($own !== 0) {
            return $own;
        }

        return $requested !== null && $requested > 0 ? $requested : null;
    }

    public function allBranches(): bool
    {
        return Legacy::branch() === 0;
    }

    /** @return array{0: string, 1: string} from, to as Y-m-d */
    public function period(?string $from, ?string $to): array
    {
        $parse = function (?string $date, Carbon $default): string {
            if ($date === null || trim($date) === '') {
                return $default->format('Y-m-d');
            }
            try {
                return Carbon::createFromFormat('!Y-m-d', trim($date))->format('Y-m-d');
            } catch (\Throwable) {
                throw new RuntimeException("Date \"$date\" is not YYYY-MM-DD.");
            }
        };

        $start = $parse($from, now()->startOfMonth());
        $end = $parse($to, now());
        if ($start > $end) {
            [$start, $end] = [$end, $start];
        }

        return [$start, $end];
    }
}
