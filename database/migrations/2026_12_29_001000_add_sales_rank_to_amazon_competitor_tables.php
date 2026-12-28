<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('amazon_sku_competitors', function (Blueprint $table) {
            if (! Schema::hasColumn('amazon_sku_competitors', 'sales_rank')) {
                $table->unsignedInteger('sales_rank')->nullable()->after('reviews');
            }
            if (! Schema::hasColumn('amazon_sku_competitors', 'sales_rank_category')) {
                $table->string('sales_rank_category', 191)->nullable()->after('sales_rank');
            }
            if (! Schema::hasColumn('amazon_sku_competitors', 'sales_rank_text')) {
                $table->string('sales_rank_text', 1000)->nullable()->after('sales_rank_category');
            }
        });

        Schema::table('amazon_competitor_asins', function (Blueprint $table) {
            if (! Schema::hasColumn('amazon_competitor_asins', 'sales_rank')) {
                $table->unsignedInteger('sales_rank')->nullable()->after('reviews');
            }
            if (! Schema::hasColumn('amazon_competitor_asins', 'sales_rank_category')) {
                $table->string('sales_rank_category', 191)->nullable()->after('sales_rank');
            }
            if (! Schema::hasColumn('amazon_competitor_asins', 'sales_rank_text')) {
                $table->string('sales_rank_text', 1000)->nullable()->after('sales_rank_category');
            }
        });
    }

    public function down(): void
    {
        Schema::table('amazon_sku_competitors', function (Blueprint $table) {
            foreach (['sales_rank_text', 'sales_rank_category', 'sales_rank'] as $col) {
                if (Schema::hasColumn('amazon_sku_competitors', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('amazon_competitor_asins', function (Blueprint $table) {
            foreach (['sales_rank_text', 'sales_rank_category', 'sales_rank'] as $col) {
                if (Schema::hasColumn('amazon_competitor_asins', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
