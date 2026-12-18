<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Attendance\AttendanceService;
use App\Support\AttendanceAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/**
 * Shift Timings page: a Tabulator grid where the President and HR set when each person must join.
 * The employee Activity page reads these times (users.shift_start / shift_end) to raise a triangle
 * on days the first login is late.
 */
class AttendanceShiftController extends Controller
{
    public function __construct(private readonly AttendanceService $attendanceService) {}

    public function index(Request $request)
    {
        abort_unless(AttendanceAccess::canManageShifts(), 403);

        $ready = Schema::hasColumn('users', 'shift_start') && Schema::hasColumn('users', 'shift_end');

        $rows = $this->attendanceService
            ->monitorableEmployees(null)
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'designation' => (string) ($u->designation ?? ''),
                'avatar_url' => trim((string) $u->avatar) === ''
                    ? asset('images/users/avatar-2.jpg')
                    : (str_starts_with((string) $u->avatar, 'http') ? $u->avatar : asset('storage/'.ltrim((string) $u->avatar, '/'))),
                'region' => $u->salaryRegion(),
                'shift_start' => $ready ? (string) ($u->shift_start ?? '') : '',
                'shift_end' => $ready ? (string) ($u->shift_end ?? '') : '',
            ])
            ->sortBy(fn (array $r) => strtolower($r['name']))
            ->values();

        return view('attendance.shifts', [
            'title' => 'Shift Timings',
            'rows' => $rows,
            'ready' => $ready,
            'shift_timezone' => (string) config('attendance.shift_timezone', 'Asia/Kolkata'),
            'grace_minutes' => max(0, (int) config('attendance.joining_grace_minutes', 10)),
        ]);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        abort_unless(AttendanceAccess::canManageShifts(), 403);

        $data = $request->validate([
            'shift_start' => ['nullable', 'date_format:H:i'],
            'shift_end' => ['nullable', 'date_format:H:i'],
        ]);

        [$start, $end, $error] = $this->normalizeShift($data);
        if ($error) {
            return response()->json(['ok' => false, 'message' => $error], $error === self::MISSING_COLUMNS ? 500 : 422);
        }

        $user->shift_start = $start;
        $user->shift_end = $end;
        $user->save();

        return response()->json([
            'ok' => true,
            'user_id' => $user->id,
            'shift_start' => $user->shift_start,
            'shift_end' => $user->shift_end,
        ]);
    }

    /** Apply one shift (or clear it) to several people at once. */
    public function bulkUpdate(Request $request): JsonResponse
    {
        abort_unless(AttendanceAccess::canManageShifts(), 403);

        $data = $request->validate([
            'user_ids' => ['required', 'array', 'min:1', 'max:500'],
            'user_ids.*' => ['integer', 'exists:users,id'],
            'shift_start' => ['nullable', 'date_format:H:i'],
            'shift_end' => ['nullable', 'date_format:H:i'],
        ]);

        [$start, $end, $error] = $this->normalizeShift($data);
        if ($error) {
            return response()->json(['ok' => false, 'message' => $error], $error === self::MISSING_COLUMNS ? 500 : 422);
        }

        // Only people this viewer may manage (same list as the grid).
        $allowed = $this->attendanceService
            ->monitorableEmployees(null)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $ids = array_values(array_intersect(array_map('intval', $data['user_ids']), $allowed));

        if ($ids === []) {
            return response()->json(['ok' => false, 'message' => 'None of the selected people can be edited.'], 422);
        }

        User::query()->whereIn('id', $ids)->update(['shift_start' => $start, 'shift_end' => $end]);

        return response()->json([
            'ok' => true,
            'user_ids' => $ids,
            'shift_start' => $start,
            'shift_end' => $end,
            'updated' => count($ids),
        ]);
    }

    private const MISSING_COLUMNS = 'Shift columns missing. Run php artisan migrate.';

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: ?string, 1: ?string, 2: ?string}  [start, end, error]
     */
    private function normalizeShift(array $data): array
    {
        if (! Schema::hasColumn('users', 'shift_start') || ! Schema::hasColumn('users', 'shift_end')) {
            return [null, null, self::MISSING_COLUMNS];
        }

        $start = ($data['shift_start'] ?? '') !== '' ? $data['shift_start'] : null;
        $end = ($data['shift_end'] ?? '') !== '' ? $data['shift_end'] : null;

        if (($start === null) !== ($end === null)) {
            return [null, null, 'Set both start and end time, or clear both.'];
        }
        if ($start !== null && $start === $end) {
            return [null, null, 'Start and end time cannot be the same.'];
        }

        return [$start, $end, null];
    }
}
