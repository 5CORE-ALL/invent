<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('openbox_channel_listings')) {
            return;
        }

        Schema::create('openbox_channel_listings', function (Blueprint $table) {
            $table->id();
            $table->string('sku')->unique();   // UPPER(TRIM(row sku)) as shown on the Open Box godown page
            $table->boolean('ebay')->default(false);
            $table->boolean('reverb')->default(false);
            $table->boolean('vinted')->default(false);
            $table->boolean('depop')->default(false);
            $table->string('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('openbox_channel_listings');
    }
};
