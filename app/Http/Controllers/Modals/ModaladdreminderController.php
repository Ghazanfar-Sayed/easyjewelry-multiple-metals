<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Support\Legacy;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of the POST handler (saveaddreminder) in modals/modaladdreminder.php */
class ModaladdreminderController extends Controller
{
    public function store(Request $request)
    {
        $created_at = date('Y-m-d', strtotime(str_replace('/', '-', date('d/m/Y')))).' '.date('H:i:s');

        try {
            DB::table('tbl_reminder')->insert([
                'date' => todbdate($request->input('dateaddreminder'), '1970-01-01'),
                'memo' => (string) $request->input('memoaddreminder', ''),
                'creator' => Legacy::userId(),
                'created_at' => $created_at,
            ]);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Reminder ');
        }

        // legacy: header('Location: '.basename($_SERVER['REQUEST_URI']));
        return back();
    }
}
