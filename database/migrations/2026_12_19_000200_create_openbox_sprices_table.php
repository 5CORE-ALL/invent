<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('openbox_sprices')) {
            return;
        }

        Schema::create('openbox_sprices', function (Blueprint $table) {
            $table->id();
            $table->string('sku')->unique();
            $table->decimal('sprice', 10, 2);
            $table->string('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('openbox_sprices');
    }
};
