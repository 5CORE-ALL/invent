<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('container_quote_drafts')) {
            Schema::create('container_quote_drafts', function (Blueprint $table) {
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
        Schema::dropIfExists('container_quote_drafts');
    }
};
