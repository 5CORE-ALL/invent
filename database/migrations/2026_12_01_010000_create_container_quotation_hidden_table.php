<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Containers hidden from the default list on /quotations-container (shared by all users). */
    public function up(): void
    {
        if (Schema::hasTable('container_quotation_hidden')) {
            return;
        }

        Schema::create('container_quotation_hidden', function (Blueprint $table) {
            $table->id();
            $table->string('container_number', 191)->unique();
            $table->string('hidden_by', 191)->nullable();
            $table->timestamp('hidden_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('container_quotation_hidden');
    }
};
