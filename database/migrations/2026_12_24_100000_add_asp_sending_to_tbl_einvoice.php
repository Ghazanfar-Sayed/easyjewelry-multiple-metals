<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sending posted documents to the ASP (App\Services\EInvoice\DocumentSender). The snapshot stays as it was posted;
 * these columns only say where the document is at the ASP:
 *  - asp_provider / asp_document_id  the connector and the document's id there
 *  - asp_key / asp_request           the idempotency key and exact body of a send without a clear answer: the next
 *                                    try repeats them, so the ASP never stores the document twice
 *  - asp_error                       why the last try failed
 *  - asp_tried_at / asp_sent_at / asp_sent_by
 */
return new class extends Migration
{
    private const COLUMNS = ['asp_provider', 'asp_document_id', 'asp_key', 'asp_request', 'asp_error', 'asp_tried_at', 'asp_sent_at', 'asp_sent_by'];

    public function up(): void
    {
        Schema::table('tbl_einvoice', function (Blueprint $table) {
            $table->string('asp_provider', 30)->nullable();
            $table->string('asp_document_id', 100)->nullable();
            $table->string('asp_key', 128)->nullable();
            $table->longText('asp_request')->nullable();
            $table->string('asp_error', 1000)->nullable();
            $table->dateTime('asp_tried_at')->nullable();
            $table->dateTime('asp_sent_at')->nullable();
            $table->integer('asp_sent_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tbl_einvoice', fn (Blueprint $table) => $table->dropColumn(self::COLUMNS));
    }
};
