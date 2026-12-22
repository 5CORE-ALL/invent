<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per (team member, metric, day): the value of a /tasks/summary column that day.
 * Feeds the history dots of TAT (days) and ETC P (pending hours).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('task_metric_history')) {
            return;
        }

        Schema::create('task_metric_history', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('metric', 20);
            $table->date('snap_date');
            $table->decimal('value', 10, 1);
            $table->unsignedInteger('samples')->default(0);
            $table->timestamp('captured_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'metric', 'snap_date'], 'task_metric_history_user_day_unique');
            $table->index(['metric', 'snap_date'], 'task_metric_history_metric_day_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_metric_history');
    }
};
