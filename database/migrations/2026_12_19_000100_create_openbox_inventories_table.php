<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('openbox_inventories')) {
            return;
        }

        Schema::create('openbox_inventories', function (Blueprint $table) {
            $table->id();
            $table->string('sku')->unique();          // e.g. "ABC-123 OPENBOX"
            $table->string('base_sku')->index();      // original SKU from Product Master
            $table->integer('quantity')->default(0);
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->string('reason')->nullable();
            $table->string('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('openbox_inventories');
    }
};
