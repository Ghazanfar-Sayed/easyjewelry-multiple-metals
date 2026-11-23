<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Import details of a purchase bill (FTA plan F5, App\Support\BillImport): the customs declaration /
 * import permit number (FTA Audit File PermitNo, String[20]), the import VAT paid at UAE customs in
 * AED (VAT return Box 6) and the country of origin of the goods.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tbl_bill', function (Blueprint $table) {
            if (! Schema::hasColumn('tbl_bill', 'customs_declaration_no')) {
                $table->string('customs_declaration_no', 20)->default('');
            }
            if (! Schema::hasColumn('tbl_bill', 'import_vat_paid')) {
                $table->decimal('import_vat_paid', 14, 2)->default(0);
            }
            if (! Schema::hasColumn('tbl_bill', 'country_of_origin')) {
                $table->string('country_of_origin', 2)->default('');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tbl_bill', function (Blueprint $table) {
            foreach (['customs_declaration_no', 'import_vat_paid', 'country_of_origin'] as $column) {
                if (Schema::hasColumn('tbl_bill', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
