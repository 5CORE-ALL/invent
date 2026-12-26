<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cc_message_checklists')) {
            return;
        }
        if (! Schema::hasColumn('cc_message_checklists', 'screenshots')) {
            Schema::table('cc_message_checklists', function (Blueprint $table) {
                $table->json('screenshots')->nullable()->after('notes');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('cc_message_checklists') && Schema::hasColumn('cc_message_checklists', 'screenshots')) {
            Schema::table('cc_message_checklists', function (Blueprint $table) {
                $table->dropColumn('screenshots');
            });
        }
    }
};
