<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** /followup: one short remark (max 180 characters) per team member. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('followup_remarks')) {
            return;
        }

        Schema::create('followup_remarks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('member_id')->unique();
            $table->string('remarks', 180);
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('followup_remarks');
    }
};
