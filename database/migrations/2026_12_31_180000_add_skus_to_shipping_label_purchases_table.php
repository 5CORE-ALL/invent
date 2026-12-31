<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('shipping_label_purchases') || Schema::hasColumn('shipping_label_purchases', 'skus')) {
            return;
        }
        Schema::table('shipping_label_purchases', function (Blueprint $table) {
            // SKU(s) on the order the label was bought for, e.g. "CS 06 2W x2, PP 1001".
            $table->string('skus', 500)->nullable()->after('order_number');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('shipping_label_purchases', 'skus')) {
            Schema::table('shipping_label_purchases', function (Blueprint $table) {
                $table->dropColumn('skus');
            });
        }
    }
};
