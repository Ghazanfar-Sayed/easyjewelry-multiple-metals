<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Income Debit / Credit (port-era, no legacy file; App\Support\IncomeDocument): a document like Enter
 * Cheque in "Credit Party" mode, but for income and in both directions.
 *
 *  - tbl_income_main: one row per document "INC-{id}" (one sequence for both directions).
 *    direction 1 = Debit party (Dr party total / Cr income subtotal / Cr VAT Payable vat),
 *    direction 2 = Credit party (give income back: Dr income / Dr VAT Payable / Cr party).
 *  - tbl_income: its lines, each on an income-side account (Sales Income / Other Income) with an
 *    output VAT code and the rate it was saved at.
 *
 * Like the rest of the legacy schema there is no foreign key; created_at / edited_at follow tbl_expense_main.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tbl_income_main')) {
            Schema::create('tbl_income_main', function (Blueprint $table) {
                $table->increments('id');
                $table->date('date');
                $table->integer('party');
                $table->tinyInteger('direction')->default(1);
                $table->integer('currency');
                $table->double('exchangerate')->default(1);
                $table->string('reference', 100)->default('');
                $table->string('memo', 500)->default('');
                $table->double('subtotal')->default(0);
                $table->double('vat')->default(0);
                $table->double('total')->default(0);
                $table->integer('branch')->default(0);
                $table->integer('creator')->default(0);
                $table->dateTime('created_at')->nullable();
                $table->integer('editor')->nullable();
                $table->dateTime('edited_at')->nullable();

                $table->index('party');
                $table->index('date');
                $table->index('branch');
            });
        }

        if (! Schema::hasTable('tbl_income')) {
            Schema::create('tbl_income', function (Blueprint $table) {
                $table->increments('id');
                $table->integer('income_id')->index();
                $table->integer('account')->index();
                $table->string('memo', 500)->default('');
                $table->double('subtotal')->default(0);
                $table->string('vat_code', 20)->default('');
                $table->decimal('vat_rate', 5, 2)->default(0);
                $table->double('vat')->default(0);
                $table->double('total')->default(0);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_income');
        Schema::dropIfExists('tbl_income_main');
    }
};
