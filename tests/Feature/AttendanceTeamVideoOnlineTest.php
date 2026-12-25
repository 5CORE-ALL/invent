<?php

namespace Tests\Feature;

use App\Models\AttendanceActivityLog;
use App\Models\AttendanceDevice;
use App\Models\AttendanceSession;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AttendanceTeamVideoOnlineTest extends TestCase
{
    private string $dbFile = '';

    protected function tearDown(): void
    {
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

        $this->dbFile = tempnam(sys_get_temp_dir(), 'att-wall').'.sqlite';
        touch($this->dbFile);
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => $this->dbFile,
            'cache.default' => 'array',
            'attendance.live_watch_enabled' => true,
            'attendance.restrictions_enabled' => false,
        ]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        Cache::flush();

        foreach ([
            '2014_10_12_000000_create_users_table',
            '2026_06_30_100000_create_attendance_monitoring_tables',
            '2026_06_30_200000_add_attendance_agent_tables',
            '2026_06_30_300000_add_attendance_break_tracking',
            '2026_06_30_400000_create_attendance_payroll_tables',
            '2026_08_21_100000_create_attendance_live_sessions_table',
        ] as $migration) {
            Artisan::call('migrate', ['--path' => "database/migrations/{$migration}.php", '--force' => true]);
        }

        Schema::table('users', function ($table) {
            $table->string('role')->nullable();
            $table->string('avatar')->nullable();
            $table->string('org_level')->nullable();
            $table->string('designation')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('show_in_salary')->default(false);
            $table->softDeletes();
        });

        // The real team query uses MySQL REGEXP (not in SQLite).
        $this->partialMock(\App\Services\Attendance\AttendanceService::class, function ($m) {
            $m->shouldReceive('monitorableEmployees')->andReturnUsing(fn () => User::query()->orderBy('name')->get());
        });
    }

    public function test_team_video_wall_shows_only_online_employees(): void
    {
        $viewer = $this->employee('Viewer', 'viewer@5core.com', 'admin');
        $working = $this->employee('Online Worker', 'worker@5core.com');
        $idle = $this->employee('Idle Person', 'idle@5core.com');
        $break = $this->employee('Break Person', 'break@5core.com');
        $offline = $this->employee('Offline Person', 'offline@5core.com');

        $this->clockIn($working, 'working');
        $this->clockIn($idle, 'idle', 420);
        $this->clockIn($break, 'break', 0, 'paused');

        $html = $this->actingAs($viewer)
            ->get('/attendance/team-video')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-name="Online Worker"', $html);
        $this->assertStringContainsString('data-name="Idle Person"', $html);
        $this->assertStringNotContainsString('data-name="Break Person"', $html);
        $this->assertStringNotContainsString('data-name="Offline Person"', $html);
        $this->assertStringNotContainsString('data-name="Viewer"', $html);
        $this->assertStringContainsString('Online (2)', $html);
        $this->assertStringContainsString('All (5)', $html);
        $this->assertStringContainsString('Off (2)', $html);
        $this->assertStringContainsString('Break (1)', $html);
    }

    public function test_team_video_wall_can_show_all_off_and_break(): void
    {
        $viewer = $this->employee('Viewer', 'viewer@5core.com', 'admin');
        $working = $this->employee('Online Worker', 'worker@5core.com');
        $idle = $this->employee('Idle Person', 'idle@5core.com');
        $break = $this->employee('Break Person', 'break@5core.com');
        $offline = $this->employee('Offline Person', 'offline@5core.com');

        $this->clockIn($working, 'working');
        $this->clockIn($idle, 'idle', 420);
        $this->clockIn($break, 'break', 0, 'paused');

        $all = $this->actingAs($viewer)->get('/attendance/team-video?show=all')->assertOk()->getContent();
        $this->assertStringContainsString('data-name="Online Worker"', $all);
        $this->assertStringContainsString('data-name="Idle Person"', $all);
        $this->assertStringContainsString('data-name="Break Person"', $all);
        $this->assertStringContainsString('data-name="Offline Person"', $all);
        $this->assertStringContainsString('data-name="Viewer"', $all);

        $off = $this->actingAs($viewer)->get('/attendance/team-video?show=off')->assertOk()->getContent();
        $this->assertStringContainsString('data-name="Offline Person"', $off);
        $this->assertStringContainsString('data-name="Viewer"', $off);
        $this->assertStringNotContainsString('data-name="Online Worker"', $off);
        $this->assertStringNotContainsString('data-name="Break Person"', $off);

        $onBreak = $this->actingAs($viewer)->get('/attendance/team-video?show=break')->assertOk()->getContent();
        $this->assertStringContainsString('data-name="Break Person"', $onBreak);
        $this->assertStringNotContainsString('data-name="Online Worker"', $onBreak);
        $this->assertStringNotContainsString('data-name="Offline Person"', $onBreak);
    }

    public function test_team_video_wall_empty_when_nobody_is_online(): void
    {
        $viewer = $this->employee('Viewer', 'viewer@5core.com', 'admin');
        $this->employee('Offline Person', 'offline@5core.com');

        $this->actingAs($viewer)
            ->get('/attendance/team-video')
            ->assertOk()
            ->assertSee('No one is online right now.')
            ->assertDontSee('data-name="Offline Person"', false);

        $this->actingAs($viewer)
            ->get('/attendance/team-video?show=break')
            ->assertOk()
            ->assertSee('No one is on break right now.');
    }

    private function employee(string $name, string $email, string $role = 'member'): User
    {
        return User::forceCreate([
            'name' => $name,
            'email' => $email,
            'password' => 'x',
            'role' => $role,
            'is_active' => true,
        ]);
    }

    private function clockIn(User $user, string $state, int $idleSeconds = 0, string $status = 'active'): void
    {
        $device = AttendanceDevice::create([
            'user_id' => $user->id,
            'machine_id' => 'machine-'.$user->id,
            'device_name' => 'PC',
            'os_name' => 'Windows',
            'os_version' => '1',
            'agent_version' => '1.4.8',
            'last_seen_at' => now(),
            'is_active' => true,
        ]);

        $session = AttendanceSession::create([
            'user_id' => $user->id,
            'attendance_device_id' => $device->id,
            'started_at' => now()->subMinutes(10),
            'status' => $status,
            'clock_source' => 'desktop',
            'work_location' => 'wfh',
            'last_activity_state' => $state,
        ]);

        AttendanceActivityLog::create([
            'attendance_session_id' => $session->id,
            'user_id' => $user->id,
            'recorded_at' => now(),
            'is_active' => $state === 'working',
            'activity_state' => $state,
            'idle_seconds' => $idleSeconds,
            'attendance_device_id' => $device->id,
        ]);
    }
}
