<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The Dil vs SBid rule is gone (Ads Rule PMT is the only bid rule). Drop its saved slabs, tables,
     * overlays, caps and On / Off switch for every eBay account.
     */
    public function up(): void
    {
        if (! Schema::hasTable('ebay_sbid_rules')) {
            return;
        }

        DB::table('ebay_sbid_rules')->whereIn('key', [
            'ebay1_dil_sbid', 'ebay2_dil_sbid', 'ebay3_dil_sbid',
        ])->delete();
    }

    public function down(): void
    {
        // The deleted settings are not restored.
    }
};
