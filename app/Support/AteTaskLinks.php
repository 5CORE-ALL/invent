<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which task rows should render as ATE (light pink) or automated (yellow) on /tasks.
 *
 * An ATE rule can create one task per executive (split assignees, extra titles, extra
 * assignors). The run row only stores the first task id, so the other executives'
 * copies were left unmarked and drew as plain white rows. Split copies of an
 * automated task were saved with the automated flag cleared, so those went white too.
 */
class AteTaskLinks
{
    /** @var int Seconds that still count as the same create burst. */
    private const BURST_SECONDS = 5;

    /**
     * @param  iterable<int, object>  $tasks  rows already on the grid (models or stdClass)
     * @return array{ate: array<int, int>, auto: array<int, string>}
     *         ate: task id => auto_chat_event_runs.id (0 when only inferred)
     *         auto: task id => schedule_type for rows that should be yellow (ATE excluded)
     */
    public static function forGrid(iterable $tasks): array
    {
        $list = self::withAncestors(self::asList($tasks));
        $ate = self::ateRunIds($list);
        $auto = self::automatedSchedules($list, $ate);

        return ['ate' => $ate, 'auto' => $auto];
    }

    /** Run id for a task we are about to copy, or null when it is not an ATE task. */
    public static function runIdFor(object $task): ?int
    {
        $own = self::storedRunId($task);
        if ($own) {
            return $own;
        }
        $id = (int) ($task->id ?? 0);
        if ($id < 1 || ! self::tableExists('auto_chat_event_runs')) {
            return null;
        }
        $fromRun = (int) (DB::table('auto_chat_event_runs')->where('task_id', $id)->value('id') ?? 0);
        if ($fromRun > 0) {
            return $fromRun;
        }

        // A later split of a sibling that was not the run's first task id.
        if (! self::tasksColumn('ace_run_id')) {
            return null;
        }
        $title = trim((string) ($task->title ?? ''));
        $assignor = strtolower(trim((string) ($task->assignor ?? '')));
        if ($title === '' || $assignor === '') {
            return null;
        }
        $match = DB::table('tasks')
            ->where('title', $title)
            ->whereRaw('LOWER(assignor) = ?', [$assignor])
            ->where('id', '!=', $id)
            ->whereNotNull('ace_run_id')
            ->where('ace_run_id', '>', 0)
            ->when(self::hasDeletedAt(), fn ($q) => $q->whereNull('deleted_at'))
            ->value('ace_run_id');

        return $match ? (int) $match : null;
    }

    public static function titleLooksAutomated(string $title): bool
    {
        return (bool) preg_match('/\[Auto:\s*\d{1,2}-[A-Za-z]{3}-\d{2}\]/', $title);
    }

    /**
     * @param  object|array<string, mixed>  $task
     * @param  object|array<string, mixed>  $seed
     */
    public static function sameBurst(object|array $task, object|array $seed): bool
    {
        $a = self::unix(self::raw($task, 'created_at'));
        $b = self::unix(self::raw($seed, 'created_at'));
        if ($a === 0 || $b === 0 || abs($a - $b) > self::BURST_SECONDS) {
            return false;
        }
        $groupA = strtolower(trim((string) self::raw($task, 'group')));
        $groupB = strtolower(trim((string) self::raw($seed, 'group')));
        if ($groupA !== '' && $groupB !== '' && $groupA !== $groupB) {
            return false;
        }
        $descA = trim((string) self::raw($task, 'description'));
        $descB = trim((string) self::raw($seed, 'description'));
        if ($descA !== '' && $descA === $descB) {
            return true;
        }
        $assignorA = strtolower(trim((string) self::raw($task, 'assignor')));
        $assignorB = strtolower(trim((string) self::raw($seed, 'assignor')));
        if ($assignorA === '' || $assignorA !== $assignorB) {
            return false;
        }
        $titleA = trim((string) self::raw($task, 'title'));
        $titleB = trim((string) self::raw($seed, 'title'));
        if ($titleA !== '' && $titleA === $titleB) {
            return true;
        }

        // One rule, several titles, and no description on either row.
        return $descA === '' && $descB === '';
    }

