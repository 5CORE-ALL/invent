<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who ticked or unticked "Removed" on a case, and when. Shown in the History column. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ebay_item_not_received_removal_log')) {
            Schema::create('ebay_item_not_received_removal_log', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('record_id')->index();
                $table->boolean('removed');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->timestamp('created_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ebay_item_not_received_removal_log');
    }
};
