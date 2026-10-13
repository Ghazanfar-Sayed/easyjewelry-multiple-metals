<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Models\Salesman;
use App\Support\Legacy;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * POST handler (saveeditsalesman) of modals/modaleditsalesman (new, no legacy file): name, e-mail,
 * branch and Active / Inactive of a salesman (App\Models\Salesman).
 */
class ModaleditsalesmanController extends Controller
{
    public function store(Request $request)
    {
        $id = (int) $request->input('editsalesmanid');
        $name = trim((string) $request->input('nameeditsalesman'));
        $email = strtolower(trim((string) $request->input('emaileditsalesman')));

        if (! $request->has('saveeditsalesman') || $name === '' || $id <= 0) {
            return back();
        }
        if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return swal_redirect('Please try again !', 'Invalid Email');
        }

        $query = DB::table('tbl_salesman')->where('id', $id);
        // a branch-restricted user only edits the salesmen of their branch, and keeps them there
        if (Legacy::branch() !== 0) {
            $query->where('branch', Legacy::branch());
        }

        try {
            $query->update([
                'name' => mb_substr($name, 0, 100),
                'email' => $email === '' ? null : mb_substr($email, 0, 100),
                'branch' => Legacy::branch() === 0 ? (int) $request->input('brancheditsalesman') : Legacy::branch(),
                'active' => $request->input('activeeditsalesman') === '0' ? 0 : 1,
            ]);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Salesman Name or Email');
        }
        Salesman::flush();

        return back();
    }
}
