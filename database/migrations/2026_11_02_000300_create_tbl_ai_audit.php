<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The AI Assistant's audit trail (App\Services\Ai\AiAudit, the AI Audit Log page): every question,
 * answer, tool call (input, outcome, rows, time), refusal, budget stop, report print / download,
 * "/go" navigation and settings / policy change, with who, when and from where. Rows are never
 * updated or deleted by the application. A chat a user deletes is only hidden (deleted_at), so its
 * transcript stays for the audit.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tbl_ai_audit')) {
            Schema::create('tbl_ai_audit', function (Blueprint $table) {
                $table->id();
                $table->integer('userid')->index();
                $table->unsignedBigInteger('conversation_id')->nullable()->index();
                $table->string('event', 40)->index();
                $table->string('subject', 120)->nullable();
                $table->string('outcome', 20)->default('ok');
                $table->longText('detail')->nullable();
                $table->unsignedInteger('duration_ms')->nullable();
                $table->string('ip', 45)->nullable();
                $table->timestamp('created_at')->useCurrent()->index();
                $table->charset = 'utf8mb4';
                $table->collation = 'utf8mb4_unicode_ci';
            });
        }

        if (! Schema::hasColumn('tbl_ai_conversation', 'deleted_at')) {
            Schema::table('tbl_ai_conversation', function (Blueprint $table) {
                $table->timestamp('deleted_at')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_ai_audit');
        if (Schema::hasColumn('tbl_ai_conversation', 'deleted_at')) {
            Schema::table('tbl_ai_conversation', function (Blueprint $table) {
                $table->dropColumn('deleted_at');
            });
        }
    }
};
