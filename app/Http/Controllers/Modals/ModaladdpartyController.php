<?php

namespace App\Http\Controllers\Modals;

use App\Http\Controllers\Controller;
use App\Models\Party;
use App\Models\PartyType;
use App\Support\PartyContact;
use App\Support\PartyEInvoice;
use App\Support\PartyTax;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

/**
 * Port of the POST handler (saveaddparty) in modals/modaladdparty.php. The branch is a multi-select
 * (branchaddparty[], 0 = All Branches): the party is added to each chosen branch as its own row,
 * except the branches that already have it (App\Models\Party::createInBranches()).
 */
class ModaladdpartyController extends Controller
{
    public function store(Request $request)
    {
        $branches = Party::chosenBranches($request->input('branchaddparty', []));
        if ($branches === []) {
            return swal_redirect('Please try again !', 'Select a branch');
        }

        // FTA plan F3: the tax profile (TRN, country, emirate, VAT registered, declarations)
        [$tax, $taxError] = PartyTax::fromInput(PartyTax::classicInput($request->all(), 'addparty'), PartyType::hasNoTrn($request->input('typeaddparty')));
        if ($taxError !== null) {
            return swal_redirect('Please try again !', $taxError['message']);
        }

        // E-invoicing W0: the buyer data (city, legal registration); a form without it keeps the stored values
        [$einvoice, $einvoiceError] = PartyEInvoice::fromInput(PartyEInvoice::classicInput($request->all(), 'addparty'), null);
        if ($einvoiceError !== null) {
            return swal_redirect('Please try again !', $einvoiceError['message']);
        }
        $tax += $einvoice;

        // the contact number with its dialling code (UAE by default) and the nationality from the country list
        [$contact, $contactError] = PartyContact::classic($request->all(), 'addparty');
        if ($contactError !== null) {
            return swal_redirect('Please try again !', $contactError['message']);
        }

        try {
            $created = Party::createInBranches($contact + $tax + [
                'party_name' => (string) $request->input('partynameaddparty'),
                'type' => (string) $request->input('typeaddparty'),
                'description' => (string) $request->input('descriptionaddparty'),
                'email' => (string) $request->input('emailaddparty'),
                'currency' => (string) $request->input('currencyaddparty'),
                'placeofbirth' => (string) $request->input('placeofbirthaddparty'),
                'birthday' => (string) $request->input('birthdayaddparty'),
                'pid' => (string) $request->input('pidaddparty'),
                'resedentialstatus' => (string) $request->input('resedentialstatusaddparty'),
                'address' => (string) $request->input('addressaddparty'),
                'sourceoffund' => (string) $request->input('sourceoffundaddparty'),
                'politicalconnection' => (string) $request->input('politicalconnectionaddparty'),
                'employmentstatus' => (string) $request->input('employmentstatushaddparty'),
                'employmentdetails' => (string) $request->input('employmentdetailsaddparty'),
            ], $branches);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Party ');
        }

        if ($created === []) {
            return swal_redirect('Please try again !', 'Duplicate Party ');
        }

        if ($skipped = array_values(array_diff($branches, array_keys($created)))) {
            return swal_redirect('Party added', 'Added to '.Party::namesOf(array_keys($created)).'. '
                .Party::namesOf($skipped).' already had this party.', 'warning');
        }

        return back();
    }
}
