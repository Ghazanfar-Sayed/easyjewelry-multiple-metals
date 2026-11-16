<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * UAE Corporate Tax (Federal Decree-Law 47 of 2022, App\Services\CorporateTaxService):
 *  - tbl_config: the company's Corporate Tax TRN and the month its tax year starts in;
 *  - tbl_corporate_tax: one row per tax year (the year the period ends in) — the hand-entered
 *    add-backs / deductions, losses brought forward and the Small Business Relief election, and the
 *    figures as they were when the provision journal was last posted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tbl_config', function (Blueprint $table) {
            if (! Schema::hasColumn('tbl_config', 'ct_trn')) {
                $table->string('ct_trn', 30)->nullable();
            }
            if (! Schema::hasColumn('tbl_config', 'ct_year_start_month')) {
                $table->unsignedTinyInteger('ct_year_start_month')->default(1);
            }
        });

        if (! Schema::hasTable('tbl_corporate_tax')) {
            Schema::create('tbl_corporate_tax', function (Blueprint $table) {
                $table->id();
                $table->integer('year')->unique();
                $table->date('period_from');
                $table->date('period_to');
                foreach (['revenue', 'accounting_profit', 'ct_expense_addback', 'addbacks_total', 'deductions_total', 'losses_bf', 'taxable_income', 'ct_due'] as $column) {
                    $table->decimal($column, 15, 2)->default(0);
                }
                $table->json('addbacks')->nullable();
                $table->json('deductions')->nullable();
                $table->tinyInteger('sbr_elected')->default(0);
                $table->unsignedBigInteger('journal_id')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->unsignedBigInteger('posted_by')->nullable();
                $table->dateTime('posted_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_corporate_tax');

        Schema::table('tbl_config', function (Blueprint $table) {
            foreach (['ct_trn', 'ct_year_start_month'] as $column) {
                if (Schema::hasColumn('tbl_config', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
