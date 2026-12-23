<?php

namespace App\Http\Controllers\Pages;

use App\Support\CurrencyTransactionKind;
use App\Support\Legacy;
use App\Support\PrintLocale;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Port of voucherc.php — stand-alone printable currency payment/receipt voucher.
 * The legacy file never used includes/header.php: the login check is covered by the
 * auth middleware, the branch/role checks are reproduced here.
 */
class VouchercController extends PageController
{
    public function index(Request $request)
    {
        $id = $request->query('id');

        if ($id === null) {
            throw new HttpResponseException(redirect('/'));
        }

        $id = (int) $id;
        $sessionbranch = Legacy::sessionBranch();

        $rowtransaction = DB::table('tbl_transaction_currency')->where('id', $id)->first();
        abort_if($rowtransaction === null, 404);

        $branch = $rowtransaction->branch;

        validatepermission($sessionbranch, $branch);

        if (Legacy::role() != 1) {
            $rowrole = DB::table('tbl_role')->where('id', Legacy::role())->first();
            $allowedurls = explode(',', (string) ($rowrole->allowedurls ?? ''));

            // tbl_transaction_currency has no "salesman" column: exactly like the legacy page this check
            // therefore fails for every non-admin user (null never equals the user id).
            if (! in_array('invoice.php', $allowedurls) || (Legacy::userId() != ($rowtransaction->salesman ?? null) && ! Legacy::seesAllUsers())) {
                throw new HttpResponseException(redirect('/'));
            }
        }

        recordTransactionCurrencyAudit($id, 'Printed', Legacy::userId());

        // Printed with {!! !!} (the card label carries legacy markup): labels in the print language, escaped.
        $method = '';
        if ((int) $rowtransaction->method == 1) {
            $method = e(pt('Cash'));
        } elseif ((int) $rowtransaction->method == 2) {
            $method = "<font size='-2'>".e(pt('Credit/Debit Card')).'</font>';
        } elseif ((int) $rowtransaction->method == 3) {
            $method = e(pt('Zelle'));
        } elseif ((int) $rowtransaction->method == 4) {
            $method = e(pt('Cheque'));
        } elseif ((int) $rowtransaction->method == 5) {
            $method = e(pt('Bank Wire'));
        } elseif ((int) $rowtransaction->method == 6) {
            $method = e(pt('PDC'));
        }

        $rowparty = DB::table('tbl_party')->where('id', $rowtransaction->party)->first();
        $rowbranch = DB::table('tbl_branch')->where('id', $rowtransaction->branch)->first();

        $number_formatter = PrintLocale::spellout();

        $stamppath = '';
        if ($branch == 1) {
            $stamppath = 'logo';
        } elseif ($branch == 2 or $branch == 3) {
            $stamppath = 'logo1';
        }

        $prefix = '';
        if ((int) $rowtransaction->type == 1) {
            $prefix = 'CPV-';
        } elseif ((int) $rowtransaction->type == 2) {
            $prefix = 'CPRV-';
        }

        $typetext = '';
        if ((int) $rowtransaction->type == 1) {
            $typetext = 'Paid';
        } elseif ((int) $rowtransaction->type == 2) {
            $typetext = 'Received';
        }

        // PORT-ERA ADDITION: a P2P (App\Support\CurrencyTransactionKind): From -> To, the From amount and the
        // To amount in the To party's currency, no method / bank
        $p2p = CurrencyTransactionKind::isP2p($rowtransaction);
        $rowtoparty = null;
        $toamount = null;
        $tocurrencyabb = null;
        if ($p2p) {
            $prefix = 'P2P-';
            $typetext = 'P2P (Party to Party)';
            $method = '-';
            $rowtoparty = DB::table('tbl_party')->where('id', $rowtransaction->to_party)->first();
            $toamount = CurrencyTransactionKind::toAmountOf($rowtransaction);
            $tocurrencyabb = fetchcurrencyabb(CurrencyTransactionKind::partyCurrency($rowtransaction->to_party));
        }

        $amountinwords = ucfirst((string) $number_formatter->format((float) $rowtransaction->amount));

        return view('pages.voucherc', compact('id', 'rowtransaction', 'branch', 'method', 'rowparty', 'rowbranch', 'stamppath', 'prefix', 'typetext', 'amountinwords', 'p2p', 'rowtoparty', 'toamount', 'tocurrencyabb'));
    }
}
