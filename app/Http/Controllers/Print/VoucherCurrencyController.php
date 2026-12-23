<?php

namespace App\Http\Controllers\Print;

use App\Support\CurrencyTransactionKind;
use App\Support\Legacy;
use App\Support\PrintLocale;
use Illuminate\Support\Facades\DB;

/**
 * /admin/print/voucher-currency/{id} — voucherc.php (currency payment / receipt voucher).
 * Copy of Pages\VouchercController.
 */
class VoucherCurrencyController extends PrintController
{
    public function show(int $id)
    {
        $rowtransaction = DB::table('tbl_transaction_currency')->where('id', $id)->first();
        abort_if($rowtransaction === null, 404);

        $branch = $rowtransaction->branch;

        validatepermission(Legacy::sessionBranch(), $branch);

        // Legacy voucherc.php guarded on "invoice.php" and on a "salesman" column this table does
        // not have (no non-admin could print); now transaction_currency.print + creator / all users.
        $this->guard('transaction_currency.print', $rowtransaction);

        recordTransactionCurrencyAudit($id, 'Printed', Legacy::userId());

        // Printed with {!! !!} (the card label carries legacy markup): labels in the print language, escaped.
        $method = match ((int) $rowtransaction->method) {
            1 => e(pt('Cash')),
            2 => "<font size='-2'>".e(pt('Credit/Debit Card')).'</font>',
            3 => e(pt('Zelle')),
            4 => e(pt('Cheque')),
            5 => e(pt('Bank Wire')),
            6 => e(pt('PDC')),
            default => '',
        };

        $rowparty = DB::table('tbl_party')->where('id', $rowtransaction->party)->first();
        $rowbranch = DB::table('tbl_branch')->where('id', $branch)->first();

        $numberFormatter = PrintLocale::spellout();

        $prefix = match ((int) $rowtransaction->type) {
            1 => 'CPV-',
            2 => 'CPRV-',
            default => '',
        };

        $typetext = match ((int) $rowtransaction->type) {
            1 => 'Paid',
            2 => 'Received',
            default => '',
        };

        // A P2P (App\Support\CurrencyTransactionKind): From -> To, the From amount and the To amount
        // in the To party's currency, no method / bank
        $p2p = CurrencyTransactionKind::isP2p($rowtransaction);
        $rowtoparty = null;
        $toamount = null;
        $tocurrency = null;
        if ($p2p) {
            $prefix = 'P2P-';
            $typetext = 'P2P (Party to Party)';
            $method = '-';
            $rowtoparty = DB::table('tbl_party')->where('id', $rowtransaction->to_party)->first();
            $toamount = CurrencyTransactionKind::toAmountOf($rowtransaction);
            $tocurrency = CurrencyTransactionKind::partyCurrency($rowtransaction->to_party);
        }

        return view('print.voucher-currency', [
            'id' => $id,
            'rowtransaction' => $rowtransaction,
            'branch' => $branch,
            'method' => $method,
            'rowparty' => $rowparty,
            'rowbranch' => $rowbranch,
            'stamppath' => $this->stampPath($branch, false),
            'prefix' => $prefix,
            'typetext' => $typetext,
            'p2p' => $p2p,
            'rowtoparty' => $rowtoparty,
            'toamount' => $toamount,
            'tocurrencyabb' => $tocurrency !== null ? fetchcurrencyabb($tocurrency) : null,
            'amountinwords' => ucfirst((string) $numberFormatter->format((float) $rowtransaction->amount)),
            'backUrl' => route('filament.admin.resources.transaction-currencies.index'),
        ]);
    }
}
