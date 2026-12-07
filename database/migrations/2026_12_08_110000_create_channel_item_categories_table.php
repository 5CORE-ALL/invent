<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The categories a marketplace really accepts (Macy's: the category tree of its API, or the categories of the
     * uploaded template sheet) with the columns each category needs. Item Data pages pick their categories from here.
     */
    public function up(): void
    {
        if (Schema::hasTable('channel_item_categories')) {
            return;
        }

        Schema::create('channel_item_categories', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 40);
            $table->string('path', 500);
            $table->char('path_hash', 40);
            $table->string('code', 191)->nullable();
            $table->string('source', 20)->default('sheet'); // sheet | api
            $table->longText('fields')->nullable(); // [{name, code, req: R|O}]
            $table->timestamp('fields_at')->nullable();
            $table->timestamps();

            $table->unique(['channel', 'path_hash']);
            $table->index(['channel', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('channel_item_categories');
    }
};
