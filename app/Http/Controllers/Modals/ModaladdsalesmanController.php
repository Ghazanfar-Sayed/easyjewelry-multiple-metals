<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Models\Salesman;
use App\Support\Legacy;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** POST handler (saveaddsalesman) of modals/modaladdsalesman (new, no legacy file; App\Models\Salesman). */
class ModaladdsalesmanController extends Controller
{
    public function store(Request $request)
    {
        $name = trim((string) $request->input('nameaddsalesman'));
        $email = strtolower(trim((string) $request->input('emailaddsalesman')));

        if (! $request->has('saveaddsalesman') || $name === '') {
            return back();
        }
        if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return swal_redirect('Please try again !', 'Invalid Email');
        }

        try {
            DB::table('tbl_salesman')->insert([
                'name' => mb_substr($name, 0, 100),
                'email' => $email === '' ? null : mb_substr($email, 0, 100),
                // a branch-restricted user can only add salesmen of their branch (the select offers no other)
                'branch' => Legacy::branch() === 0 ? (int) $request->input('branchaddsalesman') : Legacy::branch(),
                'active' => 1,
            ]);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Salesman Name or Email');
        }
        Salesman::flush();

        return back();
    }
}
