<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Attendance\AttendanceCameraAccess;
use App\Services\Attendance\AttendanceLiveWatchService;
use App\Services\Attendance\AttendanceService;
use App\Support\AttendanceAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Camera Access page: the President (and software5@5core.com) decide who may use the employee camera.
 * Everyone is allowed unless switched off here; a switched-off employee sees a disabled Enable Camera button.
 */
class AttendanceCameraAccessController extends Controller
{
    public function __construct(
        private readonly AttendanceCameraAccess $access,
        private readonly AttendanceService $attendanceService,
        private readonly AttendanceLiveWatchService $liveWatchService,
    ) {}

    public function index(Request $request)
    {
        abort_unless(AttendanceAccess::canViewEmployeeCamera(), 403);

        $blocked = $this->access->blocked();
        $employees = $this->attendanceService
            ->monitorableEmployees(AttendanceAccess::viewableUserIds())
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'designation' => $u->designation,
                'avatar_url' => $u->avatar ?: asset('images/users/avatar-2.jpg'),
                'allowed' => ! array_key_exists((int) $u->id, $blocked),
                'camera_on' => $this->liveWatchService->cameraFlagged((int) $u->id),
            ])
            ->values();

        return view('attendance.camera-access', [
            'title' => 'Camera Access',
            'employees' => $employees,
        ]);
    }

    /** Which employees have their camera ON right now (polled by the page). */
    public function status(): JsonResponse
    {
        abort_unless(AttendanceAccess::canViewEmployeeCamera(), 403);

        $on = $this->attendanceService
            ->monitorableEmployees(AttendanceAccess::viewableUserIds())
            ->filter(fn (User $u) => $this->liveWatchService->cameraFlagged((int) $u->id))
            ->pluck('id')
            ->values();

        return response()->json(['ok' => true, 'on' => $on]);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        abort_unless(AttendanceAccess::canViewEmployeeCamera(), 403);
        abort_unless(AttendanceAccess::canViewUser((int) $user->id), 403);

        $data = $request->validate(['allowed' => 'required|boolean']);
        $allowed = (bool) $data['allowed'];

        $this->access->setAllowed((int) $user->id, $allowed, (int) $request->user()->id);

        return response()->json(['ok' => true, 'user_id' => $user->id, 'allowed' => $allowed]);
    }
}
