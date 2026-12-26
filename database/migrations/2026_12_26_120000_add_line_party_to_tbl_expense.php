<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Enter Cheque: a line may charge a party instead of an account (App\Support\ChequePayment). The party is then in
 * line_party and bank_account is 0; 0 on every line of an account, as all lines saved before. Not to be mixed up with
 * `party`, which belongs to the cheque: the party it is paid from, or the name on it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tbl_expense', 'line_party')) {
            Schema::table('tbl_expense', fn (Blueprint $table) => $table->integer('line_party')->default(0)->index());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tbl_expense', 'line_party')) {
            Schema::table('tbl_expense', fn (Blueprint $table) => $table->dropColumn('line_party'));
        }
    }
};
