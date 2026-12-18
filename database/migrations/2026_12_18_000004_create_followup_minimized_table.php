<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * /followup: a viewer can minimize a row for a chosen period
 * (hourly, daily, bi-weekly, weekly, fortnightly, monthly). The row stays
 * hidden for that viewer until hidden_until passes or it is restored.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('followup_minimized')) {
            return;
        }

        Schema::create('followup_minimized', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');   // who minimized it
            $table->unsignedBigInteger('member_id'); // the row that is hidden
            $table->string('frequency', 20);
            $table->dateTime('hidden_until');
            $table->timestamps();

            $table->unique(['user_id', 'member_id']);
            $table->index(['user_id', 'hidden_until']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('followup_minimized');
    }
};
