<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The edit lock (App\Support\EditGuard): the first user to open a document's edit form holds it until
 * they save it or leave the page. claim is a one-time code of the page that holds it, so the goodbye
 * of a page being reloaded cannot drop the claim the reloaded page has just made.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('tbl_edit_presence', 'claim')) {
            return;
        }

        Schema::table('tbl_edit_presence', function (Blueprint $table) {
            $table->string('claim', 40)->nullable()->after('seen_at');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('tbl_edit_presence', 'claim')) {
            Schema::table('tbl_edit_presence', function (Blueprint $table) {
                $table->dropColumn('claim');
            });
        }
    }
};
