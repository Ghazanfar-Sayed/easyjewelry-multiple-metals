<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E-invoicing register B1 (App\Support\PostedDocument, App\Services\EInvoice\PostingService): a tax
 * document is a draft (editable) until it is posted; posting is final for everyone.
 *
 *  - posted_at / posted_by on the five header tables: the cheap "is it posted" check of every guard.
 *  - tbl_einvoice: one row per posted document, with the document as it was posted (snapshot JSON +
 *    sha256) — the record a later ASP connection sends to the FTA. Nothing updates it but fta_status.
 *  - tbl_config.einvoice_start_date: documents dated on/after it are in the register; null = off.
 */
return new class extends Migration
{
    private const TABLES = ['tbl_invoice', 'tbl_bill', 'tbl_expense_main', 'tbl_sales_return', 'tbl_purchase_return'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                if (! Schema::hasColumn($name, 'posted_at')) {
                    $table->dateTime('posted_at')->nullable()->index();
                }
                if (! Schema::hasColumn($name, 'posted_by')) {
                    $table->integer('posted_by')->nullable();
                }
            });
        }

        if (! Schema::hasTable('tbl_einvoice')) {
            Schema::create('tbl_einvoice', function (Blueprint $table) {
                $table->id();
                $table->string('doc_type', 20);
                $table->unsignedBigInteger('doc_id');
                $table->string('doc_number', 40);
                $table->integer('party')->default(0);
                $table->string('party_name', 255)->nullable();
                $table->string('party_trn', 30)->nullable();
                $table->date('issue_date');
                $table->date('deadline');
                $table->decimal('net', 20, 4)->default(0);
                $table->decimal('vat', 20, 4)->default(0);
                $table->decimal('total', 20, 4)->default(0);
                $table->integer('branch')->default(0);
                $table->dateTime('posted_at');
                $table->integer('posted_by');
                $table->integer('late_days')->default(0);
                $table->string('late_reason', 255)->nullable();
                $table->uuid('uuid')->unique();
                $table->string('fta_status', 20)->default('ready')->index();
                // longText, not json: MySQL would rewrite a JSON value and the sha256 of the text would no longer match
                $table->longText('snapshot');
                $table->char('snapshot_hash', 64);
                $table->timestamps();

                $table->unique(['doc_type', 'doc_id']);
                $table->index('issue_date');
            });
        }

        if (! Schema::hasColumn('tbl_config', 'einvoice_start_date')) {
            DB::statement('ALTER TABLE `tbl_config` ADD `einvoice_start_date` date NULL DEFAULT NULL');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tbl_config', 'einvoice_start_date')) {
            DB::statement('ALTER TABLE `tbl_config` DROP COLUMN `einvoice_start_date`');
        }
        Schema::dropIfExists('tbl_einvoice');
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropIndex(['posted_at']);
                $table->dropColumn(['posted_at', 'posted_by']);
            });
        }
    }
};
