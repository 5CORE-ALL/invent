<?php

use App\Support\TaskCounts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tasks')) {
            return;
        }
        TaskCounts::ensureSchema();
        TaskCounts::backfillAll();
    }

    public function down(): void
    {
        Schema::dropIfExists(TaskCounts::SNAPSHOTS);
        $cols = array_values(array_filter(['open_count', 'close_count', 'count_source'], fn ($c) => Schema::hasColumn('tasks', $c)));
        if ($cols !== []) {
            Schema::table('tasks', fn (Blueprint $table) => $table->dropColumn($cols));
        }
    }
};
