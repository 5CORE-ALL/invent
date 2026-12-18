<?php

namespace Tests\Feature;

use App\Models\AttendanceActivityLog;
use App\Models\AttendanceScreenshot;
use App\Models\AttendanceSession;
use App\Models\User;
use App\Services\Attendance\AttendanceTimelineService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AttendanceTimelineBreakBarTest extends TestCase
{
    private string $database;

    protected function setUp(): void
    {
        if ((int) ini_get('memory_limit') !== -1 && (int) ini_get('memory_limit') < 512) {
            ini_set('memory_limit', '1G');
        }
        parent::setUp();
        $this->database = tempnam(sys_get_temp_dir(), 'att-break-bar');
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => $this->database,
            'cache.default' => 'array',
            'session.driver' => 'array',
            'app.timezone' => 'America/Los_Angeles',
            'attendance.timeline_timezone' => 'America/Los_Angeles',
        ]);
        DB::purge('sqlite');

        foreach ([
            '2014_10_12_000000_create_users_table',
            '2026_06_30_100000_create_attendance_monitoring_tables',
            '2026_06_30_200000_add_attendance_agent_tables',
            '2026_06_30_300000_add_attendance_break_tracking',
        ] as $migration) {
            Artisan::call('migrate', ['--path' => "database/migrations/{$migration}.php", '--force' => true]);
        }
        Schema::table('users', function ($table) {
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        DB::disconnect('sqlite');
        if (isset($this->database) && is_file($this->database)) {
            unlink($this->database);
        }
        parent::tearDown();
    }

    public function test_completed_break_is_painted_yellow_on_the_day_bar(): void
    {
        $tz = 'America/Los_Angeles';
        Carbon::setTestNow(Carbon::parse('2026-12-16 18:30:00', $tz));

        $employee = User::forceCreate(['name' => 'Alex', 'email' => 'alex@example.com', 'password' => 'x']);
        $session = AttendanceSession::create([
            'user_id' => $employee->id,
            'started_at' => Carbon::parse('2026-12-16 09:00:00', $tz),
            'ended_at' => Carbon::parse('2026-12-16 17:00:00', $tz),
            'status' => 'completed',
            'clock_source' => 'desktop',
            'total_active_seconds' => 6 * 3600 + 30 * 60,
            'total_idle_seconds' => 0,
            'total_break_seconds' => 90 * 60,
            'last_activity_state' => 'working',
        ]);

        $this->logsEveryMinute($session, $employee, '2026-12-16 09:00:00', '2026-12-16 12:00:00', $tz);
        $this->logsEveryMinute($session, $employee, '2026-12-16 13:30:00', '2026-12-16 17:00:00', $tz);

        $days = app(AttendanceTimelineService::class)->employeePeriodDayRows(
            $employee,
            '2026-12-16',
            '2026-12-16',
            $tz,
            '00:00',
        );

        $segments = $days['days'][0]['segments'] ?? [];
        $breaks = array_values(array_filter($segments, fn (array $seg) => ($seg['state'] ?? '') === 'break'));

        $this->assertNotEmpty($breaks, 'Break time should appear on the timeline bar.');
        $this->assertSame('#eab308', $breaks[0]['color']);

        $breakWidth = array_sum(array_column($breaks, 'width_pct'));
        $this->assertGreaterThan(5.0, $breakWidth, 'A 90-minute break should be a visible yellow stretch.');
        $this->assertLessThan(8.0, $breakWidth);
    }

    public function test_open_pause_is_painted_yellow_without_stretching_past_the_day(): void
    {
        $tz = 'America/Los_Angeles';
        Carbon::setTestNow(Carbon::parse('2026-12-16 14:00:00', $tz));

        $employee = User::forceCreate(['name' => 'Alex', 'email' => 'alex3@example.com', 'password' => 'x']);
        $session = AttendanceSession::create([
            'user_id' => $employee->id,
            'started_at' => Carbon::parse('2026-12-16 09:00:00', $tz),
            'status' => 'paused',
            'paused_at' => Carbon::parse('2026-12-16 12:00:00', $tz),
            'clock_source' => 'desktop',
            'total_active_seconds' => 3 * 3600,
            'total_break_seconds' => 0,
            'last_activity_state' => 'break',
        ]);
        $this->logsEveryMinute($session, $employee, '2026-12-16 09:00:00', '2026-12-16 12:00:00', $tz);

        $days = app(AttendanceTimelineService::class)->employeePeriodDayRows(
            $employee,
            '2026-12-16',
            '2026-12-16',
            $tz,
            '00:00',
        );

        $segments = $days['days'][0]['segments'] ?? [];
        $breaks = array_values(array_filter($segments, fn (array $seg) => ($seg['state'] ?? '') === 'break'));

        $this->assertNotEmpty($breaks);
        $this->assertSame('#eab308', $breaks[0]['color']);
        foreach ($segments as $seg) {
            $this->assertLessThanOrEqual(100.0, $seg['start_pct'] + $seg['width_pct']);
        }
        $this->assertGreaterThan(7.0, array_sum(array_column($breaks, 'width_pct')));
    }

    public function test_break_is_painted_from_screenshot_gaps_when_heartbeats_are_missing(): void
    {
        $tz = 'America/Los_Angeles';
        Carbon::setTestNow(Carbon::parse('2026-12-16 18:30:00', $tz));

        $employee = User::forceCreate(['name' => 'Alex', 'email' => 'alex4@example.com', 'password' => 'x']);
        $session = AttendanceSession::create([
            'user_id' => $employee->id,
            'started_at' => Carbon::parse('2026-12-16 09:00:00', $tz),
            'ended_at' => Carbon::parse('2026-12-16 17:00:00', $tz),
            'status' => 'completed',
            'clock_source' => 'desktop',
            'total_active_seconds' => 6 * 3600 + 30 * 60,
            'total_break_seconds' => 90 * 60,
            'last_activity_state' => 'working',
        ]);

        $this->shotsEveryTwoMinutes($session, $employee, '2026-12-16 09:00:00', '2026-12-16 12:00:00', $tz);
        $this->shotsEveryTwoMinutes($session, $employee, '2026-12-16 13:30:00', '2026-12-16 17:00:00', $tz);

        $days = app(AttendanceTimelineService::class)->employeePeriodDayRows(
            $employee,
            '2026-12-16',
            '2026-12-16',
            $tz,
            '00:00',
        );

        $segments = $days['days'][0]['segments'] ?? [];
        $breaks = array_values(array_filter($segments, fn (array $seg) => ($seg['state'] ?? '') === 'break'));

        $this->assertNotEmpty($breaks);
        $this->assertSame('#eab308', $breaks[0]['color']);
        $this->assertGreaterThan(5.0, array_sum(array_column($breaks, 'width_pct')));
    }

    public function test_desktop_usage_is_split_by_website_not_by_browser(): void
    {
        $tz = 'America/Los_Angeles';
        Carbon::setTestNow(Carbon::parse('2026-12-16 18:30:00', $tz));

        $employee = User::forceCreate(['name' => 'Alex', 'email' => 'alex5@example.com', 'password' => 'x']);
        $session = AttendanceSession::create([
            'user_id' => $employee->id,
            'started_at' => Carbon::parse('2026-12-16 09:00:00', $tz),
            'ended_at' => Carbon::parse('2026-12-16 17:00:00', $tz),
            'status' => 'completed',
            'clock_source' => 'desktop',
        ]);

        $at = Carbon::parse('2026-12-16 10:00:00', $tz);
        $rows = [];
        $add = function (string $app, string $title, int $count) use (&$rows, $session, $employee, &$at) {
            for ($i = 0; $i < $count; $i++) {
                $rows[] = [
                    'attendance_session_id' => $session->id,
                    'user_id' => $employee->id,
                    'recorded_at' => $at->copy()->addSeconds(count($rows) * 15)->format('Y-m-d H:i:s'),
                    'is_active' => 1,
                    'activity_state' => 'working',
                    'idle_seconds' => 0,
                    'source' => 'desktop',
                    'app_name' => $app,
                    'window_title' => $title,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        };
        $add('chrome', 'Orders Update - Google Sheets - Google Chrome', 8);
        $add('chrome', 'Task Manager | 5Core - Google Chrome', 4);
        $add('firefox', 'Home - YouTube - Mozilla Firefox', 4);
        $add('EXCEL', 'Book1 - Excel', 4);
        AttendanceActivityLog::query()->insert($rows);

        $usage = app(AttendanceTimelineService::class)->employeePeriodDesktopUsage($employee, '2026-12-16', '2026-12-16', $tz);
        $byName = collect($usage)->keyBy('app');

        $this->assertFalse($byName->has('chrome'), 'Browsers must not appear as rows.');
        $this->assertFalse($byName->has('firefox'));
        $this->assertSame(8, $byName['Google Sheets']['hits']);
        $this->assertSame('site', $byName['Google Sheets']['kind']);
        $this->assertSame(4, $byName['5Core (Inventory)']['hits']);
        $this->assertSame(4, $byName['YouTube']['hits']);
        $this->assertTrue($byName['YouTube']['is_unproductive']);
        $this->assertSame('app', $byName['EXCEL']['kind']);
    }

    public function test_gap_between_sessions_is_not_painted_as_break(): void
    {
        $tz = 'America/Los_Angeles';
        Carbon::setTestNow(Carbon::parse('2026-12-16 18:30:00', $tz));

        $employee = User::forceCreate(['name' => 'Alex', 'email' => 'alex2@example.com', 'password' => 'x']);
        $morning = AttendanceSession::create([
            'user_id' => $employee->id,
            'started_at' => Carbon::parse('2026-12-16 09:00:00', $tz),
            'ended_at' => Carbon::parse('2026-12-16 12:00:00', $tz),
            'status' => 'completed',
            'clock_source' => 'desktop',
            'total_active_seconds' => 3 * 3600,
            'total_break_seconds' => 0,
            'last_activity_state' => 'working',
        ]);
        $afternoon = AttendanceSession::create([
            'user_id' => $employee->id,
            'started_at' => Carbon::parse('2026-12-16 13:30:00', $tz),
            'ended_at' => Carbon::parse('2026-12-16 17:00:00', $tz),
            'status' => 'completed',
            'clock_source' => 'desktop',
            'total_active_seconds' => 3 * 3600 + 30 * 60,
            'total_break_seconds' => 0,
            'last_activity_state' => 'working',
        ]);

        $this->logsEveryMinute($morning, $employee, '2026-12-16 09:00:00', '2026-12-16 12:00:00', $tz);
        $this->logsEveryMinute($afternoon, $employee, '2026-12-16 13:30:00', '2026-12-16 17:00:00', $tz);

        $days = app(AttendanceTimelineService::class)->employeePeriodDayRows(
            $employee,
            '2026-12-16',
            '2026-12-16',
            $tz,
            '00:00',
        );

        $segments = $days['days'][0]['segments'] ?? [];
        $breaks = array_values(array_filter($segments, fn (array $seg) => ($seg['state'] ?? '') === 'break'));

        $this->assertSame([], $breaks);
    }

    private function logsEveryMinute(
        AttendanceSession $session,
        User $employee,
        string $from,
        string $to,
        string $tz,
    ): void {
        $cursor = Carbon::parse($from, $tz);
        $end = Carbon::parse($to, $tz);
        $rows = [];
        $now = now();

        while ($cursor->lte($end)) {
            $rows[] = [
                'attendance_session_id' => $session->id,
                'user_id' => $employee->id,
                'recorded_at' => $cursor->format('Y-m-d H:i:s'),
                'is_active' => 1,
                'activity_state' => 'working',
                'idle_seconds' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $cursor->addMinute();
        }

        foreach (array_chunk($rows, 100) as $chunk) {
            AttendanceActivityLog::query()->insert($chunk);
        }
    }

    private function shotsEveryTwoMinutes(
        AttendanceSession $session,
        User $employee,
        string $from,
        string $to,
        string $tz,
    ): void {
        $cursor = Carbon::parse($from, $tz);
        $end = Carbon::parse($to, $tz);
        $rows = [];
        $now = now();

        while ($cursor->lte($end)) {
            $rows[] = [
                'attendance_session_id' => $session->id,
                'user_id' => $employee->id,
                'captured_at' => $cursor->format('Y-m-d H:i:s'),
                'storage_path' => 'test.jpg',
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $cursor->addMinutes(2);
        }

        foreach (array_chunk($rows, 100) as $chunk) {
            AttendanceScreenshot::query()->insert($chunk);
        }
    }
}
