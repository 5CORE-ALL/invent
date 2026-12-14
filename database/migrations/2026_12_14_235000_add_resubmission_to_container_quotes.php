<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Per request: may the forwarder submit a revised quote through the same link? Off by default.
        if (Schema::hasTable('container_quote_requests')) {
            Schema::table('container_quote_requests', function (Blueprint $table) {
                if (! Schema::hasColumn('container_quote_requests', 'allow_resubmission')) {
                    $table->boolean('allow_resubmission')->default(false);
                }
                if (! Schema::hasColumn('container_quote_requests', 'resubmission_allowed_by')) {
                    $table->string('resubmission_allowed_by')->nullable();
                }
                if (! Schema::hasColumn('container_quote_requests', 'resubmission_allowed_at')) {
                    $table->timestamp('resubmission_allowed_at')->nullable();
                }
            });
        }

        // Every resubmitted quote is kept as its own record. The original quote stays untouched in
        // container_quote_received, and `previous_values` is a snapshot of the quote it replaced,
        // so the two can always be compared.
        if (! Schema::hasTable('container_quote_resubmissions')) {
            Schema::create('container_quote_resubmissions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('request_id')->index();
                $table->string('container_number')->index();
                $table->unsignedInteger('revision_no')->default(1);
                $table->string('forwarder')->nullable();
                $table->string('shipping_line')->nullable();
                $table->string('landing_sea_port')->nullable();
                $table->date('est_dt_sail')->nullable();
                $table->decimal('pickup_charges', 14, 2)->nullable();
                $table->decimal('document_charges', 14, 2)->nullable();
                $table->decimal('freight', 14, 2)->nullable();
                $table->decimal('total', 14, 2)->nullable();
                $table->longText('previous_values')->nullable();
                $table->string('submitted_by')->nullable();
                $table->timestamp('submitted_at')->nullable();
                $table->timestamps();
                $table->unique(['request_id', 'revision_no'], 'cqrs_request_revision_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('container_quote_resubmissions');

        if (Schema::hasTable('container_quote_requests')) {
            Schema::table('container_quote_requests', function (Blueprint $table) {
                foreach (['allow_resubmission', 'resubmission_allowed_by', 'resubmission_allowed_at'] as $col) {
                    if (Schema::hasColumn('container_quote_requests', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
