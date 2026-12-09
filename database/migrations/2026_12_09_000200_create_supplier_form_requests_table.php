<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('supplier_form_requests')) {
            Schema::create('supplier_form_requests', function (Blueprint $table) {
                $table->id();
                $table->string('token', 64)->unique();
                $table->unsignedBigInteger('supplier_id')->nullable()->index();
                $table->string('supplier_name')->nullable();
                $table->string('supplier_email')->nullable();
                $table->string('form_key', 40)->index();
                $table->string('created_by')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamp('submitted_at')->nullable();
                $table->string('submitted_ip', 64)->nullable();
                $table->longText('data')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_form_requests');
    }
};
