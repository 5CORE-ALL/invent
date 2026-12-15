<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A short reference kept on a forwarder (Suppliers page, type Forwarders) and shown next to that name in the forwarder options. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('suppliers') && ! Schema::hasColumn('suppliers', 'reference')) {
            Schema::table('suppliers', function (Blueprint $table) {
                $table->string('reference', 100)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('suppliers') && Schema::hasColumn('suppliers', 'reference')) {
            Schema::table('suppliers', function (Blueprint $table) {
                $table->dropColumn('reference');
            });
        }
    }
};
