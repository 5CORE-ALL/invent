<?php

namespace App\Http\Controllers;

use App\Models\AutoChatEvent;
use App\Models\AutoChatEventRun;
use App\Models\ChatChannel;
use App\Models\User;
use App\Support\Ace\AceEngine;
use App\Support\Ace\AceForms;
use App\Support\Ace\AcePages;
use App\Support\SuperAdminAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/**
 * ATE (Auto Task Event) rules: create / list / edit / pause / run / delete.
 *
 * Everyone logged in can create rules and view ALL rules of a page; editing, pausing, running
 * and deleting is limited to the rule's owner (the user who created it).
 */
class AceController extends Controller
{
    /** Operators that make sense for a badge's number. */
    private const BADGE_OPERATORS = ['equals', 'not_equals', 'gt', 'lt', 'gte', 'lte'];

    private function isAdmin(): bool
    {
        return SuperAdminAccess::isTaskAdmin(auth()->user());
    }

    private function notReady(): ?JsonResponse
    {
        if (! AceEngine::ready()) {
            return response()->json(['ok' => false, 'message' => 'Auto Task Event tables are missing. Run php artisan migrate.'], 503);
        }

        return null;
    }

    /** People who may see, edit, pause, run and delete every rule on every page, not just their own. */
    private const MANAGE_ALL_EMAILS = ['tech-support@5core.com'];

    private function canManageAll(): bool
    {
        $email = strtolower(trim((string) (auth()->user()->email ?? '')));

        return $email !== '' && in_array($email, self::MANAGE_ALL_EMAILS, true);
    }

    /** People who may edit every rule, without pausing, running or deleting other people's rules. */
    private const EDIT_ALL_EMAILS = ['software5@5core.com'];

    private function canEditAll(): bool
    {
        $email = strtolower(trim((string) (auth()->user()->email ?? '')));

        return $this->canManageAll() || ($email !== '' && in_array($email, self::EDIT_ALL_EMAILS, true));
    }

    private function ownRule(int $id, bool $forEdit = false): AutoChatEvent
    {
        $ace = AutoChatEvent::query()->findOrFail($id);
        abort_unless(
            (int) $ace->created_by === (int) auth()->id() || ($forEdit ? $this->canEditAll() : $this->canManageAll()),
            403,
            'You can only change your own Auto Task Events.'
        );

        return $ace;
    }

    /**
     * Resolve + validate the page a request is about.
     *
     * @return array{0: string, 1: ?string}  [page key, data source path (dynamic pages only)]
     */
    private function resolvePage(Request $request, bool $needSource): array
    {
        $page = (string) ($request->input('page') ?? $request->query('page', ''));
        if (AcePages::isStatic($page)) {
            return [$page, null];
        }
        abort_unless(AcePages::isDynamicKey($page), 422, 'Unknown page.');

        $source = null;
        if ($needSource) {
            $source = (string) ($request->input('source') ?? $request->query('source', ''));
            abort_unless(AcePages::validSource($source), 422, 'This page\'s data table could not be found, so Auto Task Events cannot read it.');
        }

        return [$page, $source];
    }

    /**
     * Form options: columns for the page, operators, users, who the current user is.
     */
    public function meta(Request $request): JsonResponse
    {
        // lite=1 (dynamic pages): only users / operators - the page's data is not read, so badge
        // rules open instantly. The columns are fetched separately when a Column rule needs them.
        $lite = $request->boolean('lite') && AcePages::isDynamicKey((string) $request->query('page', ''));
        [$page, $source] = $this->resolvePage($request, ! $lite);

        $columns = [];
        if (! $lite) {
            try {
                $columns = AcePages::columns($page, $source, (int) auth()->id());
            } catch (\RuntimeException $e) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
            } catch (\Throwable $e) {
                report($e);

                return response()->json(['ok' => false, 'message' => 'Could not read this page\'s data.'], 422);
            }
        }

        $placeholders = array_map(fn ($c) => $c['key'], $columns);
        $placeholders = array_merge($placeholders, ['row', 'message', 'channel', 'sender', 'date']);

        return response()->json([
            'ok' => true,
            'is_admin' => $this->isAdmin(),
            'can_manage_forms' => AceForms::ready() && AceForms::canManage(auth()->user()),
            'page_label' => AcePages::PAGES[$page] ?? null,
            'columns' => $columns,
            'operators' => collect(AceEngine::OPERATORS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values()->all(),
            'users' => User::query()->active()->orderBy('name')->get(['id', 'name'])
                ->map(fn ($u) => ['id' => (int) $u->id, 'name' => (string) $u->name])->all(),
            'placeholders' => $placeholders,
            'me' => (int) auth()->id(),
        ]);
    }

