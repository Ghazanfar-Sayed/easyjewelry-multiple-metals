<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FTA plan R1.7 (F16): a filed VAT return can be reopened by an administrator (password + reason). Each
 * earlier filing — its frozen boxes, filed on / by / at, the FTA reference — and who reopened it, when
 * and why is kept here as a JSON list, so a filing is never lost (App\Services\VatReturnService::reopen).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tbl_vat_return', function (Blueprint $table) {
            if (! Schema::hasColumn('tbl_vat_return', 'history_json')) {
                $table->longText('history_json')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('tbl_vat_return', function (Blueprint $table) {
            $table->dropColumn('history_json');
        });
    }
};