    /**
     * @param  list<object>  $tasks
     * @return array<int, int>
     */
    private static function ateRunIds(array $tasks): array
    {
        $ids = [];
        if (self::tableExists('auto_chat_event_runs')) {
            $runs = DB::table('auto_chat_event_runs')->whereNotNull('task_id')->get(['id', 'task_id']);
            foreach ($runs as $run) {
                $taskId = (int) $run->task_id;
                if ($taskId > 0) {
                    $ids[$taskId] = (int) $run->id;
                }
            }
        }
        foreach ($tasks as $task) {
            $taskId = (int) ($task->id ?? 0);
            $runId = self::storedRunId($task);
            if ($taskId > 0 && $runId) {
                $ids[$taskId] = $runId;
            }
        }

        $seedIds = array_keys($ids);
        $seeds = $seedIds === []
            ? collect()
            : DB::table('tasks')->whereIn('id', $seedIds)->get(['id', 'title', 'description', 'assignor', 'group', 'created_at']);

        if ($seeds->isNotEmpty()) {
            $byDesc = [];
            $byTitle = [];
            foreach ($seeds as $seed) {
                $entry = [
                    'task' => $seed,
                    'run' => $ids[(int) $seed->id] ?? 0,
                ];
                $desc = trim((string) ($seed->description ?? ''));
                if ($desc !== '') {
                    $byDesc[$desc][] = $entry;
                }
                $titleKey = strtolower(trim((string) ($seed->title ?? '')))."\n".strtolower(trim((string) ($seed->assignor ?? '')));
                if (trim((string) ($seed->title ?? '')) !== '') {
                    $byTitle[$titleKey][] = $entry;
                }
            }
            foreach ($tasks as $task) {
                $taskId = (int) ($task->id ?? 0);
                if ($taskId < 1 || isset($ids[$taskId]) || self::rowIsAutomated($task)) {
                    continue;
                }
                $hit = self::burstHit($task, $byDesc, $byTitle);
                if ($hit) {
                    $ids[$taskId] = $hit;
                }
            }
        }

        self::spreadToChildren($tasks, $ids, false);

        // A split done later keeps the title and assignor but gets a new created_at,
        // so the burst window no longer sees it. Those copies are stamped split_tasks=1.
        $linkedTitles = [];
        if (self::tasksColumn('ace_run_id')) {
            $linked = DB::table('tasks')
                ->whereNotNull('ace_run_id')
                ->where('ace_run_id', '>', 0)
                ->when(self::hasDeletedAt(), fn ($q) => $q->whereNull('deleted_at'))
                ->get(['title', 'assignor', 'description', 'ace_run_id']);
            foreach ($linked as $row) {
                $key = strtolower(trim((string) $row->title))."\n".strtolower(trim((string) $row->assignor));
                $linkedTitles[$key][] = $row;
            }
        }
        foreach ($tasks as $task) {
            $taskId = (int) ($task->id ?? 0);
            if ($taskId < 1 || isset($ids[$taskId]) || self::rowIsAutomated($task)) {
                continue;
            }
            if ((int) (self::raw($task, 'split_tasks') ?? 0) !== 1 && (string) self::raw($task, 'split_tasks') !== '1') {
                continue;
            }
            $key = strtolower(trim((string) self::raw($task, 'title')))."\n".strtolower(trim((string) self::raw($task, 'assignor')));
            foreach ($linkedTitles[$key] ?? [] as $row) {
                $descA = trim((string) self::raw($task, 'description'));
                $descB = trim((string) ($row->description ?? ''));
                if ($descA !== '' && $descB !== '' && $descA !== $descB) {
                    continue;
                }
                $ids[$taskId] = (int) $row->ace_run_id;
                break;
            }
        }

        self::spreadToChildren($tasks, $ids, false);

        return $ids;
    }

