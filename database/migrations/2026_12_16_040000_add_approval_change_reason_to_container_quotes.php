<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A container's approval can be removed or moved to another quote, but only with a reason.
 * The reason on the quote that is approved now, plus a log of every change (including removals).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('container_quote_received')) {
            Schema::table('container_quote_received', function (Blueprint $table) {
                if (! Schema::hasColumn('container_quote_received', 'approval_reason')) {
                    $table->text('approval_reason')->nullable();
                }
            });
        }

        if (! Schema::hasTable('container_quote_approval_log')) {
            Schema::create('container_quote_approval_log', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('quote_id')->index();
                $table->string('container_number')->index();
                $table->string('forwarder')->nullable();
                $table->string('action', 20);
                $table->unsignedBigInteger('previous_quote_id')->nullable();
                $table->string('previous_forwarder')->nullable();
                $table->text('reason')->nullable();
                $table->string('changed_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('container_quote_approval_log');

        if (Schema::hasTable('container_quote_received') && Schema::hasColumn('container_quote_received', 'approval_reason')) {
            Schema::table('container_quote_received', function (Blueprint $table) {
                $table->dropColumn('approval_reason');
            });
        }
    }
};
