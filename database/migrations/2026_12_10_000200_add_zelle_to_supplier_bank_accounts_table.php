<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('supplier_bank_accounts') && ! Schema::hasColumn('supplier_bank_accounts', 'zelle')) {
            Schema::table('supplier_bank_accounts', function (Blueprint $table) {
                $table->string('zelle', 80)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('supplier_bank_accounts') && Schema::hasColumn('supplier_bank_accounts', 'zelle')) {
            Schema::table('supplier_bank_accounts', function (Blueprint $table) {
                $table->dropColumn('zelle');
            });
        }
    }
};
