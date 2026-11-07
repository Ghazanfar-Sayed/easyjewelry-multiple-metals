<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AI Assistant (port-era addition, no legacy counterpart, App\Services\Ai):
 *
 *  - tbl_ai_conversation  one chat of one user
 *  - tbl_ai_message       its turns; `content` keeps the API content blocks exactly as sent /
 *                         received (thinking blocks included) so the history is replayed append-only
 *  - tbl_ai_usage         one row per model call, priced when it was made (the cost panel)
 *  - tbl_ai_report        a report the agent built: the rows are a snapshot file in
 *                         storage/app/private/ai/reports/<uuid>.json, printed / downloaded from it
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tbl_ai_conversation')) {
            Schema::create('tbl_ai_conversation', function (Blueprint $table) {
                $table->id();
                $table->integer('userid')->index();
                $table->string('title', 200)->default('New chat');
                $table->integer('branch')->default(0);
                $table->decimal('total_cost', 12, 6)->default(0);
                $table->unsignedInteger('turns')->default(0);
                $table->timestamps();
                $table->charset = 'utf8mb4';
                $table->collation = 'utf8mb4_unicode_ci';
            });
        }

        if (! Schema::hasTable('tbl_ai_message')) {
            Schema::create('tbl_ai_message', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('conversation_id')->index();
                $table->string('role', 16);
                $table->longText('content');
                // what the chat shows for this turn (the question, or the answer text), null = not shown
                $table->longText('display_text')->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->charset = 'utf8mb4';
                $table->collation = 'utf8mb4_unicode_ci';
            });
        }

        if (! Schema::hasTable('tbl_ai_usage')) {
            Schema::create('tbl_ai_usage', function (Blueprint $table) {
                $table->id();
                $table->integer('userid')->index();
                $table->unsignedBigInteger('conversation_id')->nullable()->index();
                $table->string('model', 64);
                $table->unsignedInteger('input_tokens')->default(0);
                $table->unsignedInteger('output_tokens')->default(0);
                $table->unsignedInteger('cache_read_tokens')->default(0);
                $table->unsignedInteger('cache_write_tokens')->default(0);
                $table->decimal('cost_usd', 12, 6)->default(0);
                $table->unsignedSmallInteger('tool_calls')->default(0);
                // the question this call answered (first 255 characters), for "most expensive questions"
                $table->string('question', 255)->nullable();
                $table->timestamp('created_at')->useCurrent()->index();
                $table->charset = 'utf8mb4';
                $table->collation = 'utf8mb4_unicode_ci';
            });
        }

        if (! Schema::hasTable('tbl_ai_report')) {
            Schema::create('tbl_ai_report', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->integer('userid')->index();
                $table->unsignedBigInteger('conversation_id')->nullable();
                $table->string('title', 255);
                $table->unsignedInteger('row_count')->default(0);
                $table->timestamp('created_at')->useCurrent();
                $table->timestamp('expires_at')->nullable()->index();
                $table->charset = 'utf8mb4';
                $table->collation = 'utf8mb4_unicode_ci';
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_ai_report');
        Schema::dropIfExists('tbl_ai_usage');
        Schema::dropIfExists('tbl_ai_message');
        Schema::dropIfExists('tbl_ai_conversation');
    }
};
