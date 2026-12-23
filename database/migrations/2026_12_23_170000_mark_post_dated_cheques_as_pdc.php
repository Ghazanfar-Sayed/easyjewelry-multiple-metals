<?php

use App\Support\ChequePayment;
use App\Support\PostDatedCheque;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A post dated cheque is now the payment term / method PDC, no longer any cheque with a later cheque date. The cheques
 * that were post dated by their date become PDC, so their bank balances and the Post Dated Transactions tab stay as
 * they were. App\Support\PostDatedCheque.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->move(ChequePayment::BUY_AND_PAY, ChequePayment::PDC, PostDatedCheque::METHOD_CHEQUE, PostDatedCheque::METHOD_PDC);
    }

    public function down(): void
    {
        $this->move(ChequePayment::PDC, ChequePayment::BUY_AND_PAY, PostDatedCheque::METHOD_PDC, PostDatedCheque::METHOD_CHEQUE);
    }

    private function move(int $fromTerm, int $toTerm, int $fromMethod, int $toMethod): void
    {
        foreach (['tbl_expense_main', 'tbl_expense'] as $table) {
            DB::table($table)->where('payment_mode', $fromTerm)->whereColumn('chequedate', '>', 'date')->update(['payment_mode' => $toTerm]);
        }
        DB::table('tbl_transaction_currency')->where('method', $fromMethod)->where('to_party', 0)
            ->whereColumn('chequedate', '>', 'date')->update(['method' => $toMethod]);
    }
};
