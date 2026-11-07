<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who has which edit form open (App\Support\EditGuard): one row per document and user, touched when
 * the form opens and by its heartbeat, removed on save / when the tab closes. Rows not seen for
 * EditGuard::PRESENCE_SECONDS no longer count; Housekeeping prunes the old ones.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tbl_edit_presence')) {
            return;
        }

        Schema::create('tbl_edit_presence', function (Blueprint $table) {
            $table->id();
            $table->string('doc', 40);
            $table->unsignedBigInteger('doc_id');
            $table->integer('user_id');
            $table->dateTime('opened_at');
            $table->dateTime('seen_at')->index();
            $table->unique(['doc', 'doc_id', 'user_id']);
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_edit_presence');
    }
};
