<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The late shipment report now serves eBay 1, 2 and 3: which account a row belongs to (existing rows are eBay 1). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ebay_late_shipment_records') && ! Schema::hasColumn('ebay_late_shipment_records', 'channel')) {
            Schema::table('ebay_late_shipment_records', function (Blueprint $table) {
                $table->unsignedTinyInteger('channel')->default(1)->after('id')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ebay_late_shipment_records', 'channel')) {
            Schema::table('ebay_late_shipment_records', function (Blueprint $table) {
                $table->dropColumn('channel');
            });
        }
    }
};