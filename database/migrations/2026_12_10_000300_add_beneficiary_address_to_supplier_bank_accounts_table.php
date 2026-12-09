<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('supplier_bank_accounts')) {
            return;
        }
        if (! Schema::hasColumn('supplier_bank_accounts', 'beneficiary_address')) {
            Schema::table('supplier_bank_accounts', function (Blueprint $table) {
                $table->string('beneficiary_address', 255)->nullable();
            });
        }
        // the bank address from the Bank Account Form can be longer than the old 50-character limit
        if (Schema::hasColumn('supplier_bank_accounts', 'address') && in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE supplier_bank_accounts MODIFY address VARCHAR(255) NULL');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('supplier_bank_accounts') && Schema::hasColumn('supplier_bank_accounts', 'beneficiary_address')) {
            Schema::table('supplier_bank_accounts', function (Blueprint $table) {
                $table->dropColumn('beneficiary_address');
            });
        }
    }
};
