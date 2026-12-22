<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\AttendanceDevice;
use App\Models\AttendanceScreenshot;
use App\Models\AttendanceSession;
use App\Models\User;
use App\Services\Attendance\AttendanceAssignTaskService;
use App\Services\Attendance\AttendanceCameraAccess;
use App\Services\Attendance\AttendanceChatReplyService;
use App\Services\Attendance\AttendanceDarService;
use App\Services\Attendance\AttendanceDeviceService;
use App\Services\Attendance\AttendanceDoneTasksService;
use App\Services\Attendance\AttendanceLiveWatchService;
use App\Services\Attendance\AttendanceOverdueService;
use App\Services\Attendance\AttendanceScreenshotService;
use App\Services\Attendance\AttendanceService;
use App\Services\Attendance\AttendanceTaskReminderService;
use App\Services\Attendance\SpeedTestService;
use App\Support\AttendanceAccess;
use App\Support\AttendanceAgentRelease;
use App\Support\AttendanceForceLogout;
use App\Support\UserAccountStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;

class AttendanceAgentController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendanceService,
        private readonly AttendanceDeviceService $deviceService,
        private readonly AttendanceScreenshotService $screenshotService,
        private readonly AttendanceLiveWatchService $liveWatchService,
        private readonly AttendanceDarService $darService,
    ) {}

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
            'machine_id' => 'required|string|max:120',
            'device_name' => 'nullable|string|max:120',
            'os_name' => 'nullable|string|max:50',
            'os_version' => 'nullable|string|max:100',
            'agent_version' => 'nullable|string|max:30',
        ]);

        $user = User::query()->where('email', $validated['email'])->first();
        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => ['Invalid credentials.']]);
        }

        return $this->issueAgentToken($user, $validated);
    }

    /**
     * Start Google sign-in for the desktop agent via the system browser.
     * Reuses the portal's web Google OAuth client (same as inventory login).
     */
    public function googleAuthStart(Request $request): RedirectResponse
    {
        $redirectUri = (string) $request->query('redirect_uri', '');
        $state = (string) $request->query('state', '');

        if ($state === '' || strlen($state) > 128) {
            abort(422, 'Invalid state.');
        }

        if (! preg_match('#^http://(127\.0\.0\.1|localhost):\d+(/callback)?$#', $redirectUri)) {
            abort(422, 'Invalid redirect URI.');
        }

        if (Auth::check()) {
            $user = Auth::user();
            if (! ($user->is_active ?? true)) {
                return self::desktopAgentLoopbackRedirect($redirectUri, $state, error: 'account_inactive');
            }

            return self::desktopAgentLoopbackRedirect($redirectUri, $state, user: $user);
        }

        if (! config('services.google.client_id') || ! config('services.google.client_secret')) {
            abort(500, 'Google sign-in is not configured on the server.');
        }

        $request->session()->put('desktop_agent_oauth', [
            'redirect_uri' => $redirectUri,
            'state' => $state,
        ]);

        return Socialite::driver('google')->redirect();
    }

    public function googleLogin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => 'required|string',
            'redirect_uri' => 'required|string|max:255',
            'machine_id' => 'required|string|max:120',
            'device_name' => 'nullable|string|max:120',
            'os_name' => 'nullable|string|max:50',
            'os_version' => 'nullable|string|max:100',
            'agent_version' => 'nullable|string|max:30',
        ]);

        // The loopback redirect URI is attacker-influenced input; restrict it to
        // localhost so it can only ever point back at the agent's own temporary server.
        if (! preg_match('#^http://(127\.0\.0\.1|localhost):\d+(/|$)#', $validated['redirect_uri'])) {
            throw ValidationException::withMessages(['redirect_uri' => ['Invalid redirect URI.']]);
        }

        // Preferred path: one-time code from portal Google OAuth (web Socialite).
        $cached = Cache::pull('desktop_agent_oauth_'.$validated['code']);
        if (is_array($cached) && ! empty($cached['user_id'])) {
            $user = User::query()->find($cached['user_id']);
            if (! $user) {
                throw ValidationException::withMessages(['email' => ['Google sign-in expired. Please try again.']]);
            }
            if (! ($user->is_active ?? true)) {
                throw ValidationException::withMessages(['email' => ['This account is inactive. Contact an administrator.']]);
            }

            return $this->issueAgentToken($user, $validated);
        }

        // Legacy path: direct desktop OAuth client (GOOGLE_DESKTOP_* credentials).
        $clientId = config('services.google_desktop.client_id');
        $clientSecret = config('services.google_desktop.client_secret');
        if (! $clientId || ! $clientSecret) {
            throw ValidationException::withMessages(['email' => ['Google sign-in failed. Please try again.']]);
        }

        try {
            $googleUser = Socialite::buildProvider(GoogleProvider::class, [
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'redirect' => $validated['redirect_uri'],
            ])->stateless()->user();
        } catch (\Throwable $e) {
            throw ValidationException::withMessages(['email' => ['Google sign-in failed. Please try again.']]);
        }

        if (! $googleUser || ! $googleUser->email) {
            throw ValidationException::withMessages(['email' => ['Google account has no email.']]);
        }

        $user = User::query()
            ->where('email', $googleUser->email)
            ->orWhere('google_id', $googleUser->id)
            ->first();

        if ($user) {
            if (! ($user->is_active ?? true)) {
                throw ValidationException::withMessages(['email' => ['This account is inactive. Contact an administrator.']]);
            }
            if (empty($user->google_id)) {
                $user->update(['google_id' => $googleUser->id]);
            }
        } else {
            $given = $googleUser->user['given_name'] ?? '';
            $family = $googleUser->user['family_name'] ?? '';
            $fullName = trim($given.($given && $family ? ' ' : '').$family);
            if ($fullName === '') {
                $fullName = $googleUser->name ?? explode('@', $googleUser->email)[0];
            }

            $user = User::create([
                'name' => $fullName,
                'email' => $googleUser->email,
                'google_id' => $googleUser->id,
                'password' => bcrypt(Str::random(24)),
                'email_verified_at' => now(),
            ]);
        }

        return $this->issueAgentToken($user, $validated);
    }

    /**
     * After portal Google OAuth succeeds, send the desktop agent a one-time code
     * via its loopback listener (when a desktop sign-in was in progress).
     */
    public static function completeDesktopGoogleIfPending(User $user): ?RedirectResponse
    {
        $pending = session()->pull('desktop_agent_oauth');
        if (! is_array($pending) || empty($pending['redirect_uri']) || empty($pending['state'])) {
            return null;
        }

        return self::desktopAgentLoopbackRedirect(
            (string) $pending['redirect_uri'],
            (string) $pending['state'],
            user: $user,
        );
    }

    public static function failDesktopGoogleIfPending(string $error): ?RedirectResponse
    {
        $pending = session()->pull('desktop_agent_oauth');
        if (! is_array($pending) || empty($pending['redirect_uri']) || empty($pending['state'])) {
            return null;
        }

        return self::desktopAgentLoopbackRedirect(
            (string) $pending['redirect_uri'],
            (string) $pending['state'],
            error: $error,
        );
    }

    private static function desktopAgentLoopbackRedirect(
        string $redirectUri,
        string $state,
        ?User $user = null,
        ?string $error = null,
    ): RedirectResponse {
        $params = ['state' => $state];

        if ($error) {
            $params['error'] = $error;
        } elseif ($user) {
            $code = Str::random(64);
            Cache::put('desktop_agent_oauth_'.$code, [
                'user_id' => $user->id,
            ], now()->addMinutes(5));
            $params['code'] = $code;
        } else {
            $params['error'] = 'sign_in_failed';
        }

        $separator = str_contains($redirectUri, '?') ? '&' : '?';

        return redirect()->away($redirectUri.$separator.http_build_query($params));
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function issueAgentToken(User $user, array $validated): JsonResponse
    {
        if (UserAccountStatus::for($user) === UserAccountStatus::INACTIVE) {
            throw ValidationException::withMessages(['email' => ['This account is inactive. Contact an administrator.']]);
        }

        abort_unless(AttendanceAccess::isInternalEmployee($user), 403, 'Attendance agent is for internal team members only.');

        $device = $this->deviceService->registerOrUpdate($user, $validated);

        // One live token per machine, and no token at all for machines that are no longer active
        // (a login on the new hire's PC must not let a forgotten agent elsewhere keep uploading).
        $activeMachineIds = AttendanceDevice::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->pluck('machine_id')
            ->map(fn ($id) => 'attendance-agent-'.$id)
            ->all();
        $user->tokens()
            ->where('name', 'like', 'attendance-agent-%')
            ->where(function ($q) use ($activeMachineIds, $device) {
                $q->whereNotIn('name', $activeMachineIds)
                    ->orWhere('name', 'attendance-agent-'.$device->machine_id)
                    ->orWhere('created_at', '<', now()->subDays(90));
            })
            ->delete();

        $token = $user->createToken('attendance-agent-'.$device->machine_id, ['attendance:agent'])->plainTextToken;
        AttendanceForceLogout::clear($user);

        return response()->json([
            'ok' => true,
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
            'device' => [
                'id' => $device->id,
                'machine_id' => $device->machine_id,
            ],
            'config' => $this->agentConfig(),
        ]);
    }

    public function config(Request $request): JsonResponse
    {
        $user = $request->user();
        $device = $this->resolveDevice($request);
        $installedVersion = $request->input('agent_version') ?: $device?->agent_version;

        return response()->json($this->withLiveWatch([
            'ok' => true,
            'config' => $this->agentConfig(),
            'agent_update' => $this->attendanceService->agentUpdatePayload(
                is_string($installedVersion) ? $installedVersion : null
            ),
        ], $user, $device));
    }

    public function status(Request $request): JsonResponse
    {
        $user = $request->user();
        $device = $this->resolveDevice($request);
        $session = $this->attendanceService->activeSession($user);

        if ($device) {
            $this->deviceService->touch($device, $request->input('agent_version'));
        }

        // A session clocked in from another machine is not reported as this machine's session,
        // otherwise the agent here would start capturing the screen of whoever is at this PC.
        $boundDeviceId = (int) ($session?->attendance_device_id ?? 0);
        $sessionElsewhere = $session && $boundDeviceId > 0 && $boundDeviceId !== (int) ($device?->id ?? 0);
        if ($sessionElsewhere) {
            $session = null;
        }

        $installedVersion = $request->input('agent_version') ?: $device?->agent_version;

        return response()->json($this->withLiveWatch([
            'ok' => true,
            'has_session' => (bool) $session,
            'session_on_other_device' => (bool) $sessionElsewhere,
            'session' => $session ? [
                'id' => $session->id,
                'status' => $session->status,
                'started_at' => $session->started_at->toIso8601String(),
                'active_seconds' => $session->total_active_seconds,
                'idle_seconds' => $session->total_idle_seconds,
                'break_seconds' => $session->total_break_seconds,
                'activity_state' => $session->last_activity_state ?? ($session->status === 'paused' ? 'break' : 'working'),
            ] : null,
            'today' => $this->attendanceService->todayStats($user),
            'config' => $this->agentConfig(),
            'agent_update' => $this->attendanceService->agentUpdatePayload(
                is_string($installedVersion) ? $installedVersion : null
            ),
        ], $user, $device));
    }

    public function clockIn(Request $request): JsonResponse
    {
        $user = $request->user();
        $device = $this->resolveDevice($request);

        // Gate new shifts only. Heartbeat, break/resume, DAR and clock-out stay available.
        // Check the running executable rather than the last version stored for this PC.
        $update = $this->attendanceService->agentUpdatePayload($request->header('X-Agent-Version'));
        if ($update['required']) {
            return response()->json([
                'ok' => false,
                'code' => 'agent_update_required',
                'message' => $update['message'],
                'agent_update' => $update,
            ], 426);
        }

        $validated = $request->validate([
            'work_location' => 'nullable|in:wfh,office,hybrid',
        ]);

        // The timer does not start unless the camera is ON (for employees without a camera-off approval).
        if ($this->cameraAccess()->isRequiredFor((int) $user->id) && ! $this->liveWatchService->cameraFlagged((int) $user->id)) {
            return $this->cameraRequiredResponse();
        }

        try {
            $session = $this->attendanceService->clockIn(
                $user,
                $validated['work_location'] ?? 'wfh',
                $request->ip(),
                '5core-attendance-agent',
                $device?->id,
                'desktop'
            );
        } catch (\RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        $this->liveWatchService->cameraBindSession((int) $user->id, (int) $session->id);
        $this->liveWatchService->cameraClearMissing((int) $user->id);

        return response()->json([
            'ok' => true,
            'session' => [
                'id' => $session->id,
                'started_at' => $session->started_at->toIso8601String(),
                'status' => $session->status,
                'active_seconds' => $session->total_active_seconds,
                'idle_seconds' => $session->total_idle_seconds,
                'break_seconds' => $session->total_break_seconds,
                'activity_state' => $session->last_activity_state ?? 'working',
            ],
            'today' => $this->attendanceService->todayStats($user),
        ]);
    }

    /**
     * Today's DAR state for the desktop app's Clock Out flow, plus what the later popups need:
     * overdue figures still to be declared, Done tasks still to be cleared, colleagues to remind,
     * unread chats and whether a task was assigned today.
     */
    public function darStatus(Request $request, AttendanceOverdueService $overdueService, AttendanceDoneTasksService $doneTasksService, AttendanceTaskReminderService $reminderService, AttendanceChatReplyService $chatService, AttendanceAssignTaskService $assignService): JsonResponse
    {
        $version = $request->header('X-Agent-Version');
        $overdue = $overdueService->enforcedForAgent($version)
            ? $overdueService->pending($request->user())
            : null;
        $doneTasks = $doneTasksService->enforcedForAgent($version)
            ? $doneTasksService->pending($request->user())
            : null;
        $reminders = $reminderService->enforcedForAgent($version)
            ? $reminderService->pending($request->user())
            : null;

        $chats = $chatService->enforcedForAgent($version)
            ? $chatService->pending($request->user())
            : null;

        $assign = $assignService->enforcedForAgent($version)
            ? $assignService->pending($request->user())
            : null;

        return response()->json(
            ['ok' => true, 'overdue' => $overdue, 'done_tasks' => $doneTasks, 'task_reminders' => $reminders, 'chat_replies' => $chats, 'assign_task' => $assign]
                + $this->darService->status($request->user())
        );
    }

    /**
     * Asked by the desktop app just before Clock In, to remind the person to check and delete the Done
     * tasks they assigned. A reminder only: clock-in itself never depends on it.
     */
    public function startWorkCheck(Request $request, AttendanceDoneTasksService $doneTasksService): JsonResponse
    {
        $doneTasks = config('attendance.done_tasks.before_work', true)
            ? $doneTasksService->pending($request->user(), byOthersOnly: true)
            : null;

        return response()->json(['ok' => true, 'done_tasks' => $doneTasks]);
    }

    /**
     * "Send to all" in the Clock Out popup: a chat message to everyone with unfinished tasks from this person.
     */
    public function sendTaskReminders(Request $request, AttendanceTaskReminderService $reminderService): JsonResponse
    {
        $validated = $request->validate(['note' => 'nullable|string|max:500']);

        $result = $reminderService->send($request->user(), (string) ($validated['note'] ?? ''));

        return response()->json(['ok' => true, 'task_reminders' => $reminderService->pending($request->user())] + $result);
    }

    /**
     * The ticked "I will fix my overdue tasks" checkbox from the Clock Out popup.
     */
    public function overdueDeclare(Request $request, AttendanceOverdueService $overdueService): JsonResponse
    {
        $request->validate(
            ['accepted' => 'required|accepted'],
            ['accepted.*' => 'Please tick the declaration before submitting.'],
        );

        $overdueService->declare($request->user());

        return response()->json(['ok' => true]);
    }

    /**
     * File today's DAR (one row per task) from the desktop app.
     */
    public function darSubmit(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tasks' => 'required|array|min:1|max:50',
            'tasks.*.task' => 'required|string|max:2000',
            'tasks.*.time_taken' => 'nullable|numeric|min:0|max:1440',
        ], [
            'tasks.required' => 'Add at least one task to your DAR.',
            'tasks.*.task.required' => 'Describe each task in your DAR.',
        ]);

        $created = $this->darService->submit($request->user(), $validated['tasks']);
        if ($created === 0) {
            return response()->json(['ok' => false, 'message' => 'Add at least one task to your DAR.'], 422);
        }

        return response()->json(['ok' => true, 'created' => $created] + $this->darService->status($request->user()));
    }

    /**
     * Skipping is no longer allowed. The route stays because installed agents up to 1.5.3 still
     * show a "Skip for Today" button, and they display this message when it is pressed.
     */
    public function darSkip(): JsonResponse
    {
        return response()->json([
            'ok' => false,
            'message' => 'Skipping the DAR is no longer allowed. Please file your DAR to clock out.',
        ], 422);
    }

    public function clockOut(Request $request, AttendanceOverdueService $overdueService, AttendanceDoneTasksService $doneTasksService, AttendanceTaskReminderService $reminderService, AttendanceChatReplyService $chatService, AttendanceAssignTaskService $assignService): JsonResponse
    {
        if ($this->darService->enforcedForAgent($request->header('X-Agent-Version'))
            && ! $this->darService->status($request->user())['satisfied']) {
            return response()->json([
                'ok' => false,
                'dar_required' => true,
                'message' => 'Please file your DAR before clocking out.',
            ], 422);
        }

        $overdue = $overdueService->enforcedForAgent($request->header('X-Agent-Version'))
            ? $overdueService->pending($request->user())
            : null;
        if ($overdue !== null) {
            return response()->json([
                'ok' => false,
                'overdue_required' => true,
                'overdue' => $overdue,
                'message' => 'Please submit your overdue declaration before clocking out.',
            ], 422);
        }

        // `done_tasks_seen` = the popup was shown and the person chose to clock out anyway.
        $doneTasks = $doneTasksService->enforcedForAgent($request->header('X-Agent-Version'))
            ? $doneTasksService->pending($request->user())
            : null;
        if ($doneTasks !== null && ($doneTasks['must_clear'] || ! $request->boolean('done_tasks_seen'))) {
            return response()->json([
                'ok' => false,
                'done_tasks_required' => true,
                'done_tasks' => $doneTasks,
                'message' => $doneTasks['count'].' done task(s) you assigned are waiting to be cleared.',
            ], 422);
        }

        // `task_reminders_seen` = the popup was shown and the person chose to clock out without sending.
        $reminders = $reminderService->enforcedForAgent($request->header('X-Agent-Version'))
            ? $reminderService->pending($request->user())
            : null;
        if ($reminders !== null && ($reminders['must_send'] || ! $request->boolean('task_reminders_seen'))) {
            return response()->json([
                'ok' => false,
                'task_reminders_required' => true,
                'task_reminders' => $reminders,
                'message' => $reminders['people'].' colleague(s) still have to finish tasks you assigned.',
            ], 422);
        }

        // `chat_seen` = the popup was shown and the person chose to clock out without replying.
        $chats = $chatService->enforcedForAgent($request->header('X-Agent-Version'))
            ? $chatService->pending($request->user())
            : null;
        if ($chats !== null && ($chats['must_clear'] || ! $request->boolean('chat_seen'))) {
            return response()->json([
                'ok' => false,
                'chat_required' => true,
                'chat_replies' => $chats,
                'message' => $chats['chats'].' chat(s) are waiting for your reply.',
            ], 422);
        }

        // `assign_task_seen` = the reminder was shown; it never blocks beyond that.
        $assign = $assignService->enforcedForAgent($request->header('X-Agent-Version'))
            ? $assignService->pending($request->user())
            : null;
        if ($assign !== null && ! $request->boolean('assign_task_seen')) {
            return response()->json([
                'ok' => false,
                'assign_task_required' => true,
                'assign_task' => $assign,
                'message' => 'You have not assigned any task today.',
            ], 422);
        }

        $session = $this->attendanceService->clockOut($request->user(), $this->reportedTotals($request));
        $this->liveWatchService->cameraStop($request->user()->id);

        return response()->json([
            'ok' => (bool) $session,
            'session' => $session ? [
                'id' => $session->id,
                'ended_at' => $session->ended_at?->toIso8601String(),
            ] : null,
            'today' => $this->attendanceService->todayStats($request->user()),
        ]);
    }

    /**
     * Session totals as counted by the agent's own ticker (absent for agents older than 1.4.7).
     *
     * @return array{active_total_seconds?: int, idle_total_seconds?: int}
     */
    private function reportedTotals(Request $request): array
    {
        $validated = $request->validate([
            'active_total_seconds' => 'nullable|integer|min:0',
            'idle_total_seconds' => 'nullable|integer|min:0',
        ]);

        $totals = [];
        foreach (['active_total_seconds', 'idle_total_seconds'] as $key) {
            if (array_key_exists($key, $validated) && $validated[$key] !== null) {
                $totals[$key] = (int) $validated[$key];
            }
        }

        return $totals;
    }

    public function pause(Request $request): JsonResponse
    {
        $session = $this->attendanceService->pause($request->user(), $this->reportedTotals($request));
        $this->liveWatchService->cameraStop($request->user()->id);

        return response()->json([
            'ok' => (bool) $session,
            'status' => $session?->status,
            'session' => $session ? [
                'id' => $session->id,
                'status' => $session->status,
                'started_at' => $session->started_at->toIso8601String(),
                'active_seconds' => $session->total_active_seconds,
                'idle_seconds' => $session->total_idle_seconds,
                'break_seconds' => $session->total_break_seconds,
                'activity_state' => 'break',
            ] : null,
            'today' => $this->attendanceService->todayStats($request->user()),
        ]);
    }

    public function resume(Request $request): JsonResponse
    {
        $userId = (int) $request->user()->id;
        if ($this->cameraAccess()->isRequiredFor($userId) && ! $this->liveWatchService->cameraFlagged($userId)) {
            return $this->cameraRequiredResponse();
        }

        $session = $this->attendanceService->resume($request->user());
        if ($session) {
            $this->liveWatchService->cameraBindSession($userId, (int) $session->id);
            $this->liveWatchService->cameraClearMissing($userId);
        }

        return response()->json([
            'ok' => (bool) $session,
            'status' => $session?->status,
            'session' => $session ? [
                'id' => $session->id,
                'status' => $session->status,
                'started_at' => $session->started_at->toIso8601String(),
                'active_seconds' => $session->total_active_seconds,
                'idle_seconds' => $session->total_idle_seconds,
                'break_seconds' => $session->total_break_seconds,
                'activity_state' => 'working',
            ] : null,
            'today' => $this->attendanceService->todayStats($request->user()),
        ]);
    }

    public function heartbeat(Request $request): JsonResponse
    {
        $device = $this->resolveDevice($request);
        if ($device) {
            $this->deviceService->touch($device, $request->input('agent_version'));
        }

        $validated = $request->validate([
            'is_active' => 'nullable|boolean',
            'activity_state' => 'nullable|in:working,idle,break',
            'idle_seconds' => 'nullable|integer|min:0|max:86400',
            'elapsed_seconds' => 'nullable|integer|min:1|max:120',
            'active_total_seconds' => 'nullable|integer|min:0',
            'idle_total_seconds' => 'nullable|integer|min:0',
            'window_title' => 'nullable|string|max:500',
            'page_url' => 'nullable|string|max:1000',
            'app_name' => 'nullable|string|max:200',
            'process_name' => 'nullable|string|max:200',
            'keystroke_count' => 'nullable|integer|min:0|max:9999',
            'mouse_click_count' => 'nullable|integer|min:0|max:9999',
            'input_tracked' => 'nullable|boolean',
            'agent_version' => 'nullable|string|max:30',
        ]);

        $result = $this->attendanceService->recordHeartbeat($request->user(), array_merge($validated, [
            'source' => 'desktop',
            'device_id' => $device?->id,
            'agent_version' => $validated['agent_version'] ?? $device?->agent_version,
        ]));

        $result['config'] = $this->agentConfig($request->user());

        // Backstop for the agent's own check: a camera-required employee whose camera has been missing
        // while the timer runs gets paused by the server too (the agent normally pauses itself sooner).
        if (($result['ok'] ?? false) && $this->cameraAccess()->isRequiredFor((int) $request->user()->id)) {
            $onDuty = $this->attendanceService->onDutySession($request->user(), $device) !== null;
            $missing = $this->liveWatchService->cameraMissingSeconds((int) $request->user()->id, true, $onDuty);
            if ($onDuty && $missing >= max(30, (int) config('attendance.camera.required_server_pause_seconds', 150))) {
                $this->attendanceService->pause($request->user(), []);
                $this->liveWatchService->cameraStop((int) $request->user()->id);
                $this->liveWatchService->cameraClearMissing((int) $request->user()->id);
                $result['camera_paused'] = true;
                $result['message'] = AttendanceCameraAccess::REQUIRED_MESSAGE;
            }
        }

        $payload = $this->withLiveWatch($result, $request->user(), $device);
        $forcedOut = ! empty($payload['force_logout']);
        $this->forgetAgentTokensAfterForceLogout($request->user(), $payload);

        return response()->json(
            $payload,
            ($result['ok'] ?? false) || $forcedOut ? 200 : 422
        );
    }

    public function liveCommand(Request $request): JsonResponse
    {
        $device = $this->resolveDevice($request);
        if ($device) {
            $this->deviceService->touch($device, $request->input('agent_version'));
        }

        $payload = $this->withLiveWatch([
            'ok' => true,
            'config' => $this->agentConfig(),
        ], $request->user(), $device);

        $this->forgetAgentTokensAfterForceLogout($request->user(), $payload);

        return response()->json($payload);
    }

    public function liveFrame(Request $request): JsonResponse
    {
        $user = $request->user();
        $device = $this->resolveDevice($request);
        $maxKb = max(512, (int) config('attendance.screenshot_max_kb', 5120));

        // Live video is part of monitoring, so it follows the same rule as screenshots: only
        // while this machine is clocked in. Off duty the frame is discarded unread and the agent
        // is told to stop streaming (requested=false).
        if (! $this->attendanceService->onDutySession($user, $device)) {
            return response()->json([
                'ok' => false,
                'accepted' => false,
                'message' => 'Not clocked in on this device; live video is only available during working hours.',
                'live_watch' => $this->liveWatchService->commandForUser($user, false),
            ]);
        }

        $request->validate([
            'frame' => 'nullable|file|max:'.$maxKb,
            'screenshot' => 'nullable|file|max:'.$maxKb,
            'window_title' => 'nullable|string|max:500',
            'app_name' => 'nullable|string|max:200',
        ]);

        $file = $request->file('frame') ?: $request->file('screenshot');
        if (! $file) {
            return response()->json(['ok' => false, 'message' => 'frame required'], 422);
        }

        $accepted = $this->liveWatchService->storeFrame(
            $user,
            $file,
            [
                'window_title' => $request->input('window_title'),
                'app_name' => $request->input('app_name'),
            ]
        );

        return response()->json([
            'ok' => true,
            'accepted' => $accepted,
            'live_watch' => $this->liveWatchService->commandForUser($user, true),
        ]);
    }

    /**
     * Employee clicked "Enable Camera" in the desktop app. Independent of screen live-watch and of
     * any admin setting: it only requires this employee to be on duty on this registered device.
     */
    public function cameraStart(Request $request): JsonResponse
    {
        [$user, $session] = $this->cameraEmployeeContext($request);
        // Camera-required employees must switch the camera on BEFORE the timer can start, so for them
        // it is allowed off duty. Everyone else can only use the optional camera while on the clock.
        if (! $session && ! $this->cameraAccess()->isRequiredFor((int) $user->id)) {
            return response()->json([
                'ok' => false,
                'camera_on' => false,
                'message' => 'Start attendance (clock in, not on break) before enabling the camera.',
            ], 422);
        }

        $this->liveWatchService->cameraStart($user, $session);

        return response()->json(['ok' => true, 'camera_on' => true]);
    }

    /**
     * One webcam frame (JPEG). Kept in cache for a few seconds for the President's page only;
     * never written to disk. viewer_active lets the agent slow down when nobody is watching.
     */
    public function cameraFrame(Request $request): JsonResponse
    {
        [$user, $session] = $this->cameraEmployeeContext($request);

        // The President turned this camera off: the employee cannot keep it running.
        if ($this->liveWatchService->cameraConsumeRemoteOff((int) $user->id)) {
            return response()->json([
                'ok' => true,
                'accepted' => false,
                'camera_on' => false,
                'viewer_active' => false,
                'stop' => true,
                'reason' => 'president',
            ]);
        }

        $request->validate([
            'frame' => 'required|file|mimetypes:image/jpeg|max:'.max(64, (int) config('attendance.camera.frame_max_kb', 512)),
        ]);

        // Real JPEG only: the browser later renders these bytes, so anything else is refused.
        if (! AttendanceLiveWatchService::isJpeg($request->file('frame'))) {
            return response()->json(['ok' => false, 'message' => 'frame must be a JPEG image'], 422);
        }

        $result = $this->liveWatchService->cameraStoreFrame($user, $request->file('frame'), $session);

        return response()->json([
            'ok' => true,
            'accepted' => $result['accepted'],
            'camera_on' => $result['camera_on'],
            'viewer_active' => $result['viewer_active'],
            // Off duty: the agent must shut its camera down (camera-required employees keep it on to start the timer).
            'stop' => $session === null && ! $this->cameraAccess()->isRequiredFor((int) $user->id),
        ]);
    }

    private function cameraAccess(): AttendanceCameraAccess
    {
        return app(AttendanceCameraAccess::class);
    }

    /** Camera-required employees cannot start (or restart) the timer unless their camera is ON. */
    private function cameraRequiredResponse(): JsonResponse
    {
        return response()->json([
            'ok' => false,
            'code' => 'camera_required',
            'camera_required' => true,
            'message' => AttendanceCameraAccess::REQUIRED_MESSAGE,
        ], 422);
    }

    /** Employee turned the camera off (or the app stopped it): stop the stream immediately. */
    public function cameraStop(Request $request): JsonResponse
    {
        abort_unless($request->user()->tokenCan('attendance:agent'), 403);
        $this->resolveDevice($request, true);
        $this->liveWatchService->cameraStop($request->user()->id);

        return response()->json(['ok' => true, 'camera_on' => false]);
    }

    /**
     * @return array{0: User, 1: \App\Models\AttendanceSession|null}
     */
    private function cameraEmployeeContext(Request $request): array
    {
        $user = $request->user();
        abort_unless($user->tokenCan('attendance:agent'), 403);
        $device = $this->resolveDevice($request, true);

        return [$user, $this->attendanceService->onDutySession($user, $device)];
    }

    public function screenshot(Request $request): JsonResponse
    {
        $user = $request->user();
        $device = $this->resolveDevice($request);
        $session = $this->attendanceService->onDutySession($user, $device);

        if (! $session) {
            return response()->json($this->withLiveWatch([
                'ok' => false,
                'message' => 'No active session on this device',
            ], $user, $device), 422);
        }

        $request->validate([
            'screenshot' => 'required|file|max:'.((int) config('attendance.screenshot_max_kb', 5120)),
            'window_title' => 'nullable|string|max:500',
            'app_name' => 'nullable|string|max:200',
            'idle_seconds' => 'nullable|integer|min:0',
        ]);

        $file = $request->file('screenshot');
        $watchRequested = $this->liveWatchService->isWatchRequested($user->id);
        if ($watchRequested) {
            $this->liveWatchService->storeFrame($user, $file, [
                'window_title' => $request->input('window_title'),
                'app_name' => $request->input('app_name'),
            ]);
        }

        // Live view may upload frames every second. Stored attendance shots stay at the
        // configured cadence (1 per minute) even if an older agent keeps a 1-second timer
        // after the viewer leaves.
        if ($this->recentScreenshotExists($user->id)) {
            return response()->json($this->withLiveWatch([
                'ok' => true,
                'skipped' => true,
                'live' => $watchRequested,
                'captured_at' => now()->toIso8601String(),
            ], $user, $device));
        }

        $shot = $this->screenshotService->store(
            $user,
            $session,
            $file,
            $device,
            [
                'window_title' => $request->input('window_title'),
                'app_name' => $request->input('app_name'),
                'idle_seconds' => $request->input('idle_seconds', 0),
            ]
        );

        return response()->json($this->withLiveWatch([
            'ok' => true,
            'screenshot_id' => $shot->id,
            'captured_at' => $shot->captured_at->toIso8601String(),
        ], $user, $device));
    }

    public function showScreenshot(Request $request, AttendanceScreenshot $screenshot)
    {
        abort_unless(AttendanceAccess::canViewUser($screenshot->user_id), 403);

        $type = $request->query('type') === 'thumb' ? 'thumb' : 'full';

        return $this->screenshotService->stream($screenshot, $type);
    }

    private function speedTestSession(Request $request): AttendanceSession
    {
        $device = $this->resolveDevice($request, true);
        $session = $this->attendanceService->onDutySession($request->user(), $device);
        abort_unless($session && (int) $session->attendance_device_id === (int) $device->id
            && ! $session->ended_at && $session->last_activity_state === 'working'
            && $session->heartbeat_count > 0 && $session->updated_at?->gt(now()->subMinutes(2)), 403);

        return $session;
    }

    public function claimSpeedTest(Request $request, SpeedTestService $tests): JsonResponse
    {
        return response()->json($tests->claim($this->speedTestSession($request), $request->header('X-Agent-Version')));
    }

    public function speedTestProbe(Request $request, SpeedTestService $tests, string $run, string $probe)
    {
        abort_unless($tests->currentRun($this->speedTestSession($request), $run)->exists(), 409);

        if ($probe === 'download') {
            $bytes = (int) $request->query('bytes', SpeedTestService::DOWNLOAD_BYTES);
            abort_unless(in_array($bytes, [SpeedTestService::DOWNLOAD_BYTES, SpeedTestService::FAST_DOWNLOAD_BYTES, SpeedTestService::FULL_DOWNLOAD_BYTES], true), 422);

            $sample = public_path('downloads/speed-sample-16mb.bin');
            if ($bytes === SpeedTestService::FULL_DOWNLOAD_BYTES && is_file($sample) && filesize($sample) === $bytes) {
                return redirect('/downloads/speed-sample-16mb.bin?r='.Str::random(12));
            }

            return response(str_repeat("\0", $bytes), 200, [
                'Content-Type' => 'application/octet-stream',
                'Cache-Control' => 'private, no-store, no-transform',
                'X-Accel-Buffering' => 'no',
            ]);
        }
        if ($probe === 'upload') {
            $size = strlen($request->getContent());
            abort_unless(in_array($size, [SpeedTestService::UPLOAD_BYTES, SpeedTestService::FAST_UPLOAD_BYTES, SpeedTestService::FULL_UPLOAD_BYTES], true), 422);
        }

        return response()->json(['ok' => true]);
    }

    public function completeSpeedTest(Request $request, SpeedTestService $tests, string $run): JsonResponse
    {
        $session = $this->speedTestSession($request);
        $metrics = $request->validate([
            'download_mbps' => 'required|numeric|between:0.01,1000000',
            'upload_mbps' => 'required|numeric|between:0.01,1000000',
            'latency_ms' => 'required|numeric|between:0,60000',
        ]);
        // A single conditional write also makes the alert eligible exactly once.
        $updated = $tests->currentRun($session, $run)->update($metrics + ['completed_at' => now('UTC')]);
        abort_unless($updated === 1, 409);

        return response()->json(['retry_after' => SpeedTestService::INTERVAL_SECONDS]);
    }

    private function resolveDevice(Request $request, bool $required = false): ?AttendanceDevice
    {
        $machineId = $request->header('X-Machine-Id') ?: $request->input('machine_id');
        if (! $machineId) {
            if ($required) {
                abort(422, 'machine_id required');
            }

            return null;
        }

        $device = AttendanceDevice::query()
            ->where('user_id', $request->user()->id)
            ->where('machine_id', $machineId)
            ->first();

        // The device row is removed when the account is handed to a new holder and deactivated
        // when the account is revoked. A token from such a machine is dead: revoke it and answer
        // 401 so the agent signs itself out instead of uploading under the reused id.
        if (! $device || ! $device->is_active) {
            $this->revokeCurrentAgentToken($request, $device ? 'device deactivated' : 'device not registered');
            abort(401, 'This device is no longer registered for the account. Sign in again.');
        }

        return $device;
    }

    private function revokeCurrentAgentToken(Request $request, string $reason): void
    {
        try {
            $token = $request->user()?->currentAccessToken();
            if ($token instanceof \Laravel\Sanctum\PersonalAccessToken) {
                Log::info('Attendance agent token revoked', [
                    'user_id' => $request->user()->id,
                    'token' => $token->name,
                    'machine_id' => $request->header('X-Machine-Id') ?: $request->input('machine_id'),
                    'ip' => $request->ip(),
                    'reason' => $reason,
                ]);
                $token->delete();
            }
        } catch (\Throwable) {
            // best effort
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function agentConfig(?User $user = null): array
    {
        $base = rtrim((string) config('app.url'), '/');
        $interval = $this->screenshotIntervalSeconds();

        return [
            'heartbeat_interval_seconds' => (int) config('attendance.heartbeat_interval_seconds', 15),
            'screenshot_interval_seconds' => $interval,
            'idle_threshold_seconds' => (int) config('attendance.idle_threshold_seconds', 30),
            // Legacy v1.2.x popup threshold — keep high so old installs stop prompting.
            'idle_prompt_seconds' => (int) config('attendance.idle_prompt_seconds', 31536000),
            'idle_prompt_timeout_seconds' => (int) config('attendance.idle_prompt_timeout_seconds', 60),
            'screenshots_enabled' => (bool) config('attendance.screenshots_enabled', true),
            'auto_logout_idle_seconds' => AttendanceService::autoLogoutIdleSeconds(),
            'auto_logout_warn_seconds' => max(0, (int) config('attendance.auto_logout_warn_seconds', 60)),
            'live_watch_enabled' => (bool) config('attendance.live_watch_enabled', true),
            'live_fps' => max(1, (int) config('attendance.live_fps', 5)),
            'live_quality' => max(30, min(80, (int) config('attendance.live_quality', 55))),
            'agent_version' => AttendanceAgentRelease::latest(),
            'minimum_agent_version' => AttendanceAgentRelease::published()['version'] ?? null,
            'download_page_url' => $base.'/attendance/agent',
            'download_url' => $base.'/attendance/agent/download',
            'update_message' => AttendanceAgentRelease::published()
                ? 'Update 5Core Attendance before your next clock-in. You can finish your current shift first.'
                : 'A new version of 5Core Attendance is available.',
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function forgetAgentTokensAfterForceLogout(User $user, array $payload): void
    {
        if (empty($payload['force_logout'])) {
            return;
        }

        $userId = (int) $user->id;
        dispatch(function () use ($userId) {
            $fresh = User::withTrashed()->find($userId);
            $fresh?->tokens()->delete();
        })->afterResponse();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function screenshotIntervalSeconds(): int
    {
        return max(30, (int) config('attendance.screenshot_interval_seconds', 60));
    }

    private function recentScreenshotExists(int $userId): bool
    {
        $minGap = max(1, $this->screenshotIntervalSeconds() - 5);

        return AttendanceScreenshot::query()
            ->where('user_id', $userId)
            ->where('captured_at', '>=', now()->subSeconds($minGap))
            ->exists();
    }

    private function withLiveWatch(array $payload, User $user, ?AttendanceDevice $device = null): array
    {
        $onDuty = $this->attendanceService->onDutySession($user, $device) !== null;
        $payload['live_watch'] = $this->liveWatchService->commandForUser($user, $onDuty);
        // true: this employee must keep the camera ON to run the timer (unless approved to work with it OFF).
        $payload['camera_required'] = $this->cameraAccess()->isRequiredFor((int) $user->id);
        $payload['force_logout'] = AttendanceForceLogout::isFlagged($user)
            || UserAccountStatus::for($user) === UserAccountStatus::INACTIVE;
        if ($payload['force_logout']) {
            $payload['message'] = 'You were signed out by an administrator.';
        }

        return $payload;
    }
}
