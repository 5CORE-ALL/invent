<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_overdue_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('color', 7)->default('#dc3545');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('task_overdue_rule_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rule_id')->constrained('task_overdue_rules')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id');
            $table->unsignedSmallInteger('allowed_days');
            $table->timestamps();
            $table->unique('user_id');
            $table->index('rule_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_overdue_rule_users');
        Schema::dropIfExists('task_overdue_rules');
    }
};
