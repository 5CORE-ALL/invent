<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('openbox_inventory_logs')) {
            return;
        }

        Schema::create('openbox_inventory_logs', function (Blueprint $table) {
            $table->id();
            $table->string('sku')->index();             // row SKU as shown on the page
            $table->string('source', 20)->nullable();   // openbox | inventory | incoming
            $table->unsignedBigInteger('row_id')->nullable();
            $table->string('action', 30);               // added | returned | edited | bulk_edit
            $table->integer('old_qty')->nullable();
            $table->integer('new_qty')->nullable();
            $table->string('old_reason', 1000)->nullable();
            $table->string('new_reason', 1000)->nullable();
            $table->string('user_name')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('openbox_inventory_logs');
    }
};
