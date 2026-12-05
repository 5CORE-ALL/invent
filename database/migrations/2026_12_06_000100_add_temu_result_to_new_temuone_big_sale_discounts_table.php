<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What Temu said when the Big Sale discount of a SKU was applied on Temu (enroll in the Official Big Sale):
 * enrolled / failed / skipped, the activity, the goods and Temu's exact message. NULL = never sent to Temu.
 * "Running" on /new-temuone only shows for SKUs Temu really enrolled.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('new_temuone_big_sale_discounts')) {
            return;
        }
        Schema::table('new_temuone_big_sale_discounts', function (Blueprint $table) {
            if (! Schema::hasColumn('new_temuone_big_sale_discounts', 'temu_status')) {
                $table->string('temu_status', 20)->nullable()->after('is_active');
            }
            if (! Schema::hasColumn('new_temuone_big_sale_discounts', 'temu_activity_id')) {
                $table->string('temu_activity_id', 40)->nullable()->after('temu_status');
            }
            if (! Schema::hasColumn('new_temuone_big_sale_discounts', 'temu_goods_id')) {
                $table->string('temu_goods_id', 40)->nullable()->after('temu_activity_id');
            }
            if (! Schema::hasColumn('new_temuone_big_sale_discounts', 'temu_message')) {
                $table->text('temu_message')->nullable()->after('temu_goods_id');
            }
            if (! Schema::hasColumn('new_temuone_big_sale_discounts', 'temu_applied_at')) {
                $table->timestamp('temu_applied_at')->nullable()->after('temu_message');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('new_temuone_big_sale_discounts')) {
            return;
        }
        Schema::table('new_temuone_big_sale_discounts', function (Blueprint $table) {
            foreach (['temu_status', 'temu_activity_id', 'temu_goods_id', 'temu_message', 'temu_applied_at'] as $col) {
                if (Schema::hasColumn('new_temuone_big_sale_discounts', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