    /**
     * @param  list<object>  $tasks
     * @param  array<int, int>  $ate
     * @return array<int, string>
     */
    private static function automatedSchedules(array $tasks, array $ate): array
    {
        $auto = [];
        foreach ($tasks as $task) {
            $taskId = (int) ($task->id ?? 0);
            if ($taskId < 1 || isset($ate[$taskId]) || ! self::rowIsAutomated($task)) {
                continue;
            }
            $auto[$taskId] = trim((string) self::raw($task, 'schedule_type'));
        }

        $needTitles = [];
        foreach ($tasks as $task) {
            $taskId = (int) ($task->id ?? 0);
            if ($taskId < 1 || isset($ate[$taskId]) || isset($auto[$taskId])) {
                continue;
            }
            $title = trim((string) self::raw($task, 'title'));
            if (self::titleLooksAutomated($title)) {
                $needTitles[$taskId] = $title;
            }
        }
        if ($needTitles !== []) {
            $found = DB::table('tasks')
                ->where('is_automate_task', 1)
                ->whereIn('title', array_values(array_unique($needTitles)))
                ->when(self::hasDeletedAt(), fn ($q) => $q->whereNull('deleted_at'))
                ->get(['title', 'schedule_type']);
            $byTitle = [];
            foreach ($found as $row) {
                $schedule = trim((string) ($row->schedule_type ?? ''));
                if ($schedule !== '' || ! array_key_exists((string) $row->title, $byTitle)) {
                    $byTitle[(string) $row->title] = $schedule;
                }
            }
            foreach ($needTitles as $taskId => $title) {
                $auto[$taskId] = $byTitle[$title] ?? ($auto[$taskId] ?? '');
                if (! array_key_exists($title, $byTitle)) {
                    $auto[$taskId] = '';
                }
            }
        }

        // Edit-time split used to clear the automated flag on every copy except the
        // assignee who stayed on the original row. Those copies are split_tasks=1 and
        // share the title and assignor with a row that still has the flag.
        $pendingSplits = [];
        foreach ($tasks as $task) {
            $taskId = (int) ($task->id ?? 0);
            if ($taskId < 1 || isset($ate[$taskId]) || isset($auto[$taskId])) {
                continue;
            }
            $split = self::raw($task, 'split_tasks');
            if ($split !== true && $split !== 1 && (string) $split !== '1') {
                continue;
            }
            $title = trim((string) self::raw($task, 'title'));
            $assignor = strtolower(trim((string) self::raw($task, 'assignor')));
            if ($title === '' || $assignor === '') {
                continue;
            }
            $pendingSplits[$taskId] = [$title, $assignor];
        }
        if ($pendingSplits !== []) {
            $found = DB::table('tasks')
                ->where('is_automate_task', 1)
                ->whereIn('title', array_values(array_unique(array_map(fn ($pair) => $pair[0], $pendingSplits))))
                ->when(self::hasDeletedAt(), fn ($q) => $q->whereNull('deleted_at'))
                ->get(['title', 'assignor', 'schedule_type']);
            $byKey = [];
            foreach ($found as $row) {
                $key = strtolower(trim((string) $row->title))."\n".strtolower(trim((string) $row->assignor));
                $schedule = trim((string) ($row->schedule_type ?? ''));
                if ($schedule !== '' || ! array_key_exists($key, $byKey)) {
                    $byKey[$key] = $schedule;
                }
            }
            foreach ($pendingSplits as $taskId => [$title, $assignor]) {
                $key = strtolower($title)."\n".$assignor;
                if (array_key_exists($key, $byKey)) {
                    $auto[$taskId] = $byKey[$key];
                }
            }
        }

        self::spreadToChildren($tasks, $auto, true);

        // Children of an ATE task stay pink, not yellow.
        foreach (array_keys($ate) as $taskId) {
            unset($auto[$taskId]);
        }

        return $auto;
    }

    /**
     * @param  list<object>  $tasks
     * @param  array<int, mixed>  $flags
     */
    private static function spreadToChildren(array $tasks, array &$flags, bool $copySchedule): void
    {
        $parentOf = [];
        $scheduleOf = [];
        foreach ($tasks as $task) {
            $taskId = (int) ($task->id ?? 0);
            if ($taskId < 1) {
                continue;
            }
            $parentOf[$taskId] = (int) (self::raw($task, 'parent_task_id') ?? 0);
            $scheduleOf[$taskId] = trim((string) self::raw($task, 'schedule_type'));
        }
        $guard = 0;
        do {
            $added = false;
            foreach ($parentOf as $taskId => $parentId) {
                if ($parentId < 1 || isset($flags[$taskId]) || ! isset($flags[$parentId])) {
                    continue;
                }
                if ($copySchedule) {
                    $own = $scheduleOf[$taskId] ?? '';
                    $flags[$taskId] = $own !== '' ? $own : (string) $flags[$parentId];
                } else {
                    $flags[$taskId] = $flags[$parentId];
                }
                $added = true;
            }
        } while ($added && ++$guard < 8);
    }

