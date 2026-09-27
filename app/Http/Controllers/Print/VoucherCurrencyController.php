<?php

namespace App\Http\Controllers\Print;

use App\Support\Legacy;
use Illuminate\Support\Facades\DB;
use NumberFormatter;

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

        // Legacy quirk kept: voucherc.php guards on "invoice.php" and compares the
        // user against a "salesman" column tbl_transaction_currency does not have,
        // so every non-admin role is redirected.
        $this->guard('invoice.php', $rowtransaction);

        $method = match ((int) $rowtransaction->method) {
            1 => 'Cash',
            2 => "<font size='-2'>Credit/Debit Card</font>",
            3 => 'Zelle',
            4 => 'Cheque',
            5 => 'Bank Wire',
            default => '',
        };

        $rowparty = DB::table('tbl_party')->where('id', $rowtransaction->party)->first();
        $rowbranch = DB::table('tbl_branch')->where('id', $branch)->first();

        $numberFormatter = new NumberFormatter('en', NumberFormatter::SPELLOUT);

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
