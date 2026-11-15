<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Party tax profile (FTA plan F3, App\Support\PartyTax): country + emirate (location of the
 * customer / supplier in the FTA Audit File), the VAT-registered flag, the reverse-charge
 * declaration of a registered dealer (Cabinet Decision 127/2024) and the self-billing agreement.
 *
 * Existing parties are in the UAE; those with a 15-digit TRN are marked VAT registered.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tbl_party', function (Blueprint $table) {
            if (! Schema::hasColumn('tbl_party', 'country')) {
                $table->string('country', 2)->default('AE');
            }
            if (! Schema::hasColumn('tbl_party', 'emirate')) {
                $table->string('emirate', 3)->default('');
            }
            if (! Schema::hasColumn('tbl_party', 'vat_registered')) {
                $table->boolean('vat_registered')->default(false);
            }
            if (! Schema::hasColumn('tbl_party', 'rc_declaration_date')) {
                $table->date('rc_declaration_date')->nullable();
            }
            if (! Schema::hasColumn('tbl_party', 'rc_declaration_expiry')) {
                $table->date('rc_declaration_expiry')->nullable();
            }
            if (! Schema::hasColumn('tbl_party', 'rc_declaration_ref')) {
                $table->string('rc_declaration_ref', 100)->default('');
            }
            if (! Schema::hasColumn('tbl_party', 'self_billing_ref')) {
                $table->string('self_billing_ref', 100)->default('');
            }
            if (! Schema::hasColumn('tbl_party', 'self_billing_from')) {
                $table->date('self_billing_from')->nullable();
            }
            if (! Schema::hasColumn('tbl_party', 'self_billing_to')) {
                $table->date('self_billing_to')->nullable();
            }
        });

        DB::table('tbl_party')->whereRaw("trn REGEXP '^[0-9]{15}$'")->update(['vat_registered' => 1]);
    }

    public function down(): void
    {
        Schema::table('tbl_party', function (Blueprint $table) {
            foreach (['country', 'emirate', 'vat_registered', 'rc_declaration_date', 'rc_declaration_expiry', 'rc_declaration_ref', 'self_billing_ref', 'self_billing_from', 'self_billing_to'] as $column) {
                if (Schema::hasColumn('tbl_party', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
