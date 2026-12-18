<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('openbox_sales') || Schema::hasColumn('openbox_sales', 'channel')) {
            return;
        }

        Schema::table('openbox_sales', function (Blueprint $table) {
            $table->string('channel', 20)->nullable()->after('sku');          // ebay | reverb | vinted | depop
            $table->decimal('margin_pct', 6, 2)->nullable()->after('sale_value'); // channel take-home % used
            $table->decimal('lp', 12, 2)->nullable()->after('margin_pct');
            $table->decimal('ship', 12, 2)->nullable()->after('lp');
            $table->decimal('profit', 12, 2)->nullable()->after('ship');
            $table->decimal('gpft', 8, 2)->nullable()->after('profit');
            $table->decimal('groi', 8, 2)->nullable()->after('gpft');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('openbox_sales') || ! Schema::hasColumn('openbox_sales', 'channel')) {
            return;
        }

        Schema::table('openbox_sales', function (Blueprint $table) {
            $table->dropColumn(['channel', 'margin_pct', 'lp', 'ship', 'profit', 'gpft', 'groi']);
        });
    }
};