    /**
     * @param  list<object>  $tasks
     * @return list<object>
     */
    private static function withAncestors(array $tasks): array
    {
        $byId = [];
        foreach ($tasks as $task) {
            $id = (int) ($task->id ?? 0);
            if ($id > 0) {
                $byId[$id] = $task;
            }
        }
        for ($depth = 0; $depth < 6; $depth++) {
            $missing = [];
            foreach ($byId as $task) {
                $parentId = (int) (self::raw($task, 'parent_task_id') ?? 0);
                if ($parentId > 0 && ! isset($byId[$parentId])) {
                    $missing[$parentId] = true;
                }
            }
            if ($missing === []) {
                break;
            }
            $parentColumns = ['id', 'title', 'description', 'assignor', 'group', 'created_at', 'parent_task_id', 'is_automate_task', 'automate_task_id', 'schedule_type', 'split_tasks'];
            if (self::tasksColumn('ace_run_id')) {
                $parentColumns[] = 'ace_run_id';
            }
            $parents = DB::table('tasks')->whereIn('id', array_keys($missing))->get($parentColumns);
            if ($parents->isEmpty()) {
                break;
            }
            foreach ($parents as $parent) {
                $byId[(int) $parent->id] = $parent;
            }
        }

        return array_values($byId);
    }

    /**
     * @param  array<string, list<array{task: object, run: int}>>  $byDesc
     * @param  array<string, list<array{task: object, run: int}>>  $byTitle
     */
    private static function burstHit(object $task, array $byDesc, array $byTitle): int
    {
        $desc = trim((string) self::raw($task, 'description'));
        if ($desc !== '') {
            foreach ($byDesc[$desc] ?? [] as $entry) {
                if (self::sameBurst($task, $entry['task'])) {
                    return (int) $entry['run'];
                }
            }
        }
        $key = strtolower(trim((string) self::raw($task, 'title')))."\n".strtolower(trim((string) self::raw($task, 'assignor')));
        foreach ($byTitle[$key] ?? [] as $entry) {
            if (self::sameBurst($task, $entry['task'])) {
                return (int) $entry['run'];
            }
        }

        return 0;
    }

    private static function rowIsAutomated(object $task): bool
    {
        $flag = self::raw($task, 'is_automate_task');
        if ($flag === true || $flag === 1 || $flag === '1') {
            return true;
        }

        return (int) (self::raw($task, 'automate_task_id') ?? 0) > 0;
    }

    private static function storedRunId(object $task): int
    {
        if (! self::tasksColumn('ace_run_id')) {
            return 0;
        }

        return (int) (self::raw($task, 'ace_run_id') ?? 0);
    }

    /**
     * @param  iterable<int, object>  $tasks
     * @return list<object>
     */
    private static function asList(iterable $tasks): array
    {
        $list = [];
        foreach ($tasks as $task) {
            if (is_object($task)) {
                $list[] = $task;
            }
        }

        return $list;
    }

    private static function raw(object|array $row, string $key): mixed
    {
        if (is_array($row)) {
            return $row[$key] ?? null;
        }
        if (method_exists($row, 'getRawOriginal')) {
            $raw = $row->getRawOriginal($key);
            if ($raw !== null) {
                return $raw;
            }
        }
        if (method_exists($row, 'getAttributes')) {
            $attrs = $row->getAttributes();
            if (array_key_exists($key, $attrs)) {
                return $attrs[$key];
            }
        }

        return $row->{$key} ?? null;
    }

    private static function unix(mixed $value): int
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->getTimestamp();
        }
        $text = trim((string) $value);
        if ($text === '') {
            return 0;
        }
        $ts = strtotime($text);

        return $ts === false ? 0 : $ts;
    }

    private static function hasDeletedAt(): bool
    {
        return self::tasksColumn('deleted_at');
    }

    /** Schema lookups are cached. Calling them once per task row exhausts memory on a full grid. */
    private static function tasksColumn(string $column): bool
    {
        static $cache = [];
        if (! array_key_exists($column, $cache)) {
            $cache[$column] = Schema::hasColumn('tasks', $column);
        }

        return $cache[$column];
    }

    private static function tableExists(string $table): bool
    {
        static $cache = [];
        if (! array_key_exists($table, $cache)) {
            $cache[$table] = Schema::hasTable($table);
        }

        return $cache[$table];
    }
}
