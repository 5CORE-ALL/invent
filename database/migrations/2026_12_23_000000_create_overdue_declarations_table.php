<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per person and day: they ticked "I will fix my overdue tasks" before clocking out,
     * together with the figures they were shown at that moment.
     */
    public function up(): void
    {
        if (Schema::hasTable('overdue_declarations')) {
            return;
        }

        Schema::create('overdue_declarations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('declared_on');
            $table->unsignedInteger('current_overdue');
            $table->decimal('average_overdue', 8, 1)->nullable();
            $table->decimal('average_days_late', 8, 1)->nullable();
            $table->decimal('average_score', 5, 2)->nullable();
            $table->string('declaration', 500);
            $table->timestamps();

            $table->unique(['user_id', 'declared_on']);
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('overdue_declarations');
    }
};
