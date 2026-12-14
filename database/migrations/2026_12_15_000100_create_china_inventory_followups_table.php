<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('china_inventory_followups')) {
            return;
        }

        Schema::create('china_inventory_followups', function (Blueprint $table) {
            $table->id();
            $table->string('supplier', 191);
            $table->string('sku', 191)->index();
            $table->unsignedInteger('qty')->default(0);
            $table->string('created_by', 191)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('china_inventory_followups');
    }
};
