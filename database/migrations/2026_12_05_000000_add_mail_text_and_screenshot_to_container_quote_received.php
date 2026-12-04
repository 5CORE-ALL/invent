<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('container_quote_received')) {
            return;
        }

        Schema::table('container_quote_received', function (Blueprint $table) {
            if (! Schema::hasColumn('container_quote_received', 'mail_text')) {
                $table->text('mail_text')->nullable()->after('total');
            }
            if (! Schema::hasColumn('container_quote_received', 'screenshot_path')) {
                $table->string('screenshot_path', 255)->nullable()->after('mail_text');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('container_quote_received')) {
            return;
        }

        Schema::table('container_quote_received', function (Blueprint $table) {
            foreach (['screenshot_path', 'mail_text'] as $col) {
                if (Schema::hasColumn('container_quote_received', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
