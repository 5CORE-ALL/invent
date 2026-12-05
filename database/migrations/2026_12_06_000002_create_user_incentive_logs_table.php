<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('user_incentive_logs')) {
            return;
        }

        Schema::create('user_incentive_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_incentive_id')->nullable()->index();
            $table->unsignedBigInteger('user_id')->index();
            // created | changed | paid | closed | ended | reopened | transferred | deleted
            $table->string('event', 24);
            $table->string('title', 200)->nullable();
            $table->decimal('amount', 12, 2)->nullable();
            $table->string('cutoff', 32)->nullable();
            $table->string('detail', 500)->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_incentive_logs');
    }
};
