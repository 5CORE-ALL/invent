<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('speed_tests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('attendance_session_id')->nullable();
            $table->uuid('run_id')->nullable()->unique();
            // UTC throughout, so a daylight-saving change cannot shorten the 15-day interval.
            $table->dateTime('scheduled_at');
            $table->dateTime('started_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->decimal('download_mbps', 10, 2)->nullable();
            $table->decimal('upload_mbps', 10, 2)->nullable();
            $table->decimal('latency_ms', 8, 2)->nullable();
            $table->dateTime('alert_sent_at')->nullable();
            $table->index(['user_id', 'id']);
            $table->index(['alert_sent_at', 'completed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('speed_tests');
    }
};
