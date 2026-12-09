<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('suppliers') && ! Schema::hasColumn('suppliers', 'photo')) {
            Schema::table('suppliers', function (Blueprint $table) {
                $table->string('photo')->nullable(); // file name inside public/uploads/suppliers
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('suppliers') && Schema::hasColumn('suppliers', 'photo')) {
            Schema::table('suppliers', function (Blueprint $table) {
                $table->dropColumn('photo');
            });
        }
    }
};
