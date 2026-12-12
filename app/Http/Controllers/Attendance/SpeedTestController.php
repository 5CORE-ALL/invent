<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Services\Attendance\SpeedTestService;
use App\Support\AttendanceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class SpeedTestController extends Controller
{
    public function index(Request $request, SpeedTestService $tests)
    {
        abort_unless(AttendanceAccess::canViewSummary($request->user()), 403);
        $timezone = config('attendance.timeline_timezone');
        if (! $request->expectsJson()) {
            return view('attendance.speed-test', compact('timezone'));
        }

        $query = $tests->results();
        $search = trim((string) $request->string('search')->limit(100));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('users.name', 'like', "%{$search}%")->orWhere('users.email', 'like', "%{$search}%");
            });
        }

        $sort = $request->input('sort.0.field');
        $columns = ['name', 'email', 'completed_at', 'download_mbps', 'upload_mbps', 'latency_ms'];
        if (in_array($sort, $columns, true)) {
            $query->orderBy($sort, $request->input('sort.0.dir') === 'asc' ? 'asc' : 'desc');
        }
        $page = $query->latest('completed_at')->latest('speed_tests.id')->paginate(50);
        foreach ($page as $row) {
            $row->completed_at = Carbon::parse($row->completed_at, 'UTC')->tz($timezone)->format('Y-m-d H:i:s T');
            $row->alert = $row->alert_sent_at ? 'Sent' : 'Pending';
            unset($row->alert_sent_at);
        }

        return response()->json(['data' => $page->items(), 'last_page' => $page->lastPage(), 'last_row' => $page->total()]);
    }
}
