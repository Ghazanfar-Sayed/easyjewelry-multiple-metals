<?php

namespace App\Http\Controllers\Print;

use App\Support\Legacy;
use App\Support\PrintLocale;
use Illuminate\Support\Facades\DB;

/**
 * /admin/print/voucher-metal/{id} — voucherm.php (metal payment / receipt voucher).
 * Copy of Pages\VouchermController.
 */
class VoucherMetalController extends PrintController
{
    public function show(int $id)
    {
        $rowtransaction = DB::table('tbl_transaction_metal_main')->where('id', $id)->first();
        abort_if($rowtransaction === null, 404);

        $branch = $rowtransaction->branch;

        validatepermission(Legacy::sessionBranch(), $branch);

        // Same as voucherc.php: transaction_metal.print + creator / all users.
        $this->guard('transaction_metal.print', $rowtransaction);

        recordTransactionMetalAudit($id, 'Printed', Legacy::userId());

        // Legacy computed $method from a column the table does not have; never printed.
        $method = match ((int) ($rowtransaction->method ?? 0)) {
            1 => 'Cash',
            2 => 'Cheque',
            3 => 'Bank Transfer',
            4 => 'Credit/Debit Card',
            default => '',
        };

        $rowparty = DB::table('tbl_party')->where('id', $rowtransaction->party)->first();
        $rowbranch = DB::table('tbl_branch')->where('id', $branch)->first();
        $rowcurrency = DB::table('tbl_currency')->where('id', $rowparty->currency ?? 0)->first();

        $numberFormatter = PrintLocale::spellout();

        $prefix = match ((int) $rowtransaction->type) {
            1 => 'MPV-',
            2 => 'MPRV-',
            default => '',
        };

        $typetext = match ((int) $rowtransaction->type) {
            1 => 'Paid',
            2 => 'Received',
            default => '',
        };

        $details = [];
        foreach (DB::table('tbl_transaction_metal')->where('transaction_metal_id', $id)->get() as $rowtransactiondetail1) {
            $details[] = [
                'detail' => $rowtransactiondetail1,
                'description' => DB::table('tbl_item')->where('id', $rowtransactiondetail1->item_id)->value('description') ?? '',
            ];
        }

        $sums = DB::table('tbl_transaction_metal')
            ->where('transaction_metal_id', $id)
            ->selectRaw('sum(gweight) as tgweight, sum(pweight) as tpweight')
            ->first();

        $tgweight = (float) ($sums->tgweight ?? 0);
        $tpweight = (float) ($sums->tpweight ?? 0);

        return view('print.voucher-metal', [
            'id' => $id,
            'rowtransaction' => $rowtransaction,
            'branch' => $branch,
            'method' => $method,
            'rowparty' => $rowparty,
            'rowbranch' => $rowbranch,
            'rowcurrency' => $rowcurrency,
            'stamppath' => $this->stampPath($branch, false),
            'prefix' => $prefix,
            'typetext' => $typetext,
            'details' => $details,
            'tgweight' => $tgweight,
            'tpweight' => $tpweight,
            'tgweightinwords' => ucfirst((string) $numberFormatter->format($tgweight)),
            'tpweightinwords' => ucfirst((string) $numberFormatter->format($tpweight)),
            'valueinwords' => ucfirst((string) $numberFormatter->format(round($tpweight * (float) $rowtransaction->metalgrate, 2))),
            'backUrl' => route('filament.admin.resources.transaction-metals.index'),
        ]);
    }
}
