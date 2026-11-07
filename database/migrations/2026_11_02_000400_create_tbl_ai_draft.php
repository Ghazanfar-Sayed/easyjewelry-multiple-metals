<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Drafts the AI Assistant prepares for a person to approve (App\Services\Ai\AiDrafts): a money
 * receipt / payment or a sales invoice, filled into the real form only when the user opens it and
 * saved only by the user. The assistant never writes the document itself; document_table /
 * document_id link the draft to what the user finally saved.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tbl_ai_draft')) {
            return;
        }

        Schema::create('tbl_ai_draft', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->integer('userid')->index();
            $table->unsignedBigInteger('conversation_id')->nullable()->index();
            $table->string('kind', 30);
            $table->integer('branch')->default(0);
            $table->string('summary', 255);
            $table->longText('payload');
            // pending → opened → saved | discarded (expired drafts can no longer be opened)
            $table->string('status', 16)->default('pending')->index();
            $table->string('document_table', 64)->nullable();
            $table->unsignedBigInteger('document_id')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_ai_draft');
    }
};
