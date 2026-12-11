<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_master')) {
            return;
        }

        if (! Schema::hasColumn('product_master', 'video_warehouse')) {
            Schema::table('product_master', function (Blueprint $table) {
                $table->string('video_warehouse', 500)->nullable();
            });
        }
        if (! Schema::hasColumn('product_master', 'video_warehouse_status')) {
            Schema::table('product_master', function (Blueprint $table) {
                $table->string('video_warehouse_status', 50)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('product_master')) {
            return;
        }

        $toDrop = array_values(array_filter(
            ['video_warehouse', 'video_warehouse_status'],
            fn (string $col) => Schema::hasColumn('product_master', $col)
        ));
        if ($toDrop !== []) {
            Schema::table('product_master', function (Blueprint $table) use ($toDrop) {
                $table->dropColumn($toDrop);
            });
        }
    }
};
