<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IP Blocking (port-era, App\Services\IpBlocking\IpBlocker).
 *
 * tbl_ip_rule: one Block / Allow rule for a single IP, a range (CIDR or start-end) or a country
 * (ISO code). value is the normalised text the admin entered; hits / last_hit_at count refusals.
 * tbl_ip_block_log: every refused request (pruned after config('ipblocking.log_days')).
 * tbl_config.ip_lookup_fail_block: 1 = refuse the visitor when the country lookup fails, 0 = let in.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tbl_ip_rule')) {
            Schema::create('tbl_ip_rule', function (Blueprint $table) {
                $table->id();
                $table->string('action', 5);   // block | allow
                $table->string('type', 7);     // ip | range | country
                $table->string('value', 100);
                $table->string('note', 255)->default('');
                $table->boolean('active')->default(true);
                $table->unsignedInteger('hits')->default(0);
                $table->dateTime('last_hit_at')->nullable();
                $table->integer('created_by')->default(0);
                $table->timestamps();
                $table->unique(['type', 'value']);
                $table->charset = 'utf8mb4';
                $table->collation = 'utf8mb4_unicode_ci';
            });
        }

        if (! Schema::hasTable('tbl_ip_block_log')) {
            Schema::create('tbl_ip_block_log', function (Blueprint $table) {
                $table->id();
                $table->string('ip', 45)->index();
                $table->string('country', 2)->default('');
                $table->unsignedBigInteger('rule_id')->nullable();
                $table->string('reason', 120)->default('');
                $table->string('method', 8)->default('');
                $table->string('path', 255)->default('');
                $table->string('user_agent', 255)->default('');
                $table->dateTime('created_at')->index();
                $table->charset = 'utf8mb4';
                $table->collation = 'utf8mb4_unicode_ci';
            });
        }

        if (! Schema::hasColumn('tbl_config', 'ip_lookup_fail_block')) {
            DB::statement('ALTER TABLE `tbl_config` ADD `ip_lookup_fail_block` tinyint NOT NULL DEFAULT 0');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_ip_block_log');
        Schema::dropIfExists('tbl_ip_rule');

        if (Schema::hasColumn('tbl_config', 'ip_lookup_fail_block')) {
            DB::statement('ALTER TABLE `tbl_config` DROP COLUMN `ip_lookup_fail_block`');
        }
    }
};