    /**
     * Auto Task Event details for a page: ALL rules (everyone can view), their status and what
     * they have created. `mine` marks the ones the current user may edit / pause / run / delete.
     */
    public function index(Request $request): JsonResponse
    {
        if ($resp = $this->notReady()) {
            return $resp;
        }
        [$page] = $this->resolvePage($request, false);

        $columns = AcePages::isStatic($page) ? collect(AcePages::columns($page))->keyBy('key') : collect();
        $ops = AceEngine::OPERATORS;
        $users = User::query()->pluck('name', 'id');
        $me = (int) auth()->id();

        $rules = AutoChatEvent::query()->where('page', $page)->orderByDesc('is_active')->orderByDesc('id')->get();
        $runs = AutoChatEventRun::query()->whereIn('ace_id', $rules->pluck('id'))->orderByDesc('id')->get()->groupBy('ace_id');

        $data = $rules->map(fn (AutoChatEvent $r) => $this->ruleToArray($r, $columns, $ops, $users, $runs, $me))->values();

        return response()->json([
            'ok' => true,
            'me' => $me,
            'rules' => $data,
        ]);
    }

    /**
     * Every ATE rule of every page, for the ATE tab on /tasks/automated (read-only list; rules are
     * still created / edited with the + ATE / ATE buttons on their own page).
     */
    public function all(): JsonResponse
    {
        if ($resp = $this->notReady()) {
            return $resp;
        }

        $ops = AceEngine::OPERATORS;
        $users = User::query()->pluck('name', 'id');
        $me = (int) auth()->id();

        $rules = AutoChatEvent::query()->orderByDesc('is_active')->orderByDesc('id')->get();
        $runs = AutoChatEventRun::query()->whereIn('ace_id', $rules->pluck('id'))->orderByDesc('id')->get()->groupBy('ace_id');
        $staticColumns = [];
        $formMeta = AceForms::gridMeta($rules->pluck('id')->map(fn ($id) => (int) $id)->all());
        $avatars = User::query()->whereNotNull('avatar')->where('avatar', '!=', '')->pluck('avatar', 'id');

        $data = $rules->map(function (AutoChatEvent $r) use ($ops, $users, $runs, $me, &$staticColumns, $formMeta, $avatars) {
            if (AcePages::isStatic((string) $r->page) && ! isset($staticColumns[$r->page])) {
                $staticColumns[$r->page] = collect(AcePages::columns((string) $r->page))->keyBy('key');
            }
            $row = $this->ruleToArray($r, $staticColumns[$r->page] ?? collect(), $ops, $users, $runs, $me);
            $row['page'] = (string) $r->page;
            $row['page_label'] = (string) ($r->page_label ?: (AcePages::PAGES[$r->page] ?? $r->page));
            $row['grid'] = $this->gridRow($r, $users, $avatars) + ($formMeta[(int) $r->id] ?? []);

            return $row;
        })->values();

        return response()->json([
            'ok' => true,
            'me' => $me,
            'is_admin' => $this->isAdmin(),
            'can_manage_forms' => AceForms::ready() && AceForms::canManage(auth()->user()),
            'operators' => collect(AceEngine::OPERATORS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values()->all(),
            'users' => User::query()->active()->orderBy('name')->get(['id', 'name'])
                ->map(fn ($u) => ['id' => (int) $u->id, 'name' => (string) $u->name])->all(),
            'rules' => $data,
        ]);
    }

    /** Fields the Automated Tasks table shows for a rule. */
    private function gridRow(AutoChatEvent $r, $users, $avatars): array
    {
        $opt = is_array($r->task_options ?? null) ? $r->task_options : [];
        $assignorIds = ! empty($opt['assignor_ids']) ? (array) $opt['assignor_ids'] : [(int) (($opt['assignor_id'] ?? 0) ?: $r->created_by)];
        $assigneeIds = in_array($r->assignee_mode, ['row_user', 'chat_sender'], true)
            ? []
            : (! empty($opt['assignee_ids']) ? (array) $opt['assignee_ids'] : array_filter([(int) $r->assignee_id]));
        $names = fn (array $ids) => array_values(array_filter(array_map(fn ($id) => (string) ($users[$id] ?? ''), $ids)));
        $avatar = function (array $ids) use ($avatars) {
            $id = (int) (array_values($ids)[0] ?? 0);

            return isset($avatars[$id]) ? asset('storage/'.$avatars[$id]) : null;
        };
        $freqs = array_values(array_intersect(['daily', 'weekly', 'monthly'], array_map('strval', (array) ($opt['task_frequency'] ?? []))));
        $titles = array_values(array_filter(array_map('strval', (array) ($opt['titles'] ?? []))));

        return [
            'titles' => $titles ?: [(string) $r->task_title],
            'assignor_names' => $names($assignorIds),
            'assignee_names' => $names($assigneeIds),
            'assignor_avatar' => $avatar($assignorIds),
            'assignee_avatar' => $avatar($assigneeIds),
            'eta_time' => (int) ($opt['etc_minutes'] ?? 10),
            'frequencies' => $freqs ?: ['one_time'],
            'link1' => (string) ($r->task_link ?? ''),
            'link2' => (string) ($opt['l2'] ?? ''),
            'link3' => (string) ($opt['training_link'] ?? ''),
            'link4' => (string) ($opt['video_link'] ?? ''),
        ];
    }

    /**
     * One rule as the ATE details list shows it.
     *
     * @param  \Illuminate\Support\Collection  $columns  column definitions keyed by column key (static pages only)
     * @param  array<string, string>  $ops
     * @param  \Illuminate\Support\Collection  $users  user names by id
     * @param  \Illuminate\Support\Collection  $runs  run history grouped by rule id
     * @return array<string, mixed>
     */
    private function ruleToArray(AutoChatEvent $r, $columns, array $ops, $users, $runs, int $me): array
    {
            $list = $runs->get($r->id, collect());
            $mine = (int) $r->created_by === $me;
            $canManage = $mine || $this->canManageAll();
            $canEdit = $canManage || $this->canEditAll();
            $conds = AceEngine::conditionsOf($r);

            $parts = array_map(function ($c) use ($columns, $ops) {
                $col = $c['label'] ?? ($columns->get($c['column_key'])['label'] ?? $c['column_key']);
                $op = $ops[$c['operator']] ?? $c['operator'];

                return $col.' '.$op.(in_array($c['operator'], ['empty', 'not_empty'], true) ? '' : ' “'.$c['value'].'”');
            }, $conds);
            $condition = implode($r->match_mode === 'any' ? '  OR  ' : '  AND  ', $parts);

            $opt = is_array($r->task_options ?? null) ? $r->task_options : [];
            $assignee = match ($r->assignee_mode) {
                'row_user' => 'the person in the row',
                'chat_sender' => 'the chat message sender',
                default => ! empty($opt['assignee_ids'])
                    ? implode(', ', array_map(fn ($id) => (string) ($users[$id] ?? $id), $opt['assignee_ids'])).(! empty($opt['split']) ? ' (split)' : (count($opt['assignee_ids']) > 1 ? ' (joint)' : ''))
                    : (string) ($users[$r->assignee_id] ?? '—'),
            };
            $savedFreq = array_values(array_unique(array_map('strval', (array) ($opt['task_frequency'] ?? ['one_time']))));
            $recurringFreq = array_values(array_intersect(['daily', 'weekly', 'monthly'], $savedFreq));
            $shownFreq = $recurringFreq !== [] ? $recurringFreq : ($savedFreq ?: ['one_time']);
            $taskFreq = implode(', ', array_map(
                fn ($f) => ['one_time' => 'One Time', 'daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly'][$f] ?? $f,
                $shownFreq
            ));
            $extras = [];
            if (count($opt['titles'] ?? []) > 1) {
                $extras[] = count($opt['titles']).' tasks';
            }
            $assignorIds = ! empty($opt['assignor_ids']) ? (array) $opt['assignor_ids'] : (! empty($opt['assignor_id']) ? [$opt['assignor_id']] : []);
            if ($assignorIds !== []) {
                $extras[] = (count($assignorIds) > 1 ? 'assignors ' : 'assignor ').implode(', ', array_map(fn ($id) => (string) ($users[$id] ?? $id), $assignorIds));
            }
            $extras[] = 'ETC '.($opt['etc_minutes'] ?? 10).' min';
            if (! empty($opt['is_corrective_action'])) {
                $extras[] = 'corrective action';
            }

            return [
                'id' => (int) $r->id,
                'name' => $r->name,
                'mine' => $mine,
                'can_manage' => $canManage,
                'can_edit' => $canEdit,
                'trigger_type' => $r->trigger_type === 'badge' ? 'badge' : 'column',
                'owner' => (string) ($users[$r->created_by] ?? ''),
                // Who the tasks are assigned FROM (the rule's assignor(s)); the rule's creator only when none is stored.
                'assignor' => $assignorIds !== []
                    ? implode(', ', array_map(fn ($id) => (string) ($users[$id] ?? $id), $assignorIds))
                    : (string) ($users[$r->created_by] ?? ''),
                'condition' => $condition,
                'server_check' => AceEngine::serverChecked($r),
                'frequency' => $r->frequencies
                    ? implode(', ', array_map(fn ($f) => AceEngine::FREQUENCIES[$f] ?? $f, AceEngine::frequenciesOf($r)))
                    : 'Once per row',
                'task_title' => $r->task_title,
                'task_group' => $r->task_group,
                'task_link' => $r->task_link ?? null,
                'priority' => $r->priority,
                'due_in_days' => (int) $r->due_in_days,
                'assignee' => $assignee,
                'task_frequency' => $taskFreq,
                'task_extras' => implode(' · ', $extras),
                'is_active' => (bool) $r->is_active,
                'created_by' => (string) ($users[$r->created_by] ?? ''),
                'created_at' => optional($r->created_at)->format('d M Y'),
                'last_run_at' => optional($r->last_run_at)->format('d M Y H:i'),
                'tasks_created' => $list->where('status', 'created')->count(),
                'failed' => $list->where('status', 'failed')->count(),
                'recent' => $list->where('status', '!=', 'skipped')->take(5)->map(fn ($x) => [
                    'label' => (string) $x->subject_label,
                    'task_id' => $x->task_id ? (int) $x->task_id : null,
                    'status' => $x->status,
                    'error' => $x->error,
                    'at' => optional($x->created_at)->format('d M H:i'),
                ])->values()->all(),
                // What the edit form needs (only for people who may edit this rule).
                'form' => $canEdit ? [
                    'name' => $r->name,
                    'trigger_type' => $r->trigger_type === 'badge' ? 'badge' : 'column',
                    'conditions' => $conds,
                    'match_mode' => $r->match_mode === 'any' ? 'any' : 'all',
                    'frequencies' => AceEngine::frequenciesOf($r),
                    'task_title' => $r->task_title,
                    'task_description' => $r->task_description,
                    'task_group' => $r->task_group,
                    'task_link' => $r->task_link ?? null,
                    'priority' => $r->priority,
                    'due_in_days' => (int) $r->due_in_days,
                    'assignee_mode' => $r->assignee_mode,
                    'assignee_id' => $r->assignee_id ? (int) $r->assignee_id : null,
                    'task_options' => $opt,
                    'forms' => AceForms::payload((int) $r->id),
                ] : null,
            ];
    }

    /**
     * How many rows a column condition matches right now (no tasks created).
     */
    public function preview(Request $request): JsonResponse
    {
        [$page, $source] = $this->resolvePage($request, true);

        $conditions = $this->cleanConditions($request->input('conditions', []), $page, true);
        $mode = $request->input('match_mode') === 'any' ? 'any' : 'all';
        try {
            $rows = AcePages::rows($page, $source, (int) auth()->id());
        } catch (\RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
        $hit = array_values(array_filter($rows, fn ($r) => AceEngine::rowMatches($r, $conditions, $mode)));

        return response()->json([
            'ok' => true,
            'total' => count($rows),
            'matches' => count($hit),
            'sample' => array_map(fn ($r) => AcePages::rowLabel($r), array_slice($hit, 0, 8)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        return $this->save($request, null);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        return $this->save($request, $this->ownRule($id, true));
    }

    /**
     * Create (or, with $existing, update) a rule. Updating never changes the page, source or owner.
     */
    private function save(Request $request, ?AutoChatEvent $existing): JsonResponse
    {
        if ($resp = $this->notReady()) {
            return $resp;
        }

        // A rule is triggered either by page COLUMNS (server checks rows) or by page BADGES (the browser checks).
        $trigger = $request->input('trigger') === 'badge' ? 'badge' : 'column';

        if ($existing) {
            $page = (string) $existing->page;
            $source = $existing->source_url ?: null;
            if ($trigger === 'column' && ! $source && AcePages::isDynamicKey($page)) {
                [, $source] = $this->resolvePage($request, true); // was a badge rule: needs the page's data source now
            }
        } else {
            [$page, $source] = $this->resolvePage($request, $trigger === 'column');
        }
        $dynamic = AcePages::isDynamicKey($page);
        // Badge rules work on every page (analytics pages and the built-in Users / Active Channels pages).
        if ($dynamic && ! $existing && ! Schema::hasColumn('auto_chat_events', 'source_url')) {
            return response()->json(['ok' => false, 'message' => 'This page needs a database update. Run php artisan migrate.'], 503);
        }

        $colRule = ['required', 'string', 'max:80'];
        if (! $dynamic && $trigger !== 'badge') {
            $colRule[] = Rule::in(array_column(AcePages::columns($page), 'key'));
        }

        $v = $request->validate([
            'name' => 'required|string|max:120',
            'page' => 'nullable|string',
            'page_label' => 'nullable|string|max:160',
            'conditions' => 'nullable|array|max:60',
            'conditions.*.column_key' => $colRule,
            'conditions.*.label' => 'nullable|string|max:160',
            'conditions.*.operator' => ['required', 'string', Rule::in(array_keys(AceEngine::OPERATORS))],
            'conditions.*.value' => 'nullable|string|max:500',
            'match_mode' => 'nullable|in:all,any',
            'frequencies' => 'nullable|array|max:3',
            'frequencies.*' => 'string|in:daily,weekly,monthly',
            'task_title' => 'required|string|max:1000',
            'task_description' => 'nullable|string|max:5000',
            'task_group' => 'nullable|string|max:255',
            'task_link' => 'nullable|string|max:2048',
            'priority' => 'required|in:low,normal,high',
            'due_in_days' => 'required|integer|min:0|max:365',
            'assignee_mode' => 'required|in:fixed,row_user',
            'assignee_id' => 'nullable|integer|exists:users,id',
            'task_options' => 'nullable|array',
            'task_options.titles' => 'nullable|array|max:20',
            'task_options.titles.*' => 'nullable|string|max:1000',
            'task_options.assignee_ids' => 'nullable|array|max:100',
            'task_options.assignee_ids.*' => 'integer|exists:users,id',
            'task_options.assignor_id' => 'nullable|integer|exists:users,id',
            'task_options.assignor_ids' => 'nullable|array|max:50',
            'task_options.assignor_ids.*' => 'integer|exists:users,id',
            'task_options.split' => 'nullable|boolean',
            'task_options.etc_minutes' => 'nullable|integer|min:0|max:100000',
            'task_options.is_corrective_action' => 'nullable|boolean',
            'task_options.task_frequency' => 'nullable|array|max:4',
            'task_options.task_frequency.*' => 'string|in:one_time,daily,weekly,monthly',
            'task_options.l2' => 'nullable|string|max:2048',
            'task_options.training_link' => 'nullable|string|max:2048',
            'task_options.video_link' => 'nullable|string|max:2048',
            'task_options.form_link' => 'nullable|string|max:2048',
            'task_options.form_report_link' => 'nullable|string|max:2048',
            'task_options.checklist_link' => 'nullable|string|max:2048',
            'task_options.pl' => 'nullable|string|max:2048',
            'task_options.process' => 'nullable|string|max:2048',
        ]);

        // Task-manager inputs (assignees, ETC, frequency, links ...) kept as one JSON object.
        $opts = $this->cleanTaskOptions($v['task_options'] ?? []);
        // Like the task manager's own form, only task admins may pick a different assignor.
        if (! $this->isAdmin() || empty($opts['assignor_ids'])) {
            $opts['assignor_ids'] = [(int) auth()->id()];
            // A manager editing someone else's rule must not take over as the assignor of its tasks.
            if ($existing && $this->canEditAll() && (int) $existing->created_by !== (int) auth()->id()) {
                $prev = is_array($existing->task_options ?? null) ? $existing->task_options : [];
                $keep = ! empty($prev['assignor_ids']) ? (array) $prev['assignor_ids'] : (! empty($prev['assignor_id']) ? [$prev['assignor_id']] : [(int) $existing->created_by]);
                $opts['assignor_ids'] = array_values(array_map('intval', $keep));
            }
        }
        $opts['assignor_id'] = $opts['assignor_ids'][0]; // first one, kept for older readers
        $fixedIds = $opts['assignee_ids'] ?? [];
        if (! empty($fixedIds) && empty($v['assignee_id'])) {
            $v['assignee_id'] = $fixedIds[0];
        }

        $conditions = $this->cleanConditions($v['conditions'] ?? [], $page, $dynamic || $trigger === 'badge', $trigger === 'badge');
        foreach ($conditions as $c) {
            if (! in_array($c['operator'], ['empty', 'not_empty'], true) && trim((string) $c['value']) === '') {
                return response()->json(['ok' => false, 'message' => 'Enter a value for every condition (or use "is empty" / "is not empty").'], 422);
            }
        }
        if ($conditions === []) {
            return response()->json(['ok' => false, 'message' => 'Add at least one condition.'], 422);
        }
        foreach (['conditions' => count($conditions) > 1, 'task_options' => true, 'frequencies' => true, 'task_link' => true] as $col => $needed) {
            if ($needed && ! Schema::hasColumn('auto_chat_events', $col)) {
                return response()->json(['ok' => false, 'message' => 'Auto Task Events need a database update. Run php artisan migrate.'], 503);
            }
        }
        if ($v['assignee_mode'] === 'fixed' && empty($v['assignee_id'])) {
            return response()->json(['ok' => false, 'message' => 'Choose who the task is assigned to.'], 422);
        }
        if ($v['assignee_mode'] === 'row_user' && $page !== 'users') {
            return response()->json(['ok' => false, 'message' => '"The person in the row" only works on the Users page.'], 422);
        }

        $first = $conditions[0];
        // Event based: always checked once a day (weekly / monthly do not apply).
        $attrs = [
            'name' => $v['name'],
            'trigger_type' => $trigger,
            'conditions' => $conditions,
            'match_mode' => ($v['match_mode'] ?? 'all') === 'any' ? 'any' : 'all',
            'frequencies' => ['daily'],
            // The first condition is mirrored into the original single-condition columns.
            'column_key' => $first['column_key'],
            'operator' => $first['operator'],
            'value' => $first['value'],
            'chat_channel_id' => null,
            'chat_keyword' => null,
            'task_title' => $v['task_title'],
            'task_description' => $v['task_description'] ?? null,
            'task_group' => $v['task_group'] ?? null,
            'task_link' => trim((string) ($v['task_link'] ?? '')) ?: null,
            'task_options' => $opts ?: null,
            'priority' => $v['priority'],
            'due_in_days' => $v['due_in_days'],
            'assignee_mode' => $v['assignee_mode'],
            'assignee_id' => $v['assignee_mode'] === 'fixed' ? $v['assignee_id'] : null,
        ];

        if ($existing) {
            $existing->fill($attrs)->save();
            Cache::forget('ate:checked:'.$existing->id); // re-check soon with the new conditions
            if ($dynamic && $trigger === 'column' && $source && ! $existing->source_url) {
                $existing->forceFill(['source_url' => $source])->save();
            }
            $ace = $existing;
        } else {
            $attrs += ['page' => $page, 'is_active' => true, 'created_by' => auth()->id()];
            if ($dynamic) {
                $attrs['source_url'] = $trigger === 'column' ? $source : null;
                $attrs['page_label'] = isset($v['page_label']) ? trim((string) $v['page_label']) ?: null : null;
            }
            $ace = AutoChatEvent::query()->create($attrs);
        }

        // CL / Update forms are stored before the first check so today's tasks get them too.
        if (is_array($request->input('forms'))) {
            AceForms::save($ace, $request->input('forms'), auth()->user());
        }

        // First check happens right now: if the rule applies, today's task is created at creation time.
        $created = 0;
        if (! $existing) {
            try {
                $created = AceEngine::fireNow($ace);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return response()->json(['ok' => true, 'id' => (int) $ace->id, 'created' => $created, 'server_checked' => AceEngine::serverChecked($ace)]);
    }

    /**
     * Keep only known task-option keys, trimmed. Returns [] when nothing is set.
     *
     * @param  mixed  $raw
     * @return array<string, mixed>
     */
    private function cleanTaskOptions($raw): array
    {
        if (! is_array($raw)) {
            return [];
        }
        $out = [];
        $titles = array_values(array_filter(array_map(fn ($t) => trim((string) $t), (array) ($raw['titles'] ?? [])), fn ($t) => $t !== ''));
        if ($titles !== []) {
            $out['titles'] = $titles;
        }
        $ids = array_values(array_unique(array_map('intval', (array) ($raw['assignee_ids'] ?? []))));
        if ($ids !== []) {
            $out['assignee_ids'] = $ids;
        }
        $assignorIds = array_values(array_unique(array_filter(array_map('intval', (array) ($raw['assignor_ids'] ?? [])))));
        if ($assignorIds === [] && ! empty($raw['assignor_id'])) {
            $assignorIds = [(int) $raw['assignor_id']];
        }
        if ($assignorIds !== []) {
            $out['assignor_ids'] = $assignorIds;
            $out['assignor_id'] = $assignorIds[0];
        }
        $out['split'] = ! empty($raw['split']) && count($ids) > 1;
        $out['etc_minutes'] = isset($raw['etc_minutes']) && $raw['etc_minutes'] !== '' ? (int) $raw['etc_minutes'] : 10;
        $out['is_corrective_action'] = ! empty($raw['is_corrective_action']);
        $freq = array_values(array_unique(array_filter((array) ($raw['task_frequency'] ?? []), fn ($f) => in_array($f, ['one_time', 'daily', 'weekly', 'monthly'], true))));
        $recurring = array_values(array_intersect(['daily', 'weekly', 'monthly'], $freq));
        // Recurring already creates the live task; do not also keep One Time.
        $out['task_frequency'] = $recurring !== [] ? $recurring : ($freq ?: ['one_time']);
        foreach (['l2', 'training_link', 'video_link', 'form_link', 'form_report_link', 'checklist_link', 'pl', 'process'] as $k) {
            $val = trim((string) ($raw[$k] ?? ''));
            if ($val !== '') {
                $out[$k] = $val;
            }
        }

        return $out;
    }

    /**
     * Normalise posted conditions to [{column_key, operator, value, label}], dropping unknown
     * operators (and, on built-in pages, unknown columns).
     *
     * @param  mixed  $raw
     * @return list<array{column_key: string, operator: string, value: string|null, label: string|null}>
     */
    private function cleanConditions($raw, string $page, bool $anyColumn = false, bool $badge = false): array
    {
        $keys = $anyColumn ? [] : array_column(AcePages::columns($page), 'key');
        $out = [];
        foreach ((array) $raw as $c) {
            if (! is_array($c)) {
                continue;
            }
            $key = (string) ($c['column_key'] ?? '');
            $op = (string) ($c['operator'] ?? '');
            if ($key === '' || strlen($key) > 80 || ! isset(AceEngine::OPERATORS[$op])) {
                continue;
            }
            if ($badge && ! in_array($op, self::BADGE_OPERATORS, true)) {
                continue;
            }
            if (! $anyColumn && ! in_array($key, $keys, true)) {
                continue;
            }
            $label = trim((string) ($c['label'] ?? ''));
            $out[] = [
                'column_key' => $key,
                'operator' => $op,
                // Badge numbers are compared numerically: "$1,000" / "5%" -> 1000 / 5.
                'value' => isset($c['value']) ? ($badge ? preg_replace('/[\s,$%₹€£]/u', '', (string) $c['value']) : (string) $c['value']) : null,
                'label' => $label !== '' ? mb_substr($label, 0, 160) : null,
            ];
        }

        return array_slice($out, 0, 60);
    }

    /** Submit answers to the rule's saved CL or Update form. */
    public function submitForm(Request $request, int $id, string $kind): JsonResponse
    {
        $ace = $this->ownRule($id, true);
        $holder = AceForms::holderId((int) $ace->id);
        abort_unless($holder, 422, 'Save the ATE rule with this form first.');

        return $kind === 'update'
            ? app(AutomatedTaskUpdateController::class)->submit($request, $holder)
            : app(AutomatedTaskChecklistController::class)->submit($request, $holder);
    }

    /** Update Reports of an ATE rule. */
    public function updateReports(int $id): JsonResponse
    {
        $ace = $this->ownRule($id, true);
        $holder = AceForms::holderId((int) $ace->id);
        $form = $holder ? \App\Models\AutomateTaskUpdateForm::query()->where('automate_task_id', $holder)->first() : null;
        if (! $form) {
            return response()->json(['ok' => true, 'submissions' => []]);
        }
        $questions = collect($form->questions ?? [])->keyBy('id');
        $rows = \App\Models\AutomateTaskUpdateSubmission::query()
            ->with('submitter:id,name,email')
            ->where('form_id', $form->id)
            ->orderByDesc('submitted_at')->orderByDesc('id')
            ->limit(200)->get()
            ->map(function ($s) use ($questions) {
                $answers = [];
                foreach (($s->answers ?? []) as $qid => $val) {
                    $q = $questions->get($qid);
                    $answers[] = ['label' => $q['label'] ?? $qid, 'type' => $q['type'] ?? 'text', 'value' => $val];
                }

                return [
                    'id' => $s->id,
                    'submitted_at' => optional($s->submitted_at)->toDateTimeString(),
                    'submitted_by' => $s->submitter?->name ?? 'Unknown',
                    'answers' => $answers,
                ];
            });

        return response()->json(['ok' => true, 'submissions' => $rows]);
    }

    public function toggle(int $id): JsonResponse
    {
        $ace = $this->ownRule($id);
        $ace->is_active = ! $ace->is_active;
        $ace->save();

        return response()->json(['ok' => true, 'is_active' => (bool) $ace->is_active]);
    }

    public function runNow(int $id): JsonResponse
    {
        $ace = $this->ownRule($id);
        if ($ace->trigger_type !== 'column') {
            return response()->json(['ok' => false, 'message' => 'Badge rules fire by themselves when someone has this page open and the badge condition is met.'], 422);
        }

        $already = AceEngine::createdToday($ace);

        try {
            $created = AceEngine::runNow($ace);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => 'Run failed: '.$e->getMessage()], 422);
        }

        return response()->json(['ok' => true, 'created' => $created, 'already_today' => $already]);
    }

    /**
     * Active badge rules of an analytics page that still need a task in the current day / week /
     * month. The page's JS checks them against its own badges (no data is read server-side).
     */
    public function badgeRules(Request $request): JsonResponse
    {
        if (! AceEngine::ready()) {
            return response()->json(['ok' => true, 'rules' => []]);
        }
        [$page] = $this->resolvePage($request, false);
        if (\App\Support\Ace\AceBadgeProviders::has($page)) {
            // Pages whose badges the server computes are checked by the daily scheduler run instead.
            return response()->json(['ok' => true, 'rules' => []]);
        }

        $all = AutoChatEvent::query()->where('page', $page)->where('trigger_type', 'badge')->where('is_active', true)->get();
        $rules = $all
            ->filter(fn (AutoChatEvent $r) => AceEngine::badgeDue($r))
            ->map(fn (AutoChatEvent $r) => [
                'id' => (int) $r->id,
                'match_mode' => $r->match_mode === 'any' ? 'any' : 'all',
                'conditions' => array_map(fn ($c) => [
                    'column_key' => $c['column_key'], 'operator' => $c['operator'], 'value' => $c['value'],
                ], AceEngine::conditionsOf($r)),
            ])->values();

        // Badges whose latest value is kept for the tasks' Close Count.
        $track = $all->map(fn (AutoChatEvent $r) => AceEngine::conditionsOf($r)[0]['column_key'] ?? null)->filter()->unique()->values();

        return response()->json(['ok' => true, 'rules' => $rules, 'track' => $track]);
    }

    /** Latest badge numbers read from a page, used as the Close Count of that page's ATE tasks. */
    public function badgeSnapshot(Request $request): JsonResponse
    {
        if (! AceEngine::ready()) {
            return response()->json(['ok' => true]);
        }
        [$page] = $this->resolvePage($request, false);
        $request->validate([
            'values' => 'required|array|max:100',
            'values.*.key' => 'required|string|max:80',
            'values.*.label' => 'nullable|string|max:160',
            'values.*.value' => 'required|numeric',
        ]);
        $keys = AutoChatEvent::query()->where('page', $page)->where('trigger_type', 'badge')->where('is_active', true)->get()
            ->map(fn (AutoChatEvent $r) => AceEngine::conditionsOf($r)[0]['column_key'] ?? null)->filter()->all();
        $values = array_values(array_filter($request->input('values'), fn ($b) => in_array((string) $b['key'], $keys, true)));
        \App\Support\TaskCounts::rememberBadges($page, $values);

        return response()->json(['ok' => true]);
    }

    /**
     * The page's JS saw a badge rule's condition become true. The posted badge numbers must satisfy
     * the rule's own condition; the task is created once per day / week / month.
     */
    public function badgeFire(Request $request, int $id): JsonResponse
    {
        if ($resp = $this->notReady()) {
            return $resp;
        }
        $ace = AutoChatEvent::query()->findOrFail($id);
        if ($ace->trigger_type !== 'badge' || ! $ace->is_active || (string) $ace->page !== (string) $request->input('page')) {
            return response()->json(['ok' => false, 'message' => 'Not a live badge rule for this page.'], 422);
        }

        $request->validate([
            'values' => 'required|array|max:100',
            'values.*.key' => 'required|string|max:80',
            'values.*.label' => 'nullable|string|max:160',
            'values.*.value' => 'required|numeric',
        ]);
        $values = array_map(fn ($b) => [
            'key' => (string) $b['key'], 'label' => (string) ($b['label'] ?? ''), 'value' => (string) $b['value'],
        ], array_values($request->input('values')));

        $map = [];
        foreach ($values as $b) {
            $map[$b['key']] = $b['value'];
        }
        if (! AceEngine::rowMatches($map, AceEngine::conditionsOf($ace), $ace->match_mode === 'any' ? 'any' : 'all')) {
            return response()->json(['ok' => true, 'created' => 0, 'reason' => 'condition_not_met']);
        }

        return response()->json(['ok' => true, 'created' => AceEngine::fireBadge($ace, $values)]);
    }

    public function destroy(int $id): JsonResponse
    {
        $ace = $this->ownRule($id);
        AutoChatEventRun::query()->where('ace_id', $ace->id)->delete();
        Cache::forget('ate:checked:'.$ace->id);
        AceEngine::archiveRuleTemplates((int) $ace->id);
        $ace->delete();

        return response()->json(['ok' => true]);
    }
}
