<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rule_book_rules')) {
            Schema::create('rule_book_rules', function (Blueprint $table) {
                $table->id();
                $table->string('title');
                $table->longText('body')->nullable();
                $table->unsignedInteger('sort_order')->default(0)->index();
                $table->string('created_by')->nullable();
                $table->string('updated_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rule_book_rules');
    }
};
