<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('to_order_issue_reports')) {
            Schema::create('to_order_issue_reports', function (Blueprint $table) {
                $table->id();
                $table->string('sku', 191)->index();
                $table->text('issue_text');
                $table->text('corrective_action')->nullable();
                $table->string('screenshot_path', 500)->nullable();
                $table->string('video_path', 500)->nullable();
                $table->string('created_by', 191)->nullable();
                $table->unsignedBigInteger('created_by_id')->nullable();
                $table->string('updated_by', 191)->nullable();
                $table->unsignedBigInteger('updated_by_id')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('to_order_issue_report_histories')) {
            Schema::create('to_order_issue_report_histories', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('report_id')->index();
                $table->string('sku', 191)->index();
                $table->string('action', 20); // created | updated | deleted
                $table->json('changes')->nullable(); // [{field, label, old, new}]
                $table->string('user_name', 191)->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('to_order_issue_report_histories');
        Schema::dropIfExists('to_order_issue_reports');
    }
};
