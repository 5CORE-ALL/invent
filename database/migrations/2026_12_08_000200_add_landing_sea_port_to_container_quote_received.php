<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('container_quote_received') || Schema::hasColumn('container_quote_received', 'landing_sea_port')) {
            return;
        }

        Schema::table('container_quote_received', function (Blueprint $table) {
            $table->string('landing_sea_port')->nullable()->after('shipping_line');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('container_quote_received') && Schema::hasColumn('container_quote_received', 'landing_sea_port')) {
            Schema::table('container_quote_received', function (Blueprint $table) {
                $table->dropColumn('landing_sea_port');
            });
        }
    }
};
