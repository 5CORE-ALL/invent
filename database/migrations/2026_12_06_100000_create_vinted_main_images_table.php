<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** One row per SKU: the main product image kept for Vinted (Vinted Main Image page). */
    public function up(): void
    {
        if (Schema::hasTable('vinted_main_images')) {
            return;
        }

        Schema::create('vinted_main_images', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 191)->unique();
            $table->string('parent', 191)->nullable();
            $table->string('image_path', 500)->nullable();
            $table->string('original_name', 255)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->string('mime_type', 64)->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('uploaded_by', 191)->nullable();
            $table->timestamp('uploaded_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vinted_main_images');
    }
};
