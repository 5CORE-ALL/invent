<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rows of the CJ Dropshipping "SKU Sales Information" sheet uploaded on
     * /cjdropshipping/analytics. The table is truncated on every upload.
     */
    public function up(): void
    {
        if (Schema::hasTable('cj_analytics_uploads')) {
            return;
        }

        Schema::create('cj_analytics_uploads', function (Blueprint $t) {
            $t->id();
            $t->string('cj_spu', 60)->nullable()->index();
            $t->string('spu_item_number', 200)->nullable();
            $t->string('product_name', 500)->nullable();
            $t->string('sku', 80)->nullable()->index();
            $t->string('sku_item_number', 200)->nullable()->index();
            $t->string('option1', 100)->nullable();
            $t->string('option1_value', 200)->nullable();
            $t->string('option2', 100)->nullable();
            $t->string('option2_value', 200)->nullable();
            $t->string('option3', 100)->nullable();
            $t->string('option3_value', 200)->nullable();
            $t->decimal('commodity_price', 12, 2)->nullable();
            $t->decimal('self_pickup_price', 12, 2)->nullable();
            $t->decimal('declaration_price', 12, 2)->nullable();
            $t->unsignedInteger('count1')->nullable();
            $t->decimal('price1', 12, 2)->nullable();
            $t->unsignedInteger('count2')->nullable();
            $t->decimal('price2', 12, 2)->nullable();
            $t->unsignedInteger('count3')->nullable();
            $t->decimal('price3', 12, 2)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cj_analytics_uploads');
    }
};
