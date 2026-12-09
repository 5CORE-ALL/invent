<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('supplier_hidden_drafts')) {
            Schema::create('supplier_hidden_drafts', function (Blueprint $table) {
                $table->integer('draft_id')->primary(); // negative id of a built-in default draft
                $table->string('hidden_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_hidden_drafts');
    }
};
