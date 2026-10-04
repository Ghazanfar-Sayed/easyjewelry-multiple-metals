<?php

namespace App\Http\Controllers\Print;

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
            'amountinwords' => ucfirst((string) $numberFormatter->format((float) $rowtransaction->amount)),
            'backUrl' => route('filament.admin.resources.transaction-currencies.index'),
        ]);
    }
}
