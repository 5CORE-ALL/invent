<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Manual "Status" of a supplier (Active / On Hold / Inactive / Blacklisted); only set by hand, only for Type = Supplier. */
    public function up(): void
    {
        if (Schema::hasTable('suppliers') && ! Schema::hasColumn('suppliers', 'status')) {
            Schema::table('suppliers', function (Blueprint $table) {
                $table->string('status', 30)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('suppliers') && Schema::hasColumn('suppliers', 'status')) {
            Schema::table('suppliers', function (Blueprint $table) {
                $table->dropColumn('status');
            });
        }
    }
};
