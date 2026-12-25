<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('shipping_label_purchases')) {
            return;
        }
        Schema::create('shipping_label_purchases', function (Blueprint $table) {
            $table->id();
            $table->string('quote_id', 40)->nullable();
            $table->string('order_id', 60)->nullable()->index();
            $table->string('order_number', 100)->nullable()->index();
            $table->unsignedBigInteger('allocation_id')->nullable();
            $table->string('provider', 30)->index();
            $table->string('carrier', 40)->nullable();
            $table->string('service', 190)->nullable();
            $table->decimal('amount', 10, 2)->nullable();
            $table->string('currency', 8)->default('USD');
            $table->string('tracking_number', 100)->nullable()->index();
            $table->text('label_url')->nullable();
            $table->string('label_path', 255)->nullable();
            $table->string('to_name', 190)->nullable();
            $table->string('to_zip', 20)->nullable();
            $table->decimal('weight_oz', 10, 2)->nullable();
            $table->decimal('cheapest_amount', 10, 2)->nullable();
            $table->string('status', 20)->default('purchased')->index();
            $table->text('error')->nullable();
            $table->longText('response')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipping_label_purchases');
    }
};
