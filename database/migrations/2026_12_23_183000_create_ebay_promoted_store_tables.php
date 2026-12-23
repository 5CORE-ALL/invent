<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ebay_promoted_store_charges')) {
            Schema::create('ebay_promoted_store_charges', function (Blueprint $table) {
                $table->id();
                $table->string('account', 10);
                $table->string('entry_key', 64);
                $table->dateTime('entry_date')->nullable()->index();
                $table->string('entry_type', 60);
                $table->string('campaign_id', 30)->nullable()->index();
                $table->date('click_date')->nullable()->index();
                $table->unsignedInteger('clicks')->nullable();
                $table->decimal('avg_cpc', 10, 2)->nullable();
                $table->decimal('amount', 12, 2)->default(0);
                $table->json('raw');
                $table->timestamps();
                $table->unique(['account', 'entry_key'], 'ebay_ps_charges_account_key_unique');
            });
        }

        // eBay's API never returns a Promoted Stores campaign name, so it is typed in once on the page.
        if (! Schema::hasTable('ebay_promoted_store_campaigns')) {
            Schema::create('ebay_promoted_store_campaigns', function (Blueprint $table) {
                $table->string('campaign_id', 30)->primary();
                $table->string('name');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ebay_promoted_store_campaigns');
        Schema::dropIfExists('ebay_promoted_store_charges');
    }
};
