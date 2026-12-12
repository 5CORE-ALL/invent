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

        $query = $tests->report();
        $search = trim((string) $request->string('search')->limit(100));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('users.name', 'like', "%{$search}%")->orWhere('users.email', 'like', "%{$search}%");
            });
        }

        $sort = $request->input('sort.0.field');
        $direction = $request->input('sort.0.dir') === 'asc' ? 'asc' : 'desc';
        $columns = ['name', 'email', 'download_mbps', 'upload_mbps', 'latency_ms'];
        if ($sort === 'tested_at') {
            $query->orderByRaw('COALESCE(completed_at, scheduled_at) '.$direction);
        } elseif (in_array($sort, $columns, true)) {
            $query->orderBy($sort, $direction);
        }
        $page = $query->orderByRaw('COALESCE(completed_at, scheduled_at) DESC')->latest('speed_tests.id')->paginate(50);
        foreach ($page as $row) {
            $when = $row->completed_at ?: $row->scheduled_at;
            $row->tested_at = Carbon::parse($when, 'UTC')->tz($timezone)->format('Y-m-d H:i:s T');
            if ($row->completed_at) {
                $row->status = 'Done';
                $row->alert = $row->alert_sent_at ? 'Sent' : 'Pending';
            } else {
                $row->status = $row->started_at ? 'Running' : 'Scheduled';
                $row->alert = '';
            }
            unset($row->alert_sent_at, $row->scheduled_at, $row->started_at, $row->completed_at);
        }

        return response()->json(['data' => $page->items(), 'last_page' => $page->lastPage(), 'last_row' => $page->total()]);
    }
}
