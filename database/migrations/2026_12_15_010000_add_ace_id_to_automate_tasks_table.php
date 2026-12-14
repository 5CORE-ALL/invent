<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Daily / weekly / monthly ATE rules write automate_tasks templates. `ace_id` marks those rows
 * so the Automated Tasks page can hide auto-generated templates (they are managed from the ATE tab).
 */
return new class extends Migration
{
    private const TABLES = ['automate_tasks', 'archived_automate_tasks'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            if (Schema::hasTable($name) && ! Schema::hasColumn($name, 'ace_id')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->unsignedBigInteger('ace_id')->nullable()->index();
                });
            }
        }

        $this->backfill();
    }

    /**
     * Best effort for templates that already exist: same group and a title that matches the rule's
     * title template (every {placeholder} matches anything).
     */
    private function backfill(): void
    {
        if (! Schema::hasTable('auto_chat_events') || ! Schema::hasTable('automate_tasks')) {
            return;
        }

        foreach (DB::table('auto_chat_events')->get() as $ace) {
            $opt = $ace->task_options ?? null;
            $opt = is_string($opt) ? (json_decode($opt, true) ?: []) : (array) $opt;

            $freqs = array_map('strval', (array) ($opt['task_frequency'] ?? []));
            if (array_intersect(['daily', 'weekly', 'monthly'], $freqs) === []) {
                continue;
            }

            $patterns = [];
            $titles = array_filter(array_map('strval', (array) ($opt['titles'] ?? [])));
            if ($titles === []) {
                $titles = [(string) $ace->task_title];
            }
            foreach ($titles as $title) {
                $parts = preg_split('/\{[a-z0-9_]+\}/i', $title) ?: [];
                $parts = array_map(fn ($p) => preg_quote($p, '/'), $parts);
                $patterns[] = '/^'.implode('.*', $parts).'$/su';
            }

            $group = $ace->task_group ?: null;
            foreach (self::TABLES as $name) {
                if (! Schema::hasTable($name) || ! Schema::hasColumn($name, 'ace_id')) {
                    continue;
                }
                $rows = DB::table($name)
                    ->whereNull('ace_id')
                    ->whereIn('schedule_type', ['daily', 'weekly', 'monthly'])
                    ->when($group, fn ($q) => $q->where('group', $group), fn ($q) => $q->whereNull('group'))
                    ->get(['id', 'title']);

                foreach ($rows as $row) {
                    foreach ($patterns as $pattern) {
                        if (preg_match($pattern, trim((string) $row->title))) {
                            DB::table($name)->where('id', $row->id)->update(['ace_id' => $ace->id]);
                            break;
                        }
                    }
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            if (Schema::hasTable($name) && Schema::hasColumn($name, 'ace_id')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->dropColumn('ace_id');
                });
            }
        }
    }
};
