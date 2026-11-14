<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Models\Party;
use App\Models\PartyType;
use App\Support\PartyContact;
use App\Support\PartyTax;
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
        // FTA plan F3: the same TRN rule as the other party forms (this form has no tax fields:
        // a UAE party, not VAT registered)
        [$tax, $taxError] = PartyTax::fromInput(['trn' => $request->input('trnaddparty')], PartyType::hasNoTrn($request->input('typeaddparty')));
        if ($taxError !== null) {
            return swal_redirect('Please try again !', $taxError['message']);
        }

        // the contact number with its dialling code, as on the other party forms (this one has no nationality)
        [$contact, $contactError] = PartyContact::classic($request->all(), 'addparty');
        if ($contactError !== null) {
            return swal_redirect('Please try again !', $contactError['message']);
        }

        foreach (DB::table('tbl_branch')->get() as $rowbranch) {
            if (Party::branchesWithParty($contact['contact_number'], (int) $request->input('currencyaddparty'), [(int) $rowbranch->id]) === []) {
                DB::table('tbl_party')->insert([
                    'party_name' => (string) $request->input('partynameaddparty'),
                    'type' => (string) $request->input('typeaddparty'),
                    'description' => (string) $request->input('descriptionaddparty'),
                    'contact_number' => $contact['contact_number'],
                    'email' => (string) $request->input('emailaddparty'),
                    'trn' => $tax['trn'],
                    'currency' => (string) $request->input('currencyaddparty'),
                    'branch' => $rowbranch->id,
                ]);
            }
        }

        return back();
    }
}
