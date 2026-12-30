<?php

use App\Models\UserWorldClockPreference;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        UserWorldClockPreference::ensureTable();
    }

    public function down(): void
    {
        Schema::dropIfExists(UserWorldClockPreference::TABLE);
    }
};
