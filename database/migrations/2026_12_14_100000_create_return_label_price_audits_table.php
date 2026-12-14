<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per audit of a channel's return label pricing (high / moderate / low). The newest row is the
 * channel's current verdict; older rows are its history.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('return_label_price_audits')) {
            return;
        }

        Schema::create('return_label_price_audits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('channel_id')->index();
            $table->string('channel', 191);
            $table->string('rating', 16);
            $table->text('note')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name', 191)->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('return_label_price_audits');
    }
};
