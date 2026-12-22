<?php

namespace Tests\Feature;

use App\Models\AttendanceScreenshot;
use App\Models\AttendanceSession;
use App\Models\User;
use App\Services\Attendance\AttendanceTimelineService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AttendanceTodayScreenshotsTest extends TestCase
{
    private string $database;

    protected function setUp(): void
    {
        if ((int) ini_get('memory_limit') !== -1 && (int) ini_get('memory_limit') < 512) {
            ini_set('memory_limit', '1G');
        }
        parent::setUp();
        $this->database = tempnam(sys_get_temp_dir(), 'att-today-shots');
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => $this->database,
            'cache.default' => 'array',
            'session.driver' => 'array',
            'app.timezone' => 'America/Los_Angeles',
            'attendance.timeline_timezone' => 'America/Los_Angeles',
            'attendance.timeline_day_reset_ist' => '12:30',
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

    public function test_shots_from_the_open_attendance_day_show_on_today_before_the_reset(): void
    {
        $tz = 'America/Los_Angeles';
        Carbon::setTestNow(Carbon::parse('2026-12-22 13:48:00', $tz));

        $this->assertSame('23:00', AttendanceTimelineService::defaultDayReset($tz));
        $this->assertSame('2026-12-21', AttendanceTimelineService::currentDate($tz, '23:00'));

        $employee = User::forceCreate(['name' => 'Pankti', 'email' => 'pankti@example.com', 'password' => 'x']);
        $session = AttendanceSession::create([
            'user_id' => $employee->id,
            'started_at' => Carbon::parse('2026-12-22 09:05:00', $tz),
            'status' => 'active',
            'clock_source' => 'desktop',
            'total_active_seconds' => 4 * 3600,
            'total_idle_seconds' => 0,
            'total_break_seconds' => 0,
            'last_activity_state' => 'working',
        ]);
        AttendanceScreenshot::create([
            'user_id' => $employee->id,
            'attendance_session_id' => $session->id,
            'captured_at' => Carbon::parse('2026-12-22 13:47:00', $tz),
            'storage_path' => 'shot.jpg',
        ]);

        $days = app(AttendanceTimelineService::class)->employeePeriodDayRows(
            $employee,
            '2026-12-21',
            '2026-12-22',
            $tz,
            '23:00',
        );
        $byDate = collect($days['days'])->keyBy('date');

        $this->assertTrue($byDate['2026-12-21']['is_today']);
        $this->assertFalse($byDate['2026-12-22']['is_today']);
        $this->assertSame(1, $byDate['2026-12-21']['screenshot_count']);
        $this->assertTrue($byDate['2026-12-21']['is_live']);
        $this->assertSame(0, $byDate['2026-12-22']['screenshot_count']);
        $this->assertFalse($byDate['2026-12-22']['is_live']);
        $this->assertSame('—', $byDate['2026-12-22']['login_label']);

        $openDay = app(AttendanceTimelineService::class)->employeeScreenshots($employee, '2026-12-21', 1, $tz, '23:00');
        $calendarToday = app(AttendanceTimelineService::class)->employeeScreenshots($employee, '2026-12-22', 1, $tz, '23:00');
        $this->assertSame(1, $openDay['total']);
        $this->assertSame(1, $calendarToday['total']);
    }
}
