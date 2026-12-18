<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('openbox_sales') || Schema::hasColumn('openbox_sales', 'quantity')) {
            return;
        }

        Schema::table('openbox_sales', function (Blueprint $table) {
            // signed stock change entered with the sale: negative reduced inventory, positive added to it
            $table->integer('quantity')->nullable()->after('channel');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('openbox_sales') && Schema::hasColumn('openbox_sales', 'quantity')) {
            Schema::table('openbox_sales', function (Blueprint $table) {
                $table->dropColumn('quantity');
            });
        }
    }
};
