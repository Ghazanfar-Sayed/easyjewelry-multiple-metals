<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * POST handler (saveeditreminder) of modals/modaleditreminder.blade.php — not in the legacy
 * app, which could only add and delete reminders. Changes the date and memo; the creator and
 * created_at stay as they were.
 */
class ModaleditreminderController extends Controller
{
    public function store(Request $request)
    {
        if (! $request->has('saveeditreminder')) {
            return back();
        }

        try {
            DB::table('tbl_reminder')->where('id', (int) $request->input('editreminderid'))->update([
                'date' => todbdate($request->input('dateeditreminder'), '1970-01-01'),
                'memo' => (string) $request->input('memoeditreminder', ''),
            ]);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Reminder ');
        }

        return back();
    }
}
