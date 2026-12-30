<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('label_studio_best_rates')) {
            return;
        }
        // The best shipping rate found for each Veeqo order. Shared by every user and kept across reloads / cache clears.
        Schema::create('label_studio_best_rates', function (Blueprint $table) {
            $table->id();
            $table->string('order_id', 60)->unique();
            $table->string('sig', 40);
            $table->decimal('amount', 10, 2);
            $table->string('label', 190)->nullable();
            $table->timestamp('priced_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('label_studio_best_rates');
    }
};
