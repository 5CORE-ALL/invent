<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('container_forwarder_history')) {
            Schema::create('container_forwarder_history', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('forwarder_id')->nullable()->index();
                $table->string('forwarder_name')->index();
                $table->string('container_number')->nullable();
                $table->string('issue_type', 100)->index();
                $table->text('note')->nullable();
                $table->string('created_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('container_forwarder_history');
    }
};
