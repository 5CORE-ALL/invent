<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * /vinted/sheet: two columns that are filled in by hand.
 *   pmt_recd_conf  = payment received confirmation ('Yes' / 'No', empty = not set)
 *   delivery_conf  = delivery confirmation          ('Yes' / 'No', empty = not set)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vinted_sales_data')) {
            return;
        }
        Schema::table('vinted_sales_data', function (Blueprint $table) {
            if (! Schema::hasColumn('vinted_sales_data', 'pmt_recd_conf')) {
                $table->string('pmt_recd_conf', 20)->nullable();
            }
            if (! Schema::hasColumn('vinted_sales_data', 'delivery_conf')) {
                $table->string('delivery_conf', 20)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('vinted_sales_data')) {
            return;
        }
        Schema::table('vinted_sales_data', function (Blueprint $table) {
            foreach (['pmt_recd_conf', 'delivery_conf'] as $col) {
                if (Schema::hasColumn('vinted_sales_data', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
