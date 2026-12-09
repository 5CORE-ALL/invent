<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('supplier_form_requests')) {
            return;
        }
        Schema::table('supplier_form_requests', function (Blueprint $table) {
            if (! Schema::hasColumn('supplier_form_requests', 'reopened_at')) {
                $table->timestamp('reopened_at')->nullable();   // set when 5Core asks the supplier to resubmit
            }
            if (! Schema::hasColumn('supplier_form_requests', 'reopened_by')) {
                $table->string('reopened_by')->nullable();
            }
            if (! Schema::hasColumn('supplier_form_requests', 'history')) {
                $table->json('history')->nullable();            // earlier submissions of the same link
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('supplier_form_requests')) {
            return;
        }
        Schema::table('supplier_form_requests', function (Blueprint $table) {
            foreach (['reopened_at', 'reopened_by', 'history'] as $col) {
                if (Schema::hasColumn('supplier_form_requests', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
