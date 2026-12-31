<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The "Removed" tick on /item-not-received-ebay1: the case has been removed from eBay's count. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ebay_item_not_received_records') && ! Schema::hasColumn('ebay_item_not_received_records', 'removed')) {
            Schema::table('ebay_item_not_received_records', function (Blueprint $table) {
                $table->boolean('removed')->default(false)->after('included_in_rate');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ebay_item_not_received_records', 'removed')) {
            Schema::table('ebay_item_not_received_records', function (Blueprint $table) {
                $table->dropColumn('removed');
            });
        }
    }
};
