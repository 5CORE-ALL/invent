<?php

namespace App\Http\Controllers\PurchaseMaster;

use App\Http\Controllers\Controller;
use App\Models\Dar;
use App\Support\DarL30Metrics;
use App\Models\DeletedTask;
use App\Models\Task;
use App\Models\User;
use App\Support\UserOverdueNudge;
use Carbon\Carbon;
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
     * DAR summary: every active user with their L30 DAR score and a day-by-day
     * filed / missed grid for the last 30 days (latest day first).
     */
    public function summary(Request $request)
    {
        $end = Carbon::now()->startOfDay();
        $series = DarL30Metrics::series([], $end);
        $dates = array_reverse(array_map(fn ($p) => [
            'date' => $p['date'],
            'label' => Carbon::parse($p['date'])->format('d'),
            'month' => Carbon::parse($p['date'])->format('M'),
            'dow' => Carbon::parse($p['date'])->format('D'),
            'weekend' => $p['weekend'],
        ], $series));

        $users = User::active()->orderBy('name')->get(['id', 'name', 'email', 'avatar']);

        $filedByUser = [];
        if (Schema::hasTable('dars')) {
            $cutoff = $end->copy()->subDays(DarL30Metrics::WINDOW_DAYS - 1)->toDateString();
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

        $rows = $users->map(function ($u) use ($filedByUser, $end) {
            $days = $filedByUser[(int) $u->id] ?? [];
            $m = DarL30Metrics::forUser(array_keys($days), $end);

            return [
                'id' => $u->id,
                'user_name' => $u->name,
                'user_avatar' => $this->avatarUrl($u->avatar),
                'dar_count' => $m['dar_l30_count'],
                'dar_target' => $m['dar_l30_target'],
                'dar_pct' => $m['dar_l30_pct'],
                'dar_band' => $m['dar_l30_band'],
                'days' => (object) $days,
            ];
        })->sortBy([['dar_pct', 'desc'], ['user_name', 'asc']])->values();

        return response()->json(['data' => $rows, 'dates' => $dates]);
    }

    /**
     * One user's last-30-days detail for the DAR Summary modal: per day, the DAR
     * entries they filed next to the tasks they completed that same day.
     */
    public function userDetail(Request $request)
    {
        $user = User::findOrFail((int) $request->query('user_id', 0));
        $end = Carbon::now()->startOfDay();
        $from = $end->copy()->subDays(DarL30Metrics::WINDOW_DAYS - 1);
        $email = strtolower(trim((string) $user->email));

        $days = [];
        $slot = function (string $date) use (&$days) {
            if (! isset($days[$date])) {
                $days[$date] = ['date' => $date, 'dar' => [], 'tasks' => []];
            }
        };

        if (Schema::hasTable('dars')) {
            Dar::query()
                ->where('user_id', $user->id)
                ->whereDate('report_date', '>=', $from->toDateString())
                ->whereDate('report_date', '<=', $end->toDateString())
                ->orderBy('id')
                ->get(['report_date', 'task', 'time_taken'])
                ->each(function ($r) use (&$days, $slot) {
                    $d = optional($r->report_date)->format('Y-m-d');
                    if (! $d) {
                        return;
                    }
                    $slot($d);
                    $days[$d]['dar'][] = [
                        'task' => (string) $r->task,
                        'time_taken' => $r->time_taken !== null ? (int) round((float) $r->time_taken) : null,
                    ];
                });
        }

        if ($email !== '') {
            $startAt = $from->copy()->startOfDay()->format('Y-m-d H:i:s');
            $endAt = $end->copy()->endOfDay()->format('Y-m-d H:i:s');
            $seen = [];

            $collect = function ($t, bool $archived) use (&$days, &$seen, $slot, $email) {
                if (empty($t->completion_date)) {
                    return;
                }
                $assignees = array_map(fn ($e) => strtolower(trim($e)), explode(',', (string) $t->assign_to));
                if (! in_array($email, $assignees, true)) {
                    return;
                }
                $key = $archived ? (int) ($t->original_task_id ?? 0) : (int) $t->id;
                if ($key > 0) {
                    if ($archived && isset($seen[$key])) {
                        return; // live copy already listed
                    }
                    $seen[$key] = true;
                }
                $d = Carbon::parse($t->completion_date)->toDateString();
                $slot($d);
                $days[$d]['tasks'][] = [
                    'title' => (string) $t->title,
                    'group' => (string) ($t->group ?? ''),
                    'eta' => $t->eta_time !== null ? (int) round((float) $t->eta_time) : null,
                    'atc' => $t->etc_done !== null ? (int) round((float) $t->etc_done) : null,
                ];
            };

            $like = '%'.$email.'%';
            Task::query()
                ->where('status', 'Done')
                ->whereBetween('completion_date', [$startAt, $endAt])
                ->whereRaw('LOWER(assign_to) LIKE ?', [$like])
                ->get(['id', 'title', 'group', 'assign_to', 'completion_date', 'etc_done', 'eta_time'])
                ->each(fn ($t) => $collect($t, false));

            DeletedTask::query()
                ->where('status', 'Done')
                ->whereBetween('completion_date', [$startAt, $endAt])
                ->whereRaw('LOWER(assign_to) LIKE ?', [$like])
                ->get(['original_task_id', 'title', 'group', 'assign_to', 'completion_date', 'etc_done', 'eta_time'])
                ->each(fn ($t) => $collect($t, true));
        }

        krsort($days);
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

        $email = Auth::user()->email ?? 'system';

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

        $email = Auth::user()->email ?? 'system';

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
        $row->delete();

        return response()->json(['success' => true]);
    }

    /**
     * The logged-in user's DAR % (days filed in the last 30 ÷ 25), so the topbar can update without a reload.
     *
     * @return array{dar_l30_count: int, dar_l30_target: int, dar_l30_pct: int, dar_l30_band: string}
     */
    private function darBadgePayload(): array
    {
        $metrics = DarL30Metrics::forUserId((int) Auth::id());
        unset($metrics['dar_l30_series']);

        return $metrics;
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
