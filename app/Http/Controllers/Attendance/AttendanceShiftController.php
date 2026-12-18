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
 * Shift Timings page: a Tabulator grid where the President / Shobha set when each person must join.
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
            ->monitorableEmployees(AttendanceAccess::viewableUserIds())
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'designation' => (string) ($u->designation ?? ''),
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

        if (! Schema::hasColumn('users', 'shift_start') || ! Schema::hasColumn('users', 'shift_end')) {
            return response()->json(['ok' => false, 'message' => 'Shift columns missing. Run php artisan migrate.'], 500);
        }

        $start = ($data['shift_start'] ?? '') !== '' ? $data['shift_start'] : null;
        $end = ($data['shift_end'] ?? '') !== '' ? $data['shift_end'] : null;

        if (($start === null) !== ($end === null)) {
            return response()->json(['ok' => false, 'message' => 'Set both start and end time, or clear both.'], 422);
        }
        if ($start !== null && $start === $end) {
            return response()->json(['ok' => false, 'message' => 'Start and end time cannot be the same.'], 422);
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
}
