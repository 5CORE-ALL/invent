<?php

namespace App\Http\Controllers\PurchaseMaster;

use App\Http\Controllers\Controller;
use App\Models\AttendanceDailySummary;
use App\Models\AttendanceSession;
use App\Models\Dar;
use App\Support\DarL30Metrics;
use App\Models\DeletedTask;
use App\Models\Task;
use App\Models\User;
use App\Support\AttL30Metrics;
use App\Support\AutomatedTaskSundayRule;
use App\Support\UserOverdueNudge;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class DarController extends Controller
{
    public function index(Request $request)
    {
        $users = User::active()->orderBy('name')->get(['id', 'name', 'email']);
        $filterUserId = (int) $request->query('user_id', 0);
        $filterDays = (int) $request->query('days', 0);

        return view('purchase-master.dar.index', compact('users', 'filterUserId', 'filterDays'));
    }

    public function data(Request $request)
    {
        $query = Dar::with('user:id,name,email,avatar');

        $userId = (int) $request->query('user_id', 0);
        if ($userId > 0) {
            $query->where('user_id', $userId);
        }

        $days = (int) $request->query('days', 0);
        if ($days > 0) {
            $query->whereDate('report_date', '>=', now()->subDays(max($days, 1) - 1)->toDateString());
        }

        $rows = $query
            ->orderByDesc('report_date')
            ->orderByDesc('updated_at')
            ->get()
            ->map(function ($row) {
                return [
                    'id' => $row->id,
                    'user_id' => $row->user_id,
                    'user_name' => optional($row->user)->name,
                    'user_avatar' => $this->avatarUrl(optional($row->user)->avatar),
                    'report_date' => optional($row->report_date)->format('Y-m-d'),
                    'group' => $row->group,
                    'task' => $row->task,
                    'time_taken' => $row->time_taken,
                    'history' => $row->history ?? [],
                    'updated_by' => $row->updated_by,
                    'updated_at' => optional($row->updated_at)->format('Y-m-d H:i'),
                    // California (Pacific) time, e.g. "2 Sep" + "6:39 AM".
                    'updated_date_pt' => optional($row->updated_at)->copy()->setTimezone('America/Los_Angeles')->format('j M'),
                    'updated_time_pt' => optional($row->updated_at)->copy()->setTimezone('America/Los_Angeles')->format('g:i A'),
                ];
            });

        return response()->json(['data' => $rows]);
    }

    /**
     * DAR summary: every active user with their current-month DAR score and a day-by-day
     * filed / missed grid for this month (latest day first).
     */
    public function summary(Request $request)
    {
        $end = Carbon::now()->startOfDay();
        $series = DarL30Metrics::monthSeries([], $end);
        $dates = array_reverse(array_map(fn ($p) => [
            'date' => $p['date'],
            'label' => Carbon::parse($p['date'])->format('d'),
            'month' => Carbon::parse($p['date'])->format('M'),
            'dow' => Carbon::parse($p['date'])->format('D'),
            'weekend' => $p['weekend'],
            'sunday' => ! empty($p['sunday']),
        ], $series));

        $users = User::active()->orderBy('name')->get(['id', 'name', 'email', 'avatar']);

        $filedByUser = [];
        if (Schema::hasTable('dars')) {
            $cutoff = $end->copy()->startOfMonth()->toDateString();
            Dar::query()
                ->whereDate('report_date', '>=', $cutoff)
                ->whereIn('user_id', $users->pluck('id'))
                ->get(['user_id', 'report_date'])
                ->each(function ($r) use (&$filedByUser) {
                    $d = optional($r->report_date)->format('Y-m-d');
                    if ($d) {
                        $filedByUser[(int) $r->user_id][$d] = 1;
                    }
                });
        }

        $metricsByUser = DarL30Metrics::forUserIds($users->pluck('id')->all(), $end);

        $rows = $users->map(function ($u) use ($filedByUser, $metricsByUser) {
            $days = $filedByUser[(int) $u->id] ?? [];
            $m = $metricsByUser[(int) $u->id] ?? DarL30Metrics::forUser([], null, []);
            $offDays = [];
            foreach ($m['dar_l30_series'] as $pt) {
                if (empty($pt['logged_in'])) {
                    $offDays[$pt['date']] = 1;
                }
            }

            return [
                'id' => $u->id,
                'user_name' => $u->name,
                'user_avatar' => $this->avatarUrl($u->avatar),
                'dar_count' => $m['dar_l30_count'],
                'dar_target' => $m['dar_l30_target'],
                'dar_pct' => $m['dar_l30_pct'],
                'dar_band' => $m['dar_l30_band'],
                'days' => (object) $days,
                'off_days' => (object) $offDays,
            ];
        })->sortBy([['dar_pct', 'desc'], ['user_name', 'asc']])->values();

        return response()->json(['data' => $rows, 'dates' => $dates]);
    }

    /**
     * One user's current-month detail for the DAR vs tasks modal: per day, the DAR
     * entries they filed next to the tasks they completed or missed that same day,
     * plus the attendance time spent that day.
     */
    public function userDetail(Request $request)
    {
        $user = User::findOrFail((int) $request->query('user_id', 0));
        $end = Carbon::now()->startOfDay();
        $from = $end->copy()->startOfMonth();
        $today = $end->toDateString();
        $email = strtolower(trim((string) $user->email));

        $days = [];
        $span = (int) $from->diffInDays($end);
        for ($i = 0; $i <= $span; $i++) {
            $cursor = $end->copy()->subDays($i);
            $date = $cursor->toDateString();
            $days[$date] = [
                'date' => $date,
                'dar' => [],
                'tasks' => [],
                'time_spent' => 0,
                'dar_missed' => false,
                'weekend' => $cursor->isWeekend(),
                'sunday' => $cursor->isSunday(),
                'logged_in' => false,
            ];
        }

        if (Schema::hasTable('dars')) {
            Dar::query()
                ->where('user_id', $user->id)
                ->whereDate('report_date', '>=', $from->toDateString())
                ->whereDate('report_date', '<=', $end->toDateString())
                ->orderBy('id')
                ->get(['report_date', 'task', 'time_taken'])
                ->each(function ($r) use (&$days) {
                    $d = optional($r->report_date)->format('Y-m-d');
                    if (! $d || ! isset($days[$d])) {
                        return;
                    }
                    $days[$d]['dar'][] = [
                        'task' => (string) $r->task,
                        'time_taken' => $r->time_taken !== null ? (int) round((float) $r->time_taken) : null,
                    ];
                });
        }

        foreach ($this->timeSpentMinutesByDay((int) $user->id, $from, $end) as $date => $minutes) {
            if (isset($days[$date])) {
                $days[$date]['time_spent'] = $minutes;
            }
        }

        if ($email !== '' && Schema::hasTable('tasks')) {
            $startAt = $from->copy()->startOfDay()->format('Y-m-d H:i:s');
            $endAt = $end->copy()->endOfDay()->format('Y-m-d H:i:s');
            $seen = [];

            $assignedToUser = function ($t) use ($email): bool {
                $assignees = array_map(fn ($e) => strtolower(trim($e)), explode(',', (string) $t->assign_to));

                return in_array($email, $assignees, true);
            };

            $remember = function ($t, bool $archived) use (&$seen): bool {
                $key = $archived ? (int) ($t->original_task_id ?? 0) : (int) $t->id;
                if ($key <= 0) {
                    return true;
                }
                if ($archived && isset($seen[$key])) {
                    return false; // live copy already listed
                }
                $seen[$key] = true;

                return true;
            };

            $pushTask = function (string $date, $t, bool $missed) use (&$days) {
                if (! isset($days[$date])) {
                    return;
                }
                $days[$date]['tasks'][] = [
                    'title' => (string) $t->title,
                    'group' => (string) ($t->group ?? ''),
                    'eta' => $t->eta_time !== null ? (int) round((float) $t->eta_time) : null,
                    'atc' => $t->etc_done !== null ? (int) round((float) $t->etc_done) : null,
                    'missed' => $missed,
                ];
            };

            $collectDone = function ($t, bool $archived) use ($assignedToUser, $remember, $pushTask) {
                if (empty($t->completion_date) || ! $assignedToUser($t) || ! $remember($t, $archived)) {
                    return;
                }
                $pushTask(Carbon::parse($t->completion_date)->toDateString(), $t, false);
            };

            $collectMissed = function ($t, bool $archived) use ($assignedToUser, $remember, $pushTask) {
                if (($t->status ?? '') === 'Done' || ! $assignedToUser($t) || ! $remember($t, $archived)) {
                    return;
                }
                $when = $t->start_date ?: ($archived ? ($t->deleted_at ?? null) : null);
                if (empty($when)) {
                    return;
                }
                $date = Carbon::parse($when)->toDateString();
                if (! isset($days[$date]) && $archived && ! empty($t->deleted_at)) {
                    $date = Carbon::parse($t->deleted_at)->toDateString();
                }
                $pushTask($date, $t, true);
            };

            $like = '%'.$email.'%';
            Task::query()
                ->where('status', 'Done')
                ->whereBetween('completion_date', [$startAt, $endAt])
                ->whereRaw('LOWER(assign_to) LIKE ?', [$like])
                ->get(['id', 'title', 'group', 'assign_to', 'completion_date', 'etc_done', 'eta_time', 'status'])
                ->each(fn ($t) => $collectDone($t, false));

            if (Schema::hasTable('deleted_tasks')) {
                DeletedTask::query()
                    ->where('status', 'Done')
                    ->whereBetween('completion_date', [$startAt, $endAt])
                    ->whereRaw('LOWER(assign_to) LIKE ?', [$like])
                    ->get(['original_task_id', 'title', 'group', 'assign_to', 'completion_date', 'etc_done', 'eta_time', 'status'])
                    ->each(fn ($t) => $collectDone($t, true));
            }

            Task::query()
                ->where('is_missed', 1)
                ->whereBetween('start_date', [$startAt, $endAt])
                ->whereRaw('LOWER(assign_to) LIKE ?', [$like])
                ->get(['id', 'title', 'group', 'assign_to', 'start_date', 'etc_done', 'eta_time', 'status'])
                ->each(function ($t) use ($collectMissed) {
                    if (! AutomatedTaskSundayRule::isSundayOffTask($t->start_date, $t->assign_to)) {
                        $collectMissed($t, false);
                    }
                });

            if (Schema::hasTable('deleted_tasks')) {
                DeletedTask::query()
                    ->where('is_missed', 1)
                    ->where(function ($q) use ($startAt, $endAt) {
                        $q->whereBetween('start_date', [$startAt, $endAt])
                            ->orWhereBetween('deleted_at', [$startAt, $endAt]);
                    })
                    ->whereRaw('LOWER(assign_to) LIKE ?', [$like])
                    ->get(['original_task_id', 'title', 'group', 'assign_to', 'start_date', 'deleted_at', 'etc_done', 'eta_time', 'status', 'is_missed'])
                    ->each(function ($t) use ($collectMissed) {
                        if (! AutomatedTaskSundayRule::isSundayOffTask($t->start_date, $t->assign_to)) {
                            $collectMissed($t, true);
                        }
                    });
            }
        }

        // A missed DAR is a past day the person was logged in, since they joined.
        // Saturday stays off. Sunday counts only when they logged in and worked.
        $joined = $user->created_at ? $user->created_at->toDateString() : '';
        $loggedIn = DarL30Metrics::loggedInDatesByUser([(int) $user->id], $from->toDateString(), $end->toDateString());
        $loggedInDays = $loggedIn[(int) $user->id] ?? [];
        foreach ($days as $date => $day) {
            $present = isset($loggedInDays[$date]);
            $wasLoggedIn = $present || (! $day['sunday'] && $day['dar'] !== []);
            $days[$date]['logged_in'] = $wasLoggedIn;
            $saturdayOff = $day['weekend'] && ! $day['sunday'];
            $sundayOff = $day['sunday'] && ! $present;
            $days[$date]['dar_missed'] = $date < $today
                && $date >= $joined
                && ! $saturdayOff
                && ! $sundayOff
                && $wasLoggedIn
                && $day['dar'] === [];
        }

        $metrics = DarL30Metrics::forUserId((int) $user->id, $end);

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'avatar' => $this->avatarUrl($user->avatar),
                'dar_pct' => $metrics['dar_l30_pct'],
                'dar_count' => $metrics['dar_l30_count'],
                'dar_target' => $metrics['dar_l30_target'],
                'dar_band' => $metrics['dar_l30_band'],
            ],
            'days' => array_values($days),
        ]);
    }

    /**
     * Current overdue task count for a user (defaults to the logged-in user),
     * used to auto-fill "How many Overdue" in the DAR modal.
     */
    public function overdueCount(Request $request)
    {
        $userId = (int) $request->query('user_id', 0);
        $user = $userId > 0 ? User::find($userId) : Auth::user();

        return response()->json([
            'count' => UserOverdueNudge::countForUser($user),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'report_date' => 'required|date',
            'group' => 'nullable|string|max:255',
            'task' => 'nullable|string',
            'time_taken' => 'nullable|numeric|min:0',
        ]);

        if ($reject = $this->rejectIfNotToday($validated['report_date'])) {
            return $reject;
        }

        $email = Auth::user()->email ?? 'system';
        $validated['report_date'] = now()->toDateString();
        $validated['created_by'] = $email;
        $validated['updated_by'] = $email;
        $validated['history'] = [
            $this->historyEntry($email, 'created'),
        ];

        $row = Dar::create($validated);

        return response()->json(['success' => true, 'id' => $row->id, 'dar' => $this->darBadgePayload()]);
    }

    public function update(Request $request, $id)
    {
        $row = Dar::findOrFail($id);

        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'report_date' => 'required|date',
            'group' => 'nullable|string|max:255',
            'task' => 'nullable|string',
            'time_taken' => 'nullable|numeric|min:0',
        ]);

        $existingDate = optional($row->report_date)->format('Y-m-d');
        if ($reject = $this->rejectIfNotToday($existingDate ?: $validated['report_date'])) {
            return $reject;
        }
        if ($reject = $this->rejectIfNotToday($validated['report_date'])) {
            return $reject;
        }

        $email = Auth::user()->email ?? 'system';
        $validated['report_date'] = now()->toDateString();

        $history = $row->history ?? [];
        $history[] = $this->historyEntry($email, 'updated');

        $validated['updated_by'] = $email;
        $validated['history'] = $history;

        $row->update($validated);

        return response()->json(['success' => true, 'id' => $row->id, 'dar' => $this->darBadgePayload()]);
    }

    public function destroy($id)
    {
        $row = Dar::findOrFail($id);
        if ($reject = $this->rejectIfNotToday(optional($row->report_date)->format('Y-m-d'))) {
            return $reject;
        }
        $row->delete();

        return response()->json(['success' => true]);
    }

    /**
     * DAR can only be filed for today. Filing it the next day is not allowed.
     */
    private function rejectIfNotToday(?string $reportDate): ?JsonResponse
    {
        $today = now()->toDateString();
        $date = $reportDate ? Carbon::parse($reportDate)->toDateString() : '';
        if ($date === $today) {
            return null;
        }

        return response()->json([
            'success' => false,
            'message' => 'DAR can only be filed for today. Filing it the next day is not allowed.',
        ], 422);
    }

    /**
     * Attendance minutes spent per day, using the same rule as Task Summary:
     * active time, or work time when no active time was recorded. A day takes
     * the larger of its daily summary and the sessions that started that day.
     *
     * @return array<string, int> Y-m-d => minutes
     */
    private function timeSpentMinutesByDay(int $userId, Carbon $from, Carbon $end): array
    {
        $hours = [];
        $fromDate = $from->toDateString();
        $toDate = $end->toDateString();

        if (Schema::hasTable('attendance_daily_summaries')) {
            AttendanceDailySummary::query()
                ->where('user_id', $userId)
                ->whereDate('work_date', '>=', $fromDate)
                ->whereDate('work_date', '<=', $toDate)
                ->get(['work_date', 'active_seconds', 'total_work_seconds'])
                ->each(function ($row) use (&$hours) {
                    $date = optional($row->work_date)->format('Y-m-d');
                    if (! $date) {
                        return;
                    }
                    $hours[$date] = max($hours[$date] ?? 0, AttL30Metrics::dayHoursFromSeconds(
                        (int) ($row->active_seconds ?? 0),
                        (int) ($row->total_work_seconds ?? 0)
                    ));
                });
        }

        if (Schema::hasTable('attendance_sessions')) {
            $sessionSeconds = [];
            AttendanceSession::query()
                ->where('user_id', $userId)
                ->where('started_at', '>=', $from->copy()->startOfDay())
                ->where('started_at', '<=', $end->copy()->endOfDay())
                ->get(['started_at', 'total_active_seconds'])
                ->each(function ($row) use (&$sessionSeconds) {
                    if (! $row->started_at) {
                        return;
                    }
                    $date = $row->started_at->toDateString();
                    $sessionSeconds[$date] = ($sessionSeconds[$date] ?? 0) + (int) ($row->total_active_seconds ?? 0);
                });
            foreach ($sessionSeconds as $date => $value) {
                $hours[$date] = max($hours[$date] ?? 0, AttL30Metrics::dayHoursFromSeconds((int) $value));
            }
        }

        $minutes = [];
        foreach ($hours as $date => $value) {
            $minutes[$date] = (int) round(((float) $value) * 60);
        }

        return $minutes;
    }

    /**
     * The logged-in user's current-month DAR %, so the topbar can update without a reload.
     *
     * @return array{dar_count: int, dar_target: int, dar_pct: int, dar_band: string}
     */
    private function darBadgePayload(): array
    {
        return DarL30Metrics::forUserIdCurrentMonth((int) Auth::id());
    }

    private function avatarUrl(?string $avatar): ?string
    {
        $avatar = trim((string) $avatar);
        if ($avatar === '') {
            return null;
        }

        return str_starts_with($avatar, 'http') ? $avatar : asset('storage/'.$avatar);
    }

    private function historyEntry(string $email, string $action): array
    {
        return [
            'email' => $email,
            'action' => $action,
            'at' => now()->format('Y-m-d H:i'),
        ];
    }
}
