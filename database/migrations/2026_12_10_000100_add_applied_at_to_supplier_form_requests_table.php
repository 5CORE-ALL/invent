<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('supplier_form_requests') && ! Schema::hasColumn('supplier_form_requests', 'applied_at')) {
            Schema::table('supplier_form_requests', function (Blueprint $table) {
                $table->timestamp('applied_at')->nullable(); // when the answers were copied into the supplier record
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('supplier_form_requests') && Schema::hasColumn('supplier_form_requests', 'applied_at')) {
            Schema::table('supplier_form_requests', function (Blueprint $table) {
                $table->dropColumn('applied_at');
            });
        }
    }
};
