<?php

namespace Tests\Feature;

use App\Models\AttendanceDevice;
use App\Models\AttendanceSession;
use App\Models\Dar;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Clock Out shows a popup for Done tasks the person assigned and has not cleared.
 * Throw-away sqlite file + array cache only, never a real database.
 */
class AttendanceClockOutDoneTasksTest extends TestCase
{
    private const DESKTOP = '/attendance/desktop-api';

    private string $dbFile = '';

    protected function setUp(): void
    {
        if ((int) ini_get('memory_limit') !== -1 && (int) ini_get('memory_limit') < 512) {
            ini_set('memory_limit', '1G');
        }
        parent::setUp();

        $this->dbFile = tempnam(sys_get_temp_dir(), 'attdt').'.sqlite';
        touch($this->dbFile);
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => $this->dbFile,
            'cache.default' => 'array',
            'attendance.dar.required' => true,
            'attendance.done_tasks.required' => true,
            'attendance.done_tasks.must_clear' => false,
            'attendance.done_tasks.min_agent_version' => '1.5.5',
        ]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        $this->assertSame($this->dbFile, DB::connection()->getDatabaseName());
        Cache::flush();

        foreach ([
            '2014_10_12_000000_create_users_table',
            '2026_06_30_100000_create_attendance_monitoring_tables',
            '2026_06_30_200000_add_attendance_agent_tables',
            '2026_06_30_300000_add_attendance_break_tracking',
            '2026_06_30_400000_create_attendance_payroll_tables',
            '2026_10_27_030000_add_attendance_input_simulation_signals',
            '2026_10_27_040000_add_input_tracked_to_attendance_activity_logs',
            '2026_10_27_050000_add_timezone_to_attendance_policies',
            '2026_08_21_100000_create_attendance_live_sessions_table',
            '2026_06_06_140000_create_dars_table',
        ] as $m) {
            Artisan::call('migrate', ['--path' => "database/migrations/{$m}.php", '--force' => true]);
        }
        Schema::table('users', function ($t) {
            $t->string('role')->nullable();
            $t->string('avatar')->nullable();
            $t->string('org_level')->nullable();
            $t->string('designation')->nullable();
            $t->boolean('is_active')->default(true);
            $t->boolean('show_in_salary')->default(false);
            $t->softDeletes();
        });
        Schema::create('designations', function ($t) {
            $t->id();
            $t->string('name')->nullable();
            $t->timestamps();
        });
        Schema::create('tasks', function ($t) {
            $t->id();
            $t->string('status')->nullable();
            $t->string('assignor')->nullable();
            $t->string('assign_to')->nullable();
            $t->softDeletes();
        });

        Storage::fake('attendance');
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        if ($this->dbFile !== '' && is_file($this->dbFile)) {
            @unlink($this->dbFile);
        }
        parent::tearDown();
    }

    private function task(string $status, string $assignor, ?string $deletedAt = null): void
    {
        DB::table('tasks')->insert([
            'status' => $status, 'assignor' => $assignor, 'assign_to' => 'other@5core.com', 'deleted_at' => $deletedAt,
        ]);
    }

    /** On duty, DAR already filed, signed in to the agent. */
    private function ready(string $version = '1.5.5'): User
    {
        $u = User::forceCreate(['name' => 'U', 'email' => 'emp@5core.com', 'password' => 'x', 'role' => 'member']);
        $d = AttendanceDevice::create([
            'user_id' => $u->id, 'machine_id' => 'machine-1', 'device_name' => 'PC', 'os_name' => 'Windows',
            'os_version' => '1', 'agent_version' => $version, 'last_seen_at' => now(), 'is_active' => true,
        ]);
        AttendanceSession::create([
            'user_id' => $u->id, 'attendance_device_id' => $d->id, 'started_at' => now()->subMinutes(5),
            'status' => 'active', 'clock_source' => 'desktop', 'work_location' => 'wfh',
        ]);
        Dar::create(['user_id' => $u->id, 'report_date' => now()->toDateString(), 'task' => 'done']);

        Sanctum::actingAs($u, ['attendance:agent']);
        $this->withHeader('X-Machine-Id', 'machine-1')->withHeader('X-Agent-Version', $version);

        return $u;
    }

    public function test_popup_is_requested_once_then_the_person_may_clock_out(): void
    {
        $this->ready();
        $this->task('Done', 'emp@5core.com');
        $this->task('Done', ' EMP@5core.com ');
        $this->task('Working', 'emp@5core.com');                       // not done yet
        $this->task('Done', 'boss@5core.com');                         // someone else assigned it
        $this->task('Done', 'emp@5core.com', now()->toDateTimeString()); // already cleared

        $this->getJson(self::DESKTOP.'/dar/status')->assertOk()->assertJsonPath('done_tasks.count', 2);
        $this->postJson(self::DESKTOP.'/clock-out')
            ->assertStatus(422)
            ->assertJsonPath('done_tasks_required', true)
            ->assertJsonPath('done_tasks.count', 2)
            ->assertJsonPath('done_tasks.must_clear', false);

        $this->postJson(self::DESKTOP.'/clock-out', ['done_tasks_seen' => true])->assertOk()->assertJsonPath('ok', true);
    }

    public function test_must_clear_keeps_the_person_clocked_in_until_the_tasks_are_cleared(): void
    {
        config(['attendance.done_tasks.must_clear' => true]);
        $this->ready();
        $this->task('Done', 'emp@5core.com');

        $this->postJson(self::DESKTOP.'/clock-out', ['done_tasks_seen' => true])
            ->assertStatus(422)->assertJsonPath('done_tasks.must_clear', true);

        DB::table('tasks')->update(['deleted_at' => now()]);
        $this->postJson(self::DESKTOP.'/clock-out', ['done_tasks_seen' => true])->assertOk();
    }

    public function test_nothing_to_clear_means_no_popup(): void
    {
        $this->ready();

        $this->getJson(self::DESKTOP.'/dar/status')->assertOk()->assertJsonPath('done_tasks', null);
        $this->postJson(self::DESKTOP.'/clock-out')->assertOk();
    }

    public function test_clock_in_check_reports_done_tasks_to_delete(): void
    {
        $this->ready();
        $this->getJson(self::DESKTOP.'/start-work/check')->assertOk()->assertJsonPath('done_tasks', null);

        // Your own self-assigned task was not "done by others".
        DB::table('tasks')->insert(['status' => 'Done', 'assignor' => 'emp@5core.com', 'assign_to' => 'Emp@5core.com']);
        $this->getJson(self::DESKTOP.'/start-work/check')->assertOk()->assertJsonPath('done_tasks', null);

        $this->task('Done', 'emp@5core.com');
        $this->getJson(self::DESKTOP.'/start-work/check')->assertOk()->assertJsonPath('done_tasks.count', 1);

        config(['attendance.done_tasks.before_work' => false]);
        $this->getJson(self::DESKTOP.'/start-work/check')->assertOk()->assertJsonPath('done_tasks', null);
    }

    public function test_agents_without_the_popup_are_not_stopped(): void
    {
        $this->ready('1.5.4');
        $this->task('Done', 'emp@5core.com');

        $this->postJson(self::DESKTOP.'/clock-out')->assertOk()->assertJsonPath('ok', true);
    }
}
