<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cc_message_audits')) {
            return;
        }

        Schema::create('cc_message_audits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('channel_id')->index();
            $table->string('channel')->nullable();
            $table->unsignedBigInteger('auditor_user_id')->nullable();
            $table->string('auditor_name')->nullable();
            $table->unsignedBigInteger('executive_user_id')->nullable();
            $table->string('executive_name')->nullable();
            $table->unsignedInteger('messages_checked')->nullable();
            $table->json('checks');
            $table->unsignedSmallInteger('pass_count')->default(0);
            $table->unsignedSmallInteger('fail_count')->default(0);
            $table->unsignedSmallInteger('na_count')->default(0);
            $table->unsignedTinyInteger('score')->nullable();
            $table->text('remark')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cc_message_audits');
    }
};
