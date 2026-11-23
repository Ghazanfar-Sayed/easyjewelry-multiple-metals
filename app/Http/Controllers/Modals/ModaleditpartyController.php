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
use Illuminate\Support\Facades\DB;

/**
 * Port of the POST handler (saveeditparty) in modals/modaleditparty.php. The branch (read-only in
 * the legacy modal) can be changed while the party has no records in it (Party::branchLocked()),
 * by users who see every branch.
 *
 * The KYC columns (place of birth, birthday, passport / ID, nationality, residential status,
 * address, source of fund, political connection, employment status and details) are saved here
 * too. The legacy edit modal did not have them at all although the add modal collects them and
 * invoice.php prints them, so a wrong passport number or birthday could never be corrected.
 */
class ModaleditpartyController extends Controller
{
    public function store(Request $request)
    {
        $party = DB::table('tbl_party')->where('id', (int) $request->input('editpartyid'))->first();
        if (! $party) {
            return back();
        }

        $branch = (int) $request->input('brancheditparty');

        // a default shareholder stays a partner party in its branch
        if ($party->is_system && ($branch !== (int) $party->branch || (int) $request->input('typeeditparty') !== (int) $party->type)) {
            return swal_redirect('Please try again !', 'This is the default shareholder of its branch: its type and branch cannot be changed.');
        }

        if ($branch !== (int) $party->branch) {
            if (! Party::canChooseBranches() || ! DB::table('tbl_branch')->where('id', $branch)->exists()) {
                $branch = (int) $party->branch;
            } elseif (Party::branchLocked($party)) {
                return swal_redirect('Please try again !', 'The party has records in '.fetchbranchname($party->branch).', so it must stay in that branch.');
            }
        }

        // FTA plan F3: the tax profile (TRN, country, emirate, VAT registered, declarations)
        [$tax, $taxError] = PartyTax::fromInput(PartyTax::classicInput($request->all(), 'editparty'), PartyType::hasNoTrn($request->input('typeeditparty')));
        if ($taxError !== null) {
            return swal_redirect('Please try again !', $taxError['message']);
        }

        // E-invoicing W0: the buyer data (city, legal registration); a form without it keeps the stored values
        [$einvoice, $einvoiceError] = PartyEInvoice::fromInput(PartyEInvoice::classicInput($request->all(), 'editparty'), $party);
        if ($einvoiceError !== null) {
            return swal_redirect('Please try again !', $einvoiceError['message']);
        }
        $tax += $einvoice;

        // the contact number with its dialling code (a number saved without one may stay so) and the
        // nationality from the country list (or the one typed before the list, unchanged)
        [$contact, $contactError] = PartyContact::classic($request->all(), 'editparty', $party);
        if ($contactError !== null) {
            return swal_redirect('Please try again !', $contactError['message']);
        }
        if (Party::branchesWithParty($contact['contact_number'], (int) $request->input('currencyeditparty'), [$branch], (int) $party->id) !== []) {
            return swal_redirect('Please try again !', 'Duplicate Party ');
        }

        try {
            DB::table('tbl_party')
                ->where('id', $party->id)
                ->update($contact + $tax + [
                    'party_name' => (string) $request->input('partynameeditparty'),
                    'type' => (string) $request->input('typeeditparty'),
                    'description' => (string) $request->input('descriptioneditparty'),
                    'email' => (string) $request->input('emaileditparty'),
                    'currency' => (string) $request->input('currencyeditparty'),
                    'branch' => $branch,
                    // the KYC columns the add modal collects and the invoice prints; the legacy
                    // edit modal had none of them, so they could never be corrected
                    'placeofbirth' => (string) $request->input('placeofbirtheditparty'),
                    // tbl_party.birthday is NOT NULL, so a cleared date lands as 0000-00-00 exactly as
                    // the add modal leaves it; both forms read that back as an empty date box
                    'birthday' => (string) $request->input('birthdayeditparty'),
                    'pid' => (string) $request->input('pideditparty'),
                    'resedentialstatus' => (string) $request->input('resedentialstatuseditparty'),
                    'address' => (string) $request->input('addresseditparty'),
                    'sourceoffund' => (string) $request->input('sourceoffundeditparty'),
                    'politicalconnection' => (string) $request->input('politicalconnectioneditparty'),
                    'employmentstatus' => (string) $request->input('employmentstatuseditparty'),
                    'employmentdetails' => (string) $request->input('employmentdetailseditparty'),
                ]);
        } catch (QueryException) {
            return swal_redirect('Please try again !', 'Duplicate Party ');
        }

        return back();
    }
}
