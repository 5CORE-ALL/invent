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
            $table->string('shift_start', 5)->nullable();
            $table->string('shift_end', 5)->nullable();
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
        $this->assertSame(4, $byName['5Core App']['hits']);
        $this->assertSame('Task Manager', $byName['5Core App']['children'][0]['page']);
        $this->assertSame(4, $byName['5Core App']['children'][0]['hits']);
        $this->assertSame(4, $byName['YouTube']['hits']);
        $this->assertTrue($byName['YouTube']['is_unproductive']);
        $this->assertSame('app', $byName['EXCEL']['kind']);
    }

    public function test_unrecognised_pages_are_broken_down_by_page_title_and_total_is_kept(): void
    {
        $tz = 'America/Los_Angeles';
        Carbon::setTestNow(Carbon::parse('2026-12-16 18:30:00', $tz));

        $employee = User::forceCreate(['name' => 'Alex', 'email' => 'alex6@example.com', 'password' => 'x']);
        $session = AttendanceSession::create([
            'user_id' => $employee->id,
            'started_at' => Carbon::parse('2026-12-16 09:00:00', $tz),
            'ended_at' => Carbon::parse('2026-12-16 17:00:00', $tz),
            'status' => 'completed',
            'clock_source' => 'desktop',
        ]);

        $rows = [];
        $n = 0;
        $add = function (string $title, int $count) use (&$rows, &$n, $session, $employee, $tz) {
            for ($i = 0; $i < $count; $i++) {
                $rows[] = [
                    'attendance_session_id' => $session->id,
                    'user_id' => $employee->id,
                    'recorded_at' => Carbon::parse('2026-12-16 10:00:00', $tz)->addSeconds(($n++) * 15)->format('Y-m-d H:i:s'),
                    'is_active' => 1,
                    'activity_state' => 'working',
                    'idle_seconds' => 0,
                    'source' => 'desktop',
                    'app_name' => 'chrome',
                    'window_title' => $title,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        };
        $add('Dashboard - Google Chrome', 6);
        $add('Order 123456 - Google Chrome', 3);
        $add('Order 987654 - Google Chrome', 3); // same page once the id is folded
        for ($i = 1; $i <= 40; $i++) {
            $add('Report page '.chr(64 + ($i % 26) + 1).str_repeat('x', $i).' - Google Chrome', 1);
        }
        AttendanceActivityLog::query()->insert($rows);

        $usage = collect(app(AttendanceTimelineService::class)->employeePeriodDesktopUsage($employee, '2026-12-16', '2026-12-16', $tz, 30));
        $byName = $usage->keyBy('app');

        $this->assertFalse($byName->has('Other pages'));
        $this->assertSame('page', $byName['Dashboard']['kind']);
        $this->assertSame(6, $byName['Dashboard']['hits']);
        $this->assertSame(6, $byName['Order #']['hits']);
        $this->assertGreaterThanOrEqual(30, $usage->count());
        $this->assertSame('other', $usage->last()['kind']);
        $this->assertSame(6 + 6 + 40, (int) $usage->sum('hits'), 'Every heartbeat stays counted via the remainder row.');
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

    public function test_bar_segments_carry_clicks_and_keys_for_their_time_range(): void
    {
        $tz = 'America/Los_Angeles';
        Carbon::setTestNow(Carbon::parse('2026-12-16 18:30:00', $tz));

        $employee = User::forceCreate(['name' => 'Alex', 'email' => 'alex@example.com', 'password' => 'x']);
        $session = AttendanceSession::create([
            'user_id' => $employee->id,
            'started_at' => Carbon::parse('2026-12-16 09:00:00', $tz),
            'ended_at' => Carbon::parse('2026-12-16 10:00:00', $tz),
            'status' => 'completed',
            'clock_source' => 'desktop',
            'total_active_seconds' => 3600,
            'total_idle_seconds' => 0,
            'total_break_seconds' => 0,
            'last_activity_state' => 'working',
        ]);

        $this->logsEveryMinute($session, $employee, '2026-12-16 09:00:00', '2026-12-16 09:59:00', $tz);
        AttendanceActivityLog::query()->update(['mouse_click_count' => 3, 'keystroke_count' => 7]);

        $days = app(AttendanceTimelineService::class)->employeePeriodDayRows($employee, '2026-12-16', '2026-12-16', $tz, '00:00');
        $segments = $days['days'][0]['segments'];

        $this->assertSame(60 * 3, array_sum(array_column($segments, 'click_count')));
        $this->assertSame(60 * 7, array_sum(array_column($segments, 'key_count')));
    }

    public function test_late_join_is_flagged_against_the_persons_own_shift_timing(): void
    {
        config(['attendance.shift_timezone' => 'Asia/Kolkata']);
        $tz = 'America/Los_Angeles';
        Carbon::setTestNow(Carbon::parse('2026-12-17 20:00:00', $tz));

        // Shift 10:00 IST. 2026-12-16 is a Wednesday. 10:00 IST = 20:30 PST (previous evening).
        $employee = User::forceCreate([
            'name' => 'Alex', 'email' => 'alex@example.com', 'password' => 'x',
            'shift_start' => '10:00', 'shift_end' => '19:00',
        ]);

        $mk = function (string $startIst) use ($employee) {
            $start = Carbon::parse($startIst, 'Asia/Kolkata');

            return AttendanceSession::create([
                'user_id' => $employee->id,
                'started_at' => $start->copy()->timezone('America/Los_Angeles'),
                'ended_at' => $start->copy()->addHours(8)->timezone('America/Los_Angeles'),
                'status' => 'completed',
                'clock_source' => 'desktop',
                'total_active_seconds' => 8 * 3600,
                'total_idle_seconds' => 0,
                'total_break_seconds' => 0,
                'last_activity_state' => 'working',
            ]);
        };

        $mk('2026-12-16 10:05:00'); // on time (within 10 min grace) - Wednesday IST
        $mk('2026-12-17 11:00:00'); // 60 min late - Thursday IST

        $days = app(AttendanceTimelineService::class)->employeePeriodDayRows($employee, '2026-12-15', '2026-12-17', $tz, '00:00');
        $byDate = collect($days['days'])->keyBy('date');

        // Day windows are Pacific: 10:05 IST = 20:35 PST on the 15th; 11:00 IST = 21:30 PST on the 16th.
        $this->assertNull($byDate['2026-12-15']['late_join']);
        $late = $byDate['2026-12-16']['late_join'];
        $this->assertNotNull($late);
        $this->assertTrue($late['late']);
        $this->assertSame(60, $late['minutes']);
        $this->assertStringContainsString('Joined late by 1h 0m', $late['tooltip']);

        $employee->forceFill(['shift_start' => null, 'shift_end' => null])->save();
        $days = app(AttendanceTimelineService::class)->employeePeriodDayRows($employee->fresh(), '2026-12-15', '2026-12-17', $tz, '00:00');
        $this->assertNull(collect($days['days'])->keyBy('date')['2026-12-16']['late_join']);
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
