<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Measured "Today" margins for /all-marketplace-master (T GPFT/GROI/NPFT/NROI), saved in the database
 * by channel:refresh-today-profit. They used to live only in the file cache, which every deploy wipes
 * (optimize:clear), so the Today profit badges sat on "—" after each deploy.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('channel_today_profit')) {
            return;
        }

        Schema::create('channel_today_profit', function (Blueprint $table) {
            $table->id();
            $table->date('ymd')->index();
            $table->string('channel_key', 64);
            $table->decimal('gp_pct', 12, 4)->default(0);
            $table->decimal('cogs_pct', 12, 4)->default(0);
            $table->decimal('sales', 15, 2)->default(0);
            $table->unsignedInteger('orders')->default(0);
            $table->string('basis', 16)->default('today');
            $table->dateTime('as_of')->nullable();
            $table->timestamps();

            $table->unique(['ymd', 'channel_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('channel_today_profit');
    }
};
