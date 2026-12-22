<?php

namespace Tests\Feature;

use App\Models\AttendanceDevice;
use App\Models\AttendanceScreenshot;
use App\Models\AttendanceSession;
use App\Models\User;
use App\Services\Attendance\AttendanceLiveWatchService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttendanceScreenshotIntervalTest extends TestCase
{
    private const DESKTOP = '/attendance/desktop-api';

    private string $dbFile = '';

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        DB::disconnect('sqlite');
        if ($this->dbFile !== '' && is_file($this->dbFile)) {
            @unlink($this->dbFile);
        }
        parent::tearDown();
    }

    protected function setUp(): void
    {
        if ((int) ini_get('memory_limit') !== -1 && (int) ini_get('memory_limit') < 512) {
            ini_set('memory_limit', '1G');
        }
        parent::setUp();

        $this->dbFile = tempnam(sys_get_temp_dir(), 'att-shots').'.sqlite';
        touch($this->dbFile);
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => $this->dbFile,
            'cache.default' => 'array',
            'attendance.screenshot_interval_seconds' => 60,
            'attendance.screenshots_enabled' => true,
            'attendance.live_watch_enabled' => true,
        ]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        Cache::flush();

        foreach ([
            '2014_10_12_000000_create_users_table',
            '2026_06_30_100000_create_attendance_monitoring_tables',
            '2026_06_30_200000_add_attendance_agent_tables',
            '2026_06_30_300000_add_attendance_break_tracking',
            '2026_08_21_100000_create_attendance_live_sessions_table',
        ] as $migration) {
            Artisan::call('migrate', ['--path' => "database/migrations/{$migration}.php", '--force' => true]);
        }

        Schema::table('users', function ($table) {
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
        });

        Storage::fake('attendance');
    }

    public function test_config_keeps_one_screenshot_per_minute_during_live_watch(): void
    {
        [$employee, $viewer] = $this->onDuty();
        app(AttendanceLiveWatchService::class)->start($employee, $viewer);

        $this->agent($employee)
            ->getJson(self::DESKTOP.'/config')
            ->assertOk()
            ->assertJsonPath('config.screenshot_interval_seconds', 60);
    }

    public function test_rapid_uploads_store_only_one_screenshot_per_minute(): void
    {
        [$employee] = $this->onDuty();
        Carbon::setTestNow(Carbon::parse('2026-12-22 10:00:00', 'America/Los_Angeles'));

        $this->uploadShot($employee)->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(1, AttendanceScreenshot::query()->where('user_id', $employee->id)->count());

        Carbon::setTestNow(Carbon::parse('2026-12-22 10:00:02', 'America/Los_Angeles'));
        $this->uploadShot($employee)->assertOk()->assertJsonPath('skipped', true);
        $this->assertSame(1, AttendanceScreenshot::query()->where('user_id', $employee->id)->count());

        Carbon::setTestNow(Carbon::parse('2026-12-22 10:01:00', 'America/Los_Angeles'));
        $this->uploadShot($employee)->assertOk()->assertJsonMissing(['skipped' => true]);
        $this->assertSame(2, AttendanceScreenshot::query()->where('user_id', $employee->id)->count());
    }

    public function test_live_watch_still_accepts_frames_without_storing_extra_shots(): void
    {
        [$employee, $viewer] = $this->onDuty();
        app(AttendanceLiveWatchService::class)->start($employee, $viewer);
        Carbon::setTestNow(Carbon::parse('2026-12-22 11:00:00', 'America/Los_Angeles'));

        $this->uploadShot($employee)->assertOk();
        Carbon::setTestNow(Carbon::parse('2026-12-22 11:00:01', 'America/Los_Angeles'));
        $this->uploadShot($employee)
            ->assertOk()
            ->assertJsonPath('skipped', true)
            ->assertJsonPath('live', true);

        $this->assertSame(1, AttendanceScreenshot::query()->where('user_id', $employee->id)->count());
    }

    /** @return array{0: User, 1: User, 2: AttendanceSession} */
    private function onDuty(): array
    {
        $employee = User::forceCreate([
            'name' => 'Srimanta',
            'email' => 'srimanta-shots@example.com',
            'password' => 'x',
            'is_active' => true,
        ]);
        $viewer = User::forceCreate([
            'name' => 'Viewer',
            'email' => 'viewer-shots@example.com',
            'password' => 'x',
            'is_active' => true,
        ]);
        $device = AttendanceDevice::create([
            'user_id' => $employee->id,
            'machine_id' => 'machine-1',
            'device_name' => 'PC',
            'os_name' => 'Windows',
            'os_version' => '1',
            'agent_version' => '1.5.1',
            'last_seen_at' => now(),
            'is_active' => true,
        ]);
        $session = AttendanceSession::create([
            'user_id' => $employee->id,
            'attendance_device_id' => $device->id,
            'started_at' => now()->subMinutes(5),
            'status' => 'active',
            'clock_source' => 'desktop',
            'work_location' => 'wfh',
        ]);

        return [$employee, $viewer, $session];
    }

    private function agent(User $user): self
    {
        Sanctum::actingAs($user, ['attendance:agent']);

        return $this->withHeader('X-Machine-Id', 'machine-1');
    }

    private function uploadShot(User $user)
    {
        $jpeg = UploadedFile::fake()->createWithContent('screen.jpg', "\xFF\xD8\xFF\xE0".str_repeat("\x00", 200)."\xFF\xD9");

        return $this->agent($user)->post(self::DESKTOP.'/screenshot', [
            'screenshot' => $jpeg,
            'window_title' => 'Inbox',
            'app_name' => 'Chrome',
            'idle_seconds' => 0,
        ], ['Accept' => 'application/json']);
    }
}
