<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** One row per saved remark: the newest is the current one, the rest are its history. */
    public function up(): void
    {
        if (Schema::hasTable('on_time_delivery_remarks')) {
            return;
        }

        Schema::create('on_time_delivery_remarks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('record_id')->index();
            $table->string('remark', 1000);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('on_time_delivery_remarks');
    }
};
