<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * /missing-listing and the Listing Manager list channel_master rows, so Alibaba needs one (Active).
     */
    public function up(): void
    {
        if (! Schema::hasTable('channel_master')) {
            return;
        }

        $match = "LOWER(REPLACE(REPLACE(REPLACE(channel, ' ', ''), '-', ''), '_', '')) IN ('alibaba', 'alibabacom')";

        if (DB::table('channel_master')->whereRaw($match)->exists()) {
            DB::table('channel_master')->whereRaw($match)->update(array_filter(
                ['status' => 'Active', 'updated_at' => now()],
                fn ($key) => Schema::hasColumn('channel_master', $key),
                ARRAY_FILTER_USE_KEY
            ));

            return;
        }

        $percentage = 100;
        if (Schema::hasTable('marketplace_percentages')) {
            $percentage = DB::table('marketplace_percentages')
                ->whereRaw('LOWER(TRIM(marketplace)) = ?', ['alibaba'])
                ->value('percentage') ?? 100;
        }

        $row = array_filter([
            'channel' => 'Alibaba',
            'type' => 'B2B',
            'status' => 'Active',
            'channel_percentage' => $percentage,
            'created_at' => now(),
            'updated_at' => now(),
        ], fn ($key) => Schema::hasColumn('channel_master', $key), ARRAY_FILTER_USE_KEY);

        DB::table('channel_master')->insert($row);
    }

    public function down(): void
    {
        // Keep the channel row; it may have been created by hand.
    }
};
