<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('to_order_analysis') && ! Schema::hasColumn('to_order_analysis', 'sourcing_link')) {
            Schema::table('to_order_analysis', function (Blueprint $table) {
                $table->text('sourcing_link')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('to_order_analysis') && Schema::hasColumn('to_order_analysis', 'sourcing_link')) {
            Schema::table('to_order_analysis', function (Blueprint $table) {
                $table->dropColumn('sourcing_link');
            });
        }
    }
};
