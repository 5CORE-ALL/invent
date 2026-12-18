<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('openbox_sales')) {
            return;
        }

        Schema::create('openbox_sales', function (Blueprint $table) {
            $table->id();
            $table->string('sku')->index();
            $table->decimal('sale_value', 12, 2);
            $table->string('sold_by')->nullable();
            $table->timestamp('sold_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('openbox_sales');
    }
};
