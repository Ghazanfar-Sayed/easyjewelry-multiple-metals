<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Files a user attaches to an AI Assistant question (App\Services\Ai\AiFiles): a supplier's invoice
 * as a PDF or a phone photo, read by the model so it can prepare a purchase bill draft. The file
 * itself is kept privately in storage/app/private/ai/files; the row stays for the audit trail after
 * the file is pruned (purged_at). sha256 shows the exact file that was read.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tbl_ai_file')) {
            return;
        }

        Schema::create('tbl_ai_file', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->integer('userid')->index();
            $table->unsignedBigInteger('conversation_id')->nullable()->index();
            $table->string('name', 255);
            $table->string('mime', 100);
            $table->unsignedInteger('size');
            $table->char('sha256', 64);
            $table->string('path', 255);
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('purged_at')->nullable();
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_ai_file');
    }
};
