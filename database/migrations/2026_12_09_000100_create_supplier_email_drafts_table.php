<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('supplier_email_drafts')) {
            Schema::create('supplier_email_drafts', function (Blueprint $table) {
                $table->id();
                $table->string('subject');
                $table->text('body');
                $table->string('created_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_email_drafts');
    }
};
