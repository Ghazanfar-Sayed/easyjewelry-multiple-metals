<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use DateTime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewreminders.php — the current user's reminders with remaining days. */
class ViewremindersController extends PageController
{
    public function index(Request $request)
    {
        $rows = [];

        foreach (DB::table('tbl_reminder')->where('creator', Legacy::userId())->get() as $rowreminder) {
            // Calculate remaining days
            $today = new DateTime();
            $target = new DateTime((string) $rowreminder->date);
            $diff = (int) $today->diff($target)->format('%r%a'); // signed number of days (+/-)

            // Decide color and text
            if ($diff > 0) {
                // Future date
                $color = 'green';
                $text = '+'.$diff.' days';
            } elseif ($diff < 0) {
                // Past date
                $color = 'red';
                $text = $diff.' days'; // already negative
            } else {
                // Today
                $color = 'orange';
                $text = 'Today';
            }

            $rows[] = [
                'reminder' => $rowreminder,
                'diff' => $diff,
                'color' => $color,
                'text' => $text,
            ];
        }

        return view('pages.viewreminders', compact('rows'));
    }
}
