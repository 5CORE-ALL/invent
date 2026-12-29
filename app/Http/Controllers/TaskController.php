<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\AttendanceDailySummary;
use App\Models\AttendanceSession;
use App\Models\TeamLoggerDailyHours;
use App\Services\TeamLoggerService;
use App\Services\TeamSalaryCalculator;
use App\Models\AutomateTaskChecklistForm;
use App\Models\AutomateTaskChecklistSubmission;
use App\Models\Badge;
use App\Models\Dar;
use App\Models\Designation;
use App\Models\DesignationMgrCheckpoint;
use App\Models\DesignationRrCheckpoint;
use App\Models\DesignationRrItem;
use App\Support\DesignationKey;
use App\Models\GeneralChecklistItem;
use App\Models\ManagerJunior;
use App\Models\PerformanceReview;
use App\Models\ScopeOfImprovement;
use App\Models\ChannelMaster;
use App\Models\ChatChannelMember;
use App\Models\ChatMessage;
use App\Models\Task;
use App\Models\TeamMemberKpi;
use App\Models\User;
use App\Models\UserBadge;
use App\Models\PayrollMonth;
use App\Models\UserIncentive;
use App\Models\UserIncentiveExtendRequest;
use App\Services\PayrollService;
use App\Models\UserGeneralChecklistProgress;
use App\Models\UserMgrCheckpointProgress;
use App\Models\UserRR;
use App\Models\UserRrCheckpointProgress;
use App\Models\UserRrProgress;
use App\Models\UserScoreHistory;
use App\Models\DeletedTask;
use App\Policies\TaskPolicy;
use App\Services\TaskSheetImportService;
use App\Services\TaskWhatsAppNotificationService;
use App\Support\AttL30Metrics;
use App\Support\AttendanceSessionDaySplit;
use App\Support\ChatWorkspace;
use App\Support\AutomatedTaskAccess;
use App\Support\AutomatedTaskChecklistIds;
use App\Support\AutomatedTaskSchedule;
use App\Support\AutomatedTaskSundayRule;
use App\Support\Badges\BadgeDataCatalog;
use App\Support\DarL30Metrics;
use App\Support\IncentiveChatNotices;
use App\Support\IncentiveHistory;
use App\Support\IncentiveLifecycle;
use App\Support\MissedPeriodMetrics;
use App\Support\OpenAiRequest;
use App\Support\TaskBusinessTime;
use App\Support\TaskDoneChecklistReview;
use App\Support\TaskSelfAssign;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rule;

class TaskController extends Controller
{
    public function __construct(
        protected TaskWhatsAppNotificationService $taskWhatsApp,
        protected TaskSheetImportService $taskSheetImport
    ) {}

    public function index()
    {
        $this->archiveExactSelfAssignedDoneTasks();

        $user = Auth::user();
        $isAdmin = \App\Support\SuperAdminAccess::isTaskAdmin($user);

        $tasksQuery = $this->taskManagerVisibilityQuery();

        // Session user is applied in the browser only. Filtering stats here
        // made the HTML wait on extra queries and kept a stale user after clear.
        $selectedUserName = Session::get('selected_user_name', '');

        // Overdue = TID + 1 day, except weekly/monthly auto tasks (created_at + 6 days).
        $overdueQuery = $this->whereOverdueByBusinessTid(clone $tasksQuery)
            ->where('status', '!=', 'Archived');

        $agg = (clone $tasksQuery)->toBase()->selectRaw("
            COUNT(*) as total,
            SUM(CASE WHEN status = 'Todo' THEN 1 ELSE 0 END) as pending,
            SUM(CASE WHEN status = 'Done' THEN 1 ELSE 0 END) as done,
            COALESCE(SUM(eta_time), 0) as etc_total,
            COALESCE(SUM(etc_done), 0) as atc_total,
            COALESCE(SUM(CASE WHEN status = 'Done' THEN eta_time ELSE 0 END), 0) as done_etc,
            COALESCE(SUM(CASE WHEN status = 'Done' THEN etc_done ELSE 0 END), 0) as done_atc,
            SUM(CASE WHEN COALESCE(is_corrective_action, 0) = 1 THEN 1 ELSE 0 END) as ca
        ")->first();

        $stats = [
            'total' => (int) ($agg->total ?? 0),
            'pending' => (int) ($agg->pending ?? 0),
            'overdue' => $overdueQuery->count(),
            'etc_total' => (float) ($agg->etc_total ?? 0),
            'atc_total' => (float) ($agg->atc_total ?? 0),
            'done' => (int) ($agg->done ?? 0),
            'done_etc' => (float) ($agg->done_etc ?? 0),
            'done_atc' => (float) ($agg->done_atc ?? 0),
            'ca' => (int) ($agg->ca ?? 0),
        ];

        // 30-day ETC/ATC badges from deleted_tasks only (by deleted_at)
        $deletedLast30ForTimeQuery = DeletedTask::query()
            ->where('deleted_at', '>=', now()->subDays(30));

        if (!$isAdmin) {
            $deletedLast30ForTimeQuery->where(function($query) use ($user) {
                $query->where('assignor', $user->email)
                    ->orWhere('assign_to', 'LIKE', '%' . $user->email . '%');
            });
        }

        $deletedLast30Agg = (clone $deletedLast30ForTimeQuery)->toBase()->selectRaw(
            'COALESCE(SUM(eta_time), 0) as etc_minutes, COALESCE(SUM(etc_done), 0) as atc_minutes'
        )->first();
        $deletedEtcLast30 = (float) ($deletedLast30Agg->etc_minutes ?? 0);
        $deletedAtcLast30 = (float) ($deletedLast30Agg->atc_minutes ?? 0);

        $stats['etc_last_30'] = (float) $deletedEtcLast30;
        $stats['atc_last_30'] = (float) $deletedAtcLast30;

        // Calculate R&R hours (tasks with group containing "R&R" or "R&R" in group name)
        $rrQuery = (clone $tasksQuery)->where(function($q) {
            $q->where('group', 'LIKE', '%R&R%')
              ->orWhere('group', 'LIKE', '%R and R%')
              ->orWhere('group', 'LIKE', '%Roles%Responsibilities%');
        });
        $stats['rr'] = $rrQuery->sum('eta_time') ?? 0;
        $stats['etc_rr'] = $stats['rr']; // Alias for backward compatibility

        // Get all users for filter dropdowns (include email, avatar for user-select card)
        $users = User::where('is_active', true)
            ->select('id', 'name', 'email', 'avatar')
            ->orderBy('name')
            ->get();

        $assignorOnTasksUsers = $users;
        $assignorOtherUsers = collect();
        $assigneeOnTasksUsers = $users;
        $assigneeOtherUsers = collect();

        // TAT badge: average TAT (days from start_date to completion_date) for Done tasks completed in last 30 days
        $last30DoneQuery = (clone $tasksQuery)
            ->where('status', 'Done')
            ->whereNotNull('start_date')
            ->where(function($q) {
                $q->whereNotNull('completion_date')
                  ->where('completion_date', '>=', now()->subDays(30))
                  ->orWhere(function($q2) {
                      $q2->whereNull('completion_date')
                         ->where('updated_at', '>=', now()->subDays(30));
                  });
            });
        $last30DoneTasks = $last30DoneQuery->toBase()->get(['start_date', 'completion_date', 'updated_at']);
        $tatValues = [];
        foreach ($last30DoneTasks as $task) {
            $start = \Carbon\Carbon::parse($task->start_date);
            $completion = $task->completion_date 
                ? \Carbon\Carbon::parse($task->completion_date)
                : \Carbon\Carbon::parse($task->updated_at);
            $days = abs($completion->getTimestamp() - $start->getTimestamp()) / 86400;
            $tatValues[] = $days;
        }
        $stats['tat_avg_30'] = count($tatValues) > 0 ? round(array_sum($tatValues) / count($tatValues), 1) : null;

        // Daily TAT for line chart (last 30 days): date => avg TAT for tasks completed on that day
        $tatByDay = [];
        foreach ($last30DoneTasks as $task) {
            $completion = $task->completion_date 
                ? \Carbon\Carbon::parse($task->completion_date)
                : \Carbon\Carbon::parse($task->updated_at);
            $day = $completion->format('Y-m-d');
            $start = \Carbon\Carbon::parse($task->start_date);
            $days = abs($completion->getTimestamp() - $start->getTimestamp()) / 86400;
            if (!isset($tatByDay[$day])) {
                $tatByDay[$day] = [];
            }
            $tatByDay[$day][] = (int) round($days);
        }
        $tatChartData = [];
        for ($i = 29; $i >= 0; $i--) {
            $d = now()->subDays($i);
            $key = $d->format('Y-m-d');
            $avg = isset($tatByDay[$key]) && count($tatByDay[$key]) > 0
                ? (int) round(array_sum($tatByDay[$key]) / count($tatByDay[$key]))
                : null;
            $tatChartData[] = [
                'date' => $key,
                'label' => $d->format('d M'),
                'avg' => $avg,
            ];
        }

        // Missed badge: count of tasks that are overdue or not Done, with start_date in last 30 days
        $missedQuery = (clone $tasksQuery)
            ->whereNotNull('start_date')
            ->where('start_date', '>=', now()->subDays(30))
            ->where(function($q) {
                $q->whereNotIn('status', ['Done', 'Archived'])
                  ->orWhere(function($q2) {
                      $q2->whereNotNull('start_date')
                         ->whereRaw('DATE_ADD(start_date, INTERVAL 10 DAY) < NOW()')
                         ->whereNotIn('status', ['Done', 'Archived']);
                  });
            });
        $missedTasks = $missedQuery->toBase()->get(['start_date', 'assign_to'])
            ->reject(fn ($task) => AutomatedTaskSundayRule::isSundayOffTask($task->start_date, $task->assign_to ?? null))
            ->values();

        // Also include daily-auto tasks that the system already auto-expired into deleted_tasks
        // (see App\Console\Commands\ExpireDailyAutomatedTasks). Without this, the Missed badge would
        // drop to 0 as soon as the nightly cleanup archives them.
        $archivedMissedQuery = DeletedTask::query()
            ->where('is_missed', 1)
            ->where('deleted_at', '>=', now()->subDays(30))
            ->whereNotNull('start_date');
        if (!$isAdmin) {
            $archivedMissedQuery->where(function($query) use ($user) {
                $query->where('assignor', $user->email)
                      ->orWhere('assign_to', 'LIKE', '%' . $user->email . '%');
            });
        }
        $archivedMissedTasks = $archivedMissedQuery->toBase()->get(['start_date', 'assign_to'])
            ->reject(fn ($task) => AutomatedTaskSundayRule::isSundayOffTask($task->start_date, $task->assign_to ?? null))
            ->values();

        $stats['missed_count_30'] = $missedTasks->count() + $archivedMissedTasks->count();

        // Daily missed count for line chart (last 30 days): date => count of missed tasks started on that day
        $missedByDay = [];
        foreach ($missedTasks as $task) {
            $day = \Carbon\Carbon::parse($task->start_date)->format('Y-m-d');
            $missedByDay[$day] = ($missedByDay[$day] ?? 0) + 1;
        }
        foreach ($archivedMissedTasks as $task) {
            $day = \Carbon\Carbon::parse($task->start_date)->format('Y-m-d');
            $missedByDay[$day] = ($missedByDay[$day] ?? 0) + 1;
        }
        $missedChartData = [];
        for ($i = 29; $i >= 0; $i--) {
            $d = now()->subDays($i);
            $key = $d->format('Y-m-d');
            $count = $missedByDay[$key] ?? 0;
            $missedChartData[] = [
                'date' => $key,
                'label' => $d->format('d M'),
                'count' => $count,
            ];
        }

        // Edit and delete of someone else's task is president-only; everyone else is limited to tasks they assigned.
        $canDeleteAnyTask = TaskPolicy::userCanEditAnyTask($user);
        $canDeleteOthersTasks = TaskPolicy::userCanDeleteAnyTask($user);
        $canDeleteCorrectiveTasks = TaskPolicy::userCanDeleteCorrectiveTasks($user);
        $canChangeTaskAssignor = TaskPolicy::userCanChangeTaskAssignor($user);
        $canShowTaskMaintenanceButtons = TaskPolicy::userCanAccessTaskMaintenanceTools($user);

        // AVG SCORE: always the logged-in user's performance average (not task "selected user" filter)
        $stats['average_score'] = null;
        $viewerId = (int) $user->id;
        if ($viewerId > 0 && Schema::hasTable('performance_reviews')) {
            try {
                $avgNorm = PerformanceReview::query()
                    ->where('employee_id', $viewerId)
                    ->where('is_completed', true)
                    ->avg('normalized_score');
                $stats['average_score'] = $avgNorm !== null ? round((float) $avgNorm, 2) : null;
            } catch (\Throwable $e) {
                $stats['average_score'] = null;
            }
        }

        // Training video (header icon): link + whether this user may edit it.
        $trainingVideoLink = $this->getTrainingVideoLink();
        $canEditTrainingVideo = $this->userCanEditTrainingVideo($user);

        return response()->view('tasks.index', compact(
            'stats',
            'isAdmin',
            'users',
            'canDeleteAnyTask',
            'canDeleteOthersTasks',
            'canDeleteCorrectiveTasks',
            'canChangeTaskAssignor',
            'canShowTaskMaintenanceButtons',
            'tatChartData',
            'missedChartData',
            'selectedUserName',
            'assignorOnTasksUsers',
            'assignorOtherUsers',
            'assigneeOnTasksUsers',
            'assigneeOtherUsers',
            'trainingVideoLink',
            'canEditTrainingVideo'
        ) + [
            'taskBusinessTz' => TaskBusinessTime::tz(),
            'taskBusinessTzShort' => TaskBusinessTime::shortLabel(),
            'taskBusinessTzLabel' => TaskBusinessTime::label(),
            'taskBusinessToday' => TaskBusinessTime::today()->toDateString(),
            'taskOverdueToday' => TaskBusinessTime::overdueToday()->toDateString(),
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache');
    }

    /** Email allowed to add/edit the Task Manager training video link. */
    private const TRAINING_VIDEO_EDITOR_EMAIL = 'mgr-content@5core.com';

    private const INCENTIVE_EDITOR_EMAIL = 'president@5core.com';

    /** Emails allowed to edit incentives and approve extend requests. */
    private const INCENTIVE_EDITOR_EMAILS = [
        'president@5core.com',
        'software5@5core.com',
    ];

    /** Emails allowed to view every team member's incentives (read-only). */
    private const INCENTIVE_VIEWER_EMAILS = [
        'software5@5core.com',
    ];

    /** Storage path (relative to storage/app) for the persisted training video link. */
    private const TRAINING_VIDEO_FILE = 'task_training_video.json';

    private function userCanEditTrainingVideo($user): bool
    {
        return $user && strtolower(trim($user->email ?? '')) === self::TRAINING_VIDEO_EDITOR_EMAIL;
    }

    /** Default Task Manager training video (green playbox) when none is saved yet. */
    private const TRAINING_VIDEO_DEFAULT_LINK = 'https://kommodo.ai/recordings/LV8JsSprDjbAV2HXf67P';

    private function getTrainingVideoLink(): string
    {
        try {
            if (\Illuminate\Support\Facades\Storage::exists(self::TRAINING_VIDEO_FILE)) {
                $data = json_decode(\Illuminate\Support\Facades\Storage::get(self::TRAINING_VIDEO_FILE), true);
                $link = is_array($data) ? trim((string) ($data['link'] ?? '')) : '';
                if ($link !== '') {
                    return $link;
                }
            }
        } catch (\Throwable $e) {
            // ignore and fall through to default
        }
        return self::TRAINING_VIDEO_DEFAULT_LINK;
    }

    /** Return the current training video link as JSON. */
    public function getTrainingVideo(): JsonResponse
    {
        return response()->json([
            'link' => $this->getTrainingVideoLink(),
            'can_edit' => $this->userCanEditTrainingVideo(Auth::user()),
        ]);
    }

    /** Save the training video link. Restricted to the designated editor email. */
    public function saveTrainingVideo(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (!$this->userCanEditTrainingVideo($user)) {
            return response()->json(['message' => 'You are not allowed to edit the training video link.'], 403);
        }

        $validated = $request->validate([
            'link' => 'nullable|url|max:2048',
        ]);

        $link = trim((string) ($validated['link'] ?? ''));

        try {
            \Illuminate\Support\Facades\Storage::put(
                self::TRAINING_VIDEO_FILE,
                json_encode(['link' => $link, 'updated_by' => $user->email, 'updated_at' => now()->toIso8601String()])
            );
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Failed to save the link.'], 500);
        }

        return response()->json(['link' => $link, 'message' => 'Training video link saved.']);
    }

    /**
     * Tasks visible in Task Manager for the current user (same rules as the task list API).
     * Does not apply {@see Session::get('selected_user_name')} — dashboard / Task Summary stay global within that visibility.
     */
    protected function taskManagerVisibilityQuery(): Builder
    {
        // Every signed-in user can see every task so they can open it and edit links.
        // Full edit, delete, and status stay limited to the assignor / assignee / president.
        return Task::query();
    }

    /**
     * Overdue when office-calendar TID day + 1 full day has passed (matches UI grace).
     * Daily automated tasks are overdue the day after TID.
     * Weekly/monthly automated tasks are overdue 6 days after created_at.
     * Sourcing / Purchase group tasks are overdue 15 days after TID (created_at for weekly/monthly).
     * An active Task Overdue Rule replaces that window for the tagged executive.
     */
    protected function whereOverdueByBusinessTid(Builder $query): Builder
    {
        TaskBusinessTime::applyDatabaseSession();
        $weeklyMonthlyDays = (int) TaskBusinessTime::weeklyMonthlyOverdueDays();
        $longDays = (int) TaskBusinessTime::longOverdueDays();
        $longGroups = TaskBusinessTime::longOverdueGroupsSql();
        // California calendar date (not the DB session / business timezone).
        $today = "'".TaskBusinessTime::overdueToday()->toDateString()."'";

        $default = "(CASE
                    WHEN LOWER(TRIM(COALESCE(`group`, ''))) IN ({$longGroups})
                    THEN DATE_ADD(
                        DATE(CASE
                            WHEN COALESCE(is_automate_task, 0) = 1
                                 AND LOWER(COALESCE(schedule_type, '')) IN ('weekly', 'monthly')
                            THEN COALESCE(created_at, start_date)
                            ELSE start_date
                        END),
                        INTERVAL {$longDays} DAY) <= {$today}
                    WHEN COALESCE(is_automate_task, 0) = 1
                         AND LOWER(COALESCE(schedule_type, '')) IN ('weekly', 'monthly')
                    THEN DATE_ADD(DATE(COALESCE(created_at, start_date)), INTERVAL {$weeklyMonthlyDays} DAY) <= {$today}
                    WHEN COALESCE(is_automate_task, 0) = 1
                         AND LOWER(COALESCE(schedule_type, '')) = 'daily'
                    THEN DATE(start_date) < {$today}
                    ELSE DATE(DATE_ADD(DATE(start_date), INTERVAL 1 DAY)) < {$today}
                END)";

        return $query->whereNotNull('start_date')
            ->whereRaw(\App\Support\TaskOverdueRules::sqlWrapDefault($default, $today));
    }

    /**
     * Predicted auto-delete time for daily automated tasks (nightly job at 00:05 office time).
     *
     * @return array<string, mixed>|null
     */
    protected function autoDeleteMetaForTask(Task $task): ?array
    {
        if (!(int) ($task->is_automate_task ?? 0)) {
            return null;
        }
        if (strtolower((string) ($task->schedule_type ?? '')) !== 'daily') {
            return null;
        }
        $status = (string) ($task->status ?? '');
        if (in_array($status, ['Done', 'Archived'], true)) {
            return null;
        }
        if (empty($task->start_date)) {
            return null;
        }

        try {
            $startDay = TaskBusinessTime::parse($task->start_date)->startOfDay();
            $deleteAt = TaskBusinessTime::autoDeleteAtForStartDay($startDay);
            $now = TaskBusinessTime::now();
            $past = $deleteAt->lt($now);
            $tzShort = TaskBusinessTime::shortLabel();

            return [
                'auto_delete_at' => $deleteAt->format('Y-m-d H:i:s'),
                'auto_delete_at_human' => $past
                    ? $deleteAt->format('d M, h:i A').' '.$tzShort.' (pending)'
                    : $deleteAt->format('d M, h:i A').' '.$tzShort,
                'auto_delete_past' => $past,
                'auto_delete_tooltip' => $past
                    ? 'Missed daily auto-delete — removed at next 00:05 '.$tzShort.' run if still incomplete'
                    : 'Auto-deletes at 12:05 AM '.$tzShort.' the day after TID if not marked Done',
            ];
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Active user accounts (signed-in capable): matches Team Management “active” users.
     */
    protected function activeTeamUsersQuery(): Builder
    {
        return User::query()
            ->where('is_active', true)
            ->whereNull('deactivated_at');
    }

    /**
     * Today's TAT for every assignee, matching the Salary tab badge.
     *
     * Calendar days from start_date to completion (start of day to start of day),
     * averaged over Done tasks closed in the last 30 days. Includes archived
     * tasks. An empty or zero completion date uses updated_at.
     *
     * @return array<string, array{days: float, count: int}>
     */
    protected function salaryTatByAssignee(): array
    {
        $today = now()->startOfDay();
        $since = $today->copy()->subDays(29);
        $from = $since->toDateString();
        $to = $today->toDateString();
        $sinceSql = $since->toDateTimeString();

        $buckets = [];
        foreach ([Task::query(), DeletedTask::query()] as $query) {
            try {
                $rows = $query->where('status', 'Done')
                    ->whereNotNull('start_date')
                    ->where(function ($q) use ($sinceSql) {
                        $q->where('completion_date', '>=', $sinceSql)
                            ->orWhere(function ($b) use ($sinceSql) {
                                $b->where(function ($c) {
                                    $c->whereNull('completion_date')->orWhere('completion_date', '<', '1000-01-01');
                                })->where('updated_at', '>=', $sinceSql);
                            });
                    })
                    ->toBase()
                    ->get(['assign_to', 'start_date', 'completion_date', 'updated_at']);
            } catch (\Throwable $e) {
                continue;
            }

            foreach ($rows as $row) {
                try {
                    $start = \Carbon\Carbon::parse($row->start_date)->startOfDay();
                    $rawEnd = $row->completion_date;
                    $end = ($rawEnd && ! str_starts_with((string) $rawEnd, '0000'))
                        ? \Carbon\Carbon::parse($rawEnd)
                        : \Carbon\Carbon::parse($row->updated_at);
                    $end = $end->startOfDay();
                } catch (\Throwable $e) {
                    continue;
                }

                $day = $end->toDateString();
                if ($day < $from || $day > $to) {
                    continue;
                }

                $tat = abs($end->getTimestamp() - $start->getTimestamp()) / 86400;
                $emails = array_unique(array_filter(array_map(
                    fn ($part) => strtolower(trim($part)),
                    explode(',', (string) ($row->assign_to ?? ''))
                )));
                foreach ($emails as $email) {
                    if (! isset($buckets[$email])) {
                        $buckets[$email] = ['sum' => 0.0, 'count' => 0];
                    }
                    $buckets[$email]['sum'] += $tat;
                    $buckets[$email]['count']++;
                }
            }
        }

        $out = [];
        foreach ($buckets as $email => $bucket) {
            if ($bucket['count'] < 1) {
                continue;
            }
            $out[$email] = [
                'days' => round($bucket['sum'] / $bucket['count'], 1),
                'count' => $bucket['count'],
            ];
        }

        return $out;
    }

    /**
     * Save today's TAT and ETC P of every active member (hourly tasks:snapshot-metrics job). The first
     * run, or $backfillDays, also fills past TAT days from the completed tasks.
     *
     * @return array{tat: int, etc_p: int, backfilled: int}
     */
    public function snapshotTaskMetrics(int $backfillDays = 0): array
    {
        $history = app(\App\Services\Tasks\TaskMetricHistoryService::class);
        $emails = $this->activeTeamUsersQuery()->pluck('email', 'id')->all();

        if ($backfillDays <= 0 && $history->isEmpty('tat')) {
            $backfillDays = 90;
        }
        $backfilled = $backfillDays > 0 ? $history->backfillTat($emails, $backfillDays) : 0;

        $tatByEmail = $this->salaryTatByAssignee();
        $pendingByEmail = $history->pendingEtcMinutesByEmail();
        $tatByUser = [];
        $etcByUser = [];
        foreach ($emails as $userId => $email) {
            $tat = $tatByEmail[strtolower(trim((string) $email))] ?? null;
            if ($tat) {
                $tatByUser[(int) $userId] = ['value' => $tat['days'], 'samples' => $tat['count']];
            }
            $etcByUser[(int) $userId] = ['value' => (int) round(($pendingByEmail[trim((string) $email)] ?? 0) / 60)];
        }
        $history->store('tat', $tatByUser);
        $history->store('etc_p', $etcByUser);

        return ['tat' => count($tatByUser), 'etc_p' => count($etcByUser), 'backfilled' => $backfilled];
    }

    /**
     * Checklist flags per user for the /followup table (CL R&R, CL Mgr, CL Gen buttons):
     * designation, whether each checklist has data, and whether the viewer may open it.
     *
     * @return array<int, array{designation: string, has_rr: bool, has_clrr: bool, has_clmgr: bool, has_clgen: bool, can_manage: bool}>
     */
    public function checklistFlagsByUser(): array
    {
        $out = [];
        foreach ($this->getTaskSummaryMemberRows() as $row) {
            $id = (int) ($row['user_id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $out[$id] = [
                'designation' => trim((string) ($row['designation'] ?? '')),
                'has_rr' => ! empty($row['has_rr']),
                'has_clrr' => ! empty($row['has_clrr']),
                'has_clmgr' => ! empty($row['has_clmgr']),
                'has_clgen' => ! empty($row['has_clgen']),
                'can_manage' => (bool) ($row['can_manage'] ?? false),
            ];
        }

        return $out;
    }

    /**
     * Per–team-member task counts (assignee-based), matching Task Manager visibility for the viewer only.
     * Does not apply {@see Session::get('selected_user_name')} — Task Summary stays global within that visibility;
     * the /tasks page keeps its own session + UI filters.
     *
     * @return list<array{team_member: string, email: string, avatar: mixed, designation: mixed, task: int, assignor_task: int, overdue: int, a_task: int, a_task_h: int, need_approval: int, done: int, atc_l30_h: int, etc_l30_h: int}> assignor_task excludes tasks where assignor appears in assign_to (self-assigned). a_task_h is rounded total ETC hours for automated (is_automate_task) assignee tasks. atc_l30_h / etc_l30_h are last-30-days actual/estimated hours.
     */
    protected function getTaskSummaryMemberRows(): array
    {
        $tasksQuery = $this->taskManagerVisibilityQuery();

        $tasks = (clone $tasksQuery)->get(['id', 'assign_to', 'assignor', 'status', 'start_date', 'created_at', 'updated_at', 'completion_date', 'is_automate_task', 'is_missed', 'eta_time', 'etc_done', 'schedule_type', 'group']);

        // Missed is last 30 days vs days 31–60, keyed by start_date.
        // A deleted task counts as missed unless it was already Done
        // (same rule as /tasks/deleted). Live is_missed rows are included too.
        // etc_l30 / atc_l30 are minutes for work closed in the last 30 days:
        // live Done (completion_date, else updated_at) plus archived
        // deleted_tasks (deleted_at), same 30-day cutoff as TAT / /tasks L30 badges.
        $defaultCounts = [
            'task' => 0, 'overdue' => 0, 'a_task' => 0, 'a_task_h' => 0,
            'need_approval' => 0, 'assignor_task' => 0, 'done' => 0,
            'missed_l30' => 0, 'missed_p30' => 0,
            'etc_l30' => 0.0, 'atc_l30' => 0.0, 'etc_pending' => 0.0,
        ];

        $now = \Carbon\Carbon::now();
        $tatCutoff = $now->copy()->subDays(30);
        $missedLookback = $now->copy()->subDays(MissedPeriodMetrics::LOOKBACK_DAYS);

        $byEmail = [];
        foreach ($tasks as $task) {
            $assignorEmail = trim((string) ($task->assignor ?? ''));
            if ($assignorEmail !== '') {
                $assignToRaw = trim((string) ($task->assign_to ?? ''));
                $assignsToSelf = false;
                if ($assignToRaw !== '') {
                    foreach (array_map('trim', explode(',', $assignToRaw)) as $assigneeEmail) {
                        if ($assigneeEmail !== '' && strcasecmp($assigneeEmail, $assignorEmail) === 0) {
                            $assignsToSelf = true;
                            break;
                        }
                    }
                }
                if (!$assignsToSelf) {
                    if (!isset($byEmail[$assignorEmail])) {
                        $byEmail[$assignorEmail] = $defaultCounts;
                    }
                    $byEmail[$assignorEmail]['assignor_task']++;
                }

                // A Done task the assignor has not checked and deleted is overdue for the ASSIGNOR too
                // (skipped when the assignor is also an assignee: the assignee count below already has it).
                if (!$assignsToSelf && TaskBusinessTime::isDoneUncheckedOverdue(
                    $task->status ?? '',
                    $task->getRawOriginal('start_date') ?? $task->start_date,
                    $task->getRawOriginal('created_at') ?? $task->created_at,
                    $task->schedule_type ?? '',
                    ! empty($task->is_automate_task),
                    $task->group ?? null,
                    [$assignorEmail]
                )) {
                    if (!isset($byEmail[$assignorEmail])) {
                        $byEmail[$assignorEmail] = $defaultCounts;
                    }
                    $byEmail[$assignorEmail]['overdue']++;
                }
            }

            if (!$task->assign_to || trim((string) $task->assign_to) === '') {
                continue;
            }
            $emails = array_map('trim', explode(',', $task->assign_to));
            foreach ($emails as $email) {
                if ($email === '') {
                    continue;
                }
                if (!isset($byEmail[$email])) {
                    $byEmail[$email] = $defaultCounts;
                }
                $byEmail[$email]['task']++;
                if (($task->status ?? '') === 'Done') {
                    $byEmail[$email]['done']++;
                }
                if (($task->status ?? '') === 'Todo') {
                    $byEmail[$email]['a_task']++;
                }
                if (($task->status ?? '') === 'Need Approval') {
                    $byEmail[$email]['need_approval']++;
                }
                if (TaskBusinessTime::isTaskOverdue(
                    $task->status ?? '',
                    $task->getRawOriginal('start_date') ?? $task->start_date,
                    $task->getRawOriginal('created_at') ?? $task->created_at,
                    $task->schedule_type ?? '',
                    ! empty($task->is_automate_task),
                    $task->group ?? null,
                    [$email]
                )) {
                    $byEmail[$email]['overdue']++;
                }
                if (!empty($task->is_automate_task)) {
                    $byEmail[$email]['a_task_h'] += (float) ($task->eta_time ?? 0);
                }
                if (! in_array((string) ($task->status ?? ''), ['Done', 'Archived'], true)) {
                    $byEmail[$email]['etc_pending'] += (float) ($task->eta_time ?? 0);
                }

                // L30 ETC / ATC: live Done tasks closed in the last 30 days.
                if (($task->status ?? '') === 'Done') {
                    $closedRaw = $task->completion_date ?: $task->updated_at;
                    if (! empty($closedRaw)) {
                        try {
                            $closed = \Carbon\Carbon::parse($closedRaw);
                            if ($closed->greaterThanOrEqualTo($tatCutoff)) {
                                $byEmail[$email]['etc_l30'] += (float) ($task->eta_time ?? 0);
                                $byEmail[$email]['atc_l30'] += (float) ($task->etc_done ?? 0);
                            }
                        } catch (\Throwable $e) {
                            // Malformed timestamp — skip this row's L30 time.
                        }
                    }
                }

                // Live is_missed (rare after nightly expire) — last 30 vs prior 30.
                if (! empty($task->is_missed) && ! AutomatedTaskSundayRule::isSundayOffTask($task->start_date, $task->assign_to ?? $email)) {
                    $this->addMissedPeriodCount($byEmail, $defaultCounts, $email, $task->start_date, $now);
                }
            }
        }

        $this->addArchivedMissedPeriodCounts($byEmail, $defaultCounts, $missedLookback, $now);
        $this->addArchivedEtcAtcLast30($byEmail, $defaultCounts, $tatCutoff);
        $yDoneByEmail = $this->yesterdayDoneCountsByEmail();

        $members = $this->activeTeamUsersQuery()
            ->orderBy('name')
            ->get(array_merge(
                ['id', 'name', 'email', 'avatar', 'designation', 'org_level'],
                Schema::hasColumn('users', 'shift_end') ? ['shift_start', 'shift_end'] : []
            ));

        $scoresByUser = $this->bulkComputeCLScores(
            $members->pluck('id')->all(),
            $members->pluck('designation')->filter()->unique()->values()->all()
        );

        // Pre-compute who the current viewer is allowed to mutate (their tagged
        // juniors, plus rule-based members). Pulled in one query to avoid an
        // N+1 over canManageRow() per row.
        $viewerForPerm = Auth::user();
        $viewerIsFullAccess = $this->canEditOrgTags($viewerForPerm);
        $viewerIsManager = $viewerForPerm
            && strtolower((string) ($viewerForPerm->org_level ?? '')) === 'mgr';
        $viewerJuniorIds = [];
        if ($viewerIsManager) {
            $viewerJuniorIds = array_flip(
                ManagerJunior::where('manager_user_id', $viewerForPerm->id)
                    ->pluck('junior_user_id')
                    ->map(fn ($v) => (int) $v)
                    ->all()
            );
        }

        $attHoursByUser = $this->getTaskSummaryAttendanceHours($members->pluck('id')->all());
        $chatDotsByUser = ChatWorkspace::dotCountsByUser($members->pluck('id')->all());
        $annUnseenByUser = Announcement::unseenCountsByUser($members->pluck('id')->all());
        $yTimeByUser = $this->yesterdayActiveSecondsByUser(
            $members->pluck('id')->all(),
            $this->yesterdayDoneWindow()['date']
        );
        $historyEnd = \Carbon\Carbon::today('America/Los_Angeles')->subDay();
        // Two extra days so the 30-day input window is still covered when it ends on Saturday (Mondays).
        $activeByUserDay = $this->activeSecondsByUserDay($members, $historyEnd->copy()->subDays(31), $historyEnd);
        $inputByUser = $this->averageDailyInputByUser(
            $members->pluck('id')->all(),
            $this->yesterdayDoneWindow()['date'],
            $activeByUserDay
        );

        $kpiByUser = TeamMemberKpi::query()
            ->whereIn('user_id', $members->pluck('id'))
            ->get()
            ->keyBy('user_id');

        $incentiveStats = UserIncentive::query()
            ->whereIn('user_id', $members->pluck('id'))
            ->where('is_active', true)
            ->selectRaw('user_id, COUNT(*) as incentive_count, COALESCE(SUM(amount), 0) as incentive_amount')
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id');

        $soiCounts = [];
        if (Schema::hasTable('scope_of_improvements') && $members->isNotEmpty()) {
            $soiCounts = ScopeOfImprovement::query()
                ->whereIn('user_id', $members->pluck('id'))
                ->selectRaw('user_id, COUNT(*) as soi_count')
                ->groupBy('user_id')
                ->pluck('soi_count', 'user_id')
                ->all();
        }

        $incentiveCutoffAlerts = [];
        if (Schema::hasColumn('user_incentives', 'additional_condition') && $members->isNotEmpty()) {
            $today = TaskBusinessTime::incentiveToday()->startOfDay();
            $alertFrom = $today->copy()->addDay();
            UserIncentive::query()
                ->whereIn('user_id', $members->pluck('id'))
                ->where('is_active', true)
                ->whereNotNull('additional_condition')
                ->where('additional_condition', '!=', '')
                ->get(['user_id', 'additional_condition'])
                ->each(function ($row) use (&$incentiveCutoffAlerts, $alertFrom) {
                    try {
                        $cutoff = \Carbon\Carbon::parse($row->additional_condition)->startOfDay();
                    } catch (\Throwable $e) {
                        return;
                    }
                    if ($cutoff->lte($alertFrom)) {
                        $incentiveCutoffAlerts[(int) $row->user_id] = true;
                    }
                });
        }

        $darMetricsByUser = [];
        if ($members->isNotEmpty()) {
            $darMetricsByUser = DarL30Metrics::forUserIds($members->pluck('id')->all());
        }

        // Same TAT as the Salary tab: calendar days, start → done, last 30 days,
        // live Done tasks plus archived ones.
        $tatByEmail = $this->salaryTatByAssignee();

        $rows = [];
        foreach ($members as $member) {
            $email = $member->email;
            $counts = $byEmail[$email] ?? $defaultCounts;
            
            $attMetrics = AttL30Metrics::forHours((float) ($attHoursByUser[(int) $member->id] ?? 0));
            $l30Hours = $attMetrics['att_l30_hours'];

            $tat = $tatByEmail[strtolower(trim((string) $email))] ?? null;
            $tatCount = (int) ($tat['count'] ?? 0);
            $tatAvgDays = $tat['days'] ?? null;

            // Resolve can_manage in PHP using the prefetched index, so a 50-
            // row table doesn't issue 50 extra junior lookups.
            $canManage = false;
            if ($viewerIsFullAccess) {
                $canManage = true;
            } elseif ($viewerForPerm && (int) $viewerForPerm->id === (int) $member->id) {
                $canManage = true; // Own row.
            } elseif ($viewerIsManager) {
                $memberLevel = strtolower((string) ($member->org_level ?? ''));
                $canManage = $memberLevel === 'exec' || $memberLevel === ''
                    || isset($viewerJuniorIds[(int) $member->id]);
            }

            $kpiRecord = $kpiByUser->get($member->id);
            $kpiFields = [
                'kpi_1' => null, 'kpi_1_label' => null,
                'kpi_2' => null, 'kpi_2_label' => null,
                'kpi_3' => null, 'kpi_3_label' => null,
                'kpi_4' => null, 'kpi_4_label' => null,
                'kpi_5' => null, 'kpi_5_label' => null,
                'kpi_count' => 0,
            ];
            if ($kpiRecord) {
                foreach (BadgeDataCatalog::resolveAssignments($kpiRecord) as $assignment) {
                    $slot = (int) $assignment['slot'];
                    $kpiFields['kpi_'.$slot] = $assignment['value_display'];
                    $kpiFields['kpi_'.$slot.'_label'] = $assignment['label'];
                    $kpiFields['kpi_count']++;
                }
            }

            $darMetrics = $darMetricsByUser[(int) $member->id] ?? DarL30Metrics::forUser([], null, []);

            $rows[] = array_merge([
                'user_id' => $member->id,
                'team_member' => $member->name,
                'email' => $email,
                'avatar' => $member->avatar,
                'designation' => $member->designation,
                'org_level' => $member->org_level,
                'shift_start' => $member->shift_start ?? null,
                'shift_end' => $member->shift_end ?? null,
                'task' => $counts['task'],
                'l30_hrs' => $l30Hours,
                'att_l30_target' => $attMetrics['att_l30_target'],
                'att_l30_pct' => $attMetrics['att_l30_pct'],
                'att_l30_band' => $attMetrics['att_l30_band'],
                'chat_red' => (int) ($chatDotsByUser[(int) $member->id]['red'] ?? 0),
                'chat_yellow' => (int) ($chatDotsByUser[(int) $member->id]['yellow'] ?? 0),
                'ann_unseen' => (int) ($annUnseenByUser[(int) $member->id] ?? 0),
                'assignor_task' => $counts['assignor_task'],
                'overdue' => $counts['overdue'],
                'dar_l30_count' => $darMetrics['dar_l30_count'],
                'dar_l30_target' => $darMetrics['dar_l30_target'],
                'dar_l30_pct' => $darMetrics['dar_l30_pct'],
                'dar_l30_band' => $darMetrics['dar_l30_band'],
                'dar_l30_series' => $darMetrics['dar_l30_series'],
                'tat_l30_days' => $tatAvgDays,
                'tat_l30_count' => $tatCount,
                'atc_l30_min' => (int) round($counts['atc_l30']),
                'etc_l30_min' => (int) round($counts['etc_l30']),
                'atc_l30_h' => (int) round($counts['atc_l30'] / 60),
                'etc_l30_h' => (int) round($counts['etc_l30'] / 60),
                'etc_pending_min' => (int) round($counts['etc_pending']),
                'etc_pending_h' => (int) round($counts['etc_pending'] / 60),
                'missed_l30' => (int) $counts['missed_l30'],
                'missed_p30' => (int) $counts['missed_p30'],
                'score_clrr' => (int) ($scoresByUser[$member->id]['clrr'] ?? 0),
                'score_clmgr' => (int) ($scoresByUser[$member->id]['clmgr'] ?? 0),
                'score_clgen' => (int) ($scoresByUser[$member->id]['clgen'] ?? 0),
                'has_rr' => (bool) ($scoresByUser[$member->id]['has_rr'] ?? false),
                'has_clrr' => (bool) ($scoresByUser[$member->id]['has_clrr'] ?? false),
                'has_clmgr' => (bool) ($scoresByUser[$member->id]['has_clmgr'] ?? false),
                'has_clgen' => (bool) ($scoresByUser[$member->id]['has_clgen'] ?? false),
                'can_manage' => $canManage,
                'a_task' => $counts['a_task'],
                'a_task_h' => (int) round($counts['a_task_h'] / 60),
                'need_approval' => $counts['need_approval'],
                'done' => $counts['done'],
                'y_time_seconds' => (int) ($yTimeByUser[(int) $member->id] ?? 0),
                'has_time_history' => ($yTimeByUser[(int) $member->id] ?? 0) > 0
                    || array_filter($activeByUserDay[(int) $member->id] ?? []) !== []
                    || ($inputByUser[(int) $member->id]['days'] ?? 0) > 0,
                'avg_clicks' => (int) ($inputByUser[(int) $member->id]['clicks'] ?? 0),
                'clicks_per_min' => $inputByUser[(int) $member->id]['clicks_per_min'] ?? null,
                'avg_keys' => (int) ($inputByUser[(int) $member->id]['keys'] ?? 0),
                'input_days' => (int) ($inputByUser[(int) $member->id]['days'] ?? 0),
                'input_tracked' => (bool) ($inputByUser[(int) $member->id]['tracked'] ?? false),
                'y_done' => (int) ($yDoneByEmail[strtolower((string) $email)] ?? 0),
            ], $kpiFields, [
                'soi_count' => (int) ($soiCounts[$member->id] ?? 0),
                'incentive_count' => (int) (optional($incentiveStats->get($member->id))->incentive_count ?? 0),
                'incentive_amount' => (float) (optional($incentiveStats->get($member->id))->incentive_amount ?? 0),
                'incentive_cutoff_alert' => ! empty($incentiveCutoffAlerts[$member->id]),
            ]);
        }

        usort($rows, function (array $a, array $b): int {
            $ta = (int) ($a['task'] ?? 0);
            $tb = (int) ($b['task'] ?? 0);
            if ($ta !== $tb) {
                return $tb <=> $ta;
            }

            return strcasecmp((string) ($a['team_member'] ?? ''), (string) ($b['team_member'] ?? ''));
        });

        return $rows;
    }

    /**
     * Count one missed task into last 30 days or days 31–60 for an assignee email.
     *
     * @param  array<string, array<string, mixed>>  $byEmail
     * @param  array<string, mixed>  $defaultCounts
     */
    protected function addMissedPeriodCount(array &$byEmail, array $defaultCounts, string $email, mixed $when, \Carbon\Carbon $now): void
    {
        $email = trim($email);
        $bucket = MissedPeriodMetrics::bucket($when, $now);
        if ($email === '' || $bucket === null) {
            return;
        }
        if (! isset($byEmail[$email])) {
            $byEmail[$email] = $defaultCounts;
        }
        $key = $bucket === 'p30' ? 'missed_p30' : 'missed_l30';
        $byEmail[$email][$key]++;
    }

    /**
     * Deleted unfinished tasks whose start_date is in the last 60 days.
     * Split into last 30 days vs days 31–60. Older tasks are ignored even
     * if they were deleted recently.
     *
     * @param  array<string, array<string, mixed>>  $byEmail
     * @param  array<string, mixed>  $defaultCounts
     */
    protected function addArchivedMissedPeriodCounts(array &$byEmail, array $defaultCounts, \Carbon\Carbon $lookback, \Carbon\Carbon $now): void
    {
        if (! Schema::hasTable('deleted_tasks')) {
            return;
        }

        $archived = DeletedTask::query()
            ->where(function ($q) use ($lookback) {
                $q->where('start_date', '>=', $lookback)
                    ->orWhere(function ($q2) use ($lookback) {
                        $q2->where(function ($q3) {
                            $q3->whereNull('start_date')
                                ->orWhere('start_date', '');
                        })->where('deleted_at', '>=', $lookback);
                    });
            })
            ->where(function ($q) {
                $q->where('is_missed', 1)
                    ->orWhereNull('status')
                    ->orWhere('status', '')
                    ->orWhere('status', '!=', 'Done');
            })
            ->get(['assign_to', 'deleted_at', 'start_date']);

        foreach ($archived as $row) {
            $when = $row->start_date ?: $row->deleted_at;
            $assignTo = trim((string) ($row->assign_to ?? ''));
            if ($assignTo === '' || AutomatedTaskSundayRule::isSundayOffTask($row->start_date, $assignTo)) {
                continue;
            }
            foreach (array_map('trim', explode(',', $assignTo)) as $email) {
                $this->addMissedPeriodCount($byEmail, $defaultCounts, $email, $when, $now);
            }
        }
    }

    /**
     * Sum ETC (eta_time) and ATC (etc_done) minutes from deleted_tasks
     * archived in the last 30 days, credited to each assignee email.
     * Matches the /tasks ETC L30 D / ATC L30 badges (deleted_at window).
     *
     * @param  array<string, array<string, mixed>>  $byEmail
     * @param  array<string, mixed>  $defaultCounts
     */
    protected function addArchivedEtcAtcLast30(array &$byEmail, array $defaultCounts, \Carbon\Carbon $cutoff): void
    {
        if (! Schema::hasTable('deleted_tasks')) {
            return;
        }

        $archived = DeletedTask::query()
            ->where('deleted_at', '>=', $cutoff)
            ->get(['assign_to', 'eta_time', 'etc_done']);

        foreach ($archived as $row) {
            $assignTo = trim((string) ($row->assign_to ?? ''));
            if ($assignTo === '') {
                continue;
            }
            $etc = (float) ($row->eta_time ?? 0);
            $atc = (float) ($row->etc_done ?? 0);
            if ($etc == 0.0 && $atc == 0.0) {
                continue;
            }
            foreach (array_map('trim', explode(',', $assignTo)) as $email) {
                $email = trim($email);
                if ($email === '') {
                    continue;
                }
                if (! isset($byEmail[$email])) {
                    $byEmail[$email] = $defaultCounts;
                }
                $byEmail[$email]['etc_l30'] += $etc;
                $byEmail[$email]['atc_l30'] += $atc;
            }
        }
    }

    /**
     * Last-30-days active work hours (in-app attendance, then Team Logger for Shobha / Mariya).
     * Wall-clock / idle sessions are ignored so L30 cannot inflate past 300.
     *
     * @param  array<int, int|string>  $userIds
     * @return array<int, float>
     */
    protected function getTaskSummaryAttendanceHours(array $userIds): array
    {
        $userIds = array_values(array_filter(array_map('intval', $userIds)));
        if ($userIds === []) {
            return [];
        }

        $tz = \App\Services\Attendance\AttendanceTimelineService::defaultTimezone();
        $today = now()->timezone($tz)->startOfDay();
        $fromDate = $today->copy()->subDays(AttL30Metrics::WINDOW_DAYS - 1)->toDateString();
        $toDate = $today->toDateString();
        $hours = [];

        // Rolling last-30-days window (today + previous 29 days), never the calendar month.
        // Daily summaries are only written when a day is analysed, so older days can be
        // missing there. Every day therefore takes the larger of its summary and the hours
        // rebuilt from that day's attendance sessions; a missing summary no longer drops
        // the day from the 30-day total.
        $dayHours = []; // [user_id][Y-m-d] => hours

        if (Schema::hasTable('attendance_daily_summaries')) {
            AttendanceDailySummary::query()
                ->whereIn('user_id', $userIds)
                ->whereBetween('work_date', [$fromDate, $toDate])
                ->get(['user_id', 'work_date', 'total_work_seconds', 'active_seconds'])
                ->each(function ($row) use (&$dayHours) {
                    $day = optional($row->work_date)->format('Y-m-d') ?: (string) $row->work_date;
                    $h = AttL30Metrics::dayHoursFromSeconds(
                        (int) ($row->active_seconds ?? 0),
                        (int) ($row->total_work_seconds ?? 0)
                    );
                    $uid = (int) $row->user_id;
                    $dayHours[$uid][$day] = max($dayHours[$uid][$day] ?? 0, $h);
                });
        }

        if (Schema::hasTable('attendance_sessions')) {
            foreach (AttendanceSessionDaySplit::activeSecondsByUserDay($userIds, $fromDate, $toDate) as $uid => $days) {
                foreach ($days as $day => $seconds) {
                    $h = AttL30Metrics::dayHoursFromSeconds((int) $seconds);
                    $dayHours[$uid][$day] = max($dayHours[$uid][$day] ?? 0, $h);
                }
            }
        }

        foreach ($dayHours as $uid => $days) {
            $hours[(int) $uid] = array_sum($days);
        }

        $this->applyTeamLoggerHoursFallback($userIds, $hours, $fromDate, $toDate);

        foreach ($hours as $uid => $value) {
            $hours[(int) $uid] = AttL30Metrics::clampWindowHours((float) $value);
        }

        return $hours;
    }

    /**
     * Last-30-days Team Logger hours for Shobha and Mariya only.
     *
     * @param  array<int, int>  $userIds
     * @param  array<int, float>  $hours
     */
    protected function applyTeamLoggerHoursFallback(array $userIds, array &$hours, string $fromDate, string $toDate): void
    {
        $users = User::query()
            ->whereIn('id', $userIds)
            ->get(['id', 'name', 'email'])
            ->filter(fn (User $user) => AttL30Metrics::usesTeamLogger($user->name, $user->email))
            ->values();
        if ($users->isEmpty()) {
            return;
        }
        $mapper = new TeamSalaryCalculator();
        $byEmail = [];

        // Team Logger work-day rolls at 12:00 IST (see TeamLoggerService).
        $ist = now('Asia/Kolkata');
        $tlDay = $ist->hour < 12
            ? $ist->copy()->subDay()->toDateString()
            : $ist->toDateString();

        if (Schema::hasTable('team_logger_daily_hours')) {
            TeamLoggerDailyHours::query()
                ->whereBetween('work_date', [$fromDate, $toDate])
                ->selectRaw('employee_email, SUM(COALESCE(productive_hours, active_hours, 0)) as hours')
                ->groupBy('employee_email')
                ->get()
                ->each(function ($row) use (&$byEmail) {
                    $email = strtolower(trim((string) $row->employee_email));
                    if ($email !== '') {
                        $byEmail[$email] = max($byEmail[$email] ?? 0, (float) $row->hours);
                    }
                });
        }

        try {
            $api = (new TeamLoggerService())->fetchByDay($tlDay, true);
            foreach ($api as $email => $row) {
                $key = strtolower(trim((string) $email));
                if ($key === '') {
                    continue;
                }
                $byEmail[$key] = max($byEmail[$key] ?? 0, (float) ($row['hours'] ?? 0));
            }
        } catch (\Throwable $e) {
            \Log::error('Task summary TeamLogger today fallback failed: '.$e->getMessage());
        }

        foreach ($users as $user) {
            $appEmail = strtolower(trim((string) $user->email));
            $tlEmail = strtolower($mapper->teamLoggerEmail((string) $user->email));
            $found = $byEmail[$tlEmail] ?? $byEmail[$appEmail] ?? 0;
            if ($found <= 0 && (
                str_contains($appEmail, 'shobha')
                || str_contains(strtolower((string) $user->name), 'shobha')
            )) {
                foreach ($byEmail as $key => $value) {
                    if ($value > 0 && str_contains($key, 'shobha')) {
                        $found = $value;
                        break;
                    }
                }
            }
            if ($found > 0) {
                $hours[(int) $user->id] = $found;
            }
        }
    }

    /**
     * Compute the three CL scores (CL R&R / CL Mgr / CL Gen own%) for a
     * batch of users in a few bulk queries instead of per-row N+1 lookups.
     *
     * @param  array<int>     $userIds
     * @param  array<string>  $designations
     * @return array<int, array{clrr:int, clmgr:int, clgen:int, has_rr:bool, has_clrr:bool, has_clmgr:bool, has_clgen:bool}>
     */
    protected function bulkComputeCLScores(array $userIds, array $designations): array
    {
        $out = [];
        foreach ($userIds as $uid) {
            $out[(int) $uid] = [
                'clrr' => 0,
                'clmgr' => 0,
                'clgen' => 0,
                'has_rr' => false,
                'has_clrr' => false,
                'has_clmgr' => false,
                'has_clgen' => false,
            ];
        }
        if (empty($userIds)) {
            return $out;
        }

        // ---------------------- CL Gen (global) ---------------------------
        $genItems = GeneralChecklistItem::get(['id', 'weightage']);
        $hasClgen = $genItems->isNotEmpty();
        foreach ($userIds as $uid) {
            $out[(int) $uid]['has_clgen'] = $hasClgen;
        }
        if ($genItems->isNotEmpty()) {
            $genWeightById = $genItems->mapWithKeys(fn ($i) => [(int) $i->id => max(1, (int) $i->weightage)]);
            $genTotal = $genWeightById->sum();
            if ($genTotal > 0) {
                $genProgress = UserGeneralChecklistProgress::query()
                    ->whereIn('user_id', $userIds)
                    ->where('checked', true)
                    ->whereIn('general_checklist_item_id', $genWeightById->keys())
                    ->get(['user_id', 'general_checklist_item_id']);
                $genEarnedByUser = [];
                foreach ($genProgress as $p) {
                    $uid = (int) $p->user_id;
                    $iid = (int) $p->general_checklist_item_id;
                    $genEarnedByUser[$uid] = ($genEarnedByUser[$uid] ?? 0) + ($genWeightById[$iid] ?? 0);
                }
                foreach ($userIds as $uid) {
                    $earned = $genEarnedByUser[(int) $uid] ?? 0;
                    $out[(int) $uid]['clgen'] = (int) round(($earned / $genTotal) * 100);
                }
            }
        }

        // ---------------------- CL R&R (per designation) ------------------
        $designationVariants = [];
        foreach ($designations as $designation) {
            foreach (DesignationKey::variants((string) $designation) as $variant) {
                $designationVariants[$variant] = $variant;
            }
        }
        $rrItemIdsByDesignation = DesignationRrItem::query()
            ->whereIn('designation', array_values($designationVariants))
            ->get(['id', 'designation'])
            ->groupBy(fn ($row) => DesignationKey::canonical((string) $row->designation))
            ->map(fn ($coll) => $coll->pluck('id')->all());

        // All checkpoints under those items.
        $allRrItemIds = $rrItemIdsByDesignation->flatten()->unique()->values();
        $rrCheckpoints = $allRrItemIds->isEmpty()
            ? collect()
            : DesignationRrCheckpoint::query()
                ->whereIn('designation_rr_item_id', $allRrItemIds)
                ->get(['id', 'designation_rr_item_id', 'weightage']);
        $rrCheckpointWeightById = $rrCheckpoints->mapWithKeys(fn ($c) => [(int) $c->id => max(1, (int) $c->weightage)]);
        $rrCheckpointsByItem = $rrCheckpoints->groupBy('designation_rr_item_id');

        // Total weight per designation = sum of all checkpoint weights under its items.
        $rrTotalByDesignation = [];
        foreach ($rrItemIdsByDesignation as $des => $itemIds) {
            $sum = 0;
            foreach ($itemIds as $iid) {
                foreach (($rrCheckpointsByItem[$iid] ?? []) as $cp) {
                    $sum += max(1, (int) $cp->weightage);
                }
            }
            $rrTotalByDesignation[$des] = $sum;
        }

        $rrProgress = $rrCheckpointWeightById->isEmpty()
            ? collect()
            : UserRrCheckpointProgress::query()
                ->whereIn('user_id', $userIds)
                ->where('checked', true)
                ->whereIn('designation_rr_checkpoint_id', $rrCheckpointWeightById->keys())
                ->get(['user_id', 'designation_rr_checkpoint_id']);

        $rrEarnedByUser = [];
        foreach ($rrProgress as $p) {
            $uid = (int) $p->user_id;
            $cid = (int) $p->designation_rr_checkpoint_id;
            $rrEarnedByUser[$uid] = ($rrEarnedByUser[$uid] ?? 0) + ($rrCheckpointWeightById[$cid] ?? 0);
        }

        // ---------------------- CL Mgr (own % per designation) ------------
        $mgrCheckpoints = DesignationMgrCheckpoint::query()
            ->whereIn('designation', array_values($designationVariants))
            ->get(['id', 'designation', 'weightage']);
        $mgrWeightById = $mgrCheckpoints->mapWithKeys(fn ($c) => [(int) $c->id => max(1, (int) $c->weightage)]);
        $mgrTotalByDesignation = $mgrCheckpoints->groupBy(fn ($row) => DesignationKey::canonical((string) $row->designation))->map(function ($coll) {
            return $coll->sum(fn ($c) => max(1, (int) $c->weightage));
        });

        $mgrProgress = $mgrWeightById->isEmpty()
            ? collect()
            : UserMgrCheckpointProgress::query()
                ->whereIn('user_id', $userIds)
                ->where('checked', true)
                ->whereIn('designation_mgr_checkpoint_id', $mgrWeightById->keys())
                ->get(['user_id', 'designation_mgr_checkpoint_id']);

        $mgrEarnedByUser = [];
        foreach ($mgrProgress as $p) {
            $uid = (int) $p->user_id;
            $cid = (int) $p->designation_mgr_checkpoint_id;
            $mgrEarnedByUser[$uid] = ($mgrEarnedByUser[$uid] ?? 0) + ($mgrWeightById[$cid] ?? 0);
        }

        // ---------------------- Assemble per-user CL R&R + CL Mgr ---------
        // Need each user's designation for the denominator lookup.
        $userDesignations = User::query()
            ->whereIn('id', $userIds)
            ->pluck('designation', 'id');

        foreach ($userIds as $uid) {
            $uid = (int) $uid;
            $des = DesignationKey::canonical((string) ($userDesignations[$uid] ?? ''));

            // CL R&R — "has data" matches the modal empty states (items / checkpoints exist).
            $rrItemIds = $des !== '' ? ($rrItemIdsByDesignation[$des] ?? []) : [];
            $out[$uid]['has_rr'] = ! empty($rrItemIds);
            $rrTotal = (int) ($rrTotalByDesignation[$des] ?? 0);
            $out[$uid]['has_clrr'] = $rrTotal > 0;
            if ($rrTotal > 0) {
                $earned = (int) ($rrEarnedByUser[$uid] ?? 0);
                $out[$uid]['clrr'] = (int) round(($earned / $rrTotal) * 100);
            }

            // CL Mgr (own %; the combined-with-juniors number lives in the modal).
            $mgrTotal = (int) ($mgrTotalByDesignation[$des] ?? 0);
            $out[$uid]['has_clmgr'] = $mgrTotal > 0;
            if ($mgrTotal > 0) {
                $earned = (int) ($mgrEarnedByUser[$uid] ?? 0);
                $out[$uid]['clmgr'] = (int) round(($earned / $mgrTotal) * 100);
            }
        }

        return $out;
    }

    /**
     * Dashboard / summary headline stats: one row per task, same definitions as {@see index()} stats
     * (without session selected_user — matches /tasks when no user filter is selected).
     *
     * @return array{total_tasks: int, assigned_members: int, pending: int, overdue: int, approval_pending: int, done: int}
     */
    protected function getTaskDashboardAggregates(): array
    {
        $q = $this->taskManagerVisibilityQuery();

        $overdueQuery = $this->whereOverdueByBusinessTid(clone $q)
            ->where('status', '!=', 'Archived');

        $activeEmailSet = array_flip(
            $this->activeTeamUsersQuery()->pluck('email')->filter()->all()
        );
        $assignedMembers = (clone $q)
            ->whereNotNull('assign_to')
            ->where('assign_to', '!=', '')
            ->pluck('assign_to')
            ->flatMap(function ($assignTo) {
                return array_map('trim', explode(',', $assignTo));
            })
            ->filter()
            ->unique()
            ->filter(function ($email) use ($activeEmailSet) {
                return isset($activeEmailSet[$email]);
            })
            ->count();

        return [
            'total_tasks' => (clone $q)->count(),
            'assigned_members' => $assignedMembers,
            'pending' => (clone $q)->where('status', 'Todo')->count(),
            'overdue' => $overdueQuery->count(),
            'approval_pending' => (clone $q)->where('status', 'Need Approval')->count(),
            'done' => (clone $q)->where('status', 'Done')->count(),
        ];
    }

    /**
     * Headline task counts for dashboard blades outside {@see homeDashboard()} (e.g. channel master).
     */
    public function sharedTaskDashboardAggregates(): array
    {
        return $this->getTaskDashboardAggregates();
    }

    /**
     * Main dashboard (home) with task overview stats.
     */
    public function homeDashboard(): View
    {
        try {
            $taskDashboardStats = \Illuminate\Support\Facades\Cache::remember(
                'home.task_dashboard_aggregates',
                now()->addSeconds(90),
                fn () => $this->getTaskDashboardAggregates()
            );
        } catch (\Throwable $e) {
            $taskDashboardStats = $this->getTaskDashboardAggregates();
        }

        $user = Auth::user();
        $dashCanCustomize = $user && in_array(
            strtolower(trim((string) $user->email)),
            array_map('strtolower', config('dashboard_customize.editor_emails', [])),
            true
        );
        $dashPref = ['hidden_items' => [], 'custom_links' => [], 'custom_kpis' => []];
        $dashCustomKpis = [];
        try {
            if ($user) {
                $dashPref = \App\Models\UserDashboardPreference::forUser((int) $user->id)->asPayload();
                $dashCustomKpis = \App\Http\Controllers\DashboardPreferenceController::resolveCustomKpis($dashPref['custom_kpis'] ?? []);
            }
        } catch (\Throwable $e) {
            // Prefer empty prefs over breaking the home dashboard.
            report($e);
        }

        return view('index', compact('taskDashboardStats', 'dashCanCustomize', 'dashPref', 'dashCustomKpis'));
    }

    /**
     * Task summary page (same data as {@see getTaskSummaryMemberRows()}).
     *
     * The accounts in {@see \App\Support\TaskSummaryAccess} see the page, with rows as per
     * {@see getTaskSummaryVisibleUserIds()}. Everyone else may only open their own row
     * (?user_id=<own id>, linked from the floating PFMS icon).
     */
    public function taskSummary()
    {
        $viewer = Auth::user();
        $fullAccess = \App\Support\TaskSummaryAccess::allows($viewer);
        abort_unless($fullAccess || (int) request()->query('user_id', 0) === (int) $viewer->id, 403);

        $visibleIds = $this->getTaskSummaryVisibleUserIds($viewer);

        $rows = $this->getTaskSummaryMemberRows();

        // Live status dot: the same Working / Idle / On break / Absent that Team Monitoring shows.
        $liveByUser = app(\App\Services\Attendance\AttendanceSummaryService::class)
            ->liveStatusForUsers(array_column($rows, 'user_id'));
        foreach ($rows as &$liveRow) {
            $live = $liveByUser[(int) ($liveRow['user_id'] ?? 0)] ?? null;
            $liveRow['live_status'] = $live['status'] ?? 'absent';
            $liveRow['live_label'] = $live['label'] ?? 'Absent';
        }
        unset($liveRow);

        // O-Due arrow: compare with each member's last snapshot from an earlier day.
        $overduePrev = app(\App\Services\Tasks\TaskOverdueHistoryService::class)->previousDayByUser();
        foreach ($rows as &$overdueRow) {
            $prev = $overduePrev[(int) ($overdueRow['user_id'] ?? 0)] ?? null;
            $overdueRow['overdue_prev'] = $prev['value'] ?? null;
            $overdueRow['overdue_prev_date'] = $prev['date'] ?? null;
        }
        unset($overdueRow);

        // O-Due history: record today's counts. Only when this viewer sees every task, so the stored
        // numbers are complete (the hourly tasks:snapshot-overdue job covers every other case).
        if (\App\Support\SuperAdminAccess::isTaskAdmin($viewer) && \Illuminate\Support\Facades\Cache::add('task_overdue_history_page_snapshot', 1, now()->addMinutes(10))) {
            $overdueByUser = [];
            foreach ($rows as $r) {
                $overdueByUser[(int) ($r['user_id'] ?? 0)] = (int) ($r['overdue'] ?? 0);
            }
            unset($overdueByUser[0]);
            app(\App\Services\Tasks\TaskOverdueHistoryService::class)->store($overdueByUser);
        }

        // TAT and ETC P history: same idea, today's values per member.
        if (\App\Support\SuperAdminAccess::isTaskAdmin($viewer) && \Illuminate\Support\Facades\Cache::add('task_metric_history_page_snapshot', 1, now()->addMinutes(10))) {
            $tatByUser = [];
            $etcByUser = [];
            foreach ($rows as $r) {
                $userId = (int) ($r['user_id'] ?? 0);
                if ($userId <= 0) {
                    continue;
                }
                if (($r['tat_l30_days'] ?? null) !== null) {
                    $tatByUser[$userId] = ['value' => $r['tat_l30_days'], 'samples' => (int) ($r['tat_l30_count'] ?? 0)];
                }
                $etcByUser[$userId] = ['value' => (int) ($r['etc_pending_h'] ?? 0)];
            }
            $metricHistory = app(\App\Services\Tasks\TaskMetricHistoryService::class);
            $metricHistory->store('tat', $tatByUser);
            $metricHistory->store('etc_p', $etcByUser);
        }

        if ($visibleIds !== null) {
            $allowed = array_flip($visibleIds);
            $rows = array_values(array_filter($rows, function (array $r) use ($allowed) {
                return isset($allowed[(int) ($r['user_id'] ?? 0)]);
            }));
        }

        $focusUserId = (int) request()->query('user_id', 0);
        if ($focusUserId > 0) {
            $rows = array_values(array_filter($rows, function (array $r) use ($focusUserId) {
                return (int) ($r['user_id'] ?? 0) === $focusUserId;
            }));
        }

        $taskDashboardStats = $this->getTaskDashboardAggregates();

        $visibility = $fullAccess
            ? $this->describeTaskSummaryVisibility($viewer, $visibleIds, count($rows))
            : ['scope' => 'self', 'label' => 'Showing only your own row.', 'role_label' => 'Personal', 'viewer' => $viewer->name, 'shown' => count($rows)];
        $canEditTags = $this->canEditOrgTags($viewer);

        // Permission flags consumed by the Role-column dropdown — see
        // canChangeOrgLevelOf() for the full rule.
        $orgLevelControl = [
            'can_edit_any' => $canEditTags, // admin / director / shobha
            'is_manager' => strtolower((string) ($viewer->org_level ?? '')) === 'mgr',
        ];

        $canEditIncentives = $this->canEditIncentives($viewer);
        $canViewAllIncentives = $this->canViewAllIncentives($viewer);
        $designationOptions = $this->taskSummaryDesignationOptions();
        $yWindow = $this->yesterdayDoneWindow();
        $yDoneTotal = array_sum(array_map(fn (array $r) => (int) ($r['y_done'] ?? 0), $rows));
        $yDoneDate = $yWindow['label'];

        // The "-" column works like /followup and shares its saved choices.
        $minimizeFrequencies = FollowupController::FREQUENCIES;
        $minimizedMembers = Schema::hasTable('followup_minimized')
            ? DB::table('followup_minimized')
                ->where('user_id', Auth::id())
                ->where('hidden_until', '>', now())
                ->pluck('frequency', 'member_id')
                ->all()
            : [];

        return view(
            'tasks.task-summary',
            compact('rows', 'taskDashboardStats', 'visibility', 'canEditTags', 'orgLevelControl', 'canEditIncentives', 'canViewAllIncentives', 'designationOptions', 'yDoneTotal', 'yDoneDate', 'minimizeFrequencies', 'minimizedMembers')
        );
    }

    /**
     * Who is allowed to edit org tags from the Task Summary "Role" column?
     *
     * Per business rule: admins, anyone whose org_level is Director, and
     * a designated user named "shobha" (matched on name or email). Everyone
     * else sees the dropdown but not the Tags dot, so they can't reassign
     * juniors.
     */
    protected function canEditOrgTags(?User $viewer): bool
    {
        if (! $viewer) {
            return false;
        }
        if (strtolower((string) ($viewer->role ?? '')) === 'admin') {
            return true;
        }
        if (strtolower((string) ($viewer->org_level ?? '')) === 'director') {
            return true;
        }
        $name = strtolower((string) ($viewer->name ?? ''));
        $email = strtolower((string) ($viewer->email ?? ''));
        if (str_contains($name, 'shobha') || str_contains($email, 'shobha')) {
            return true;
        }
        return false;
    }

    /**
     * Compute the set of user IDs visible to the current viewer for the
     * Task Summary page, its pop-ups and history endpoints.
     *
     * Only the accounts in {@see \App\Support\TaskSummaryAccess} can see other
     * members (by role / org_level below). Everyone else sees only themselves.
     *
     * @return array<int,int>|null  null = no filter (admin / director).
     */
    protected function getTaskSummaryVisibleUserIds(?User $viewer): ?array
    {
        if (! $viewer) {
            // No authenticated viewer (CLI / unusual context) — block all
            // rows to fail safe; the auth middleware on the route should
            // mean we never actually hit this in practice.
            return [];
        }

        if (! \App\Support\TaskSummaryAccess::allows($viewer)) {
            return [(int) $viewer->id];
        }

        // Admin (system role) — global visibility, same as before.
        if (strtolower((string) $viewer->role) === 'admin') {
            return null;
        }

        $level = strtolower((string) ($viewer->org_level ?? ''));

        if ($level === 'director') {
            return null;
        }

        if ($level === 'mgr') {
            $juniorIds = ManagerJunior::where('manager_user_id', $viewer->id)
                ->pluck('junior_user_id')
                ->map(fn ($v) => (int) $v)
                ->all();

            $ids = array_values(array_unique(array_merge([(int) $viewer->id], $juniorIds)));
            return $ids;
        }

        // Exec / no role → see only self.
        return [(int) $viewer->id];
    }

    /**
     * Build a small descriptor the blade can use to render the visibility
     * banner.  Returns an associative array with `scope` ('all'|'team'|'self'),
     * a human label, the viewer name + role, and how many rows are shown.
     *
     * @return array{scope:string, label:string, role_label:string, viewer:?string, shown:int}
     */
    protected function describeTaskSummaryVisibility(?User $viewer, ?array $visibleIds, int $shown): array
    {
        if ($visibleIds === null) {
            return [
                'scope' => 'all',
                'label' => 'Showing every team member.',
                'role_label' => $viewer && strtolower((string) $viewer->role) === 'admin' ? 'Admin' : 'Director',
                'viewer' => $viewer ? $viewer->name : null,
                'shown' => $shown,
            ];
        }

        $level = $viewer ? strtolower((string) ($viewer->org_level ?? '')) : '';
        if ($level === 'mgr') {
            return [
                'scope' => 'team',
                'label' => 'Showing your own row and the executives tagged to you (' . $shown . ').',
                'role_label' => 'Manager',
                'viewer' => $viewer ? $viewer->name : null,
                'shown' => $shown,
            ];
        }

        return [
            'scope' => 'self',
            'label' => 'Showing only your own row.',
            'role_label' => $level === 'exec' ? 'Executive' : 'Team member',
            'viewer' => $viewer ? $viewer->name : null,
            'shown' => $shown,
        ];
    }

    /**
     * Yesterday on the Pacific calendar. On a Pacific Monday it is Saturday, so the Sunday off is skipped.
     *
     * completion_date and deleted_at are written with now() in the app timezone
     * (America/Los_Angeles), so those bounds stay on that clock. start_date is
     * the office wall clock (IST), so the same Pacific instants are converted
     * before they are compared to a TID.
     *
     * @return array{date: string, start: string, end: string, tid_start: string, tid_end: string, label: string, name: string}
     */
    protected function yesterdayDoneWindow(): array
    {
        $today = \Carbon\Carbon::today('America/Los_Angeles');
        $day = $today->copy()->subDays($today->isMonday() ? 2 : 1);
        $storageTz = TaskBusinessTime::tz();
        $start = $day->copy()->startOfDay();
        $end = $day->copy()->endOfDay();

        return [
            'date' => $day->toDateString(),
            'start' => $start->format('Y-m-d H:i:s'),
            'end' => $end->format('Y-m-d H:i:s'),
            'tid_start' => $start->copy()->timezone($storageTz)->format('Y-m-d H:i:s'),
            'tid_end' => $end->copy()->timezone($storageTz)->format('Y-m-d H:i:s'),
            'label' => $day->format('D, M j, Y'),
            'name' => $today->isMonday() ? 'Saturday' : 'Yesterday',
        ];
    }

    /**
     * Tasks marked Done yesterday, one row per assignee.
     * When $includeMissed is true, tasks missed yesterday are included too
     * (live is_missed rows, and archives that were not completed).
     * Live tasks are "not deleted". Archived copies in deleted_tasks are
     * "deleted", with the person (or auto job) who removed them.
     *
     * @param  list<string>|null  $onlyEmails  lowercase emails; null keeps every assignee
     * @param  array<string, string>  $nameByEmail
     * @return list<array{title: string, email: string, assignee: string, completed_at: string, deleted: bool, deleted_by: string, deleted_at: string, type: string}>
     */
    protected function yesterdayDoneRecords(?array $onlyEmails = null, array $nameByEmail = [], bool $includeMissed = false): array
    {
        $window = $this->yesterdayDoneWindow();
        $only = null;
        if ($onlyEmails !== null) {
            $only = [];
            foreach ($onlyEmails as $email) {
                $email = strtolower(trim((string) $email));
                if ($email !== '') {
                    $only[$email] = true;
                }
            }
        }

        $records = [];
        $liveIds = [];

        $push = function ($task, bool $deleted, string $type = 'Done') use (&$records, &$liveIds, $only, $nameByEmail): void {
            $taskId = (int) ($deleted ? ($task->original_task_id ?? 0) : ($task->id ?? 0));
            if ($deleted && $taskId > 0 && isset($liveIds[$taskId])) {
                return;
            }
            if (! $deleted && $taskId > 0) {
                $liveIds[$taskId] = true;
            }

            $emails = array_values(array_filter(array_map('trim', explode(',', (string) ($task->assign_to ?? '')))));
            if ($emails === []) {
                return;
            }

            $completed = '';
            if (! empty($task->completion_date)) {
                try {
                    $completed = TaskBusinessTime::formatDisplay(TaskBusinessTime::parse($task->completion_date));
                } catch (\Throwable $e) {
                    $completed = '';
                }
            }

            $deletedBy = '';
            $deletedAt = '';
            if ($deleted) {
                $deletedBy = trim((string) ($task->deleted_by_name ?? ''));
                if ($deletedBy === '') {
                    $deletedBy = trim((string) ($task->deleted_by_email ?? ''));
                }
                if (strtolower($deletedBy) === 'system@auto' || strtolower((string) ($task->deleted_by_email ?? '')) === 'system@auto') {
                    $deletedBy = 'Auto';
                }
                if ($deletedBy === '') {
                    $deletedBy = 'Unknown';
                }
                if (! empty($task->deleted_at)) {
                    try {
                        $deletedAt = TaskBusinessTime::formatDisplay(TaskBusinessTime::parse($task->deleted_at));
                    } catch (\Throwable $e) {
                        $deletedAt = '';
                    }
                }
            }

            foreach ($emails as $email) {
                $key = strtolower($email);
                if ($only !== null && ! isset($only[$key])) {
                    continue;
                }
                $assignee = $nameByEmail[$key] ?? '';
                if ($assignee === '' && $deleted) {
                    $assignee = trim((string) ($task->assignee_name ?? ''));
                }
                if ($assignee === '') {
                    $assignee = $email;
                }
                $records[] = [
                    'title' => trim((string) ($task->title ?? '')) ?: 'Untitled task',
                    'email' => $email,
                    'assignee' => $assignee,
                    'completed_at' => $completed,
                    'deleted' => $deleted,
                    'deleted_by' => $deletedBy,
                    'deleted_at' => $deletedAt,
                    'type' => $type,
                ];
            }
        };

        Task::query()
            ->where('status', 'Done')
            ->whereBetween('completion_date', [$window['start'], $window['end']])
            ->orderBy('completion_date')
            ->get(['id', 'title', 'assign_to', 'completion_date'])
            ->each(fn ($task) => $push($task, false));

        DeletedTask::query()
            ->where('status', 'Done')
            ->whereBetween('completion_date', [$window['start'], $window['end']])
            ->orderBy('completion_date')
            ->get(['original_task_id', 'title', 'assign_to', 'assignee_name', 'completion_date', 'deleted_by_name', 'deleted_by_email', 'deleted_at'])
            ->each(fn ($task) => $push($task, true));

        if ($includeMissed) {
            Task::query()
                ->where('is_missed', 1)
                ->whereBetween('start_date', [$window['tid_start'], $window['tid_end']])
                ->orderBy('start_date')
                ->get(['id', 'title', 'assign_to', 'start_date', 'completion_date'])
                ->each(function ($task) use ($push) {
                    if (! AutomatedTaskSundayRule::isSundayOffTask($task->start_date, $task->assign_to)) {
                        $push($task, false, 'Missed');
                    }
                });

            DeletedTask::query()
                ->whereBetween('deleted_at', [$window['start'], $window['end']])
                ->where(function ($q) {
                    $q->where('is_missed', 1)
                        ->orWhereNull('status')
                        ->orWhere('status', '')
                        ->orWhere('status', '!=', 'Done');
                })
                ->orderBy('deleted_at')
                ->get(['original_task_id', 'title', 'assign_to', 'assignee_name', 'start_date', 'completion_date', 'deleted_by_name', 'deleted_by_email', 'deleted_at'])
                ->each(function ($task) use ($push) {
                    if (! AutomatedTaskSundayRule::isSundayOffTask($task->start_date, $task->assign_to)) {
                        $push($task, true, 'Missed');
                    }
                });
        }

        usort($records, function (array $a, array $b): int {
            $byName = strcasecmp($a['assignee'], $b['assignee']);
            if ($byName !== 0) {
                return $byName;
            }

            return strcasecmp($a['title'], $b['title']);
        });

        return $records;
    }

    /**
     * @return array<string, int> lowercase assignee email => yesterday-done count
     */
    protected function yesterdayDoneCountsByEmail(): array
    {
        $counts = [];
        foreach ($this->yesterdayDoneRecords() as $record) {
            $key = strtolower($record['email']);
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * Tasks completed yesterday (office PT), with deleted vs still on the board.
     */
    public function yesterdayDone(Request $request)
    {
        $viewer = Auth::user();
        $visibleIds = $this->getTaskSummaryVisibleUserIds($viewer);
        $focusId = (int) $request->query('user_id', 0);

        $usersQuery = $this->activeTeamUsersQuery()->orderBy('name');
        if ($visibleIds !== null) {
            $usersQuery->whereIn('id', $visibleIds ?: [0]);
        }
        if ($focusId > 0) {
            if ($visibleIds !== null && ! in_array($focusId, $visibleIds, true)) {
                abort(403);
            }
            $usersQuery->where('id', $focusId);
        }

        $users = $usersQuery->get(['id', 'name', 'email']);
        $nameByEmail = [];
        $emails = [];
        foreach ($users as $user) {
            $key = strtolower(trim((string) $user->email));
            if ($key === '') {
                continue;
            }
            $emails[] = $key;
            $nameByEmail[$key] = (string) $user->name;
        }

        $window = $this->yesterdayDoneWindow();
        $rows = $this->yesterdayDoneGridRows($emails, $focusId);
        $focusUser = $focusId > 0 ? $users->first() : null;
        $yesterdayDars = $this->yesterdayDarRows($users->pluck('id')->all(), $window['date']);
        $yesterdayActiveLabel = $this->yesterdayActiveLabel($users->pluck('id')->all(), $window['date']);
        $attendanceUrl = route('attendance.summary', array_filter([
            'executive' => $focusId > 0 ? $focusId : null,
            'range' => 'custom',
            'from' => $window['date'],
            'to' => $window['date'],
            'timezone' => 'America/Los_Angeles',
        ]));
        $taskBadges = $this->taskManagerBadgesForEmails(
            $emails,
            $focusId > 0 ? $focusId : (int) Auth::id()
        );

        return view('tasks.yesterday-done', compact('rows', 'window', 'focusUser', 'yesterdayDars', 'taskBadges', 'yesterdayActiveLabel', 'attendanceUrl'));
    }

    /**
     * Total attendance active time for these users on the Pacific yesterday.
     * Uses the daily summary and the sessions that ran that day, same as the activity timeline.
     *
     * @param  list<int>  $userIds
     */
    protected function yesterdayActiveLabel(array $userIds, string $date): string
    {
        return $this->formatActiveDuration(array_sum($this->yesterdayActiveSecondsByUser($userIds, $date)));
    }

    /**
     * Active seconds per user for one Pacific date.
     * Daily summary and overlapping sessions are both considered; Team Logger
     * wins for the people who still clock time there.
     *
     * @param  list<int>  $userIds
     * @return array<int, int>
     */
    protected function yesterdayActiveSecondsByUser(array $userIds, string $date): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        $out = [];
        foreach ($userIds as $id) {
            $out[$id] = 0;
        }
        if ($userIds === []) {
            return $out;
        }

        $summaryByUser = [];
        if (Schema::hasTable('attendance_daily_summaries')) {
            $summaryByUser = AttendanceDailySummary::query()
                ->whereIn('user_id', $userIds)
                ->whereDate('work_date', $date)
                ->pluck('active_seconds', 'user_id')
                ->all();
        }

        $sessionByUser = [];
        if (Schema::hasTable('attendance_sessions')) {
            foreach (AttendanceSessionDaySplit::activeSecondsByUserDay($userIds, $date, $date) as $id => $days) {
                $sessionByUser[(int) $id] = (int) ($days[$date] ?? 0);
            }
        }

        $teamLoggerByUser = $this->yesterdayTeamLoggerSeconds($userIds, $date);
        foreach ($userIds as $id) {
            $attendance = max((int) ($summaryByUser[$id] ?? 0), (int) ($sessionByUser[$id] ?? 0));
            $out[$id] = max($attendance, (int) ($teamLoggerByUser[$id] ?? 0));
        }

        return $out;
    }

    /**
     * Average mouse clicks and keystrokes per day over the 30 Pacific days ending on $endDate.
     * Only days with some input are averaged, so days off do not pull the figure down.
     * "tracked" tells a real 0 from an agent that sent no input data (old agent / no Accessibility permission).
     * "clicks_per_min" is clicks per active minute over the days that have both; null without such a day.
     *
     * @param  list<int>  $userIds
     * @param  array<int, array<string, int>>  $activeByUserDay  active seconds [userId][Pacific date]
     * @return array<int, array{clicks: int, keys: int, days: int, tracked: bool, clicks_per_min: float|null}>
     */
    protected function averageDailyInputByUser(array $userIds, string $endDate, array $activeByUserDay): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        $out = [];
        foreach ($userIds as $id) {
            $out[$id] = ['clicks' => 0, 'keys' => 0, 'days' => 0, 'tracked' => false, 'clicks_per_min' => null];
        }
        if ($userIds === [] || ! Schema::hasTable('attendance_activity_logs')) {
            return $out;
        }

        $last = \Carbon\Carbon::parse($endDate, 'America/Los_Angeles');
        $daily = $this->dailyInputByUser($userIds, $last->copy()->subDays(29)->toDateString(), $last->toDateString());
        foreach ($daily as $id => $days) {
            $timedClicks = 0;
            $timedSeconds = 0;
            foreach ($days as $date => $day) {
                if ($day['clicks'] > 0 || $day['keys'] > 0) {
                    $out[$id]['clicks'] += $day['clicks'];
                    $out[$id]['keys'] += $day['keys'];
                    $out[$id]['days']++;
                    $seconds = (int) ($activeByUserDay[$id][$date] ?? 0);
                    if ($seconds > 0) {
                        $timedClicks += $day['clicks'];
                        $timedSeconds += $seconds;
                    }
                }
                $out[$id]['tracked'] = $out[$id]['tracked'] || $day['tracked'];
            }
            if ($timedSeconds > 0) {
                $out[$id]['clicks_per_min'] = round($timedClicks / ($timedSeconds / 60), 1);
            }
        }
        foreach ($out as $id => $sum) {
            if ($sum['days'] > 0) {
                $out[$id]['clicks'] = (int) round($sum['clicks'] / $sum['days']);
                $out[$id]['keys'] = (int) round($sum['keys'] / $sum['days']);
            }
        }

        return $out;
    }

    /**
     * Desktop-agent input totals per user per Pacific date, both dates included.
     *
     * @param  list<int>  $userIds
     * @return array<int, array<string, array{clicks: int, keys: int, tracked: bool}>>
     */
    protected function dailyInputByUser(array $userIds, string $fromDate, string $toDate): array
    {
        $out = [];
        if ($userIds === [] || ! Schema::hasTable('attendance_activity_logs')) {
            return $out;
        }

        try {
            $appTz = (string) config('app.timezone', 'UTC');
            $hasTracked = \App\Services\Attendance\AttendanceService::inputTrackedColumnExists();
            $cache = \Illuminate\Support\Facades\Cache::store();
            // Totalling many days in one query scans the whole activity table, so each day is
            // totalled on its own and cached. The last two days can still receive late agent uploads.
            $recent = \Carbon\Carbon::today('America/Los_Angeles')->subDays(2)->toDateString();
            $last = \Carbon\Carbon::parse($toDate, 'America/Los_Angeles')->startOfDay();

            for ($day = \Carbon\Carbon::parse($fromDate, 'America/Los_Angeles')->startOfDay(); $day->lte($last); $day->addDay()) {
                $date = $day->toDateString();
                $cacheKey = 'task_summary_input:'.$date;
                $cached = (array) $cache->get($cacheKey, []); // user id => totals, or null for no logs
                $missing = array_values(array_diff($userIds, array_keys($cached)));

                if ($missing !== []) {
                    $rows = \Illuminate\Support\Facades\DB::table('attendance_activity_logs')
                        ->whereIn('user_id', $missing)
                        ->where('recorded_at', '>=', $day->copy()->timezone($appTz)->format('Y-m-d H:i:s'))
                        ->where('recorded_at', '<', $day->copy()->addDay()->timezone($appTz)->format('Y-m-d H:i:s'))
                        ->selectRaw('user_id, SUM(mouse_click_count) AS clicks, SUM(keystroke_count) AS keys_sum'
                            .($hasTracked ? ', MAX(input_tracked) AS tracked' : ''))
                        ->groupBy('user_id')
                        ->get()
                        ->keyBy('user_id');
                    foreach ($missing as $id) {
                        $r = $rows->get($id);
                        $clicks = (int) ($r->clicks ?? 0);
                        $keys = (int) ($r->keys_sum ?? 0);
                        $cached[$id] = $r === null ? null : [
                            'clicks' => $clicks,
                            'keys' => $keys,
                            'tracked' => ($hasTracked && (int) ($r->tracked ?? 0) === 1) || $clicks > 0 || $keys > 0,
                        ];
                    }
                    $cache->put($cacheKey, $cached, $date >= $recent ? now()->addHour() : now()->addDays(40));
                }

                foreach ($userIds as $id) {
                    if (! empty($cached[$id])) {
                        $out[$id][$date] = $cached[$id];
                    }
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Task summary: Clicks/Keys lookup failed', ['error' => $e->getMessage()]);
        }

        return $out;
    }

    protected function formatActiveDuration(int $seconds): string
    {
        $seconds = max(0, $seconds);
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        return $hours.'h '.$minutes.'m';
    }

    /**
     * Team Logger active seconds for people who still clock time there (Shobha, Mariya).
     * The stored day matches the Pacific calendar date (Team Logger resets at 12:00 IST).
     *
     * @param  list<int>  $userIds
     * @return array<int, int>
     */
    protected function yesterdayTeamLoggerSeconds(array $userIds, string $date): array
    {
        $users = User::query()
            ->whereIn('id', $userIds)
            ->get(['id', 'name', 'email'])
            ->filter(fn (User $user) => AttL30Metrics::usesTeamLogger($user->name, $user->email))
            ->values();
        if ($users->isEmpty()) {
            return [];
        }

        $byEmail = [];
        if (Schema::hasTable('team_logger_daily_hours')) {
            TeamLoggerDailyHours::query()
                ->whereDate('work_date', $date)
                ->get(['employee_email', 'active_hours', 'productive_hours'])
                ->each(function ($row) use (&$byEmail) {
                    $email = strtolower(trim((string) $row->employee_email));
                    if ($email === '') {
                        return;
                    }
                    $hours = (float) $row->active_hours;
                    if ($hours <= 0) {
                        $hours = (float) $row->productive_hours;
                    }
                    $byEmail[$email] = max($byEmail[$email] ?? 0, $hours);
                });
        }

        $mapper = new TeamSalaryCalculator();
        $needsApi = $users->contains(function (User $user) use ($byEmail, $mapper) {
            $appEmail = strtolower(trim((string) $user->email));
            $tlEmail = strtolower($mapper->teamLoggerEmail((string) $user->email));

            return ($byEmail[$tlEmail] ?? $byEmail[$appEmail] ?? 0) <= 0;
        });

        if ($needsApi) {
            try {
                $api = (new TeamLoggerService())->fetchByDay($date, true);
                foreach ($api as $email => $row) {
                    $key = strtolower(trim((string) $email));
                    if ($key === '') {
                        continue;
                    }
                    $hours = (float) ($row['active_hours'] ?? 0);
                    if ($hours <= 0) {
                        $hours = (float) ($row['hours'] ?? 0);
                    }
                    $byEmail[$key] = max($byEmail[$key] ?? 0, $hours);
                }
            } catch (\Throwable $e) {
                \Log::error('Yesterday TeamLogger hours failed: '.$e->getMessage());
            }
        }

        $out = [];
        foreach ($users as $user) {
            $appEmail = strtolower(trim((string) $user->email));
            $tlEmail = strtolower($mapper->teamLoggerEmail((string) $user->email));
            $found = $byEmail[$tlEmail] ?? $byEmail[$appEmail] ?? 0;
            if ($found <= 0) {
                $needle = null;
                $haystack = $appEmail.' '.strtolower((string) $user->name);
                foreach (AttL30Metrics::TEAM_LOGGER_NAME_NEEDLES as $candidate) {
                    if (str_contains($haystack, $candidate)) {
                        $needle = $candidate;
                        break;
                    }
                }
                if ($needle) {
                    foreach ($byEmail as $key => $value) {
                        if ($value > 0 && str_contains($key, $needle)) {
                            $found = $value;
                            break;
                        }
                    }
                }
            }
            if ($found > 0) {
                $out[(int) $user->id] = (int) round($found * 3600);
            }
        }

        return $out;
    }

    /**
     * Same headline badges as /tasks, limited to these assignee emails.
     *
     * @param  list<string>  $emails
     * @return array{pending: int, ca: int, overdue: int, etc_l30_h: int, atc_l30_h: int, tat: string, score: string, missed: int, pending_etc_h: int}
     */
    protected function taskManagerBadgesForEmails(array $emails, int $scoreUserId): array
    {
        $emails = array_values(array_unique(array_filter(array_map(
            fn ($email) => strtolower(trim((string) $email)),
            $emails
        ))));

        $empty = [
            'pending' => 0,
            'ca' => 0,
            'overdue' => 0,
            'etc_l30_h' => 0,
            'atc_l30_h' => 0,
            'tat' => '-',
            'score' => '-',
            'missed' => 0,
            'pending_etc_h' => 0,
        ];
        if ($emails === []) {
            $empty['score'] = $this->taskBadgeAverageScore($scoreUserId);

            return $empty;
        }

        $q = $this->taskManagerVisibilityQuery()->where(function ($query) use ($emails) {
            foreach ($emails as $email) {
                $query->orWhere('assign_to', 'LIKE', '%'.$email.'%');
            }
        });

        $agg = (clone $q)->toBase()->selectRaw("
            COUNT(*) as total,
            SUM(CASE WHEN COALESCE(is_corrective_action, 0) = 1 THEN 1 ELSE 0 END) as ca,
            COALESCE(SUM(CASE WHEN status NOT IN ('Done', 'Archived') THEN eta_time ELSE 0 END), 0) as pending_etc
        ")->first();

        // Every task assigned to these people stays overdue (any status, Done included) until it is deleted.
        $overdue = $this->whereOverdueByBusinessTid(clone $q)
            ->where('status', '!=', 'Archived')
            ->count();

        // Done tasks these people assigned that they have not checked and deleted: overdue for the assignor
        // too (not counted twice when the assignor is also an assignee).
        $overdue += $this->whereOverdueByBusinessTid($this->taskManagerVisibilityQuery())
            ->where('status', 'Done')
            ->where(function ($query) use ($emails) {
                foreach ($emails as $email) {
                    $query->orWhereRaw('LOWER(TRIM(assignor)) = ?', [$email]);
                }
            })
            ->where(function ($query) use ($emails) {
                foreach ($emails as $email) {
                    $query->whereRaw('COALESCE(assign_to, \'\') NOT LIKE ?', ['%'.$email.'%']);
                }
            })
            ->count();

        $deleted = DeletedTask::query()
            ->where('deleted_at', '>=', now()->subDays(30))
            ->where(function ($query) use ($emails) {
                foreach ($emails as $email) {
                    $query->orWhere('assign_to', 'LIKE', '%'.$email.'%');
                }
            });
        $deletedAgg = (clone $deleted)->toBase()->selectRaw(
            'COALESCE(SUM(eta_time), 0) as etc_minutes, COALESCE(SUM(etc_done), 0) as atc_minutes'
        )->first();

        $doneRows = (clone $q)
            ->where('status', 'Done')
            ->whereNotNull('start_date')
            ->where('completion_date', '>=', now()->subDays(30))
            ->toBase()
            ->get(['start_date', 'completion_date']);
        $tatValues = [];
        foreach ($doneRows as $task) {
            $start = \Carbon\Carbon::parse($task->start_date);
            $completion = \Carbon\Carbon::parse($task->completion_date);
            $tatValues[] = abs($completion->getTimestamp() - $start->getTimestamp()) / 86400;
        }

        $missedLive = (clone $q)
            ->whereNotNull('start_date')
            ->where('start_date', '>=', now()->subDays(30))
            ->whereNotIn('status', ['Done', 'Archived'])
            ->get(['start_date', 'assign_to'])
            ->reject(fn ($task) => AutomatedTaskSundayRule::isSundayOffTask($task->start_date, $task->assign_to ?? null))
            ->count();
        $missedArchived = DeletedTask::query()
            ->where('is_missed', 1)
            ->where('deleted_at', '>=', now()->subDays(30))
            ->whereNotNull('start_date')
            ->where(function ($query) use ($emails) {
                foreach ($emails as $email) {
                    $query->orWhere('assign_to', 'LIKE', '%'.$email.'%');
                }
            })
            ->get(['start_date', 'assign_to'])
            ->reject(fn ($task) => AutomatedTaskSundayRule::isSundayOffTask($task->start_date, $task->assign_to ?? null))
            ->count();

        return [
            'pending' => (int) ($agg->total ?? 0),
            'ca' => (int) ($agg->ca ?? 0),
            'overdue' => (int) $overdue,
            'etc_l30_h' => (int) round(((float) ($deletedAgg->etc_minutes ?? 0)) / 60),
            'atc_l30_h' => (int) round(((float) ($deletedAgg->atc_minutes ?? 0)) / 60),
            'tat' => $tatValues !== [] ? number_format(array_sum($tatValues) / count($tatValues), 1, '.', '') : '-',
            'score' => $this->taskBadgeAverageScore($scoreUserId),
            'missed' => (int) $missedLive + (int) $missedArchived,
            'pending_etc_h' => (int) round(((float) ($agg->pending_etc ?? 0)) / 60),
        ];
    }

    protected function taskBadgeAverageScore(int $userId): string
    {
        if ($userId <= 0 || ! Schema::hasTable('performance_reviews')) {
            return '-';
        }
        try {
            $avg = PerformanceReview::query()
                ->where('employee_id', $userId)
                ->where('is_completed', true)
                ->avg('normalized_score');

            return $avg !== null ? number_format((float) $avg, 2, '.', '') : '-';
        } catch (\Throwable $e) {
            return '-';
        }
    }

    /**
     * DAR rows for the office yesterday date, limited to the users on this page.
     *
     * @param  list<int>  $userIds
     * @return list<array{user: string, group: string, task: string, time_taken: string}>
     */
    protected function yesterdayDarRows(array $userIds, string $reportDate): array
    {
        $userIds = array_values(array_filter(array_map('intval', $userIds)));
        if ($userIds === [] || ! Schema::hasTable('dars')) {
            return [];
        }

        return Dar::query()
            ->with('user:id,name')
            ->whereIn('user_id', $userIds)
            ->whereDate('report_date', $reportDate)
            ->orderBy('user_id')
            ->orderBy('id')
            ->get(['id', 'user_id', 'group', 'task', 'time_taken'])
            ->filter(function ($row) {
                return trim((string) $row->task) !== '' || trim((string) $row->group) !== '';
            })
            ->map(function ($row) {
                $minutes = (int) round((float) $row->time_taken);
                $hours = intdiv($minutes, 60);
                $remain = $minutes % 60;
                if ($hours > 0 && $remain > 0) {
                    $time = $hours.'h '.$remain.'m';
                } elseif ($hours > 0) {
                    $time = $hours.'h';
                } else {
                    $time = $remain.'m';
                }

                return [
                    'user' => (string) (optional($row->user)->name ?: ''),
                    'group' => (string) ($row->group ?? ''),
                    'task' => (string) ($row->task ?? ''),
                    'time_taken' => $time,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * One Task Manager-shaped row per yesterday done or missed task.
     *
     * @param  list<string>  $onlyEmails
     * @return list<array<string, mixed>>
     */
    protected function yesterdayDoneGridRows(array $onlyEmails, int $focusUserId = 0): array
    {
        $window = $this->yesterdayDoneWindow();
        $only = [];
        foreach ($onlyEmails as $email) {
            $email = strtolower(trim($email));
            if ($email !== '') {
                $only[$email] = true;
            }
        }

        $matches = function ($task) use ($only): bool {
            if ($only === []) {
                return false;
            }
            foreach (array_filter(array_map('trim', explode(',', (string) ($task->assign_to ?? '')))) as $email) {
                if (isset($only[strtolower($email)])) {
                    return true;
                }
            }

            return false;
        };

        $items = [];
        $liveIds = [];

        Task::query()
            ->where('status', 'Done')
            ->whereBetween('completion_date', [$window['start'], $window['end']])
            ->orderBy('completion_date')
            ->get()
            ->each(function ($task) use (&$items, &$liveIds, $matches) {
                if (! $matches($task)) {
                    return;
                }
                $liveIds[(int) $task->id] = true;
                $items[] = [$task, false, 'Done'];
            });

        DeletedTask::query()
            ->where('status', 'Done')
            ->whereBetween('completion_date', [$window['start'], $window['end']])
            ->orderBy('completion_date')
            ->get()
            ->each(function ($task) use (&$items, $liveIds, $matches) {
                $originalId = (int) ($task->original_task_id ?? 0);
                if ($originalId > 0 && isset($liveIds[$originalId])) {
                    return;
                }
                if (! $matches($task)) {
                    return;
                }
                $items[] = [$task, true, 'Done'];
            });

        Task::query()
            ->where('is_missed', 1)
            ->whereBetween('start_date', [$window['tid_start'], $window['tid_end']])
            ->orderBy('start_date')
            ->get()
            ->each(function ($task) use (&$items, &$liveIds, $matches) {
                if (! $matches($task) || isset($liveIds[(int) $task->id])) {
                    return;
                }
                if (AutomatedTaskSundayRule::isSundayOffTask($task->start_date, $task->assign_to ?? null)) {
                    return;
                }
                $liveIds[(int) $task->id] = true;
                $items[] = [$task, false, 'Missed'];
            });

        DeletedTask::query()
            ->whereBetween('deleted_at', [$window['start'], $window['end']])
            ->where(function ($q) {
                $q->where('is_missed', 1)
                    ->orWhereNull('status')
                    ->orWhere('status', '')
                    ->orWhere('status', '!=', 'Done');
            })
            ->orderBy('deleted_at')
            ->get()
            ->each(function ($task) use (&$items, $liveIds, $matches) {
                $originalId = (int) ($task->original_task_id ?? 0);
                if ($originalId > 0 && isset($liveIds[$originalId])) {
                    return;
                }
                if (! $matches($task)) {
                    return;
                }
                if (AutomatedTaskSundayRule::isSundayOffTask($task->start_date, $task->assign_to ?? null)) {
                    return;
                }
                $items[] = [$task, true, 'Missed'];
            });

        $rows = $this->taskGridRows($items, $focusUserId);

        usort($rows, function (array $a, array $b): int {
            $byName = strcasecmp((string) $a['assignee_name'], (string) $b['assignee_name']);
            if ($byName !== 0) {
                return $byName;
            }

            return strcasecmp((string) $a['title'], (string) $b['title']);
        });

        return $rows;
    }

    /**
     * Auto-expired (missed) tasks of the last 30 days, shown view-only in Task Manager.
     * Same archive rows the MISSED badge counts. Ids are negative so they never match a live task.
     *
     * @param  ?string  $onlyEmail  restrict to one user (assignor or assignee)
     * @param  array<int, mixed>  $liveIds  ids already in the live list
     * @return list<array<string, mixed>>
     */
    protected function recentMissedGridRows(?string $onlyEmail, array $liveIds): array
    {
        $user = Auth::user();
        $query = DeletedTask::query()
            ->where('is_missed', 1)
            ->where('deleted_at', '>=', now()->subDays(30))
            ->whereNotNull('start_date');

        $emails = \App\Support\SuperAdminAccess::isTaskAdmin($user) ? [] : [$user->email];
        if ($onlyEmail !== null) {
            $emails[] = $onlyEmail;
        }
        foreach ($emails as $email) {
            $query->where(function ($q) use ($email) {
                $q->where('assignor', $email)
                    ->orWhere('assign_to', 'LIKE', '%'.$email.'%');
            });
        }

        $tasks = $query->orderBy('start_date')
            ->get()
            ->reject(fn ($task) => isset($liveIds[(int) $task->original_task_id]))
            ->reject(fn ($task) => AutomatedTaskSundayRule::isSundayOffTask($task->start_date, $task->assign_to ?? null))
            ->values();

        $rows = $this->taskGridRows($tasks->map(fn ($task) => [$task, true, 'Missed'])->all());

        // Event (ATE) tasks are pink on the grid. Their links point at the original task id.
        $ate = \App\Support\AteTaskLinks::forGrid(
            $tasks->map(fn ($task) => (object) array_merge($task->getAttributes(), ['id' => (int) $task->original_task_id]))
        )['ate'];

        foreach ($rows as $i => $row) {
            $task = $tasks[$i];
            $rows[$i] = array_merge($row, [
                'is_ate_task' => isset($ate[(int) $task->original_task_id]) ? 1 : 0,
                'id' => -1 * (int) $task->id,
                'missed_archived' => 1,
                'parent_task_id' => null,
                'schedule_type' => (string) ($task->schedule_type ?? ''),
                'assignor_email' => (string) ($task->assignor ?? ''),
                'assignee_email' => (string) ($task->assign_to ?? ''),
            ]);
        }

        return $rows;
    }

    /**
     * Shape [task, isArchived, 'Done'|'Missed'] tuples into Task Manager rows.
     *
     * @param  list<array{0: Task|DeletedTask, 1: bool, 2: string}>  $items
     * @return list<array<string, mixed>>
     */
    protected function taskGridRows(array $items, int $focusUserId = 0): array
    {
        $defaultAvatar = asset('images/users/avatar-2.jpg');
        $teamUsers = User::query()->get(['id', 'name', 'email', 'avatar', 'designation']);
        [$usersByEmail, $usersByName, $usersByFirst] = $this->taskUserLookupMaps($teamUsers);

        $rows = [];
        foreach ($items as [$task, $deleted, $type]) {
            $assignorName = '-';
            $assignorAvatar = null;
            $assignorDesignation = null;
            if ($task->assignor) {
                $assignorUser = $this->findTaskUserFromMaps((string) $task->assignor, $usersByEmail, $usersByName, $usersByFirst);
                $assignorName = $assignorUser ? $assignorUser->name : (string) $task->assignor;
                $assignorDesignation = $assignorUser ? $assignorUser->designation : null;
                $assignorAvatar = $assignorUser && $assignorUser->avatar
                    ? asset('storage/'.$assignorUser->avatar)
                    : $defaultAvatar;
            }

            $assigneeNames = [];
            $assigneeAvatar = null;
            $assigneeDesignation = null;
            $assigneeId = $focusUserId > 0 ? $focusUserId : 0;
            foreach (array_filter(array_map('trim', explode(',', (string) ($task->assign_to ?? '')))) as $email) {
                $assigneeUser = $this->findTaskUserFromMaps($email, $usersByEmail, $usersByName, $usersByFirst);
                if ($assigneeUser) {
                    $assigneeNames[] = $assigneeUser->name;
                    if ($assigneeId === 0) {
                        $assigneeId = (int) $assigneeUser->id;
                    }
                    if ($assigneeAvatar === null) {
                        $assigneeAvatar = $assigneeUser->avatar
                            ? asset('storage/'.$assigneeUser->avatar)
                            : $defaultAvatar;
                        $assigneeDesignation = $assigneeUser->designation;
                    }
                } else {
                    $assigneeNames[] = $email;
                    $assigneeAvatar = $assigneeAvatar ?: $defaultAvatar;
                }
            }
            if ($assigneeNames === [] && $deleted) {
                $fallback = trim((string) ($task->assignee_name ?? ''));
                if ($fallback !== '') {
                    $assigneeNames[] = $fallback;
                }
            }

            $start = $this->formatTaskWallClockDatetime($task->getRawOriginal('start_date')) ?? (string) ($task->start_date ?? '');
            $tatEnd = '';
            if (! empty($task->completion_date)) {
                $tatEnd = $this->formatTaskWallClockDatetime($task->getRawOriginal('completion_date')) ?? (string) $task->completion_date;
            } elseif ($deleted && ! empty($task->deleted_at)) {
                $tatEnd = $this->formatTaskWallClockDatetime($task->getRawOriginal('deleted_at')) ?? (string) $task->deleted_at;
            }
            $tat = null;
            if ($start !== '' && $tatEnd !== '') {
                try {
                    $tat = (int) round(abs(\Carbon\Carbon::parse($tatEnd)->getTimestamp() - \Carbon\Carbon::parse($start)->getTimestamp()) / 86400);
                } catch (\Throwable $e) {
                    $tat = null;
                }
            }
            $deletedBy = '';
            if ($deleted) {
                $deletedBy = trim((string) ($task->deleted_by_name ?? ''));
                if ($deletedBy === '') {
                    $deletedBy = trim((string) ($task->deleted_by_email ?? ''));
                }
                if (strtolower($deletedBy) === 'system@auto' || strtolower((string) ($task->deleted_by_email ?? '')) === 'system@auto') {
                    $deletedBy = 'Auto';
                }
            }

            $rows[] = [
                'id' => $deleted ? null : (int) $task->id,
                'title' => trim((string) ($task->title ?? '')) ?: 'Untitled task',
                'group' => (string) ($task->group ?? ''),
                'priority' => (string) ($task->priority ?: 'normal'),
                'status' => $type === 'Missed' ? 'Missed' : (string) ($task->status ?: 'Done'),
                'type' => $type,
                'is_missed' => $type === 'Missed' ? 1 : (int) ($task->is_missed ?? 0),
                'is_automate_task' => (int) ($task->is_automate_task ?? 0),
                'is_corrective_action' => (int) ($task->is_corrective_action ?? 0),
                'assignor_name' => $assignorName,
                'assignor_avatar' => $assignorAvatar,
                'assignor_designation' => $assignorDesignation,
                'assignee_name' => $assigneeNames !== [] ? implode(', ', $assigneeNames) : '-',
                'assignee_id' => $assigneeId,
                'assignee_avatar' => $assigneeAvatar,
                'assignee_designation' => $assigneeDesignation,
                'start_date' => $start,
                'tid_business_date' => TaskBusinessTime::businessDateFromStart($task->start_date),
                'tat' => $tat,
                'eta_time' => (int) ($task->eta_time ?? 0),
                'etc_done' => (int) ($task->etc_done ?? 0),
                'link1' => (string) ($task->link1 ?? ''),
                'link2' => (string) ($task->link2 ?? ''),
                'link3' => (string) ($task->link3 ?? ''),
                'link4' => (string) ($task->link4 ?? ''),
                'link5' => (string) ($task->link5 ?? ''),
                'link6' => (string) ($task->link6 ?? ''),
                'link7' => (string) ($task->link7 ?? ''),
                'link8' => (string) ($task->link8 ?? ''),
                'link9' => (string) ($task->link9 ?? ''),
                'image' => (string) ($task->image ?? ''),
                'report' => (string) ($task->report ?? ''),
                'parent_task_id' => $task->parent_task_id ?? null,
                'deleted' => $deleted,
                'deleted_by' => $deletedBy,
            ];
        }

        return $rows;
    }

    /**
     * Aggregates for dashboard / API — same headline counts as /tasks (no session user filter).
     */
    public function taskSummaryStats(): JsonResponse
    {
        $s = $this->getTaskDashboardAggregates();

        return response()->json([
            'total_tasks' => $s['total_tasks'],
            'assigned_members' => $s['assigned_members'],
            'overdue' => $s['overdue'],
            'approval_pending' => $s['approval_pending'],
            'done' => $s['done'],
            'pending' => $s['pending'],
        ]);
    }

    public function getData(Request $request)
    {
        \App\Support\TaskCounts::ready();
        $this->archiveExactSelfAssignedDoneTasks();

        $tasksQuery = $this->taskManagerVisibilityQuery();

        $userNameFilter = trim((string) $request->query('user_name', ''));
        $userIdFilter = (int) $request->query('user_id', 0);
        $filterUser = null;
        if ($userIdFilter > 0) {
            $filterUser = $this->activeTeamUsersQuery()->where('id', $userIdFilter)->first();
        } elseif ($userNameFilter !== '') {
            $filterUser = $this->activeTeamUsersQuery()->where('name', $userNameFilter)->first();
        }
        if ($userIdFilter > 0 || $userNameFilter !== '') {
            if ($filterUser && $filterUser->email) {
                $email = $filterUser->email;
                $tasksQuery->where(function ($q) use ($email) {
                    $q->where('assignor', $email)
                        ->orWhere('assign_to', 'LIKE', '%' . $email . '%');
                });
            } else {
                $tasksQuery->whereRaw('1 = 0');
            }
        }

        // Order: Urgent (priority = high) first, then TID date ascending (automated vs normal ignored).
        $tasks = $tasksQuery
            ->orderByRaw("(LOWER(COALESCE(priority, '')) = 'high') DESC")
            ->orderByRaw('(start_date IS NULL) ASC, DATE(start_date) ASC')
            ->orderBy('start_date', 'asc')
            ->orderBy('id', 'asc')
            ->get()
            ->reject(function ($task) {
                return ! empty($task->is_automate_task)
                    && AutomatedTaskSundayRule::isSundayOffTask($task->start_date, $task->assign_to ?? null);
            })
            ->values();

        // Map emails/names to user records (older tasks store assignor as a display name)
        $defaultAvatar = asset('images/users/avatar-2.jpg');
        $teamUsers = User::query()->get(['id', 'name', 'email', 'avatar', 'designation']);
        [$usersByEmail, $usersByName, $usersByFirst] = $this->taskUserLookupMaps($teamUsers);
        $selfAssignedArchivedIds = [];
        $tasks->each(function($task) use ($defaultAvatar, $usersByEmail, $usersByName, $usersByFirst, &$selfAssignedArchivedIds) {
            // Normalize datetime fields to local string format so frontend date parsing
            // doesn't shift dates because of UTC ISO serialization ("...Z").
            foreach (['start_date', 'due_date', 'completion_date', 'created_at', 'updated_at'] as $dtField) {
                $formatted = $this->formatTaskWallClockDatetime($task->getRawOriginal($dtField));
                if ($formatted !== null) {
                    $task->{$dtField} = $formatted;
                }
            }

            // Find assignor by email or name (older rows store "Amarjit", not an email)
            if ($task->assignor) {
                $assignorUser = $this->findTaskUserFromMaps((string) $task->assignor, $usersByEmail, $usersByName, $usersByFirst);
                $task->assignor_name = $assignorUser ? $assignorUser->name : $task->assignor;
                $task->assignor_id = $assignorUser ? $assignorUser->id : null;
                $task->assignor_designation = $assignorUser ? $assignorUser->designation : null;
                $task->assignor_avatar = $assignorUser && $assignorUser->avatar
                    ? asset('storage/' . $assignorUser->avatar)
                    : $defaultAvatar;
            } else {
                $task->assignor_name = '-';
                $task->assignor_id = null;
                $task->assignor_designation = null;
                $task->assignor_avatar = null;
            }

            if ($task->assign_to) {
                // Handle multiple assignees (comma-separated emails)
                $assigneeEmails = array_map('trim', explode(',', $task->assign_to));
                $assigneeNames = [];
                $assigneeIds = [];
                $assigneeDesignations = [];
                $assigneeAvatars = [];

                foreach ($assigneeEmails as $email) {
                    if ($email === '') {
                        continue;
                    }
                    $assigneeUser = $this->findTaskUserFromMaps($email, $usersByEmail, $usersByName, $usersByFirst);
                    if ($assigneeUser) {
                        $assigneeNames[] = $assigneeUser->name;
                        $assigneeIds[] = $assigneeUser->id;
                        $assigneeDesignations[] = $assigneeUser->designation;
                        $assigneeAvatars[] = $assigneeUser->avatar
                            ? asset('storage/' . $assigneeUser->avatar)
                            : $defaultAvatar;
                    } else {
                        $assigneeNames[] = $email;
                        $assigneeDesignations[] = null;
                        $assigneeAvatars[] = $defaultAvatar;
                    }
                }

                $task->assignee_name = implode(', ', $assigneeNames);
                $task->assignee_id = !empty($assigneeIds) ? $assigneeIds[0] : null; // First ID for compatibility
                $task->assignee_ids = $assigneeIds;
                $task->assignee_designation = !empty($assigneeDesignations) ? $assigneeDesignations[0] : null;
                $task->assignee_designations = $assigneeDesignations;
                $task->assignee_count = count($assigneeNames);
                $task->assignee_avatar = !empty($assigneeAvatars) ? $assigneeAvatars[0] : null;
                $task->assignee_avatars = $assigneeAvatars;
            } else {
                $task->assignee_name = '-';
                $task->assignee_id = null;
                $task->assignee_ids = [];
                $task->assignee_designation = null;
                $task->assignee_designations = [];
                $task->assignee_count = 0;
                $task->assignee_avatar = null;
                $task->assignee_avatars = [];
            }

            // For permission checks
            $task->assignor_email = $task->assignor;
            $task->assignee_email = $task->assign_to;

            $autoDeleteMeta = $this->autoDeleteMetaForTask($task);
            if ($autoDeleteMeta) {
                foreach ($autoDeleteMeta as $key => $value) {
                    $task->{$key} = $value;
                }
            }

            $task->tid_business_date = TaskBusinessTime::businessDateFromStart($task->start_date);

            if ($this->archiveLoadedSelfAssignedDoneTask($task, $usersByEmail, $usersByName, $usersByFirst)) {
                $selfAssignedArchivedIds[$task->id] = true;
            }
        });

        if ($selfAssignedArchivedIds !== []) {
            $tasks = $tasks->reject(function ($task) use ($selfAssignedArchivedIds) {
                return isset($selfAssignedArchivedIds[$task->id]);
            })->values();
        }

        $formByAuto = collect();
        $autoIds = $tasks->pluck('automate_task_id')->filter()->unique()->values();
        if ($autoIds->isNotEmpty() && Schema::hasTable('automate_task_checklist_forms')) {
            $formSelect = ['id', 'automate_task_id'];
            if (Schema::hasColumn('automate_task_checklist_forms', 'cl_id')) {
                $formSelect[] = 'cl_id';
            }
            $formByAuto = \DB::table('automate_task_checklist_forms')
                ->whereIn('automate_task_id', $autoIds)
                ->get($formSelect)
                ->keyBy('automate_task_id');
        }

        $ateHolders = \App\Support\Ace\AceForms::checklistHoldersFor($tasks);
        if ($ateHolders !== []) {
            $ateForms = \DB::table('automate_task_checklist_forms')
                ->whereIn('automate_task_id', array_values(array_unique($ateHolders)))
                ->get(Schema::hasColumn('automate_task_checklist_forms', 'cl_id') ? ['id', 'automate_task_id', 'cl_id'] : ['id', 'automate_task_id'])
                ->keyBy('automate_task_id');
            $formByAuto = $formByAuto->union($ateForms);
        }

        $tasks->each(function ($task) use ($formByAuto, $ateHolders) {
            $form = $formByAuto->get($task->automate_task_id);
            $ateHolder = $ateHolders[(int) $task->id] ?? null;
            if (! $form && $ateHolder) {
                $form = $formByAuto->get($ateHolder);
                if ($form) {
                    $task->checklist_auto_id = $ateHolder;
                }
            }
            $task->has_checklist_form = (bool) $form;
            $fromTask = trim((string) ($task->cl_id ?? ''));
            if ($form) {
                $task->checklist_form_id = $form->id;
                $fromForm = trim((string) ($form->cl_id ?? ''));
                $task->cl_id = $fromForm !== '' ? $fromForm : AutomatedTaskChecklistIds::format((int) $form->id);
            } else {
                $task->checklist_form_id = null;
                $task->cl_id = $fromTask !== '' ? $fromTask : null;
            }
        });

        // Return raw DB attributes (not casted UTC ISO datetimes) so date filters/display
        // align with local task dates in the blade.
        // Pink = every task an ATE rule created (not only the first executive's copy).
        // Yellow = automated tasks, including split copies and subtasks whose flag was cleared.
        $displayFlags = \App\Support\AteTaskLinks::forGrid($tasks);

        $responseRows = $tasks->map(function ($task) use ($displayFlags) {
            $row = $task->getAttributes(); // raw DB values (e.g. "Y-m-d H:i:s")
            $taskId = (int) $task->id;
            $row['is_ate_task'] = isset($displayFlags['ate'][$taskId]) ? 1 : 0;
            $autoOn = ($row['is_automate_task'] ?? null) === true
                || ($row['is_automate_task'] ?? null) === 1
                || (string) ($row['is_automate_task'] ?? '') === '1'
                || (int) ($row['automate_task_id'] ?? 0) > 0;
            if ($row['is_ate_task'] !== 1 && ($autoOn || array_key_exists($taskId, $displayFlags['auto']))) {
                $row['is_automate_task'] = 1;
                $ownSchedule = trim((string) ($row['schedule_type'] ?? ''));
                $inherited = trim((string) ($displayFlags['auto'][$taskId] ?? ''));
                if ($ownSchedule === '' && $inherited !== '') {
                    $row['schedule_type'] = $inherited;
                }
            } else {
                $row['is_automate_task'] = $autoOn ? 1 : 0;
            }

            foreach ([
                'assignor_name',
                'assignor_id',
                'assignor_designation',
                'assignor_avatar',
                'assignee_name',
                'assignee_id',
                'assignee_ids',
                'assignee_designation',
                'assignee_designations',
                'assignee_count',
                'assignee_avatar',
                'assignee_avatars',
                'assignor_email',
                'assignee_email',
                'auto_delete_at',
                'auto_delete_at_human',
                'auto_delete_past',
                'auto_delete_tooltip',
                'tid_business_date',
                'has_checklist_form',
                'checklist_form_id',
                'checklist_auto_id',
                'cl_id',
            ] as $field) {
                if (isset($task->{$field})) {
                    $row[$field] = $task->{$field};
                }
            }

            $row['is_corrective_action'] = !empty($task->is_corrective_action) ? 1 : 0;
            $row['screenshots'] = $task->screenshotFilenames();
            if (empty($row['image']) && ! empty($row['screenshots'][0])) {
                $row['image'] = $row['screenshots'][0];
            }

            return $row;
        })->values();

        // Task Manager only (other screens share this endpoint): add the auto-deleted missed tasks.
        if ($request->boolean('include_missed')) {
            $onlyEmail = ($userIdFilter > 0 || $userNameFilter !== '') ? (string) ($filterUser->email ?? '') : null;
            if ($onlyEmail !== '') {
                $responseRows = $responseRows->concat(
                    $this->recentMissedGridRows($onlyEmail, $tasks->pluck('id', 'id')->all())
                )->values();
            }
        }

        return response()->json($responseRows)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache');
    }

    /**
     * @param  iterable<int, User>  $users
     * @return array{0: array<string, User>, 1: array<string, User>, 2: array<string, User>}
     */
    private function taskUserLookupMaps($users): array
    {
        $byEmail = [];
        $byName = [];
        $byFirst = [];
        foreach ($users as $user) {
            $email = strtolower(trim((string) ($user->email ?? '')));
            if ($email !== '') {
                $byEmail[$email] = $user;
            }
            $name = strtolower(trim((string) ($user->name ?? '')));
            if ($name === '') {
                continue;
            }
            $byName[$name] = $user;
            $first = strtolower(trim((string) (preg_split('/\s+/', $name, 2)[0] ?? '')));
            if ($first !== '' && ! isset($byFirst[$first])) {
                $byFirst[$first] = $user;
            }
        }

        return [$byEmail, $byName, $byFirst];
    }

    /**
     * @param  array<string, User>  $byEmail
     * @param  array<string, User>  $byName
     * @param  array<string, User>  $byFirst
     */
    private function findTaskUserFromMaps(string $value, array $byEmail, array $byName, array $byFirst): ?User
    {
        $key = strtolower(trim($value));
        if ($key === '') {
            return null;
        }
        if (isset($byEmail[$key])) {
            return $byEmail[$key];
        }
        if (isset($byName[$key])) {
            return $byName[$key];
        }
        if (! str_contains($key, ' ') && isset($byFirst[$key])) {
            return $byFirst[$key];
        }

        return null;
    }

    private function formatTaskWallClockDatetime(mixed $raw): ?string
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        $value = trim((string) $raw);
        if (preg_match('/^(\d{4}-\d{2}-\d{2})(?:[ T](\d{2}:\d{2}:\d{2}))?/', $value, $m)) {
            return $m[1].' '.($m[2] ?? '00:00:00');
        }
        try {
            return \Carbon\Carbon::parse($value)->format('Y-m-d H:i:s');
        } catch (\Throwable $e) {
            return $value;
        }
    }

    public function create()
    {
        $users = User::active()->orderBy('name')->get();
        return view('tasks.create', compact('users'));
    }

    public function store(Request $request)
    {
        // Log what we receive
        \Log::info('Task Create Request:', [
            'assignee_id' => $request->assignee_id,
            'assignee_ids' => $request->assignee_ids,
            'all_data' => $request->all()
        ]);
        
        $validated = $request->validate([
            'title' => 'nullable|string|max:1000',
            'titles' => 'nullable|array',
            'titles.*' => 'nullable|string|max:1000',
            'description' => 'nullable|string',
            'group' => 'nullable|string|max:255',
            'priority' => 'required|in:low,normal,high',
            'assignor_id' => 'required|exists:users,id',
            'assignee_id' => 'required_without:assignee_ids|nullable|exists:users,id',
            'assignee_ids' => 'required_without:assignee_id|nullable|array|min:1',
            'assignee_ids.*' => 'exists:users,id',
            'split_tasks' => 'nullable|boolean',
            'parent_task_id' => 'nullable|exists:tasks,id',
            'subtask_order' => 'nullable|integer|min:0',
            'flag_raise' => 'nullable|boolean',
            'etc_minutes' => 'nullable|integer',
            'tid' => 'nullable|date',
            'l1' => 'nullable|string',
            'l2' => 'nullable|string',
            'training_link' => 'nullable|string',
            'video_link' => 'nullable|string',
            'form_link' => 'nullable|string',
            'form_report_link' => 'nullable|string',
            'checklist_link' => 'nullable|string',
            'pl' => 'nullable|string',
            'process' => 'nullable|string',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:10240', // 10MB max
            'screenshots' => 'nullable|array|max:12',
            'screenshots.*' => 'image|mimes:jpeg,png,jpg,gif,webp|max:10240',
            'is_corrective_action' => 'nullable|boolean',
        ], [
            'assignor_id.required' => 'Please select an assignor.',
            'assignee_id.required_without' => 'Please select at least one assignee.',
            'assignee_ids.required_without' => 'Please select at least one assignee.',
            'assignee_ids.min' => 'Please select at least one assignee.',
        ]);

        $titleList = $this->requestedTaskTitles($request, (string) ($validated['title'] ?? ''));
        if ($titleList === []) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'title' => 'Please enter a task title.',
            ]);
        }
        $validated['title'] = $titleList[0];

        // Map to old table field names
        $user = Auth::user();

        // Get assignor email
        if (TaskPolicy::userCanChangeTaskAssignor($user) && $request->has('assignor_id')) {
            $assignorUser = User::find($validated['assignor_id']);
            $assignorEmail = $assignorUser ? $assignorUser->email : $user->email;
        } else {
            $assignorEmail = $user->email;
        }
        
        // Get assignee email(s) - can be multiple, comma-separated
        $assigneeEmail = null;
        $assigneeIds = $request->assignee_ids ?? [];
        
        \Log::info('📝 Assignee Processing:', [
            'has_assignee_id' => $request->has('assignee_id'),
            'assignee_id_value' => $request->assignee_id,
            'has_assignee_ids' => !empty($assigneeIds),
            'assignee_ids_value' => $assigneeIds,
            'validated_assignee_id' => $validated['assignee_id'] ?? null
        ]);
        
        if (!empty($assigneeIds) && count($assigneeIds) > 0) {
            // Multiple assignees - store as comma-separated emails
            $assigneeEmails = User::whereIn('id', $assigneeIds)->pluck('email')->toArray();
            $assigneeEmail = implode(', ', $assigneeEmails);
            \Log::info('✅ Multiple assignees selected:', [
                'count' => count($assigneeIds),
                'ids' => $assigneeIds, 
                'emails' => $assigneeEmail
            ]);
        } elseif ($request->has('assignee_id') && $validated['assignee_id']) {
            // Single assignee
            $assigneeUser = User::find($validated['assignee_id']);
            $assigneeEmail = $assigneeUser ? $assigneeUser->email : null;
            \Log::info('✅ Single assignee selected:', [
                'id' => $validated['assignee_id'], 
                'email' => $assigneeEmail
            ]);
        } else {
            \Log::warning('⚠️ No assignee provided - task will be unassigned');
        }
        
        \Log::info('💾 Final assignee to save:', ['assign_to' => $assigneeEmail]);
        
        $screenshotNames = $this->collectUploadedTaskScreenshots($request);
        $imageName = $screenshotNames[0] ?? null;
        
        // Calculate completion_date = TID + 5 days for manual tasks
        $startDate = $validated['tid'] ?? now();
        $completionDate = \Carbon\Carbon::parse($startDate)->addDays(5);
        
        // Map new fields to old table columns
        $taskData = [
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'group' => $validated['group'] ?? null,
            'priority' => $validated['priority'],
            'assignor' => $assignorEmail,
            'assign_to' => $assigneeEmail,
            'split_tasks' => $request->has('split_tasks') ? 1 : 0,
            'parent_task_id' => $validated['parent_task_id'] ?? null,
            'subtask_order' => $validated['subtask_order'] ?? 0,
            'status' => 'Todo', // Default status
            'eta_time' => $validated['etc_minutes'] ?? 10,
            'start_date' => $startDate,
            'completion_date' => $completionDate, // TID + 5 days
            'due_date' => $completionDate, // Same as completion_date
            'completion_day' => 0,
            'etc_done' => 0,
            'is_missed' => 0,
            'is_missed_track' => 0,
            'workspace' => 0,
            'order' => 0,
            'task_id' => '',
            'link1' => $validated['l1'] ?? '',
            'link2' => $validated['l2'] ?? '',
            'link3' => $validated['training_link'] ?? '',
            'link4' => $validated['video_link'] ?? '',
            'link5' => $validated['form_link'] ?? '',
            'link6' => $validated['form_report_link'] ?? '',
            'link7' => $validated['checklist_link'] ?? '',
            'link8' => $validated['pl'] ?? '',
            'link9' => $validated['process'] ?? '',
            'image' => $imageName,
            'is_data_from' => 0, // Manual entry
            'is_automate_task' => 0, // Manual task
            'task_type' => 'manual',
            'rework_reason' => '',
            'delete_rating' => 0,
            'delete_feedback' => '',
        ];

        if (Schema::hasColumn('tasks', 'is_corrective_action')) {
            $taskData['is_corrective_action'] = $request->boolean('is_corrective_action') ? 1 : 0;
        }

        $referenceLink = trim((string) $request->input('reference_link', ''));
        if ($referenceLink !== '' && Schema::hasColumn('tasks', 'reference_link')) {
            $taskData['reference_link'] = mb_substr($referenceLink, 0, 2048);
        }

        if (Schema::hasColumn('tasks', 'screenshots')) {
            $taskData['screenshots'] = $screenshotNames;
        }

        $flash = 'success';
        $message = 'Task created successfully!';
        $createdTaskIds = []; // returned in the JSON response so callers (e.g. Image Master audit) can link to the task
        $splitIntoCopies = $request->boolean('split_tasks') && count($assigneeIds) > 1;

        // Frequency is multi-select: the user may pick any combination of
        // One Time + Daily/Weekly/Monthly at once.
        $frequencies = collect((array) $request->input('task_frequency', ['one_time']))
            ->map(fn ($f) => strtolower(trim((string) $f)))
            ->filter(fn ($f) => $f !== '')
            ->unique()
            ->values()
            ->all();
        if ($frequencies === []) {
            $frequencies = ['one_time'];
        }
        $recurringFrequencies = array_values(array_intersect(['daily', 'weekly', 'monthly'], $frequencies));
        $includeOneTime = in_array('one_time', $frequencies, true) || $recurringFrequencies === [];

        $recurringMessage = '';
        if ($recurringFrequencies !== []) {
            $recurringTotal = 0;
            $perFreq = [];
            foreach ($recurringFrequencies as $freq) {
                $freqCount = $this->insertRecurringTemplates(
                    $validated,
                    $titleList,
                    $assigneeIds,
                    $assigneeEmail,
                    $assignorEmail,
                    $splitIntoCopies,
                    $freq
                );
                $recurringTotal += $freqCount;
                $perFreq[] = $freqCount.' '.$freq;
            }
            $recurringMessage = 'Scheduled '.$recurringTotal.' recurring task'.($recurringTotal === 1 ? '' : 's')
                .' ('.implode(', ', $perFreq).'). They will be generated automatically.';

            // Only recurring frequencies were chosen: nothing to add to the tasks table.
            if (! $includeOneTime) {
                if ($request->boolean('quick_create_more')) {
                    return response()->json([
                        'success' => true,
                        'message' => 'Task generated successfully! '.$recurringMessage,
                    ]);
                }
                if ($request->expectsJson()) {
                    return response()->json([
                        'success' => true,
                        'message' => $recurringMessage,
                    ]);
                }

                return redirect()->back()->with('success', $recurringMessage);
            }
        }

        if ($request->boolean('create_for_all_channels')) {
            return $this->storeTasksForEveryChannel($request, $taskData, $titleList, $recurringMessage);
        }

        if (count($titleList) > 1) {
            $created = DB::transaction(function () use ($request, $taskData, $titleList, $splitIntoCopies, $assigneeIds) {
                $created = [];
                $linkedChat = false;
                $byId = $splitIntoCopies
                    ? User::whereIn('id', $assigneeIds)->get()->keyBy('id')
                    : collect();

                foreach ($titleList as $title) {
                    $row = $taskData;
                    $row['title'] = $title;

                    if ($splitIntoCopies) {
                        foreach ($assigneeIds as $assigneeId) {
                            $person = $byId->get((int) $assigneeId);
                            if (! $person || ! $person->email) {
                                continue;
                            }
                            $copy = $row;
                            $copy['assign_to'] = $person->email;
                            $copy['split_tasks'] = 1;
                            $createdTask = $this->createManualTask($copy);
                            if (! $linkedChat) {
                                $this->linkChatMessageToTask($request, $createdTask);
                                $linkedChat = true;
                            }
                            $created[] = $createdTask;
                        }
                        continue;
                    }

                    $createdTask = $this->createManualTask($row);
                    if (! $linkedChat) {
                        $this->linkChatMessageToTask($request, $createdTask);
                        $linkedChat = true;
                    }
                    $created[] = $createdTask;
                }

                return $created;
            });

            $createdCount = count($created);
            $createdTaskIds = array_map(static fn ($t) => $t->id, $created);
            $message = 'Created '.$createdCount.' separate task'.($createdCount === 1 ? '' : 's').'. Other details are the same.';
            $notified = [];
            foreach ($created as $createdTask) {
                $emailKey = strtolower(trim((string) $createdTask->assign_to));
                if ($emailKey === '' || isset($notified[$emailKey])) {
                    continue;
                }
                $notified[$emailKey] = true;
                try {
                    $this->taskWhatsApp->notifyNewTaskAssigned($createdTask);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Task WhatsApp notify new assigned failed: '.$e->getMessage());
                    $message .= ' WhatsApp send failed. Check logs.';
                    $flash = 'warning';
                }
            }
        } elseif ($splitIntoCopies) {
            $byId = User::whereIn('id', $assigneeIds)->get()->keyBy('id');
            $created = [];
            $linkedChat = false;
            foreach ($assigneeIds as $assigneeId) {
                $person = $byId->get((int) $assigneeId);
                if (! $person || ! $person->email) {
                    continue;
                }
                $copy = $taskData;
                $copy['assign_to'] = $person->email;
                $copy['split_tasks'] = 1;
                $createdTask = $this->createManualTask($copy);
                if (! $linkedChat) {
                    $this->linkChatMessageToTask($request, $createdTask);
                    $linkedChat = true;
                }
                $created[] = $createdTask;
            }

            $createdTaskIds = array_map(static fn ($t) => $t->id, $created);
            $message = 'Split into '.count($created).' tasks. Each assignee has their own copy.';
            $sent = 0;
            foreach ($created as $createdTask) {
                try {
                    if ($this->taskWhatsApp->notifyNewTaskAssigned($createdTask) === 'sent') {
                        $sent++;
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Task WhatsApp notify new assigned failed: '.$e->getMessage());
                    $message .= ' WhatsApp send failed. Check logs.';
                    $flash = 'warning';
                }
            }
            if ($sent > 0) {
                $message .= ' WhatsApp notification sent to '.$sent.' assignee'.($sent === 1 ? '' : 's').'.';
            }
        } else {
            $task = $this->createManualTask($taskData);
            $createdTaskIds = [$task->id];
            $this->linkChatMessageToTask($request, $task);

            if ($assigneeEmail) {
                try {
                    $status = $this->taskWhatsApp->notifyNewTaskAssigned($task);
                    if ($status === 'skipped_no_phone') {
                        $message .= ' WhatsApp not sent: assignee has no phone. Add "phone" (digits + country code) in user profile for delivery.';
                        $flash = 'warning';
                    } elseif ($status === 'skipped_no_user') {
                        $message .= ' WhatsApp not sent: assignee user not found.';
                        $flash = 'warning';
                    } elseif ($status === 'sent') {
                        $message .= ' WhatsApp notification sent to assignee.';
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Task WhatsApp notify new assigned failed: '.$e->getMessage());
                    $message .= ' WhatsApp send failed. Check logs.';
                    $flash = 'warning';
                }
            }
        }

        if ($recurringMessage !== '') {
            $message = rtrim($message).' '.$recurringMessage;
        }

        if ($request->boolean('quick_create_more')) {
            $detail = $message;
            if (str_starts_with($detail, 'Task created successfully!')) {
                $detail = trim(substr($detail, strlen('Task created successfully!')));
            }
            $displayMessage = 'Task generated successfully!' . ($detail !== '' ? ' ' . $detail : '');

            return response()->json([
                'success' => true,
                'message' => $displayMessage,
                'task_ids' => $createdTaskIds,
            ]);
        }

        // AJAX (shared Add/Edit side panel on the task list) expects JSON.
        if ($request->expectsJson()) {
            return response()->json([
                'success' => $flash !== 'error',
                'message' => $message,
                'task_ids' => $createdTaskIds,
            ]);
        }

        return redirect()->back()->with($flash, $message);
    }

    /**
     * Restored dumps often drop AUTO_INCREMENT on tasks.id (SQLSTATE 1364).
     */
    private ?bool $tasksIdAutoIncrements = null;

    private ?int $nextManualTaskId = null;

    private function createManualTask(array $data): Task
    {
        $task = new Task($data);
        if (! $this->tasksTableIdAutoIncrements()) {
            $task->incrementing = false;
            $task->id = $this->allocateManualTaskId();
        }
        $task->save();

        return $task;
    }

    private function tasksTableIdAutoIncrements(): bool
    {
        if ($this->tasksIdAutoIncrements !== null) {
            return $this->tasksIdAutoIncrements;
        }

        try {
            $col = DB::selectOne("SHOW COLUMNS FROM `tasks` WHERE Field = 'id'");
            $extra = strtolower((string) ($col->Extra ?? ''));
            $this->tasksIdAutoIncrements = str_contains($extra, 'auto_increment');
        } catch (\Throwable) {
            $this->tasksIdAutoIncrements = true;
        }

        return $this->tasksIdAutoIncrements;
    }

    private function allocateManualTaskId(): int
    {
        if ($this->nextManualTaskId === null) {
            $max = (int) (DB::table('tasks')->max('id') ?? 0);
            if (Schema::hasTable('deleted_tasks')) {
                $max = max($max, (int) (DB::table('deleted_tasks')->max('id') ?? 0));
            }
            $this->nextManualTaskId = $max + 1;
        }

        return $this->nextManualTaskId++;
    }

    /**
     * Recurring tasks become automate_tasks templates; the scheduler creates the
     * actual task instances. One template per title (and per assignee when split).
     *
     * @param  array<string, mixed>  $validated
     * @param  list<string>  $titleList
     * @param  list<int|string>  $assigneeIds
     */
    /**
     * Create recurring automate_tasks templates for a single frequency.
     *
     * @return int Number of templates created.
     */
    private function insertRecurringTemplates(
        array $validated,
        array $titleList,
        array $assigneeIds,
        ?string $assigneeEmail,
        string $assignorEmail,
        bool $splitIntoCopies,
        string $frequency
    ): int {
        $priority = ucfirst((string) ($validated['priority'] ?? 'normal'));
        $scheduleTime = $frequency === 'daily'
            ? TaskBusinessTime::dailyGenerateTime()
            : '12:00';
        $scheduleDays = '';
        if ($frequency === 'weekly') {
            $scheduleDays = AutomatedTaskSchedule::resolveWeeklyDays(null);
        } elseif ($frequency === 'monthly') {
            $scheduleDays = '1';
        } elseif ($frequency === 'daily') {
            $scheduleDays = AutomatedTaskSchedule::dailyDaysForAssignee('', $assigneeEmail);
        }

        $startDate = $validated['tid'] ?? now();

        $base = [
            'group' => $validated['group'] ?? null,
            'priority' => $priority,
            'description' => $validated['description'] ?? '',
            'assignor' => $assignorEmail,
            'eta_time' => $validated['etc_minutes'] ?? 10,
            'start_date' => $startDate,
            'due_date' => $startDate,
            'schedule_type' => $frequency,
            'schedule_time' => $scheduleTime,
            'schedule_days' => $scheduleDays,
            'status' => 'Todo',
            'link1' => $validated['l1'] ?? '',
            'link2' => $validated['l2'] ?? '',
            'link3' => $validated['training_link'] ?? '',
            'link4' => $validated['video_link'] ?? '',
            'link5' => $validated['form_link'] ?? '',
            'link6' => $validated['form_report_link'] ?? '',
            'link7' => $validated['checklist_link'] ?? '',
            'link8' => $validated['pl'] ?? '',
            'link9' => $validated['process'] ?? '',
            'workspace' => 0,
            'order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        $byId = $splitIntoCopies
            ? User::whereIn('id', $assigneeIds)->get()->keyBy('id')
            : collect();

        $count = DB::transaction(function () use ($base, $titleList, $splitIntoCopies, $assigneeIds, $byId, $assigneeEmail) {
            $count = 0;
            foreach ($titleList as $title) {
                if ($splitIntoCopies) {
                    foreach ($assigneeIds as $assigneeId) {
                        $person = $byId->get((int) $assigneeId);
                        if (! $person || ! $person->email) {
                            continue;
                        }
                        $row = $base;
                        $row['title'] = $title;
                        $row['assign_to'] = $person->email;
                        $row['split_tasks'] = 1;
                        if (($row['schedule_type'] ?? '') === 'daily') {
                            $row['schedule_days'] = AutomatedTaskSchedule::dailyDaysForAssignee($row['schedule_days'] ?? '', $person->email);
                        }
                        DB::table('automate_tasks')->insert($row);
                        $count++;
                    }
                    continue;
                }

                $row = $base;
                $row['title'] = $title;
                $row['assign_to'] = $assigneeEmail;
                $row['split_tasks'] = 0;
                if (($row['schedule_type'] ?? '') === 'daily') {
                    $row['schedule_days'] = AutomatedTaskSchedule::dailyDaysForAssignee($row['schedule_days'] ?? '', $assigneeEmail);
                }
                DB::table('automate_tasks')->insert($row);
                $count++;
            }

            return $count;
        });

        return $count;
    }

    /**
     * @return list<string>
     */
    private function requestedTaskTitles(Request $request, string $fallback): array
    {
        $titles = collect($request->input('titles', []))
            ->map(fn ($title) => trim((string) $title))
            ->filter(fn ($title) => $title !== '')
            ->map(fn ($title) => mb_substr($title, 0, 1000))
            ->values()
            ->all();

        if ($titles === [] && trim($fallback) !== '') {
            $titles = [mb_substr(trim($fallback), 0, 1000)];
        }

        return $titles;
    }

    /**
     * One task per active channel, and one more for each extra title.
     * Group is that channel's name. Other details stay the same.
     *
     * @param  list<string>  $titleList
     */
    private function storeTasksForEveryChannel(Request $request, array $taskData, array $titleList, string $recurringMessage = ''): JsonResponse
    {
        $channelNames = ChannelMaster::query()
            ->whereRaw('LOWER(TRIM(status)) = ?', ['active'])
            ->orderBy('id')
            ->pluck('channel')
            ->map(fn ($name) => trim((string) $name))
            ->filter(fn ($name) => $name !== '')
            ->unique(fn ($name) => mb_strtolower($name))
            ->values();

        if ($channelNames->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'No active channels found.',
            ], 422);
        }

        $created = DB::transaction(function () use ($request, $taskData, $channelNames, $titleList) {
            $created = [];
            $linkedChat = false;

            foreach ($channelNames as $channelName) {
                foreach ($titleList as $title) {
                    $copy = $taskData;
                    $copy['title'] = $title;
                    $copy['group'] = mb_substr($channelName, 0, 255);
                    $copy['split_tasks'] = 0;
                    $createdTask = $this->createManualTask($copy);
                    if (! $linkedChat) {
                        $this->linkChatMessageToTask($request, $createdTask);
                        $linkedChat = true;
                    }
                    $created[] = $createdTask;
                }
            }

            return $created;
        });

        $channelCount = $channelNames->count();
        $createdCount = count($created);
        $message = 'Created '.$createdCount.' task'.($createdCount === 1 ? '' : 's')
            .' across '.$channelCount.' channel'.($channelCount === 1 ? '' : 's')
            .'. Group is the channel name.';

        $flash = 'success';
        $notified = [];
        foreach ($created as $createdTask) {
            $emailKey = strtolower(trim((string) $createdTask->assign_to));
            if ($emailKey === '' || isset($notified[$emailKey])) {
                continue;
            }
            $notified[$emailKey] = true;
            try {
                $this->taskWhatsApp->notifyNewTaskAssigned($createdTask);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Task WhatsApp notify new assigned failed: '.$e->getMessage());
                $message .= ' WhatsApp send failed. Check logs.';
                $flash = 'warning';
            }
        }

        if ($recurringMessage !== '') {
            $message = rtrim($message).' '.$recurringMessage;
        }

        return response()->json([
            'success' => $flash !== 'error',
            'message' => $message,
        ]);
    }

    private function linkChatMessageToTask(Request $request, Task $task): void
    {
        $messageId = (int) $request->input('chat_message_id', 0);
        if ($messageId < 1 || ! Schema::hasTable('chat_messages') || ! Schema::hasColumn('chat_messages', 'task_id')) {
            return;
        }

        $message = ChatMessage::query()->find($messageId);
        $user = Auth::user();
        if (! $message || ! $user) {
            return;
        }

        $isMember = ChatChannelMember::query()
            ->where('channel_id', $message->channel_id)
            ->where('user_id', $user->id)
            ->exists();
        if (! $isMember || $message->task_id) {
            return;
        }

        $message->task_id = $task->id;
        $message->save();
    }

    public function show($id)
    {
        try {
            $task = Task::findOrFail($id);
            
            // Anyone who can attach links may load the task so the links editor can open.
            $this->authorize('updateLinks', $task);
            
            // Map email to names for display
            $taskData = $task->toArray();
            
            if ($task->assignor) {
                $assignorUser = TaskPolicy::findUserForAssignorValue($task->assignor);
                $taskData['assignor_name'] = $assignorUser ? $assignorUser->name : $task->assignor;
                $taskData['assignor_id'] = $assignorUser ? $assignorUser->id : null;
            } else {
                $taskData['assignor_id'] = null;
            }
            
            if ($task->assign_to) {
                $assigneeUser = User::where('email', $task->assign_to)->first();
                $taskData['assignee_name'] = $assigneeUser ? $assigneeUser->name : $task->assign_to;
            }

            // Ensure view modal gets link fields (support both training_link column and link3-7)
            $taskData['training_link'] = $task->getAttribute('training_link') ?: $task->getAttribute('link3') ?: '';
            $taskData['video_link'] = $task->getAttribute('video_link') ?: $task->getAttribute('link4') ?: '';
            $taskData['form_link'] = $task->getAttribute('form_link') ?: $task->getAttribute('link5') ?: '';
            $taskData['form_report_link'] = $task->getAttribute('form_report_link') ?: $task->getAttribute('link6') ?: '';
            $taskData['checklist_link'] = $task->getAttribute('checklist_link') ?: $task->getAttribute('link7') ?: '';
            // L1/L2 stored as link1/link2; PL/process stored as link8/link9 in DB
            $taskData['l1'] = $task->getAttribute('link1') ?: $task->getAttribute('l1') ?: '';
            $taskData['l2'] = $task->getAttribute('link2') ?: $task->getAttribute('l2') ?: '';
            $taskData['pl'] = $task->getAttribute('link8') ?: $task->getAttribute('pl') ?: '';
            $taskData['process'] = $task->getAttribute('link9') ?: $task->getAttribute('process') ?: '';
            $taskData['report'] = $task->getAttribute('report') ?: '';
            $taskData['reference_link'] = $task->getAttribute('reference_link') ?: '';
            $taskData['screenshots'] = $task->screenshotFilenames();
            if (empty($taskData['image']) && ! empty($taskData['screenshots'][0])) {
                $taskData['image'] = $taskData['screenshots'][0];
            }

            $clMeta = AutomatedTaskChecklistIds::metaForAutomateTask((int) $task->automate_task_id);
            if (! $clMeta) {
                $ateHolder = \App\Support\Ace\AceForms::checklistHoldersFor([$task])[(int) $task->id] ?? null;
                if ($ateHolder) {
                    $clMeta = AutomatedTaskChecklistIds::metaForAutomateTask($ateHolder);
                    $taskData['checklist_auto_id'] = $ateHolder;
                }
            }
            $taskData['has_checklist_form'] = (bool) $clMeta;
            $taskData['checklist_form_id'] = $clMeta['form_id'] ?? null;
            $taskData['cl_id'] = $clMeta['cl_id'] ?? ($task->cl_id ?? null);

            return response()->json($taskData);
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            return response()->json(['error' => 'Unauthorized'], 403);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Task not found or error loading: ' . $e->getMessage()], 500);
        }
    }

    /**
     * List subtasks for a given parent task.
     */
    public function subtasks($id)
    {
        try {
            $task = Task::findOrFail($id);
            $this->authorize('view', $task);

            $subtasks = Task::where('parent_task_id', $id)
                ->whereNull('deleted_at')
                ->orderBy('subtask_order')
                ->orderBy('id')
                ->get();

            return response()->json($subtasks);
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            return response()->json(['error' => 'Unauthorized'], 403);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Task not found or error loading subtasks: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Create a subtask under a parent task. Each subtask is a normal task row
     * with its own ID and full task functionality.
     */
    public function storeSubtask(Request $request, $id)
    {
        try {
            $parent = Task::findOrFail($id);
            $this->authorize('view', $parent);

            $validated = $request->validate([
                'title' => 'required|string|max:1000',
                'description' => 'nullable|string',
                'priority' => 'required|in:low,normal,high',
                'assignee_id' => 'nullable|exists:users,id',
                'etc_minutes' => 'nullable|integer',
                'tid' => 'nullable|date',
            ]);

            $user = Auth::user();
            $assignorEmail = $user->email;
            $assigneeEmail = null;
            if (! empty($validated['assignee_id'])) {
                $assigneeUser = User::find($validated['assignee_id']);
                $assigneeEmail = $assigneeUser ? $assigneeUser->email : null;
            }

            $startDate = $validated['tid'] ?? now();
            $completionDate = \Carbon\Carbon::parse($startDate)->addDays(5);

            $maxOrder = (int) Task::where('parent_task_id', $id)->max('subtask_order');

            $subtask = Task::create([
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'group' => $parent->group,
                'priority' => $validated['priority'],
                'assignor' => $assignorEmail,
                'assign_to' => $assigneeEmail,
                'parent_task_id' => $id,
                'subtask_order' => $maxOrder + 1,
                'status' => 'Todo',
                'eta_time' => $validated['etc_minutes'] ?? 10,
                'start_date' => $startDate,
                'completion_date' => $completionDate,
                'due_date' => $completionDate,
                'completion_day' => 0,
                'etc_done' => 0,
                'is_missed' => 0,
                'is_missed_track' => 0,
                'workspace' => 0,
                'order' => 0,
                'task_id' => '',
                'link1' => '',
                'link2' => '',
                'link3' => '',
                'link4' => '',
                'link5' => '',
                'link6' => '',
                'link7' => '',
                'link8' => '',
                'link9' => '',
                'is_data_from' => 0,
                'is_automate_task' => ! empty($parent->is_automate_task) ? 1 : 0,
                'task_type' => ! empty($parent->is_automate_task) ? 'automate_task' : 'manual',
                'schedule_type' => $parent->schedule_type,
                'rework_reason' => '',
                'delete_rating' => 0,
                'delete_feedback' => '',
            ]);
            $aceRunId = \App\Support\AteTaskLinks::runIdFor($parent);
            if ($aceRunId && \Illuminate\Support\Facades\Schema::hasColumn('tasks', 'ace_run_id')) {
                $subtask->ace_run_id = $aceRunId;
                $subtask->save();
            }

            return response()->json([
                'success' => true,
                'message' => 'Subtask created successfully.',
                'subtask' => $subtask,
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['success' => false, 'errors' => $e->errors()], 422);
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            return response()->json(['success' => false, 'error' => 'Unauthorized'], 403);
        } catch (\Exception $e) {
            \Log::error('storeSubtask failed', ['parent_id' => $id, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'error' => 'Failed to create subtask: ' . $e->getMessage()], 500);
        }
    }

    public function edit($id)
    {
        $taskModel = Task::findOrFail($id);

        // Assignees may also open the edit page, but only to attach
        // links — non-link fields are locked in the view + on update().
        $this->authorize('updateLinks', $taskModel);
        $canEditAll = Auth::user()->can('update', $taskModel);

        $users = User::all();
        
        // Create a data object with all mapped fields for the form
        $task = (object)[
            'id' => $taskModel->id,
            'title' => $taskModel->title,
            'description' => $taskModel->description,
            'group' => $taskModel->group,
            'priority' => $taskModel->priority,
            'assignor_id' => null,
            'assignee_id' => null,
            'split_tasks' => $taskModel->split_tasks,
            'flag_raise' => $taskModel->flag_raise ?? 0,
            'etc_minutes' => $taskModel->eta_time ?? 10,
            'tid' => $taskModel->start_date,
            'l1' => $taskModel->link1 ?? '',
            'l2' => $taskModel->link2 ?? '',
            'training_link' => $taskModel->link3 ?? '',
            'video_link' => $taskModel->link4 ?? '',
            'form_link' => $taskModel->link5 ?? '',
            'form_report_link' => $taskModel->link6 ?? '',
            'checklist_link' => $taskModel->link7 ?? '',
            'pl' => $taskModel->link8 ?? '',
            'process' => $taskModel->link9 ?? '',
            'image' => $taskModel->image,
            'assignor' => $taskModel->assignor,
            'assign_to' => $taskModel->assign_to,
            'is_corrective_action' => (bool) ($taskModel->is_corrective_action ?? false),
        ];
        
        // Map assignor (email or older display-name rows) to user IDs for the form
        if ($taskModel->assignor) {
            $assignorUser = TaskPolicy::findUserForAssignorValue($taskModel->assignor);
            $task->assignor_id = $assignorUser ? $assignorUser->id : null;
        }
        
        if ($taskModel->assign_to) {
            // Handle potentially multiple emails (comma-separated) - take the first one
            $assignToEmail = trim($taskModel->assign_to);
            
            // If there are multiple emails, take the first one
            if (strpos($assignToEmail, ',') !== false) {
                $emails = array_map('trim', explode(',', $assignToEmail));
                $assignToEmail = $emails[0];
            }
            
            $assigneeUser = User::where('email', $assignToEmail)->first();
            $task->assignee_id = $assigneeUser ? $assigneeUser->id : null;
        }
        
        // Active people only, but keep whoever is already saved on this task selectable.
        $users = User::activeOrIds([$task->assignor_id, $task->assignee_id])->orderBy('name')->get();

        $editor = Auth::user();
        $canDeleteCorrectiveTasks = TaskPolicy::userCanDeleteCorrectiveTasks($editor);
        $canDeleteThisTask = TaskPolicy::userCanDeleteTask($editor, $taskModel);
        $canChangeTaskAssignor = TaskPolicy::userCanReassignTaskAssignor($editor, $taskModel);

        return view('tasks.edit', compact('task', 'users', 'canEditAll', 'canDeleteCorrectiveTasks', 'canDeleteThisTask', 'canChangeTaskAssignor'));
    }

    public function update(Request $request, $id)
    {
        $task = Task::findOrFail($id);

        // Assignor / admin / president override gets full edit access.
        // Assignees may only attach links, and we silently drop any other
        // fields they try to submit so a tampered form can't reassign or
        // change the date / title / group.
        $this->authorize('updateLinks', $task);
        $user = Auth::user();
        $canEditAll = $user->can('update', $task);

        if ($canEditAll) {
            $validated = $request->validate([
                'title' => 'required|string|max:1000',
                'description' => 'nullable|string',
                'group' => 'nullable|string|max:255',
                'priority' => 'required|in:low,normal,high',
                'assignor_id' => 'required|exists:users,id',
                'assignee_id' => 'required_without:assignee_ids|nullable|exists:users,id',
                'assignee_ids' => 'required_without:assignee_id|nullable|array|min:1',
                'assignee_ids.*' => 'exists:users,id',
                'split_tasks' => 'nullable|boolean',
                'flag_raise' => 'nullable|boolean',
                'is_corrective_action' => 'nullable|boolean',
                'etc_minutes' => 'nullable|integer',
                'tid' => 'nullable|date',
                'l1' => 'nullable|string',
                'l2' => 'nullable|string',
                'training_link' => 'nullable|string',
                'video_link' => 'nullable|string',
                'form_link' => 'nullable|string',
                'form_report_link' => 'nullable|string',
                'checklist_link' => 'nullable|string',
                'pl' => 'nullable|string',
                'process' => 'nullable|string',
                'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:10240', // 10MB max
                'screenshots' => 'nullable|array|max:12',
                'screenshots.*' => 'image|mimes:jpeg,png,jpg,gif,webp|max:10240',
                'existing_screenshots' => 'nullable|array',
                'existing_screenshots.*' => 'nullable|string|max:255',
            ], [
                'assignor_id.required' => 'Please select an assignor.',
                'assignee_id.required_without' => 'Please select at least one assignee.',
                'assignee_ids.required_without' => 'Please select at least one assignee.',
                'assignee_ids.min' => 'Please select at least one assignee.',
            ]);
        } else {
            // Assignee-only: links are the only thing they can change.
            $validated = $request->validate([
                'l1' => 'nullable|string',
                'l2' => 'nullable|string',
                'training_link' => 'nullable|string',
                'video_link' => 'nullable|string',
                'form_link' => 'nullable|string',
                'form_report_link' => 'nullable|string',
                'checklist_link' => 'nullable|string',
                'pl' => 'nullable|string',
                'process' => 'nullable|string',
            ]);
        }

        $splitIntoCopies = false;
        $assigneeIds = [];
        $assigneesById = collect();
        $keepAssigneeId = null;

        if ($canEditAll) {
            // Get assignor email (the current assignor or president may reassign it)
            if (TaskPolicy::userCanReassignTaskAssignor($user, $task) && $request->has('assignor_id')) {
                $assignorUser = User::find($validated['assignor_id']);
                $assignorEmail = $assignorUser ? $assignorUser->email : $task->assignor;
            } else {
                $assignorEmail = $task->assignor;
            }

            // Get assignee email. Split keeps this task on one person and copies it for the rest.
            $assigneeIds = array_values(array_unique(array_map('intval', (array) $request->input('assignee_ids', []))));
            $assigneeIds = array_values(array_filter($assigneeIds));
            if ($assigneeIds === [] && ! empty($validated['assignee_id'])) {
                $assigneeIds = [(int) $validated['assignee_id']];
            }
            $assigneesById = $assigneeIds === []
                ? collect()
                : User::whereIn('id', $assigneeIds)->get()->keyBy('id');
            $splitIntoCopies = $request->boolean('split_tasks') && count($assigneeIds) > 1;
            $keepAssigneeId = $assigneeIds[0] ?? null;

            $assigneeEmail = $task->assign_to;
            if ($splitIntoCopies) {
                $currentEmails = array_map(
                    fn ($email) => strtolower(trim((string) $email)),
                    explode(',', (string) $task->assign_to)
                );
                foreach ($assigneeIds as $assigneeId) {
                    $person = $assigneesById->get($assigneeId);
                    if ($person && in_array(strtolower((string) $person->email), $currentEmails, true)) {
                        $keepAssigneeId = $assigneeId;
                        break;
                    }
                }
                $keepPerson = $assigneesById->get($keepAssigneeId);
                $assigneeEmail = $keepPerson ? $keepPerson->email : null;
            } elseif ($assigneesById->isNotEmpty()) {
                $assigneeEmail = $assigneesById
                    ->sortBy(fn ($person) => array_search((int) $person->id, $assigneeIds, true))
                    ->pluck('email')
                    ->filter()
                    ->implode(', ');
            } elseif ($request->has('assignee_id')) {
                $assigneeEmail = null;
            }

            $screenshotNames = $this->mergeTaskScreenshotsFromRequest($task, $request);
            $imageName = $screenshotNames[0] ?? null;

            $updateData = [
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'group' => $validated['group'] ?? null,
                'priority' => $validated['priority'],
                'assignor' => $assignorEmail,
                'assign_to' => $assigneeEmail,
                'split_tasks' => $request->has('split_tasks') ? 1 : 0,
                'eta_time' => $validated['etc_minutes'] ?? $task->eta_time,
                'start_date' => $validated['tid'] ?? $task->start_date,
                'link1' => $validated['l1'] ?? '',
                'link2' => $validated['l2'] ?? '',
                'link3' => $validated['training_link'] ?? '',
                'link4' => $validated['video_link'] ?? '',
                'link5' => $validated['form_link'] ?? '',
                'link6' => $validated['form_report_link'] ?? '',
                'link7' => $validated['checklist_link'] ?? '',
                'link8' => $validated['pl'] ?? '',
                'link9' => $validated['process'] ?? '',
                'image' => $imageName,
            ];

            if (Schema::hasColumn('tasks', 'screenshots')) {
                $updateData['screenshots'] = $screenshotNames;
            }

            if (Schema::hasColumn('tasks', 'is_corrective_action')) {
                $updateData['is_corrective_action'] = $request->boolean('is_corrective_action') ? 1 : 0;
            }

            $assigneeEmailForNotify = $assigneeEmail;
        } else {
            // Anyone who is not the assignor/president can only change link fields
            // (never the title / description / group / dates). Everything else stays as-is,
            // and a link field that was not submitted keeps its current value.
            $linkMap = [
                'link1' => 'l1',
                'link2' => 'l2',
                'link3' => 'training_link',
                'link4' => 'video_link',
                'link5' => 'form_link',
                'link6' => 'form_report_link',
                'link7' => 'checklist_link',
                'link8' => 'pl',
                'link9' => 'process',
            ];
            $updateData = [];
            foreach ($linkMap as $column => $field) {
                $updateData[$column] = $request->has($field)
                    ? ($validated[$field] ?? '')
                    : ($task->{$column} ?? '');
            }

            $assigneeEmailForNotify = $task->assign_to;
        }

        $relevantChanged = $this->taskDetailsChanged($task, $updateData);

        $task->update($updateData);

        if ($relevantChanged && $assigneeEmailForNotify) {
            try {
                $this->taskWhatsApp->notifyTaskUpdated($task->fresh());
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Task WhatsApp notify updated failed: ' . $e->getMessage());
            }
        }

        $splitCount = 1;
        if ($canEditAll && $splitIntoCopies) {
            foreach ($assigneeIds as $assigneeId) {
                if ((int) $assigneeId === (int) $keepAssigneeId) {
                    continue;
                }
                $person = $assigneesById->get((int) $assigneeId);
                if (! $person || ! $person->email) {
                    continue;
                }
                $clone = $task->fresh()->replicate();
                $clone->assign_to = $person->email;
                $clone->status = 'Todo';
                $clone->etc_done = 0;
                $clone->is_missed = 0;
                $clone->is_missed_track = 0;
                $clone->split_tasks = 1;
                // Keep the automated / ATE identity. Clearing it left every executive
                // except the one who stayed on the original row with a plain white task.
                $clone->automate_task_id = null;
                $aceRunId = \App\Support\AteTaskLinks::runIdFor($task);
                if ($aceRunId && \Illuminate\Support\Facades\Schema::hasColumn('tasks', 'ace_run_id')) {
                    $clone->ace_run_id = $aceRunId;
                }
                $clone->report = '';
                $clone->rework_reason = '';
                if (array_key_exists('close_count', $clone->getAttributes())) {
                    $clone->setAttribute('close_count', null);
                }
                $clone->save();
                $splitCount++;
                try {
                    $this->taskWhatsApp->notifyNewTaskAssigned($clone);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Task WhatsApp notify split copy failed: '.$e->getMessage());
                }
            }
        }

        $savedMessage = ! $canEditAll
            ? 'Links saved successfully!'
            : ($splitCount > 1
                ? 'Split into '.$splitCount.' tasks. Each assignee has their own copy.'
                : 'Task updated successfully!');

        // AJAX (shared Add/Edit side panel on the task list) expects JSON.
        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $savedMessage,
            ]);
        }

        return redirect()->route('tasks.index')->with('success', $savedMessage);
    }

    public function destroy($id)
    {
        $task = Task::findOrFail($id);
        $user = Auth::user();

        // Checked before authorize() so Gate::before cannot restore delete-any for seniors or super-admins.
        if (! TaskPolicy::userCanDeleteTask($user, $task)) {
            if (TaskPolicy::taskIsCorrectiveAction($task)) {
                $message = 'Corrective action tasks can only be deleted by the assignee or president@5core.com.';
            } else {
                $message = 'You can only delete tasks you assigned.';
            }

            return response()->json([
                'success' => false,
                'message' => $message,
            ], 403);
        }

        $this->authorize('delete', $task);

        // Cascade soft-delete any subtasks so they don't become orphaned.
        $subtasks = Task::where('parent_task_id', $task->id)->get();

        $this->deleteTaskScreenshotFiles($task->screenshotFilenames());

        // Save task to deleted_tasks before deletion
        $this->saveDeletedTask($task);
        $task->delete();

        $skippedCaSubtasks = 0;
        $deletedSubtasks = 0;
        foreach ($subtasks as $subtask) {
            if (TaskPolicy::taskIsCorrectiveAction($subtask)
                && ! TaskPolicy::userCanDeleteTask($user, $subtask)) {
                $skippedCaSubtasks++;
                continue;
            }
            $this->saveDeletedTask($subtask);
            $subtask->delete();
            $deletedSubtasks++;
        }

        if ($deletedSubtasks === 0) {
            $message = 'Task deleted successfully!';
        } else {
            $message = 'Task and ' . $deletedSubtasks . ' subtask(s) deleted successfully!';
        }
        if ($skippedCaSubtasks > 0) {
            $message .= ' '.$skippedCaSubtasks.' corrective action subtask(s) were left — only the assignee or president@5core.com can delete those.';
        }

        return response()->json(['success' => true, 'message' => $message]);
    }

    /**
     * Auto-deleted missed tasks of the last 30 days, on their own page.
     */
    public function missedIndex()
    {
        return view('tasks.missed');
    }

    public function missedData(): JsonResponse
    {
        $liveIds = Task::query()->pluck('id', 'id')->all();

        return response()->json($this->recentMissedGridRows(null, $liveIds))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    /**
     * Remove an auto-deleted missed row from /tasks/missed. These rows are already in deleted_tasks.
     */
    public function destroyMissed($id)
    {
        $task = DeletedTask::query()
            ->where('is_missed', 1)
            ->findOrFail($id);
        $user = Auth::user();

        if (! $user || ! TaskPolicy::userCanDeleteDeletedTask($user, $task)) {
            $message = ! empty($task->is_corrective_action)
                ? 'Corrective action tasks can only be deleted by the assignee or president@5core.com.'
                : 'You can only delete tasks you assigned.';

            return response()->json([
                'success' => false,
                'message' => $message,
            ], 403);
        }

        $task->delete();

        return response()->json([
            'success' => true,
            'message' => 'Missed task deleted successfully!',
        ]);
    }

    /**
     * Open (or create) the task's discussion chat between the opener and the task's assignor/assignee(s).
     */
    public function openChat($id): JsonResponse
    {
        $task = Task::findOrFail($id);
        $user = Auth::user();
        abort_unless($user, 403);

        $people = \App\Support\ChatWorkspace::taskPeopleIds($task);
        if (! in_array((int) $user->id, $people, true) && ! Gate::forUser($user)->allows('view', $task)) {
            return response()->json(['success' => false, 'message' => 'You can only open chats for tasks you assigned or are assigned to.'], 403);
        }
        if ($people === [] || $people === [(int) $user->id]) {
            return response()->json(['success' => false, 'message' => 'This task has no other assignor or assignee to chat with.'], 422);
        }

        $channel = \App\Support\ChatWorkspace::taskChannel($task, $user);

        return response()->json([
            'success' => true,
            'channel_id' => (int) $channel->id,
            'url' => url('/chat?channel='.(int) $channel->id),
        ]);
    }

    /**
     * Checklist form linked to a task via automate_task_id (for Mark as Done modal).
     */
    public function doneChecklist($id): JsonResponse
    {
        $task = Task::findOrFail($id);
        $this->authorize('updateStatus', $task);

        $form = $this->checklistFormForTask($task);

        $questions = ($form && is_array($form->questions)) ? $form->questions : [];
        $hasChecklist = $form && count($questions) > 0;

        return response()->json([
            'task_id' => $task->id,
            'automate_task_id' => $task->automate_task_id,
            'has_checklist' => $hasChecklist,
            'form' => $hasChecklist ? [
                'id' => $form->id,
                'cl_id' => AutomatedTaskChecklistIds::ensureOnForm($form),
                'title' => $form->title,
                'questions' => $questions,
            ] : null,
        ]);
    }

    /**
     * Saved checklist ticks for a task that was already marked Done.
     * Visible to the assignor (view), so the boxes do not open blank.
     */
    public function doneChecklistReview($id): JsonResponse
    {
        $task = Task::findOrFail($id);
        $this->authorize('view', $task);

        $form = $this->checklistFormForTask($task);
        $questions = ($form && is_array($form->questions)) ? $form->questions : [];
        $hasChecklist = $form && count($questions) > 0;

        $answers = null;
        $source = null;
        if ($hasChecklist) {
            $linked = $this->linkedChecklistSubmission($task);
            if ($linked && is_array($linked->answers) && $linked->answers !== []) {
                $answers = $linked->answers;
                $source = 'submission';
            } else {
                $parsed = TaskDoneChecklistReview::answersFromReport($questions, (string) ($task->report ?? ''));
                if ($parsed !== []) {
                    $answers = $parsed;
                    $source = 'report';
                }
            }
        }

        return response()->json([
            'task_id' => (int) $task->id,
            'status' => $task->status,
            'has_checklist' => $hasChecklist,
            'has_saved_answers' => is_array($answers) && $answers !== [],
            'readonly' => in_array((string) $task->status, ['Done', 'Archived'], true),
            'source' => $source,
            'answers' => $answers ?: (object) [],
            'form' => $hasChecklist ? [
                'id' => $form->id,
                'cl_id' => $form->cl_id ?: AutomatedTaskChecklistIds::format((int) $form->id),
                'title' => $form->title,
                'questions' => $questions,
            ] : null,
        ]);
    }

    /**
     * Mark a task Done with checklist (if linked) or normal completion report.
     */
    public function complete(Request $request, $id): JsonResponse
    {
        $task = Task::findOrFail($id);
        $this->authorize('updateStatus', $task);

        if ($task->status === 'Done') {
            return response()->json([
                'message' => 'This task is already marked as Done.',
            ], 422);
        }

        $this->mergeEmptyReferenceLink($request);
        $request->merge(['report' => trim((string) $request->input('report', ''))]);
        $partial = $this->partialCompletionInput($request);

        $form = $this->checklistFormForTask($task);
        $questions = ($form && is_array($form->questions)) ? $form->questions : [];
        $hasChecklist = $form && count($questions) > 0;

        if ($hasChecklist) {
            $validated = $request->validate([
                'checklist_answers' => 'required|array',
                'reference_link' => 'nullable|url|max:2048',
                'remarks' => 'nullable|string|max:5000',
                'atc' => 'required|integer|min:1|digits_between:1,10',
            ]);
        } else {
            $validated = $request->validate([
                'report' => 'nullable|string',
                'reference_link' => 'nullable|url|max:2048',
                'remarks' => 'nullable|string|max:5000',
                'atc' => 'required|integer|min:1|digits_between:1,10',
            ]);
        }

        $result = $this->markTaskAsDone($task, $validated + $partial, true);
        if (! empty($result['error']) && $result['error'] instanceof JsonResponse) {
            return $result['error'];
        }
        if (empty($result['ok'])) {
            return response()->json([
                'message' => $result['skip'] ?? 'Could not complete the task.',
            ], 422);
        }

        $archived = ! empty($result['archived']);

        return response()->json([
            'success' => true,
            'message' => $partial !== []
                ? 'Task marked as Partial.'
                : ($archived ? 'Task marked Done and moved to Archive.' : 'Task completed successfully!'),
            'archived' => $archived,
            'used_checklist' => ! empty($result['used_checklist']),
            'task' => $archived ? null : $task->fresh(),
        ]);
    }

    /**
     * Mark every selected task Done (same ATC / optional reference / checklist as the modal).
     */
    public function bulkComplete(Request $request): JsonResponse
    {
        $this->mergeEmptyReferenceLink($request);
        $request->merge(['report' => trim((string) $request->input('report', ''))]);

        $taskIdsInput = $request->input('task_ids', []);
        if (! is_array($taskIdsInput)) {
            $taskIdsInput = [];
        }
        $taskIds = array_values(array_unique(array_filter(array_map('intval', $taskIdsInput), function ($id) {
            return $id > 0;
        })));
        $request->merge(['task_ids' => $taskIds]);

        $validated = $request->validate([
            'task_ids' => 'required|array|min:1',
            'task_ids.*' => 'integer|exists:tasks,id',
            'reference_link' => 'nullable|url|max:2048',
            'atc' => 'required|integer|min:1|digits_between:1,10',
            'report' => 'nullable|string',
            'remarks' => 'nullable|string|max:5000',
            'checklist_answers' => 'nullable|array',
        ]);
        $partial = $this->partialCompletionInput($request);
        $validated += $partial;

        $user = Auth::user();
        $tasks = Task::whereIn('id', $validated['task_ids'])->get()->keyBy('id');

        $completed = 0;
        $archived = 0;
        $usedChecklist = 0;
        $skippedUnauthorized = 0;
        $skippedDone = 0;
        $skippedChecklist = 0;
        $skippedFailed = 0;

        foreach ($validated['task_ids'] as $id) {
            $task = $tasks->get($id);
            if (! $task) {
                $skippedFailed++;
                continue;
            }
            if (! $user->can('updateStatus', $task)) {
                $skippedUnauthorized++;
                continue;
            }

            try {
                $result = $this->markTaskAsDone($task, $validated, false);
            } catch (\Throwable $e) {
                $skippedFailed++;
                \Log::warning('Bulk complete task failed', [
                    'task_id' => $id,
                    'error' => $e->getMessage(),
                ]);
                continue;
            }

            if (! empty($result['ok'])) {
                $completed++;
                if (! empty($result['archived'])) {
                    $archived++;
                }
                if (! empty($result['used_checklist'])) {
                    $usedChecklist++;
                }
                continue;
            }

            $skip = (string) ($result['skip'] ?? '');
            if ($skip === 'already Done') {
                $skippedDone++;
            } elseif (str_contains($skip, 'checklist')) {
                $skippedChecklist++;
            } else {
                $skippedFailed++;
            }
        }

        if ($completed === 0) {
            $message = 'No tasks were marked as Done.';
            $status = 422;
            if ($skippedUnauthorized > 0 && ($skippedUnauthorized + $skippedDone) === count($validated['task_ids'])) {
                $message = 'You do not have permission to mark the selected tasks as Done.';
                $status = 403;
            } elseif ($skippedChecklist > 0) {
                $message = 'Selected tasks need a matching checklist before they can be marked Done.';
            } elseif ($skippedDone > 0 && $skippedFailed === 0 && $skippedUnauthorized === 0) {
                $message = 'Selected tasks are already marked as Done.';
            }

            return response()->json([
                'success' => false,
                'message' => $message,
                'completed' => 0,
            ], $status);
        }

        $message = $completed === 1
            ? '1 task completed successfully!'
            : $completed.' tasks completed successfully!';
        if ($partial !== []) {
            $message = $completed.' task'.($completed === 1 ? '' : 's').' marked as Partial.';
        }
        $skipBits = [];
        if ($skippedUnauthorized > 0) {
            $skipBits[] = $skippedUnauthorized.' skipped — no permission';
        }
        if ($skippedChecklist > 0) {
            $skipBits[] = $skippedChecklist.' skipped — checklist required or does not match';
        }
        if ($skippedDone > 0) {
            $skipBits[] = $skippedDone.' already Done';
        }
        if ($skippedFailed > 0) {
            $skipBits[] = $skippedFailed.' could not be completed';
        }
        if ($skipBits !== []) {
            $message .= ' ('.implode('; ', $skipBits).')';
        }
        if ($archived > 0) {
            $message .= $archived === $completed
                ? ' Moved to Archive because assignor and assignee are the same.'
                : ' '.$archived.' self-assigned task(s) moved to Archive.';
        }

        return response()->json([
            'success' => true,
            'message' => $message,
            'completed' => $completed,
            'archived' => $archived,
            'used_checklist' => $usedChecklist > 0,
        ]);
    }

    protected function linkedChecklistSubmission(Task $task): ?AutomateTaskChecklistSubmission
    {
        if (! Schema::hasTable('automate_task_checklist_submissions')) {
            return null;
        }
        if (! Schema::hasColumn('automate_task_checklist_submissions', 'task_id')) {
            return null;
        }

        return AutomateTaskChecklistSubmission::query()
            ->where('task_id', $task->id)
            ->orderByDesc('id')
            ->first();
    }

    protected function checklistFormForTask(Task $task): ?AutomateTaskChecklistForm
    {
        if (! Schema::hasTable('automate_task_checklist_forms')) {
            return null;
        }

        $form = $task->automate_task_id
            ? AutomateTaskChecklistForm::query()->where('automate_task_id', $task->automate_task_id)->first()
            : null;

        return $form ?: \App\Support\Ace\AceForms::checklistFor($task);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, used_checklist: bool, archived?: bool, skip?: string, error?: JsonResponse}
     */
    protected function markTaskAsDone(Task $task, array $payload, bool $strictChecklist): array
    {
        if ($task->status === 'Done') {
            return ['ok' => false, 'used_checklist' => false, 'skip' => 'already Done'];
        }

        $form = $this->checklistFormForTask($task);
        $questions = ($form && is_array($form->questions)) ? $form->questions : [];
        $hasChecklist = $form && count($questions) > 0;
        $atc = (int) ($payload['atc'] ?? 0);

        if ($hasChecklist) {
            $answers = $payload['checklist_answers'] ?? null;
            if (! is_array($answers) || $answers === []) {
                if ($strictChecklist) {
                    return [
                        'ok' => false,
                        'used_checklist' => true,
                        'error' => response()->json(['message' => 'Checklist answers are required.'], 422),
                    ];
                }

                return ['ok' => false, 'used_checklist' => true, 'skip' => 'checklist required'];
            }

            $normalized = $this->normalizeChecklistAnswers($questions, $answers);
            if ($normalized instanceof JsonResponse) {
                if ($strictChecklist) {
                    return ['ok' => false, 'used_checklist' => true, 'error' => $normalized];
                }

                return ['ok' => false, 'used_checklist' => true, 'skip' => 'checklist does not match'];
            }

            $submission = [
                'form_id' => $form->id,
                'automate_task_id' => (int) $form->automate_task_id,
                'submitted_by' => Auth::id(),
                'answers' => $normalized,
                'submitted_at' => now(),
            ];
            if (Schema::hasColumn('automate_task_checklist_submissions', 'task_id')) {
                $submission['task_id'] = (int) $task->id;
            }
            AutomateTaskChecklistSubmission::create($submission);

            $task->report = $this->appendRemarks($this->formatChecklistReport($form, $questions, $normalized), $payload);
            $task->reference_link = $payload['reference_link'] ?? null;
            if (! empty($payload['partial'])) {
                return $this->markTaskPartial($task, $payload, $atc, true);
            }
            $task->status = 'Done';
            $this->applyTaskDoneEffects($task, $atc);
            $task->save();
            \App\Support\ChatWorkspace::forgetUnreadCacheForTask((int) $task->id);
            $this->notifyTaskDoneSafe($task);

            return ['ok' => true, 'used_checklist' => true, 'archived' => $this->archiveSelfAssignedDoneTask($task)];
        }

        $report = trim((string) ($payload['report'] ?? ''));
        $task->report = $this->appendRemarks($report, $payload);
        $task->reference_link = $payload['reference_link'] ?? null;
        if (! empty($payload['partial'])) {
            return $this->markTaskPartial($task, $payload, $atc, false);
        }
        $task->status = 'Done';
        $this->applyTaskDoneEffects($task, $atc);
        $task->save();
        \App\Support\ChatWorkspace::forgetUnreadCacheForTask((int) $task->id);
        $this->notifyTaskDoneSafe($task);

        return ['ok' => true, 'used_checklist' => false, 'archived' => $this->archiveSelfAssignedDoneTask($task)];
    }

    /** Completion report with the optional "Remarks / Details" from the Done modal added. */
    protected function appendRemarks(string $report, array $payload): ?string
    {
        $remarks = trim((string) ($payload['remarks'] ?? ''));
        if ($remarks !== '') {
            $report = trim($report."\n\nRemarks / Details: ".$remarks);
        }

        return $report !== '' ? $report : null;
    }

    /**
     * "Was it completed fully?" from the Done modal. Empty when the task was fully completed.
     *
     * @return array{partial?: bool, partial_reason?: string, partial_steps?: string}
     */
    protected function partialCompletionInput(Request $request): array
    {
        $request->merge([
            'partial_reason' => trim((string) $request->input('partial_reason', '')),
            'partial_steps' => trim((string) $request->input('partial_steps', '')),
        ]);
        $input = $request->validate([
            'completed_fully' => 'nullable|in:yes,no',
            'partial_reason' => 'required_if:completed_fully,no|nullable|string|max:5000',
            'partial_steps' => 'required_if:completed_fully,no|nullable|string|max:5000',
        ], [
            'partial_reason.required_if' => 'Please enter the reason.',
            'partial_steps.required_if' => 'Please enter the steps taken to resolve.',
        ]);

        if (($input['completed_fully'] ?? 'yes') !== 'no') {
            return [];
        }
        $this->ensureTaskStatusColumnAcceptsNewStatuses();

        return ['partial' => true, 'partial_reason' => $input['partial_reason'], 'partial_steps' => $input['partial_steps']];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, used_checklist: bool, archived: bool}
     */
    protected function markTaskPartial(Task $task, array $payload, int $atc, bool $usedChecklist): array
    {
        $note = "Completed fully: No\nReason: ".$payload['partial_reason']."\nSteps Taken To Resolve: ".$payload['partial_steps'];
        $report = trim((string) ($task->report ?? ''));
        $task->report = $report !== '' ? $report."\n\n".$note : $note;
        if ($task->getOriginal('status') === 'Partial') {
            \App\Support\TaskCounts::recordClose($task);
        }
        $task->status = 'Partial';
        if ($atc > 0) {
            $task->etc_done = $atc;
        }
        $task->save();

        return ['ok' => true, 'used_checklist' => $usedChecklist, 'archived' => false];
    }

    protected function notifyTaskDoneSafe(Task $task): void
    {
        try {
            $this->taskWhatsApp->notifyTaskDone($task->fresh());
        } catch (\Throwable $e) {
            \Log::warning('Task WhatsApp notify done failed: '.$e->getMessage());
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $questions
     * @param  array<string, mixed>  $answersIn
     * @return array<string, mixed>|JsonResponse
     */
    protected function normalizeChecklistAnswers(array $questions, array $answersIn)
    {
        $normalized = [];

        foreach ($questions as $q) {
            $qid = (string) ($q['id'] ?? '');
            if ($qid === '') {
                continue;
            }
            $type = $q['type'] ?? 'text';
            $required = (bool) ($q['required'] ?? false);
            $raw = $answersIn[$qid] ?? null;
            $label = $q['label'] ?? $qid;

            if ($type === 'checkbox') {
                $isYes = null;
                $actions = [];
                $corrective = '';

                if (is_array($raw)) {
                    if (array_key_exists('answer', $raw)) {
                        $parsed = filter_var($raw['answer'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                        $isYes = $parsed === null ? (bool) $raw['answer'] : $parsed;
                    }
                    if (isset($raw['actions']) && is_array($raw['actions'])) {
                        foreach ($raw['actions'] as $act) {
                            $act = trim((string) $act);
                            if ($act !== '') {
                                $actions[] = $act;
                            }
                        }
                    } elseif (! empty($raw['action'])) {
                        $actions[] = trim((string) $raw['action']);
                    }
                    $corrective = trim((string) ($raw['corrective_action'] ?? ''));
                } elseif ($raw === 'yes' || $raw === 'no') {
                    $isYes = $raw === 'yes';
                } elseif ($raw !== null) {
                    $parsed = filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    $isYes = $parsed === null ? (bool) $raw : $parsed;
                }

                if ($isYes === null) {
                    return response()->json(['message' => 'Select Yes or No for: '.$label], 422);
                }
                if (! $isYes && count($actions) === 0 && $corrective === '') {
                    return response()->json([
                        'message' => 'For "'.$label.'", enter Action or Corrective action (minimum one).',
                    ], 422);
                }

                $normalized[$qid] = [
                    'answer' => (bool) $isYes,
                    'actions' => $isYes ? [] : array_values($actions),
                    'action' => $isYes ? '' : ($actions[0] ?? ''),
                    'corrective_action' => $isYes ? '' : $corrective,
                ];
            } else {
                $val = is_string($raw) ? trim($raw) : (string) ($raw ?? '');
                if ($required && $val === '') {
                    return response()->json(['message' => 'Please complete required field: '.$label], 422);
                }
                $normalized[$qid] = $val;
            }
        }

        return $normalized;
    }

    /**
     * @param  array<int, array<string, mixed>>  $questions
     * @param  array<string, mixed>  $normalized
     */
    protected function formatChecklistReport(AutomateTaskChecklistForm $form, array $questions, array $normalized): string
    {
        $lines = ['Checklist Form #'.$form->id.($form->title ? ' — '.$form->title : '')];
        $i = 1;
        foreach ($questions as $q) {
            $qid = (string) ($q['id'] ?? '');
            if ($qid === '' || ! array_key_exists($qid, $normalized)) {
                continue;
            }
            $label = $q['label'] ?? $qid;
            $val = $normalized[$qid];
            if (($q['type'] ?? '') === 'checkbox' && is_array($val)) {
                $yes = ! empty($val['answer']);
                $line = $i.'. '.$label.': '.($yes ? 'Yes' : 'No');
                if (! $yes) {
                    $acts = [];
                    if (isset($val['actions']) && is_array($val['actions'])) {
                        foreach ($val['actions'] as $act) {
                            $act = trim((string) $act);
                            if ($act !== '') {
                                $acts[] = $act;
                            }
                        }
                    } elseif (! empty($val['action'])) {
                        $acts[] = trim((string) $val['action']);
                    }
                    foreach ($acts as $ai => $act) {
                        $line .= ' | Action'.(count($acts) > 1 ? ' '.($ai + 1) : '').': '.$act;
                    }
                    if (! empty($val['corrective_action'])) {
                        $line .= ' | Corrective action: '.$val['corrective_action'];
                    }
                }
                $lines[] = $line;
            } else {
                $lines[] = $i.'. '.$label.': '.(is_scalar($val) ? (string) $val : json_encode($val));
            }
            $i++;
        }

        return implode("\n", $lines);
    }

    /**
     * "Not Possible" is a newer status. If an old database still has tasks.status as an ENUM
     * without it, widen the column to VARCHAR once so the save does not fail.
     */
    private function ensureTaskStatusColumnAcceptsNewStatuses(): void
    {
        try {
            $col = DB::selectOne(
                "SELECT COLUMN_TYPE AS ct, IS_NULLABLE AS nl, COLUMN_DEFAULT AS df FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tasks' AND COLUMN_NAME = 'status'"
            );
            if ($col && stripos((string) $col->ct, 'enum(') === 0
                && (stripos((string) $col->ct, 'Not Possible') === false || stripos((string) $col->ct, 'Partial') === false)) {
                $null = strtoupper((string) $col->nl) === 'YES' ? 'NULL' : 'NOT NULL';
                $default = $col->df !== null ? ' DEFAULT ' . DB::getPdo()->quote((string) $col->df) : '';
                DB::statement("ALTER TABLE `tasks` MODIFY `status` VARCHAR(50) {$null}{$default}");
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function updateStatus(Request $request, $id)
    {
        $task = Task::findOrFail($id);
        
        // Check if user can update status
        $this->authorize('updateStatus', $task);

        $this->mergeEmptyReferenceLink($request);

        $validated = $request->validate([
            'status' => ['required', Rule::in(Task::STATUSES)],
            'atc' => 'nullable|integer|min:1|digits_between:1,10',
            'rework_reason' => 'nullable|string',
            // Report is optional when marking Done (checklist flow uses /complete instead)
            'report' => 'nullable|string',
            'reference_link' => 'nullable|url|max:2048',
            'assignee_id' => 'nullable|exists:users,id',
        ]);

        if ($validated['status'] === 'Dependent') {
            if (empty($validated['assignee_id'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Assignee is required when status is Dependent.',
                ], 422);
            }
            if (trim((string) ($validated['rework_reason'] ?? '')) === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'Task Required is required when status is Dependent.',
                ], 422);
            }
        }

        if (in_array($validated['status'], ['Not Possible', 'Partial'], true)) {
            $this->ensureTaskStatusColumnAcceptsNewStatuses();
        }

        $task->status = $validated['status'];

        if ($validated['status'] === 'Done') {
            $report = trim((string) ($validated['report'] ?? ''));
            if ($report !== '') {
                $task->report = $report;
            }
            if (array_key_exists('reference_link', $validated)) {
                $task->reference_link = $validated['reference_link'] ?? null;
            }
            $atc = array_key_exists('atc', $validated) && $validated['atc'] !== null
                ? (int) $validated['atc']
                : null;
            $this->applyTaskDoneEffects($task, $atc);
        }

        // If reason / Task Required is provided (for any status change or rework)
        if (isset($validated['rework_reason']) && !empty($validated['rework_reason'])) {
            $task->rework_reason = $validated['rework_reason'];
        }

        // Dependent / Need Help / Need Approval: add selected assignee to existing (do not replace)
        $statusesThatCanAddAssignee = ['Dependent', 'Need Help', 'Need Approval'];
        if (in_array($validated['status'], $statusesThatCanAddAssignee, true) && ! empty($validated['assignee_id'])) {
            $assigneeUser = User::find($validated['assignee_id']);
            if ($assigneeUser && $assigneeUser->email) {
                $existing = array_values(array_filter(array_map('trim', explode(',', (string) ($task->assign_to ?? '')))));
                $alreadyAssigned = false;
                foreach ($existing as $email) {
                    if (strcasecmp($email, $assigneeUser->email) === 0) {
                        $alreadyAssigned = true;
                        break;
                    }
                }
                if (! $alreadyAssigned) {
                    $existing[] = $assigneeUser->email;
                }
                $task->assign_to = implode(', ', $existing);
            }
        }

        $task->save();
        if (in_array($validated['status'], ['Done', 'Archived'], true)) {
            \App\Support\ChatWorkspace::forgetUnreadCacheForTask((int) $task->id);
        }

        $archived = false;
        if ($validated['status'] === 'Done') {
            try {
                $this->taskWhatsApp->notifyTaskDone($task->fresh());
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Task WhatsApp notify done failed: ' . $e->getMessage());
            }
            $archived = $this->archiveSelfAssignedDoneTask($task);
        } elseif ($validated['status'] === 'Rework') {
            try {
                $this->taskWhatsApp->notifyRework($task->fresh());
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Task WhatsApp notify rework failed: ' . $e->getMessage());
            }
        }

        return response()->json([
            'success' => true,
            'message' => $archived
                ? 'Task marked Done and moved to Archive.'
                : 'Status updated successfully!',
            'archived' => $archived,
            'task' => $archived ? null : $task->fresh()
        ]);
    }

    /**
     * Move a Done task to Archive when the assignor and the only assignee are the same person.
     */
    protected function archiveSelfAssignedDoneTask(Task $task): bool
    {
        if (($task->status ?? '') !== 'Done' || $task->trashed()) {
            return false;
        }
        if (! $this->taskAssignorIsSoleAssignee($task)) {
            return false;
        }

        return $this->archiveMatchedSelfAssignedDoneTask($task, Auth::user());
    }

    /**
     * Backfill: Done tasks whose assignor and assignee strings already match
     * (email or name stored the same way) are archived when /tasks loads.
     */
    protected function archiveExactSelfAssignedDoneTasks(): void
    {
        $tasks = Task::query()
            ->where('status', 'Done')
            ->whereNotNull('assignor')
            ->where('assignor', '!=', '')
            ->whereNotNull('assign_to')
            ->where('assign_to', '!=', '')
            ->where('assign_to', 'not like', '%,%')
            ->whereRaw('LOWER(TRIM(assignor)) = LOWER(TRIM(assign_to))')
            ->get();

        if ($tasks->isEmpty()) {
            return;
        }

        $users = User::query()->get(['id', 'name', 'email', 'avatar', 'designation']);
        [$byEmail, $byName, $byFirst] = $this->taskUserLookupMaps($users);

        foreach ($tasks as $task) {
            $actor = $this->findTaskUserFromMaps((string) $task->assign_to, $byEmail, $byName, $byFirst)
                ?? Auth::user();
            $this->archiveMatchedSelfAssignedDoneTask($task, $actor);
        }
    }

    /**
     * @param  array<string, User>  $byEmail
     * @param  array<string, User>  $byName
     * @param  array<string, User>  $byFirst
     */
    protected function archiveLoadedSelfAssignedDoneTask(Task $task, array $byEmail, array $byName, array $byFirst): bool
    {
        if (($task->status ?? '') !== 'Done' || $task->trashed()) {
            return false;
        }

        $assignorUser = trim((string) ($task->assignor ?? '')) !== ''
            ? $this->findTaskUserFromMaps((string) $task->assignor, $byEmail, $byName, $byFirst)
            : null;
        $parts = TaskSelfAssign::assigneeParts($task->assign_to);
        $assigneeUser = count($parts) === 1
            ? $this->findTaskUserFromMaps($parts[0], $byEmail, $byName, $byFirst)
            : null;

        if (! TaskSelfAssign::isSamePerson((string) ($task->assignor ?? ''), (string) ($task->assign_to ?? ''), $assignorUser, $assigneeUser)) {
            return false;
        }

        $actor = $assigneeUser ?? $assignorUser ?? Auth::user();

        return $this->archiveMatchedSelfAssignedDoneTask($task, $actor);
    }

    protected function taskAssignorIsSoleAssignee(Task $task): bool
    {
        if (TaskSelfAssign::isSamePerson($task->assignor, $task->assign_to)) {
            return true;
        }

        $parts = TaskSelfAssign::assigneeParts($task->assign_to);
        if (count($parts) !== 1) {
            return false;
        }

        $assigneeUser = $this->findUserByTaskIdentity($parts[0]);
        $assignorUser = $this->findUserByTaskIdentity((string) $task->assignor);

        return TaskSelfAssign::isSamePerson($task->assignor, $task->assign_to, $assignorUser, $assigneeUser);
    }

    protected function findUserByTaskIdentity(string $value): ?User
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        $lower = strtolower($value);
        $user = User::query()
            ->where(function ($query) use ($lower) {
                $query->whereRaw('LOWER(email) = ?', [$lower])
                    ->orWhereRaw('LOWER(name) = ?', [$lower]);
            })
            ->first();

        return $user ?? TaskPolicy::findUserForAssignorValue($value);
    }

    protected function archiveMatchedSelfAssignedDoneTask(Task $task, ?User $actor = null): bool
    {
        if ($task->trashed()) {
            return false;
        }

        try {
            $this->saveDeletedTask($task, $actor);
            $task->delete();

            return true;
        } catch (\Throwable $e) {
            \Log::warning('archiveSelfAssignedDoneTask failed', [
                'task_id' => $task->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Auto-archive a completed automated task. Returns true when the task was archived + soft-deleted.
     * No-op for manual tasks, soft-deleted tasks, or non-Done tasks.
     *
     * Stores the row in deleted_tasks with status='Done' so the Today Deleted modal lists it under
     * the user's name (deleted_by_email = current user), letting them undo if Done was clicked by mistake.
     */
    protected function archiveCompletedAutomatedTask(Task $task): bool
    {
        if (!$task->is_automate_task) {
            return false;
        }
        if ($task->trashed()) {
            return false;
        }
        if (($task->status ?? '') !== 'Done') {
            return false;
        }

        try {
            $this->saveDeletedTask($task);
            $task->delete();

            return true;
        } catch (\Throwable $e) {
            \Log::warning('archiveCompletedAutomatedTask failed', [
                'task_id' => $task->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    protected function mergeEmptyReferenceLink(Request $request): void
    {
        if (! $request->has('reference_link')) {
            return;
        }
        if (trim((string) $request->input('reference_link', '')) === '') {
            $request->merge(['reference_link' => null]);
        }
    }

    protected function applyTaskDoneEffects(Task $task, ?int $atcMinutes): void
    {
        if ($atcMinutes !== null) {
            $task->etc_done = $atcMinutes;

            if ($task->assign_to && str_contains($task->assign_to, ',')) {
                $assigneeEmails = array_map('trim', explode(',', $task->assign_to));
                \Log::info('✅ Task completed - ATC credited to ALL assignees:', [
                    'task_id' => $task->id,
                    'atc_minutes' => $atcMinutes,
                    'assignees' => $assigneeEmails,
                    'count' => count($assigneeEmails),
                    'note' => 'Each assignee gets credit for ' . $atcMinutes . ' minutes',
                ]);
            }
        }

        $task->completion_date = now();

        if ($task->start_date) {
            try {
                $startDate = \Carbon\Carbon::parse($task->start_date);
                $task->completion_day = $startDate->diffInDays(now());
            } catch (\Throwable $e) {
                // keep completion_day unchanged
            }
        }

        if ($task->image && file_exists(public_path('uploads/tasks/' . $task->image))) {
            unlink(public_path('uploads/tasks/' . $task->image));
            \Log::info('🗑️ Image deleted for completed task:', ['task_id' => $task->id, 'image' => $task->image]);
            $task->image = null;
        }
    }

    /**
     * Set one status on every selected task, with the same checks and effects as changing it one by one.
     * Done and Partial go through bulkComplete() because they need ATC.
     */
    public function bulkStatus(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'task_ids' => 'required|array|min:1|max:1000',
            'task_ids.*' => 'integer',
            'status' => ['required', Rule::in(array_values(array_diff(Task::STATUSES, ['Done', 'Partial', 'Archived'])))],
            'rework_reason' => 'required_if:status,Rework,Dependent|nullable|string',
            'assignee_id' => 'required_if:status,Dependent|nullable|exists:users,id',
        ]);
        $data = array_filter(\Illuminate\Support\Arr::only($validated, ['status', 'rework_reason', 'assignee_id']));

        $updated = $denied = $failed = 0;
        foreach (array_unique($validated['task_ids']) as $id) {
            $one = Request::create('/tasks/'.$id.'/update-status', 'POST', $data);
            $one->setUserResolver($request->getUserResolver());
            try {
                $this->updateStatus($one, $id)->isSuccessful() ? $updated++ : $failed++;
            } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
                $denied++;
            } catch (\Throwable $e) {
                $failed++;
                \Log::warning('Bulk status change failed', ['task_id' => $id, 'error' => $e->getMessage()]);
            }
        }

        $message = $updated.' task(s) changed to '.$validated['status'].'.';
        if ($denied > 0) {
            $message .= ' '.$denied.' skipped, no permission.';
        }
        if ($failed > 0) {
            $message .= ' '.$failed.' could not be changed.';
        }

        return response()->json(['success' => $updated > 0, 'message' => $message, 'updated' => $updated], $updated > 0 ? 200 : 422);
    }

    /**
     * Copy each selected task into a fresh Todo starting now, with the same time span to its due date.
     * Like split copies, a duplicate is a one-off: it is not tied to the original's schedule.
     */
    public function bulkDuplicate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'task_ids' => 'required|array|min:1|max:500',
            'task_ids.*' => 'integer',
            'assignee_id' => 'nullable|exists:users,id',
            'assignor_id' => 'nullable|exists:users,id',
            'group' => 'nullable|string|max:255',
            'title_suffix' => 'nullable|string|max:200',
        ]);
        $user = Auth::user();
        $assignee = empty($validated['assignee_id']) ? null : User::find($validated['assignee_id']);
        $assignor = empty($validated['assignor_id']) || ! TaskPolicy::userCanEditAnyTask($user) ? null : User::find($validated['assignor_id']);
        $group = trim((string) ($validated['group'] ?? ''));
        $suffix = trim((string) ($validated['title_suffix'] ?? ''));

        $tasks = Task::whereIn('id', $validated['task_ids'])->orderBy('id')->get();
        $allowed = $tasks->filter(fn (Task $task) => TaskPolicy::userCanEditTask($user, $task));
        $created = 0;

        foreach ($allowed as $task) {
            $copy = $task->replicate();
            $start = now();
            try {
                $seconds = \Carbon\Carbon::parse($task->start_date)->diffInSeconds(\Carbon\Carbon::parse($task->due_date ?: $task->getRawOriginal('completion_date')), false);
            } catch (\Throwable $e) {
                $seconds = 0;
            }
            $due = $seconds > 0 ? $start->copy()->addSeconds((int) $seconds) : $start->copy()->addDays(5);

            $copy->forceFill([
                'status' => 'Todo',
                'start_date' => $start->format('Y-m-d H:i:s'),
                'due_date' => $due->format('Y-m-d H:i:s'),
                'completion_date' => $due->format('Y-m-d H:i:s'),
                'completed_at' => null,
                'etc_done' => 0,
                'atc' => null,
                'report' => '',
                'reference_link' => null,
                'rework_reason' => '',
                'delete_rating' => 0,
                'delete_feedback' => '',
                'is_missed' => 0,
                'is_missed_track' => 0,
                'automate_task_id' => null,
                'task_id' => '',
            ]);
            if ($assignee) {
                $copy->assign_to = $assignee->email;
            }
            if ($assignor) {
                $copy->assignor = $assignor->email;
            }
            if ($group !== '') {
                $copy->group = $group;
            }
            if ($suffix !== '') {
                $copy->title = $task->title.' '.$suffix;
            }
            $aceRunId = \App\Support\AteTaskLinks::runIdFor($task);
            if ($aceRunId && Schema::hasColumn('tasks', 'ace_run_id')) {
                $copy->ace_run_id = $aceRunId;
            }
            if (array_key_exists('count_source', $task->getAttributes())) {
                $source = (string) $task->count_source;
                $copy->setAttribute('open_count', $source !== '' ? (\App\Support\TaskCounts::live($source) ?? $task->open_count) : null);
                $copy->setAttribute('close_count', null);
            }
            // Own screenshot files, so deleting one task does not remove the other's.
            $files = [];
            foreach ($task->screenshotFilenames() as $name) {
                $newName = uniqid().'_'.$name;
                if (is_file(public_path('uploads/tasks/'.$name)) && @copy(public_path('uploads/tasks/'.$name), public_path('uploads/tasks/'.$newName))) {
                    $files[$name] = $newName;
                }
            }
            $copy->image = $files[(string) $task->image] ?? null;
            $copy->screenshots = $files ? array_values($files) : null;
            $copy->save();
            $created++;
        }

        $skipped = count($validated['task_ids']) - $created;
        $message = $created.' task(s) duplicated.'.($skipped > 0 ? ' '.$skipped.' skipped, you can only duplicate tasks you assigned.' : '');

        return response()->json(['success' => $created > 0, 'message' => $message, 'created' => $created], $created > 0 ? 200 : 403);
    }

    public function bulkUpdate(Request $request)
    {
        try {
            $user = Auth::user();
            $isAdmin = \App\Support\SuperAdminAccess::isTaskAdmin($user);
            // Editing tasks assigned by someone else is president-only. Everyone else may bulk-edit
            // only tasks where they are the assignor (filtered per task below).
            $canBulkEditAny = TaskPolicy::userCanEditAnyTask($user);

            // Check if this is for automated tasks
            // Either based on is_automated flag or specific actions only for automated tasks
            $isAutomatedTask = $request->boolean('is_automated') || in_array($request->action, ['duplicate', 'freq', 'assignor']);

            // Ensure task_ids are integers (frontend may send strings); filter out invalid
            $taskIdsInput = $request->input('task_ids', []);
            if (!is_array($taskIdsInput)) {
                $taskIdsInput = [];
            }
            $request->merge([
                'task_ids' => array_values(array_filter(array_map('intval', $taskIdsInput), function ($id) {
                    return $id > 0;
                })),
            ]);

            $action = $request->input('action');
            $taskIdRule = $isAutomatedTask ? 'integer' : (($action === 'delete') ? 'integer' : 'exists:tasks,id');
            $rules = [
                'action' => 'required|in:delete,priority,tid,assignee,etc,assign_assignee,assign_assignor,duplicate,assignor,freq,group,task',
                'task_ids' => 'required|array',
                'task_ids.*' => $taskIdRule,
                'is_automated' => 'nullable|boolean',
                'priority' => 'nullable|in:low,normal,high',
                'tid' => 'nullable|date',
                'assignee_id' => 'nullable|exists:users,id',
                'assignor_id' => 'nullable|exists:users,id',
                'assignee' => 'nullable|string',
                'assignor' => 'nullable|string',
                'etc_minutes' => 'nullable|integer|min:1',
                'freq' => 'nullable|in:daily,weekly,monthly',
                'duplicate_group' => 'nullable|string|max:255',
                'duplicate_title_suffix' => 'nullable|string|max:500',
                'duplicate_assignor_id' => 'nullable|exists:users,id',
                'group' => 'nullable|string|max:255',
                'task_title' => 'nullable|string|max:500',
            ];
            $validated = $request->validate($rules);

        $taskIds = $validated['task_ids'];
        $action = $validated['action'];
        
        \Log::info('🔵 Bulk Update Request:', [
            'action' => $action,
            'task_ids' => $taskIds,
            'is_automated' => $isAutomatedTask,
            'count' => count($taskIds)
        ]);

        if ($isAutomatedTask && ! $this->userMayBulkChangeAutomatedTasks($user, $taskIds, $action)) {
            return response()->json([
                'success' => false,
                'message' => 'You are not allowed to change automated tasks that belong to someone else.',
            ], 403);
        }

        // Non-president users may only bulk-edit regular tasks they assigned.
        if (! $isAutomatedTask && $action !== 'delete' && ! $canBulkEditAny) {
            $editableIds = Task::whereIn('id', $taskIds)->get()
                ->filter(fn ($task) => TaskPolicy::userCanEditTask($user, $task))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();

            if ($action === 'assign_assignor' || $editableIds === []) {
                return response()->json([
                    'success' => false,
                    'message' => $action === 'assign_assignor'
                        ? 'Only president@5core.com can change assignor.'
                        : 'You can only edit tasks you assigned.',
                ], 403);
            }

            $taskIds = $editableIds;
        }

        switch ($action) {
            case 'delete':
                if ($isAutomatedTask) {
                    // Archive automated tasks (moved out of automate_tasks, restorable)
                    $archivedCount = count(\App\Support\AutomatedTaskArchive::archive($taskIds, $user->email ?? null));

                    return response()->json([
                        'success' => true,
                        'message' => "$archivedCount automated task(s) archived successfully!"
                    ]);
                } else {
                    try {
                        // President / special users can delete any task; assignors can delete
                        // their own even when older rows stored assignor as a name ("Amarjit").
                        $selectedTasks = Task::whereIn('id', $taskIds)->get();
                        $skippedCa = $selectedTasks
                            ->filter(fn ($task) => TaskPolicy::taskIsCorrectiveAction($task)
                                && ! TaskPolicy::userCanDeleteTask($user, $task))
                            ->count();
                        $tasksToDelete = $selectedTasks
                            ->filter(fn ($task) => TaskPolicy::userCanDeleteTask($user, $task))
                            ->values();

                        $deletedCount = $tasksToDelete->count();
                        $requestedCount = count($taskIds);

                        if ($deletedCount === 0) {
                            if ($skippedCa > 0) {
                                $message = 'Corrective action tasks can only be deleted by the assignee or president@5core.com.';
                            } else {
                                $message = 'You can only delete tasks you assigned. None of the selected tasks belong to you.';
                            }

                            return response()->json([
                                'success' => false,
                                'message' => $message,
                            ], 403);
                        }

                        // Delete images and save to deleted_tasks before deletion
                        $imagesDeleted = 0;
                        $archiveFailed = 0;
                        foreach ($tasksToDelete as $task) {
                            try {
                                $shotNames = $task->screenshotFilenames();
                                $this->deleteTaskScreenshotFiles($shotNames);
                                $imagesDeleted += count($shotNames);
                            } catch (\Throwable $e) {
                                \Log::warning('Bulk delete: could not delete screenshot files', [
                                    'task_id' => $task->id,
                                    'error' => $e->getMessage(),
                                ]);
                            }
                            // Archive to deleted_tasks (best-effort: don't fail bulk delete when archiving other users' tasks)
                            try {
                                $this->saveDeletedTask($task);
                            } catch (\Throwable $e) {
                                $archiveFailed++;
                                \Log::warning('Bulk delete: could not archive task to deleted_tasks', [
                                    'task_id' => $task->id,
                                    'error' => $e->getMessage(),
                                ]);
                            }
                        }

                        Task::whereIn('id', $tasksToDelete->pluck('id'))->delete();
                        try {
                            \App\Support\ChatWorkspace::deleteTaskChats($tasksToDelete->pluck('id'));
                        } catch (\Throwable $e) {
                            \Log::warning('Bulk delete: task chat cleanup failed', ['error' => $e->getMessage()]);
                        }

                        if ($imagesDeleted > 0) {
                            \Log::info("🗑️ Bulk delete: $imagesDeleted image(s) deleted");
                        }

                        $message = "$deletedCount task(s) deleted successfully!";
                        if ($deletedCount < $requestedCount) {
                            $skipped = $requestedCount - $deletedCount;
                            $skipReasons = [];
                            $otherSkipped = max(0, $skipped - $skippedCa);
                            if ($otherSkipped > 0) {
                                $skipReasons[] = $otherSkipped.' task(s) skipped — you can only delete tasks you assigned';
                            }
                            if ($skippedCa > 0) {
                                $skipReasons[] = $skippedCa.' corrective action task(s) skipped — only the assignee or president@5core.com can delete those';
                            }
                            if ($skipReasons !== []) {
                                $message .= ' ('.implode('; ', $skipReasons).')';
                            }
                        }
                        if ($archiveFailed > 0) {
                            $message .= " (Archive failed for {$archiveFailed} task(s).)";
                        }

                        return response()->json([
                            'success' => true,
                            'message' => $message,
                            'deleted_ids' => $tasksToDelete->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                        ]);
                    } catch (\Throwable $e) {
                        \Log::error('Bulk delete tasks failed', [
                            'error' => $e->getMessage(),
                            'trace' => $e->getTraceAsString(),
                            'task_ids' => $taskIds,
                        ]);
                        return response()->json([
                            'success' => false,
                            'message' => 'Failed to delete tasks: ' . (config('app.debug') ? $e->getMessage() : 'Please try again or contact support.'),
                        ], 500);
                    }
                }

            case 'priority':
            case 'tid':
            case 'assignee':
            case 'etc':
                // Automated templates are already checked per row above; regular tasks are filtered
                // to the user's own assigned tasks. Cross-user bulk edits stay with the president.
                if ($isAutomatedTask && !$canBulkEditAny) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Unauthorized. You can only edit tasks you assigned.'
                    ], 403);
                }
                
                $count = count($taskIds);
                
                if ($action === 'priority') {
                    Task::whereIn('id', $taskIds)->update(['priority' => $validated['priority']]);
                    return response()->json([
                        'success' => true,
                        'message' => "$count task(s) priority updated to " . $validated['priority'] . "!"
                    ]);
                } elseif ($action === 'tid') {
                    Task::whereIn('id', $taskIds)->update(['start_date' => $validated['tid']]);
                    return response()->json([
                        'success' => true,
                        'message' => "$count task(s) TID date updated!"
                    ]);
                } elseif ($action === 'assignee') {
                    if ($isAutomatedTask) {
                        // Update assignee for automated tasks
                        $assigneeUser = User::find($validated['assignee_id']);
                        if ($assigneeUser) {
                            \DB::table('automate_tasks')
                                ->whereIn('id', $taskIds)
                                ->update(['assign_to' => $assigneeUser->email, 'updated_at' => now()]);
                        }
                        return response()->json([
                            'success' => true,
                            'message' => "$count automated task(s) assignee updated!"
                        ]);
                    } else {
                        $assigneeUser = User::find($validated['assignee_id']);
                        if ($assigneeUser) {
                            Task::whereIn('id', $taskIds)->update(['assign_to' => $assigneeUser->email]);
                        }
                        return response()->json([
                            'success' => true,
                            'message' => "$count task(s) assignee updated!"
                        ]);
                    }
                } elseif ($action === 'etc') {
                    if ($isAutomatedTask) {
                        // Update ETC for automated tasks
                        \DB::table('automate_tasks')
                            ->whereIn('id', $taskIds)
                            ->update(['eta_time' => $validated['etc_minutes'], 'updated_at' => now()]);
                        return response()->json([
                            'success' => true,
                            'message' => "$count automated task(s) ETC updated!"
                        ]);
                    } else {
                        Task::whereIn('id', $taskIds)->update(['eta_time' => $validated['etc_minutes']]);
                        return response()->json([
                            'success' => true,
                            'message' => "$count task(s) ETC updated!"
                        ]);
                    }
                }
                break;
            
            case 'assign_assignee':
                // Bulk assign assignee(s) - comma-separated for multiple
                $count = count($taskIds);
                $assigneeEmails = $request->assignee;
                
                \Log::info("🔍 Bulk Assign Assignee Debug:", [
                    'task_ids_count' => $count,
                    'task_ids' => $taskIds,
                    'assignee_emails' => $assigneeEmails,
                    'request_all' => $request->all()
                ]);
                
                if (empty($assigneeEmails)) {
                    \Log::error("❌ No assignee emails provided!");
                    return response()->json([
                        'success' => false,
                        'message' => 'No assignee provided!'
                    ], 400);
                }
                
                // Update ONLY the specified tasks
                $updated = Task::whereIn('id', $taskIds)->update(['assign_to' => $assigneeEmails]);
                
                \Log::info("✅ Updated $updated tasks with assignee: $assigneeEmails");
                
                return response()->json([
                    'success' => true,
                    'message' => "$updated task(s) assignee updated to: " . substr($assigneeEmails, 0, 50) . "..."
                ]);
            
            case 'assign_assignor':
                // Bulk assign assignor (president only)
                if (!$canBulkEditAny) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Only president@5core.com can change assignor'
                    ], 403);
                }
                
                $count = count($taskIds);
                $assignorEmail = $request->assignor;
                
                \Log::info("🔍 Bulk Assign Assignor Debug:", [
                    'task_ids_count' => $count,
                    'task_ids' => $taskIds,
                    'assignor_email' => $assignorEmail,
                    'request_all' => $request->all()
                ]);
                
                if (empty($assignorEmail)) {
                    \Log::error("❌ No assignor email provided!");
                    return response()->json([
                        'success' => false,
                        'message' => 'No assignor provided!'
                    ], 400);
                }
                
                $updated = Task::whereIn('id', $taskIds)->update(['assignor' => $assignorEmail]);
                
                \Log::info("✅ Updated $updated tasks with assignor: $assignorEmail");
                
                return response()->json([
                    'success' => true,
                    'message' => "$updated task(s) assignor updated to: $assignorEmail"
                ]);
            
            case 'duplicate':
                // Duplicate automated tasks from automate_tasks table
                $tasksToDuplicate = \DB::table('automate_tasks')->whereIn('id', $taskIds)->get();

                if ($tasksToDuplicate->isEmpty()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'No tasks found to duplicate'
                    ], 404);
                }

                $duplicateAssigneeEmail = null;
                if ($request->filled('assignee_id')) {
                    $dupAssignee = User::find((int) $request->input('assignee_id'));
                    if ($dupAssignee && $dupAssignee->email) {
                        $duplicateAssigneeEmail = $dupAssignee->email;
                    }
                }

                $groupOverride = trim((string) $request->input('duplicate_group', ''));
                $titleSuffix = trim((string) $request->input('duplicate_title_suffix', ''));

                $duplicateAssignorEmail = null;
                if ($canBulkEditAny && $request->filled('duplicate_assignor_id')) {
                    $dupAssignor = User::find((int) $request->input('duplicate_assignor_id'));
                    if ($dupAssignor && $dupAssignor->email) {
                        $duplicateAssignorEmail = $dupAssignor->email;
                    }
                }

                $duplicatedCount = 0;
                $checklistsCopied = 0;
                foreach ($tasksToDuplicate as $task) {
                    $taskArray = (array) $task;
                    unset($taskArray['id']); // Remove ID so a new one is created
                    $taskArray['created_at'] = now();
                    $taskArray['updated_at'] = now();
                    if ($duplicateAssigneeEmail !== null) {
                        $taskArray['assign_to'] = $duplicateAssigneeEmail;
                    }
                    if ($groupOverride !== '') {
                        $taskArray['group'] = $groupOverride;
                    }
                    if ($titleSuffix !== '') {
                        $taskArray['title'] = (string) ($task->title ?? '') . $titleSuffix;
                    }
                    if ($duplicateAssignorEmail !== null) {
                        $taskArray['assignor'] = $duplicateAssignorEmail;
                    }

                    $sourceClMeta = AutomatedTaskChecklistIds::metaForAutomateTask((int) $task->id);
                    if ($sourceClMeta) {
                        $copiedLink7 = trim((string) ($taskArray['link7'] ?? ''));
                        if ($copiedLink7 === '' || strcasecmp($copiedLink7, $sourceClMeta['cl_id']) === 0) {
                            $taskArray['link7'] = '';
                        }
                    }

                    $copiedClId = \DB::transaction(function () use ($task, $taskArray) {
                        $newTaskId = (int) \DB::table('automate_tasks')->insertGetId($taskArray);
                        return AutomatedTaskChecklistIds::cloneFormToAutomateTask(
                            (int) $task->id,
                            $newTaskId,
                            Auth::id()
                        );
                    });
                    if ($copiedClId) {
                        $checklistsCopied++;
                    }
                    $duplicatedCount++;
                }

                $msg = "$duplicatedCount task(s) duplicated successfully!";
                if ($checklistsCopied > 0) {
                    $msg .= " $checklistsCopied checklist(s) copied.";
                }
                if ($duplicateAssigneeEmail !== null) {
                    $msg .= ' All copies use the selected assignee.';
                }
                if ($groupOverride !== '') {
                    $msg .= ' Group set for all copies.';
                }
                if ($titleSuffix !== '') {
                    $msg .= ' Title suffix applied to each copy.';
                }
                if ($duplicateAssignorEmail !== null) {
                    $msg .= ' Assignor set for all copies.';
                }

                return response()->json([
                    'success' => true,
                    'message' => $msg,
                ]);
            
            case 'assignor':
                // Bulk update assignor for automated tasks (president only)
                if (!$canBulkEditAny) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Only president@5core.com can change assignor'
                    ], 403);
                }
                
                $assignorUser = User::find($validated['assignor_id']);
                if (!$assignorUser) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Assignor not found'
                    ], 404);
                }
                
                $updated = \DB::table('automate_tasks')
                    ->whereIn('id', $taskIds)
                    ->update(['assignor' => $assignorUser->email, 'updated_at' => now()]);
                
                return response()->json([
                    'success' => true,
                    'message' => "$updated automated task(s) assignor updated!"
                ]);
            
            case 'freq':
                // Bulk update frequency (schedule_type) for automated tasks
                if (!$isAdmin && !$canBulkEditAny) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Only admins can change frequency'
                    ], 403);
                }
                
                $updated = \DB::table('automate_tasks')
                    ->whereIn('id', $taskIds)
                    ->update(['schedule_type' => $validated['freq'], 'updated_at' => now()]);

                if (strtolower((string) $validated['freq']) === 'weekly') {
                    \DB::table('automate_tasks')
                        ->whereIn('id', $taskIds)
                        ->where(function ($q) {
                            $q->whereNull('schedule_days')->orWhere('schedule_days', '');
                        })
                        ->update(['schedule_days' => AutomatedTaskSchedule::DEFAULT_WEEKLY_DAYS]);
                }
                
                return response()->json([
                    'success' => true,
                    'message' => "$updated automated task(s) frequency updated to: " . $validated['freq']
                ]);

            case 'group':
                // Bulk update group
                $groupName = $validated['group'] ?? '';
                
                if ($isAutomatedTask) {
                    $updated = \DB::table('automate_tasks')
                        ->whereIn('id', $taskIds)
                        ->update(['group' => $groupName, 'updated_at' => now()]);
                } else {
                    $updated = Task::whereIn('id', $taskIds)
                        ->update(['group' => $groupName, 'updated_at' => now()]);
                }
                
                $groupDisplay = empty($groupName) ? '(empty)' : $groupName;
                return response()->json([
                    'success' => true,
                    'message' => "$updated task(s) group updated to: $groupDisplay"
                ]);

            case 'task':
                // Bulk update task title
                $taskTitle = $validated['task_title'] ?? '';
                
                if (empty($taskTitle)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Task title cannot be empty'
                    ], 400);
                }
                
                if ($isAutomatedTask) {
                    $updated = \DB::table('automate_tasks')
                        ->whereIn('id', $taskIds)
                        ->update(['title' => $taskTitle, 'updated_at' => now()]);
                } else {
                    $updated = Task::whereIn('id', $taskIds)
                        ->update(['title' => $taskTitle, 'updated_at' => now()]);
                }
                
                return response()->json([
                    'success' => true,
                    'message' => "$updated task(s) title updated!"
                ]);

            default:
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid action'
                ], 400);
        }
        } catch (\Throwable $e) {
            \Log::error('Bulk update failed', [
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
                'action' => $request->input('action'),
                'task_ids' => $request->input('task_ids'),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Bulk update failed: ' . (config('app.debug') ? $e->getMessage() : 'Please try again or contact support.'),
            ], 500);
        }
    }

    public function getUsersList()
    {
        $users = User::where('is_active', true)
            ->select('id', 'name')
            ->orderBy('name')
            ->get();
        return response()->json($users);
    }

    /**
     * Check if task details relevant to "task updated" WhatsApp (title, dates, ETA, assignee) changed.
     */
    private function taskDetailsChanged(Task $task, array $updateData): bool
    {
        $startNew = isset($updateData['start_date']) ? \Carbon\Carbon::parse($updateData['start_date']) : null;
        $startOld = $task->start_date ? \Carbon\Carbon::parse($task->start_date) : null;
        if ($startNew != $startOld) {
            return true;
        }
        if (($updateData['title'] ?? null) !== null && (string) $updateData['title'] !== (string) $task->title) {
            return true;
        }
        if (array_key_exists('eta_time', $updateData) && (int) ($updateData['eta_time'] ?? 0) !== (int) ($task->eta_time ?? 0)) {
            return true;
        }
        if (array_key_exists('assign_to', $updateData) && ($updateData['assign_to'] ?? null) != ($task->assign_to ?? null)) {
            return true;
        }
        return false;
    }

    /**
     * Bulk changes to automate_tasks must be allowed for every selected row.
     * Missing ids are ignored here; the action itself no-ops on rows that are gone.
     *
     * @param  list<int>  $taskIds
     */
    private function userMayBulkChangeAutomatedTasks(?User $user, array $taskIds, string $action): bool
    {
        if (! $user || $taskIds === []) {
            return false;
        }

        $templates = \DB::table('automate_tasks')->whereIn('id', $taskIds)->get();
        foreach ($templates as $template) {
            $allowed = $action === 'delete'
                ? AutomatedTaskAccess::canDelete($user, $template)
                : AutomatedTaskAccess::canModify($user, $template);
            if (! $allowed) {
                return false;
            }
        }

        return true;
    }

    // Automated Tasks Methods
    public function automatedIndex()
    {
        $user = Auth::user();
        $isAdmin = \App\Support\SuperAdminAccess::isTaskAdmin($user);
        $canManageChecklist = \App\Http\Controllers\AutomatedTaskChecklistController::canManageChecklist($user);

        // Get active users for filter dropdowns (same behavior as task page)
        $users = User::where('is_active', true)
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        $visibleTemplates = AutomatedTaskAccess::visibleTasks($user);
        $stats = [
            'total' => $visibleTemplates->count(),
            'daily' => $visibleTemplates->where('schedule_type', 'daily')->count(),
            'weekly' => $visibleTemplates->where('schedule_type', 'weekly')->count(),
            'monthly' => $visibleTemplates->where('schedule_type', 'monthly')->count(),
            'active' => $visibleTemplates->where('status', 'Todo')->count(),
        ];

        return view('tasks.automated', compact('stats', 'isAdmin', 'users', 'canManageChecklist'));
    }

    public function getAutomatedData()
    {
        $user = Auth::user();

        $tasks = AutomatedTaskAccess::visibleTasks($user);

        return response()->json($this->decorateAutomatedRows($tasks, $user, false));
    }

    /**
     * BOT rows of the Automated Tasks table: open tasks the app created that are not an Automated Task template and not an ATE rule.
     */
    public function botTasks(): \Illuminate\Http\JsonResponse
    {
        $rows = \App\Support\BotTasks::query()
            ->where(fn ($q) => $q->whereNull('status')->orWhereNotIn('status', ['Done', 'Archived']))
            ->orderByDesc('id')
            ->limit(1000)
            ->get(['id', 'title', 'group', 'assign_to', 'assignor', 'status', 'priority', 'created_at', 'link1', 'link2', 'link3', 'link4', 'link8', 'description', 'is_automate_task', 'eta_time']);

        $split = fn ($v) => array_values(array_filter(array_map('trim', explode(',', (string) $v))));
        $emails = $rows->flatMap(fn (Task $t) => array_merge($split($t->assignor), $split($t->assign_to)))->unique()->values();
        $people = $emails->isEmpty() ? collect() : User::query()->whereIn('email', $emails->all())->get(['email', 'name', 'avatar'])
            ->keyBy(fn ($u) => strtolower((string) $u->email));
        $names = fn ($v) => array_map(fn ($e) => (string) ($people[strtolower($e)]->name ?? $e), $split($v));
        $avatar = function ($v) use ($split, $people) {
            $first = $split($v)[0] ?? '';
            $file = $people[strtolower($first)]->avatar ?? null;

            return $file ? asset('storage/'.$file) : null;
        };

        return response()->json([
            'success' => true,
            'can_manage' => \App\Support\BotTasks::canManage(Auth::user()),
            'tasks' => $rows->map(fn (Task $task) => [
                'id' => (int) $task->id,
                'title' => (string) $task->title,
                'group' => (string) ($task->group ?? ''),
                'assign_to' => (string) ($task->assign_to ?? ''),
                'assignor' => (string) ($task->assignor ?? ''),
                'assignor_names' => $names($task->assignor),
                'assignee_names' => $names($task->assign_to),
                'assignor_avatar' => $avatar($task->assignor),
                'assignee_avatar' => $avatar($task->assign_to),
                'status' => (string) ($task->status ?? ''),
                'priority' => (string) ($task->priority ?? ''),
                'eta_time' => $task->eta_time,
                'link1' => (string) ($task->link1 ?? ''),
                'link2' => (string) ($task->link2 ?? ''),
                'link3' => (string) ($task->link3 ?? ''),
                'link4' => (string) ($task->link4 ?? ''),
                'source' => \App\Support\BotTasks::source($task),
                'created_at' => optional($task->created_at)->format('d M Y'),
                'edit_url' => route('tasks.edit', $task->id),
            ])->values(),
        ]);
    }

    /**
     * Adds assignor/assignee names, checklist/SOP flags and permission flags to template rows.
     * Used by both the active and the archived automated task tables.
     */
    private function decorateAutomatedRows($tasks, $user, bool $archived)
    {
        $formMeta = collect();
        $submissionCounts = collect();
        $sopPageIds = collect();
        if (\Schema::hasTable('automate_task_checklist_forms')) {
            $formSelect = ['id', 'automate_task_id'];
            if (\Schema::hasColumn('automate_task_checklist_forms', 'cl_id')) {
                $formSelect[] = 'cl_id';
            }
            $formMeta = \DB::table('automate_task_checklist_forms')
                ->select($formSelect)
                ->get()
                ->keyBy('automate_task_id');
        }
        if (\Schema::hasTable('automate_task_sop_pages')) {
            $sopPageIds = \DB::table('automate_task_sop_pages')->pluck('automate_task_id');
        }
        if (\Schema::hasTable('automate_task_checklist_submissions')) {
            $submissionCounts = \DB::table('automate_task_checklist_submissions')
                ->select('automate_task_id', \DB::raw('COUNT(*) as cnt'))
                ->groupBy('automate_task_id')
                ->pluck('cnt', 'automate_task_id');
        }

        // "Update" structure + "Update Reports" (separate tables from the checklist ones)
        $updateFormIds = collect();
        $updateSubmissionCounts = collect();
        if (\Schema::hasTable('automate_task_update_forms')) {
            $updateFormIds = \DB::table('automate_task_update_forms')->pluck('id', 'automate_task_id');
        }
        if (\Schema::hasTable('automate_task_update_submissions')) {
            $updateSubmissionCounts = \DB::table('automate_task_update_submissions')
                ->select('automate_task_id', \DB::raw('COUNT(*) as cnt'))
                ->groupBy('automate_task_id')
                ->pluck('cnt', 'automate_task_id');
        }

        // Map emails to names and avatar URLs
        $defaultAvatar = asset('images/users/avatar-2.jpg');
        $sopPageSet = $sopPageIds->map(fn ($v) => (int) $v)->flip();
        $currentEmail = strtolower(trim((string) ($user->email ?? '')));
        $tasksById = [];
        foreach ($tasks as $template) {
            $tasksById[(int) $template->id] = $template;
        }
        $tasks->each(function($task) use ($defaultAvatar, $formMeta, $submissionCounts, $updateFormIds, $updateSubmissionCounts, $sopPageSet, $currentEmail, $user, $tasksById, $archived) {
            if ($task->assignor) {
                $assignorUser = User::where('email', $task->assignor)->first();
                $task->assignor_id = $assignorUser ? $assignorUser->id : null;
                $task->assignor_name = $assignorUser ? $assignorUser->name : $task->assignor;
                $task->assignor_avatar = $assignorUser && $assignorUser->avatar
                    ? asset('storage/' . $assignorUser->avatar)
                    : $defaultAvatar;
            } else {
                $task->assignor_id = null;
                $task->assignor_name = '-';
                $task->assignor_avatar = null;
            }

            if ($task->assign_to) {
                $assigneeUser = User::where('email', $task->assign_to)->first();
                $task->assignee_id = $assigneeUser ? $assigneeUser->id : null;
                $task->assignee_name = $assigneeUser ? $assigneeUser->name : $task->assign_to;
                $task->assignee_avatar = $assigneeUser && $assigneeUser->avatar
                    ? asset('storage/' . $assigneeUser->avatar)
                    : $defaultAvatar;
            } else {
                $task->assignee_id = null;
                $task->assignee_name = '-';
                $task->assignee_avatar = null;
            }

            $form = $formMeta->get($task->id);
            $task->has_checklist_form = (bool) $form;
            if ($form) {
                $task->checklist_form_id = $form->id;
                $storedCl = trim((string) ($form->cl_id ?? ''));
                $task->cl_id = $storedCl !== '' ? $storedCl : AutomatedTaskChecklistIds::format((int) $form->id);
            } else {
                $task->checklist_form_id = null;
                $task->cl_id = null;
            }
            $task->checklist_submission_count = (int) ($submissionCounts[$task->id] ?? 0);
            $task->has_update_form = $updateFormIds->has($task->id);
            $task->update_submission_count = (int) ($updateSubmissionCounts[$task->id] ?? 0);
            $task->has_sop_page = $sopPageSet->has((int) $task->id);
            $hasSopFile = trim((string) ($task->link3 ?? '')) !== '';
            $task->has_sop_link = $hasSopFile;
            $task->sop_page_url = ($hasSopFile || $task->has_sop_page) ? url('/tasks/automated/'.$task->id.'/sop-page') : null;
            if ($archived) {
                // Archived templates are read-only; the only action is restore.
                $task->can_modify = false;
                $task->can_delete = false;
                $task->can_restore = AutomatedTaskAccess::canDelete($user, $task, $tasksById);
            } else {
                $task->can_modify = AutomatedTaskAccess::canModify($user, $task, $tasksById);
                $task->can_delete = AutomatedTaskAccess::canDelete($user, $task, $tasksById);
                $task->can_restore = false;
                $task->can_edit_l2 = AutomatedTaskAccess::canEditL2($user, $task, $tasksById);
            }
            if ($archived) {
                $task->can_edit_l2 = false;
            }
            $task->is_sop_assignor = $task->can_modify || ($currentEmail !== '' && strtolower(trim((string) ($task->assignor ?? ''))) === $currentEmail);
            $task->can_create_sop_page = $hasSopFile && $task->can_modify;
        });

        return $tasks;
    }

    public function uploadIndex()
    {
        return view('tasks.upload');
    }

    public function downloadTemplate(Request $request)
    {
        $format = strtolower((string) $request->query('format', 'xlsx'));

        return $this->taskSheetImport->downloadTemplate(in_array($format, ['csv', 'xlsx'], true) ? $format : 'xlsx');
    }

    public function importCsv(Request $request)
    {
        $file = $request->file('csv_file') ?? $request->file('file');
        if (! $file) {
            return response()->json([
                'success' => false,
                'imported' => 0,
                'skipped' => 0,
                'errors' => ['Please select a CSV or Excel file.'],
                'message' => 'Please select a CSV or Excel file.',
            ], 422);
        }

        $request->merge(['csv_file' => $file]);
        $request->validate([
            'csv_file' => 'required|file|max:10240',
        ]);

        $extension = strtolower((string) $file->getClientOriginalExtension());
        if (! in_array($extension, ['csv', 'txt', 'xlsx', 'xls', 'xlsm', 'ods'], true)) {
            return response()->json([
                'success' => false,
                'imported' => 0,
                'skipped' => 0,
                'errors' => ['Please upload a CSV or Excel sheet (.csv, .xlsx, .xls).'],
                'message' => 'Please upload a CSV or Excel sheet (.csv, .xlsx, .xls).',
            ], 422);
        }

        try {
            $result = $this->taskSheetImport->import($file, Auth::user());
        } catch (\Throwable $e) {
            \Log::warning('Task sheet import failed: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'imported' => 0,
                'skipped' => 0,
                'errors' => ['Could not read the sheet. Please use the downloadable template.'],
                'message' => 'Could not read the sheet. Please use the downloadable template.',
            ], 422);
        }

        return response()->json([
            'success' => $result['imported'] > 0,
            'imported' => $result['imported'],
            'skipped' => $result['skipped'],
            'errors' => $result['errors'],
            'warnings' => $result['warnings'],
            'tasks' => $result['tasks'],
            'message' => $result['message'],
        ], $result['imported'] > 0 || $result['skipped'] > 0 ? 200 : 422);
    }

    public function automatedCreate()
    {
        $users = User::active()->orderBy('name')->get();
        return view('tasks.automated-create', compact('users'));
    }

    public function automatedStore(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string',
            'group' => 'nullable|string',
            'priority' => 'nullable|in:Low,Normal,High,Urgent',
            'assignor_id' => 'nullable|exists:users,id',
            'assignee_id' => 'required_without:assignee_ids|nullable|exists:users,id',
            'assignee_ids' => 'required_without:assignee_id|nullable|array|min:1',
            'assignee_ids.*' => 'exists:users,id',
            'etc_minutes' => 'nullable|integer',
            'tid' => 'nullable|date',
            'schedule_type' => 'required|in:daily,weekly,monthly',
            'schedule_time' => 'nullable',
            'schedule_days' => 'nullable|string',
            'l1' => 'nullable|string',
            'l2' => 'nullable|string',
            'training_link' => 'nullable|string',
            'video_link' => 'nullable|string',
            'form_link' => 'nullable|string',
            'form_report_link' => 'nullable|string',
            'checklist_link' => 'nullable|string',
            'description' => 'nullable|string',
        ], [
            'assignee_id.required_without' => 'Please select at least one assignee.',
            'assignee_ids.required_without' => 'Please select at least one assignee.',
            'assignee_ids.min' => 'Please select at least one assignee.',
        ]);
        
        // Set default priority to Normal if not provided
        $validated['priority'] = $validated['priority'] ?? 'Normal';
        if (($validated['schedule_type'] ?? '') === 'daily') {
            $validated['schedule_time'] = TaskBusinessTime::dailyGenerateTime();
        }
        $validated['schedule_days'] = AutomatedTaskSchedule::applyDefaultDays(
            (string) ($validated['schedule_type'] ?? ''),
            $validated['schedule_days'] ?? ''
        );

        $user = Auth::user();
        $isAdmin = \App\Support\SuperAdminAccess::isTaskAdmin($user);
        
        $assignorEmail = $isAdmin && $request->has('assignor_id') 
            ? User::find($validated['assignor_id'])->email ?? $user->email
            : $user->email;

        // Resolve assignee emails (multi-assignee aware, with single-assignee fallback).
        $assigneeIds = $request->input('assignee_ids', []);
        if (! is_array($assigneeIds)) {
            $assigneeIds = [];
        }
        $assigneeIds = array_values(array_filter(array_map('intval', $assigneeIds)));
        if ($assigneeIds === [] && ! empty($validated['assignee_id'])) {
            $assigneeIds = [(int) $validated['assignee_id']];
        }

        $usersById = User::whereIn('id', $assigneeIds)->get()->keyBy('id');
        $assigneeEmails = [];
        foreach ($assigneeIds as $id) {
            $email = $usersById->get($id)->email ?? null;
            if ($email) {
                $assigneeEmails[] = $email;
            }
        }

        $splitIntoCopies = $request->has('split_tasks') && count($assigneeEmails) > 1;

        // "Joint" keeps one template with all emails; "Split" makes one per assignee.
        $assignToList = $splitIntoCopies
            ? array_map(fn ($email) => [$email], $assigneeEmails)
            : [[implode(', ', $assigneeEmails)]];
        $assignToList = array_map(fn ($emails) => implode(', ', $emails), $assignToList);

        // Channel option: one template per active channel, Group = channel name.
        $groups = [$validated['group'] ?? null];
        $forAllChannels = $request->boolean('create_for_all_channels');
        if ($forAllChannels) {
            $channelNames = ChannelMaster::query()
                ->whereRaw('LOWER(TRIM(status)) = ?', ['active'])
                ->orderBy('id')
                ->pluck('channel')
                ->map(fn ($name) => trim((string) $name))
                ->filter(fn ($name) => $name !== '')
                ->unique(fn ($name) => mb_strtolower($name))
                ->values()
                ->all();

            if ($channelNames === []) {
                return redirect()->back()->with('error', 'No active channels found.')->withInput();
            }
            $groups = array_map(fn ($name) => mb_substr($name, 0, 255), $channelNames);
        }

        $baseTemplate = [
            'title' => $validated['title'],
            'priority' => $validated['priority'],
            'description' => $validated['description'] ?? '',
            'assignor' => $assignorEmail,
            'eta_time' => $validated['etc_minutes'] ?? 10,
            'start_date' => $validated['tid'] ?? now(),
            'due_date' => $validated['tid'] ?? now(),
            'split_tasks' => $splitIntoCopies ? 1 : 0,
            'schedule_type' => $validated['schedule_type'],
            'schedule_time' => $validated['schedule_time'],
            'schedule_days' => $validated['schedule_days'] ?? '',
            'status' => 'Todo',
            'link1' => $validated['l1'],
            'link2' => $validated['l2'],
            'link3' => $validated['training_link'],
            'link4' => $validated['video_link'],
            'link5' => $validated['form_link'],
            'link6' => $validated['form_report_link'],
            'link7' => $validated['checklist_link'],
            'workspace' => 0,
            'order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        $createdCount = DB::transaction(function () use ($groups, $assignToList, $baseTemplate) {
            $count = 0;
            foreach ($groups as $group) {
                foreach ($assignToList as $assignTo) {
                    $row = $baseTemplate;
                    $row['group'] = $group;
                    $row['assign_to'] = $assignTo !== '' ? $assignTo : null;
                    if (($row['schedule_type'] ?? '') === 'daily') {
                        $row['schedule_days'] = AutomatedTaskSchedule::dailyDaysForAssignee($row['schedule_days'] ?? '', $row['assign_to']);
                    }
                    \DB::table('automate_tasks')->insert($row);
                    $count++;
                }
            }

            return $count;
        });

        // Note: Task instances will be created automatically by the scheduler when it's time to execute
        // No immediate insert into tasks table

        $scheduleInfo = $validated['schedule_type'];
        if ($request->input('schedule_days')) {
            $scheduleInfo .= ' (' . $request->input('schedule_days') . ')';
        }
        $scheduleInfo .= ' at ' . ($validated['schedule_time'] ?? 'scheduled time');

        $successMessage = $createdCount > 1
            ? 'Scheduled '.$createdCount.' automated tasks! Will execute: '.$scheduleInfo
            : 'Automated task scheduled! Will execute: ' . $scheduleInfo;
        if ($request->input('after_create') === 'another') {
            return redirect()->route('tasks.automatedCreate')->with('success', $successMessage);
        }

        return redirect()->route('tasks.automated')->with('success', $successMessage);
    }

    /**
     * Convert a normal (manual) task into a recurring automated task template.
     *
     * Creates an automate_tasks row from the task's details plus the chosen schedule.
     * When the task is still open it is linked to the new template as its current
     * instance, so the scheduler does not create a duplicate for the same day.
     */
    public function convertToAutomated(Request $request, $id)
    {
        $task = Task::findOrFail($id);

        $user = Auth::user();
        if (! $user || ! TaskPolicy::userCanEditTask($user, $task)) {
            return response()->json([
                'success' => false,
                'message' => 'Only the assignor or the president can convert this task to an automated task.',
            ], 403);
        }

        if ($task->is_automate_task || ! empty($task->automate_task_id)) {
            return response()->json([
                'success' => false,
                'message' => 'This task is already an automated task.',
            ], 422);
        }
        if ((int) ($task->parent_task_id ?? 0) > 0) {
            return response()->json([
                'success' => false,
                'message' => 'Subtasks cannot be converted. Convert the parent task instead.',
            ], 422);
        }

        $validated = $request->validate([
            'schedule_type' => 'required|in:daily,weekly,monthly',
            'schedule_days' => 'nullable|string|max:255',
            'schedule_time' => 'nullable|string|max:8',
        ]);

        $scheduleType = $validated['schedule_type'];
        $scheduleTime = $validated['schedule_time'] ?? null;
        if ($scheduleType === 'daily' || ! $scheduleTime) {
            $scheduleTime = TaskBusinessTime::dailyGenerateTime();
        }
        $scheduleDays = AutomatedTaskSchedule::applyDefaultDays($scheduleType, $validated['schedule_days'] ?? '');

        if ($scheduleType === 'monthly' && trim($scheduleDays) === '') {
            return response()->json([
                'success' => false,
                'message' => 'Select at least one date for a monthly automated task.',
            ], 422);
        }
        if ($scheduleType === 'daily') {
            // Daily templates run every day unless specific weekdays are listed.
            // Sunday-off assignees keep Monday–Saturday only.
            $scheduleDays = AutomatedTaskSchedule::dailyDaysForAssignee(trim($scheduleDays), $task->assign_to ?: null);
        }

        $now = now();
        $row = [
            'title' => $task->title,
            'description' => $task->description ?? '',
            'group' => $task->group,
            'priority' => $task->priority ?: 'Normal',
            'assignor' => $task->getRawOriginal('assignor') ?: $user->email,
            'assign_to' => $task->assign_to ?: null,
            'eta_time' => $task->eta_time ?: 10,
            'start_date' => $task->start_date ?? $now,
            'due_date' => $task->due_date ?? $task->start_date ?? $now,
            'split_tasks' => $task->split_tasks ? 1 : 0,
            'schedule_type' => $scheduleType,
            'schedule_time' => $scheduleTime,
            'schedule_days' => $scheduleDays,
            'status' => 'Todo',
            'link1' => $task->link1 ?? '',
            'link2' => $task->link2 ?? '',
            'link3' => $task->link3 ?? '',
            'link4' => $task->link4 ?? '',
            'link5' => $task->link5 ?? '',
            'link6' => $task->link6 ?? '',
            'link7' => $task->link7 ?? '',
            'workspace' => $task->workspace ?? 0,
            'order' => $task->order ?? 0,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        if (Schema::hasColumn('automate_tasks', 'link8')) {
            $row['link8'] = $task->link8 ?? '';
        }
        if (Schema::hasColumn('automate_tasks', 'link9')) {
            $row['link9'] = $task->link9 ?? '';
        }
        if (Schema::hasColumn('automate_tasks', 'image')) {
            $row['image'] = $task->image;
        }

        // An open task becomes the template's current instance; a finished one is left as history.
        $linkTask = ! in_array((string) $task->status, ['Done', 'Archived'], true);

        $automateTaskId = DB::transaction(function () use ($row, $task, $linkTask, $scheduleType, $scheduleTime, $now) {
            $automateTaskId = (int) DB::table('automate_tasks')->insertGetId($row);

            if ($linkTask) {
                DB::table('tasks')->where('id', $task->id)->update([
                    'is_automate_task' => 1,
                    'automate_task_id' => $automateTaskId,
                    'task_type' => 'automate_task',
                    'schedule_type' => $scheduleType,
                    'schedule_time' => $scheduleTime,
                    'updated_at' => $now,
                ]);
            }

            return $automateTaskId;
        });

        $scheduleInfo = $scheduleType;
        if ($scheduleDays !== '') {
            $scheduleInfo .= ' ('.$scheduleDays.')';
        }
        $scheduleInfo .= ' at '.$scheduleTime;

        return response()->json([
            'success' => true,
            'message' => 'Task converted to an automated task. Will execute: '.$scheduleInfo,
            'automate_task_id' => $automateTaskId,
            'linked' => $linkTask,
            'task' => [
                'id' => $task->id,
                'is_automate_task' => $linkTask ? 1 : 0,
                'automate_task_id' => $linkTask ? $automateTaskId : null,
                'task_type' => $linkTask ? 'automate_task' : $task->task_type,
                'schedule_type' => $linkTask ? $scheduleType : $task->schedule_type,
            ],
        ]);
    }

    public function automatedEdit($id)
    {
        $taskModel = \DB::table('automate_tasks')->where('id', $id)->first();
        
        if (!$taskModel) {
            return redirect()->route('tasks.automated')->with('error', 'Automated task not found');
        }

        $user = Auth::user();
        $canEditAll = $user && AutomatedTaskAccess::canModify($user, $taskModel);
        if (! $user || (! $canEditAll && ! AutomatedTaskAccess::canEditL2($user, $taskModel))) {
            return redirect()->route('tasks.automated')->with('error', 'You are not allowed to edit this automated task.');
        }
        
        $users = User::all();
        
        // Create a data object with all mapped fields for the form
        $task = (object)[
            'id' => $taskModel->id,
            'title' => $taskModel->title,
            'description' => $taskModel->description,
            'group' => $taskModel->group,
            'priority' => $taskModel->priority,
            'assignor_id' => null,
            'assignee_id' => null,
            'split_tasks' => $taskModel->split_tasks,
            'flag_raise' => $taskModel->flag_raise ?? 0,
            'etc_minutes' => $taskModel->eta_time ?? 10,
            'tid' => $taskModel->start_date,
            'l1' => $taskModel->link1 ?? '',
            'l2' => $taskModel->link2 ?? '',
            'training_link' => $taskModel->link3 ?? '',
            'video_link' => $taskModel->link4 ?? '',
            'form_link' => $taskModel->link5 ?? '',
            'form_report_link' => $taskModel->link6 ?? '',
            'checklist_link' => $taskModel->link7 ?? '',
            'pl' => $taskModel->link8 ?? '',
            'process' => $taskModel->link9 ?? '',
            'image' => $taskModel->image ?? null,
            'assignor' => $taskModel->assignor,
            'assign_to' => $taskModel->assign_to,
            'schedule_type' => $taskModel->schedule_type ?? 'daily',
            'schedule_days' => $taskModel->schedule_days ?? '',
            'schedule_time' => $taskModel->schedule_time ?? TaskBusinessTime::dailyGenerateTime(),
        ];
        
        // Map assignor (email or older display-name rows) to user IDs for the form
        if ($taskModel->assignor) {
            $assignorUser = TaskPolicy::findUserForAssignorValue($taskModel->assignor);
            $task->assignor_id = $assignorUser ? $assignorUser->id : null;
        }
        
        if ($taskModel->assign_to) {
            $assignToEmail = trim($taskModel->assign_to);
            
            // If there are multiple emails, take the first one
            if (strpos($assignToEmail, ',') !== false) {
                $emails = array_map('trim', explode(',', $assignToEmail));
                $assignToEmail = $emails[0];
            }
            
            $assigneeUser = User::where('email', $assignToEmail)->first();
            $task->assignee_id = $assigneeUser ? $assigneeUser->id : null;
        }
        
        // Active people only, but keep whoever is already saved on this task selectable.
        $users = User::activeOrIds([$task->assignor_id, $task->assignee_id])->orderBy('name')->get();

        return view('tasks.automated-edit', compact('task', 'users', 'canEditAll'));
    }

    public function automatedUpdate(Request $request, $id)
    {
        $user = Auth::user();
        $existing = \DB::table('automate_tasks')->where('id', $id)->first();
        if (!$existing) {
            return redirect()->route('tasks.automated')->with('error', 'Automated task not found.');
        }

        $canEditAll = $user && AutomatedTaskAccess::canModify($user, $existing);
        if (! $canEditAll) {
            if (! $user || ! AutomatedTaskAccess::canEditL2($user, $existing)) {
                if ($request->expectsJson()) {
                    return response()->json(['message' => 'You are not allowed to edit this automated task.'], 403);
                }

                return redirect()->route('tasks.automated')->with('error', 'You are not allowed to edit this automated task.');
            }

            // Viewers may change the link, image and time fields. Everything else is ignored.
            return $this->saveAutomatedTaskL2($request, $existing, false, false);
        }

        $validated = $request->validate([
            'title' => 'required|string',
            'group' => 'nullable|string',
            'priority' => 'nullable|in:Low,Normal,High,Urgent',
            'etc_minutes' => 'nullable|integer',
            'schedule_type' => 'required|in:daily,weekly,monthly',
            'schedule_days' => 'nullable|string',
            'schedule_time' => 'nullable',
            'assignor_id' => 'nullable|exists:users,id',
            'assignee_id' => 'nullable|exists:users,id',
            'description' => 'nullable|string',
            'l1' => 'nullable|string|max:2048',
            'l2' => 'nullable|string|max:2048',
            'training_link' => 'nullable|string|max:2048',
            'video_link' => 'nullable|string|max:2048',
            'form_link' => 'nullable|string|max:2048',
            'form_report_link' => 'nullable|string|max:2048',
            'checklist_link' => 'nullable|string|max:2048',
            'pl' => 'nullable|string|max:2048',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:10240',
        ]);
        
        // Set default priority to Normal if not provided
        $validated['priority'] = $validated['priority'] ?? 'Normal';
        if (($validated['schedule_type'] ?? '') === 'daily') {
            $validated['schedule_time'] = TaskBusinessTime::dailyGenerateTime();
        }
        $validated['schedule_days'] = AutomatedTaskSchedule::applyDefaultDays(
            (string) ($validated['schedule_type'] ?? ''),
            $validated['schedule_days'] ?? ''
        );

        // Whoever may modify this template (its assignor or the president) can hand it to another assignor.
        $assignorEmail = $existing->assignor ?? $user->email;
        if ($request->filled('assignor_id')) {
            $assignorUser = User::find($validated['assignor_id']);
            $assignorEmail = $assignorUser ? $assignorUser->email : $assignorEmail;
        }

        // Resolve assignee email from assignee_id
        $assigneeEmail = null;
        if ($request->filled('assignee_id')) {
            $assigneeUser = User::find($validated['assignee_id']);
            $assigneeEmail = $assigneeUser ? $assigneeUser->email : null;
        }
        if (($validated['schedule_type'] ?? '') === 'daily') {
            $validated['schedule_days'] = AutomatedTaskSchedule::dailyDaysForAssignee(
                $validated['schedule_days'] ?? '',
                $assigneeEmail ?: ($existing->assign_to ?? null)
            );
        }

        $imageName = $existing->image ?? null;
        if ($request->hasFile('image')) {
            if ($imageName && file_exists(public_path('uploads/tasks/' . $imageName))) {
                @unlink(public_path('uploads/tasks/' . $imageName));
            }
            $image = $request->file('image');
            $imageName = time() . '_' . $image->getClientOriginalName();
            $image->move(public_path('uploads/tasks'), $imageName);
        }

        $description = $validated['description'] ?? $existing->description ?? '';

        // automate_tasks historically had link1–link7 only; link8/link9/image may exist after migration.
        $automateUpdate = [
            'title' => $validated['title'],
            'description' => $description,
            'group' => $validated['group'],
            'priority' => $validated['priority'],
            'eta_time' => $validated['etc_minutes'] ?? 10,
            'schedule_type' => $validated['schedule_type'],
            'schedule_days' => $validated['schedule_days'] ?? '',
            'schedule_time' => $validated['schedule_time'],
            'assignor' => $assignorEmail,
            'assign_to' => $assigneeEmail,
            'link1' => $validated['l1'] ?? '',
            'link2' => $validated['l2'] ?? '',
            'link3' => $validated['training_link'] ?? '',
            'link4' => $validated['video_link'] ?? '',
            'link5' => $validated['form_link'] ?? '',
            'link6' => $validated['form_report_link'] ?? '',
            'link7' => $validated['checklist_link'] ?? '',
            'updated_at' => now(),
        ];
        if (Schema::hasColumn('automate_tasks', 'link8')) {
            $automateUpdate['link8'] = $validated['pl'] ?? '';
        }
        if (Schema::hasColumn('automate_tasks', 'link9')) {
            $automateUpdate['link9'] = $existing->link9 ?? '';
        }
        if (Schema::hasColumn('automate_tasks', 'image')) {
            $automateUpdate['image'] = $imageName;
        }

        \DB::table('automate_tasks')->where('id', $id)->update($automateUpdate);

        // Update any existing executed instances in tasks table (including assignor/assignee and links)
        $tasksUpdate = [
            'title' => $validated['title'],
            'description' => $description,
            'group' => $validated['group'],
            'priority' => $validated['priority'],
            'eta_time' => $validated['etc_minutes'] ?? 10,
            'schedule_type' => $validated['schedule_type'],
            'assignor' => $assignorEmail,
            'assign_to' => $assigneeEmail,
            'link1' => $validated['l1'] ?? '',
            'link2' => $validated['l2'] ?? '',
            'link3' => $validated['training_link'] ?? '',
            'link4' => $validated['video_link'] ?? '',
            'link5' => $validated['form_link'] ?? '',
            'link6' => $validated['form_report_link'] ?? '',
            'link7' => $validated['checklist_link'] ?? '',
            'link8' => $validated['pl'] ?? '',
            'link9' => $existing->link9 ?? '',
            'image' => $imageName,
            'updated_at' => now(),
        ];
        \DB::table('tasks')->where('automate_task_id', $id)->update($tasksUpdate);

        return redirect()->route('tasks.automated')->with('success', 'Automated task updated! New schedule will take effect immediately.');
    }

    /**
     * Table/API save for the L2 field. Full editors and anyone who can view the template may use it.
     */
    public function updateAutomatedL2(Request $request, $id): JsonResponse
    {
        $existing = \DB::table('automate_tasks')->where('id', $id)->first();
        if (! $existing) {
            return response()->json(['message' => 'Automated task not found.'], 404);
        }

        $user = Auth::user();
        if (! $user || ! AutomatedTaskAccess::canEditL2($user, $existing)) {
            return response()->json(['message' => 'You are not allowed to edit L2 on this automated task.'], 403);
        }

        return $this->saveAutomatedTaskL2($request, $existing, true, true);
    }

    /**
     * Viewers may save the link, image and time fields. A direct L2 save only writes L2.
     * Title, group, people and schedule type on the request are ignored.
     *
     * @return \Illuminate\Http\RedirectResponse|JsonResponse
     */
    private function saveAutomatedTaskL2(Request $request, object $existing, bool $asJson, bool $l2Only = false)
    {
        $rules = [
            'l2' => 'nullable|string|max:2048',
        ];
        if (! $l2Only) {
            $rules = array_merge($rules, [
                'l1' => 'nullable|string|max:2048',
                'training_link' => 'nullable|string|max:2048',
                'video_link' => 'nullable|string|max:2048',
                'form_link' => 'nullable|string|max:2048',
                'form_report_link' => 'nullable|string|max:2048',
                'checklist_link' => 'nullable|string|max:2048',
                'schedule_time' => 'nullable',
                'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:10240',
            ]);
        }
        $validated = $request->validate($rules);

        $linkMap = $l2Only
            ? ['link2' => 'l2']
            : [
                'link1' => 'l1',
                'link2' => 'l2',
                'link3' => 'training_link',
                'link4' => 'video_link',
                'link5' => 'form_link',
                'link6' => 'form_report_link',
                'link7' => 'checklist_link',
            ];

        $update = ['updated_at' => now()];
        foreach ($linkMap as $column => $field) {
            if ($request->exists($field)) {
                $update[$column] = trim((string) ($validated[$field] ?? ''));
            }
        }
        if (! $l2Only && $request->filled('schedule_time')) {
            $update['schedule_time'] = $validated['schedule_time'];
        }
        if (! $l2Only && $request->hasFile('image')) {
            $imageName = $existing->image ?? null;
            if ($imageName && file_exists(public_path('uploads/tasks/'.$imageName))) {
                @unlink(public_path('uploads/tasks/'.$imageName));
            }
            $image = $request->file('image');
            $imageName = time().'_'.$image->getClientOriginalName();
            $image->move(public_path('uploads/tasks'), $imageName);
            if (Schema::hasColumn('automate_tasks', 'image')) {
                $update['image'] = $imageName;
            }
        }

        \DB::table('automate_tasks')->where('id', $existing->id)->update($update);
        $taskUpdate = $update;
        unset($taskUpdate['updated_at']);
        if ($taskUpdate !== []) {
            $taskUpdate['updated_at'] = now();
            \DB::table('tasks')->where('automate_task_id', $existing->id)->update($taskUpdate);
        }

        $l2 = array_key_exists('link2', $update) ? $update['link2'] : (string) ($existing->link2 ?? '');

        if ($asJson || $request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Saved.',
                'l2' => $l2,
                'link2' => $l2,
            ]);
        }

        return redirect()->route('tasks.automated')->with('success', 'Saved.');
    }

    public function updateAutomatedSop(Request $request, $id): JsonResponse
    {
        $existing = \DB::table('automate_tasks')->where('id', $id)->first();
        if (! $existing) {
            return response()->json(['message' => 'Automated task not found.'], 404);
        }

        $user = Auth::user();
        if (! $user || ! AutomatedTaskAccess::canModify($user, $existing)) {
            return response()->json(['message' => 'You are not allowed to update this automated task.'], 403);
        }

        $validated = $request->validate([
            'sop_link' => 'nullable|string|max:2048',
            'file' => 'nullable|file|max:20480|mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,png,jpg,jpeg,gif,webp,txt,csv',
        ]);

        $link = trim((string) ($validated['sop_link'] ?? ''));

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $dir = public_path('uploads/tasks/sop');
            if (! is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $file->getClientOriginalName());
            $filename = $id.'_'.time().'_'.$safeName;
            $file->move($dir, $filename);
            $link = asset('uploads/tasks/sop/'.$filename);
        }

        if ($link === '') {
            return response()->json(['message' => 'Upload a file or enter an SOP link.'], 422);
        }

        $now = now();
        \DB::table('automate_tasks')->where('id', $id)->update([
            'link3' => $link,
            'updated_at' => $now,
        ]);
        \DB::table('tasks')
            ->where('automate_task_id', $id)
            ->whereNull('deleted_at')
            ->update([
                'link3' => $link,
                'updated_at' => $now,
            ]);

        return response()->json([
            'message' => 'SOP saved.',
            'sop_link' => $link,
        ]);
    }

    public function automatedDestroy($id)
    {
        $user = Auth::user();
        $task = \DB::table('automate_tasks')->where('id', $id)->first();
        if (! $task) {
            return response()->json(['success' => false, 'message' => 'Automated task not found.'], 404);
        }
        if (! $user || ! AutomatedTaskAccess::canDelete($user, $task)) {
            return response()->json([
                'success' => false,
                'message' => 'You are not allowed to delete this automated task.',
            ], 403);
        }

        // Archive (not hard-delete) the template together with its subtask templates.
        // Already-generated task instances are left untouched.
        $archivedIds = \App\Support\AutomatedTaskArchive::archive([(int) $id], $user->email ?? null);
        $subCount = max(0, count($archivedIds) - 1);
        $extra = $subCount > 0 ? ' (including ' . $subCount . ' subtask template(s))' : '';

        return response()->json(['success' => true, 'message' => 'Automated task archived!' . $extra]);
    }

    public function getArchivedAutomatedData()
    {
        $user = Auth::user();
        \App\Support\AutomatedTaskArchive::ensureTable();

        $rows = \DB::table(\App\Support\AutomatedTaskArchive::TABLE)
            ->orderByDesc('archived_at')
            ->orderByDesc('id')
            ->get();

        $tasks = AutomatedTaskAccess::filterVisible($user, $rows);

        return response()->json($this->decorateAutomatedRows($tasks, $user, true));
    }

    public function restoreArchivedAutomated(Request $request)
    {
        $user = Auth::user();
        $ids = $request->input('task_ids', []);
        if (! is_array($ids)) {
            $ids = [];
        }
        $ids = array_values(array_filter(array_map('intval', $ids), fn ($v) => $v > 0));
        if ($ids === []) {
            return response()->json(['success' => false, 'message' => 'No archived tasks selected.'], 422);
        }

        \App\Support\AutomatedTaskArchive::ensureTable();
        $rows = \DB::table(\App\Support\AutomatedTaskArchive::TABLE)->get();
        $byId = [];
        foreach ($rows as $row) {
            $byId[(int) $row->id] = $row;
        }
        foreach ($ids as $id) {
            if (! isset($byId[$id]) || ! $user || ! AutomatedTaskAccess::canDelete($user, $byId[$id], $byId)) {
                return response()->json([
                    'success' => false,
                    'message' => 'You are not allowed to restore this automated task.',
                ], 403);
            }
        }

        $restored = \App\Support\AutomatedTaskArchive::restore($ids);

        return response()->json([
            'success' => true,
            'message' => count($restored) . ' automated task(s) restored!',
        ]);
    }

    /**
     * List subtask templates under an automated parent template.
     */
    public function automatedSubtasks($id)
    {
        $parent = \DB::table('automate_tasks')->where('id', $id)->first();
        if (! $parent) {
            return response()->json(['error' => 'Automated task not found.'], 404);
        }

        $user = Auth::user();
        if (! $user || ! AutomatedTaskAccess::canView($user, $parent)) {
            return response()->json(['error' => 'You are not allowed to view this automated task.'], 403);
        }

        $subtasks = \DB::table('automate_tasks')
            ->where('parent_task_id', $id)
            ->orderBy('subtask_order')
            ->orderBy('id')
            ->get();

        return response()->json($subtasks);
    }

    /**
     * Create a subtask template under an automated parent. When the parent fires,
     * child templates are also fired as normal task instances.
     */
    public function storeAutomatedSubtask(Request $request, $id)
    {
        $parent = \DB::table('automate_tasks')->where('id', $id)->first();
        if (! $parent) {
            return response()->json(['success' => false, 'error' => 'Automated task not found.'], 404);
        }

        $user = Auth::user();
        if (! $user || ! AutomatedTaskAccess::canModify($user, $parent)) {
            return response()->json([
                'success' => false,
                'error' => 'You are not allowed to change this automated task.',
            ], 403);
        }

        $validated = $request->validate([
            'title' => 'required|string|max:1000',
            'description' => 'nullable|string',
            'priority' => 'required|in:low,normal,high',
            'assignee_id' => 'nullable|exists:users,id',
            'etc_minutes' => 'nullable|integer',
        ]);

        $assignorEmail = $user->email;
        $assigneeEmail = null;
        if (! empty($validated['assignee_id'])) {
            $assigneeUser = User::find($validated['assignee_id']);
            $assigneeEmail = $assigneeUser ? $assigneeUser->email : null;
        }

        $maxOrder = (int) \DB::table('automate_tasks')->where('parent_task_id', $id)->max('subtask_order');

        $subtaskId = \DB::table('automate_tasks')->insertGetId([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'group' => $parent->group,
            'priority' => $validated['priority'],
            'assignor' => $assignorEmail,
            'assign_to' => $assigneeEmail,
            'parent_task_id' => $id,
            'subtask_order' => $maxOrder + 1,
            'eta_time' => $validated['etc_minutes'] ?? 10,
            'schedule_type' => $parent->schedule_type,
            'schedule_time' => $parent->schedule_time,
            'schedule_days' => $parent->schedule_days,
            'status' => 'Todo',
            'split_tasks' => 0,
            'start_date' => $parent->start_date,
            'due_date' => $parent->due_date,
            'link1' => $parent->link1 ?? null,
            'link2' => $parent->link2 ?? null,
            'link3' => $parent->link3 ?? null,
            'link4' => $parent->link4 ?? null,
            'link5' => $parent->link5 ?? null,
            'link6' => $parent->link6 ?? null,
            'link7' => $parent->link7 ?? null,
            'link8' => $parent->link8 ?? null,
            'link9' => $parent->link9 ?? null,
            'image' => null,
            'order' => $parent->order ?? 0,
            'workspace' => $parent->workspace ?? 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $subtask = \DB::table('automate_tasks')->where('id', $subtaskId)->first();

        return response()->json([
            'success' => true,
            'message' => 'Automated subtask created successfully.',
            'subtask' => $subtask,
        ]);
    }

    /**
     * List tasks deleted today (office timezone) so users can spot accidental deletions.
     * Visibility: admins see everything; others see only rows where they were assignor or in assign_to,
     * plus anything they themselves deleted today.
     */
    public function todayDeletedData(Request $request)
    {
        $user = Auth::user();
        if (!$user || !TaskPolicy::userCanAccessTaskMaintenanceTools($user)) {
            return response()->json(['data' => [], 'count' => 0], $user ? 403 : 401);
        }

        $todayStart = TaskBusinessTime::todayStart();
        $todayEnd = TaskBusinessTime::todayEnd();

        $query = DeletedTask::query()
            ->whereBetween('deleted_at', [$todayStart, $todayEnd]);

        // True total (not affected by the row limit), and a breakdown so the UI can show
        // "1,103 auto-expired, 19 manual" — useful when the daily-auto cleanup just ran.
        $totalCount = (clone $query)->count();
        $autoCount = (clone $query)->whereRaw('LOWER(deleted_by_email) = ?', ['system@auto'])->count();
        $manualCount = max(0, $totalCount - $autoCount);

        // Cap rows actually rendered to keep the modal snappy. The badge / footer still show the
        // true total above so the user knows nothing is hidden — they can use Refresh after reverting.
        $rowLimit = (int) $request->query('limit', 2000);
        $rowLimit = max(100, min($rowLimit, 5000));

        $rows = $query->orderBy('deleted_at', 'desc')->limit($rowLimit)->get();

        $data = $rows->map(function ($r) {
            return [
                'id' => $r->id,
                'original_task_id' => $r->original_task_id,
                'title' => (string) ($r->title ?? ''),
                'group' => (string) ($r->group ?? ''),
                'priority' => (string) ($r->priority ?? ''),
                'status' => (string) ($r->status ?? ''),
                'assignor' => (string) ($r->assignor ?? ''),
                'assignor_name' => (string) ($r->assignor_name ?? ''),
                'assign_to' => (string) ($r->assign_to ?? ''),
                'assignee_name' => (string) ($r->assignee_name ?? ''),
                'task_type' => (string) ($r->task_type ?? ''),
                'is_missed' => (int) ($r->is_missed ?? 0),
                'deleted_by_email' => (string) ($r->deleted_by_email ?? ''),
                'deleted_by_name' => (string) ($r->deleted_by_name ?? ''),
                'deleted_at' => $r->deleted_at ? \Carbon\Carbon::parse($r->deleted_at)->format('Y-m-d H:i:s') : null,
                'deleted_at_human' => $r->deleted_at ? TaskBusinessTime::formatDisplay(TaskBusinessTime::parse($r->deleted_at)) : '',
                'is_auto_expired' => strtolower((string) ($r->deleted_by_email ?? '')) === 'system@auto',
            ];
        });

        return response()->json([
            'data' => $data,
            'count' => $totalCount,
            'auto_count' => $autoCount,
            'manual_count' => $manualCount,
            'returned' => $data->count(),
            'truncated' => $totalCount > $data->count(),
        ]);
    }

    /**
     * Revert a task that was deleted today (office timezone). Looser permissions than the archive
     * {@see reviveDeletedTask()}: any visible user may undo their own / their tasks' same-day deletion,
     * including system-auto deletions from the daily expire job.
     */
    public function revertTodayDeletedTask($id)
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Not authenticated.'], 401);
        }
        if (!TaskPolicy::userCanAccessTaskMaintenanceTools($user)) {
            return response()->json(['success' => false, 'message' => 'You are not authorized to revert deleted tasks.'], 403);
        }

        $deletedTask = DeletedTask::find($id);
        if (!$deletedTask) {
            return response()->json(['success' => false, 'message' => 'Deleted task not found.'], 404);
        }

        $result = $this->revertOneTodayDeleted($deletedTask, $user);

        if ($result['code'] === 200) {
            return response()->json(['success' => true, 'message' => 'Task reverted successfully.']);
        }

        return response()->json([
            'success' => false,
            'message' => $result['message'] ?? 'Failed to revert task.',
        ], $result['code']);
    }

    /**
     * Bulk-revert today's deletions. Accepts:
     *  - mode=auto    → only rows where deleted_by_email=system@auto (the daily-auto cleanup)
     *  - mode=manual  → only rows deleted by a real user
     *  - mode=all     → both
     *  - ids[]        → explicit IDs (takes precedence over mode)
     *
     * Each row is still permission-checked individually via {@see revertOneTodayDeleted()} so
     * non-admins can only revert tasks they're allowed to see.
     */
    public function bulkRevertTodayDeleted(Request $request)
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Not authenticated.'], 401);
        }
        if (!TaskPolicy::userCanAccessTaskMaintenanceTools($user)) {
            return response()->json(['success' => false, 'message' => 'You are not authorized to revert deleted tasks.'], 403);
        }

        $mode = strtolower((string) $request->input('mode', 'all'));
        $ids = (array) $request->input('ids', []);
        $ids = array_values(array_filter(array_map('intval', $ids), fn ($v) => $v > 0));

        $todayStart = TaskBusinessTime::todayStart();
        $todayEnd = TaskBusinessTime::todayEnd();

        $query = DeletedTask::query()->whereBetween('deleted_at', [$todayStart, $todayEnd]);

        if (!empty($ids)) {
            $query->whereIn('id', $ids);
        } elseif ($mode === 'auto') {
            $query->whereRaw('LOWER(deleted_by_email) = ?', ['system@auto']);
        } elseif ($mode === 'manual') {
            $query->where(function ($q) {
                $q->whereNull('deleted_by_email')
                  ->orWhere('deleted_by_email', '')
                  ->orWhereRaw('LOWER(deleted_by_email) != ?', ['system@auto']);
            });
        } elseif ($mode !== 'all') {
            return response()->json([
                'success' => false,
                'message' => 'Invalid mode. Use auto, manual, all, or pass ids[].',
            ], 422);
        }

        // Hard cap so a runaway click can't try to revert tens of thousands at once.
        $hardCap = 2000;
        $candidates = $query->orderBy('id')->limit($hardCap + 1)->get();
        $candidateCount = $candidates->count();
        $hitCap = $candidateCount > $hardCap;
        if ($hitCap) {
            $candidates = $candidates->take($hardCap);
        }

        $reverted = 0;
        $skipped = 0;
        $failed = 0;
        $errors = [];

        foreach ($candidates as $task) {
            $result = $this->revertOneTodayDeleted($task, $user);
            if ($result['code'] === 200) {
                $reverted++;
            } elseif (in_array($result['code'], [403, 422], true)) {
                $skipped++;
            } else {
                $failed++;
                if (count($errors) < 5) {
                    $errors[] = "ID {$task->id}: " . ($result['message'] ?? 'unknown error');
                }
            }
        }

        $msg = "Reverted {$reverted} task(s).";
        if ($skipped > 0) {
            $msg .= " Skipped {$skipped} (no permission or not same-day).";
        }
        if ($failed > 0) {
            $msg .= " Failed {$failed}.";
        }
        if ($hitCap) {
            $msg .= " Hit safety cap of {$hardCap} per request — click again to continue.";
        }

        return response()->json([
            'success' => true,
            'reverted' => $reverted,
            'skipped' => $skipped,
            'failed' => $failed,
            'hit_cap' => $hitCap,
            'message' => $msg,
            'errors' => $errors,
        ]);
    }

    /**
     * Internal: revert one DeletedTask row (today only). Returns ['code' => httpStatus, 'message' => ?]
     * Does NOT commit a transaction across rows — each call is its own transaction so partial bulk
     * failures don't roll back everything.
     */
    private function revertOneTodayDeleted(DeletedTask $deletedTask, User $user): array
    {
        $isAdmin = \App\Support\SuperAdminAccess::isTaskAdmin($user);

        $todayStart = TaskBusinessTime::todayStart();
        $todayEnd = TaskBusinessTime::todayEnd();
        $deletedAt = $deletedTask->deleted_at ? \Carbon\Carbon::parse($deletedTask->deleted_at) : null;
        if (!$deletedAt || $deletedAt->lt($todayStart) || $deletedAt->gt($todayEnd)) {
            return [
                'code' => 422,
                'message' => 'This task was not deleted today and cannot be reverted here. Ask an admin to revive it from the Archive.',
            ];
        }

        if (!$isAdmin) {
            $isInvolved = $deletedTask->assignor === $user->email
                || ($deletedTask->assign_to && str_contains((string) $deletedTask->assign_to, $user->email))
                || $deletedTask->deleted_by_email === $user->email;
            if (!$isInvolved) {
                return [
                    'code' => 403,
                    'message' => 'You are not allowed to revert this task.',
                ];
            }
        }

        try {
            \DB::beginTransaction();

            $restored = false;
            if (!empty($deletedTask->original_task_id)) {
                $existing = Task::withTrashed()->find($deletedTask->original_task_id);
                if ($existing && $existing->trashed()) {
                    $existing->restore();
                    $existing->is_missed = 0;
                    $existing->is_missed_track = 0;
                    if (in_array($existing->status, ['Missed', 'Archived'], true)) {
                        $existing->status = 'Todo';
                    }
                    $existing->save();
                    $restored = true;
                }
            }

            if (!$restored) {
                Task::create([
                    'task_id' => (string) ($deletedTask->task_id ?? ''),
                    'title' => (string) ($deletedTask->title ?? ''),
                    'description' => $deletedTask->description,
                    'group' => $deletedTask->group,
                    'priority' => $deletedTask->priority ?: 'normal',
                    'assignor' => $deletedTask->assignor,
                    'assign_to' => $deletedTask->assign_to,
                    'split_tasks' => (int) ($deletedTask->split_tasks ?? 0),
                    'status' => in_array($deletedTask->status, ['Missed', 'Archived', null], true) ? 'Todo' : $deletedTask->status,
                    'eta_time' => (int) ($deletedTask->eta_time ?? 0),
                    'start_date' => $deletedTask->start_date,
                    'completion_date' => $deletedTask->completion_date,
                    'due_date' => $deletedTask->completion_date,
                    'completion_day' => (int) ($deletedTask->completion_day ?? 0),
                    'etc_done' => (int) ($deletedTask->etc_done ?? 0),
                    'is_missed' => 0,
                    'is_missed_track' => 0,
                    'link1' => $deletedTask->link1,
                    'link2' => $deletedTask->link2,
                    'link3' => $deletedTask->link3,
                    'link4' => $deletedTask->link4,
                    'link5' => $deletedTask->link5,
                    'link6' => $deletedTask->link6,
                    'link7' => $deletedTask->link7,
                    'link8' => $deletedTask->link8,
                    'link9' => $deletedTask->link9,
                    'image' => $deletedTask->image,
                    'task_type' => $deletedTask->task_type ?: 'manual',
                    'rework_reason' => $deletedTask->rework_reason,
                    'report' => $deletedTask->report,
                    'parent_task_id' => $deletedTask->parent_task_id,
                    'workspace' => 0,
                    'order' => 0,
                    'is_data_from' => 0,
                    'is_automate_task' => 0,
                ]);
            }

            $deletedTask->delete();

            \DB::commit();

            return ['code' => 200];
        } catch (\Throwable $e) {
            \DB::rollBack();
            \Log::error('revertOneTodayDeleted failed', [
                'deleted_task_id' => $deletedTask->id,
                'error' => $e->getMessage(),
            ]);

            return [
                'code' => 500,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Manually run the missed automated tasks cleanup (admin-only).
     * Mirrors the scheduled {@see \App\Console\Commands\ExpireMissedAutomatedTasks} job so admins
     * can force a sweep without waiting for the scheduler.
     */
    public function expireDailyAutomatedTasks(Request $request)
    {
        $user = Auth::user();
        if (!TaskPolicy::userCanAccessTaskMaintenanceTools($user)) {
            return response()->json([
                'success' => false,
                'message' => 'You are not authorized to run this cleanup.',
            ], 403);
        }

        try {
            \Illuminate\Support\Facades\Artisan::call('tasks:expire-missed-automated');
            $output = \Illuminate\Support\Facades\Artisan::output();

            $expired = 0;
            if (preg_match('/Expired:\s*(\d+)/i', $output, $m)) {
                $expired = (int) $m[1];
            }

            return response()->json([
                'success' => true,
                'expired' => $expired,
                'message' => $expired > 0
                    ? "Auto-deleted {$expired} incomplete automated task(s) and counted them as Missed."
                    : 'No incomplete automated tasks from earlier days.',
                'output' => trim($output),
            ]);
        } catch (\Throwable $e) {
            \Log::error('expireDailyAutomatedTasks failed', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Cleanup failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * @return list<string>
     */
    private function collectUploadedTaskScreenshots(Request $request): array
    {
        $dir = public_path('uploads/tasks');
        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $files = [];
        if ($request->hasFile('screenshots')) {
            $uploaded = $request->file('screenshots');
            $files = is_array($uploaded) ? $uploaded : [$uploaded];
        }
        if ($request->hasFile('image')) {
            $files[] = $request->file('image');
        }

        $names = [];
        foreach ($files as $file) {
            if (! $file || ! $file->isValid()) {
                continue;
            }
            $original = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $file->getClientOriginalName()) ?: 'screenshot.png';
            $name = time().'_'.bin2hex(random_bytes(4)).'_'.$original;
            $file->move($dir, $name);
            $names[] = $name;
        }

        return $names;
    }

    /**
     * @return list<string>
     */
    private function mergeTaskScreenshotsFromRequest(Task $task, Request $request): array
    {
        $current = $task->screenshotFilenames();
        $hasExistingField = $request->boolean('existing_screenshots_sent') || $request->exists('existing_screenshots');
        $hasNewUploads = $request->hasFile('screenshots') || $request->hasFile('image');

        if ($hasExistingField) {
            $kept = array_values(array_intersect(
                array_map('strval', (array) $request->input('existing_screenshots', [])),
                $current
            ));
        } elseif ($hasNewUploads && $request->hasFile('image') && ! $request->hasFile('screenshots')) {
            $this->deleteTaskScreenshotFiles($current);
            $kept = [];
        } else {
            $kept = $current;
        }

        $removed = array_values(array_diff($current, $kept));
        $this->deleteTaskScreenshotFiles($removed);

        return array_values(array_unique(array_merge($kept, $this->collectUploadedTaskScreenshots($request))));
    }

    /**
     * @param  list<string>|array<int, string>  $filenames
     */
    private function deleteTaskScreenshotFiles(array $filenames): void
    {
        foreach ($filenames as $name) {
            $name = basename((string) $name);
            if ($name === '' || str_contains($name, '..')) {
                continue;
            }
            $path = public_path('uploads/tasks/'.$name);
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    /**
     * Save task to deleted_tasks table before deletion.
     * Never throws: safe for server (no Schema calls, all errors caught).
     */
    private function saveDeletedTask(Task $task, ?User $actor = null)
    {
        try {
            $user = $actor ?? Auth::user();
            $str = function ($v, $max = 255) {
                if ($v === null || $v === '') {
                    return null;
                }
                $s = (string) $v;
                return strlen($s) > $max ? substr($s, 0, $max) : $s;
            };
            $date = function ($v) {
                if ($v === null || $v === '') {
                    return null;
                }
                if ($v instanceof \DateTimeInterface) {
                    return $v->format('Y-m-d H:i:s');
                }
                return (string) $v;
            };

            $assignToRaw = $task->assign_to;
            $assignorUser = !empty($task->assignor) ? User::where('email', $task->assignor)->first() : null;
            $firstAssignee = !empty($assignToRaw) ? trim(explode(',', (string) $assignToRaw)[0]) : null;
            $assigneeUser = $firstAssignee ? User::where('email', $firstAssignee)->first() : null;

            $splitTasks = $task->split_tasks;
            $isMissed = $task->is_missed;
            $isMissedTrack = $task->is_missed_track;
            if (!is_numeric($splitTasks)) {
                $splitTasks = $splitTasks ? 1 : 0;
            }
            if (!is_numeric($isMissed)) {
                $isMissed = $isMissed ? 1 : 0;
            }
            if (!is_numeric($isMissedTrack)) {
                $isMissedTrack = $isMissedTrack ? 1 : 0;
            }

            $now = now()->format('Y-m-d H:i:s');
            $fullRow = [
                'original_task_id' => (int) $task->id,
                'title' => $str($task->title ?? '', 255),
                'description' => $task->description !== null ? $str((string) $task->description, 65535) : null,
                'group' => $str($task->group),
                'priority' => $str($task->priority),
                'status' => $str($task->status),
                'assignor' => $str($task->assignor),
                'assign_to' => $str($assignToRaw),
                'assignor_name' => $str($assignorUser ? $assignorUser->name : $task->assignor),
                'assignee_name' => $str($assigneeUser ? $assigneeUser->name : $assignToRaw),
                'eta_time' => $task->eta_time !== null && $task->eta_time !== '' ? (int) $task->eta_time : null,
                'etc_done' => $task->etc_done !== null && $task->etc_done !== '' ? (int) $task->etc_done : null,
                'start_date' => $date($task->start_date),
                'completion_date' => $date($task->completion_date),
                'completion_day' => $task->completion_day !== null && $task->completion_day !== '' ? (int) $task->completion_day : null,
                'split_tasks' => (int) $splitTasks,
                'is_missed' => (int) $isMissed,
                'is_missed_track' => (int) $isMissedTrack,
                'link1' => $str($task->link1),
                'link2' => $str($task->link2),
                'link3' => $str($task->link3),
                'link4' => $str($task->link4),
                'link5' => $str($task->link5),
                'link6' => $str($task->link6),
                'link7' => $str($task->link7),
                'link8' => $str($task->link8),
                'link9' => $str($task->link9),
                'image' => $str($task->image),
                'screenshots' => json_encode($task->screenshotFilenames()),
                'task_type' => $str($task->task_type),
                'rework_reason' => $task->rework_reason !== null ? $str((string) $task->rework_reason, 65535) : null,
                'report' => $task->report !== null ? $str((string) $task->report, 65535) : null,
                'parent_task_id' => $task->parent_task_id ? (int) $task->parent_task_id : null,
                'deleted_by_email' => $str($user?->email ?? ''),
                'deleted_by_name' => $str($user?->name ?? ''),
                'deleted_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            try {
                \DB::table('deleted_tasks')->insert($fullRow);
            } catch (\Throwable $e) {
                $minimal = [
                    'original_task_id' => (int) $task->id,
                    'title' => $str($task->title ?? '', 255),
                    'assignor' => $str($task->assignor),
                    'assign_to' => $str($assignToRaw),
                    'deleted_by_email' => $str($user?->email ?? ''),
                    'deleted_by_name' => $str($user?->name ?? ''),
                    'deleted_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                try {
                    \DB::table('deleted_tasks')->insert($minimal);
                } catch (\Throwable $e2) {
                    \Log::warning('saveDeletedTask: archive skipped (table missing or insert failed)', [
                        'task_id' => $task->id,
                        'error' => $e2->getMessage(),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            \Log::warning('saveDeletedTask: archive skipped', ['task_id' => $task->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Store selected user in session (called from AJAX)
     */
    public function setSelectedUser(Request $request)
    {
        $userName = $request->input('user_name', '');
        if ($userName) {
            Session::put('selected_user_name', $userName);
        } else {
            Session::forget('selected_user_name');
        }
        return response()->json(['success' => true, 'user_name' => $userName]);
    }

    /**
     * L30 Active Working Hours of one employee, for the badge on /tasks/deleted when an Assignee / Assignor is picked.
     * Same figure as Att L30 on the Task Summary. Only people the viewer may see on the Task Summary.
     */
    public function deletedL30ActiveHours(Request $request)
    {
        $name = trim((string) $request->query('name', ''));
        if ($name === '') {
            return response()->json(['success' => false, 'message' => 'Pick an employee.'], 422);
        }

        $viewer = Auth::user();
        $matches = User::query()
            ->where('name', 'LIKE', '%'.str_replace(['%', '_'], ['\%', '\_'], $name).'%')
            ->get(['id', 'name']);
        $exact = $matches->first(fn ($u) => mb_strtolower(trim((string) $u->name)) === mb_strtolower($name));
        $person = $exact ?: ($matches->count() === 1 ? $matches->first() : null);

        if (! $person) {
            return response()->json([
                'success' => true,
                'hours' => null,
                'name' => $name,
                'message' => $matches->isEmpty() ? 'No employee named "'.$name.'".' : 'Several employees match "'.$name.'".',
            ]);
        }

        $allowed = $this->getTaskSummaryVisibleUserIds($viewer);
        if ($allowed !== null && ! in_array((int) $person->id, $allowed, true)) {
            return response()->json(['success' => true, 'hours' => null, 'name' => $person->name, 'message' => 'Not available for this employee.']);
        }

        try {
            $hours = (float) ($this->getTaskSummaryAttendanceHours([(int) $person->id])[(int) $person->id] ?? 0);
        } catch (\Throwable $e) {
            \Log::warning('Deleted tasks L30 active hours (employee) failed: '.$e->getMessage());

            return response()->json(['success' => true, 'hours' => null, 'name' => $person->name, 'message' => 'Could not load hours.']);
        }

        return response()->json(['success' => true, 'hours' => round($hours, 1), 'name' => $person->name]);
    }

    /**
     * Badge stats from deleted_tasks only (last 30 days by deleted_at).
     */
    public function deletedBadgeStats(Request $request)
    {
        $user = Auth::user();
        $isAdmin = \App\Support\SuperAdminAccess::isTaskAdmin($user);

        $assignorName = trim((string) $request->query('assignor', ''));
        $assigneeName = trim((string) $request->query('assignee', ''));
        $assignorEmail = $assignorName && $assignorName !== '__NULL__'
            ? User::where('name', $assignorName)->value('email')
            : null;
        $assigneeEmail = $assigneeName && $assigneeName !== '__NULL__'
            ? User::where('name', $assigneeName)->value('email')
            : null;

        $query = DeletedTask::query()
            ->where('deleted_at', '>=', now()->subDays(30));

        if (!$isAdmin) {
            $query->where(function($q) use ($user) {
                $q->where('assignor', $user->email)
                    ->orWhere('assign_to', 'LIKE', '%' . $user->email . '%');
            });
        }

        if ($assignorName !== '') {
            if ($assignorName === '__NULL__') {
                $query->where(function($q) {
                    $q->whereNull('assignor')->orWhere('assignor', '');
                });
            } else {
                $query->where('assignor', $assignorEmail ?: $assignorName);
            }
        }

        if ($assigneeName !== '') {
            if ($assigneeName === '__NULL__') {
                $query->where(function($q) {
                    $q->whereNull('assign_to')->orWhere('assign_to', '');
                });
            } else {
                $query->where('assign_to', 'LIKE', '%' . ($assigneeEmail ?: $assigneeName) . '%');
            }
        }

        $etcMinutes = (float) ((clone $query)->sum('eta_time') ?? 0);
        $atcMinutes = (float) ((clone $query)->sum('etc_done') ?? 0);

        return response()->json([
            'etc_minutes' => $etcMinutes,
            'atc_minutes' => $atcMinutes,
            'etc_hours' => round($etcMinutes / 60, 1),
            'atc_hours' => round($atcMinutes / 60, 1),
        ]);
    }

    /**
     * Display deleted tasks page
     */
    public function deletedIndex()
    {
        $user = Auth::user();
        $isAdmin = \App\Support\SuperAdminAccess::isTaskAdmin($user);

        // Get selected user from session (set from tasks index page)
        $selectedUserName = Session::get('selected_user_name', '');

        // Calculate statistics for deleted tasks
        $deletedQuery = DeletedTask::query();
        
        if (!$isAdmin) {
            // Non-admin users can only see deleted tasks they created or were assigned to
            $deletedQuery->where(function($query) use ($user) {
                $query->where('assignor', $user->email)
                      ->orWhere('assign_to', 'LIKE', '%' . $user->email . '%');
            });
        }

        // Filter by selected user if set (search in both assignor_name and assignee_name)
        if ($selectedUserName) {
            $deletedQuery->where(function($query) use ($selectedUserName) {
                $query->where('assignor_name', 'LIKE', '%' . $selectedUserName . '%')
                      ->orWhere('assignee_name', 'LIKE', '%' . $selectedUserName . '%');
            });
        }

        $stats = [
            'total' => (clone $deletedQuery)->count(),
            'this_month' => (clone $deletedQuery)->whereMonth('deleted_at', now()->month)->count(),
            'this_week' => (clone $deletedQuery)->whereBetween('deleted_at', [now()->startOfWeek(), now()->endOfWeek()])->count(),
            'today' => (clone $deletedQuery)->whereDate('deleted_at', today())->count(),
        ];

        $stats['etc_total_minutes'] = (int) round((float) ((clone $deletedQuery)->sum(\DB::raw('COALESCE(eta_time, 0)')) ?? 0));
        $stats['atc_total_minutes'] = (int) round((float) ((clone $deletedQuery)->sum(\DB::raw('COALESCE(etc_done, 0)')) ?? 0));

        // L30 Active Working Hours badge: same figure as "Att L30" on the Task Summary (in-app attendance active hours,
        // Team Logger for the people tracked there). A selected user -> that person; admins -> every active user; others -> themselves.
        $l30Who = 'You';
        $l30People = 1;
        if ($selectedUserName !== '' && ($pickedUser = User::query()->where('name', $selectedUserName)->first())) {
            $l30Ids = [(int) $pickedUser->id];
            $l30Who = $pickedUser->name;
        } elseif ($isAdmin) {
            $l30Ids = User::query()->active()->pluck('id')->map(fn ($v) => (int) $v)->all();
            $l30Who = 'Team';
            $l30People = count($l30Ids);
        } else {
            $l30Ids = [(int) $user->id];
        }
        try {
            $stats['l30_active_hours'] = round((float) array_sum($this->getTaskSummaryAttendanceHours($l30Ids)), 1);
        } catch (\Throwable $e) {
            \Log::warning('Deleted tasks L30 active hours failed: '.$e->getMessage());
            $stats['l30_active_hours'] = null;
        }
        $stats['l30_active_who'] = $l30Who;
        $stats['l30_active_people'] = $l30People;

        // TAT badge: average TAT (days from start_date to deleted_at) for deleted tasks in last 30 days
        $last30Query = (clone $deletedQuery)
            ->where('deleted_at', '>=', now()->subDays(30))
            ->whereNotNull('deleted_at')
            ->whereNotNull('start_date');
        $last30Tasks = $last30Query->get();
        $tatValues = [];
        foreach ($last30Tasks as $task) {
            $deleted = \Carbon\Carbon::parse($task->deleted_at);
            $tid = \Carbon\Carbon::parse($task->start_date);
            $days = abs($deleted->getTimestamp() - $tid->getTimestamp()) / 86400;
            $tatValues[] = (int) round($days);
        }
        $stats['tat_avg_30'] = count($tatValues) > 0 ? (int) round(array_sum($tatValues) / count($tatValues)) : null;

        // Daily TAT for line chart (last 30 days): date => avg TAT for tasks deleted on that day
        $tatByDay = [];
        foreach ($last30Tasks as $task) {
            $day = \Carbon\Carbon::parse($task->deleted_at)->format('Y-m-d');
            $deleted = \Carbon\Carbon::parse($task->deleted_at);
            $tid = \Carbon\Carbon::parse($task->start_date);
            $days = abs($deleted->getTimestamp() - $tid->getTimestamp()) / 86400;
            if (!isset($tatByDay[$day])) {
                $tatByDay[$day] = [];
            }
            $tatByDay[$day][] = (int) round($days);
        }
        $tatChartData = [];
        for ($i = 29; $i >= 0; $i--) {
            $d = now()->subDays($i);
            $key = $d->format('Y-m-d');
            $avg = isset($tatByDay[$key]) && count($tatByDay[$key]) > 0
                ? (int) round(array_sum($tatByDay[$key]) / count($tatByDay[$key]))
                : null;
            $tatChartData[] = [
                'date' => $key,
                'label' => $d->format('d M'),
                'avg' => $avg,
            ];
        }

        // Missed badge: count of tasks deleted in last 30 days where status != 'Done'
        $missedQuery = (clone $deletedQuery)
            ->where('deleted_at', '>=', now()->subDays(30))
            ->whereNotNull('deleted_at')
            ->where(function($q) {
                $q->where('status', '!=', 'Done')
                  ->orWhereNull('status')
                  ->orWhere('status', '');
            });
        $missedTasks = $missedQuery->get()
            ->reject(fn ($task) => AutomatedTaskSundayRule::isSundayOffTask($task->start_date, $task->assign_to ?? null))
            ->values();
        $stats['missed_count_30'] = $missedTasks->count();

        // Daily missed count for line chart (last 30 days): date => count of missed tasks deleted on that day
        $missedByDay = [];
        foreach ($missedTasks as $task) {
            $day = \Carbon\Carbon::parse($task->deleted_at)->format('Y-m-d');
            $missedByDay[$day] = ($missedByDay[$day] ?? 0) + 1;
        }
        $missedChartData = [];
        for ($i = 29; $i >= 0; $i--) {
            $d = now()->subDays($i);
            $key = $d->format('Y-m-d');
            $count = $missedByDay[$key] ?? 0;
            $missedChartData[] = [
                'date' => $key,
                'label' => $d->format('d M'),
                'count' => $count,
            ];
        }

        $canReviveArchivedTasks = $this->userCanReviveArchivedTasks($user);
        $yesterdayDate = TaskBusinessTime::today()->subDay()->toDateString();
        $yesterdayLabel = TaskBusinessTime::today()->subDay()->format('M j, Y');

        return view('tasks.deleted', compact('stats', 'isAdmin', 'tatChartData', 'missedChartData', 'selectedUserName', 'canReviveArchivedTasks', 'yesterdayDate', 'yesterdayLabel'));
    }

    /**
     * Get deleted tasks data for table
     */
    public function deletedData(Request $request)
    {
        $user = Auth::user();
        $isAdmin = \App\Support\SuperAdminAccess::isTaskAdmin($user);

        [$windowStart, $windowEnd] = $this->deletedTasksDateWindow(
            (string) $request->query('range', '30'),
            $request->query('date'),
            $request->query('from'),
            $request->query('to')
        );

        $query = DeletedTask::query()
            ->whereBetween('deleted_at', [$windowStart, $windowEnd]);
        
        if (!$isAdmin) {
            $query->where(function($q) use ($user) {
                $q->where('assignor', $user->email)
                  ->orWhere('assign_to', 'LIKE', '%' . $user->email . '%');
            });
        }

        $deletedTasks = $query->orderBy('deleted_at', 'desc')->get();

        // Performance optimization: Fetch all users in one query instead of N+1 queries
        $allEmails = [];
        foreach ($deletedTasks as $task) {
            if ($task->assignor) {
                $allEmails[] = $task->assignor;
            }
            if ($task->assign_to) {
                $allEmails[] = $task->assign_to;
            }
        }
        $allEmails = array_unique(array_filter($allEmails));
        
        // Single query to fetch all users
        $users = User::whereIn('email', $allEmails)
            ->select('email', 'avatar')
            ->get()
            ->keyBy('email');

        // Add avatar URLs for assignor and assignee; compute TAT (days from deleted_at to start_date/tidDate)
        $defaultAvatar = asset('images/users/avatar-2.jpg');
        $deletedTasks->each(function($task) use ($defaultAvatar, $users) {
            if ($task->assignor) {
                $assignorUser = $users->get($task->assignor);
                $task->assignor_avatar = $assignorUser && $assignorUser->avatar
                    ? asset('storage/' . $assignorUser->avatar)
                    : $defaultAvatar;
            } else {
                $task->assignor_avatar = null;
            }
            if ($task->assign_to) {
                $assigneeUser = $users->get($task->assign_to);
                $task->assignee_avatar = $assigneeUser && $assigneeUser->avatar
                    ? asset('storage/' . $assigneeUser->avatar)
                    : $defaultAvatar;
            } else {
                $task->assignee_avatar = null;
            }
            // TAT = number of days from tidDate (start_date) to deleted date, one decimal (always positive)
            $task->tat = null;
            if ($task->deleted_at && $task->start_date) {
                $deleted = \Carbon\Carbon::parse($task->deleted_at);
                $tid = \Carbon\Carbon::parse($task->start_date);
                $days = abs($deleted->getTimestamp() - $tid->getTimestamp()) / 86400;
                $task->tat = round($days, 1);
            }
        });

        return response()->json($deletedTasks);
    }

    /**
     * Archive-date window for /tasks/deleted.
     * yesterday = the previous office day, 7/30 = that many calendar days through today,
     * date = one selected office day.
     *
     * @return array{0: string, 1: string}
     */
    protected function deletedTasksDateWindow(string $range, mixed $date, mixed $from = null, mixed $to = null): array
    {
        $today = TaskBusinessTime::today();

        if ($range === 'custom') {
            $start = $this->deletedTasksParseDay($from, $today->copy()->subDays(7));
            $end = $this->deletedTasksParseDay($to, $today->copy()->subDay());
            if ($start->greaterThan($end)) {
                [$start, $end] = [$end, $start];
            }

            return [
                $start->copy()->startOfDay()->format('Y-m-d H:i:s'),
                $end->copy()->endOfDay()->format('Y-m-d H:i:s'),
            ];
        }

        if ($range === '7') {
            return [
                $today->copy()->subDays(6)->startOfDay()->format('Y-m-d H:i:s'),
                $today->copy()->endOfDay()->format('Y-m-d H:i:s'),
            ];
        }

        if ($range === '30') {
            return [
                $today->copy()->subDays(29)->startOfDay()->format('Y-m-d H:i:s'),
                $today->copy()->endOfDay()->format('Y-m-d H:i:s'),
            ];
        }

        if ($range === 'date') {
            $raw = trim((string) $date);
            try {
                $day = $raw !== ''
                    ? TaskBusinessTime::parse($raw.' 00:00:00')->startOfDay()
                    : $today->copy()->subDay()->startOfDay();
            } catch (\Throwable $e) {
                $day = $today->copy()->subDay()->startOfDay();
            }

            return [
                $day->format('Y-m-d H:i:s'),
                $day->copy()->endOfDay()->format('Y-m-d H:i:s'),
            ];
        }

        $yesterday = $today->copy()->subDay();

        return [
            $yesterday->copy()->startOfDay()->format('Y-m-d H:i:s'),
            $yesterday->copy()->endOfDay()->format('Y-m-d H:i:s'),
        ];
    }

    protected function deletedTasksParseDay(mixed $raw, \Carbon\Carbon $fallback): \Carbon\Carbon
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return $fallback->copy()->startOfDay();
        }

        try {
            return TaskBusinessTime::parse($raw.' 00:00:00')->startOfDay();
        } catch (\Throwable $e) {
            return $fallback->copy()->startOfDay();
        }
    }

    /**
     * Users allowed to revive tasks from the deleted_tasks archive.
     */
    private function userCanReviveArchivedTasks(?User $user): bool
    {
        return TaskPolicy::userCanAccessTaskMaintenanceTools($user);
    }

    /**
     * Revive a deleted/archived task back to active tasks.
     * Access: president@5core.com and software5@5core.com.
     */
    public function reviveDeletedTask($id)
    {
        $user = Auth::user();
        if (!$this->userCanReviveArchivedTasks($user)) {
            return response()->json([
                'success' => false,
                'message' => 'You are not authorized to revive archived tasks.'
            ], 403);
        }

        $deletedTask = DeletedTask::findOrFail($id);

        try {
            \DB::beginTransaction();

            // Prefer restoring original soft-deleted task when available.
            $restored = false;
            if (!empty($deletedTask->original_task_id)) {
                $existing = Task::withTrashed()->find($deletedTask->original_task_id);
                if ($existing && $existing->trashed()) {
                    $existing->restore();
                    $restored = true;
                }
            }

            // Fallback: recreate task from archived snapshot.
            if (!$restored) {
                Task::create([
                    'task_id' => (string) ($deletedTask->task_id ?? ''),
                    'title' => (string) ($deletedTask->title ?? ''),
                    'description' => $deletedTask->description,
                    'group' => $deletedTask->group,
                    'priority' => $deletedTask->priority ?: 'normal',
                    'assignor' => $deletedTask->assignor,
                    'assign_to' => $deletedTask->assign_to,
                    'split_tasks' => (int) ($deletedTask->split_tasks ?? 0),
                    'status' => $deletedTask->status ?: 'Todo',
                    'eta_time' => (int) ($deletedTask->eta_time ?? 0),
                    'start_date' => $deletedTask->start_date,
                    'completion_date' => $deletedTask->completion_date,
                    'due_date' => $deletedTask->completion_date,
                    'completion_day' => (int) ($deletedTask->completion_day ?? 0),
                    'etc_done' => (int) ($deletedTask->etc_done ?? 0),
                    'is_missed' => (int) ($deletedTask->is_missed ?? 0),
                    'is_missed_track' => (int) ($deletedTask->is_missed_track ?? 0),
                    'link1' => $deletedTask->link1,
                    'link2' => $deletedTask->link2,
                    'link3' => $deletedTask->link3,
                    'link4' => $deletedTask->link4,
                    'link5' => $deletedTask->link5,
                    'link6' => $deletedTask->link6,
                    'link7' => $deletedTask->link7,
                    'link8' => $deletedTask->link8,
                    'link9' => $deletedTask->link9,
                    'image' => $deletedTask->image,
                    'task_type' => $deletedTask->task_type ?: 'manual',
                    'rework_reason' => $deletedTask->rework_reason,
                    'report' => $deletedTask->report,
                    'parent_task_id' => $deletedTask->parent_task_id,
                    'workspace' => 0,
                    'order' => 0,
                    'is_data_from' => 0,
                    'is_automate_task' => 0,
                ]);
            }

            // Remove from archived table after successful revive.
            $deletedTask->delete();

            \DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Task revived successfully.'
            ]);
        } catch (\Throwable $e) {
            \DB::rollBack();
            \Log::error('Failed to revive archived task', [
                'deleted_task_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to revive task. Please try again.'
            ], 500);
        }
    }

    /**
     * Show bulk task create form (optional; modal on index can be used without this).
     */
    public function bulkCreate()
    {
        $users = User::active()->select('id', 'name', 'email')->orderBy('name')->get();
        return view('tasks.bulk-create', compact('users'));
    }

    /**
     * Store multiple tasks at once (bulk create).
     * Accepts: titles (newline-separated or array), common assignee/priority/group/tid/etc.
     */
    public function bulkStore(Request $request)
    {
        $validated = $request->validate([
            'titles' => 'required|string',
            'priority' => 'required|in:low,normal,high',
            'assignee_id' => 'required_without:assignee_ids|nullable|exists:users,id',
            'assignee_ids' => 'required_without:assignee_id|nullable|array|min:1',
            'assignee_ids.*' => 'exists:users,id',
            'group' => 'nullable|string|max:255',
            'link1' => 'nullable|string|max:2048',
            'tid' => 'nullable|date',
            'etc_minutes' => 'nullable|integer|min:1',
        ], [
            'assignee_id.required_without' => 'Please select at least one assignee.',
            'assignee_ids.required_without' => 'Please select at least one assignee.',
            'assignee_ids.min' => 'Please select at least one assignee.',
        ]);

        $titlesRaw = $validated['titles'];
        $titles = array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $titlesRaw)));
        if (empty($titles)) {
            return redirect()->back()->with('warning', 'Please enter at least one task title (one per line).');
        }

        $user = Auth::user();
        $isAdmin = \App\Support\SuperAdminAccess::isTaskAdmin($user);
        $assignorEmail = $user->email;

        $assigneeIds = $request->assignee_ids ?? [];
        if ($request->has('assignee_id') && $request->assignee_id) {
            $assigneeIds = array_unique(array_merge($assigneeIds, [$request->assignee_id]));
        }
        $assigneeEmail = null;
        if (!empty($assigneeIds)) {
            $assigneeEmail = User::whereIn('id', $assigneeIds)->pluck('email')->implode(', ');
        }

        $startDate = $validated['tid'] ?? now();
        $completionDate = \Carbon\Carbon::parse($startDate)->addDays(5);
        $etcMinutes = (int) ($validated['etc_minutes'] ?? 10);
        $group = $validated['group'] ?? null;
        $link1 = $validated['link1'] ?? '';
        $priority = $validated['priority'];

        $created = 0;
        foreach ($titles as $title) {
            if (strlen($title) > 1000) {
                continue;
            }
            $taskData = [
                'title' => $title,
                'description' => null,
                'group' => $group,
                'priority' => $priority,
                'assignor' => $assignorEmail,
                'assign_to' => $assigneeEmail,
                'split_tasks' => 0,
                'status' => 'Todo',
                'eta_time' => $etcMinutes,
                'start_date' => $startDate,
                'completion_date' => $completionDate,
                'due_date' => $completionDate,
                'completion_day' => 0,
                'etc_done' => 0,
                'is_missed' => 0,
                'is_missed_track' => 0,
                'workspace' => 0,
                'order' => 0,
                'task_id' => '',
                'link1' => $link1, 'link2' => '', 'link3' => '', 'link4' => '', 'link5' => '', 'link6' => '', 'link7' => '', 'link8' => '', 'link9' => '',
                'image' => null,
                'is_data_from' => 0,
                'is_automate_task' => 0,
                'task_type' => 'manual',
                'rework_reason' => '',
                'delete_rating' => 0,
                'delete_feedback' => '',
            ];
            Task::create($taskData);
            $created++;
        }

        $message = $created . ' task(s) created successfully.';
        if ($created < count($titles)) {
            $message .= ' ' . (count($titles) - $created) . ' skipped (title too long or empty).';
        }
        return redirect()->route('tasks.index')->with('success', $message);
    }

    /**
     * Get user's Role & Responsibility data.
     * Returns rendered Blade partial as HTML for AJAX injection.
     */
    public function getUserRR(Request $request)
    {
        $userName = $request->input('user_name');
        
        if (empty($userName)) {
            return response()->json([
                'html' => view('partials.rr_card', ['userRR' => null, 'userName' => null])->render()
            ]);
        }

        $user = User::where('name', $userName)->first();
        
        if (!$user) {
            return response()->json([
                'html' => view('partials.rr_card', ['userRR' => null, 'userName' => $userName])->render()
            ]);
        }

        $userRR = $user->userRR;
        
        return response()->json([
            'html' => view('partials.rr_card', ['userRR' => $userRR, 'userName' => $userName])->render()
        ]);
    }

    /**
     * Store or update user's Role & Responsibility.
     */
    public function storeUserRR(Request $request)
    {
        // Log incoming request data for debugging
        \Log::info('storeUserRR - Request data:', [
            'user_id' => $request->user_id,
            'content_length' => $request->content ? strlen($request->content) : 0,
            'content_preview' => $request->content ? substr($request->content, 0, 100) : 'empty',
            'all_input' => $request->all()
        ]);

        $request->validate([
            'user_id' => 'required|exists:users,id',
            'content' => 'nullable|string',
        ]);

        $user = User::findOrFail($request->user_id);
        
        // Get content - handle empty string or null
        $content = $request->input('content');
        if (empty($content) || trim($content) === '') {
            $content = null;
        }

        \Log::info('storeUserRR - Saving data:', [
            'user_id' => $user->id,
            'content_length' => $content ? strlen($content) : 0,
            'content_is_null' => is_null($content)
        ]);
        
        // Store combined content in role field (for simplicity, we use role field to store all content)
        // You can also create a separate 'content' field if preferred
        $userRR = UserRR::updateOrCreate(
            ['user_id' => $user->id],
            [
                'role' => $content, // Store combined content in role field
                'responsibilities' => null, // Clear old separate fields
                'goals' => null,
            ]
        );

        \Log::info('storeUserRR - Saved successfully:', [
            'user_rr_id' => $userRR->id,
            'role_length' => $userRR->role ? strlen($userRR->role) : 0
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Role & Responsibility saved successfully.',
            'userRR' => [
                'id' => $userRR->id,
                'user_id' => $userRR->user_id,
                'role' => $userRR->role,
                'role_length' => $userRR->role ? strlen($userRR->role) : 0
            ]
        ]);
    }

    /**
     * Upload image for TinyMCE editor.
     */
    public function uploadImage(Request $request)
    {
        $request->validate([
            'file' => 'required|image|mimes:jpeg,png,jpg,gif,svg,webp|max:2048',
        ]);

        if ($request->hasFile('file')) {
            $image = $request->file('file');
            $filename = time() . '_' . uniqid() . '.' . $image->getClientOriginalExtension();
            $path = $image->storeAs('public/rr-images', $filename);
            
            return response()->json([
                'location' => asset('storage/rr-images/' . $filename)
            ]);
        }

        return response()->json(['error' => 'No file uploaded'], 400);
    }

    /**
     * Get R&R data for a specific user (for editing).
     */
    public function getUserRRData(Request $request)
    {
        $userId = $request->input('user_id');
        
        if (!$userId) {
            return response()->json(['error' => 'User ID is required'], 400);
        }

        $user = User::findOrFail($userId);
        $userRR = $user->userRR;

        return response()->json([
            'userRR' => $userRR ? [
                'id' => $userRR->id,
                'user_id' => $userRR->user_id,
                'role' => $userRR->role,
                'responsibilities' => $userRR->responsibilities,
                'goals' => $userRR->goals,
                'content' => $userRR->role, // For backward compatibility, use role as content
            ] : null,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ]
        ]);
    }

    /**
     * ---------------------------------------------------------------------
     * Designation-level R&R (Task Summary "R&R" magnifying-glass column)
     * ---------------------------------------------------------------------
     *
     * The Task Summary R&R modal is keyed on the user's designation. All
     * users sharing a designation see the same list of items (seeded by
     * AI the first time a designation is opened, manually edited
     * afterwards), but each user owns their own progress (status + note)
     * on each item.
     */

    /**
     * Return designation-level R&R items + the requested user's progress.
     * Used by the Task Summary R&R modal as its primary data source.
     */
    public function getDesignationRR(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'nullable|integer|exists:users,id',
            'user_email' => 'nullable|email',
            'designation' => 'nullable|string|max:191',
        ]);

        $user = null;
        if (! empty($validated['user_id'])) {
            $user = User::find($validated['user_id']);
        } elseif (! empty($validated['user_email'])) {
            $user = User::where('email', $validated['user_email'])->first();
        }

        $designation = trim((string) ($validated['designation']
            ?? ($user->designation ?? '')));

        if ($designation === '') {
            return response()->json([
                'designation' => '',
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'designation' => null,
                ] : null,
                'items' => [],
                'needs_ai_seed' => false,
                'message' => 'No designation set for this user. Set a designation on the user record first.',
            ]);
        }

        $items = DesignationRrItem::forDesignation($designation)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $progressByItem = [];
        if ($user && $items->isNotEmpty()) {
            $progressByItem = UserRrProgress::where('user_id', $user->id)
                ->whereIn('designation_rr_item_id', $items->pluck('id'))
                ->get()
                ->keyBy('designation_rr_item_id');
        }

        $payload = $items->map(function (DesignationRrItem $item) use ($progressByItem, $user) {
            $progress = $user
                ? ($progressByItem[$item->id] ?? null)
                : null;

            return [
                'id' => $item->id,
                'title' => $item->title,
                'description' => $item->description,
                'sort_order' => $item->sort_order,
                'source' => $item->source,
                'status' => $progress ? $progress->status : UserRrProgress::STATUS_PENDING,
                'note' => $progress ? $progress->note : null,
                'done_at' => $progress && $progress->done_at ? $progress->done_at->toDateTimeString() : null,
            ];
        })->values();

        $done = $payload->where('status', UserRrProgress::STATUS_DONE)->count();
        $inProgress = $payload->where('status', UserRrProgress::STATUS_IN_PROGRESS)->count();
        $total = $payload->count();

        return response()->json([
            'designation' => $designation,
            'user' => $user ? [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'designation' => $user->designation,
            ] : null,
            'items' => $payload,
            'needs_ai_seed' => $items->isEmpty(),
            'progress' => [
                'total' => $total,
                'done' => $done,
                'in_progress' => $inProgress,
                'percent' => $total > 0 ? (int) round(($done / $total) * 100) : 0,
            ],
        ]);
    }

    /**
     * Ask OpenAI for a starter list of R&R items for the given designation
     * and persist them as `source = ai`. Idempotent: if items already exist
     * for the designation we return the existing list untouched.
     */
    public function generateDesignationRR(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'designation' => 'required|string|max:191',
        ]);

        $designation = trim($validated['designation']);
        if ($designation === '') {
            return response()->json([
                'success' => false,
                'message' => 'Designation is required.',
            ], 422);
        }

        $existing = DesignationRrItem::forDesignation($designation)->count();
        if ($existing > 0) {
            return response()->json([
                'success' => true,
                'created' => 0,
                'message' => 'R&R already exists for this designation.',
            ]);
        }

        $generated = $this->generateRRViaOpenAi($designation);
        if (empty($generated)) {
            // AI failed (no key, network error, parse error). Fall back to
            // a generic starter set so the UI never breaks.
            $generated = $this->fallbackRRStarterSet($designation);
        }

        $createdById = optional(Auth::user())->id;
        $rows = [];
        foreach (array_values($generated) as $idx => $item) {
            $title = trim((string) ($item['title'] ?? ''));
            if ($title === '') {
                continue;
            }
            $rows[] = DesignationRrItem::create([
                'designation' => $designation,
                'title' => mb_substr($title, 0, 500),
                'description' => isset($item['description']) ? trim((string) $item['description']) : null,
                'sort_order' => $idx + 1,
                'source' => 'ai',
                'created_by' => $createdById,
            ]);
        }

        return response()->json([
            'success' => true,
            'created' => count($rows),
            'designation' => $designation,
        ]);
    }

    /**
     * Add a single manual R&R item to a designation (from the modal "+" button).
     */
    public function addDesignationRRItem(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'designation' => 'required|string|max:191',
            'title' => 'required|string|max:500',
            'description' => 'nullable|string|max:2000',
        ]);

        $designation = trim($validated['designation']);
        $nextOrder = (int) DesignationRrItem::forDesignation($designation)->max('sort_order') + 1;

        $item = DesignationRrItem::create([
            'designation' => $designation,
            'title' => trim($validated['title']),
            'description' => isset($validated['description']) ? trim($validated['description']) : null,
            'sort_order' => $nextOrder,
            'source' => 'manual',
            'created_by' => optional(Auth::user())->id,
        ]);

        return response()->json([
            'success' => true,
            'item' => [
                'id' => $item->id,
                'title' => $item->title,
                'description' => $item->description,
                'sort_order' => $item->sort_order,
                'source' => $item->source,
                'status' => UserRrProgress::STATUS_PENDING,
                'note' => null,
                'done_at' => null,
            ],
        ]);
    }

    /**
     * Ask AI to suggest a single new R&R item for a designation, aware of
     * the items already defined so it doesn't duplicate. Used by the
     * "Ask AI" button next to "Add" in the R&R modal.
     */
    public function suggestDesignationRRItem(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'designation' => 'required|string|max:191',
            'hint' => 'nullable|string|max:500', // optional draft text from the input box
        ]);

        $designation = trim($validated['designation']);
        $hint = isset($validated['hint']) ? trim((string) $validated['hint']) : '';
        if ($designation === '') {
            return response()->json([
                'success' => false,
                'message' => 'Designation is required.',
            ], 422);
        }

        $existingTitles = DesignationRrItem::forDesignation($designation)
            ->orderBy('sort_order')->orderBy('id')
            ->pluck('title')
            ->map(fn ($t) => trim((string) $t))
            ->filter()
            ->values()
            ->all();

        $result = $this->suggestOneRRViaOpenAi($designation, $existingTitles, $hint);
        $suggestion = $result['suggestion'] ?? null;

        if (empty($suggestion) || empty(trim((string) ($suggestion['title'] ?? '')))) {
            $reason = $result['error'] ?? null;
            $msg = 'AI could not generate a new responsibility. Try again or add one manually.';
            if ($reason && (config('app.debug') || app()->environment('local'))) {
                $msg .= ' (' . $reason . ')';
            }
            return response()->json([
                'success' => false,
                'message' => $msg,
                'debug' => app()->environment('local') ? $reason : null,
            ], 502);
        }

        $createdById = optional(Auth::user())->id;
        $nextOrder = (int) DesignationRrItem::forDesignation($designation)->max('sort_order') + 1;

        $item = DesignationRrItem::create([
            'designation' => $designation,
            'title' => mb_substr(trim((string) $suggestion['title']), 0, 500),
            'description' => isset($suggestion['description']) ? trim((string) $suggestion['description']) : null,
            'sort_order' => $nextOrder,
            'source' => 'ai',
            'created_by' => $createdById,
        ]);

        return response()->json([
            'success' => true,
            'item' => [
                'id' => $item->id,
                'title' => $item->title,
                'description' => $item->description,
                'sort_order' => $item->sort_order,
                'source' => $item->source,
                'status' => UserRrProgress::STATUS_PENDING,
                'note' => null,
                'done_at' => null,
            ],
        ]);
    }

    /**
     * Ask OpenAI for ONE additional, non-duplicate R&R bullet for a designation.
     *
     * The optional $hint is treated as the user's draft / intent — if
     * provided, AI is instructed to refine it into a proper bullet (so
     * "Ask AI" works as "refine what I just typed" when the box has text).
     *
     * @param  array<int,string>  $existingTitles
     * @return array{suggestion: array{title:string, description?:string|null}|null, error: string|null}
     */
    protected function suggestOneRRViaOpenAi(string $designation, array $existingTitles, string $hint = ''): array
    {
        $existingList = empty($existingTitles)
            ? '(none yet)'
            : implode("\n", array_map(fn ($t) => '- ' . $t, $existingTitles));

        $system = 'You are an HR + operations expert. Given a job designation, the Roles & '
            . 'Responsibilities already defined for it, and (optionally) the user\'s draft text, '
            . 'produce ONE R&R bullet that is: (a) action-oriented (start with a verb), '
            . '(b) specific and trackable so a manager can mark it Done, (c) NOT a duplicate or '
            . 'paraphrase of any existing bullet. If the user gave a draft, REFINE it into a clean '
            . 'bullet rather than discarding the intent. Return ONLY valid JSON: '
            . '{"item":{"title":"string (<=120 chars)","description":"string (<=240 chars, optional context)"}}';

        $userMsg = "Designation: {$designation}\nExisting R&R bullets:\n{$existingList}";
        if ($hint !== '') {
            $userMsg .= "\n\nUser's draft text to refine into one R&R bullet:\n{$hint}";
        } else {
            $userMsg .= "\n\nSuggest one additional R&R bullet.";
        }

        $ai = $this->callAiJson($system, $userMsg, 60, 0.4);
        if ($ai['text'] === null) {
            return ['suggestion' => null, 'error' => $ai['error'] ?? 'AI call failed.'];
        }

        $text = $ai['text'];
        $decoded = json_decode($text, true);
        if (! is_array($decoded)) {
            // As a final fallback, treat the raw text as the title.
            $fallbackTitle = mb_substr(trim($text), 0, 120);
            if ($fallbackTitle !== '') {
                return [
                    'suggestion' => ['title' => $fallbackTitle, 'description' => null],
                    'error' => null,
                ];
            }
            \Log::warning('R&R suggest: AI returned non-JSON', ['text' => $text]);
            return ['suggestion' => null, 'error' => 'AI returned non-JSON.'];
        }

        // Accept many shapes — the model occasionally wraps the bullet differently.
        $row = $decoded['item']
            ?? $decoded['responsibility']
            ?? $decoded['result']
            ?? (isset($decoded['items'][0]) && is_array($decoded['items'][0]) ? $decoded['items'][0] : null)
            ?? $decoded;
        if (! is_array($row)) {
            return ['suggestion' => null, 'error' => 'AI response was the wrong shape.'];
        }

        $title = trim((string) (
            $row['title']
                ?? $row['name']
                ?? $row['responsibility']
                ?? $row['bullet']
                ?? $row['text']
                ?? ''
        ));
        if ($title === '') {
            return ['suggestion' => null, 'error' => 'AI did not return a title.'];
        }
        return [
            'suggestion' => [
                'title' => $title,
                'description' => isset($row['description']) ? trim((string) $row['description']) : null,
            ],
            'error' => null,
        ];
    }

    /**
     * Edit a single R&R item (title and/or description).  Used by the
     * inline-edit pencil in the R&R modal.
     */
    public function updateDesignationRRItem(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'nullable|string|max:500',
            'description' => 'nullable|string|max:2000',
        ]);

        $item = DesignationRrItem::findOrFail($id);

        if (array_key_exists('title', $validated) && $validated['title'] !== null && trim($validated['title']) !== '') {
            $item->title = mb_substr(trim($validated['title']), 0, 500);
        }
        if (array_key_exists('description', $validated)) {
            $item->description = $validated['description'] !== null
                ? trim($validated['description'])
                : null;
        }
        $item->save();

        return response()->json([
            'success' => true,
            'item' => [
                'id' => $item->id,
                'title' => $item->title,
                'description' => $item->description,
            ],
        ]);
    }

    /**
     * Delete an R&R item from a designation. Cascades user progress rows.
     */
    public function deleteDesignationRRItem(int $id): JsonResponse
    {
        $item = DesignationRrItem::findOrFail($id);
        $item->delete();

        return response()->json(['success' => true]);
    }

    /**
     * Append a snapshot row to user_score_history for one (user, score_type).
     *
     * Called from the three CL toggle endpoints right after a successful
     * write so the lifetime-graph dot has fresh data with no cron / job.
     */
    protected function snapshotUserScore(int $userId, string $scoreType, int $percent): void
    {
        $percent = max(0, min(100, (int) $percent));
        try {
            UserScoreHistory::create([
                'user_id' => $userId,
                'score_type' => $scoreType,
                'percent' => $percent,
                'captured_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // Never break a toggle save because of history-snapshot issues.
            \Log::warning('snapshotUserScore failed', [
                'user_id' => $userId,
                'score_type' => $scoreType,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Update a user's progress on a single R&R item (pending / in_progress / done).
     * Used both when toggling status and when saving the per-item note.
     */
    public function updateUserRRProgress(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'designation_rr_item_id' => 'required|integer|exists:designation_rr_items,id',
            'status' => ['nullable', Rule::in(UserRrProgress::STATUSES)],
            'note' => 'nullable|string|max:2000',
        ]);

        $target = User::find($validated['user_id']);
        if (! $this->canManageRow(Auth::user(), $target)) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have permission to change R&R progress for this user.',
            ], 403);
        }

        $payload = [];
        if (array_key_exists('status', $validated) && $validated['status'] !== null) {
            $payload['status'] = $validated['status'];
            $payload['done_at'] = $validated['status'] === UserRrProgress::STATUS_DONE ? now() : null;
        }
        if (array_key_exists('note', $validated)) {
            $payload['note'] = $validated['note'];
        }

        if (empty($payload)) {
            return response()->json(['success' => false, 'message' => 'Nothing to update.'], 422);
        }

        $progress = UserRrProgress::updateOrCreate(
            [
                'user_id' => $validated['user_id'],
                'designation_rr_item_id' => $validated['designation_rr_item_id'],
            ],
            $payload
        );

        return response()->json([
            'success' => true,
            'progress' => [
                'id' => $progress->id,
                'status' => $progress->status,
                'note' => $progress->note,
                'done_at' => $progress->done_at ? $progress->done_at->toDateTimeString() : null,
            ],
        ]);
    }

    /**
     * Call a JSON-returning LLM. Tries OpenAI first (gpt-4o-mini class),
     * and on ANY failure (missing key, 401, network, empty body) falls back
     * to Anthropic Claude. Returns the raw text the model produced (still
     * needs JSON parsing by the caller).
     *
     * Strips ```json fences automatically since Claude often wraps its
     * answers in markdown even when asked not to.
     *
     * @return array{text: string|null, error: string|null, provider: string|null}
     */
    protected function callAiJson(string $system, string $userMsg, int $timeoutSeconds = 60, float $temperature = 0.4): array
    {
        $stripFences = static function (string $t): string {
            $t = trim($t);
            $t = preg_replace('/^```(?:json)?\s*/i', '', $t) ?? $t;
            $t = preg_replace('/\s*```\s*$/i', '', $t) ?? $t;
            return trim($t);
        };

        // ---------- Try OpenAI first ----------
        $lastError = null;
        $openAiKey = config('services.openai.key');
        if (is_string($openAiKey) && $openAiKey !== '') {
            $headers = OpenAiRequest::authHeaders();
            $model = (string) config('services.openai.title_master_stack_model', 'gpt-4o-mini');
            try {
                $response = Http::withHeaders($headers)
                    ->timeout($timeoutSeconds)
                    ->post('https://api.openai.com/v1/chat/completions', [
                        'model' => $model,
                        'temperature' => $temperature,
                        'response_format' => ['type' => 'json_object'],
                        'messages' => [
                            ['role' => 'system', 'content' => $system],
                            ['role' => 'user', 'content' => $userMsg],
                        ],
                    ]);
                if ($response->successful()) {
                    $text = (string) ($response->json('choices.0.message.content') ?? '');
                    $text = $stripFences($text);
                    if ($text !== '') {
                        return ['text' => $text, 'error' => null, 'provider' => 'openai'];
                    }
                    $lastError = 'OpenAI returned an empty response.';
                } else {
                    $msg = (string) ($response->json('error.message') ?? '');
                    $lastError = 'OpenAI ' . $response->status() . ($msg !== '' ? ': ' . $msg : '');
                    \Log::warning('callAiJson: OpenAI failed, will try Claude', [
                        'status' => $response->status(),
                        'error' => $msg,
                    ]);
                }
            } catch (\Throwable $e) {
                $lastError = 'OpenAI exception: ' . $e->getMessage();
                \Log::warning('callAiJson: OpenAI exception, will try Claude', ['msg' => $e->getMessage()]);
            }
        } else {
            $lastError = 'OpenAI key not configured.';
        }

        // ---------- Fall back to Claude ----------
        $claudeKey = config('services.anthropic.key');
        if (! is_string($claudeKey) || $claudeKey === '') {
            return [
                'text' => null,
                'error' => ($lastError ?: 'No AI provider configured.') . ' (Claude key also missing)',
                'provider' => null,
            ];
        }
        $claudeModel = (string) config('services.anthropic.model', 'claude-haiku-4-5-20251001');
        $version = (string) config('services.anthropic.version', '2023-06-01');
        try {
            $response = Http::withHeaders([
                    'x-api-key' => $claudeKey,
                    'anthropic-version' => $version,
                    'content-type' => 'application/json',
                ])
                ->timeout($timeoutSeconds)
                ->post('https://api.anthropic.com/v1/messages', [
                    'model' => $claudeModel,
                    'max_tokens' => 2048,
                    'temperature' => $temperature,
                    // Reinforce JSON-only on Claude (it often wraps in fences).
                    'system' => $system . "\n\nIMPORTANT: Return ONLY a single valid JSON object. No prose, no preamble, no markdown code fences.",
                    'messages' => [
                        ['role' => 'user', 'content' => $userMsg],
                    ],
                ]);
            if (! $response->successful()) {
                $err = (string) ($response->json('error.message') ?? '');
                $err = $err !== '' ? $err : ('HTTP ' . $response->status());
                \Log::warning('callAiJson: Claude failed', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
                return [
                    'text' => null,
                    'error' => ($lastError ? $lastError . ' · ' : '') . 'Claude error: ' . $err,
                    'provider' => 'claude',
                ];
            }
            $text = '';
            foreach ((array) $response->json('content', []) as $block) {
                if (is_array($block) && (($block['type'] ?? '') === 'text') && isset($block['text'])) {
                    $text .= (string) $block['text'];
                }
            }
            $text = $stripFences($text);
            if ($text === '') {
                return [
                    'text' => null,
                    'error' => ($lastError ? $lastError . ' · ' : '') . 'Claude returned an empty response.',
                    'provider' => 'claude',
                ];
            }
            return ['text' => $text, 'error' => null, 'provider' => 'claude'];
        } catch (\Throwable $e) {
            \Log::error('callAiJson: Claude call failed', ['msg' => $e->getMessage()]);
            return [
                'text' => null,
                'error' => ($lastError ? $lastError . ' · ' : '') . 'Claude network error: ' . $e->getMessage(),
                'provider' => 'claude',
            ];
        }
    }

    /**
     * Generate the initial R&R list for a designation. Uses {@see callAiJson()}
     * which prefers OpenAI but transparently falls back to Claude.
     *
     * @return array<int, array{title: string, description?: string|null}>
     */
    protected function generateRRViaOpenAi(string $designation): array
    {
        $system = 'You are an HR + operations expert. Given a job designation, produce a concise, '
            . 'practical list of 8 to 12 day-to-day Roles & Responsibilities. Each item must be '
            . 'action-oriented (start with a verb), specific to the role, and trackable so a manager '
            . 'can mark it Done. Return ONLY valid JSON with this exact shape: '
            . '{"items":[{"title":"string (<=120 chars)","description":"string (<=240 chars, optional context)"}]}';

        $userMsg = "Designation: {$designation}\nGenerate the R&R list for this designation.";

        $ai = $this->callAiJson($system, $userMsg, 60, 0.3);
        if ($ai['text'] === null) {
            \Log::warning('Designation R&R: AI call failed', ['error' => $ai['error']]);
            return [];
        }

        $decoded = json_decode($ai['text'], true);
        if (! is_array($decoded)) {
            \Log::warning('Designation R&R: AI returned non-JSON', ['text' => $ai['text']]);
            return [];
        }

        $items = $decoded['items'] ?? $decoded;
        if (! is_array($items)) {
            return [];
        }

        $clean = [];
        foreach ($items as $row) {
            if (is_string($row)) {
                $clean[] = ['title' => $row, 'description' => null];
                continue;
            }
            if (! is_array($row)) {
                continue;
            }
            $title = trim((string) ($row['title'] ?? $row['name'] ?? $row['responsibility'] ?? ''));
            if ($title === '') {
                continue;
            }
            $clean[] = [
                'title' => $title,
                'description' => isset($row['description']) ? trim((string) $row['description']) : null,
            ];
        }

        return $clean;
    }

    /**
     * Generic starter R&R used when AI is unavailable so the modal always
     * has something to show on first open.
     *
     * @return array<int, array{title: string, description: string|null}>
     */
    protected function fallbackRRStarterSet(string $designation): array
    {
        return [
            ['title' => 'Define daily / weekly priorities for the ' . $designation . ' role', 'description' => null],
            ['title' => 'Own deliverables and report progress to the reporting manager', 'description' => null],
            ['title' => 'Collaborate with cross-functional teams to unblock dependencies', 'description' => null],
            ['title' => 'Maintain documentation / SOPs for repeatable tasks', 'description' => null],
            ['title' => 'Identify process improvements and raise them to the team lead', 'description' => null],
            ['title' => 'Respond to escalations within the agreed SLA', 'description' => null],
        ];
    }

    /**
     * ---------------------------------------------------------------------
     * CL R&R — Checklist of checkpoints under each designation R&R item
     * ---------------------------------------------------------------------
     *
     * Sits one level under {@see getDesignationRR()}: every R&R item gets
     * a set of weighted checkpoints (AI-seeded, manually editable). A
     * user's progress is the boolean check state on each checkpoint, which
     * is then rolled up via weightages into per-item and overall scores.
     *
     * Score formula
     * -------------
     *  item_score    = sum(weightage of checked checkpoints in item)
     *                / sum(weightage of all checkpoints in item) * 100
     *  overall_score = sum(weightage of checked checkpoints across all items)
     *                / sum(weightage of all checkpoints across all items) * 100
     */

    /**
     * Return the full checklist payload for a user: every R&R item with
     * its checkpoints, the user's check state, and per-item + overall scores.
     */
    public function getDesignationChecklist(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'nullable|integer|exists:users,id',
            'designation' => 'nullable|string|max:191',
        ]);

        $user = null;
        if (! empty($validated['user_id'])) {
            $user = User::find($validated['user_id']);
        }

        $designation = trim((string) ($validated['designation']
            ?? ($user->designation ?? '')));

        if ($designation === '') {
            return response()->json([
                'designation' => '',
                'user' => $user ? ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'designation' => null] : null,
                'items' => [],
                'needs_rr_seed' => true,
                'needs_checklist_seed' => false,
                'message' => 'No designation set for this user. Set a designation on the user record first.',
                'overall' => ['percent' => 0, 'earned' => 0, 'total' => 0, 'checked' => 0, 'count' => 0],
            ]);
        }

        $items = DesignationRrItem::with('checkpoints')
            ->forDesignation($designation)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        if ($items->isEmpty()) {
            // The R&R hasn't been seeded yet — the CL R&R modal will prompt
            // the user to open the R&R modal first.
            return response()->json([
                'designation' => $designation,
                'user' => $user ? ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'designation' => $user->designation] : null,
                'items' => [],
                'needs_rr_seed' => true,
                'needs_checklist_seed' => false,
                'overall' => ['percent' => 0, 'earned' => 0, 'total' => 0, 'checked' => 0, 'count' => 0],
            ]);
        }

        return response()->json(
            $this->buildRRChecklistPayload($designation, $items, $user)
        );
    }

    /**
     * Build the full checklist response payload — used both by the GET
     * endpoint and after AI generation so the modal can hot-swap state.
     */
    protected function buildRRChecklistPayload(string $designation, $items, ?User $user): array
    {
        // Pre-fetch progress in one query keyed by checkpoint id.
        $progressByCheckpoint = collect();
        if ($user) {
            $checkpointIds = $items->flatMap(function (DesignationRrItem $i) {
                return $i->checkpoints->pluck('id');
            });
            if ($checkpointIds->isNotEmpty()) {
                $progressByCheckpoint = UserRrCheckpointProgress::where('user_id', $user->id)
                    ->whereIn('designation_rr_checkpoint_id', $checkpointIds)
                    ->get()
                    ->keyBy('designation_rr_checkpoint_id');
            }
        }

        $overallEarned = 0;
        $overallTotal = 0;
        $overallChecked = 0;
        $overallCount = 0;
        $needsChecklistSeed = false;

        $itemRows = $items->map(function (DesignationRrItem $item) use ($progressByCheckpoint, &$overallEarned, &$overallTotal, &$overallChecked, &$overallCount, &$needsChecklistSeed) {
            $itemTotal = 0;
            $itemEarned = 0;
            $itemChecked = 0;
            if ($item->checkpoints->isEmpty()) {
                $needsChecklistSeed = true;
            }

            $checkpoints = $item->checkpoints->map(function (DesignationRrCheckpoint $cp) use ($progressByCheckpoint, &$itemTotal, &$itemEarned, &$itemChecked) {
                $weight = max(1, (int) $cp->weightage);
                $progress = $progressByCheckpoint->get($cp->id);
                $checked = $progress ? (bool) $progress->checked : false;
                $itemTotal += $weight;
                if ($checked) {
                    $itemEarned += $weight;
                    $itemChecked++;
                }
                return [
                    'id' => $cp->id,
                    'title' => $cp->title,
                    'description' => $cp->description,
                    'weightage' => $weight,
                    'sort_order' => $cp->sort_order,
                    'source' => $cp->source,
                    'checked' => $checked,
                    'note' => $progress ? $progress->note : null,
                    'checked_at' => $progress && $progress->checked_at ? $progress->checked_at->toDateTimeString() : null,
                ];
            })->values();

            $overallEarned += $itemEarned;
            $overallTotal += $itemTotal;
            $overallChecked += $itemChecked;
            $overallCount += $item->checkpoints->count();

            return [
                'id' => $item->id,
                'title' => $item->title,
                'description' => $item->description,
                'sort_order' => $item->sort_order,
                'checkpoints' => $checkpoints,
                'score' => [
                    'percent' => $itemTotal > 0 ? (int) round(($itemEarned / $itemTotal) * 100) : 0,
                    'earned' => $itemEarned,
                    'total' => $itemTotal,
                    'checked' => $itemChecked,
                    'count' => $item->checkpoints->count(),
                ],
            ];
        })->values();

        return [
            'designation' => $designation,
            'user' => $user ? [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'designation' => $user->designation,
            ] : null,
            'items' => $itemRows,
            'needs_rr_seed' => false,
            'needs_checklist_seed' => $needsChecklistSeed,
            'overall' => [
                'percent' => $overallTotal > 0 ? (int) round(($overallEarned / $overallTotal) * 100) : 0,
                'earned' => $overallEarned,
                'total' => $overallTotal,
                'checked' => $overallChecked,
                'count' => $overallCount,
            ],
        ];
    }

    /**
     * Ask AI for checkpoint sets per R&R item in a designation.
     *
     * Body params:
     *  - designation (required)
     *  - item_id     (optional) — regenerate just this single R&R item
     *  - force       (optional bool) — wipe existing checkpoints first (refresh)
     */
    public function generateDesignationChecklist(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'designation' => 'required|string|max:191',
            'item_id' => 'nullable|integer|exists:designation_rr_items,id',
            'force' => 'nullable|boolean',
        ]);

        $designation = trim($validated['designation']);
        $force = (bool) ($validated['force'] ?? false);

        $itemsQuery = DesignationRrItem::forDesignation($designation);
        if (! empty($validated['item_id'])) {
            $itemsQuery->where('id', $validated['item_id']);
        }
        $items = $itemsQuery->orderBy('sort_order')->orderBy('id')->get();

        if ($items->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'No R&R items found for this designation. Open the R&R modal first to seed them.',
            ], 422);
        }

        $totalCreated = 0;
        foreach ($items as $item) {
            $existing = $item->checkpoints()->count();
            if ($existing > 0 && ! $force) {
                continue; // Don't duplicate; refresh requires force=true.
            }
            if ($force && $existing > 0) {
                $item->checkpoints()->delete();
            }

            $generated = $this->generateChecklistViaOpenAi($designation, $item->title, $item->description);
            if (empty($generated)) {
                $generated = $this->fallbackChecklistStarterSet($item->title);
            }

            $createdById = optional(Auth::user())->id;
            foreach (array_values($generated) as $idx => $cp) {
                $title = trim((string) ($cp['title'] ?? ''));
                if ($title === '') {
                    continue;
                }
                $weight = (int) ($cp['weightage'] ?? 1);
                $weight = max(1, min(10, $weight));
                DesignationRrCheckpoint::create([
                    'designation_rr_item_id' => $item->id,
                    'title' => mb_substr($title, 0, 500),
                    'description' => isset($cp['description']) ? trim((string) $cp['description']) : null,
                    'weightage' => $weight,
                    'sort_order' => $idx + 1,
                    'source' => 'ai',
                    'created_by' => $createdById,
                ]);
                $totalCreated++;
            }
        }

        return response()->json([
            'success' => true,
            'created' => $totalCreated,
            'designation' => $designation,
        ]);
    }

    /**
     * Add a single manual checkpoint to a designation R&R item.
     */
    public function addDesignationChecklistItem(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'designation_rr_item_id' => 'required|integer|exists:designation_rr_items,id',
            'title' => 'required|string|max:500',
            'description' => 'nullable|string|max:2000',
            'weightage' => 'nullable|integer|min:1|max:10',
        ]);

        $itemId = (int) $validated['designation_rr_item_id'];
        $nextOrder = (int) DesignationRrCheckpoint::where('designation_rr_item_id', $itemId)->max('sort_order') + 1;

        $cp = DesignationRrCheckpoint::create([
            'designation_rr_item_id' => $itemId,
            'title' => trim($validated['title']),
            'description' => isset($validated['description']) ? trim($validated['description']) : null,
            'weightage' => (int) ($validated['weightage'] ?? 1),
            'sort_order' => $nextOrder,
            'source' => 'manual',
            'created_by' => optional(Auth::user())->id,
        ]);

        return response()->json([
            'success' => true,
            'checkpoint' => [
                'id' => $cp->id,
                'designation_rr_item_id' => $cp->designation_rr_item_id,
                'title' => $cp->title,
                'description' => $cp->description,
                'weightage' => $cp->weightage,
                'sort_order' => $cp->sort_order,
                'source' => $cp->source,
                'checked' => false,
                'note' => null,
                'checked_at' => null,
            ],
        ]);
    }

    /**
     * Ask AI to suggest a single new CL R&R checkpoint for one R&R item,
     * aware of the checkpoints already attached so it doesn't duplicate
     * existing ones.
     */
    public function suggestDesignationChecklistItem(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'designation_rr_item_id' => 'required|integer|exists:designation_rr_items,id',
        ]);

        $itemId = (int) $validated['designation_rr_item_id'];
        $item = DesignationRrItem::findOrFail($itemId);

        $existingTitles = DesignationRrCheckpoint::where('designation_rr_item_id', $itemId)
            ->orderBy('sort_order')->orderBy('id')
            ->pluck('title')
            ->map(fn ($t) => trim((string) $t))
            ->filter()
            ->values()
            ->all();

        $suggestion = $this->suggestOneCheckpointViaOpenAi(
            $item->designation,
            $item->title,
            $item->description,
            $existingTitles
        );

        if (empty($suggestion) || empty(trim((string) ($suggestion['title'] ?? '')))) {
            return response()->json([
                'success' => false,
                'message' => 'AI could not generate a new checkpoint. Try again or add one manually.',
            ], 502);
        }

        $weight = (int) ($suggestion['weightage'] ?? 1);
        $weight = max(1, min(10, $weight));
        $nextOrder = (int) DesignationRrCheckpoint::where('designation_rr_item_id', $itemId)->max('sort_order') + 1;

        $cp = DesignationRrCheckpoint::create([
            'designation_rr_item_id' => $itemId,
            'title' => mb_substr(trim((string) $suggestion['title']), 0, 500),
            'description' => isset($suggestion['description']) ? trim((string) $suggestion['description']) : null,
            'weightage' => $weight,
            'sort_order' => $nextOrder,
            'source' => 'ai',
            'created_by' => optional(Auth::user())->id,
        ]);

        return response()->json([
            'success' => true,
            'checkpoint' => [
                'id' => $cp->id,
                'designation_rr_item_id' => $cp->designation_rr_item_id,
                'title' => $cp->title,
                'description' => $cp->description,
                'weightage' => $cp->weightage,
                'sort_order' => $cp->sort_order,
                'source' => $cp->source,
                'checked' => false,
                'note' => null,
                'checked_at' => null,
            ],
        ]);
    }

    /**
     * Ask OpenAI for ONE additional, non-duplicate checkpoint under a CL R&R item.
     *
     * @param  array<int,string>  $existingTitles
     * @return array{title:string, description?:string|null, weightage?:int}|null
     */
    protected function suggestOneCheckpointViaOpenAi(string $designation, string $rrTitle, ?string $rrDescription, array $existingTitles): ?array
    {
        $existingList = empty($existingTitles)
            ? '(none yet)'
            : implode("\n - ", array_map(fn ($t) => '- ' . $t, $existingTitles));

        $system = 'You build evaluation checklists. Given a job designation, one Roles & Responsibilities '
            . 'item, and the checkpoints already attached to that item, suggest ONE additional checkpoint '
            . 'that is: (a) action-oriented (start with a verb), (b) unambiguous and individually verifiable, '
            . '(c) NOT a duplicate or paraphrase of any existing checkpoint, (d) sized so a manager can tick '
            . 'it off. Assign a weightage 1–10 reflecting relative importance (10 = critical, 1 = nice-to-have). '
            . 'Return ONLY valid JSON: '
            . '{"checkpoint":{"title":"string (<=140 chars)","description":"string (<=200 chars, optional)","weightage":1-10}}';

        $userMsg = "Designation: {$designation}\nR&R item: {$rrTitle}";
        if ($rrDescription) {
            $userMsg .= "\nR&R description: {$rrDescription}";
        }
        $userMsg .= "\nExisting checkpoints:\n{$existingList}\n\nSuggest one additional checkpoint.";

        $ai = $this->callAiJson($system, $userMsg, 60, 0.4);
        if ($ai['text'] === null) {
            \Log::warning('CL R&R suggest: AI call failed', ['error' => $ai['error']]);
            return null;
        }

        $decoded = json_decode($ai['text'], true);
        if (! is_array($decoded)) {
            \Log::warning('CL R&R suggest: AI returned non-JSON', ['text' => $ai['text']]);
            return null;
        }

        // Accept several response shapes: {checkpoint:{...}}, {item:{...}}, or the bare object.
        $row = $decoded['checkpoint'] ?? $decoded['item'] ?? $decoded;
        if (! is_array($row)) {
            return null;
        }

        $title = trim((string) ($row['title'] ?? $row['name'] ?? $row['checkpoint'] ?? ''));
        if ($title === '') {
            return null;
        }
        return [
            'title' => $title,
            'description' => isset($row['description']) ? trim((string) $row['description']) : null,
            'weightage' => isset($row['weightage']) ? (int) $row['weightage'] : 1,
        ];
    }

    /**
     * Delete a CL R&R checkpoint. Cascades user check progress.
     */
    public function deleteDesignationChecklistItem(int $id): JsonResponse
    {
        $cp = DesignationRrCheckpoint::findOrFail($id);
        $cp->delete();

        return response()->json(['success' => true]);
    }

    /**
     * Update the checkpoint's weightage (1–10) from the modal.
     */
    public function updateDesignationChecklistItem(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'weightage' => 'nullable|integer|min:1|max:10',
            'title' => 'nullable|string|max:500',
        ]);

        $cp = DesignationRrCheckpoint::findOrFail($id);
        if (array_key_exists('weightage', $validated) && $validated['weightage'] !== null) {
            $cp->weightage = max(1, min(10, (int) $validated['weightage']));
        }
        if (array_key_exists('title', $validated) && $validated['title'] !== null && trim($validated['title']) !== '') {
            $cp->title = trim($validated['title']);
        }
        $cp->save();

        return response()->json([
            'success' => true,
            'checkpoint' => [
                'id' => $cp->id,
                'weightage' => $cp->weightage,
                'title' => $cp->title,
            ],
        ]);
    }

    /**
     * Upsert a user's check state for one checkpoint.
     */
    public function toggleUserChecklistProgress(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'designation_rr_checkpoint_id' => 'required|integer|exists:designation_rr_checkpoints,id',
            'checked' => 'required|boolean',
            'note' => 'nullable|string|max:2000',
        ]);

        $target = User::find($validated['user_id']);
        if (! $this->canManageRow(Auth::user(), $target)) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have permission to change CL R&R for this user.',
            ], 403);
        }

        $progress = UserRrCheckpointProgress::updateOrCreate(
            [
                'user_id' => $validated['user_id'],
                'designation_rr_checkpoint_id' => $validated['designation_rr_checkpoint_id'],
            ],
            [
                'checked' => (bool) $validated['checked'],
                'checked_at' => $validated['checked'] ? now() : null,
                'note' => $validated['note'] ?? null,
            ]
        );

        $user = User::find($validated['user_id']);
        if ($user) {
            $this->snapshotUserScore(
                (int) $user->id,
                UserScoreHistory::TYPE_CLRR,
                $this->computeUserClrrPercent($user)
            );
        }

        return response()->json([
            'success' => true,
            'progress' => [
                'id' => $progress->id,
                'checked' => $progress->checked,
                'note' => $progress->note,
                'checked_at' => $progress->checked_at ? $progress->checked_at->toDateTimeString() : null,
            ],
        ]);
    }

    /**
     * Save the signed-in user's CL R&R only when every checkpoint is included.
     * A subset is rejected so a partial checklist cannot be stored.
     */
    public function submitUserChecklist(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'checkpoint_ids' => 'required|array|min:1',
            'checkpoint_ids.*' => 'integer',
        ]);

        $target = User::find($validated['user_id']);
        if (! $target || ! $this->canManageRow(Auth::user(), $target)) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have permission to change CL R&R for this user.',
            ], 403);
        }

        $designation = trim((string) ($target->designation ?? ''));
        $requiredIds = $designation === ''
            ? collect()
            : DesignationRrCheckpoint::whereIn(
                'designation_rr_item_id',
                DesignationRrItem::forDesignation($designation)->pluck('id')
            )->pluck('id')->map(fn ($id) => (int) $id)->unique()->sort()->values();

        $submittedIds = collect($validated['checkpoint_ids'])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->sort()
            ->values();

        if ($requiredIds->isEmpty() || $requiredIds->all() !== $submittedIds->all()) {
            return response()->json([
                'success' => false,
                'message' => 'Partial submission is not allowed.',
            ], 422);
        }

        \DB::transaction(function () use ($target, $requiredIds) {
            foreach ($requiredIds as $checkpointId) {
                UserRrCheckpointProgress::updateOrCreate(
                    [
                        'user_id' => $target->id,
                        'designation_rr_checkpoint_id' => $checkpointId,
                    ],
                    [
                        'checked' => true,
                        'checked_at' => now(),
                    ]
                );
            }
        });

        $this->snapshotUserScore(
            (int) $target->id,
            UserScoreHistory::TYPE_CLRR,
            $this->computeUserClrrPercent($target)
        );

        return response()->json([
            'success' => true,
            'message' => 'Checklist submitted.',
        ]);
    }

    /**
     * Ask OpenAI for 4–8 weighted checkpoints under one R&R item.
     *
     * @return array<int, array{title: string, description?: string|null, weightage?: int}>
     */
    protected function generateChecklistViaOpenAi(string $designation, string $rrTitle, ?string $rrDescription = null): array
    {
        $system = 'You build evaluation checklists. Given a job designation and ONE Roles & Responsibilities '
            . 'item, produce 4 to 8 concrete, observable checkpoints a manager can tick off to confirm the '
            . 'person is meeting the responsibility. Each checkpoint must be action-oriented (start with a verb), '
            . 'unambiguous, and individually verifiable. Assign each a weightage 1–10 reflecting relative '
            . 'importance (10 = critical, 1 = nice-to-have); higher weightage = bigger contribution to the score. '
            . 'Return ONLY valid JSON: '
            . '{"checkpoints":[{"title":"string (<=140 chars)","description":"string (<=200 chars, optional)","weightage":1-10}]}';

        $userMsg = "Designation: {$designation}\nR&R item: {$rrTitle}";
        if ($rrDescription) {
            $userMsg .= "\nR&R description: {$rrDescription}";
        }
        $userMsg .= "\nGenerate the evaluation checklist.";

        $ai = $this->callAiJson($system, $userMsg, 60, 0.3);
        if ($ai['text'] === null) {
            \Log::warning('CL R&R: AI call failed', ['error' => $ai['error']]);
            return [];
        }

        $decoded = json_decode($ai['text'], true);
        if (! is_array($decoded)) {
            \Log::warning('CL R&R: AI returned non-JSON', ['text' => $ai['text']]);
            return [];
        }

        $rows = $decoded['checkpoints'] ?? $decoded;
        if (! is_array($rows)) {
            return [];
        }

        $clean = [];
        foreach ($rows as $row) {
            if (is_string($row)) {
                $clean[] = ['title' => $row, 'weightage' => 1];
                continue;
            }
            if (! is_array($row)) {
                continue;
            }
            $title = trim((string) ($row['title'] ?? $row['name'] ?? $row['checkpoint'] ?? ''));
            if ($title === '') {
                continue;
            }
            $clean[] = [
                'title' => $title,
                'description' => isset($row['description']) ? trim((string) $row['description']) : null,
                'weightage' => isset($row['weightage']) ? (int) $row['weightage'] : 1,
            ];
        }
        return $clean;
    }

    /**
     * Generic checklist starter when AI is unavailable.
     *
     * @return array<int, array{title: string, weightage: int}>
     */
    protected function fallbackChecklistStarterSet(string $rrTitle): array
    {
        return [
            ['title' => 'Document the standard operating procedure for: ' . $rrTitle, 'weightage' => 3],
            ['title' => 'Demonstrate the activity end-to-end with the reporting manager', 'weightage' => 5],
            ['title' => 'Track progress / output in the agreed tracker (sheet / tool)', 'weightage' => 4],
            ['title' => 'Report blockers within 24 hours of identifying them', 'weightage' => 3],
            ['title' => 'Review outcomes weekly and propose at least one improvement', 'weightage' => 2],
        ];
    }

    /**
     * ---------------------------------------------------------------------
     * CL Gen — Global checklist applied to every team member
     * ---------------------------------------------------------------------
     *
     * One shared list (attendance, communication, helpfulness, ETC/ATC,
     * overdues, TAT etc.) seeded by AI on first open. Each user owns their
     * own boolean check state per item; weightages roll up into a single
     * "General score" per user.
     *
     * Score formula
     * -------------
     *  general_score = sum(weightage of checked items)
     *                / sum(weightage of all items) * 100
     */

    /**
     * Return the global checklist + the given user's check state + score.
     */
    public function getGeneralChecklist(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'nullable|integer|exists:users,id',
        ]);

        $user = ! empty($validated['user_id']) ? User::find($validated['user_id']) : null;

        $items = GeneralChecklistItem::orderBy('sort_order')->orderBy('id')->get();

        return response()->json(
            $this->buildGeneralChecklistPayload($items, $user)
        );
    }

    /**
     * Build the General checklist payload (used both by GET and after AI seed).
     */
    protected function buildGeneralChecklistPayload($items, ?User $user): array
    {
        $progressByItem = collect();
        if ($user && $items->isNotEmpty()) {
            $progressByItem = UserGeneralChecklistProgress::where('user_id', $user->id)
                ->whereIn('general_checklist_item_id', $items->pluck('id'))
                ->get()
                ->keyBy('general_checklist_item_id');
        }

        $earned = 0;
        $total = 0;
        $checkedCount = 0;
        $rows = $items->map(function (GeneralChecklistItem $item) use ($progressByItem, &$earned, &$total, &$checkedCount) {
            $weight = max(1, (int) $item->weightage);
            $progress = $progressByItem->get($item->id);
            $checked = $progress ? (bool) $progress->checked : false;
            $total += $weight;
            if ($checked) {
                $earned += $weight;
                $checkedCount++;
            }
            return [
                'id' => $item->id,
                'category' => $item->category,
                'title' => $item->title,
                'description' => $item->description,
                'weightage' => $weight,
                'sort_order' => $item->sort_order,
                'source' => $item->source,
                'checked' => $checked,
                'note' => $progress ? $progress->note : null,
                'checked_at' => $progress && $progress->checked_at ? $progress->checked_at->toDateTimeString() : null,
            ];
        })->values();

        return [
            'user' => $user ? [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'designation' => $user->designation,
            ] : null,
            'items' => $rows,
            'needs_seed' => $items->isEmpty(),
            'score' => [
                'percent' => $total > 0 ? (int) round(($earned / $total) * 100) : 0,
                'earned' => $earned,
                'total' => $total,
                'checked' => $checkedCount,
                'count' => $rows->count(),
            ],
        ];
    }

    /**
     * Ask AI for a starter global checklist applicable to every team member.
     *
     * Body params:
     *  - force (optional bool) — wipe existing checklist and re-seed.
     */
    public function generateGeneralChecklist(Request $request): JsonResponse
    {
        $force = (bool) $request->input('force', false);
        $existing = GeneralChecklistItem::count();
        if ($existing > 0 && ! $force) {
            return response()->json([
                'success' => true,
                'created' => 0,
                'message' => 'General checklist already exists.',
            ]);
        }
        if ($force && $existing > 0) {
            GeneralChecklistItem::query()->delete();
        }

        $generated = $this->generateGeneralChecklistViaOpenAi();
        if (empty($generated)) {
            $generated = $this->fallbackGeneralChecklistStarterSet();
        }

        $createdById = optional(Auth::user())->id;
        $created = 0;
        foreach (array_values($generated) as $idx => $row) {
            $title = trim((string) ($row['title'] ?? ''));
            if ($title === '') {
                continue;
            }
            $weight = (int) ($row['weightage'] ?? 1);
            $weight = max(1, min(10, $weight));
            GeneralChecklistItem::create([
                'category' => isset($row['category']) ? mb_substr(trim((string) $row['category']), 0, 100) : null,
                'title' => mb_substr($title, 0, 500),
                'description' => isset($row['description']) ? trim((string) $row['description']) : null,
                'weightage' => $weight,
                'sort_order' => $idx + 1,
                'source' => 'ai',
                'created_by' => $createdById,
            ]);
            $created++;
        }

        return response()->json([
            'success' => true,
            'created' => $created,
        ]);
    }

    /**
     * Add a manual checkpoint to the global checklist.
     */
    public function addGeneralChecklistItem(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:500',
            'category' => 'nullable|string|max:100',
            'description' => 'nullable|string|max:2000',
            'weightage' => 'nullable|integer|min:1|max:10',
        ]);

        $nextOrder = (int) GeneralChecklistItem::max('sort_order') + 1;

        $item = GeneralChecklistItem::create([
            'category' => isset($validated['category']) ? trim($validated['category']) : null,
            'title' => trim($validated['title']),
            'description' => isset($validated['description']) ? trim($validated['description']) : null,
            'weightage' => (int) ($validated['weightage'] ?? 1),
            'sort_order' => $nextOrder,
            'source' => 'manual',
            'created_by' => optional(Auth::user())->id,
        ]);

        return response()->json([
            'success' => true,
            'item' => [
                'id' => $item->id,
                'category' => $item->category,
                'title' => $item->title,
                'description' => $item->description,
                'weightage' => $item->weightage,
                'sort_order' => $item->sort_order,
                'source' => $item->source,
                'checked' => false,
                'note' => null,
                'checked_at' => null,
            ],
        ]);
    }

    /**
     * Update weightage (and/or title/category) of a single general item.
     */
    public function updateGeneralChecklistItem(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'nullable|string|max:500',
            'category' => 'nullable|string|max:100',
            'weightage' => 'nullable|integer|min:1|max:10',
        ]);

        $item = GeneralChecklistItem::findOrFail($id);
        if (array_key_exists('title', $validated) && $validated['title'] !== null && trim($validated['title']) !== '') {
            $item->title = trim($validated['title']);
        }
        if (array_key_exists('category', $validated)) {
            $item->category = $validated['category'] !== null ? trim($validated['category']) : null;
        }
        if (array_key_exists('weightage', $validated) && $validated['weightage'] !== null) {
            $item->weightage = max(1, min(10, (int) $validated['weightage']));
        }
        $item->save();

        return response()->json([
            'success' => true,
            'item' => [
                'id' => $item->id,
                'category' => $item->category,
                'title' => $item->title,
                'weightage' => $item->weightage,
            ],
        ]);
    }

    /**
     * Delete a general checklist item (cascades user progress).
     */
    public function deleteGeneralChecklistItem(int $id): JsonResponse
    {
        $item = GeneralChecklistItem::findOrFail($id);
        $item->delete();

        return response()->json(['success' => true]);
    }

    /**
     * Upsert a user's check state for one general item.
     */
    public function toggleUserGeneralChecklistProgress(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'general_checklist_item_id' => 'required|integer|exists:general_checklist_items,id',
            'checked' => 'required|boolean',
            'note' => 'nullable|string|max:2000',
        ]);

        $target = User::find($validated['user_id']);
        if (! $this->canManageRow(Auth::user(), $target)) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have permission to change CL Gen for this user.',
            ], 403);
        }

        $progress = UserGeneralChecklistProgress::updateOrCreate(
            [
                'user_id' => $validated['user_id'],
                'general_checklist_item_id' => $validated['general_checklist_item_id'],
            ],
            [
                'checked' => (bool) $validated['checked'],
                'checked_at' => $validated['checked'] ? now() : null,
                'note' => $validated['note'] ?? null,
            ]
        );

        $user = User::find($validated['user_id']);
        if ($user) {
            $this->snapshotUserScore(
                (int) $user->id,
                UserScoreHistory::TYPE_CLGEN,
                $this->computeUserClGenPercent($user)
            );
        }

        return response()->json([
            'success' => true,
            'progress' => [
                'id' => $progress->id,
                'checked' => $progress->checked,
                'note' => $progress->note,
                'checked_at' => $progress->checked_at ? $progress->checked_at->toDateTimeString() : null,
            ],
        ]);
    }

    /**
     * Ask OpenAI for a starter global checklist applicable to every team member.
     *
     * @return array<int, array{title: string, description?: string|null, weightage?: int, category?: string|null}>
     */
    protected function generateGeneralChecklistViaOpenAi(): array
    {
        $system = 'You are a performance / HR expert. Produce a single comprehensive evaluation checklist '
            . 'that applies to EVERY team member regardless of designation. Cover at minimum: Attendance & '
            . 'Punctuality, Communication, Helpfulness to colleagues/seniors/juniors, ETC vs ATC accuracy '
            . '(estimated vs actual time), Overdues average, TAT (turn-around time) average, ownership, '
            . 'documentation, learning / training, escalation discipline. 12 to 18 items total. '
            . 'Each item: action-oriented, individually verifiable (a manager should be able to mark it '
            . 'Done or Not yet). Assign each a weightage 1–10 (10 = most critical) and a short category '
            . '(e.g. "Attendance", "Communication", "Productivity", "Quality", "Teamwork", "Learning"). '
            . 'Return ONLY valid JSON: '
            . '{"items":[{"category":"string","title":"string (<=140 chars)","description":"string (<=200 chars, optional)","weightage":1-10}]}';

        $userMsg = 'Generate the global team-wide evaluation checklist now.';

        $ai = $this->callAiJson($system, $userMsg, 90, 0.3);
        if ($ai['text'] === null) {
            \Log::warning('CL Gen: AI call failed', ['error' => $ai['error']]);
            return [];
        }

        $decoded = json_decode($ai['text'], true);
        if (! is_array($decoded)) {
            \Log::warning('CL Gen: AI returned non-JSON', ['text' => $ai['text']]);
            return [];
        }

        $rows = $decoded['items'] ?? $decoded;
        if (! is_array($rows)) {
            return [];
        }

        $clean = [];
        foreach ($rows as $row) {
            if (is_string($row)) {
                $clean[] = ['title' => $row, 'weightage' => 1, 'category' => null];
                continue;
            }
            if (! is_array($row)) {
                continue;
            }
            $title = trim((string) ($row['title'] ?? $row['name'] ?? ''));
            if ($title === '') {
                continue;
            }
            $clean[] = [
                'title' => $title,
                'category' => isset($row['category']) ? trim((string) $row['category']) : null,
                'description' => isset($row['description']) ? trim((string) $row['description']) : null,
                'weightage' => isset($row['weightage']) ? (int) $row['weightage'] : 1,
            ];
        }
        return $clean;
    }

    /**
     * Generic team-wide checklist starter when AI is unavailable.
     *
     * @return array<int, array{title: string, weightage: int, category: string}>
     */
    protected function fallbackGeneralChecklistStarterSet(): array
    {
        return [
            ['category' => 'Attendance', 'title' => 'On-time arrival ≥ 95% in last 30 days', 'weightage' => 8],
            ['category' => 'Attendance', 'title' => 'No unplanned absences in last 30 days', 'weightage' => 6],
            ['category' => 'Communication', 'title' => 'Responds to messages within 2 working hours', 'weightage' => 7],
            ['category' => 'Communication', 'title' => 'Status updates posted daily on tasks in progress', 'weightage' => 6],
            ['category' => 'Teamwork', 'title' => 'Helps colleagues / juniors at least twice a week', 'weightage' => 6],
            ['category' => 'Teamwork', 'title' => 'Supports seniors when extra workload arises', 'weightage' => 5],
            ['category' => 'Productivity', 'title' => 'ETC vs ATC variance within ±20% on most tasks', 'weightage' => 8],
            ['category' => 'Productivity', 'title' => 'Overdue tasks count < 5 at any time', 'weightage' => 9],
            ['category' => 'Productivity', 'title' => 'Average TAT within team target', 'weightage' => 8],
            ['category' => 'Quality', 'title' => 'Rework rate < 10% in last 30 days', 'weightage' => 6],
            ['category' => 'Quality', 'title' => 'Documentation / SOP updates owned for each completed task', 'weightage' => 4],
            ['category' => 'Learning', 'title' => 'Completes assigned training within deadline', 'weightage' => 5],
            ['category' => 'Discipline', 'title' => 'Escalates blockers within 24 hours of identifying them', 'weightage' => 7],
            ['category' => 'Discipline', 'title' => 'Follows the agreed daily / weekly reporting cadence', 'weightage' => 6],
        ];
    }

    /**
     * ---------------------------------------------------------------------
     * CL Mgr — Senior / Manager checklist, per-designation, with juniors
     * ---------------------------------------------------------------------
     *
     * Per-designation weighted checkpoints aimed at leadership duties
     * (training, auditing, monitoring, assigning, follow-ups, on-time
     * delivery, etc). Each manager owns a list of juniors they oversee;
     * the manager's final score blends their own checkpoint score with
     * the average of their juniors' overall scores.
     *
     * Combined Mgr score formula
     * --------------------------
     *  own_score      = sum(weightage of checked CL Mgr items)
     *                 / sum(weightage of all CL Mgr items) * 100
     *
     *  junior_score   = average over juniors of:
     *                     (CL R&R overall % + CL Gen %) / 2
     *
     *  combined_score = own_score * OWN_WEIGHT + junior_score * JUNIORS_WEIGHT
     *                   (OWN_WEIGHT + JUNIORS_WEIGHT = 1.0)
     *
     * Defaults: 60% own / 40% juniors. With no juniors the formula falls
     * back to 100% own_score so single-contributor managers aren't
     * penalised for not having a team.
     */
    public const CL_MGR_OWN_WEIGHT = 0.60;
    public const CL_MGR_JUNIORS_WEIGHT = 0.40;

    /**
     * Return CL Mgr checkpoints + the user's check state + their juniors
     * (with each junior's blended team-score) + combined Mgr score.
     */
    public function getDesignationMgrChecklist(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'nullable|integer|exists:users,id',
            'designation' => 'nullable|string|max:191',
        ]);

        $user = ! empty($validated['user_id']) ? User::find($validated['user_id']) : null;
        $designation = trim((string) ($validated['designation'] ?? ($user->designation ?? '')));

        if ($designation === '') {
            return response()->json([
                'designation' => '',
                'user' => $user ? ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'designation' => null] : null,
                'items' => [],
                'needs_seed' => true,
                'juniors' => [],
                'eligible_juniors' => [],
                'own_score' => ['percent' => 0, 'earned' => 0, 'total' => 0],
                'juniors_score' => ['percent' => 0, 'count' => 0],
                'combined_score' => ['percent' => 0, 'own_weight' => self::CL_MGR_OWN_WEIGHT, 'juniors_weight' => self::CL_MGR_JUNIORS_WEIGHT],
                'message' => 'No designation set for this user. Set a designation on the user record first.',
            ]);
        }

        $items = DesignationMgrCheckpoint::forDesignation($designation)
            ->orderBy('sort_order')->orderBy('id')->get();

        return response()->json(
            $this->buildMgrChecklistPayload($designation, $items, $user)
        );
    }

    /**
     * Build the CL Mgr response payload — used by both the GET endpoint
     * and after AI generation so the modal can hot-swap state.
     */
    protected function buildMgrChecklistPayload(string $designation, $items, ?User $user): array
    {
        // ---------------------- Own (manager) checkpoints -----------------------
        $progressByCheckpoint = collect();
        if ($user && $items->isNotEmpty()) {
            $progressByCheckpoint = UserMgrCheckpointProgress::where('user_id', $user->id)
                ->whereIn('designation_mgr_checkpoint_id', $items->pluck('id'))
                ->get()
                ->keyBy('designation_mgr_checkpoint_id');
        }

        $ownEarned = 0;
        $ownTotal = 0;
        $ownChecked = 0;
        $rows = $items->map(function (DesignationMgrCheckpoint $cp) use ($progressByCheckpoint, &$ownEarned, &$ownTotal, &$ownChecked) {
            $weight = max(1, (int) $cp->weightage);
            $progress = $progressByCheckpoint->get($cp->id);
            $checked = $progress ? (bool) $progress->checked : false;
            $ownTotal += $weight;
            if ($checked) {
                $ownEarned += $weight;
                $ownChecked++;
            }
            return [
                'id' => $cp->id,
                'category' => $cp->category,
                'title' => $cp->title,
                'description' => $cp->description,
                'weightage' => $weight,
                'sort_order' => $cp->sort_order,
                'source' => $cp->source,
                'checked' => $checked,
                'note' => $progress ? $progress->note : null,
                'checked_at' => $progress && $progress->checked_at ? $progress->checked_at->toDateTimeString() : null,
            ];
        })->values();

        $ownPercent = $ownTotal > 0 ? (int) round(($ownEarned / $ownTotal) * 100) : 0;

        // ------------------------ Juniors + their scores ------------------------
        $juniorsPayload = [];
        $juniorsAvgPercent = 0;
        $juniorIds = [];
        if ($user) {
            $juniorIds = ManagerJunior::where('manager_user_id', $user->id)
                ->pluck('junior_user_id')
                ->all();
        }

        if (! empty($juniorIds)) {
            $juniors = User::whereIn('id', $juniorIds)->get(['id', 'name', 'email', 'designation', 'avatar']);
            $sum = 0;
            $cnt = 0;
            foreach ($juniors as $j) {
                $clrr = $this->computeUserClrrPercent($j);
                $clgen = $this->computeUserClGenPercent($j);
                $blend = (int) round(($clrr + $clgen) / 2);
                $sum += $blend;
                $cnt++;
                $juniorsPayload[] = [
                    'id' => $j->id,
                    'name' => $j->name,
                    'email' => $j->email,
                    'designation' => $j->designation,
                    'avatar' => $j->avatar,
                    'clrr_percent' => $clrr,
                    'clgen_percent' => $clgen,
                    'blend_percent' => $blend,
                ];
            }
            $juniorsAvgPercent = $cnt > 0 ? (int) round($sum / $cnt) : 0;
        }

        // -------------------- Pool of eligible juniors (UI) --------------------
        $eligible = [];
        if ($user) {
            $eligible = User::query()
                ->where('is_active', true)
                ->whereNull('deactivated_at')
                ->where('id', '!=', $user->id)
                ->whereNotIn('id', $juniorIds)
                ->orderBy('name')
                ->limit(500)
                ->get(['id', 'name', 'email', 'designation'])
                ->map(function (User $u) {
                    return [
                        'id' => $u->id,
                        'name' => $u->name,
                        'email' => $u->email,
                        'designation' => $u->designation,
                    ];
                })
                ->values()
                ->all();
        }

        // ----------------------------- Combined ---------------------------------
        $combined = $ownPercent;
        $juniorsWeight = self::CL_MGR_JUNIORS_WEIGHT;
        $ownWeight = self::CL_MGR_OWN_WEIGHT;
        if (! empty($juniorsPayload)) {
            $combined = (int) round(($ownPercent * $ownWeight) + ($juniorsAvgPercent * $juniorsWeight));
        }

        return [
            'designation' => $designation,
            'user' => $user ? [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'designation' => $user->designation,
            ] : null,
            'items' => $rows,
            'needs_seed' => $items->isEmpty(),
            'juniors' => $juniorsPayload,
            'eligible_juniors' => $eligible,
            'own_score' => [
                'percent' => $ownPercent,
                'earned' => $ownEarned,
                'total' => $ownTotal,
                'checked' => $ownChecked,
                'count' => $rows->count(),
            ],
            'juniors_score' => [
                'percent' => $juniorsAvgPercent,
                'count' => count($juniorsPayload),
            ],
            'combined_score' => [
                'percent' => $combined,
                'own_weight' => $ownWeight,
                'juniors_weight' => $juniorsWeight,
            ],
        ];
    }

    /**
     * Compute a single user's CL R&R overall percent across all their
     * designation's R&R items' checkpoints. Mirrors the formula in
     * {@see buildRRChecklistPayload()} but trimmed to just a percent.
     */
    protected function computeUserClrrPercent(User $user): int
    {
        $designation = trim((string) ($user->designation ?? ''));
        if ($designation === '') {
            return 0;
        }
        $checkpointIds = DesignationRrCheckpoint::whereIn(
            'designation_rr_item_id',
            DesignationRrItem::forDesignation($designation)->pluck('id')
        )->pluck('id', 'id');
        if ($checkpointIds->isEmpty()) {
            return 0;
        }
        $weights = DesignationRrCheckpoint::whereIn('id', $checkpointIds)->pluck('weightage', 'id');
        $progress = UserRrCheckpointProgress::where('user_id', $user->id)
            ->whereIn('designation_rr_checkpoint_id', $checkpointIds)
            ->get(['designation_rr_checkpoint_id', 'checked'])
            ->keyBy('designation_rr_checkpoint_id');

        $earned = 0; $total = 0;
        foreach ($weights as $id => $w) {
            $w = max(1, (int) $w);
            $total += $w;
            $p = $progress->get($id);
            if ($p && $p->checked) {
                $earned += $w;
            }
        }
        return $total > 0 ? (int) round(($earned / $total) * 100) : 0;
    }

    /**
     * Compute a single user's CL Gen (global) percent.
     */
    protected function computeUserClGenPercent(User $user): int
    {
        $weights = GeneralChecklistItem::pluck('weightage', 'id');
        if ($weights->isEmpty()) {
            return 0;
        }
        $progress = UserGeneralChecklistProgress::where('user_id', $user->id)
            ->whereIn('general_checklist_item_id', $weights->keys())
            ->get(['general_checklist_item_id', 'checked'])
            ->keyBy('general_checklist_item_id');

        $earned = 0; $total = 0;
        foreach ($weights as $id => $w) {
            $w = max(1, (int) $w);
            $total += $w;
            $p = $progress->get($id);
            if ($p && $p->checked) {
                $earned += $w;
            }
        }
        return $total > 0 ? (int) round(($earned / $total) * 100) : 0;
    }

    /**
     * Ask AI for the CL Mgr checklist for a designation.
     * Body params: designation (req), force (optional bool — wipe existing first).
     */
    public function generateDesignationMgrChecklist(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'designation' => 'required|string|max:191',
            'force' => 'nullable|boolean',
        ]);

        $designation = trim($validated['designation']);
        $force = (bool) ($validated['force'] ?? false);

        $existing = DesignationMgrCheckpoint::forDesignation($designation)->count();
        if ($existing > 0 && ! $force) {
            return response()->json([
                'success' => true,
                'created' => 0,
                'message' => 'CL Mgr already exists for this designation.',
            ]);
        }
        if ($force && $existing > 0) {
            DesignationMgrCheckpoint::forDesignation($designation)->delete();
        }

        $generated = $this->generateMgrChecklistViaOpenAi($designation);
        if (empty($generated)) {
            $generated = $this->fallbackMgrChecklistStarterSet();
        }

        $createdById = optional(Auth::user())->id;
        $created = 0;
        foreach (array_values($generated) as $idx => $row) {
            $title = trim((string) ($row['title'] ?? ''));
            if ($title === '') {
                continue;
            }
            $weight = (int) ($row['weightage'] ?? 1);
            $weight = max(1, min(10, $weight));
            DesignationMgrCheckpoint::create([
                'designation' => $designation,
                'category' => isset($row['category']) ? mb_substr(trim((string) $row['category']), 0, 100) : null,
                'title' => mb_substr($title, 0, 500),
                'description' => isset($row['description']) ? trim((string) $row['description']) : null,
                'weightage' => $weight,
                'sort_order' => $idx + 1,
                'source' => 'ai',
                'created_by' => $createdById,
            ]);
            $created++;
        }

        return response()->json([
            'success' => true,
            'created' => $created,
            'designation' => $designation,
        ]);
    }

    /** Add a manual CL Mgr checkpoint to a designation. */
    public function addDesignationMgrCheckpoint(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'designation' => 'required|string|max:191',
            'title' => 'required|string|max:500',
            'category' => 'nullable|string|max:100',
            'description' => 'nullable|string|max:2000',
            'weightage' => 'nullable|integer|min:1|max:10',
        ]);

        $designation = trim($validated['designation']);
        $nextOrder = (int) DesignationMgrCheckpoint::forDesignation($designation)->max('sort_order') + 1;

        $cp = DesignationMgrCheckpoint::create([
            'designation' => $designation,
            'category' => isset($validated['category']) ? trim($validated['category']) : null,
            'title' => trim($validated['title']),
            'description' => isset($validated['description']) ? trim($validated['description']) : null,
            'weightage' => (int) ($validated['weightage'] ?? 1),
            'sort_order' => $nextOrder,
            'source' => 'manual',
            'created_by' => optional(Auth::user())->id,
        ]);

        return response()->json([
            'success' => true,
            'item' => [
                'id' => $cp->id,
                'category' => $cp->category,
                'title' => $cp->title,
                'description' => $cp->description,
                'weightage' => $cp->weightage,
                'sort_order' => $cp->sort_order,
                'source' => $cp->source,
                'checked' => false,
                'note' => null,
                'checked_at' => null,
            ],
        ]);
    }

    /** Update CL Mgr checkpoint (title / category / weightage). */
    public function updateDesignationMgrCheckpoint(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'nullable|string|max:500',
            'category' => 'nullable|string|max:100',
            'weightage' => 'nullable|integer|min:1|max:10',
        ]);

        $cp = DesignationMgrCheckpoint::findOrFail($id);
        if (array_key_exists('title', $validated) && $validated['title'] !== null && trim($validated['title']) !== '') {
            $cp->title = trim($validated['title']);
        }
        if (array_key_exists('category', $validated)) {
            $cp->category = $validated['category'] !== null ? trim($validated['category']) : null;
        }
        if (array_key_exists('weightage', $validated) && $validated['weightage'] !== null) {
            $cp->weightage = max(1, min(10, (int) $validated['weightage']));
        }
        $cp->save();

        return response()->json([
            'success' => true,
            'item' => [
                'id' => $cp->id,
                'category' => $cp->category,
                'title' => $cp->title,
                'weightage' => $cp->weightage,
            ],
        ]);
    }

    /** Delete a CL Mgr checkpoint (cascades user progress). */
    public function deleteDesignationMgrCheckpoint(int $id): JsonResponse
    {
        $cp = DesignationMgrCheckpoint::findOrFail($id);
        $cp->delete();

        return response()->json(['success' => true]);
    }

    /** Upsert a manager's check state for one CL Mgr checkpoint. */
    public function toggleUserMgrProgress(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'designation_mgr_checkpoint_id' => 'required|integer|exists:designation_mgr_checkpoints,id',
            'checked' => 'required|boolean',
            'note' => 'nullable|string|max:2000',
        ]);

        $target = User::find($validated['user_id']);
        if (! $this->canManageRow(Auth::user(), $target)) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have permission to change CL Mgr for this user.',
            ], 403);
        }

        $progress = UserMgrCheckpointProgress::updateOrCreate(
            [
                'user_id' => $validated['user_id'],
                'designation_mgr_checkpoint_id' => $validated['designation_mgr_checkpoint_id'],
            ],
            [
                'checked' => (bool) $validated['checked'],
                'checked_at' => $validated['checked'] ? now() : null,
                'note' => $validated['note'] ?? null,
            ]
        );

        $user = User::find($validated['user_id']);
        if ($user) {
            $designation = (string) ($user->designation ?? '');
            $mgrCheckpoints = $designation === ''
                ? collect()
                : DesignationMgrCheckpoint::forDesignation($designation)
                    ->orderBy('sort_order')->orderBy('id')->get();
            $payload = $this->buildMgrChecklistPayload($designation, $mgrCheckpoints, $user);
            $this->snapshotUserScore(
                (int) $user->id,
                UserScoreHistory::TYPE_CLMGR,
                (int) ($payload['combined_score']['percent'] ?? 0)
            );
        }

        return response()->json([
            'success' => true,
            'progress' => [
                'id' => $progress->id,
                'checked' => $progress->checked,
                'note' => $progress->note,
                'checked_at' => $progress->checked_at ? $progress->checked_at->toDateTimeString() : null,
            ],
        ]);
    }

    /** Add a junior under a manager (idempotent). */
    public function addManagerJunior(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'manager_user_id' => 'required|integer|exists:users,id',
            'junior_user_id' => 'required|integer|exists:users,id|different:manager_user_id',
        ]);

        ManagerJunior::firstOrCreate([
            'manager_user_id' => $validated['manager_user_id'],
            'junior_user_id' => $validated['junior_user_id'],
        ]);

        $j = User::find($validated['junior_user_id']);
        $clrr = $this->computeUserClrrPercent($j);
        $clgen = $this->computeUserClGenPercent($j);

        return response()->json([
            'success' => true,
            'junior' => [
                'id' => $j->id,
                'name' => $j->name,
                'email' => $j->email,
                'designation' => $j->designation,
                'avatar' => $j->avatar,
                'clrr_percent' => $clrr,
                'clgen_percent' => $clgen,
                'blend_percent' => (int) round(($clrr + $clgen) / 2),
            ],
        ]);
    }

    /** Remove a junior under a manager. */
    public function removeManagerJunior(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'manager_user_id' => 'required|integer|exists:users,id',
            'junior_user_id' => 'required|integer|exists:users,id',
        ]);

        ManagerJunior::where('manager_user_id', $validated['manager_user_id'])
            ->where('junior_user_id', $validated['junior_user_id'])
            ->delete();

        return response()->json(['success' => true]);
    }

    /**
     * Ask OpenAI for the CL Mgr checklist for a single manager designation.
     *
     * @return array<int, array{title: string, description?: string|null, weightage?: int, category?: string|null}>
     */
    protected function generateMgrChecklistViaOpenAi(string $designation): array
    {
        $system = 'You are an HR / operations expert. Given a MANAGER / SENIOR designation, produce a '
            . 'practical leadership checklist a reporting manager can tick off to confirm the senior is '
            . 'doing their leadership duties. Cover at minimum: training & onboarding juniors, auditing '
            . 'their work, monitoring throughput, assigning tasks fairly, ensuring on-time delivery, '
            . 'following up on overdue tasks, mentoring / 1:1s, performance reviews, escalation handling, '
            . 'process improvement. 10 to 16 items. Each item: action-oriented (start with a verb), '
            . 'verifiable. Assign each a weightage 1–10 (10 = most critical) and a short category '
            . '(Training, Auditing, Delivery, Mentoring, Process, Reviews, etc). Return ONLY valid JSON: '
            . '{"items":[{"category":"string","title":"string (<=140 chars)","description":"string (<=200 chars, optional)","weightage":1-10}]}';

        $userMsg = "Designation: {$designation}\nGenerate the manager-level checklist for this designation.";

        $ai = $this->callAiJson($system, $userMsg, 90, 0.3);
        if ($ai['text'] === null) {
            \Log::warning('CL Mgr: AI call failed', ['error' => $ai['error']]);
            return [];
        }

        $decoded = json_decode($ai['text'], true);
        if (! is_array($decoded)) {
            \Log::warning('CL Mgr: AI returned non-JSON', ['text' => $ai['text']]);
            return [];
        }

        $rows = $decoded['items'] ?? $decoded;
        if (! is_array($rows)) {
            return [];
        }

        $clean = [];
        foreach ($rows as $row) {
            if (is_string($row)) {
                $clean[] = ['title' => $row, 'weightage' => 1, 'category' => null];
                continue;
            }
            if (! is_array($row)) {
                continue;
            }
            $title = trim((string) ($row['title'] ?? $row['name'] ?? ''));
            if ($title === '') {
                continue;
            }
            $clean[] = [
                'title' => $title,
                'category' => isset($row['category']) ? trim((string) $row['category']) : null,
                'description' => isset($row['description']) ? trim((string) $row['description']) : null,
                'weightage' => isset($row['weightage']) ? (int) $row['weightage'] : 1,
            ];
        }
        return $clean;
    }

    /**
     * Generic CL Mgr starter when AI is unavailable.
     *
     * @return array<int, array{title: string, weightage: int, category: string}>
     */
    /**
     * Page of every saved CL score, one row per snapshot, filterable by user.
     */
    public function scoreHistory(Request $request): View
    {
        $viewer = Auth::user();
        $visibleIds = $this->getTaskSummaryVisibleUserIds($viewer);

        $usersQuery = User::query()->orderBy('name');
        if ($visibleIds !== null) {
            $usersQuery->whereIn('id', $visibleIds ?: [0]);
        }
        $users = $usersQuery->get(['id', 'name', 'email', 'designation']);

        $selectedUserId = (int) $request->query('user_id', 0);
        if ($selectedUserId > 0 && $visibleIds !== null && ! in_array($selectedUserId, $visibleIds, true)) {
            abort(403);
        }

        $scoreType = (string) $request->query('score_type', '');
        if (! in_array($scoreType, UserScoreHistory::TYPES, true)) {
            $scoreType = '';
        }

        $history = null;
        $latest = [];
        if (Schema::hasTable('user_score_history')) {
            $historyQuery = UserScoreHistory::query()
                ->with(['user:id,name,email,designation'])
                ->orderByDesc('captured_at')
                ->orderByDesc('id');
            if ($visibleIds !== null) {
                $historyQuery->whereIn('user_id', $visibleIds ?: [0]);
            }
            if ($selectedUserId > 0) {
                $historyQuery->where('user_id', $selectedUserId);
            }
            if ($scoreType !== '') {
                $historyQuery->where('score_type', $scoreType);
            }
            $history = $historyQuery->paginate(50)->withQueryString();

            if ($selectedUserId > 0) {
                foreach (UserScoreHistory::TYPES as $type) {
                    $latest[$type] = UserScoreHistory::query()
                        ->where('user_id', $selectedUserId)
                        ->where('score_type', $type)
                        ->orderByDesc('captured_at')
                        ->orderByDesc('id')
                        ->first();
                }
            }
        }

        $scoreTypeLabels = [
            UserScoreHistory::TYPE_CLRR => 'CL R&R',
            UserScoreHistory::TYPE_CLMGR => 'CL MGR',
            UserScoreHistory::TYPE_CLGEN => 'CL GEN',
        ];

        return view('tasks.score-history', compact(
            'users',
            'history',
            'selectedUserId',
            'scoreType',
            'latest',
            'scoreTypeLabels'
        ));
    }

    /**
     * Return the lifetime score history for a (user, score_type) pair —
     * powers the small line chart opened from the history dot next to
     * each CL column score chip.
     *
     * If the table has fewer than 2 points we still include the current
     * computed value as a "today" point so the chart isn't blank.
     */
    /**
     * Rolling O-Due history for the dot in the O-Due column.
     * With user_id: that member. Without: the sum of every member the viewer may see.
     */
    public function overdueHistory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'nullable|integer|exists:users,id',
            'days' => 'nullable|integer|in:1,7,14,30,60,90',
        ]);
        $days = (int) ($validated['days'] ?? 7);

        $viewer = Auth::user();
        $visible = $this->getTaskSummaryVisibleUserIds($viewer);
        $userId = isset($validated['user_id']) ? (int) $validated['user_id'] : 0;

        if ($userId > 0) {
            if ($visible !== null && ! in_array($userId, $visible, true)) {
                return response()->json(['success' => false, 'message' => 'You do not have access to this user.'], 403);
            }
            $ids = [$userId];
            $name = (string) (User::query()->whereKey($userId)->value('name') ?? 'Member');
        } else {
            $ids = $visible;
            $name = 'All team members';
        }

        $points = app(\App\Services\Tasks\TaskOverdueHistoryService::class)->rollingSeries($ids, $days);

        return response()->json([
            'success' => true,
            'name' => $name,
            'days' => $days,
            'points' => $points,
            'current' => $points === [] ? null : $points[count($points) - 1]['value'],
        ]);
    }

    /** Saved daily values for the history dots in the TAT and ETC P columns (one member). */
    public function metricHistory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'metric' => 'required|in:'.implode(',', \App\Services\Tasks\TaskMetricHistoryService::METRICS),
            'user_id' => 'required|integer|exists:users,id',
            'days' => 'nullable|integer|in:7,30,60,90',
        ]);
        $days = (int) ($validated['days'] ?? 30);
        $userId = (int) $validated['user_id'];

        $visible = $this->getTaskSummaryVisibleUserIds(Auth::user());
        if ($visible !== null && ! in_array($userId, $visible, true)) {
            return response()->json(['success' => false, 'message' => 'You do not have access to this user.'], 403);
        }

        return response()->json([
            'success' => true,
            'days' => $days,
            'points' => app(\App\Services\Tasks\TaskMetricHistoryService::class)->series($userId, $validated['metric'], $days),
        ]);
    }

    /**
     * Daily "tasks done" history behind the Y Done dot (one member, or every member the viewer may see).
     * Same rules as the Y Done number: Pacific calendar days, live and deleted Done tasks.
     */
    public function yesterdayDoneHistory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'nullable|integer|exists:users,id',
            'days' => 'nullable|integer|in:7,14,30,60,90',
        ]);
        $days = (int) ($validated['days'] ?? 30);

        $visible = $this->getTaskSummaryVisibleUserIds(Auth::user());
        $userId = isset($validated['user_id']) ? (int) $validated['user_id'] : 0;

        if ($userId > 0) {
            if ($visible !== null && ! in_array($userId, $visible, true)) {
                return response()->json(['success' => false, 'message' => 'You do not have access to this user.'], 403);
            }
            $ids = [$userId];
            $name = (string) (User::query()->whereKey($userId)->value('name') ?? 'Member');
        } else {
            $ids = $visible;
            $name = 'All team members';
        }

        $emailQuery = User::query();
        if ($ids !== null) {
            $emailQuery->whereIn('id', $ids);
        }
        $emails = [];
        foreach ($emailQuery->pluck('email') as $email) {
            $email = strtolower(trim((string) $email));
            if ($email !== '') {
                $emails[$email] = true;
            }
        }

        // Window: the last $days Pacific days ending yesterday (matches the Y Done column).
        $endDay = \Carbon\Carbon::today('America/Los_Angeles')->subDay();
        $startDay = $endDay->copy()->subDays($days - 1);
        $counts = [];
        $labels = [];
        $dates = [];
        for ($d = $startDay->copy(); $d->lte($endDay); $d->addDay()) {
            $dates[] = $d->toDateString();
            $labels[] = $d->format('d M');
            $counts[$d->toDateString()] = 0;
        }

        $from = $startDay->copy()->startOfDay()->format('Y-m-d H:i:s');
        $to = $endDay->copy()->endOfDay()->format('Y-m-d H:i:s');
        $seen = [];

        $tally = function ($task, bool $deleted) use (&$counts, &$seen, $emails): void {
            $taskId = (int) ($deleted ? ($task->original_task_id ?? 0) : ($task->id ?? 0));
            if ($deleted && $taskId > 0 && isset($seen[$taskId])) {
                return;
            }
            if (! $deleted && $taskId > 0) {
                $seen[$taskId] = true;
            }
            if (empty($task->completion_date)) {
                return;
            }
            try {
                $key = \Carbon\Carbon::parse((string) $task->completion_date)->toDateString();
            } catch (\Throwable $e) {
                return;
            }
            if (! array_key_exists($key, $counts)) {
                return;
            }
            foreach (array_filter(array_map('trim', explode(',', (string) ($task->assign_to ?? '')))) as $email) {
                if (isset($emails[strtolower($email)])) {
                    $counts[$key]++;
                }
            }
        };

        Task::query()
            ->where('status', 'Done')
            ->whereBetween('completion_date', [$from, $to])
            ->get(['id', 'assign_to', 'completion_date'])
            ->each(fn ($task) => $tally($task, false));

        DeletedTask::query()
            ->where('status', 'Done')
            ->whereBetween('completion_date', [$from, $to])
            ->get(['original_task_id', 'assign_to', 'completion_date'])
            ->each(fn ($task) => $tally($task, true));

        $series = array_values($counts);

        return response()->json([
            'success' => true,
            'name' => $name,
            'days' => $days,
            'dates' => $dates,
            'labels' => $labels,
            'values' => $series,
            'total' => array_sum($series),
            'yesterday' => $series === [] ? 0 : $series[count($series) - 1],
        ]);
    }

    /**
     * Active seconds per user per Pacific date, both dates included: the larger of the attendance
     * summary, the attendance sessions and (for Team Logger people) the stored Team Logger hours.
     *
     * @param  \Illuminate\Support\Collection<int, User>  $users
     * @return array<int, array<string, int>>
     */
    protected function activeSecondsByUserDay($users, \Carbon\Carbon $startDay, \Carbon\Carbon $endDay): array
    {
        $ptTz = 'America/Los_Angeles';
        $userIds = $users->pluck('id')->map(fn ($v) => (int) $v)->all();
        $dates = [];
        for ($d = $startDay->copy(); $d->lte($endDay); $d->addDay()) {
            $dates[] = $d->toDateString();
        }
        $fromDate = $startDay->toDateString();
        $toDate = $endDay->toDateString();

        // seconds[userId][date]
        $seconds = [];
        $bump = function (int $uid, string $date, int $value) use (&$seconds): void {
            if ($value > ($seconds[$uid][$date] ?? 0)) {
                $seconds[$uid][$date] = $value;
            }
        };

        if ($userIds !== [] && Schema::hasTable('attendance_daily_summaries')) {
            AttendanceDailySummary::query()
                ->whereIn('user_id', $userIds)
                ->whereBetween('work_date', [$fromDate, $toDate])
                ->get(['user_id', 'work_date', 'active_seconds'])
                ->each(function ($row) use ($bump) {
                    $date = \Carbon\Carbon::parse((string) $row->work_date)->toDateString();
                    $bump((int) $row->user_id, $date, (int) ($row->active_seconds ?? 0));
                });
        }

        if ($userIds !== [] && Schema::hasTable('attendance_sessions')) {
            foreach (AttendanceSessionDaySplit::activeSecondsByUserDay($userIds, $fromDate, $toDate) as $uid => $perDay) {
                foreach ($perDay as $date => $value) {
                    $bump((int) $uid, (string) $date, (int) $value);
                }
            }
        }

        if ($userIds !== [] && Schema::hasTable('team_logger_daily_hours')) {
            $tlUsers = $users->filter(fn (User $u) => AttL30Metrics::usesTeamLogger($u->name, $u->email));
            if ($tlUsers->isNotEmpty()) {
                $byEmailDate = [];
                TeamLoggerDailyHours::query()
                    ->whereBetween('work_date', [$fromDate, $toDate])
                    ->get(['employee_email', 'work_date', 'active_hours', 'productive_hours'])
                    ->each(function ($row) use (&$byEmailDate) {
                        $email = strtolower(trim((string) $row->employee_email));
                        if ($email === '') {
                            return;
                        }
                        $hours = (float) $row->active_hours;
                        if ($hours <= 0) {
                            $hours = (float) $row->productive_hours;
                        }
                        $date = \Carbon\Carbon::parse((string) $row->work_date)->toDateString();
                        $byEmailDate[$email][$date] = max($byEmailDate[$email][$date] ?? 0, $hours);
                    });
                $mapper = new TeamSalaryCalculator();
                foreach ($tlUsers as $u) {
                    $appEmail = strtolower(trim((string) $u->email));
                    $tlEmail = strtolower($mapper->teamLoggerEmail((string) $u->email));
                    foreach ($dates as $date) {
                        $hours = $byEmailDate[$tlEmail][$date] ?? $byEmailDate[$appEmail][$date] ?? 0;
                        if ($hours > 0) {
                            $bump((int) $u->id, $date, (int) round($hours * 3600));
                        }
                    }
                }
            }
        }

        return $seconds;
    }

    /**
     * Daily active-time history behind the Y Time dot (one member, or every member the viewer may see).
     * Hours per Pacific day, ending yesterday. Each day is the larger of the attendance summary, the
     * attendance sessions and (for Team Logger people) the stored Team Logger hours; yesterday itself
     * uses the exact same calculation as the Y Time column.
     */
    public function yesterdayTimeHistory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'nullable|integer|exists:users,id',
            'days' => 'nullable|integer|in:7,14,30,60,90',
        ]);
        $days = (int) ($validated['days'] ?? 30);

        $visible = $this->getTaskSummaryVisibleUserIds(Auth::user());
        $userId = isset($validated['user_id']) ? (int) $validated['user_id'] : 0;

        if ($userId > 0) {
            if ($visible !== null && ! in_array($userId, $visible, true)) {
                return response()->json(['success' => false, 'message' => 'You do not have access to this user.'], 403);
            }
            $ids = [$userId];
            $name = (string) (User::query()->whereKey($userId)->value('name') ?? 'Member');
        } else {
            $ids = $visible;
            $name = 'All team members';
        }

        $userQuery = User::query();
        if ($ids !== null) {
            $userQuery->whereIn('id', $ids);
        }
        $users = $userQuery->get(['id', 'name', 'email']);
        $userIds = $users->pluck('id')->map(fn ($v) => (int) $v)->all();

        $ptTz = 'America/Los_Angeles';
        $endDay = \Carbon\Carbon::today($ptTz)->subDay();
        $startDay = $endDay->copy()->subDays($days - 1);
        $dates = [];
        $labels = [];
        for ($d = $startDay->copy(); $d->lte($endDay); $d->addDay()) {
            $dates[] = $d->toDateString();
            $labels[] = $d->format('d M');
        }
        $fromDate = $startDay->toDateString();
        $toDate = $endDay->toDateString();

        $seconds = $this->activeSecondsByUserDay($users, $startDay, $endDay);

        // Yesterday: exactly what the Y Time column shows.
        $yesterdaySeconds = $this->yesterdayActiveSecondsByUser($userIds, $toDate);
        foreach ($yesterdaySeconds as $uid => $value) {
            $seconds[(int) $uid][$toDate] = (int) $value;
        }

        // The Y Time day is Saturday on a Monday; keep that day equal to the column too.
        $yDate = $this->yesterdayDoneWindow()['date'];
        if ($yDate !== $toDate && in_array($yDate, $dates, true)) {
            foreach ($this->yesterdayActiveSecondsByUser($userIds, $yDate) as $uid => $value) {
                $seconds[(int) $uid][$yDate] = (int) $value;
            }
        }

        $values = [];
        $daySeconds = [];
        foreach ($dates as $date) {
            $sum = 0;
            foreach ($seconds as $perDay) {
                $sum += (int) ($perDay[$date] ?? 0);
            }
            $daySeconds[] = $sum;
            $values[] = round($sum / 3600, 1);
        }

        // Clicks and keys are only listed for a single member (null = the agent sent none that day).
        $clicks = [];
        $keys = [];
        if ($userId > 0) {
            $input = $this->dailyInputByUser([$userId], $fromDate, $toDate)[$userId] ?? [];
            foreach ($dates as $date) {
                $tracked = ! empty($input[$date]['tracked']);
                $clicks[] = $tracked ? $input[$date]['clicks'] : null;
                $keys[] = $tracked ? $input[$date]['keys'] : null;
            }
        }

        return response()->json([
            'success' => true,
            'name' => $name,
            'days' => $days,
            'dates' => $dates,
            'labels' => $labels,
            'values' => $values,
            'seconds' => $daySeconds,
            'clicks' => $clicks,
            'keys' => $keys,
            'total' => round(array_sum($values), 1),
            'yesterday' => $values === [] ? 0 : $values[count($values) - 1],
        ]);
    }

    public function getUserScoreHistory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'score_type' => ['required', Rule::in(UserScoreHistory::TYPES)],
        ]);

        // Apply the same visibility rules as the rest of Task Summary so a
        // manager can't peek at a director's chart by hitting this URL.
        $viewer = Auth::user();
        $visible = $this->getTaskSummaryVisibleUserIds($viewer);
        if ($visible !== null && ! in_array((int) $validated['user_id'], $visible, true)) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have access to this user.',
            ], 403);
        }

        $user = User::find($validated['user_id']);
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'User not found.'], 404);
        }

        $rows = UserScoreHistory::query()
            ->where('user_id', $user->id)
            ->where('score_type', $validated['score_type'])
            ->orderBy('captured_at')
            ->limit(500)
            ->get(['percent', 'captured_at']);

        $points = $rows->map(function (UserScoreHistory $r) {
            return [
                't' => $r->captured_at ? $r->captured_at->toIso8601String() : null,
                'p' => (int) $r->percent,
            ];
        })->values();

        // Append a "now" point computed live so the chart always shows the
        // current value, even when history is empty.
        $current = 0;
        switch ($validated['score_type']) {
            case UserScoreHistory::TYPE_CLRR:
                $current = $this->computeUserClrrPercent($user);
                break;
            case UserScoreHistory::TYPE_CLGEN:
                $current = $this->computeUserClGenPercent($user);
                break;
            case UserScoreHistory::TYPE_CLMGR:
                $designation = (string) ($user->designation ?? '');
                $cps = $designation === ''
                    ? collect()
                    : DesignationMgrCheckpoint::forDesignation($designation)
                        ->orderBy('sort_order')->orderBy('id')->get();
                $payload = $this->buildMgrChecklistPayload($designation, $cps, $user);
                $current = (int) ($payload['combined_score']['percent'] ?? 0);
                break;
        }
        $points->push(['t' => now()->toIso8601String(), 'p' => $current]);

        return response()->json([
            'success' => true,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'designation' => $user->designation,
            ],
            'score_type' => $validated['score_type'],
            'current' => $current,
            'points' => $points,
        ]);
    }

    /**
     * Return a per-user "dashboard" payload for the magnifying-glass button
     * on the KPI column. Includes the user's own metrics + their scores
     * (R&R / CL R&R / CL Mgr / CL Gen) + every junior tagged under them
     * with the same metrics, so the modal can show what the user
     * effectively "owns" based on their tags.
     */
    public function getUserDashboard(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
        ]);

        $viewer = Auth::user();
        $visible = $this->getTaskSummaryVisibleUserIds($viewer);
        if ($visible !== null && ! in_array((int) $validated['user_id'], $visible, true)) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have access to this user.',
            ], 403);
        }

        $user = User::find($validated['user_id']);
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'User not found.'], 404);
        }

        $allRows = $this->getTaskSummaryMemberRows();
        $rowsById = [];
        foreach ($allRows as $r) {
            $rowsById[(int) ($r['user_id'] ?? 0)] = $r;
        }

        $juniorIds = ManagerJunior::where('manager_user_id', $user->id)
            ->pluck('junior_user_id')
            ->map(fn ($v) => (int) $v)
            ->all();

        $juniorUsers = empty($juniorIds)
            ? collect()
            : User::whereIn('id', $juniorIds)->orderBy('name')->get();

        // Reverse lookup: who manages this user (people who tagged them as a junior).
        $managerIds = ManagerJunior::where('junior_user_id', $user->id)
            ->pluck('manager_user_id')
            ->map(fn ($v) => (int) $v)
            ->all();
        $managerUsers = empty($managerIds)
            ? collect()
            : User::whereIn('id', $managerIds)->orderBy('name')->get();

        // Team and manager cards are other people's data: only for viewers who may see them.
        if ($visible !== null) {
            $juniorUsers = $juniorUsers->whereIn('id', $visible)->values();
            $managerUsers = $managerUsers->whereIn('id', $visible)->values();
        }

        // Build the manager's own Mgr-combined score (own × 60% + juniors-avg × 40%).
        $mgrPayload = $this->buildMgrChecklistPayload(
            (string) ($user->designation ?? ''),
            DesignationMgrCheckpoint::forDesignation((string) $user->designation)
                ->orderBy('sort_order')->orderBy('id')->get(),
            $user
        );

        // Profile-only extras (used by the Team Member Profile modal). Wrapped
        // in try/catch so a missing column on older deployments can't break
        // the response.
        $profile = [];
        try {
            $profile = [
                'phone' => $user->phone ?? null,
                'role' => $user->role ?? null, // system role (admin / user)
                'date_of_joining' => $user->date_of_joining ? $user->date_of_joining->toDateString() : null,
                'tenure_label' => $user->date_of_joining
                    ? \Carbon\Carbon::parse($user->date_of_joining)->diffForHumans(now(), ['parts' => 2, 'syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE])
                    : null,
                'resource_department' => optional($user->resourceDepartment ?? null)->name ?? null,
            ];
        } catch (\Throwable $e) {
            $profile = [
                'phone' => null,
                'role' => null,
                'date_of_joining' => null,
                'tenure_label' => null,
                'resource_department' => null,
            ];
        }

        return response()->json([
            'success' => true,
            'user' => $this->buildUserDashboardSnapshot($user, $rowsById),
            'profile' => $profile,
            'managers' => $managerUsers->map(function (User $m) use ($rowsById) {
                return $this->buildUserDashboardSnapshot($m, $rowsById);
            })->values(),
            'juniors' => $juniorUsers->map(function (User $j) use ($rowsById) {
                return $this->buildUserDashboardSnapshot($j, $rowsById);
            })->values(),
            'mgr' => [
                'own_percent' => $mgrPayload['own_score']['percent'] ?? 0,
                'juniors_avg_percent' => $mgrPayload['juniors_score']['percent'] ?? 0,
                'combined_percent' => $mgrPayload['combined_score']['percent'] ?? 0,
                'has_mgr_checklist' => empty($mgrPayload['needs_seed']),
            ],
        ]);
    }

    /**
     * Day-by-day history for the Performance Report modal (Summ column).
     *
     * Rebuilds, for one user, the trend behind each factor shown on
     * /tasks/summary using the same sources as the page: attendance hours,
     * DAR days, tasks assigned / given / done, TAT, ETC / ATC, missed tasks,
     * Scope of Improvement entries and the lifetime CL score snapshots.
     * Overdue, chat dots, announcements, incentives and the R&R % are only
     * known "right now", so they are not part of the history.
     */
    public function getUserPerformanceHistory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'days' => 'nullable|integer|in:30,60,90,180,365',
        ]);
        $days = (int) ($validated['days'] ?? 30);

        $viewer = Auth::user();
        $visible = $this->getTaskSummaryVisibleUserIds($viewer);
        if ($visible !== null && ! in_array((int) $validated['user_id'], $visible, true)) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have access to this user.',
            ], 403);
        }

        $user = User::find($validated['user_id']);
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'User not found.'], 404);
        }

        $email = trim((string) $user->email);
        $emailLc = strtolower($email);

        $tz = \App\Services\Attendance\AttendanceTimelineService::defaultTimezone();
        $endDay = now()->timezone($tz)->startOfDay();
        $startDay = $endDay->copy()->subDays($days - 1);
        $fromDate = $startDay->toDateString();
        $toDate = $endDay->toDateString();

        $dates = [];
        $labels = [];
        $cursor = $startDay->copy();
        for ($i = 0; $i < $days; $i++) {
            $dates[] = $cursor->format('Y-m-d');
            $labels[] = $cursor->format('d M');
            $cursor->addDay();
        }
        $blank = array_fill_keys($dates, 0);

        // Normalise any DB value to a Y-m-d key that exists inside the window (else null).
        $dayKey = function ($value) use ($blank): ?string {
            if ($value === null || $value === '') {
                return null;
            }
            try {
                $key = \Carbon\Carbon::parse((string) $value)->format('Y-m-d');
            } catch (\Throwable $e) {
                return null;
            }

            return array_key_exists($key, $blank) ? $key : null;
        };

        // ---- Attendance hours per day ------------------------------------
        $attHours = $blank;
        if (Schema::hasTable('attendance_daily_summaries')) {
            AttendanceDailySummary::query()
                ->where('user_id', $user->id)
                ->whereBetween('work_date', [$fromDate, $toDate])
                ->get(['work_date', 'total_work_seconds', 'active_seconds'])
                ->each(function ($row) use (&$attHours, $dayKey) {
                    $key = $dayKey(optional($row->work_date)->format('Y-m-d') ?: (string) $row->work_date);
                    if ($key === null) {
                        return;
                    }
                    $h = AttL30Metrics::dayHoursFromSeconds(
                        (int) ($row->active_seconds ?? 0),
                        (int) ($row->total_work_seconds ?? 0)
                    );
                    $attHours[$key] = max($attHours[$key], $h);
                });
        }
        if (Schema::hasTable('attendance_sessions')) {
            $sessionSeconds = $blank;
            $split = AttendanceSessionDaySplit::activeSecondsByUserDay([(int) $user->id], $fromDate, $toDate);
            foreach ($split[(int) $user->id] ?? [] as $date => $seconds) {
                $key = $dayKey((string) $date);
                if ($key !== null) {
                    $sessionSeconds[$key] += (int) $seconds;
                }
            }
            foreach ($sessionSeconds as $key => $seconds) {
                if ($seconds > 0) {
                    $attHours[$key] = max($attHours[$key], AttL30Metrics::dayHoursFromSeconds((int) $seconds));
                }
            }
        }
        if (Schema::hasTable('team_logger_daily_hours') && AttL30Metrics::usesTeamLogger($user->name, $user->email)) {
            $mapper = new TeamSalaryCalculator();
            $tlEmails = array_values(array_unique([$emailLc, strtolower($mapper->teamLoggerEmail($email))]));
            TeamLoggerDailyHours::query()
                ->whereBetween('work_date', [$fromDate, $toDate])
                ->whereIn('employee_email', $tlEmails)
                ->get(['work_date', 'productive_hours', 'active_hours'])
                ->each(function ($row) use (&$attHours, $dayKey) {
                    $key = $dayKey(optional($row->work_date)->format('Y-m-d') ?: (string) $row->work_date);
                    if ($key === null) {
                        return;
                    }
                    $h = min((float) ($row->productive_hours ?? $row->active_hours ?? 0), AttL30Metrics::MAX_DAY_HOURS);
                    $attHours[$key] = max($attHours[$key], $h);
                });
        }

        // ---- Clicks a minute and keystrokes per day (desktop agent) -------
        // Same rules as the Clk / Key columns: days without any input are left out.
        $clicksPerMin = array_fill_keys($dates, null);
        $keysPerDay = array_fill_keys($dates, null);
        $inputByDay = $this->dailyInputByUser([(int) $user->id], $fromDate, $toDate)[(int) $user->id] ?? [];
        if ($inputByDay !== []) {
            $activeByDay = $this->activeSecondsByUserDay(collect([$user]), $startDay->copy(), $endDay->copy())[(int) $user->id] ?? [];
            foreach ($inputByDay as $date => $day) {
                if (! array_key_exists($date, $blank) || ($day['clicks'] <= 0 && $day['keys'] <= 0)) {
                    continue;
                }
                $keysPerDay[$date] = $day['keys'];
                $seconds = (int) ($activeByDay[$date] ?? 0);
                if ($seconds > 0) {
                    $clicksPerMin[$date] = round($day['clicks'] / ($seconds / 60), 1);
                }
            }
        }

        // ---- DAR submitted per day ---------------------------------------
        $dar = $blank;
        if (Schema::hasTable('dars')) {
            Dar::query()
                ->where('user_id', $user->id)
                ->whereDate('report_date', '>=', $fromDate)
                ->get(['report_date'])
                ->each(function ($row) use (&$dar, $dayKey) {
                    $key = $dayKey(optional($row->report_date)->format('Y-m-d'));
                    if ($key !== null) {
                        $dar[$key] = 1;
                    }
                });
        }

        // ---- Task based series -------------------------------------------
        $assigned = $blank;
        $given = $blank;
        $done = $blank;
        $missed = $blank;
        $etcMin = $blank;
        $atcMin = $blank;
        $tatSum = array_fill_keys($dates, 0.0);
        $tatCnt = $blank;

        $inList = function (?string $list) use ($emailLc): bool {
            foreach (explode(',', (string) $list) as $part) {
                if (strtolower(trim($part)) === $emailLc) {
                    return true;
                }
            }

            return false;
        };

        $tasks = $this->taskManagerVisibilityQuery()
            ->where(function ($q) use ($email) {
                $q->where('assign_to', 'LIKE', '%' . $email . '%')
                    ->orWhere('assignor', $email);
            })
            ->where(function ($q) use ($fromDate) {
                $q->where('start_date', '>=', $fromDate)
                    ->orWhere('completion_date', '>=', $fromDate)
                    ->orWhere('updated_at', '>=', $fromDate)
                    ->orWhere('created_at', '>=', $fromDate);
            })
            ->get(['id', 'assign_to', 'assignor', 'status', 'start_date', 'created_at', 'updated_at', 'completion_date', 'is_missed', 'eta_time', 'etc_done']);

        foreach ($tasks as $task) {
            $isAssignee = $inList($task->assign_to);
            $isGiver = strtolower(trim((string) $task->assignor)) === $emailLc && ! $isAssignee;

            if ($isGiver) {
                $k = $dayKey($task->created_at);
                if ($k !== null) {
                    $given[$k]++;
                }
            }
            if (! $isAssignee) {
                continue;
            }

            $k = $dayKey($task->start_date ?: $task->created_at);
            if ($k !== null) {
                $assigned[$k]++;
            }

            if (($task->status ?? '') === 'Done') {
                $closedKey = $dayKey($task->completion_date ?: $task->updated_at);
                if ($closedKey !== null) {
                    $done[$closedKey]++;
                    $etcMin[$closedKey] += (float) ($task->eta_time ?? 0);
                    $atcMin[$closedKey] += (float) ($task->etc_done ?? 0);
                }
                if (! empty($task->start_date) && ! empty($task->completion_date)) {
                    try {
                        $s = \Carbon\Carbon::parse($task->start_date);
                        $e = \Carbon\Carbon::parse($task->completion_date);
                        $tk = $dayKey($task->completion_date);
                        if ($tk !== null && $e->greaterThanOrEqualTo($s)) {
                            $tatSum[$tk] += ($e->getTimestamp() - $s->getTimestamp()) / 86400.0;
                            $tatCnt[$tk]++;
                        }
                    } catch (\Throwable $ex) {
                        // Malformed timestamp — skip this row's TAT.
                    }
                }
            }

            if (! empty($task->is_missed) && ! AutomatedTaskSundayRule::isSundayOffTask($task->start_date, $task->assign_to ?? $email)) {
                $mk = $dayKey($task->start_date);
                if ($mk !== null) {
                    $missed[$mk]++;
                }
            }
        }

        if (Schema::hasTable('deleted_tasks')) {
            DeletedTask::query()
                ->where('assign_to', 'LIKE', '%' . $email . '%')
                ->where(function ($q) use ($fromDate) {
                    $q->where('deleted_at', '>=', $fromDate)
                        ->orWhere('start_date', '>=', $fromDate);
                })
                ->get(['assign_to', 'status', 'is_missed', 'eta_time', 'etc_done', 'start_date', 'deleted_at'])
                ->each(function ($row) use ($inList, $dayKey, &$etcMin, &$atcMin, &$missed) {
                    if (! $inList($row->assign_to)) {
                        return;
                    }
                    $dk = $dayKey($row->deleted_at);
                    if ($dk !== null) {
                        $etcMin[$dk] += (float) ($row->eta_time ?? 0);
                        $atcMin[$dk] += (float) ($row->etc_done ?? 0);
                    }
                    $notDone = ! empty($row->is_missed) || ($row->status ?? '') !== 'Done';
                    if ($notDone && ! AutomatedTaskSundayRule::isSundayOffTask($row->start_date, $row->assign_to ?? $email)) {
                        $mk = $dayKey($row->start_date ?: $row->deleted_at);
                        if ($mk !== null) {
                            $missed[$mk]++;
                        }
                    }
                });
        }

        // ---- Scope of Improvement entries per day ------------------------
        $si = $blank;
        if (Schema::hasTable('scope_of_improvements')) {
            ScopeOfImprovement::query()
                ->where('user_id', $user->id)
                ->where('created_at', '>=', $fromDate)
                ->get(['created_at'])
                ->each(function ($row) use (&$si, $dayKey) {
                    $key = $dayKey($row->created_at);
                    if ($key !== null) {
                        $si[$key]++;
                    }
                });
        }

        // ---- CL score history (carry the last known value forward) -------
        $scoreSeries = [];
        foreach (UserScoreHistory::TYPES as $type) {
            $scoreSeries[$type] = array_fill_keys($dates, null);
        }
        if (Schema::hasTable('user_score_history')) {
            $snapshots = UserScoreHistory::query()
                ->where('user_id', $user->id)
                ->orderBy('captured_at')
                ->orderBy('id')
                ->limit(5000)
                ->get(['score_type', 'percent', 'captured_at']);
            foreach (UserScoreHistory::TYPES as $type) {
                $rowsOfType = $snapshots->where('score_type', $type)->values();
                $idx = 0;
                $count = $rowsOfType->count();
                $last = null;
                foreach ($dates as $d) {
                    $dayEnd = \Carbon\Carbon::parse($d, $tz)->endOfDay();
                    while ($idx < $count) {
                        $row = $rowsOfType[$idx];
                        if (! $row->captured_at || $row->captured_at->copy()->timezone($tz)->greaterThan($dayEnd)) {
                            break;
                        }
                        $last = (int) $row->percent;
                        $idx++;
                    }
                    $scoreSeries[$type][$d] = $last;
                }
            }
        }
        // Today's point is always the live score so the line ends at "now".
        $designation = (string) ($user->designation ?? '');
        $mgrPayload = $this->buildMgrChecklistPayload(
            $designation,
            $designation === ''
                ? collect()
                : DesignationMgrCheckpoint::forDesignation($designation)->orderBy('sort_order')->orderBy('id')->get(),
            $user
        );
        $scoreSeries[UserScoreHistory::TYPE_CLRR][$toDate] = $this->computeUserClrrPercent($user);
        $scoreSeries[UserScoreHistory::TYPE_CLGEN][$toDate] = $this->computeUserClGenPercent($user);
        $scoreSeries[UserScoreHistory::TYPE_CLMGR][$toDate] = (int) ($mgrPayload['combined_score']['percent'] ?? 0);

        // ---- Shape the response ------------------------------------------
        $round1 = fn ($v) => round((float) $v, 1);
        $tatDays = [];
        foreach ($dates as $d) {
            $tatDays[] = $tatCnt[$d] > 0 ? $round1($tatSum[$d] / $tatCnt[$d]) : null;
        }
        $totalTatCnt = array_sum($tatCnt);

        return response()->json([
            'success' => true,
            'user' => ['id' => $user->id, 'name' => $user->name],
            'days' => $days,
            'dates' => $dates,
            'labels' => $labels,
            'series' => [
                'att_hours' => array_map($round1, array_values($attHours)),
                'clicks_min' => array_values($clicksPerMin),
                'keys' => array_values($keysPerDay),
                'dar' => array_values($dar),
                'assigned' => array_values($assigned),
                'given' => array_values($given),
                'done' => array_values($done),
                'tat_days' => $tatDays,
                'etc_h' => array_map(fn ($v) => $round1($v / 60), array_values($etcMin)),
                'atc_h' => array_map(fn ($v) => $round1($v / 60), array_values($atcMin)),
                'missed' => array_values($missed),
                'si' => array_values($si),
                'clrr' => array_values($scoreSeries[UserScoreHistory::TYPE_CLRR]),
                'clmgr' => array_values($scoreSeries[UserScoreHistory::TYPE_CLMGR]),
                'clgen' => array_values($scoreSeries[UserScoreHistory::TYPE_CLGEN]),
            ],
            'totals' => [
                'att_hours' => $round1(array_sum($attHours)),
                'dar_days' => array_sum($dar),
                'assigned' => array_sum($assigned),
                'given' => array_sum($given),
                'done' => array_sum($done),
                'avg_tat_days' => $totalTatCnt > 0 ? $round1(array_sum($tatSum) / $totalTatCnt) : null,
                'etc_h' => $round1(array_sum($etcMin) / 60),
                'atc_h' => $round1(array_sum($atcMin) / 60),
                'missed' => array_sum($missed),
                'si' => array_sum($si),
            ],
        ]);
    }

    /**
     * Compose a per-user snapshot (used for the user being viewed and each
     * of their tagged juniors in the dashboard modal).
     */
    protected function buildUserDashboardSnapshot(User $user, array $rowsById): array
    {
        $row = $rowsById[$user->id] ?? null;

        $clrr = $this->computeUserClrrPercent($user);
        $clgen = $this->computeUserClGenPercent($user);

        // Per-user R&R progress percent (parent items, not checkpoints — gives
        // a quick "R&R progress" feel separate from the deeper CL R&R).
        $rrPercent = 0;
        $designation = trim((string) ($user->designation ?? ''));
        if ($designation !== '') {
            $rrItems = DesignationRrItem::forDesignation($designation)->pluck('id');
            if ($rrItems->isNotEmpty()) {
                $progressRows = UserRrProgress::where('user_id', $user->id)
                    ->whereIn('designation_rr_item_id', $rrItems)
                    ->get(['status']);
                $total = $rrItems->count();
                $done = $progressRows->filter(fn ($p) => $p->status === UserRrProgress::STATUS_DONE)->count();
                $rrPercent = $total > 0 ? (int) round(($done / $total) * 100) : 0;
            }
        }

        $avatar = $user->avatar
            ? asset('storage/' . $user->avatar)
            : asset('images/users/add-image-placeholder.svg');

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'designation' => $user->designation,
            'org_level' => $user->org_level,
            'avatar' => $avatar,
            'metrics' => $row ? [
                'task' => (int) ($row['task'] ?? 0),
                'l30_hrs' => (float) ($row['l30_hrs'] ?? 0),
                'att_l30_pct' => (int) ($row['att_l30_pct'] ?? 0),
                'att_l30_target' => (int) ($row['att_l30_target'] ?? 200),
                'att_l30_band' => (string) ($row['att_l30_band'] ?? 'low'),
                'assignor_task' => (int) ($row['assignor_task'] ?? 0),
                'done' => (int) ($row['done'] ?? 0),
                'overdue' => (int) ($row['overdue'] ?? 0),
                'tat_l30_days' => $row['tat_l30_days'] ?? null,
                'tat_l30_count' => (int) ($row['tat_l30_count'] ?? 0),
                'atc_l30_h' => (int) ($row['atc_l30_h'] ?? 0),
                'etc_l30_h' => (int) ($row['etc_l30_h'] ?? 0),
                'etc_pending_h' => (int) ($row['etc_pending_h'] ?? 0),
                'missed_l30' => (int) ($row['missed_l30'] ?? 0),
                'missed_p30' => (int) ($row['missed_p30'] ?? 0),
                'a_task' => (int) ($row['a_task'] ?? 0),
                'a_task_h' => (int) ($row['a_task_h'] ?? 0),
                'need_approval' => (int) ($row['need_approval'] ?? 0),
                // Extra factors so the Performance Report covers every column of the page.
                'dar_l30_count' => (int) ($row['dar_l30_count'] ?? 0),
                'dar_l30_target' => (int) ($row['dar_l30_target'] ?? 25),
                'dar_l30_pct' => (int) ($row['dar_l30_pct'] ?? 0),
                'dar_l30_band' => (string) ($row['dar_l30_band'] ?? 'low'),
                'y_time_seconds' => (int) ($row['y_time_seconds'] ?? 0),
                'y_done' => (int) ($row['y_done'] ?? 0),
                'chat_red' => (int) ($row['chat_red'] ?? 0),
                'chat_yellow' => (int) ($row['chat_yellow'] ?? 0),
                'ann_unseen' => (int) ($row['ann_unseen'] ?? 0),
                'clicks_per_min' => $row['clicks_per_min'] ?? null,
                'avg_keys' => (int) ($row['avg_keys'] ?? 0),
                'input_tracked' => (bool) ($row['input_tracked'] ?? false),
                'soi_count' => (int) ($row['soi_count'] ?? 0),
                'incentive_amount' => (float) ($row['incentive_amount'] ?? 0),
                'incentive_count' => (int) ($row['incentive_count'] ?? 0),
                'kpis' => collect(range(1, 5))->map(fn ($k) => [
                    'label' => $row['kpi_' . $k . '_label'] ?? null,
                    'value' => $row['kpi_' . $k] ?? null,
                ])->filter(fn ($k) => $k['label'] !== null)->values()->all(),
            ] : [
                'task' => 0, 'l30_hrs' => 0, 'att_l30_pct' => 0, 'att_l30_target' => 200, 'att_l30_band' => 'low', 'assignor_task' => 0,
                'done' => 0, 'overdue' => 0, 'tat_l30_days' => null, 'tat_l30_count' => 0,
                'atc_l30_h' => 0, 'etc_l30_h' => 0, 'etc_pending_h' => 0,
                'missed_l30' => 0, 'missed_p30' => 0, 'a_task' => 0, 'a_task_h' => 0, 'need_approval' => 0,
                'dar_l30_count' => 0, 'dar_l30_target' => 25, 'dar_l30_pct' => 0, 'dar_l30_band' => 'low',
                'y_time_seconds' => 0, 'y_done' => 0, 'chat_red' => 0, 'chat_yellow' => 0, 'ann_unseen' => 0,
                'clicks_per_min' => null, 'avg_keys' => 0, 'input_tracked' => false,
                'soi_count' => 0, 'incentive_amount' => 0, 'incentive_count' => 0, 'kpis' => [],
            ],
            'scores' => [
                'rr_percent' => $rrPercent,
                'clrr_percent' => $clrr,
                'clgen_percent' => $clgen,
                // Quick "blend" used in the CL Mgr roll-up.
                'blend_percent' => (int) round(($clrr + $clgen) / 2),
            ],
        ];
    }

    /**
     * Update the user's organisational level (Task Summary "Role" column).
     *
     * Allowed values: 'mgr' | 'director' | 'exec' | null (cleared).
     *
     * Permission rules:
     *  - Admin / Director / Shobha → can edit anyone, any value.
     *  - Manager (org_level=mgr)   → can edit only users whose current role
     *                                is Exec or empty, and can only set the
     *                                new value to Exec or empty.
     *  - Executive / no role       → cannot edit (returns 403).
     */
    public function updateUserOrgLevel(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'org_level' => ['nullable', 'string', Rule::in(['mgr', 'director', 'exec'])],
        ]);

        $viewer = Auth::user();
        $user = User::findOrFail($validated['user_id']);
        $newLevel = $validated['org_level'] ?? null;

        if (! $this->canChangeOrgLevelOf($viewer, $user, $newLevel)) {
            return response()->json([
                'success' => false,
                'message' => $this->orgLevelDenialReason($viewer, $user, $newLevel),
            ], 403);
        }

        $user->org_level = $newLevel;
        $user->save();

        return response()->json([
            'success' => true,
            'user' => [
                'id' => $user->id,
                'org_level' => $user->org_level,
            ],
        ]);
    }

    /**
     * Distinct designation names for the Task Summary column editor.
     * Combines values already on active users with the designations table.
     *
     * @return list<string>
     */
    protected function taskSummaryDesignationOptions(): array
    {
        $fromUsers = $this->activeTeamUsersQuery()
            ->whereNotNull('designation')
            ->where('designation', '!=', '')
            ->distinct()
            ->pluck('designation');

        $fromTable = collect();
        if (Schema::hasTable('designations')) {
            $fromTable = Designation::query()
                ->where('is_active', true)
                ->pluck('name');
        }

        return $fromUsers
            ->merge($fromTable)
            ->map(fn ($name) => trim((string) $name))
            ->filter(fn ($name) => $name !== '')
            ->unique(fn ($name) => mb_strtolower($name))
            ->sort(fn ($a, $b) => strcasecmp($a, $b))
            ->values()
            ->all();
    }

    /**
     * Update a user's designation from the Task Summary column.
     *
     * Same row gate as the rest of Task Summary: admins, directors, and
     * Shobha can edit anyone; a manager can edit themselves, tagged juniors,
     * and Executives; everyone else can edit only their own row.
     */
    public function updateUserDesignation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'designation' => ['nullable', 'string', 'max:255'],
        ]);

        $viewer = Auth::user();
        $user = User::findOrFail($validated['user_id']);
        $designation = trim((string) ($validated['designation'] ?? ''));
        $designation = $designation === '' ? null : $designation;

        if (! $this->isTaskSummaryProfileEditor($viewer)) {
            return response()->json([
                'success' => false,
                'message' => 'Only '.self::INCENTIVE_EDITOR_EMAIL.' can change designations.',
            ], 403);
        }

        $user->designation = $designation;
        $user->save();

        return response()->json([
            'success' => true,
            'user' => [
                'id' => $user->id,
                'designation' => $user->designation,
            ],
        ]);
    }

    /**
     * Update a member's work shift (HH:MM 24h start / end) from the Task Summary "Shift" column.
     * president@5core.com only. Send both empty to clear.
     */
    public function updateUserShift(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'shift_start' => ['nullable', 'date_format:H:i'],
            'shift_end' => ['nullable', 'date_format:H:i'],
        ]);

        if (! $this->isTaskSummaryProfileEditor(Auth::user())) {
            return response()->json([
                'success' => false,
                'message' => 'Only '.self::INCENTIVE_EDITOR_EMAIL.' can change shift timing.',
            ], 403);
        }

        if (! Schema::hasColumn('users', 'shift_start')) {
            return response()->json(['success' => false, 'message' => 'Shift columns missing. Run php artisan migrate.'], 500);
        }

        $start = ($validated['shift_start'] ?? '') !== '' ? $validated['shift_start'] : null;
        $end = ($validated['shift_end'] ?? '') !== '' ? $validated['shift_end'] : null;

        if (($start === null) !== ($end === null)) {
            return response()->json(['success' => false, 'message' => 'Set both start and end time, or clear both.'], 422);
        }
        if ($start !== null && $start === $end) {
            return response()->json(['success' => false, 'message' => 'Start and end time cannot be the same.'], 422);
        }

        $user = User::findOrFail($validated['user_id']);
        $user->shift_start = $start;
        $user->shift_end = $end;
        $user->save();

        return response()->json([
            'success' => true,
            'user' => ['id' => $user->id, 'shift_start' => $user->shift_start, 'shift_end' => $user->shift_end],
        ]);
    }

    /** Task Summary: only president@5core.com may edit a member's name / designation. */
    protected function isTaskSummaryProfileEditor(?User $viewer): bool
    {
        return $viewer !== null
            && strtolower(trim((string) $viewer->email)) === strtolower(self::INCENTIVE_EDITOR_EMAIL);
    }

    /**
     * Rename a team member from the Task Summary (president@5core.com only).
     */
    public function updateUserName(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'name' => ['required', 'string', 'max:255'],
        ]);

        if (! $this->isTaskSummaryProfileEditor(Auth::user())) {
            return response()->json([
                'success' => false,
                'message' => 'Only '.self::INCENTIVE_EDITOR_EMAIL.' can change names.',
            ], 403);
        }

        $name = trim(preg_replace('/\s+/', ' ', (string) $validated['name']));
        if ($name === '') {
            return response()->json(['success' => false, 'message' => 'Name cannot be empty.'], 422);
        }

        $user = User::findOrFail($validated['user_id']);
        $user->name = $name;
        $user->save();

        return response()->json([
            'success' => true,
            'user' => ['id' => $user->id, 'name' => $user->name],
        ]);
    }

    /**
     * Can $viewer mutate per-user data for $target?
     *
     * Rules (matches the "manager can only manage juniors or execs"
     * business rule from the Task Summary):
     *  - Admin / Director / Shobha → yes.
     *  - $viewer === $target        → yes (own row).
     *  - Manager → yes if target is their junior (manager_juniors pivot)
     *                  OR target's org_level is Exec or empty.
     *  - Anyone else → no.
     */
    protected function canManageRow(?User $viewer, User $target): bool
    {
        if (! $viewer) {
            return false;
        }
        if ($this->canEditOrgTags($viewer)) {
            return true;
        }
        if ((int) $viewer->id === (int) $target->id) {
            return true;
        }
        if (strtolower((string) ($viewer->org_level ?? '')) === 'mgr') {
            $targetLevel = strtolower((string) ($target->org_level ?? ''));
            if ($targetLevel === 'exec' || $targetLevel === '') {
                return true;
            }
            return ManagerJunior::where('manager_user_id', $viewer->id)
                ->where('junior_user_id', $target->id)
                ->exists();
        }
        return false;
    }

    /**
     * Can $viewer set $target's org_level to $newLevel? See updateUserOrgLevel
     * for the permission matrix.
     */
    protected function canChangeOrgLevelOf(?User $viewer, User $target, ?string $newLevel): bool
    {
        if (! $viewer) {
            return false;
        }
        if ($this->canEditOrgTags($viewer)) {
            return true;
        }

        $viewerLevel = strtolower((string) ($viewer->org_level ?? ''));
        if ($viewerLevel === 'mgr') {
            // Row gating: must be either an Exec/no-role OR an assigned junior.
            if (! $this->canManageRow($viewer, $target)) {
                return false;
            }
            // Value gating: managers can only set the new value to Exec / empty.
            $newLevelL = strtolower((string) ($newLevel ?? ''));
            return $newLevelL === 'exec' || $newLevelL === '';
        }

        return false;
    }

    /** Human-friendly reason returned to the UI when a role change is denied. */
    protected function orgLevelDenialReason(?User $viewer, User $target, ?string $newLevel): string
    {
        if (! $viewer) {
            return 'Sign in to change roles.';
        }
        $viewerLevel = strtolower((string) ($viewer->org_level ?? ''));
        if ($viewerLevel === 'mgr') {
            if (! $this->canManageRow($viewer, $target)) {
                return 'Managers can only change roles for their tagged juniors or Executives. Ask a Director to change '
                    . ($target->name ?? 'this user') . '.';
            }
            $newLevelL = strtolower((string) ($newLevel ?? ''));
            if (! ($newLevelL === 'exec' || $newLevelL === '')) {
                return 'Managers can only assign the Executive level. Ask a Director to promote '
                    . ($target->name ?? 'this user') . '.';
            }
        }
        return 'You are not allowed to change this user\'s role.';
    }

    /**
     * ---------------------------------------------------------------------
     * KPI Badges — pool + per-user awards
     * ---------------------------------------------------------------------
     *
     * Powers the Task Summary "KPI" column magnifier. Returns the badges
     * currently tagged on the target user + the full available pool so the
     * modal can render both lists.
     *
     * Permissions:
     *  - Viewing is allowed to anyone who can see the row (already gated
     *    by getTaskSummaryVisibleUserIds()).
     *  - Awarding / removing is gated by canManageRow() — admin / director /
     *    shobha can do it for anyone; manager only for juniors and execs.
     *  - Creating / deleting badge types in the pool is gated by
     *    canEditOrgTags() (admin / director / shobha only).
     */
    public function getUserBadges(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
        ]);

        $viewer = Auth::user();
        $visible = $this->getTaskSummaryVisibleUserIds($viewer);
        if ($visible !== null && ! in_array((int) $validated['user_id'], $visible, true)) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have access to this user.',
            ], 403);
        }

        $user = User::find($validated['user_id']);
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'User not found.'], 404);
        }

        $awards = UserBadge::query()
            ->where('user_id', $user->id)
            ->with(['badge', 'awardedBy:id,name'])
            ->orderByDesc('awarded_at')
            ->get();

        $pool = Badge::query()->orderBy('name')->get();
        $assignedIds = $awards->pluck('badge_id')->all();
        $availablePool = $pool->reject(fn ($b) => in_array($b->id, $assignedIds, true))->values();

        return response()->json([
            'success' => true,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'designation' => $user->designation,
            ],
            'can_award' => $this->canManageRow($viewer, $user),
            'can_manage_pool' => $this->canEditOrgTags($viewer),
            'awards' => $awards->map(function (UserBadge $a) {
                $b = $a->badge;
                return [
                    'award_id' => $a->id,
                    'badge_id' => $a->badge_id,
                    'name' => $b ? $b->name : '—',
                    'icon' => $b ? $b->icon : 'ri-medal-line',
                    'color' => $b ? $b->color : '#0d9488',
                    'description' => $b ? $b->description : null,
                    'note' => $a->note,
                    'awarded_at' => $a->awarded_at ? $a->awarded_at->toDateTimeString() : null,
                    'awarded_by' => optional($a->awardedBy)->name,
                ];
            })->values(),
            'available' => $availablePool->map(function (Badge $b) {
                return [
                    'id' => $b->id,
                    'name' => $b->name,
                    'icon' => $b->icon,
                    'color' => $b->color,
                    'description' => $b->description,
                ];
            })->values(),
        ]);
    }

    /** Tag an existing badge on a user (idempotent). */
    public function awardUserBadge(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'badge_id' => 'required|integer|exists:badges,id',
            'note' => 'nullable|string|max:500',
        ]);

        $viewer = Auth::user();
        $target = User::find($validated['user_id']);
        if (! $this->canManageRow($viewer, $target)) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have permission to award badges to this user.',
            ], 403);
        }

        $award = UserBadge::firstOrCreate(
            [
                'user_id' => $validated['user_id'],
                'badge_id' => $validated['badge_id'],
            ],
            [
                'note' => $validated['note'] ?? null,
                'awarded_by_user_id' => optional($viewer)->id,
                'awarded_at' => now(),
            ]
        );

        // If it already existed, refresh the note if a new one was provided.
        if (! $award->wasRecentlyCreated && array_key_exists('note', $validated)) {
            $award->note = $validated['note'];
            $award->save();
        }

        $badge = Badge::find($validated['badge_id']);
        return response()->json([
            'success' => true,
            'award' => [
                'award_id' => $award->id,
                'badge_id' => $award->badge_id,
                'name' => $badge ? $badge->name : '—',
                'icon' => $badge ? $badge->icon : 'ri-medal-line',
                'color' => $badge ? $badge->color : '#0d9488',
                'description' => $badge ? $badge->description : null,
                'note' => $award->note,
                'awarded_at' => $award->awarded_at ? $award->awarded_at->toDateTimeString() : null,
                'awarded_by' => optional($viewer)->name,
            ],
        ]);
    }

    /** Remove a badge from a user. */
    public function removeUserBadge(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'badge_id' => 'required|integer|exists:badges,id',
        ]);

        $viewer = Auth::user();
        $target = User::find($validated['user_id']);
        if (! $this->canManageRow($viewer, $target)) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have permission to remove badges from this user.',
            ], 403);
        }

        UserBadge::where('user_id', $validated['user_id'])
            ->where('badge_id', $validated['badge_id'])
            ->delete();

        return response()->json(['success' => true]);
    }

    /** Create a new badge in the pool (admin / director / shobha only). */
    public function createBadge(Request $request): JsonResponse
    {
        $viewer = Auth::user();
        if (! $this->canEditOrgTags($viewer)) {
            return response()->json([
                'success' => false,
                'message' => 'Only Directors / admins can create new badges.',
            ], 403);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:80|unique:badges,name',
            'icon' => 'nullable|string|max:60',
            'color' => 'nullable|string|max:16',
            'description' => 'nullable|string|max:500',
        ]);

        $b = Badge::create([
            'name' => trim($validated['name']),
            'icon' => ! empty($validated['icon']) ? trim($validated['icon']) : 'ri-medal-line',
            'color' => ! empty($validated['color']) ? trim($validated['color']) : '#0d9488',
            'description' => isset($validated['description']) ? trim($validated['description']) : null,
            'created_by' => optional($viewer)->id,
        ]);

        return response()->json([
            'success' => true,
            'badge' => [
                'id' => $b->id,
                'name' => $b->name,
                'icon' => $b->icon,
                'color' => $b->color,
                'description' => $b->description,
            ],
        ]);
    }

    /** Delete a badge from the pool (cascades all awards). Director-only. */
    public function deleteBadge(int $id): JsonResponse
    {
        $viewer = Auth::user();
        if (! $this->canEditOrgTags($viewer)) {
            return response()->json([
                'success' => false,
                'message' => 'Only Directors / admins can delete badges.',
            ], 403);
        }
        $b = Badge::findOrFail($id);
        $b->delete();
        return response()->json(['success' => true]);
    }

    /**
     * Task Summary KPI column — assigned page badges + catalog from badges_data.
     */
    public function getUserKpis(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
        ]);

        $viewer = Auth::user();
        $visible = $this->getTaskSummaryVisibleUserIds($viewer);
        if ($visible !== null && ! in_array((int) $validated['user_id'], $visible, true)) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have access to this user.',
            ], 403);
        }

        $user = User::find($validated['user_id']);
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'User not found.'], 404);
        }

        $record = TeamMemberKpi::forUser($user);
        $assigned = BadgeDataCatalog::resolveAssignments($record);
        $assignedKeys = array_column($assigned, 'key');
        $available = array_values(array_filter(
            BadgeDataCatalog::allCatalogOptions(),
            fn (array $option) => ! in_array($option['key'], $assignedKeys, true)
        ));

        return response()->json([
            'success' => true,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'designation' => $user->designation,
            ],
            'can_manage' => $this->canManageRow($viewer, $user),
            'assigned' => $assigned,
            'available' => $available,
            'max' => 5,
        ]);
    }

    /** Add a badges_data metric to a team member's KPI list (max 5). */
    public function addUserKpi(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'key' => 'required|string|max:120',
        ]);

        $viewer = Auth::user();
        $target = User::find($validated['user_id']);
        if (! $target || ! $this->canManageRow($viewer, $target)) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have permission to edit KPIs for this user.',
            ], 403);
        }

        if (! BadgeDataCatalog::isValidCatalogKey($validated['key'])) {
            return response()->json([
                'success' => false,
                'message' => 'That badge is not available in badges_data.',
            ], 422);
        }

        $record = TeamMemberKpi::forUser($target);
        if (in_array($validated['key'], $record->assignedKeys(), true)) {
            return response()->json([
                'success' => false,
                'message' => 'That badge is already assigned.',
            ], 422);
        }

        $slot = $record->nextFreeSlot();
        if (! $slot) {
            return response()->json([
                'success' => false,
                'message' => 'Maximum of 5 KPI badges per user.',
            ], 422);
        }

        $parsed = BadgeDataCatalog::parseKey($validated['key']);
        $record->{"kpi_{$slot}_value"} = $validated['key'];
        $record->{"kpi_{$slot}_label"} = BadgeDataCatalog::labelFor($parsed['page'], $parsed['field']);
        $record->email = $target->email;
        $record->save();

        $item = collect(BadgeDataCatalog::resolveAssignments($record))
            ->firstWhere('slot', $slot);

        return response()->json([
            'success' => true,
            'assigned' => BadgeDataCatalog::resolveAssignments($record),
            'item' => $item,
        ]);
    }

    /** Remove one KPI slot from a team member. */
    public function removeUserKpi(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'slot' => 'required|integer|min:1|max:5',
        ]);

        $viewer = Auth::user();
        $target = User::find($validated['user_id']);
        if (! $target || ! $this->canManageRow($viewer, $target)) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have permission to edit KPIs for this user.',
            ], 403);
        }

        $record = TeamMemberKpi::forUser($target);
        if (! BadgeDataCatalog::parseKey($record->{"kpi_{$validated['slot']}_value"})) {
            return response()->json([
                'success' => false,
                'message' => 'That KPI slot is empty.',
            ], 422);
        }

        $record->clearSlot((int) $validated['slot']);
        $record->save();

        return response()->json([
            'success' => true,
            'assigned' => BadgeDataCatalog::resolveAssignments($record),
        ]);
    }

    /**
     * Seed a user's KPI badges with AI, using their designation the same way
     * R&R is seeded. Picks up to 5 catalog metrics. force=true replaces the
     * current set.
     */
    public function generateUserKpis(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'force' => 'nullable|boolean',
        ]);

        $viewer = Auth::user();
        $target = User::find($validated['user_id']);
        if (! $target || ! $this->canManageRow($viewer, $target)) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have permission to edit KPIs for this user.',
            ], 403);
        }

        $designation = trim((string) ($target->designation ?? ''));
        if ($designation === '') {
            return response()->json([
                'success' => false,
                'message' => 'Set a designation on this user before generating KPIs.',
            ], 422);
        }

        $record = TeamMemberKpi::forUser($target);
        $force = (bool) ($validated['force'] ?? false);
        $already = BadgeDataCatalog::resolveAssignments($record);
        if ($already !== [] && ! $force) {
            return response()->json([
                'success' => true,
                'created' => 0,
                'assigned' => $already,
                'message' => 'KPIs already exist for this user.',
            ]);
        }

        $catalog = BadgeDataCatalog::allCatalogOptions();
        if ($catalog === []) {
            return response()->json([
                'success' => false,
                'message' => 'No KPI badges are available to assign yet.',
            ], 422);
        }

        $keys = $this->suggestKpiKeysViaAi($designation, $catalog, [], '', 5);
        if ($keys === []) {
            return response()->json([
                'success' => false,
                'message' => 'AI could not choose KPI badges. Try again.',
            ], 502);
        }

        if ($force) {
            for ($slot = 1; $slot <= 5; $slot++) {
                $record->clearSlot($slot);
            }
        }

        $created = $this->assignKpiKeys($record, $target, $keys);

        return response()->json([
            'success' => true,
            'created' => $created,
            'assigned' => BadgeDataCatalog::resolveAssignments($record->fresh() ?? $record),
        ]);
    }

    /**
     * Ask AI for one more KPI badge for this user, based on designation and
     * the badges already assigned. Optional hint refines the suggestion.
     */
    public function suggestUserKpi(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'hint' => 'nullable|string|max:500',
        ]);

        $viewer = Auth::user();
        $target = User::find($validated['user_id']);
        if (! $target || ! $this->canManageRow($viewer, $target)) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have permission to edit KPIs for this user.',
            ], 403);
        }

        $designation = trim((string) ($target->designation ?? ''));
        if ($designation === '') {
            return response()->json([
                'success' => false,
                'message' => 'Set a designation on this user before asking AI for a KPI.',
            ], 422);
        }

        $record = TeamMemberKpi::forUser($target);
        if ($record->nextFreeSlot() === null) {
            return response()->json([
                'success' => false,
                'message' => 'Maximum of 5 KPI badges per user.',
            ], 422);
        }

        $catalog = BadgeDataCatalog::allCatalogOptions();
        $assignedKeys = $record->assignedKeys();
        $hint = trim((string) ($validated['hint'] ?? ''));
        $keys = $this->suggestKpiKeysViaAi($designation, $catalog, $assignedKeys, $hint, 1);
        if ($keys === []) {
            return response()->json([
                'success' => false,
                'message' => 'AI could not suggest a new KPI. Try again or add one with +.',
            ], 502);
        }

        $created = $this->assignKpiKeys($record, $target, $keys);
        if ($created === 0) {
            return response()->json([
                'success' => false,
                'message' => 'AI suggested a badge that is already assigned.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'assigned' => BadgeDataCatalog::resolveAssignments($record->fresh() ?? $record),
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $catalog
     * @param  list<string>  $excludeKeys
     * @return list<string>
     */
    protected function suggestKpiKeysViaAi(string $designation, array $catalog, array $excludeKeys, string $hint, int $limit): array
    {
        $exclude = array_flip($excludeKeys);
        $lines = [];
        foreach ($catalog as $option) {
            $key = (string) ($option['key'] ?? '');
            if ($key === '' || isset($exclude[$key])) {
                continue;
            }
            $label = (string) ($option['label'] ?? $key);
            $lines[] = $key.' | '.$label;
        }
        if ($lines === []) {
            return [];
        }

        $limit = max(1, min(5, $limit));
        $catalogText = implode("\n", array_slice($lines, 0, 400));
        $system = 'You assign Key Performance Index badges. Given a job designation and a catalog of existing metrics, '
            .'choose the metrics that best measure that role. Use ONLY keys from the catalog. Do not invent keys. '
            .'Return ONLY valid JSON: {"keys":["badge-key", ...]} with at most '.$limit.' keys, most important first.';
        $userMsg = "Designation: {$designation}\n\nCatalog (key | label):\n{$catalogText}";
        if ($hint !== '') {
            $userMsg .= "\n\nPrefer a metric that matches this hint:\n{$hint}";
        }
        $userMsg .= "\n\nReturn {$limit} key(s).";

        $ai = $this->callAiJson($system, $userMsg, 60, 0.3);
        if ($ai['text'] === null) {
            return [];
        }

        $decoded = json_decode($ai['text'], true);
        $raw = [];
        if (is_array($decoded)) {
            $raw = $decoded['keys'] ?? $decoded['items'] ?? [];
        }
        if (! is_array($raw)) {
            return [];
        }

        $allowed = [];
        foreach ($lines as $line) {
            $allowed[strstr($line, ' | ', true) ?: $line] = true;
        }

        $picked = [];
        foreach ($raw as $key) {
            if (is_array($key)) {
                $key = $key['key'] ?? '';
            }
            $key = trim((string) $key);
            if ($key === '' || ! isset($allowed[$key]) || isset($picked[$key])) {
                continue;
            }
            $picked[$key] = true;
            if (count($picked) >= $limit) {
                break;
            }
        }

        return array_keys($picked);
    }

    /**
     * @param  list<string>  $keys
     */
    protected function assignKpiKeys(TeamMemberKpi $record, User $user, array $keys): int
    {
        $created = 0;
        foreach ($keys as $key) {
            if (! BadgeDataCatalog::isValidCatalogKey($key)) {
                continue;
            }
            if (in_array($key, $record->assignedKeys(), true)) {
                continue;
            }
            $slot = $record->nextFreeSlot();
            if (! $slot) {
                break;
            }
            $parsed = BadgeDataCatalog::parseKey($key);
            $record->{"kpi_{$slot}_value"} = $key;
            $record->{"kpi_{$slot}_label"} = BadgeDataCatalog::labelFor($parsed['page'], $parsed['field']);
            $created++;
        }

        if ($created > 0) {
            $record->email = $user->email;
            $record->save();
        }

        return $created;
    }

    protected function canEditIncentives(?User $viewer): bool
    {
        if (! $viewer) {
            return false;
        }

        return in_array(
            strtolower((string) ($viewer->email ?? '')),
            self::INCENTIVE_EDITOR_EMAILS,
            true
        );
    }

    protected function canApproveIncentiveClaims(?User $viewer): bool
    {
        return $viewer
            && strtolower((string) ($viewer->email ?? '')) === self::INCENTIVE_EDITOR_EMAIL;
    }

    protected function canViewAllIncentives(?User $viewer): bool
    {
        if (! $viewer) {
            return false;
        }
        if ($this->canEditIncentives($viewer)) {
            return true;
        }

        return in_array(
            strtolower((string) ($viewer->email ?? '')),
            self::INCENTIVE_VIEWER_EMAILS,
            true
        );
    }

    protected function canViewUserIncentives(?User $viewer, User $target): bool
    {
        if (! $viewer) {
            return false;
        }
        if ($this->canViewAllIncentives($viewer)) {
            return true;
        }

        return (int) $viewer->id === (int) $target->id;
    }

    /** GET the signed-in user's L30 TAT for the once-a-day 1-hour login nudge. */
    public function getTatNudge(): JsonResponse
    {
        $viewer = Auth::user();
        if (! $viewer) {
            return response()->json(['success' => false, 'message' => 'Not signed in.'], 401);
        }

        $metrics = \App\Support\UserTatNudge::forUser($viewer);
        $show = \App\Support\UserTatNudge::shouldShow($metrics);

        return response()->json([
            'success' => true,
            'show' => $show,
            'user_id' => (int) $viewer->id,
            'user_name' => (string) ($viewer->name ?? ''),
            'tat_days' => $metrics['tat_l30_days'],
            'tat_count' => $metrics['tat_l30_count'],
            'tat_display' => $metrics['tat_display'],
            'tat_band' => $metrics['tat_band'],
            'wait_ms' => $show ? \App\Support\UserTatNudge::waitMs() : 0,
            'business_today' => TaskBusinessTime::today()->toDateString(),
            'messages' => $show ? \App\Support\UserTatNudge::messages() : [],
            'tasks_url' => route('tasks.index'),
        ]);
    }

    /** GET the signed-in user's overdue count for the once-a-day login nudge. */
    public function getOverdueNudge(): JsonResponse
    {
        $viewer = Auth::user();
        if (! $viewer) {
            return response()->json(['success' => false, 'message' => 'Not signed in.'], 401);
        }

        $overdue = \App\Support\UserOverdueNudge::countForNudge($viewer);
        $show = $overdue > 0;

        return response()->json([
            'success' => true,
            'show' => $show,
            'user_id' => (int) $viewer->id,
            'user_name' => (string) ($viewer->name ?? ''),
            'overdue' => $overdue,
            'business_today' => TaskBusinessTime::today()->toDateString(),
            'messages' => $show ? \App\Support\UserOverdueNudge::messages() : [],
            'tasks_url' => route('tasks.index'),
        ]);
    }

    /** Incentives page: own rows, or every team member when the viewer may see all. */
    public function incentivesPage(Request $request)
    {
        $viewer = Auth::user();
        if (! $viewer) {
            abort(403);
        }

        // Make sure rows past their cutoff are inactive before the page is built.
        try {
            IncentiveLifecycle::closeExpired();
        } catch (\Throwable $e) {
            report($e);
        }

        $canEdit = $this->canEditIncentives($viewer);
        $canViewAll = $this->canViewAllIncentives($viewer);
        $editUserId = (int) $request->query('user_id', 0);
        if ($request->old('user_id')) {
            $editUserId = (int) $request->old('user_id');
        }
        if ($editUserId > 0 && ! $canEdit) {
            $editUserId = 0;
        }

        $directory = $this->incentiveDirectory($viewer, $canViewAll);
        if ($editUserId > 0 && ! collect($directory['people'])->contains(fn ($person) => (int) $person['id'] === $editUserId)) {
            abort(404);
        }

        return view('incentives.index', [
            'people' => $directory['people'],
            'alerts' => $directory['alerts'],
            'total' => $directory['total'],
            'extendRequests' => $canEdit ? $this->pendingExtendRequestSummaries() : [],
            'canEdit' => $canEdit,
            'canApproveClaims' => $this->canApproveIncentiveClaims($viewer),
            'canViewAll' => $canViewAll,
            'editUserId' => $editUserId,
            'viewerId' => (int) $viewer->id,
            'defaultCutoff' => TaskBusinessTime::incentiveToday()->addMonth()->toDateString(),
            'businessToday' => TaskBusinessTime::incentiveToday()->toDateString(),
        ]);
    }

    /** President-only save from the incentives page. Saves only the submitted (edited/new) rows; never deletes others. */
    public function updateIncentives(Request $request)
    {
        $viewer = Auth::user();
        if (! $this->canEditIncentives($viewer)) {
            abort(403, 'Only president@5core.com or software5@5core.com can edit incentives.');
        }

        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'items' => 'nullable|array|max:25',
            'items.*.id' => 'nullable|integer',
            'items.*.title' => 'nullable|string|max:200',
            'items.*.body' => 'nullable|string|max:5000',
            'items.*.additional_condition' => 'nullable|string|max:5000',
            'items.*.amount' => 'nullable|numeric|min:0',
            'items.*.is_active' => 'nullable|boolean',
            'items.*.is_achieved' => 'nullable|boolean',
        ]);

        $userId = (int) $validated['user_id'];
        $nextOrder = (int) UserIncentive::query()->where('user_id', $userId)->max('sort_order');

        // The form only submits rows that were unlocked (edited) or newly added.
        // Existing rows keep their position; new rows go to the end.
        $items = [];
        foreach ($validated['items'] ?? [] as $index => $item) {
            $title = trim((string) ($item['title'] ?? ''));
            if ($title === '') {
                continue;
            }
            $item['title'] = $title;
            if (empty($item['id'])) {
                $item['sort_order'] = ++$nextOrder;
            } else {
                $existingOrder = UserIncentive::query()
                    ->where('user_id', $userId)
                    ->where('id', (int) $item['id'])
                    ->value('sort_order');
                $item['sort_order'] = (int) $existingOrder;
            }
            $rawActive = $item['is_active'] ?? true;
            $active = filter_var($rawActive, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            $item['is_active'] = $active === null ? true : $active;
            $items[] = $item;
        }

        $this->replaceUserIncentiveItems($userId, $items, $viewer, false);

        return redirect()
            ->route('incentives.index')
            ->withFragment('inc-user-'.$userId)
            ->with('success', 'Incentives saved.');
    }

    /**
     * One-time Task Manager task for president@5core.com whenever an incentive approval request
     * (extend / end / help / claim) is created. Never duplicated for the same request.
     */
    protected function createIncentiveApprovalTask(UserIncentiveExtendRequest $request, UserIncentive $row, ?User $requester): void
    {
        try {
            $marker = 'incentive_approval_'.$request->id;
            if (Task::withTrashed()->where('link8', $marker)->exists()) {
                return;
            }

            $president = 'president@5core.com';
            $owner = User::query()->find($row->user_id);
            $type = (string) ($request->request_type ?: UserIncentiveExtendRequest::TYPE_EXTEND);
            $typeLabel = match ($type) {
                UserIncentiveExtendRequest::TYPE_END => 'End incentive',
                UserIncentiveExtendRequest::TYPE_HELP => 'Need help',
                UserIncentiveExtendRequest::TYPE_CLAIM => 'Claim incentive',
                default => 'Extend cutoff date',
            };

            $lines = [
                'Request: '.$typeLabel.'.',
                'For: '.($owner->name ?? ('User #'.$row->user_id)).'.',
                'Target: '.(trim((string) $row->title) !== '' ? trim((string) $row->title) : '—').'.',
            ];
            if (is_numeric($row->amount)) {
                $lines[] = 'Incentive: ₹'.number_format((float) $row->amount).'.';
            }
            if ($type === UserIncentiveExtendRequest::TYPE_EXTEND && $request->requested_cutoff) {
                $lines[] = 'Requested cutoff: '.$request->requested_cutoff.'.';
            }
            if (trim((string) $request->reason) !== '' && $type !== UserIncentiveExtendRequest::TYPE_CLAIM) {
                $lines[] = 'Reason: '.trim((string) $request->reason);
            }
            if ($type === UserIncentiveExtendRequest::TYPE_CLAIM) {
                if ($request->claim_amount !== null) {
                    $lines[] = 'Claiming: ₹'.number_format((float) $request->claim_amount).((float) $request->claim_amount < (float) $row->amount ? ' (partial).' : ' (full).');
                }
                if (trim((string) $request->claim_note) !== '') {
                    $lines[] = 'Note: '.trim((string) $request->claim_note);
                }
            }
            if ($requester) {
                $lines[] = 'Requested by: '.$requester->name.'.';
            }

            $now = now();
            $due = $now->copy()->addDays(2);
            $data = [
                'title' => 'Need Incentive Approval',
                'description' => implode(' ', $lines),
                'group' => 'Incentives',
                'priority' => 'High',
                'assignor' => trim((string) optional($requester)->email) ?: $president,
                'assign_to' => $president,
                'status' => 'Todo',
                'eta_time' => 10,
                'start_date' => $now,
                'completion_date' => $due,
                'due_date' => $due,
                'completion_day' => 0,
                'etc_done' => 0,
                'is_missed' => 0,
                'is_missed_track' => 0,
                'workspace' => 0,
                'order' => 0,
                'task_id' => '',
                'link1' => route('incentives.index').'#inc-user-'.$row->user_id,
                'link2' => '',
                'link3' => '',
                'link4' => '',
                'link5' => '',
                'link6' => '',
                'link7' => '',
                'link8' => $marker,
                'link9' => '',
                'is_data_from' => 0,
                'is_automate_task' => 0,
                'task_type' => 'manual',
                'rework_reason' => '',
                'delete_rating' => 0,
                'delete_feedback' => '',
                'split_tasks' => 0,
            ];
            if (Schema::hasColumn('tasks', 'is_corrective_action')) {
                $data['is_corrective_action'] = 0;
            }

            $task = Task::create($data);

            try {
                $this->taskWhatsApp->notifyNewTaskAssigned($task);
            } catch (\Throwable $e) {
                \Log::warning('Incentive approval task WhatsApp failed', ['task_id' => $task->id, 'error' => $e->getMessage()]);
            }
        } catch (\Throwable $e) {
            \Log::error('Failed to create Need Incentive Approval task', [
                'request_id' => $request->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Editor-only: move the selected incentive rows from one user to the next.
     * With "fresh" the next user starts new: achievement/claim state and request history are reset
     * and the cutoff moves to the end of next month.
     */
    public function transferIncentives(Request $request)
    {
        $viewer = Auth::user();
        if (! $this->canEditIncentives($viewer)) {
            abort(403, 'Only president@5core.com or software5@5core.com can transfer incentives.');
        }

        $validated = $request->validate([
            'from_user_id' => 'required|integer|exists:users,id',
            'to_user_id' => 'required|integer|exists:users,id|different:from_user_id',
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ], [
            'ids.required' => 'Select at least one incentive to transfer.',
            'to_user_id.different' => 'Choose a different user to transfer to.',
        ]);

        $fromId = (int) $validated['from_user_id'];
        $toId = (int) $validated['to_user_id'];
        $fresh = $request->boolean('fresh');
        $ids = $this->uniquePositiveIds($validated['ids']);

        $rows = UserIncentive::query()
            ->where('user_id', $fromId)
            ->whereIn('id', $ids)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
        if ($rows->isEmpty()) {
            return redirect()
                ->back()
                ->withErrors(['ids' => 'Those incentives were not found for this user.']);
        }

        $freshCutoff = TaskBusinessTime::incentiveToday()->addMonth()->endOfMonth()->toDateString();
        $hasReq = Schema::hasTable('user_incentive_extend_requests');
        $nextOrder = (int) UserIncentive::query()->where('user_id', $toId)->max('sort_order');

        DB::transaction(function () use ($rows, $toId, $fresh, $freshCutoff, $hasReq, &$nextOrder, $viewer) {
            foreach ($rows as $row) {
                $payload = [
                    'user_id' => $toId,
                    'sort_order' => ++$nextOrder,
                    'updated_by_user_id' => optional($viewer)->id,
                ];
                if ($fresh) {
                    $payload['is_active'] = true;
                    if (Schema::hasColumn('user_incentives', 'additional_condition')) {
                        $payload['additional_condition'] = $freshCutoff;
                    }
                    foreach (['achieved_at', 'achieved_notified_at', 'closed_notified_at', 'alert_cleared_state'] as $col) {
                        if (Schema::hasColumn('user_incentives', $col)) {
                            $payload[$col] = null;
                        }
                    }
                }
                $row->update($payload);

                if ($hasReq) {
                    $reqs = UserIncentiveExtendRequest::query()->where('user_incentive_id', (int) $row->id);
                    if ($fresh) {
                        $reqs->delete();
                    } else {
                        $reqs->update(['user_id' => $toId]);
                    }
                }
            }
        });

        $this->sendIncentiveChatNotices($fromId);
        $this->sendIncentiveChatNotices($toId);
        IncentiveLifecycle::requestIncentiveIfNoneActive($fromId);

        $toName = (string) (User::query()->where('id', $toId)->value('name') ?: 'the next user');
        $count = $rows->count();

        return redirect()
            ->route('incentives.index')
            ->withFragment('inc-user-'.$toId)
            ->with('success', $count.' incentive'.($count === 1 ? '' : 's').' transferred to '.$toName.($fresh ? ' (started new).' : '.'));
    }

    /** Editor-only: permanently delete one incentive row and its extend/claim requests. */
    public function deleteIncentive(Request $request, int $id)
    {
        $viewer = Auth::user();
        if (! $this->canEditIncentives($viewer)) {
            abort(403, 'Only president@5core.com or software5@5core.com can delete incentives.');
        }

        $row = UserIncentive::query()->where('id', $id)->firstOrFail();
        $userId = (int) $row->user_id;

        if (Schema::hasTable('user_incentive_extend_requests')) {
            UserIncentiveExtendRequest::query()->where('user_incentive_id', (int) $row->id)->delete();
        }
        $wasActive = (bool) $row->is_active;
        $row->delete();
        if ($wasActive) {
            IncentiveLifecycle::requestIncentiveIfNoneActive($userId);
        }

        return redirect()
            ->route('incentives.index')
            ->withFragment('inc-user-'.$userId)
            ->with('success', 'Incentive deleted.');
    }

    /** Open an extend request. President applies it immediately; everyone else waits for approval. */
    public function extendIncentiveDate(Request $request)
    {
        $viewer = Auth::user();
        if (! $viewer) {
            abort(403);
        }
        if (! Schema::hasTable('user_incentive_extend_requests')
            || ! Schema::hasColumn('user_incentives', 'additional_condition')) {
            abort(404);
        }

        $type = (string) $request->input('request_type', UserIncentiveExtendRequest::TYPE_EXTEND);
        if (! in_array($type, [
            UserIncentiveExtendRequest::TYPE_EXTEND,
            UserIncentiveExtendRequest::TYPE_END,
            UserIncentiveExtendRequest::TYPE_HELP,
        ], true)) {
            $type = UserIncentiveExtendRequest::TYPE_EXTEND;
        }
        $isExtend = $type === UserIncentiveExtendRequest::TYPE_EXTEND;

        $validated = $request->validate([
            'id' => 'required|integer|exists:user_incentives,id',
            'additional_condition' => $isExtend ? 'required|date_format:Y-m-d' : 'nullable|date_format:Y-m-d',
            'reason' => $isExtend ? 'nullable|string|max:1000' : 'required|string|max:1000',
        ]);

        $today = TaskBusinessTime::incentiveToday()->toDateString();
        if ($isExtend && $validated['additional_condition'] < $today) {
            return redirect()
                ->back()
                ->withErrors(['additional_condition' => 'Cutoff date cannot be before today.'])
                ->withInput();
        }

        $row = UserIncentive::query()->where('id', (int) $validated['id'])->firstOrFail();
        $owner = User::query()->find($row->user_id);
        if (! $owner || ! $this->canViewUserIncentives($viewer, $owner)) {
            abort(403, 'You cannot request an extension for this incentive.');
        }

        $pending = UserIncentiveExtendRequest::query()
            ->where('user_incentive_id', (int) $row->id)
            ->where('status', UserIncentiveExtendRequest::STATUS_PENDING)
            ->first();
        if ($pending && ! $this->canEditIncentives($viewer)) {
            return redirect()
                ->back()
                ->withFragment('inc-user-'.$row->user_id)
                ->withErrors(['reason' => 'A request for this incentive is already waiting for approval.']);
        }

        $extend = $pending ?: new UserIncentiveExtendRequest;
        $payload = [
            'user_incentive_id' => (int) $row->id,
            'user_id' => (int) $row->user_id,
            'requested_by_user_id' => (int) $viewer->id,
            'current_cutoff' => trim((string) $row->additional_condition) ?: null,
            'requested_cutoff' => $isExtend ? $validated['additional_condition'] : null,
            'reason' => trim((string) ($validated['reason'] ?? '')) ?: null,
            'status' => UserIncentiveExtendRequest::STATUS_PENDING,
        ];
        if (Schema::hasColumn('user_incentive_extend_requests', 'request_type')) {
            $payload['request_type'] = $type;
        }
        $extend->fill($payload);

        // Editors apply changes to other people's incentives straight away. A request on the editor's
        // OWN incentive always goes to president@5core.com (only the president can self-approve).
        $applyDirectly = $this->canEditIncentives($viewer)
            && ((int) $row->user_id !== (int) $viewer->id || $this->canApproveIncentiveClaims($viewer));

        if ($type === UserIncentiveExtendRequest::TYPE_EXTEND && $applyDirectly) {
            $this->applyIncentiveCutoffDate($row, $validated['additional_condition'], $viewer);
            $extend->fill([
                'status' => UserIncentiveExtendRequest::STATUS_APPROVED,
                'reviewed_by_user_id' => (int) $viewer->id,
                'reviewed_at' => now(),
            ]);
            $extend->save();

            return redirect()
                ->back()
                ->withFragment('inc-user-'.$row->user_id)
                ->with('success', 'Cutoff date extended.');
        }

        if ($type === UserIncentiveExtendRequest::TYPE_END && $applyDirectly) {
            $this->endIncentive($row, $viewer);
            $extend->fill([
                'status' => UserIncentiveExtendRequest::STATUS_APPROVED,
                'reviewed_by_user_id' => (int) $viewer->id,
                'reviewed_at' => now(),
            ]);
            $extend->save();

            return redirect()
                ->back()
                ->withFragment('inc-user-'.$row->user_id)
                ->with('success', 'Incentive ended.');
        }

        $extend->save();
        $this->createIncentiveApprovalTask($extend, $row, $viewer);

        $who = $this->canEditIncentives($viewer) && (int) $row->user_id === (int) $viewer->id
            ? 'president@5core.com'
            : 'president@5core.com or software5@5core.com';
        $message = match ($type) {
            UserIncentiveExtendRequest::TYPE_END => 'Request to end sent. '.$who.' will review it.',
            UserIncentiveExtendRequest::TYPE_HELP => 'Need help request sent. '.$who.' will see it.',
            default => 'Extend request sent. '.$who.' will review it.',
        };

        return redirect()
            ->back()
            ->withFragment('inc-user-'.$row->user_id)
            ->with('success', $message);
    }

    /**
     * Any team member can request a brand-new incentive option.
     * The request is assigned as a task to president@5core.com.
     */
    public function requestNewIncentive(Request $request)
    {
        $viewer = Auth::user();
        if (! $viewer) {
            abort(403);
        }

        $validated = $request->validate([
            'new_title' => 'required|string|max:200',
            'new_amount' => 'nullable|numeric|min:0',
            'new_cutoff' => 'nullable|date_format:Y-m-d|after_or_equal:'.TaskBusinessTime::incentiveToday()->toDateString(),
            'new_reason' => 'nullable|string|max:2000',
        ], [
            'new_title.required' => 'Tell us what target the new incentive is for.',
        ]);

        $president = 'president@5core.com';
        $title = trim($validated['new_title']);
        $amount = isset($validated['new_amount']) && $validated['new_amount'] !== null ? (float) $validated['new_amount'] : null;
        $cutoff = $validated['new_cutoff'] ?? null;
        $reason = trim((string) ($validated['new_reason'] ?? ''));
        $requesterName = trim((string) ($viewer->name ?: $viewer->email));
        $link = route('incentives.index').'#inc-user-'.$viewer->id;

        $lines = [
            $requesterName.' ('.$viewer->email.') has requested a new incentive.',
            '',
            'Target: '.$title,
            'Incentive amount: '.($amount !== null ? '₹'.number_format($amount) : 'Not specified'),
            'Cutoff date: '.($cutoff ?: 'Not specified'),
            'Reason / details: '.($reason !== '' ? $reason : '—'),
            '',
            'Review and add the incentive here: '.$link,
        ];

        // Assign the request to the president as a Task Manager task.
        $taskCreated = false;
        try {
            $now = now();
            $due = $now->copy()->addDays(2);
            $data = [
                'title' => 'New Incentive Request',
                'description' => implode(' ', array_filter(array_map('trim', $lines))),
                'group' => 'Incentives',
                'priority' => 'High',
                'assignor' => trim((string) $viewer->email) ?: $president,
                'assign_to' => $president,
                'status' => 'Todo',
                'eta_time' => 10,
                'start_date' => $now,
                'completion_date' => $due,
                'due_date' => $due,
                'completion_day' => 0,
                'etc_done' => 0,
                'is_missed' => 0,
                'is_missed_track' => 0,
                'workspace' => 0,
                'order' => 0,
                'task_id' => '',
                'link1' => $link,
                'link2' => '',
                'link3' => '',
                'link4' => '',
                'link5' => '',
                'link6' => '',
                'link7' => '',
                'link8' => 'incentive_new_request_'.$viewer->id.'_'.$now->format('YmdHis'),
                'link9' => '',
                'is_data_from' => 0,
                'is_automate_task' => 0,
                'task_type' => 'manual',
                'rework_reason' => '',
                'delete_rating' => 0,
                'delete_feedback' => '',
                'split_tasks' => 0,
            ];
            if (Schema::hasColumn('tasks', 'is_corrective_action')) {
                $data['is_corrective_action'] = 0;
            }
            $task = Task::create($data);
            $taskCreated = true;

            try {
                $this->taskWhatsApp->notifyNewTaskAssigned($task);
            } catch (\Throwable $e) {
                \Log::warning('New incentive request task WhatsApp failed', ['task_id' => $task->id, 'error' => $e->getMessage()]);
            }
        } catch (\Throwable $e) {
            \Log::error('Failed to create new incentive request task', ['user_id' => $viewer->id, 'error' => $e->getMessage()]);
        }

        if (! $taskCreated) {
            return redirect()
                ->back()
                ->withInput()
                ->withErrors(['new_title' => 'Could not send your request right now. Please try again.']);
        }

        return redirect()
            ->route('incentives.index')
            ->withFragment('inc-user-'.$viewer->id)
            ->with('success', 'Your new incentive request was sent to '.$president.'.');
    }

    /** The incentive owner asks president@5core.com to pay this incentive on the salary sheet. */
    public function claimIncentive(Request $request)
    {
        $viewer = Auth::user();
        if (! $viewer) {
            abort(403);
        }
        if (! Schema::hasTable('user_incentive_extend_requests') || ! Schema::hasColumn('user_incentive_extend_requests', 'request_type')) {
            return redirect()
                ->back()
                ->withErrors(['id' => 'Claim requests need a database update. Run php artisan migrate.']);
        }

        $validated = $request->validate([
            'id' => 'required|integer|exists:user_incentives,id',
            'claim_type' => 'nullable|in:full,partial',
            'claim_amount' => 'nullable|numeric|min:0.01',
            'claim_note' => 'nullable|string|max:1000',
        ]);

        $row = UserIncentive::query()->where('id', (int) $validated['id'])->firstOrFail();
        if ((int) $row->user_id !== (int) $viewer->id) {
            abort(403, 'You can only claim your own incentive.');
        }
        if (! $row->is_active || (float) $row->amount <= 0) {
            return redirect()
                ->back()
                ->withFragment('inc-user-'.$row->user_id)
                ->withErrors(['id' => 'This incentive cannot be claimed.']);
        }
        if ($this->incentiveClaimExists((int) $row->id, UserIncentiveExtendRequest::STATUS_APPROVED)) {
            return redirect()
                ->back()
                ->withFragment('inc-user-'.$row->user_id)
                ->withErrors(['id' => 'This incentive is already claimed.']);
        }
        if ($this->incentiveClaimExists((int) $row->id, UserIncentiveExtendRequest::STATUS_PENDING)) {
            return redirect()
                ->back()
                ->withFragment('inc-user-'.$row->user_id)
                ->withErrors(['id' => 'A claim is already waiting for president@5core.com.']);
        }

        $fullAmount = round((float) $row->amount, 2);
        $claimType = ($validated['claim_type'] ?? 'full') === 'partial' ? 'partial' : 'full';
        $claimAmount = $fullAmount;
        if ($claimType === 'partial') {
            $entered = isset($validated['claim_amount']) ? round((float) $validated['claim_amount'], 2) : 0.0;
            if ($entered <= 0) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'claim_amount' => 'Enter the amount you want to claim.',
                ]);
            }
            if ($entered > $fullAmount) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'claim_amount' => 'You cannot claim more than ₹'.number_format($fullAmount, 0).'.',
                ]);
            }
            $claimAmount = $entered;
        }
        $claimNote = trim((string) ($validated['claim_note'] ?? ''));

        $claim = new UserIncentiveExtendRequest;
        $payload = [
            'user_incentive_id' => (int) $row->id,
            'user_id' => (int) $row->user_id,
            'requested_by_user_id' => (int) $viewer->id,
            'current_cutoff' => trim((string) $row->additional_condition) ?: null,
            'requested_cutoff' => null,
            'reason' => 'Claim incentive',
            'status' => UserIncentiveExtendRequest::STATUS_PENDING,
        ];
        if (Schema::hasColumn('user_incentive_extend_requests', 'claim_amount')) {
            $payload['claim_amount'] = $claimAmount;
            $payload['claim_note'] = $claimNote !== '' ? $claimNote : null;
        }
        if (Schema::hasColumn('user_incentive_extend_requests', 'request_type')) {
            $payload['request_type'] = UserIncentiveExtendRequest::TYPE_CLAIM;
        }
        $claim->fill($payload);
        $claim->save();
        $this->createIncentiveApprovalTask($claim, $row, $viewer);

        return redirect()
            ->back()
            ->withFragment('inc-user-'.$row->user_id)
            ->with('success', 'Claim sent to president@5core.com.');
    }

    /** President-only: approve or deny a pending cutoff extend request. */
    public function reviewIncentiveExtend(Request $request)
    {
        $viewer = Auth::user();
        if (! $this->canEditIncentives($viewer)) {
            abort(403, 'Only president@5core.com or software5@5core.com can approve extend requests.');
        }
        if (! Schema::hasTable('user_incentive_extend_requests')) {
            abort(404);
        }

        $validated = $request->validate([
            'id' => 'required|integer|exists:user_incentive_extend_requests,id',
            'decision' => 'required|in:approve,deny',
            'review_note' => 'nullable|string|max:1000',
            'retry_cutoff' => 'nullable|boolean',
            'retry_cutoff_date' => 'nullable|date',
            'approve_amount' => 'nullable|numeric|min:0',
        ]);

        $extend = UserIncentiveExtendRequest::query()->where('id', (int) $validated['id'])->firstOrFail();
        $type = (string) ($extend->request_type ?: UserIncentiveExtendRequest::TYPE_EXTEND);
        if ($type === UserIncentiveExtendRequest::TYPE_CLAIM && ! $this->canApproveIncentiveClaims($viewer)) {
            abort(403, 'Only president@5core.com can approve claim requests.');
        }
        if (! $extend->isPending()) {
            return redirect()
                ->back()
                ->withFragment('inc-user-'.$extend->user_id)
                ->withErrors(['decision' => 'This extend request was already reviewed.']);
        }
        if ((int) $extend->user_id === (int) $viewer->id && ! $this->canApproveIncentiveClaims($viewer)) {
            return redirect()
                ->back()
                ->withFragment('inc-user-'.$extend->user_id)
                ->withErrors(['decision' => 'You cannot approve your own request. president@5core.com will review it.']);
        }

        $note = trim((string) ($validated['review_note'] ?? ''));
        $retry = $request->boolean('retry_cutoff');
        $retryDate = trim((string) ($validated['retry_cutoff_date'] ?? ''));
        if ($type === UserIncentiveExtendRequest::TYPE_CLAIM && $validated['decision'] === 'deny' && $note === '') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'review_note' => 'Add a reason for the denial.',
            ]);
        }
        if ($retry) {
            $today = TaskBusinessTime::incentiveToday()->toDateString();
            if ($retryDate === '' || $retryDate < $today) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'retry_cutoff_date' => 'Choose a new cutoff date from today onward.',
                ]);
            }
        }

        $extend->fill([
            'reviewed_by_user_id' => (int) $viewer->id,
            'reviewed_at' => now(),
            'review_note' => $note !== '' ? $note : null,
        ]);

        if ($validated['decision'] === 'approve') {
            $row = UserIncentive::query()->where('id', (int) $extend->user_incentive_id)->first();
            if (! $row) {
                return redirect()
                    ->back()
                    ->withErrors(['decision' => 'That incentive is no longer available.']);
            }
            if ($type === UserIncentiveExtendRequest::TYPE_CLAIM) {
                // The reviewer can adjust the amount; default to the incentive's own amount.
                $approveAmount = isset($validated['approve_amount']) && $validated['approve_amount'] !== ''
                    ? round((float) $validated['approve_amount'], 2)
                    : round((float) $row->amount, 2);
                $monthLabel = $this->addClaimedIncentiveToSalary($row, $viewer, $approveAmount);
                $success = 'Claim approved. ₹'.number_format($approveAmount, 0).' added to the '.$monthLabel.' salary incentive.';
                if ($retry) {
                    // The president explicitly gave this incentive another round, so it stays active.
                    $this->applyIncentiveCutoffDate($row, $retryDate, $viewer);
                    $success .= ' Cutoff moved to '.\Carbon\Carbon::parse($retryDate)->format('j M Y').'.';
                } else {
                    // Paid (fully or partially) -> no longer an active incentive.
                    IncentiveLifecycle::markPaid($row, $approveAmount);
                    $success .= ' Incentive is now inactive.';
                }
                // Congratulate the person on the announcement board and in chat.
                IncentiveLifecycle::announceApproved($row, $viewer);
                IncentiveChatNotices::notifyClaimApproved($row, $approveAmount, $monthLabel);
            } elseif ($type === UserIncentiveExtendRequest::TYPE_END) {
                $this->endIncentive($row, $viewer);
                $success = 'Request to end approved.';
            } elseif ($type === UserIncentiveExtendRequest::TYPE_HELP) {
                $success = 'Need help request acknowledged.';
            } else {
                $cutoff = $extend->requested_cutoff?->toDateString() ?: (string) $extend->getRawOriginal('requested_cutoff');
                $this->applyIncentiveCutoffDate($row, $cutoff, $viewer);
                $success = 'Extend request approved.';
            }
            $extend->status = UserIncentiveExtendRequest::STATUS_APPROVED;
            $extend->save();

            return redirect()
                ->back()
                ->withFragment('inc-user-'.$row->user_id)
                ->with('success', $success);
        }

        $extend->status = UserIncentiveExtendRequest::STATUS_DENIED;
        $extend->save();

        $denied = match ($type) {
            UserIncentiveExtendRequest::TYPE_CLAIM => 'Claim denied.'.($note !== '' ? ' Reason: '.$note : ''),
            UserIncentiveExtendRequest::TYPE_END => 'Request to end denied.',
            UserIncentiveExtendRequest::TYPE_HELP => 'Need help request denied.',
            default => 'Extend request denied.',
        };
        if ($retry) {
            $row = UserIncentive::query()->where('id', (int) $extend->user_incentive_id)->first();
            if ($row) {
                $this->applyIncentiveCutoffDate($row, $retryDate, $viewer);
                $denied .= ' New cutoff is '.\Carbon\Carbon::parse($retryDate)->format('j M Y').'.';
            }
        }

        return redirect()
            ->back()
            ->withFragment('inc-user-'.$extend->user_id)
            ->with('success', $denied);
    }

    protected function addClaimedIncentiveToSalary(UserIncentive $incentive, User $viewer, ?float $approvedAmount = null): string
    {
        $amount = round($approvedAmount ?? (float) $incentive->amount, 2);
        if ($amount <= 0) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'decision' => 'This incentive has no amount to add to salary.',
            ]);
        }
        if (! Schema::hasTable('payroll_months') || ! Schema::hasTable('payroll_employee_salaries')) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'decision' => 'The salary sheet is not available yet.',
            ]);
        }

        $payroll = app(PayrollService::class);
        $label = $payroll->defaultMonthLabel();
        $month = PayrollMonth::query()->where('month_label', $label)->first();
        if (! $month) {
            $month = PayrollMonth::query()->orderByDesc('period_end')->orderByDesc('id')->first();
        }
        if (! $month) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'decision' => 'No salary month exists yet. Open the salary page and create the sheet first.',
            ]);
        }

        $employee = User::query()->find((int) $incentive->user_id);
        if (! $employee) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'decision' => 'That team member is no longer available.',
            ]);
        }

        $salary = $payroll->createZeroHourRow($month, $employee);
        if (! $salary) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'decision' => 'Could not add this person to the salary sheet.',
            ]);
        }

        $salary->incentive = round((float) $salary->incentive + $amount, 2);
        $salary->edited_by = $viewer->name;
        $salary->edited_at = now();
        $salary->save();
        $payroll->recalculateMonth($month);

        return (string) $month->month_label;
    }

    protected function incentiveClaimExists(int $incentiveId, string $status): bool
    {
        if (! Schema::hasTable('user_incentive_extend_requests') || ! Schema::hasColumn('user_incentive_extend_requests', 'request_type')) {
            return false;
        }

        return UserIncentiveExtendRequest::query()
            ->where('user_incentive_id', $incentiveId)
            ->where('request_type', UserIncentiveExtendRequest::TYPE_CLAIM)
            ->where('status', $status)
            ->exists();
    }

    /**
     * Active team members and their incentive rows for the incentives page.
     *
     * @return array{people: list<array<string, mixed>>, alerts: list<string>, total: float}
     */
    protected function incentiveDirectory(?User $viewer, bool $canViewAll): array
    {
        if ($canViewAll) {
            $users = $this->incentiveAssignableUsers();
        } elseif ($viewer) {
            $users = [[
                'id' => (int) $viewer->id,
                'name' => (string) $viewer->name,
                'designation' => $viewer->designation,
            ]];
        } else {
            $users = [];
        }

        $byUser = [];
        $ids = array_map(fn ($user) => (int) $user['id'], $users);
        if ($ids !== [] && Schema::hasTable('user_incentives')) {
            $rows = UserIncentive::query()
                ->whereIn('user_id', $ids)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();
            $incentiveIds = $rows->pluck('id')->all();
            $pendingById = $this->pendingExtendRequestsKeyed($incentiveIds);
            $claims = $this->incentiveClaimState($incentiveIds);
            foreach ($rows as $row) {
                $byUser[(int) $row->user_id][] = $this->formatIncentiveItem(
                    $row,
                    $pendingById[(int) $row->id] ?? null,
                    $claims['pending'][(int) $row->id] ?? null,
                    isset($claims['approved'][(int) $row->id]),
                    $claims['denied'][(int) $row->id] ?? null
                );
            }
        }

        $today = TaskBusinessTime::incentiveToday()->startOfDay();
        $alertThrough = $today->copy()->addDay();
        $people = [];
        $alerts = [];
        $total = 0.0;

        foreach ($users as $user) {
            $items = $byUser[(int) $user['id']] ?? [];
            $personTotal = 0.0;
            $searchBits = [
                (string) ($user['name'] ?? ''),
                (string) ($user['designation'] ?? ''),
            ];
            foreach ($items as $item) {
                $searchBits[] = (string) ($item['title'] ?? '');
                $searchBits[] = (string) ($item['body'] ?? '');
                if ($item['amount'] !== null) {
                    $searchBits[] = (string) $item['amount'];
                }
                if (empty($item['is_active'])) {
                    continue;
                }
                $personTotal += (float) ($item['amount'] ?? 0);
                if (! empty($item['is_achieved'])) {
                    continue; // achieved incentives are not "cutoff" alerts
                }
                $raw = trim((string) ($item['additional_condition'] ?? ''));
                if ($raw === '') {
                    continue;
                }
                try {
                    $cutoff = \Carbon\Carbon::parse($raw)->startOfDay();
                } catch (\Throwable $e) {
                    continue;
                }
                if ($cutoff->gt($alertThrough)) {
                    continue;
                }
                $state = $this->incentiveAlertState($cutoff, $today);
                if (($item['alert_cleared_state'] ?? null) === $state) {
                    continue; // president cleared this alert at its current state
                }
                $target = trim((string) ($item['title'] ?? ''));
                $prefix = trim((string) ($user['name'] ?? ''));
                if ($target !== '') {
                    $prefix .= ($prefix !== '' ? ': ' : '').$target;
                }
                if ($prefix !== '') {
                    $prefix .= ': ';
                }
                $alerts[] = $prefix.match ($state) {
                    'passed' => 'CutOff Date has passed.',
                    'today' => 'CutOff Date is today.',
                    default => 'CutOff Date is tomorrow.',
                };
            }

            $people[] = [
                'id' => (int) $user['id'],
                'name' => (string) ($user['name'] ?? ''),
                'designation' => $user['designation'] ?? null,
                'items' => $items,
                'total' => $personTotal,
                'search' => mb_strtolower(implode(' ', array_filter($searchBits, fn ($bit) => trim((string) $bit) !== ''))),
            ];
            $total += $personTotal;
        }

        usort($people, function (array $a, array $b) {
            $aHas = $a['total'] > 0 || count($a['items']) > 0;
            $bHas = $b['total'] > 0 || count($b['items']) > 0;
            if ($aHas !== $bHas) {
                return $aHas ? -1 : 1;
            }

            return strcasecmp($a['name'], $b['name']);
        });

        return [
            'people' => $people,
            'alerts' => $alerts,
            'total' => $total,
        ];
    }

    protected function incentiveAlertState(\Carbon\Carbon $cutoff, \Carbon\Carbon $today): string
    {
        if ($cutoff->lt($today)) {
            return 'passed';
        }

        return $cutoff->equalTo($today) ? 'today' : 'tomorrow';
    }

    /**
     * President-only: clear the red cutoff alert box. Each alert stays hidden until
     * its state changes (tomorrow -> today -> passed) or its cutoff date is edited.
     */
    public function clearIncentiveAlerts(Request $request)
    {
        $viewer = Auth::user();
        if (! $this->canEditIncentives($viewer)) {
            abort(403, 'Only president@5core.com or software5@5core.com can clear incentive alerts.');
        }

        if (Schema::hasTable('user_incentives') && Schema::hasColumn('user_incentives', 'alert_cleared_state')) {
            $today = TaskBusinessTime::incentiveToday()->startOfDay();
            $alertThrough = $today->copy()->addDay();

            UserIncentive::query()
                ->where('is_active', true)
                ->whereNotNull('additional_condition')
                ->where('additional_condition', '!=', '')
                ->when(Schema::hasColumn('user_incentives', 'achieved_at'), fn ($q) => $q->whereNull('achieved_at'))
                ->get()
                ->each(function (UserIncentive $row) use ($today, $alertThrough) {
                    try {
                        $cutoff = \Carbon\Carbon::parse(trim((string) $row->additional_condition))->startOfDay();
                    } catch (\Throwable $e) {
                        return;
                    }
                    if ($cutoff->gt($alertThrough)) {
                        return;
                    }
                    $row->forceFill(['alert_cleared_state' => $this->incentiveAlertState($cutoff, $today)])->saveQuietly();
                });
        }

        return redirect()->route('incentives.index')->with('success', 'Cutoff alerts cleared.');
    }

    /** GET incentives for a team member (self, privileged viewers, president). */
    /** GET month-by-month incentive history (every row, including inactive/paid/closed/deleted) for one user. */
    public function incentiveHistory(Request $request): JsonResponse
    {
        $viewer = Auth::user();
        $userId = (int) $request->query('user_id', 0);
        if ($userId <= 0 && $viewer) {
            $userId = (int) $viewer->id;
        }
        $user = $userId > 0 ? User::find($userId) : null;
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'User not found.'], 404);
        }
        if (! $this->canViewUserIncentives($viewer, $user)) {
            return response()->json(['success' => false, 'message' => 'You do not have access to this history.'], 403);
        }

        $history = IncentiveHistory::forUser((int) $user->id);

        return response()->json([
            'success' => true,
            'user' => ['id' => (int) $user->id, 'name' => (string) $user->name],
            'months' => $history['months'],
            'totals' => $history['totals'],
            'log_ready' => IncentiveHistory::logReady(),
        ]);
    }

    public function getUserIncentives(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => 'nullable|integer|exists:users,id',
        ]);

        $viewer = Auth::user();
        $canEdit = $this->canEditIncentives($viewer);
        $userId = isset($validated['user_id']) ? (int) $validated['user_id'] : 0;

        if ($userId <= 0) {
            if (! $canEdit) {
                return response()->json([
                    'success' => false,
                    'message' => 'You do not have access to this user\'s incentives.',
                ], 403);
            }

            return response()->json([
                'success' => true,
                'can_edit' => true,
                'items' => [],
                'users' => $this->incentiveAssignableUsers(),
            ]);
        }

        $user = User::find($userId);
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'User not found.'], 404);
        }
        if (! $this->canViewUserIncentives($viewer, $user)) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have access to this user\'s incentives.',
            ], 403);
        }

        $items = UserIncentive::query()
            ->where('user_id', $user->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
        $pendingById = $this->pendingExtendRequestsKeyed($items->pluck('id')->all());

        return response()->json([
            'success' => true,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'designation' => $user->designation,
            ],
            'can_edit' => $canEdit,
            'items' => $items->map(fn (UserIncentive $row) => $this->formatIncentiveItem(
                $row,
                $pendingById[(int) $row->id] ?? null
            ))->values(),
            'users' => $canEdit ? $this->incentiveAssignableUsers((int) $user->id) : [],
        ]);
    }

    /**
     * President-only: replace/sync incentive rows for a user, or append the same
     * rows to multiple users without replacing what they already have.
     */
    public function syncUserIncentives(Request $request): JsonResponse
    {
        $viewer = Auth::user();
        if (! $this->canEditIncentives($viewer)) {
            return response()->json([
                'success' => false,
                'message' => 'Only president@5core.com or software5@5core.com can edit incentives.',
            ], 403);
        }

        $validated = $request->validate([
            'user_id' => 'nullable|integer|exists:users,id',
            'user_ids' => 'nullable|array|max:300',
            'user_ids.*' => 'integer|exists:users,id',
            'also_user_ids' => 'nullable|array|max:300',
            'also_user_ids.*' => 'integer|exists:users,id',
            'mode' => 'nullable|in:replace,append',
            'items' => 'present|array|max:25',
            'items.*.id' => 'nullable|integer',
            'items.*.title' => 'required|string|max:200',
            'items.*.body' => 'nullable|string|max:5000',
            'items.*.additional_condition' => 'nullable|string|max:5000',
            'items.*.amount' => 'nullable|numeric|min:0',
            'items.*.sort_order' => 'nullable|integer|min:0|max:999',
            'items.*.is_active' => 'nullable|boolean',
            'items.*.is_achieved' => 'nullable|boolean',
        ]);

        $userId = (int) ($validated['user_id'] ?? 0);
        $bulkIds = $this->uniquePositiveIds($validated['user_ids'] ?? []);
        $alsoIds = $this->uniquePositiveIds($validated['also_user_ids'] ?? []);
        $mode = (string) ($validated['mode'] ?? 'replace');
        $isAppend = $mode === 'append' || ($userId <= 0 && $bulkIds !== []);

        if ($isAppend) {
            $targetIds = $bulkIds !== [] ? $bulkIds : $alsoIds;
            if ($targetIds === []) {
                return response()->json([
                    'success' => false,
                    'message' => 'Select at least one user.',
                ], 422);
            }
            if ($validated['items'] === []) {
                return response()->json([
                    'success' => false,
                    'message' => 'Add at least one incentive row.',
                ], 422);
            }

            $copied = [];
            foreach ($targetIds as $targetId) {
                $this->appendIncentiveItemsToUser($targetId, $validated['items'], $viewer);
                $copied[] = $this->incentiveUserStats($targetId);
            }

            return response()->json([
                'success' => true,
                'items' => [],
                'copied_to' => $copied,
            ]);
        }

        if ($userId <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'User is required.',
            ], 422);
        }

        $rows = $this->replaceUserIncentiveItems($userId, $validated['items'], $viewer);

        $copied = [];
        foreach ($alsoIds as $alsoId) {
            if ($alsoId === $userId) {
                continue;
            }
            $this->appendIncentiveItemsToUser($alsoId, $validated['items'], $viewer);
            $copied[] = $this->incentiveUserStats($alsoId);
        }

        return response()->json([
            'success' => true,
            'items' => $rows->map(fn (UserIncentive $row) => $this->formatIncentiveItem($row))->values(),
            'copied_to' => $copied,
        ]);
    }

    /**
     * Replace one user's incentive rows. Omitted ids are deleted.
     *
     * @param  list<array<string, mixed>>  $items
     * @return \Illuminate\Support\Collection<int, UserIncentive>
     */
    protected function replaceUserIncentiveItems(int $userId, array $items, ?User $viewer, bool $deleteMissing = true)
    {
        $keptIds = [];
        $hadActive = UserIncentive::query()->where('user_id', $userId)->where('is_active', true)->exists();

        foreach ($items as $index => $item) {
            $row = null;
            if (! empty($item['id'])) {
                $row = UserIncentive::query()
                    ->where('user_id', $userId)
                    ->where('id', (int) $item['id'])
                    ->first();
            }
            $payload = $this->incentiveItemPayload($item, $index, $viewer, $row);

            if (! empty($item['id'])) {
                if ($row) {
                    $row->update($payload);
                    $keptIds[] = (int) $row->id;
                }
            } else {
                $row = UserIncentive::create(array_merge($payload, ['user_id' => $userId]));
                $keptIds[] = (int) $row->id;
            }
        }

        if ($deleteMissing) {
            UserIncentive::query()
                ->where('user_id', $userId)
                ->when(count($keptIds) > 0, fn ($q) => $q->whereNotIn('id', $keptIds))
                ->delete();
        }

        $this->sendIncentiveChatNotices($userId);

        // Event: this edit left the person without any active incentive -> ask them to request one.
        if ($hadActive) {
            IncentiveLifecycle::requestIncentiveIfNoneActive($userId);
        }

        return UserIncentive::query()
            ->where('user_id', $userId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return list<array{id: int, name: string, designation: mixed, org_level: mixed}>
     */
    protected function incentiveAssignableUsers(?int $exceptUserId = null): array
    {
        return $this->activeTeamUsersQuery()
            ->when($exceptUserId, fn ($q) => $q->where('id', '!=', $exceptUserId))
            ->orderBy('name')
            ->get(['id', 'name', 'designation', 'org_level'])
            ->map(fn (User $user) => [
                'id' => (int) $user->id,
                'name' => (string) $user->name,
                'designation' => $user->designation,
                'org_level' => $user->org_level,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  list<mixed>  $ids
     * @return list<int>
     */
    protected function uniquePositiveIds(array $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            $n = (int) $id;
            if ($n > 0) {
                $out[$n] = $n;
            }
        }

        return array_values($out);
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    protected function incentiveItemPayload(array $item, int $index, ?User $viewer, ?UserIncentive $existing = null): array
    {
        $payload = [
            'title' => trim((string) ($item['title'] ?? '')),
            'body' => isset($item['body']) ? trim((string) $item['body']) : null,
            'amount' => array_key_exists('amount', $item) && $item['amount'] !== null && $item['amount'] !== ''
                ? round((float) $item['amount'], 2)
                : null,
            'sort_order' => (int) ($item['sort_order'] ?? $index),
            'is_active' => array_key_exists('is_active', $item) ? (bool) $item['is_active'] : true,
            'updated_by_user_id' => optional($viewer)->id,
        ];
        if (Schema::hasColumn('user_incentives', 'additional_condition')) {
            $payload['additional_condition'] = isset($item['additional_condition'])
                ? trim((string) $item['additional_condition'])
                : null;
        }

        if (Schema::hasColumn('user_incentives', 'achieved_at')) {
            // A new cutoff date re-opens the incentive, so the "closed" chat notice may fire again.
            if ($existing && array_key_exists('additional_condition', $payload)
                && trim((string) $existing->additional_condition) !== (string) $payload['additional_condition']) {
                $payload['closed_notified_at'] = null;
            }

            // Only touch achievement when the form sent it (the JS sync API omits it).
            if (array_key_exists('is_achieved', $item)) {
                $achieved = filter_var($item['is_achieved'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === true;
                if ($achieved) {
                    $payload['achieved_at'] = $existing?->achieved_at ?? now();
                } else {
                    $payload['achieved_at'] = null;
                    $payload['achieved_notified_at'] = null;
                }
            }
        }

        if ($existing && Schema::hasColumn('user_incentives', 'alert_cleared_state')
            && array_key_exists('additional_condition', $payload)
            && trim((string) $existing->additional_condition) !== (string) $payload['additional_condition']) {
            $payload['alert_cleared_state'] = null;
        }

        if (Schema::hasColumn('user_incentives', 'inactive_reason')) {
            // A new cutoff (today or later) re-opens an incentive that was closed by the cutoff rule.
            if ($existing && ! $existing->is_active
                && (string) ($existing->inactive_reason ?? '') === IncentiveLifecycle::REASON_CUTOFF
                && array_key_exists('additional_condition', $payload)
                && trim((string) $existing->additional_condition) !== (string) $payload['additional_condition']
                && IncentiveLifecycle::reopensOnNewCutoff($existing, (string) $payload['additional_condition'])) {
                $payload['is_active'] = true;
            }

            if ($payload['is_active']) {
                $payload['inactive_reason'] = null;
            } elseif (! $existing || $existing->is_active || (string) ($existing->inactive_reason ?? '') === '') {
                $payload['inactive_reason'] = IncentiveLifecycle::REASON_MANUAL;
            }
        }

        return $payload;
    }

    /** Post any pending "closed" / "achieved" 5 Core Bot DMs for this user right away. */
    protected function sendIncentiveChatNotices(int $userId): void
    {
        try {
            \App\Support\IncentiveChatNotices::sweep($userId);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    protected function appendIncentiveItemsToUser(int $userId, array $items, ?User $viewer): void
    {
        $nextOrder = (int) UserIncentive::query()->where('user_id', $userId)->max('sort_order');

        foreach ($items as $index => $item) {
            $title = trim((string) ($item['title'] ?? ''));
            if ($title === '') {
                continue;
            }
            $payload = $this->incentiveItemPayload($item, $index, $viewer);
            $payload['sort_order'] = $nextOrder + $index + 1;
            UserIncentive::create(array_merge($payload, ['user_id' => $userId]));
        }

        $this->sendIncentiveChatNotices($userId);
    }

    /**
     * @return array{id: int, incentive_count: int, incentive_amount: float, cutoff_alert: bool}
     */
    protected function incentiveUserStats(int $userId): array
    {
        $stats = UserIncentive::query()
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->selectRaw('COUNT(*) as incentive_count, COALESCE(SUM(amount), 0) as incentive_amount')
            ->first();

        return [
            'id' => $userId,
            'incentive_count' => (int) ($stats->incentive_count ?? 0),
            'incentive_amount' => (float) ($stats->incentive_amount ?? 0),
            'cutoff_alert' => $this->userHasIncentiveCutoffAlert($userId),
        ];
    }

    protected function userHasIncentiveCutoffAlert(int $userId): bool
    {
        if (! Schema::hasColumn('user_incentives', 'additional_condition')) {
            return false;
        }

        $today = TaskBusinessTime::today()->startOfDay();
        $alertFrom = $today->copy()->addDay();

        return UserIncentive::query()
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->whereNotNull('additional_condition')
            ->where('additional_condition', '!=', '')
            ->get(['additional_condition'])
            ->contains(function ($row) use ($alertFrom) {
                try {
                    return \Carbon\Carbon::parse($row->additional_condition)->startOfDay()->lte($alertFrom);
                } catch (\Throwable $e) {
                    return false;
                }
            });
    }

    /**
     * @return array<string, mixed>
     */
    protected function formatIncentiveItem(UserIncentive $row, ?UserIncentiveExtendRequest $pending = null, ?UserIncentiveExtendRequest $claim = null, bool $claimed = false, ?string $claimDenial = null): array
    {
        return [
            'id' => $row->id,
            'title' => $row->title,
            'target' => $row->title,
            'body' => $row->body,
            'condition' => $row->body,
            'additional_condition' => Schema::hasColumn('user_incentives', 'additional_condition')
                ? ($row->additional_condition ?? null)
                : null,
            'target_date' => Schema::hasColumn('user_incentives', 'additional_condition')
                ? ($row->additional_condition ?? null)
                : null,
            'amount' => $row->amount !== null ? (float) $row->amount : null,
            'amount_display' => $row->amount !== null ? '₹'.number_format((float) $row->amount, 0) : null,
            'sort_order' => (int) $row->sort_order,
            'is_active' => (bool) $row->is_active,
            'is_achieved' => Schema::hasColumn('user_incentives', 'achieved_at') && $row->achieved_at !== null,
            'alert_cleared_state' => Schema::hasColumn('user_incentives', 'alert_cleared_state')
                ? ($row->alert_cleared_state ?: null)
                : null,
            'pending_extend' => $this->formatPendingExtend($pending),
            'pending_claim' => $this->formatPendingExtend($claim),
            'is_claimed' => $claimed,
            'claim_denial_reason' => $claimed || $claim ? null : ($claimDenial !== null && trim($claimDenial) !== '' ? trim($claimDenial) : null),
            'updated_at' => $row->updated_at?->toDateTimeString(),
        ];
    }

    protected function applyIncentiveCutoffDate(UserIncentive $row, string $iso, ?User $viewer): void
    {
        $payload = [
            'additional_condition' => $iso,
            'updated_by_user_id' => optional($viewer)->id,
        ];
        if (trim((string) $row->additional_condition) !== $iso) {
            if (Schema::hasColumn('user_incentives', 'closed_notified_at')) {
                $payload['closed_notified_at'] = null;
            }
            if (Schema::hasColumn('user_incentives', 'alert_cleared_state')) {
                $payload['alert_cleared_state'] = null;
            }
        }
        // A cutoff that was closed by the date rule re-opens when the new cutoff is today or later.
        if (Schema::hasColumn('user_incentives', 'inactive_reason') && IncentiveLifecycle::reopensOnNewCutoff($row, $iso)) {
            $payload['is_active'] = true;
            $payload['inactive_reason'] = null;
        }
        $row->update($payload);
        $this->sendIncentiveChatNotices((int) $row->user_id);
    }

    protected function endIncentive(UserIncentive $row, ?User $viewer): void
    {
        $row->update([
            'is_active' => false,
            'updated_by_user_id' => optional($viewer)->id,
        ]);
        IncentiveLifecycle::markEnded($row);
    }

    /**
     * @param  list<int|string>  $incentiveIds
     * @return array<int, UserIncentiveExtendRequest>
     */
    protected function pendingExtendRequestsKeyed(array $incentiveIds): array
    {
        if ($incentiveIds === [] || ! Schema::hasTable('user_incentive_extend_requests')) {
            return [];
        }

        $out = [];
        UserIncentiveExtendRequest::query()
            ->whereIn('user_incentive_id', $incentiveIds)
            ->where('status', UserIncentiveExtendRequest::STATUS_PENDING)
            ->orderBy('id')
            ->get()
            ->each(function (UserIncentiveExtendRequest $row) use (&$out) {
                if ((string) ($row->request_type ?: UserIncentiveExtendRequest::TYPE_EXTEND) === UserIncentiveExtendRequest::TYPE_CLAIM) {
                    return;
                }
                $out[(int) $row->user_incentive_id] = $row;
            });

        return $out;
    }

    /**
     * @param  list<int|string>  $incentiveIds
     * @return array{pending: array<int, UserIncentiveExtendRequest>, approved: array<int, true>, denied: array<int, string>}
     */
    protected function incentiveClaimState(array $incentiveIds): array
    {
        $state = ['pending' => [], 'approved' => [], 'denied' => []];
        if ($incentiveIds === [] || ! Schema::hasTable('user_incentive_extend_requests') || ! Schema::hasColumn('user_incentive_extend_requests', 'request_type')) {
            return $state;
        }

        UserIncentiveExtendRequest::query()
            ->whereIn('user_incentive_id', $incentiveIds)
            ->where('request_type', UserIncentiveExtendRequest::TYPE_CLAIM)
            ->whereIn('status', [
                UserIncentiveExtendRequest::STATUS_PENDING,
                UserIncentiveExtendRequest::STATUS_APPROVED,
                UserIncentiveExtendRequest::STATUS_DENIED,
            ])
            ->orderBy('id')
            ->get()
            ->each(function (UserIncentiveExtendRequest $row) use (&$state) {
                $id = (int) $row->user_incentive_id;
                if ($row->status === UserIncentiveExtendRequest::STATUS_APPROVED) {
                    $state['approved'][$id] = true;
                    unset($state['pending'][$id], $state['denied'][$id]);
                } elseif ($row->status === UserIncentiveExtendRequest::STATUS_PENDING && ! isset($state['approved'][$id])) {
                    $state['pending'][$id] = $row;
                    unset($state['denied'][$id]);
                } elseif (! isset($state['approved'][$id]) && ! isset($state['pending'][$id])) {
                    $state['denied'][$id] = trim((string) $row->review_note);
                }
            });

        return $state;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function pendingExtendRequestSummaries(): array
    {
        if (! Schema::hasTable('user_incentive_extend_requests')) {
            return [];
        }

        return UserIncentiveExtendRequest::query()
            ->where('status', UserIncentiveExtendRequest::STATUS_PENDING)
            ->with(['incentive:id,title,amount,additional_condition', 'user:id,name', 'requestedBy:id,name'])
            ->orderByDesc('id')
            ->get()
            ->map(function (UserIncentiveExtendRequest $row) {
                $cutoff = $row->requested_cutoff?->toDateString() ?: (string) $row->getRawOriginal('requested_cutoff');

                return [
                    'id' => (int) $row->id,
                    'user_id' => (int) $row->user_id,
                    'user_name' => (string) ($row->user->name ?? ''),
                    'requested_by' => (string) ($row->requestedBy->name ?? ''),
                    'title' => (string) ($row->incentive->title ?? ''),
                    'request_type' => (string) ($row->request_type ?: UserIncentiveExtendRequest::TYPE_EXTEND),
                    'amount' => $row->claim_amount !== null
                        ? (float) $row->claim_amount
                        : ($row->incentive?->amount !== null ? (float) $row->incentive->amount : null),
                    'incentive_amount' => $row->incentive?->amount !== null ? (float) $row->incentive->amount : null,
                    'claim_note' => trim((string) $row->claim_note) !== '' ? trim((string) $row->claim_note) : null,
                    'current_cutoff' => $row->current_cutoff,
                    'requested_cutoff' => $cutoff,
                    'reason' => $row->reason,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function formatPendingExtend(?UserIncentiveExtendRequest $pending): ?array
    {
        if (! $pending) {
            return null;
        }
        $cutoff = $pending->requested_cutoff?->toDateString() ?: (string) $pending->getRawOriginal('requested_cutoff');

        return [
            'id' => (int) $pending->id,
            'request_type' => (string) ($pending->request_type ?: UserIncentiveExtendRequest::TYPE_EXTEND),
            'requested_cutoff' => $cutoff,
            'reason' => $pending->reason,
            'claim_amount' => $pending->claim_amount !== null ? (float) $pending->claim_amount : null,
            'claim_note' => trim((string) $pending->claim_note) !== '' ? trim((string) $pending->claim_note) : null,
            'requested_by_user_id' => (int) $pending->requested_by_user_id,
        ];
    }

    protected function fallbackMgrChecklistStarterSet(): array
    {
        return [
            ['category' => 'Training', 'title' => 'Onboards new juniors within the first 2 weeks', 'weightage' => 7],
            ['category' => 'Training', 'title' => 'Schedules at least 1 training / knowledge-share per month for the team', 'weightage' => 5],
            ['category' => 'Auditing', 'title' => 'Audits a random sample of juniors\' work weekly', 'weightage' => 7],
            ['category' => 'Auditing', 'title' => 'Reviews rework / defects with the responsible junior within 48 hours', 'weightage' => 6],
            ['category' => 'Monitoring', 'title' => 'Reviews team task board daily and re-prioritises if needed', 'weightage' => 8],
            ['category' => 'Delivery', 'title' => 'Tracks team\'s overdue count and clears it weekly', 'weightage' => 9],
            ['category' => 'Delivery', 'title' => 'Ensures team TAT stays within the agreed target', 'weightage' => 8],
            ['category' => 'Assigning', 'title' => 'Assigns tasks fairly based on capacity and skill', 'weightage' => 7],
            ['category' => 'Follow-ups', 'title' => 'Follows up on every overdue junior task within 24 hours', 'weightage' => 8],
            ['category' => 'Mentoring', 'title' => 'Holds 1:1 with every junior at least twice a month', 'weightage' => 6],
            ['category' => 'Reviews', 'title' => 'Submits monthly performance notes for each junior', 'weightage' => 5],
            ['category' => 'Process', 'title' => 'Owns at least one process-improvement initiative per quarter', 'weightage' => 4],
        ];
    }
}
