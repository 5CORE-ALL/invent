<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Daily copy of Amazon's official On-Time Delivery Rate (amazon:sync-otdr). Amazon only returns the
 * current figures, so the history exists here only from the first day the command runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('amazon_otdr_snapshots')) {
            return;
        }

        Schema::create('amazon_otdr_snapshots', function (Blueprint $table) {
            $table->id();
            $table->string('marketplace_id', 32);
            $table->date('snapshot_date');
            // Unit based, 14 days, US only: the figure Amazon's policy uses. Rates are fractions (0.9 = 90%).
            $table->decimal('unit_rate', 7, 5)->nullable();
            $table->unsignedInteger('unit_on_time_count')->nullable();
            $table->unsignedInteger('unit_total_count')->nullable();
            $table->date('unit_from')->nullable();
            $table->date('unit_to')->nullable();
            $table->string('unit_status', 16)->nullable();
            $table->decimal('unit_target', 7, 5)->nullable();
            // Shipment based, over a longer window.
            $table->decimal('shipment_rate', 7, 5)->nullable();
            $table->unsignedInteger('shipment_on_time_count')->nullable();
            $table->unsignedInteger('shipment_tracked_count')->nullable();
            $table->date('shipment_from')->nullable();
            $table->date('shipment_to')->nullable();
            $table->string('report_id', 64)->nullable();
            $table->json('raw')->nullable();
            $table->timestamps();
            $table->unique(['marketplace_id', 'snapshot_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('amazon_otdr_snapshots');
    }
};
