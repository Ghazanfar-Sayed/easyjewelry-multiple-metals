<?php

namespace App\Http\Controllers\Pages;

use App\Support\AccountCodes;
use App\Support\Legacy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Account Numbers (FTA plan R1.4, no legacy file; the panel's Accounts > Account Numbers shows the
 * same): the numbers of the system accounts (an administrator may change them) and "Number
 * accounts" — ?suggest=1 lists a number for every account without one (AccountCodes::suggest()),
 * which the user ticks and confirms; nothing is numbered silently. Numbering needs the right to edit
 * accounts (account.edit, as the Edit Account modal): without it the page is read-only.
 */
class AccountcodesController extends PageController
{
    public function index(Request $request)
    {
        $system = AccountCodes::systemAccounts();
        $cannumber = AccountCodes::canNumber();
        $suggestions = $cannumber && $request->boolean('suggest') ? AccountCodes::suggest(Legacy::branch() ?: null) : null;
        $isadmin = (bool) Auth::user()?->isAdmin();

        return view('pages.accountcodes', compact('system', 'suggestions', 'isadmin', 'cannumber'));
    }

    public function store(Request $request)
    {
        if ($request->input('action') === 'system') {
            abort_unless((bool) Auth::user()?->isAdmin(), 403);

            $problems = AccountCodes::saveSystem((array) $request->input('system', []));

            return $problems === []
                ? swal_redirect('Saved', 'The account numbers were saved.', 'success', url('/accountcodes'))
                : swal_redirect('Nothing was saved', implode("\n", $problems), 'error', url('/accountcodes'));
        }

        if ($request->input('action') === 'number') {
            abort_unless(AccountCodes::canNumber(), 403);

            $codes = array_intersect_key((array) $request->input('code', []), array_flip((array) $request->input('tick', [])));
            $result = AccountCodes::apply($codes);
            $text = $result['saved'].' account'.($result['saved'] === 1 ? '' : 's').' numbered.';
            if ($result['skipped'] !== []) {
                $text .= "\nSkipped:\n".implode("\n", $result['skipped']);
            }

            return swal_redirect('Account numbers', $text, $result['skipped'] === [] ? 'success' : 'warning', url('/accountcodes'));
        }

        return redirect('/accountcodes');
    }
}
