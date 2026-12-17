<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per fluf:sync-sales run per channel, so the health check can show the last
 * successful sync for Depop and Vinted separately and detect repeated failures.
 * New table only; nothing existing is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fluf_sync_runs')) {
            return;
        }
        Schema::create('fluf_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 20);
            $table->string('status', 12); // success | partial | failed
            $table->unsignedInteger('found')->default(0);
            $table->unsignedInteger('added')->default(0);
            $table->unsignedInteger('updated')->default(0);
            $table->unsignedInteger('removed')->default(0);
            $table->unsignedInteger('skipped')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->string('error', 500)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['channel', 'status', 'finished_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fluf_sync_runs');
    }
};
