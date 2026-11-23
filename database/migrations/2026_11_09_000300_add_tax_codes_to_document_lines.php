<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tax code on every line (FTA plan F4, App\Support\TaxCodeResolver / App\Support\TaxCodeStamper).
 *
 * tbl_vat_code: `kind` — "item" codes are chosen on items (SR, ZR, EX, OS and any own code);
 * "rule" codes are set by the rules from the party and the document (RC reverse charge, IG intra-GCC);
 * "adjustment" codes are for corrections of an earlier VAT return (OA output, IA input). The FTA codes
 * that are missing are added.
 *
 * The lines of the invoices, sales returns, bills, purchase returns and expense cheques keep the
 * code and its rate as they were when the document was saved (NULL: not stamped yet — run
 * `php artisan ej:fta:stamp-tax-codes`), so changing an item's code or a party later does not change
 * past VAT reports. Expense lines also keep whether their VAT can be recovered (VAT return Box 9).
 *
 * tbl_config: how a tax-free sale without another reason is reported (default ZR) and whether the
 * company gives reverse-charge declarations to its registered gold suppliers (tax-free bills from them
 * are RC).
 */
return new class extends Migration
{
    private const LINE_TABLES = ['tbl_invoice_details', 'tbl_sales_return_details', 'tbl_bill_details', 'tbl_purchase_return_details', 'tbl_expense'];

    public function up(): void
    {
        Schema::table('tbl_vat_code', function (Blueprint $table) {
            if (! Schema::hasColumn('tbl_vat_code', 'kind')) {
                $table->string('kind', 10)->default('item');
            }
        });

        $rate = (float) (DB::table('tbl_config')->where('id', 1)->value('vat_rate') ?: 5);
        foreach ([
            ['code' => 'RC', 'name' => 'Reverse Charge', 'rate' => $rate, 'kind' => 'rule'],
            ['code' => 'IG', 'name' => 'Intra-GCC Supply', 'rate' => 0, 'kind' => 'rule'],
            ['code' => 'OA', 'name' => 'Amendment to Output Tax', 'rate' => 0, 'kind' => 'adjustment'],
            ['code' => 'IA', 'name' => 'Amendment to Input Tax', 'rate' => 0, 'kind' => 'adjustment'],
        ] as $code) {
            if (! DB::table('tbl_vat_code')->where('code', $code['code'])->exists()) {
                DB::table('tbl_vat_code')->insert($code);
            } else {
                DB::table('tbl_vat_code')->where('code', $code['code'])->update(['kind' => $code['kind']]);
            }
        }

        foreach (self::LINE_TABLES as $lines) {
            Schema::table($lines, function (Blueprint $table) use ($lines) {
                if (! Schema::hasColumn($lines, 'vat_code')) {
                    $table->string('vat_code', 20)->nullable();
                }
                if (! Schema::hasColumn($lines, 'vat_rate')) {
                    $table->decimal('vat_rate', 5, 2)->nullable();
                }
            });
        }

        Schema::table('tbl_expense', function (Blueprint $table) {
            if (! Schema::hasColumn('tbl_expense', 'vat_recoverable')) {
                $table->boolean('vat_recoverable')->default(true);
            }
        });

        Schema::table('tbl_config', function (Blueprint $table) {
            if (! Schema::hasColumn('tbl_config', 'vat_tax_free_sales_code')) {
                $table->string('vat_tax_free_sales_code', 20)->default('ZR');
            }
            if (! Schema::hasColumn('tbl_config', 'vat_rc_purchases')) {
                $table->boolean('vat_rc_purchases')->default(true);
            }
        });
    }

    public function down(): void
    {
        Schema::table('tbl_config', function (Blueprint $table) {
            foreach (['vat_tax_free_sales_code', 'vat_rc_purchases'] as $column) {
                if (Schema::hasColumn('tbl_config', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        if (Schema::hasColumn('tbl_expense', 'vat_recoverable')) {
            Schema::table('tbl_expense', fn (Blueprint $table) => $table->dropColumn('vat_recoverable'));
        }

        foreach (self::LINE_TABLES as $lines) {
            Schema::table($lines, function (Blueprint $table) use ($lines) {
                foreach (['vat_code', 'vat_rate'] as $column) {
                    if (Schema::hasColumn($lines, $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        // the added codes go only when nothing uses them
        foreach (['RC', 'IG', 'OA', 'IA'] as $code) {
            $id = DB::table('tbl_vat_code')->where('code', $code)->value('id');
            if ($id && ! DB::table('tbl_item')->where('vat_code_id', $id)->exists()) {
                DB::table('tbl_vat_code')->where('id', $id)->delete();
            }
        }

        if (Schema::hasColumn('tbl_vat_code', 'kind')) {
            Schema::table('tbl_vat_code', fn (Blueprint $table) => $table->dropColumn('kind'));
        }
    }
};
