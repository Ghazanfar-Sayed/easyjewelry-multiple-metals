<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FTA plan F16: the register of voided tax documents. Deleting an invoice, sales return, bill or purchase
 * return (both UIs) asks for a reason and leaves a row here, so the number is never reused and every gap
 * in a sequence is explained (App\Support\VoidRegister).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tbl_voided_document')) {
            return;
        }

        Schema::create('tbl_voided_document', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->unsignedBigInteger('document_id');
            $table->string('number', 50);
            $table->date('document_date')->nullable();
            $table->string('party_name', 255)->nullable();
            $table->unsignedInteger('branch')->default(0);
            $table->string('currency', 10)->nullable();
            $table->decimal('total', 20, 4)->default(0);
            $table->decimal('vat', 20, 4)->default(0);
            $table->string('reason', 255);
            $table->unsignedInteger('voided_by')->default(0);
            $table->dateTime('voided_at');
            $table->longText('snapshot_json')->nullable();

            $table->unique(['kind', 'document_id']);
            $table->index('voided_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_voided_document');
    }
};
