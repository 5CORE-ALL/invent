<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Separate "Req" per sheet tag AND creator (Mariya / Rahul) for the creator Tags filters on
 * /facebook-all-ads-sheet. Until a creator gets its own value the tag's general Req is shown.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('facebook_sheet_tag_creator_reqs') || ! Schema::hasTable('facebook_sheet_tags')) {
            return;
        }

        Schema::create('facebook_sheet_tag_creator_reqs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tag_id')->constrained('facebook_sheet_tags')->cascadeOnDelete();
            $table->string('creator', 64);
            $table->unsignedInteger('req')->default(10);
            $table->timestamps();

            $table->unique(['tag_id', 'creator']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('facebook_sheet_tag_creator_reqs');
    }
};
