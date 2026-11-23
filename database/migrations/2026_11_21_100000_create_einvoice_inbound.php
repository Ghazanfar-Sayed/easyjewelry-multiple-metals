<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E-invoicing W3 "received supplier e-invoices" (provider-neutral; App\Services\EInvoice\Inbound\InboundSync,
 * InboundMatcher). Additive only.
 *
 *  - tbl_einvoice_inbound: one row per received e-invoice / credit note (from the provider, or uploaded as a
 *    PINT-AE UBL XML file), unique per (provider, provider_document_id). Status new (for review) / matched (to one
 *    bill, expense or purchase return: match_type + match_id, unique) / ignored (with a reason). The XML is kept
 *    on our server (xml_path under storage/app/private/einvoices/inbound/, xml_sha256).
 *  - tbl_einvoice_event: the log of every provider request / response (status, path, duration, error — never a
 *    credential) and of every action on a received document (matched, unmatched, ignored …); W1 logs its sends
 *    here too (einvoice_id).
 *  - tbl_config: the shop's taxpayer id / grant id at the provider, the inbound sync cursor and the last sync time.
 */
return new class extends Migration
{
    private const CONFIG = [
        'einvoice_taxpayer_id' => "varchar(64) NOT NULL DEFAULT ''",
        'einvoice_grant_id' => "varchar(64) NOT NULL DEFAULT ''",
        'einvoice_inbound_cursor' => 'varchar(1000) NULL DEFAULT NULL',
        'einvoice_inbound_last_sync' => 'datetime NULL DEFAULT NULL',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('tbl_einvoice_inbound')) {
            Schema::create('tbl_einvoice_inbound', function (Blueprint $table) {
                $table->id();
                $table->string('provider', 30);
                $table->string('provider_document_id', 128);
                $table->string('source', 10)->default('provider'); // provider / upload
                $table->string('doc_kind', 30); // invoice / credit_note / self_billed_invoice / self_billed_credit_note
                $table->string('type_code', 4)->nullable(); // UNCL1001: 380, 381, 389, 261 ...
                $table->string('number', 64)->nullable();
                $table->date('issue_date')->nullable();
                $table->date('due_date')->nullable();
                $table->string('seller_trn', 20)->nullable();
                $table->string('seller_name', 512)->nullable();
                $table->string('seller_peppol_id', 64)->nullable();
                $table->text('seller_address')->nullable(); // JSON {street, city, emirate, country}
                $table->string('buyer_trn', 20)->nullable();
                $table->integer('party_id')->nullable();
                $table->string('currency', 3)->default('AED');
                $table->decimal('fx_rate', 20, 6)->default(1);
                $table->decimal('net', 20, 4)->default(0);
                $table->decimal('vat', 20, 4)->default(0);
                $table->decimal('total', 20, 4)->default(0);
                $table->string('previous_number', 64)->nullable();
                $table->longText('lines')->nullable(); // JSON
                $table->string('xml_path', 255)->nullable();
                $table->char('xml_sha256', 64)->nullable();
                $table->longText('raw')->nullable(); // JSON as the provider sent it
                $table->string('status', 10)->default('new'); // new / matched / ignored
                $table->string('match_type', 20)->nullable();
                $table->unsignedBigInteger('match_id')->nullable();
                $table->text('match_differences')->nullable(); // JSON: the differences confirmed when matching
                $table->integer('matched_by')->nullable();
                $table->dateTime('matched_at')->nullable();
                $table->string('ignore_reason', 255)->nullable();
                $table->integer('ignored_by')->nullable();
                $table->dateTime('ignored_at')->nullable();
                $table->dateTime('received_at');
                $table->string('provider_status', 40)->nullable();
                $table->timestamps();

                $table->unique(['provider', 'provider_document_id']);
                $table->unique(['match_type', 'match_id']); // one received document <-> one of ours
                $table->index('status');
                $table->index('party_id');
                $table->index('seller_trn');
                $table->index('issue_date');
            });
        }

        if (! Schema::hasTable('tbl_einvoice_event')) {
            Schema::create('tbl_einvoice_event', function (Blueprint $table) {
                $table->id();
                $table->string('provider', 30)->nullable();
                $table->string('event', 30); // http / sync / imported / matched / unmatched / linked / ignored / restored
                $table->unsignedBigInteger('inbound_id')->nullable();
                $table->unsignedBigInteger('einvoice_id')->nullable(); // W1: tbl_einvoice
                $table->string('method', 8)->nullable();
                $table->string('path', 255)->nullable();
                $table->smallInteger('http_status')->nullable();
                $table->integer('duration_ms')->nullable();
                $table->string('error', 1000)->nullable();
                $table->longText('details')->nullable(); // JSON, at most 64 KB
                $table->integer('user_id')->nullable();
                $table->dateTime('created_at');

                $table->index('inbound_id');
                $table->index('einvoice_id');
                $table->index(['event', 'created_at']);
            });
        }

        foreach (self::CONFIG as $column => $ddl) {
            if (! Schema::hasColumn('tbl_config', $column)) {
                DB::statement("ALTER TABLE `tbl_config` ADD `{$column}` {$ddl}");
            }
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::CONFIG) as $column) {
            if (Schema::hasColumn('tbl_config', $column)) {
                DB::statement("ALTER TABLE `tbl_config` DROP COLUMN `{$column}`");
            }
        }
        Schema::dropIfExists('tbl_einvoice_event');
        Schema::dropIfExists('tbl_einvoice_inbound');
    }
};
