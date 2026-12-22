<?php

return [

    /*
    | When false, any logged-in user can access attendance menu and pages.
    | Set ATTENDANCE_RESTRICTIONS_ENABLED=true to enforce role/email rules below.
    */
    'restrictions_enabled' => env('ATTENDANCE_RESTRICTIONS_ENABLED', false),

    /*
    | Emails with full monitor access (all employees).
    */
    'monitor_emails' => [
        'president@5core.com',
        'software@5core.com',
        'hr@5core.com',
        'tech-support@5core.com',
        'software5@5core.com',
    ],

    /*
    | People left out of Team Monitoring only (summary, video wall, timeline, checkups).
    | They stay in payroll and everywhere else. Match by exact name (case-insensitive)
    | or email. Extra entries can be added via ATTENDANCE_MONITORING_EXEMPT (comma separated).
    */
    'monitoring_exempt' => array_values(array_filter(array_merge(
        ['Shivaji R'],
        array_map('trim', explode(',', (string) env('ATTENDANCE_MONITORING_EXEMPT', '')))
    ))),

    /*
    | Emails that can open Team Monitoring (/attendance/summary). Always enforced,
    | independent of restrictions_enabled.
    */
    'summary_emails' => [
        'president@5core.com',
        'software@5core.com',
        'software5@5core.com',
        'hr@5core.com',
        'tech-support@5core.com',
    ],

    /*
    | Emails that can manage policies and review AI flags.
    */
    'admin_emails' => [
        'president@5core.com',
        'hr@5core.com',
        'tech-support@5core.com',
        'software5@5core.com',
    ],

    /*
    | Heartbeat interval in seconds (client-side).
    */
    'heartbeat_interval_seconds' => (int) env('ATTENDANCE_HEARTBEAT_INTERVAL', 15),

    /*
    | Legacy desktop popup threshold (v1.2.x and older).
    | Keep very high so installed old builds never show the idle popup.
    | Newer agents (v1.3+) use idle_threshold_seconds instead and show IDLE in-app.
    */
    'idle_prompt_seconds' => (int) env('ATTENDANCE_IDLE_PROMPT_SECONDS', 31536000),

    /*
    | Legacy: unused by v1.3+ (no idle confirm popup).
    */
    'idle_prompt_timeout_seconds' => (int) env('ATTENDANCE_IDLE_PROMPT_TIMEOUT', 60),

    /*
    | System idle threshold (seconds) for marking IDLE in the desktop agent UI.
    */
    'idle_threshold_seconds' => (int) env('ATTENDANCE_IDLE_THRESHOLD', 120),

    /*
    | Auto clock-out for inactivity: when the machine has had no keyboard / mouse input for this many
    | minutes while clocked in, the session is ended. The end time is backdated to the last real
    | activity and the trailing idle stretch is not counted. 0 disables it.
    | The desktop app warns `auto_logout_warn_seconds` before it happens.
    | Note: a long meeting or video call with no input will also trigger it.
    */
    'auto_logout_idle_minutes' => (int) env('ATTENDANCE_AUTO_LOGOUT_IDLE_MINUTES', 10),
    'auto_logout_warn_seconds' => (int) env('ATTENDANCE_AUTO_LOGOUT_WARN_SECONDS', 60),

    /*
    | Auto-close sessions with no heartbeat for this many minutes.
    */
    'auto_close_minutes' => 30,

    /*
    | Track internal team members (@5core.com, show_in_salary users, and directors).
    */
    'internal_email_domain' => '@5core.com',

    /*
    | Emails that always see the Attendance menu (even if not @5core.com).
    */
    'menu_emails' => [
        'president@5core.com',
        'hr@5core.com',
        'tech-support@5core.com',
        'software@5core.com',
        'software5@5core.com',
    ],

    /*
    | AI model for misuse analysis.
    */
    'ai_model' => env('ATTENDANCE_AI_MODEL', 'gpt-4o-mini'),

    /*
    | Desktop agent
    */
    // Set only after the corresponding installers have been published.
    'agent_version' => env('ATTENDANCE_AGENT_VERSION', '1.4.8'),
    // Activated only by a verified installer pair in storage/app/attendance-releases/<version>.
    'required_agent_version' => env('ATTENDANCE_REQUIRED_AGENT_VERSION', '1.5.1'),
    'agent_installer_path' => env('ATTENDANCE_AGENT_INSTALLER_PATH'),
    'agent_download_filename' => env('ATTENDANCE_AGENT_DOWNLOAD_FILENAME', '5Core-Attendance-Setup.exe'),
    'agent_mac_installer_path' => env('ATTENDANCE_AGENT_MAC_INSTALLER_PATH'),
    'agent_mac_arm64_path' => env('ATTENDANCE_AGENT_MAC_ARM64_PATH'),
    'agent_mac_x64_path' => env('ATTENDANCE_AGENT_MAC_X64_PATH'),
    'screenshots_enabled' => env('ATTENDANCE_SCREENSHOTS_ENABLED', true),
    'screenshot_interval_seconds' => (int) env('ATTENDANCE_SCREENSHOT_INTERVAL', 120),
    'screenshot_max_kb' => (int) env('ATTENDANCE_SCREENSHOT_MAX_KB', 5120),
    'screenshot_grid_limit' => (int) env('ATTENDANCE_SCREENSHOT_GRID_LIMIT', 300),
    'screenshot_page_size' => (int) env('ATTENDANCE_SCREENSHOT_PAGE_SIZE', 48),
    'screenshot_disk' => 'attendance',
    'require_desktop_agent' => env('ATTENDANCE_REQUIRE_DESKTOP_AGENT', true),
    'live_watch_enabled' => env('ATTENDANCE_LIVE_WATCH_ENABLED', true),
    'live_fps' => (int) env('ATTENDANCE_LIVE_FPS', 5),
    'live_quality' => (int) env('ATTENDANCE_LIVE_QUALITY', 55),
    'live_viewer_timeout_seconds' => (int) env('ATTENDANCE_LIVE_VIEWER_TIMEOUT', 20),
    'live_recording_max_kb' => (int) env('ATTENDANCE_LIVE_RECORDING_MAX_KB', 204800),

    /*
    | DAR (Daily Activity Report) before clock-out. The desktop app asks for the day's DAR when the
    | employee clicks Clock Out; they must file it (there is no skip). Only enforced for agent
    | builds that have the DAR screen (older ones could not show it). Auto clock-out for inactivity
    | is never blocked.
    */
    'dar' => [
        'required' => (bool) env('ATTENDANCE_DAR_REQUIRED', true),
        'min_agent_version' => env('ATTENDANCE_DAR_MIN_AGENT_VERSION', '1.5.0'),
    ],

    /*
    | Overdue tasks before clock-out: someone with overdue tasks has to tick and submit a declaration
    | (once a day). Only enforced for agent builds that have the popup.
    */
    'overdue' => [
        'required' => (bool) env('ATTENDANCE_OVERDUE_DECLARATION_REQUIRED', true),
        'min_agent_version' => env('ATTENDANCE_OVERDUE_MIN_AGENT_VERSION', '1.5.4'),
    ],

    /*
    | Done tasks the person assigned and has not cleared (checked and deleted): popup at clock-out with
    | a link to them. They may still clock out unless 'must_clear' is on.
    */
    'done_tasks' => [
        'required' => (bool) env('ATTENDANCE_DONE_TASKS_POPUP', true),
        'must_clear' => (bool) env('ATTENDANCE_DONE_TASKS_MUST_CLEAR', false),
        'min_agent_version' => env('ATTENDANCE_DONE_TASKS_MIN_AGENT_VERSION', '1.5.5'),
        // Also remind at Clock In, before work starts. Never blocks clock-in.
        'before_work' => (bool) env('ATTENDANCE_DONE_TASKS_BEFORE_WORK', true),
    ],

    /*
    | Popup at clock-out that messages (5Core Chat) everyone with unfinished tasks the person assigned,
    | once a day per colleague. They may clock out without sending unless 'must_send' is on.
    */
    'task_reminders' => [
        'required' => (bool) env('ATTENDANCE_TASK_REMINDER_POPUP', true),
        'must_send' => (bool) env('ATTENDANCE_TASK_REMINDER_MUST_SEND', false),
        'min_agent_version' => env('ATTENDANCE_TASK_REMINDER_MIN_AGENT_VERSION', '1.5.6'),
    ],

    /*
    | Popup at clock-out for unread 5Core Chat messages (5 Core Bot included), with links to reply.
    | Not shown when nothing is unread. They may still clock out unless 'must_clear' is on.
    */
    'chat_reply' => [
        'required' => (bool) env('ATTENDANCE_CHAT_REPLY_POPUP', true),
        'must_clear' => (bool) env('ATTENDANCE_CHAT_REPLY_MUST_CLEAR', false),
        'min_agent_version' => env('ATTENDANCE_CHAT_REPLY_MIN_AGENT_VERSION', '1.5.7'),
    ],

    /*
    | Popup at clock-out reminding someone who has assigned no task today, with a link to create one.
    | A reminder only: they may always clock out.
    */
    'assign_task' => [
        'required' => (bool) env('ATTENDANCE_ASSIGN_TASK_POPUP', true),
        'min_agent_version' => env('ATTENDANCE_ASSIGN_TASK_MIN_AGENT_VERSION', '1.5.8'),
    ],

    /*
    | Employee webcam (President-only live view). Never stored: only the latest JPEG lives in the
    | cache for a few seconds. 'required' makes the camera mandatory for the timer (see below).
    */
    'camera' => [
        // Largest single webcam frame the server accepts (KB).
        'frame_max_kb' => (int) env('ATTENDANCE_CAMERA_FRAME_MAX_KB', 512),
        // Camera counts as ON this long after the agent's last frame / start call.
        'state_ttl_seconds' => (int) env('ATTENDANCE_CAMERA_STATE_TTL', 15),
        // The latest frame is discarded after this long.
        'frame_ttl_seconds' => (int) env('ATTENDANCE_CAMERA_FRAME_TTL', 8),
        // Frames are only kept while the President's page polled within this window.
        'viewer_ttl_seconds' => (int) env('ATTENDANCE_CAMERA_VIEWER_TTL', 12),
        // Employees the President approved to work with the camera OFF (JSON file, no DB table).
        'access_file' => env('ATTENDANCE_CAMERA_ACCESS_FILE'),
        // MASTER SWITCH. When true the camera must be ON to start/keep the timer, except for employees
        // approved on the Camera Access page. Off by default: turn it on only after employees run the
        // desktop build that has the camera, or nobody on an older build can clock in.
        'required' => (bool) env('ATTENDANCE_CAMERA_REQUIRED', false),
        // The server pauses a camera-required timer whose camera has been missing this long (the agent
        // pauses itself after ~60 s).
        'required_server_pause_seconds' => (int) env('ATTENDANCE_CAMERA_REQUIRED_SERVER_PAUSE', 150),
    ],

    /*
    | Fraud checkup: runs every fraud check on recent days and raises a red triangle beside the
    | executive's name while there are open (not yet reviewed / dismissed) alerts.
    */
    'checkup' => [
        // Open alerts from the last N days count towards the triangle.
        'lookback_days' => (int) env('ATTENDANCE_CHECKUP_LOOKBACK_DAYS', 30),
        // Lowest severity that shows the triangle: low | medium | high. Low alerts stay visible
        // on the employee page only (e.g. a single network hiccup should not shame anyone).
        'alert_min_severity' => env('ATTENDANCE_CHECKUP_MIN_SEVERITY', 'medium'),
        // These people never get a fraud alert / red triangle.
        'alert_exempt_emails' => ['tech-support@5core.com'],
        // How many recent days the scheduled run re-checks (today counts as 1).
        'run_days' => (int) env('ATTENDANCE_CHECKUP_RUN_DAYS', 2),
        // A single session this long with (almost) no break: machine left running / never clocked out.
        'marathon_hours' => (float) env('ATTENDANCE_CHECKUP_MARATHON_HOURS', 14),
        // Silence between two heartbeats longer than this (sleep / app closed) ends the "unbroken" stretch.
        'marathon_gap_seconds' => (int) env('ATTENDANCE_CHECKUP_MARATHON_GAP_SECONDS', 300),
        // Fewer screenshots than this share of the expected count: screen capture blocked or disabled.
        'min_screenshot_ratio' => (float) env('ATTENDANCE_CHECKUP_MIN_SCREENSHOT_RATIO', 0.4),
    ],

    /*
    | Timezone that policy start times (e.g. 09:30) are written in. Clock-ins are stored in the
    | server timezone (Pacific), so lateness is evaluated in this zone instead. A policy can override
    | it with its own `timezone` column (e.g. Asia/Shanghai for a China team).
    */
    'policy_timezone' => env('ATTENDANCE_POLICY_TIMEZONE', 'Asia/Kolkata'),

    /*
    | Team timeline (monitor) defaults.
    */
    'timeline_timezone' => env('ATTENDANCE_TIMELINE_TIMEZONE', 'America/Los_Angeles'),
    // Midnight of the selected timezone, so California pages use the California calendar date.
    'timeline_day_reset' => env('ATTENDANCE_TIMELINE_DAY_RESET', '00:00'),
    'timeline_day_reset_ist' => env('ATTENDANCE_TIMELINE_DAY_RESET_IST', '12:30'),

    /*
    | Timezone the per-person shift timings (users.shift_start / shift_end, edited on the
    | Attendance > Shift Timings page) are written in. The employee Activity page raises a triangle
    | on a day when the first login is later than shift start + `joining_grace_minutes`.
    */
    'shift_timezone' => env('ATTENDANCE_SHIFT_TIMEZONE', 'Asia/Kolkata'),
    // Summary "Late" column: a login counts as late when it is more than this many minutes after the shift start.
    'late_count_after_minutes' => (int) env('ATTENDANCE_LATE_COUNT_AFTER_MINUTES', 60),
    // Clock-in is refused outside the shift (people with no shift set are not restricted).
    'shift_enforce_clock_in' => (bool) env('ATTENDANCE_SHIFT_ENFORCE', true),
    // Clock-in opens this many minutes before the shift starts.
    'shift_early_clock_in_minutes' => (int) env('ATTENDANCE_SHIFT_EARLY_MINUTES', 30),
    // These accounts may clock in at any time.
    'shift_exempt_emails' => ['president@5core.com'],

    /*
    | Late joining alert (Team Monitoring): the first login of the day must be at or before this
    | wall-clock time in the joining timezone (DST aware: 9:00 AM California is 9:30 PM IST in
    | summer and 10:30 PM IST in winter). Weekends (in that timezone) are not checked.
    */
    'joining_time' => env('ATTENDANCE_JOINING_TIME', '09:00'),
    'joining_timezone' => env('ATTENDANCE_JOINING_TIMEZONE', 'America/Los_Angeles'),
    'joining_grace_minutes' => (int) env('ATTENDANCE_JOINING_GRACE_MINUTES', 10),
    'joining_skip_weekends' => (bool) env('ATTENDANCE_JOINING_SKIP_WEEKENDS', true),

    /*
    | App names treated as productive / unproductive for scoring.
    */
    'productive_apps' => ['code', 'excel', 'winword', 'powerpnt', 'figma', 'slack', 'teams', 'chrome', 'msedge', 'firefox'],
    'unproductive_apps' => ['steam', 'spotify', 'netflix', 'discord', 'epicgameslauncher'],

    /*
    | Heuristics used by the daily misuse analysis to detect faked activity.
    | A session needs at least `min_hours` of heartbeats before it can be judged.
    */
    // Orange triangle on a green (working) bar stretch with almost no typing or clicking.
    'low_input_alert' => [
        'max_clicks' => (int) env('ATTENDANCE_LOW_INPUT_MAX_CLICKS', 5),
        'max_keys' => (int) env('ATTENDANCE_LOW_INPUT_MAX_KEYS', 5),
        // Ignore short stretches: a few minutes of reading or a call is normal.
        'min_minutes' => (float) env('ATTENDANCE_LOW_INPUT_MIN_MINUTES', 10),
    ],

    'simulation' => [
        'min_hours' => (float) env('ATTENDANCE_SIM_MIN_HOURS', 2),
        // Share of heartbeats that were idle below which a long session looks implausible for a human.
        'min_idle_share_percent' => (float) env('ATTENDANCE_SIM_MIN_IDLE_PERCENT', 2),
        // ...AND the longest stretch without any input must also stay at or below this many seconds.
        // Low idle share alone is normal (most employees never reach the 120s idle threshold); a
        // jiggler that nudges the mouse about once a minute caps the OS idle reading near 60s.
        'max_os_idle_ceiling_seconds' => (int) env('ATTENDANCE_SIM_MAX_IDLE_CEILING', 65),
        // Keystrokes + clicks per "working" hour below which a long session looks like no real work
        // (only judged where the agent's input hook was verified working).
        'min_inputs_per_hour' => (float) env('ATTENDANCE_SIM_MIN_INPUTS_PER_HOUR', 30),
    ],

];
