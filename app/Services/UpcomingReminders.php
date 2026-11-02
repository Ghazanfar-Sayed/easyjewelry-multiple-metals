<?php

namespace App\Services;

use DateTime;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * The reminders still to come (tbl_reminder), for the classic navbar chips and the Filament
 * reminder box. A reminder belongs to the company rather than to whoever wrote it, so every user
 * sees the same list.
 */
class UpcomingReminders
{
    /** How many reminders the navbars show before the rest fold away. */
    public const VISIBLE = 3;

    /**
     * Due today or later, nearest first. Legacy wording: "Today" / "1 Day" / "N Days", "No memo";
     * due today is shown as urgent.
     *
     * @return array<int, object{days: string, memo: string, date: string, urgent: bool}>
     */
    public static function all(): array
    {
        $today = date('Y-m-d');

        try {
            $reminders = DB::table('tbl_reminder')
                ->select('date', 'memo')
                ->where('date', '>=', $today)
                ->orderBy('date')
                ->orderBy('id')
                ->get();
        } catch (QueryException) {
            return [];
        }

        return $reminders->map(function ($reminder) use ($today) {
            $remainingDays = (int) (new DateTime($today))->diff(new DateTime($reminder->date))->format('%r%a');
            $memo = trim((string) $reminder->memo);

            return (object) [
                'days' => $remainingDays === 0 ? 'Today' : ($remainingDays === 1 ? '1 Day' : $remainingDays.' Days'),
                'memo' => $memo === '' ? 'No memo' : $memo,
                'date' => date('d/m/Y', strtotime($reminder->date)),
                'urgent' => $remainingDays === 0,
            ];
        })->all();
    }
}
