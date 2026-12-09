<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('supplier_draft_forms')) {
            Schema::create('supplier_draft_forms', function (Blueprint $table) {
                $table->id();
                // custom drafts use their real id; the built-in defaults use -1..-n
                $table->integer('draft_id')->unique();
                $table->string('form_key', 50);
                $table->string('updated_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_draft_forms');
    }
};
