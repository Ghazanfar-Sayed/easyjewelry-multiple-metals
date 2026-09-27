<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of the POST handler (saveaddparty) in modals/modaladdparty1.php:
 * the party is created once per branch unless a party with the same
 * contact number + currency already exists in that branch.
 *
 * The legacy file echoed a "Duplicate Party" swal for each branch that
 * already had the party but then always redirected (the echo was lost
 * behind ob_start()/header()), so the redirect is reproduced unconditionally.
 */
class Modaladdparty1Controller extends Controller
{
    public function store(Request $request)
    {
        foreach (DB::table('tbl_branch')->get() as $rowbranch) {
            $exists = DB::table('tbl_party')
                ->where('contact_number', (string) $request->input('contact_numberaddparty'))
                ->where('currency', (int) $request->input('currencyaddparty'))
                ->where('branch', $rowbranch->id)
                ->count();

            if ($exists == 0) {
                DB::table('tbl_party')->insert([
                    'party_name' => (string) $request->input('partynameaddparty'),
                    'type' => (string) $request->input('typeaddparty'),
                    'description' => (string) $request->input('descriptionaddparty'),
                    'contact_number' => (string) $request->input('contact_numberaddparty'),
                    'email' => (string) $request->input('emailaddparty'),
                    'trn' => (string) $request->input('trnaddparty'),
                    'currency' => (string) $request->input('currencyaddparty'),
                    'branch' => $rowbranch->id,
                ]);
            }
        }

        return back();
    }
}
