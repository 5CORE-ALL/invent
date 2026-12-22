<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\AttendanceAiFlag;
use App\Models\AttendanceDailySummary;
use App\Models\AttendancePolicy;
use App\Models\User;
use App\Services\Attendance\AttendanceAiMisuseService;
use App\Services\Attendance\AttendanceAnalysisService;
use App\Services\Attendance\AttendanceCheckupService;
use App\Services\Attendance\AttendanceService;
use App\Services\Attendance\AttendanceTimelineService;
use App\Support\AttendanceAccess;
use App\Support\AttendanceAgentRelease;
use App\Support\AttendanceFraudAlerts;
use App\Support\AttendanceMacBuilds;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AttendanceMonitorController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendanceService,
        private readonly AttendanceAnalysisService $analysisService,
        private readonly AttendanceAiMisuseService $aiMisuseService,
        private readonly AttendanceTimelineService $timelineService,
        private readonly AttendanceCheckupService $checkupService,
    ) {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        abort_unless(AttendanceAccess::canMonitor(), 403, 'You do not have access to the attendance monitor.');

        $team = $request->input('team', 'all');
        $timezone = $request->input('timezone', AttendanceTimelineService::defaultTimezone());
        $dayReset = $request->input('day_reset', AttendanceTimelineService::defaultDayReset($timezone));
        $date = $request->input('date', AttendanceTimelineService::currentDate($timezone, $dayReset));

        $viewableIds = AttendanceAccess::viewableUserIds();
        $employees = $this->attendanceService->monitorableEmployees($viewableIds);

        if ($team !== 'all') {
            $employees = $employees->filter(fn (User $u) => (string) $u->designation === $team)->values();
        }

        $teams = $this->attendanceService->monitorableEmployees($viewableIds)
            ->pluck('designation')
            ->filter()
            ->unique()
            ->sort()
            ->values();

        $timeline = $this->timelineService->teamTimeline($employees, $date, $timezone, $dayReset);

        return view('attendance.monitor', [
            'title' => 'Team Timeline',
            'date' => $date,
            'team' => $team,
            'timezone' => $timezone,
            'day_reset' => $dayReset,
            'teams' => $teams,
            'timeline' => $timeline,
            'can_admin' => AttendanceAccess::canAdmin(),
        ]);
    }

    public function employeeDetail(Request $request, User $user)
    {
        abort_unless(AttendanceAccess::canViewUser($user->id), 403);

        $timezone = $request->input('timezone', AttendanceTimelineService::defaultTimezone());
        $dayReset = $request->input('day_reset', AttendanceTimelineService::defaultDayReset($timezone));

        [$from, $to, $periodKey] = $this->resolveEmployeePeriod($request, $timezone);

        // `$to` can be the calendar date while the attendance day is still the previous date
        // (before the 23:00 PT reset). Captures and the live header follow the day in progress.
        $date = AttendanceTimelineService::clampDateToCurrentAttendanceDay($to, $timezone, $dayReset);

        $period = $this->timelineService->employeePeriodStats($user, $from, $to, $timezone, $dayReset);
        $day = $this->timelineService->employeeDayDetail($user, $date, $timezone, $dayReset);
        $activityDays = $this->timelineService->employeePeriodDayRows($user, $from, $to, $timezone, $dayReset);
        $desktopApps = $this->timelineService->employeePeriodDesktopUsage($user, $from, $to, $timezone);

        $policy = AttendancePolicy::resolveForUser($user);

        $periodOptions = $this->employeePeriodOptions($timezone);

        // Fraud checkup: every open finding (even low severity, which does not raise the triangle).
        $fraudDetail = AttendanceFraudAlerts::detailForUser((int) $user->id);

        return view('attendance.employee-detail', [
            'fraud_alert' => AttendanceFraudAlerts::forUsers([(int) $user->id])[(int) $user->id] ?? null,
            'fraud_detail' => $fraudDetail,
            'lookback_days' => (int) config('attendance.checkup.lookback_days', 30),
            'can_review_flags' => AttendanceAccess::canAdmin(),
            'title' => $user->name.' — Activity',
            'employee' => $user,
            'day' => $day,
            'activity_days' => $activityDays,
            'day_alerts' => AttendanceAccess::canSeeFraudAlerts()
                ? AttendanceFraudAlerts::openFlagsByDate((int) $user->id, $from, $to)
                : [],
            'period' => $period,
            'desktop_apps' => $desktopApps,
            'date' => $date,
            'from' => $from,
            'to' => $to,
            'period_key' => $periodKey,
            'period_options' => $periodOptions,
            'timezone' => $timezone,
            'day_reset' => $dayReset,
            'policy' => $policy,
        ]);
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function resolveEmployeePeriod(Request $request, string $timezone): array
    {
        $now = now()->timezone($timezone);
        $today = AttendanceTimelineService::currentDate(
            $timezone,
            $request->input('day_reset', AttendanceTimelineService::defaultDayReset($timezone)),
        );
        $period = $request->input('period');

        if (! $period) {
            if ($request->has('date') && ! $request->has('from') && ! $request->has('to') && ! $request->has('month')) {
                $day = (string) $request->input('date', $today);

                return [$day, $day, $day === $today ? 'today' : 'custom'];
            }

            $legacyMonth = $request->input('month');
            if ($legacyMonth && preg_match('/^\d{4}-\d{2}$/', (string) $legacyMonth)) {
                $start = Carbon::parse($legacyMonth.'-01', $timezone);
                $from = $start->copy()->startOfMonth()->toDateString();
                $to = $start->copy()->endOfMonth()->toDateString();
                if ($legacyMonth === $now->format('Y-m')) {
                    $to = $today;
                }

                return [$from, $to, 'custom'];
            } elseif ($request->has('from') || $request->has('to')) {
                $period = 'custom';
            } else {
                $period = 'today';
            }
        }

        if ($period === 'today') {
            return [$today, $today, 'today'];
        }

        if ($period === 'yesterday') {
            $day = Carbon::parse($today, $timezone)->subDay()->toDateString();

            return [$day, $day, 'yesterday'];
        }

        // "This week" was replaced by rolling windows; old links with period=week open Last 7 days.
        if ($period === 'last_7' || $period === 'week') {
            return [Carbon::parse($today, $timezone)->subDays(6)->toDateString(), $today, 'last_7'];
        }

        if ($period === 'last_30') {
            return [Carbon::parse($today, $timezone)->subDays(29)->toDateString(), $today, 'last_30'];
        }

        if ($period === 'month') {
            return [
                $now->copy()->startOfMonth()->toDateString(),
                $today,
                'month',
            ];
        }

        if ($period === 'prev_month') {
            $prev = $now->copy()->subMonth();

            return [
                $prev->copy()->startOfMonth()->toDateString(),
                $prev->copy()->endOfMonth()->toDateString(),
                'prev_month',
            ];
        }

        if (preg_match('/^\d{4}-\d{2}$/', (string) $period)) {
            $start = Carbon::parse($period.'-01', $timezone);
            $from = $start->copy()->startOfMonth()->toDateString();
            $to = $start->copy()->endOfMonth()->toDateString();
            if ($period === $now->format('Y-m')) {
                $to = $today;
            }

            return [$from, $to, 'custom'];
        }

        $to = $request->input('to', $today);
        $from = $request->input('from', Carbon::parse($to)->subDays(6)->toDateString());
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to, 'custom'];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function employeePeriodOptions(string $timezone): array
    {
        $prevMonth = now()->timezone($timezone)->subMonth();

        return [
            ['value' => 'today', 'label' => 'Today'],
            ['value' => 'yesterday', 'label' => 'Yesterday'],
            ['value' => 'last_7', 'label' => 'Last 7 days'],
            ['value' => 'last_30', 'label' => 'Last 30 days'],
            ['value' => 'month', 'label' => 'This month'],
            ['value' => 'prev_month', 'label' => 'Previous month ('.$prevMonth->format('F Y').')'],
            ['value' => 'custom', 'label' => 'Custom range'],
        ];
    }

    public function employeeTimeline(Request $request, User $user): JsonResponse
    {
        abort_unless(AttendanceAccess::canViewUser($user->id), 403);

        $timezone = $request->input('timezone', AttendanceTimelineService::defaultTimezone());
        $dayReset = $request->input('day_reset', AttendanceTimelineService::defaultDayReset($timezone));
        [$from, $to] = $this->resolveEmployeePeriod($request, $timezone);
        $activity = $this->timelineService->employeePeriodDayRows($user, $from, $to, $timezone, $dayReset);

        return response()->json([
            'name' => $user->name,
            'from' => $from,
            'to' => $to,
            'timezone' => $timezone,
            'day_reset' => $dayReset,
            'full_url' => route('attendance.employee', $user).'?period=custom&from='.$from.'&to='.$to,
            'days' => $activity['days'] ?? [],
            'axis_hours' => $activity['axis_hours'] ?? [],
            'range_label' => $activity['range_label'] ?? '',
        ]);
    }

    public function employeeScreenshots(Request $request, User $user): JsonResponse
    {
        abort_unless(AttendanceAccess::canViewUser($user->id), 403);

        $timezone = $request->input('timezone', AttendanceTimelineService::defaultTimezone());
        $dayReset = $request->input('day_reset', AttendanceTimelineService::defaultDayReset($timezone));
        $date = AttendanceTimelineService::clampDateToCurrentAttendanceDay(
            (string) $request->input('date', AttendanceTimelineService::currentDate($timezone, $dayReset)),
            $timezone,
            $dayReset,
        );
        $page = max(1, (int) $request->input('page', 1));

        return response()->json(
            $this->timelineService->employeeScreenshots($user, $date, $page, $timezone, $dayReset)
        );
    }

    public function employeeCaptures(Request $request, User $user)
    {
        abort_unless(AttendanceAccess::canViewUser($user->id), 403);

        $timezone = $request->input('timezone', AttendanceTimelineService::defaultTimezone());
        $dayReset = $request->input('day_reset', AttendanceTimelineService::defaultDayReset($timezone));
        $date = AttendanceTimelineService::clampDateToCurrentAttendanceDay(
            (string) $request->input('date', AttendanceTimelineService::currentDate($timezone, $dayReset)),
            $timezone,
            $dayReset,
        );
        $page = $this->timelineService->employeeScreenshots($user, $date, 1, $timezone, $dayReset);

        return view('attendance.employee-captures', [
            'title' => $user->name.' — Screen captures',
            'employee' => $user,
            'date' => $date,
            'timezone' => $timezone,
            'day_reset' => $dayReset,
            'screenshots' => $page['screenshots'],
            'screenshot_total' => $page['total'],
            'screenshot_has_more' => $page['has_more'],
            'timeline_url' => url('/attendance/employee/'.$user->id).'?period=custom&from='.$date.'&to='.$date.'&timezone='.$timezone.'&day_reset='.$dayReset,
            'shots_api' => url('/attendance/employee/'.$user->id.'/screenshots'),
        ]);
    }

    public function agentDownload(Request $request)
    {
        abort_unless(AttendanceAccess::canSeeMenu(), 403);

        $installer = $this->resolveAgentInstaller();
        $agentStatus = $this->attendanceService->desktopAgentStatusForUser($request->user());
        $chinaInstaller = public_path('downloads/5core-attendance-setup-cn.exe');
        $agentOs = strtolower((string) ($agentStatus['os_name'] ?? ''));
        // A Mac browser also counts: someone opening this page on a Mac needs the DMG, not the Windows .exe.
        $browserIsMac = str_contains(strtolower((string) $request->userAgent()), 'macintosh');
        $agentIsMac = $agentOs === 'darwin' || str_starts_with($agentOs, 'mac') || $browserIsMac;
        $macDownloads = $this->macDownloadViewData();
        $macForUpdate = $agentIsMac && $macDownloads !== [] ? $macDownloads[0] : null;

        return view('attendance.agent-download', [
            'china_download_url' => AttendanceAgentRelease::published()
                ? route('attendance.agent.download')
                : (is_file($chinaInstaller) ? asset('downloads/5core-attendance-setup-cn.exe').'?v='.filemtime($chinaInstaller) : null),
            'title' => 'Desktop Agent',
            'agent_version' => $agentStatus['latest_version'],
            'server_url' => rtrim((string) config('app.url'), '/'),
            'download_available' => $installer !== null,
            'download_url' => $installer ? route('attendance.agent.download') : null,
            'download_filename' => config('attendance.agent_download_filename', '5Core-Attendance-Setup.exe'),
            'agent_is_mac' => $agentIsMac,
            'agent_platform' => $agentIsMac ? 'mac' : 'windows',
            'mac_downloads' => $macDownloads,
            'update_download_url' => $macForUpdate['url'] ?? ($installer ? route('attendance.agent.download') : null),
            'screenshots_enabled' => (bool) config('attendance.screenshots_enabled', true),
            'agent_has_installed' => $agentStatus['has_installed'],
            'agent_update_available' => $agentStatus['update_available'],
            'agent_up_to_date' => $agentStatus['up_to_date'],
            'agent_installed_version' => $agentStatus['installed_version'],
            'agent_latest_version' => $agentStatus['latest_version'],
        ]);
    }

    public function agentInstallerDownload(): BinaryFileResponse
    {
        abort_unless(AttendanceAccess::canSeeMenu(), 403);

        $installer = $this->resolveAgentInstaller();
        abort_unless($installer, 404, 'The desktop agent installer is not available yet. Please contact IT.');

        return response()->download(
            $installer,
            (string) config('attendance.agent_download_filename', '5Core-Attendance-Setup.exe'),
            ['Cache-Control' => 'private, no-store'],
        );
    }

    public function agentMacDownload(string $arch): BinaryFileResponse
    {
        abort_unless(AttendanceAccess::canSeeMenu(), 403);

        $arch = strtolower($arch);
        abort_unless(in_array($arch, AttendanceMacBuilds::ARCHS, true), 404, 'Unknown Mac architecture.');

        $build = AttendanceMacBuilds::located()[$arch] ?? null;
        abort_unless($build, 404, 'The Mac build is not available yet. Please contact IT.');

        return response()->download($build['path'], $build['filename'], [
            'Content-Type' => AttendanceMacBuilds::mime($build['format']),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function macDownloadViewData(): array
    {
        $rows = [];
        foreach (AttendanceMacBuilds::forDisplay(AttendanceMacBuilds::located()) as $build) {
            $rows[] = $build + [
                'url' => route('attendance.agent.download.mac', ['arch' => $build['arch']]),
            ];
        }

        return $rows;
    }

    public function markAgentUninstalled(Request $request)
    {
        abort_unless(AttendanceAccess::canSeeMenu(), 403);

        $this->attendanceService->markDesktopAgentUninstalled($request->user());

        // Clear snooze keys are client-side; flash is enough for portal UX.
        return redirect()
            ->route('attendance.agent')
            ->with('success', 'Marked as not installed. Update prompts are hidden until you install and open the app again.');
    }

    private function resolveAgentInstaller(): ?string
    {
        if ($release = AttendanceAgentRelease::published()) {
            return $release['windows'];
        }

        $configured = config('attendance.agent_installer_path');
        if (is_string($configured) && $configured !== '' && is_file($configured)) {
            return $configured;
        }

        $public = public_path('downloads/5core-attendance-setup.exe');
        if (is_file($public)) {
            return $public;
        }

        $distDir = base_path('attendance-agent/dist');
        if (! is_dir($distDir)) {
            return null;
        }

        $matches = glob($distDir.DIRECTORY_SEPARATOR.'*Setup*.exe') ?: [];
        if ($matches === []) {
            $matches = glob($distDir.DIRECTORY_SEPARATOR.'*.exe') ?: [];
        }

        if ($matches === []) {
            return null;
        }

        usort($matches, fn (string $a, string $b) => filemtime($b) <=> filemtime($a));

        return $matches[0];
    }

    public function teamData(Request $request): JsonResponse
    {
        abort_unless(AttendanceAccess::canMonitor(), 403);

        $team = $request->input('team', 'all');
        $timezone = $request->input('timezone', AttendanceTimelineService::defaultTimezone());
        $dayReset = $request->input('day_reset', AttendanceTimelineService::defaultDayReset($timezone));
        $date = $request->input('date', AttendanceTimelineService::currentDate($timezone, $dayReset));
        $viewableIds = AttendanceAccess::viewableUserIds();

        $employees = $this->attendanceService->monitorableEmployees($viewableIds);
        if ($team !== 'all') {
            $employees = $employees->filter(fn (User $u) => (string) $u->designation === $team)->values();
        }

        return response()->json($this->timelineService->teamTimeline($employees, $date, $timezone, $dayReset));
    }

    public function analyzeDay(Request $request, User $user): JsonResponse
    {
        abort_unless(AttendanceAccess::canAdmin() || AttendanceAccess::canViewUser($user->id), 403);

        $date = $request->input('date', now()->toDateString());
        $result = $this->aiMisuseService->analyzeUserDay($user, $date, true);

        return response()->json([
            'ok' => true,
            'risk_score' => $result['risk_score'],
            'flags_count' => count($result['flags']),
            'summary' => $result['summary'],
        ]);
    }

    /**
     * Run the fraud checkup for one executive right now (instead of waiting for the hourly run).
     */
    public function checkupUser(Request $request, User $user): JsonResponse
    {
        abort_unless(AttendanceAccess::canAdmin() || AttendanceAccess::canViewUser($user->id), 403);

        $days = max(1, min(14, (int) $request->input('days', config('attendance.checkup.lookback_days', 7))));
        $failed = 0;
        $raised = $this->checkupService->runForUser($user, $days, $failed);

        return response()->json([
            'ok' => $failed === 0,
            'flags_raised' => $raised,
            'failed' => $failed,
            'alert' => $this->checkupService->alertFor($user),
        ]);
    }

    public function reviewFlag(Request $request, AttendanceAiFlag $flag): JsonResponse
    {
        abort_unless(AttendanceAccess::canAdmin(), 403);
        abort_unless(AttendanceAccess::canViewUser($flag->user_id), 403);

        $validated = $request->validate([
            'status' => 'required|in:reviewed,dismissed',
            'review_notes' => 'nullable|string|max:2000',
        ]);

        $flag->update([
            'status' => $validated['status'],
            'review_notes' => $validated['review_notes'] ?? null,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        return response()->json(['ok' => true, 'flag' => $flag->fresh()]);
    }

    public function policies()
    {
        abort_unless(AttendanceAccess::canAdmin(), 403);

        $policies = AttendancePolicy::query()
            ->with('designation:id,name')
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        $designations = \App\Models\Designation::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);

        return view('attendance.policies', [
            'title' => 'Attendance Policies',
            'policies' => $policies,
            'designations' => $designations,
        ]);
    }

    public function storePolicy(Request $request): JsonResponse
    {
        abort_unless(AttendanceAccess::canAdmin(), 403);

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'designation_id' => 'nullable|exists:designations,id',
            'expected_start' => 'required|date_format:H:i',
            'expected_end' => 'required|date_format:H:i',
            'grace_minutes' => 'nullable|integer|min:0|max:120',
            'min_daily_hours' => 'nullable|numeric|min:1|max:16',
            'max_idle_minutes_per_hour' => 'nullable|integer|min:5|max:60',
            'min_active_percent' => 'nullable|integer|min:20|max:100',
            'wfh_allowed' => 'nullable|boolean',
            'monitoring_enabled' => 'nullable|boolean',
            'is_default' => 'nullable|boolean',
        ]);

        if (! empty($validated['is_default'])) {
            AttendancePolicy::query()->update(['is_default' => false]);
        }

        $policy = AttendancePolicy::create([
            'name' => $validated['name'],
            'designation_id' => $validated['designation_id'] ?? null,
            'expected_start' => $validated['expected_start'],
            'expected_end' => $validated['expected_end'],
            'grace_minutes' => $validated['grace_minutes'] ?? 15,
            'min_daily_hours' => $validated['min_daily_hours'] ?? 8,
            'max_idle_minutes_per_hour' => $validated['max_idle_minutes_per_hour'] ?? 15,
            'min_active_percent' => $validated['min_active_percent'] ?? 60,
            'wfh_allowed' => $validated['wfh_allowed'] ?? true,
            'monitoring_enabled' => $validated['monitoring_enabled'] ?? true,
            'is_default' => $validated['is_default'] ?? false,
            'is_active' => true,
        ]);

        return response()->json(['ok' => true, 'policy' => $policy]);
    }
}
