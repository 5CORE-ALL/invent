<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('shipping_label_purchases') || Schema::hasColumn('shipping_label_purchases', 'downloaded_at')) {
            return;
        }
        Schema::table('shipping_label_purchases', function (Blueprint $table) {
            // When the label was last put into a downloaded ZIP (null = new, not downloaded yet) and how many times.
            $table->timestamp('downloaded_at')->nullable();
            $table->unsignedInteger('downloaded_count')->default(0);
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('shipping_label_purchases', 'downloaded_at')) {
            Schema::table('shipping_label_purchases', function (Blueprint $table) {
                $table->dropColumn(['downloaded_at', 'downloaded_count']);
            });
        }
    }
};
