<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('china_inventory_followups')) {
            Schema::table('china_inventory_followups', function (Blueprint $table) {
                if (! Schema::hasColumn('china_inventory_followups', 'received_at')) {
                    $table->timestamp('received_at')->nullable()->index();
                }
                if (! Schema::hasColumn('china_inventory_followups', 'received_by')) {
                    $table->string('received_by', 191)->nullable();
                }
                if (! Schema::hasColumn('china_inventory_followups', 'received_remarks')) {
                    $table->text('received_remarks')->nullable();
                }
            });
        }

        if (! Schema::hasTable('china_inventory_followup_history')) {
            Schema::create('china_inventory_followup_history', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('followup_id')->index();
                $table->string('sku', 191)->nullable();
                $table->string('action', 50); // added | received | remark_updated
                $table->text('remarks')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('user_name', 191)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('china_inventory_followup_history');

        if (Schema::hasTable('china_inventory_followups')) {
            Schema::table('china_inventory_followups', function (Blueprint $table) {
                foreach (['received_at', 'received_by', 'received_remarks'] as $col) {
                    if (Schema::hasColumn('china_inventory_followups', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
