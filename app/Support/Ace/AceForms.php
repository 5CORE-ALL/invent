<?php

namespace App\Support\Ace;

use App\Http\Controllers\AutomatedTaskChecklistController;
use App\Models\AutoChatEvent;
use App\Models\AutomateTaskChecklistForm;
use App\Models\AutomateTaskUpdateForm;
use App\Models\AutomateTaskUpdateSubmission;
use App\Models\User;
use App\Support\AutomatedTaskChecklistIds;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * CL (checklist) and Update forms of an ATE rule.
 *
 * Both live in the automated-task form tables, keyed by one hidden automate_tasks row per rule.
 * That row never fires and is not listed on the Automated Tasks page.
 */
class AceForms
{
    public const HOLDER_SCHEDULE = 'ate_forms';

    private static ?bool $ready = null;

    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('automate_tasks')
            && Schema::hasColumn('automate_tasks', 'ace_id')
            && Schema::hasTable('automate_task_checklist_forms')
            && Schema::hasTable('automate_task_update_forms');
    }

    public static function canManage(?User $user): bool
    {
        return AutomatedTaskChecklistController::canManageChecklist($user);
    }

    public static function isHolder(object $autoTask): bool
    {
        return (string) ($autoTask->schedule_type ?? '') === self::HOLDER_SCHEDULE;
    }

    public static function holderId(int $aceId): ?int
    {
        if ($aceId < 1 || ! self::ready()) {
            return null;
        }
        $id = DB::table('automate_tasks')
            ->where('ace_id', $aceId)
            ->where('schedule_type', self::HOLDER_SCHEDULE)
            ->orderBy('id')
            ->value('id');

        return $id ? (int) $id : null;
    }

    private static function ensureHolder(AutoChatEvent $ace): int
    {
        $opt = is_array($ace->task_options ?? null) ? $ace->task_options : [];
        $assignorId = (int) (($opt['assignor_ids'][0] ?? null) ?: ($opt['assignor_id'] ?? 0) ?: $ace->created_by);
        $assigneeIds = array_map('intval', (array) ($opt['assignee_ids'] ?? ($ace->assignee_id ? [$ace->assignee_id] : [])));
        $emails = User::query()->whereIn('id', array_merge([$assignorId], $assigneeIds))->pluck('email', 'id');

        $attrs = [
            'title' => (string) ($ace->task_title ?: $ace->name),
            'group' => $ace->task_group ?: null,
            'priority' => ucfirst((string) ($ace->priority ?: 'normal')),
            'assignor' => (string) ($emails[$assignorId] ?? ''),
            'assign_to' => implode(', ', array_filter(array_map(fn ($id) => (string) ($emails[$id] ?? ''), $assigneeIds))),
            'link3' => (string) ($opt['training_link'] ?? ''),
            'updated_at' => now(),
        ];

        $id = self::holderId((int) $ace->id);
        if ($id) {
            DB::table('automate_tasks')->where('id', $id)->update($attrs);

            return $id;
        }

        return (int) DB::table('automate_tasks')->insertGetId($attrs + [
            'ace_id' => (int) $ace->id,
            'description' => '',
            'eta_time' => 0,
            'schedule_type' => self::HOLDER_SCHEDULE,
            'schedule_days' => '',
            'status' => 'Archived',
            'order' => 0,
            'workspace' => 0,
            'split_tasks' => 0,
            'created_at' => now(),
        ]);
    }

    /**
     * @param  mixed  $raw
     * @return array{title: string, questions: list<array{id: string, type: string, label: string, required: bool}>}|null
     */
    public static function clean($raw): ?array
    {
        if (! is_array($raw)) {
            return null;
        }
        $questions = [];
        foreach ((array) ($raw['questions'] ?? []) as $q) {
            if (! is_array($q)) {
                continue;
            }
            $label = mb_substr(trim((string) ($q['label'] ?? '')), 0, 1000);
            if ($label === '') {
                continue;
            }
            $id = mb_substr(trim((string) ($q['id'] ?? '')), 0, 64);
            $questions[] = [
                'id' => $id !== '' ? $id : 'q_'.Str::lower(Str::random(10)),
                'type' => ($q['type'] ?? '') === 'checkbox' ? 'checkbox' : 'text',
                'label' => $label,
                'required' => filter_var($q['required'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];
        }
        if ($questions === []) {
            return null;
        }

        return ['title' => mb_substr(trim((string) ($raw['title'] ?? '')), 0, 255), 'questions' => $questions];
    }

    /**
     * Save the forms sent with an ATE rule. Forms that were not sent stay as they are.
     *
     * @param  array<string, mixed>  $forms
     */
    public static function save(AutoChatEvent $ace, array $forms, User $user): void
    {
        if (! self::ready() || ! self::canManage($user)) {
            return;
        }
        $checklist = self::clean($forms['checklist'] ?? null);
        $update = self::clean($forms['update'] ?? null);
        if (! $checklist && ! $update) {
            return;
        }

        $holder = self::ensureHolder($ace);
        $base = (string) ($ace->task_title ?: $ace->name);

        if ($checklist) {
            $form = AutomateTaskChecklistForm::query()->firstOrNew(['automate_task_id' => $holder]);
            if (! $form->exists) {
                $form->created_by = $user->id;
            }
            $form->title = $checklist['title'] ?: mb_substr($base.' Checklist', 0, 255);
            $form->questions = $checklist['questions'];
            $form->updated_by = $user->id;
            $form->save();
            self::stampRuleTasks((int) $ace->id, AutomatedTaskChecklistIds::ensureOnForm($form));
        }

        if ($update) {
            $form = AutomateTaskUpdateForm::query()->firstOrNew(['automate_task_id' => $holder]);
            if (! $form->exists) {
                $form->created_by = $user->id;
            }
            $form->title = $update['title'] ?: mb_substr($base.' Update', 0, 255);
            $form->questions = $update['questions'];
            $form->updated_by = $user->id;
            $form->save();
        }
    }

    /** @return array<string, mixed> */
    public static function payload(int $aceId): array
    {
        $holder = self::holderId($aceId);
        $checklist = $holder ? AutomateTaskChecklistForm::query()->where('automate_task_id', $holder)->first() : null;
        $update = $holder ? AutomateTaskUpdateForm::query()->where('automate_task_id', $holder)->first() : null;

        return [
            'checklist' => $checklist ? [
                'cl_id' => AutomatedTaskChecklistIds::ensureOnForm($checklist),
                'title' => (string) $checklist->title,
                'questions' => $checklist->questions ?? [],
            ] : null,
            'update' => $update ? [
                'title' => (string) $update->title,
                'questions' => $update->questions ?? [],
            ] : null,
            'update_reports' => $update ? AutomateTaskUpdateSubmission::query()->where('form_id', $update->id)->count() : 0,
        ];
    }

    /**
     * Form flags of many rules for the Automated Tasks table.
     *
     * @return array<int, array{holder_id: int, cl_id: ?string, has_checklist_form: bool, checklist_submission_count: int, has_update_form: bool, update_submission_count: int}>
     */
    public static function gridMeta(array $aceIds): array
    {
        if ($aceIds === [] || ! self::ready()) {
            return [];
        }
        $holders = DB::table('automate_tasks')
            ->whereIn('ace_id', $aceIds)
            ->where('schedule_type', self::HOLDER_SCHEDULE)
            ->orderBy('id')
            ->get(['id', 'ace_id'])
            ->unique('ace_id')
            ->pluck('id', 'ace_id');
        if ($holders->isEmpty()) {
            return [];
        }
        $ids = $holders->values()->all();
        $clCols = Schema::hasColumn('automate_task_checklist_forms', 'cl_id') ? ['id', 'automate_task_id', 'cl_id'] : ['id', 'automate_task_id'];
        $checklists = DB::table('automate_task_checklist_forms')->whereIn('automate_task_id', $ids)->get($clCols)->keyBy('automate_task_id');
        $updates = DB::table('automate_task_update_forms')->whereIn('automate_task_id', $ids)->pluck('id', 'automate_task_id');
        $count = fn (string $table) => Schema::hasTable($table)
            ? DB::table($table)->whereIn('automate_task_id', $ids)->selectRaw('automate_task_id, COUNT(*) as cnt')->groupBy('automate_task_id')->pluck('cnt', 'automate_task_id')
            : collect();
        $clCounts = $count('automate_task_checklist_submissions');
        $upCounts = $count('automate_task_update_submissions');

        $out = [];
        foreach ($holders as $aceId => $holder) {
            $cl = $checklists->get($holder);
            $out[(int) $aceId] = [
                'holder_id' => (int) $holder,
                'cl_id' => $cl ? ((trim((string) ($cl->cl_id ?? '')) ?: AutomatedTaskChecklistIds::format((int) $cl->id))) : null,
                'has_checklist_form' => (bool) $cl,
                'checklist_submission_count' => (int) ($clCounts[$holder] ?? 0),
                'has_update_form' => $updates->has($holder),
                'update_submission_count' => (int) ($upCounts[$holder] ?? 0),
            ];
        }

        return $out;
    }

    /** CL id of a rule's checklist, or null when the rule has none. */
    public static function clIdFor(int $aceId): ?string
    {
        $holder = self::holderId($aceId);
        $meta = $holder ? AutomatedTaskChecklistIds::metaForAutomateTask($holder) : null;

        return $meta['cl_id'] ?? null;
    }

    /** Keep the CL id on the rule's tasks so they stay linked even after the rule is deleted. */
    public static function stampTasks(array $taskIds, ?string $clId): void
    {
        if (! $clId || $taskIds === [] || ! Schema::hasColumn('tasks', 'cl_id')) {
            return;
        }
        foreach (array_chunk(array_values(array_unique(array_map('intval', $taskIds))), 500) as $chunk) {
            DB::table('tasks')->whereIn('id', $chunk)
                ->where(fn ($q) => $q->whereNull('cl_id')->orWhere('cl_id', ''))
                ->update(['cl_id' => $clId]);
        }
    }

    private static function stampRuleTasks(int $aceId, string $clId): void
    {
        $runs = DB::table('auto_chat_event_runs')->where('ace_id', $aceId)->get(['id', 'task_id']);
        $ids = $runs->pluck('task_id')->filter()->map(fn ($id) => (int) $id)->all();
        if ($runs->isNotEmpty() && Schema::hasColumn('tasks', 'ace_run_id')) {
            foreach ($runs->pluck('id')->chunk(500) as $chunk) {
                $ids = array_merge($ids, DB::table('tasks')->whereIn('ace_run_id', $chunk->all())->pluck('id')->map(fn ($id) => (int) $id)->all());
            }
        }
        $templates = DB::table('automate_tasks')->where('ace_id', $aceId)->where('schedule_type', '!=', self::HOLDER_SCHEDULE)->pluck('id');
        if ($templates->isNotEmpty()) {
            $ids = array_merge($ids, DB::table('tasks')->whereIn('automate_task_id', $templates->all())->pluck('id')->map(fn ($id) => (int) $id)->all());
        }
        self::stampTasks($ids, $clId);
    }

    /**
     * Holder id of the ATE checklist each task should use.
     *
     * @param  iterable<int, object>  $tasks
     * @return array<int, int> task id => holder id
     */
    public static function checklistHoldersFor(iterable $tasks): array
    {
        if (! self::ready()) {
            return [];
        }
        $holders = DB::table('automate_tasks as h')
            ->join('automate_task_checklist_forms as f', 'f.automate_task_id', '=', 'h.id')
            ->where('h.schedule_type', self::HOLDER_SCHEDULE)
            ->get(['h.id', 'h.ace_id', 'f.id as form_id']);
        if ($holders->isEmpty()) {
            return [];
        }

        $byAce = [];
        $byCl = [];
        foreach ($holders as $h) {
            $byAce[(int) $h->ace_id] = (int) $h->id;
            $byCl[AutomatedTaskChecklistIds::format((int) $h->form_id)] = (int) $h->id;
        }

        $list = [];
        $runIds = [];
        $autoIds = [];
        foreach ($tasks as $task) {
            $list[] = $task;
            if ((int) ($task->ace_run_id ?? 0) > 0) {
                $runIds[(int) $task->ace_run_id] = true;
            }
            if ((int) ($task->automate_task_id ?? 0) > 0) {
                $autoIds[(int) $task->automate_task_id] = true;
            }
        }

        $aceByRun = [];
        foreach (array_chunk(array_keys($runIds), 1000) as $chunk) {
            $aceByRun += DB::table('auto_chat_event_runs')->whereIn('id', $chunk)->whereIn('ace_id', array_keys($byAce))->pluck('ace_id', 'id')->all();
        }
        $aceByAuto = $autoIds === [] ? [] : DB::table('automate_tasks')
            ->whereIn('ace_id', array_keys($byAce))
            ->pluck('ace_id', 'id')->all();

        $out = [];
        foreach ($list as $task) {
            $ace = $aceByRun[(int) ($task->ace_run_id ?? 0)] ?? $aceByAuto[(int) ($task->automate_task_id ?? 0)] ?? 0;
            $holder = $byAce[(int) $ace] ?? $byCl[strtoupper(trim((string) ($task->cl_id ?? '')))] ?? null;
            if ($holder) {
                $out[(int) $task->id] = $holder;
            }
        }

        return $out;
    }

    public static function checklistFor(object $task): ?AutomateTaskChecklistForm
    {
        $holder = self::checklistHoldersFor([$task])[(int) $task->id] ?? null;

        return $holder ? AutomateTaskChecklistForm::query()->where('automate_task_id', $holder)->first() : null;
    }
}
