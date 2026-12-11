<?php

use App\Support\Marketplace\Tiktok2GmvAdsTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Tiktok2GmvAdsTable::ensure();
    }

    public function down(): void
    {
        Schema::dropIfExists(Tiktok2GmvAdsTable::NAME);
    }
};
