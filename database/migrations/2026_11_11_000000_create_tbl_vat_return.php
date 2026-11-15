<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * VAT returns (FTA plan F12, App\Services\VatReturnService): one row per tax period. A draft keeps
 * the figures entered by hand (tourist refunds, import corrections, adjustments); "Mark as filed"
 * stores the boxes as they were filed (boxes_json), who filed, when and the FTA reference, and from
 * then on the period counts as filed (the period lock, F16).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tbl_vat_return')) {
            return;
        }

        Schema::create('tbl_vat_return', function (Blueprint $table) {
            $table->id();
            $table->date('period_from');
            $table->date('period_to');
            $table->string('status', 10)->default('draft'); // draft / filed
            $table->text('manual_json')->nullable();          // hand-entered boxes and adjustments
            $table->longText('boxes_json')->nullable();       // the boxes as filed
            $table->string('fta_reference', 50)->default('');
            $table->date('filed_on')->nullable();
            $table->integer('filed_by')->default(0);
            $table->dateTime('filed_at')->nullable();
            $table->integer('created_by')->default(0);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->unique(['period_from', 'period_to'], 'uniq_vat_return_period');
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_vat_return');
    }
};
