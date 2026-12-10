<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row = "this person chose to skip the DAR for this day" so the desktop app lets them
     * clock out without filing it. Unique per user and day: skipping twice is a no-op.
     */
    public function up(): void
    {
        if (Schema::hasTable('dar_skips')) {
            return;
        }

        Schema::create('dar_skips', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('skip_date');
            $table->timestamps();

            $table->unique(['user_id', 'skip_date']);
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dar_skips');
    }
};
