<?php

use App\Support\AteTaskLinks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One ATE fire creates a task per executive (and per title / assignor). The run row
 * only kept the first task id, so the other copies had no pink background. This column
 * stamps every copy. Existing rows are backfilled from that first id and from the
 * same create burst, then split copies of those rows are picked up on a second pass.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tasks')) {
            return;
        }

        if (! Schema::hasColumn('tasks', 'ace_run_id')) {
            Schema::table('tasks', function (Blueprint $table) {
                $table->unsignedBigInteger('ace_run_id')->nullable()->index();
            });
        }

        $this->backfill();
    }

    public function down(): void
    {
        if (Schema::hasTable('tasks') && Schema::hasColumn('tasks', 'ace_run_id')) {
            Schema::table('tasks', function (Blueprint $table) {
                $table->dropColumn('ace_run_id');
            });
        }
    }

    private function backfill(): void
    {
        $columns = ['id', 'title', 'description', 'assignor', 'group', 'created_at', 'parent_task_id', 'is_automate_task', 'automate_task_id', 'schedule_type', 'split_tasks', 'ace_run_id'];

        // Pass 1 stamps the copies created in the same burst as the run's first task.
        // Pass 2 sees those ace_run_id values and stamps later splits of the same task.
        for ($pass = 0; $pass < 2; $pass++) {
            $tasks = DB::table('tasks')
                ->when(Schema::hasColumn('tasks', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
                ->get($columns);
            if ($tasks->isEmpty()) {
                return;
            }

            $flags = AteTaskLinks::forGrid($tasks);
            $wrote = $this->stampRunIds($flags['ate']);
            $wrote += $this->stampAutomated($flags['auto']);
            if ($wrote === 0) {
                break;
            }
        }
    }

    /**
     * @param  array<int, int>  $ate
     */
    private function stampRunIds(array $ate): int
    {
        $byRun = [];
        foreach ($ate as $taskId => $runId) {
            $runId = (int) $runId;
            $taskId = (int) $taskId;
            if ($runId > 0 && $taskId > 0) {
                $byRun[$runId][] = $taskId;
            }
        }

        $wrote = 0;
        foreach ($byRun as $runId => $taskIds) {
            foreach (array_chunk($taskIds, 500) as $chunk) {
                $wrote += DB::table('tasks')
                    ->whereIn('id', $chunk)
                    ->where(function ($q) {
                        $q->whereNull('ace_run_id')->orWhere('ace_run_id', 0);
                    })
                    ->update(['ace_run_id' => $runId]);
            }
        }

        return $wrote;
    }

    /**
     * @param  array<int, string>  $auto
     */
    private function stampAutomated(array $auto): int
    {
        if ($auto === []) {
            return 0;
        }

        $wrote = 0;
        foreach (array_chunk(array_map('intval', array_keys($auto)), 500) as $chunk) {
            $wrote += DB::table('tasks')
                ->whereIn('id', $chunk)
                ->where(function ($q) {
                    $q->whereNull('is_automate_task')->orWhere('is_automate_task', 0);
                })
                ->update(['is_automate_task' => 1]);
        }

        $bySchedule = [];
        foreach ($auto as $taskId => $schedule) {
            $schedule = trim((string) $schedule);
            if ($schedule !== '') {
                $bySchedule[$schedule][] = (int) $taskId;
            }
        }
        foreach ($bySchedule as $schedule => $taskIds) {
            foreach (array_chunk($taskIds, 500) as $chunk) {
                DB::table('tasks')
                    ->whereIn('id', $chunk)
                    ->where(function ($q) {
                        $q->whereNull('schedule_type')->orWhere('schedule_type', '');
                    })
                    ->update(['schedule_type' => $schedule]);
            }
        }

        return $wrote;
    }
};
