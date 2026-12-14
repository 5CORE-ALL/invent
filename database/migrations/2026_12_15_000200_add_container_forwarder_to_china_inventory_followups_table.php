<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('china_inventory_followups')) {
            return;
        }

        Schema::table('china_inventory_followups', function (Blueprint $table) {
            if (! Schema::hasColumn('china_inventory_followups', 'container_no')) {
                $table->string('container_no', 191)->nullable()->after('supplier');
            }
            if (! Schema::hasColumn('china_inventory_followups', 'forwarder')) {
                $table->string('forwarder', 191)->nullable()->after('container_no');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('china_inventory_followups')) {
            return;
        }

        Schema::table('china_inventory_followups', function (Blueprint $table) {
            foreach (['container_no', 'forwarder'] as $col) {
                if (Schema::hasColumn('china_inventory_followups', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
