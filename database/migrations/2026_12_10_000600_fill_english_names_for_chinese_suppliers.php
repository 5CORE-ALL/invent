<?php

use App\Support\EnglishName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Chinese supplier names that have no alias yet get their English (pinyin) spelling as alias. */
    public function up(): void
    {
        if (! Schema::hasTable('suppliers') || ! Schema::hasColumn('suppliers', 'alias')) {
            return;
        }

        DB::table('suppliers')
            ->where(function ($q) {
                $q->whereNull('alias')->orWhereRaw("TRIM(alias) = ''");
            })
            ->orderBy('id')
            ->get(['id', 'name'])
            ->each(function ($s) {
                $english = EnglishName::from($s->name);
                if ($english) {
                    DB::table('suppliers')->where('id', $s->id)->update(['alias' => $english]);
                }
            });
    }

    public function down(): void
    {
        // data fill only; nothing to undo
    }
};
