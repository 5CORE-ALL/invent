<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('page_sops')) {
            Schema::create('page_sops', function (Blueprint $table) {
                $table->id();
                $table->string('page_key')->unique();   // the page's route, e.g. quotations-container
                $table->longText('sop')->nullable();
                $table->longText('dos')->nullable();
                $table->longText('donts')->nullable();
                $table->string('updated_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('page_sops');
    }
};
