<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // When a forwarder's quote is cleared ("C" button in the QR Form) a full copy is kept here,
        // so nothing is lost and the earlier quotation can still be looked up.
        if (Schema::hasTable('container_quote_clear_log')) {
            return;
        }

        Schema::create('container_quote_clear_log', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('request_id')->index();
            $table->string('container_number')->index();
            $table->string('forwarder')->nullable();
            $table->longText('snapshot')->nullable();
            $table->string('cleared_by')->nullable();
            $table->timestamp('cleared_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('container_quote_clear_log');
    }
};
