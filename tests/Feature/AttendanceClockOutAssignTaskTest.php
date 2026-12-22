<?php

namespace Tests\Feature;

use App\Models\AttendanceDevice;
use App\Models\AttendanceSession;
use App\Models\Dar;
use App\Models\User;
use App\Support\TaskBusinessTime;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Clock Out reminds someone who has assigned no task today.
 * Throw-away sqlite file + array cache only, never a real database.
 */
class AttendanceClockOutAssignTaskTest extends TestCase
{
    private const DESKTOP = '/attendance/desktop-api';

    private string $dbFile = '';

    protected function setUp(): void
    {
        if ((int) ini_get('memory_limit') !== -1 && (int) ini_get('memory_limit') < 512) {
            ini_set('memory_limit', '1G');
        }
        parent::setUp();

        $this->dbFile = tempnam(sys_get_temp_dir(), 'attas').'.sqlite';
        touch($this->dbFile);
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => $this->dbFile,
            'cache.default' => 'array',
            'attendance.dar.required' => true,
            'attendance.done_tasks.required' => false,
            'attendance.assign_task.required' => true,
            'attendance.assign_task.min_agent_version' => '1.5.8',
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
            $t->string('assignor')->nullable();
            $t->string('status')->nullable();
            $t->boolean('is_automate_task')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('automate_tasks', function ($t) {
            $t->id();
            $t->string('assignor')->nullable();
            $t->timestamps();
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

    private function task(mixed $createdAt, array $extra = []): void
    {
        DB::table('tasks')->insert($extra + ['assignor' => 'emp@5core.com', 'created_at' => $createdAt, 'is_automate_task' => 0]);
    }

    private function yesterday(): \Carbon\Carbon
    {
        return now(TaskBusinessTime::tz())->startOfDay()->subHour()->setTimezone(config('app.timezone'));
    }

    /** On duty, DAR already filed, signed in to the agent. */
    private function ready(string $version = '1.5.8'): void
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
    }

    public function test_someone_who_assigned_nothing_today_is_reminded_and_may_still_clock_out(): void
    {
        $this->ready();
        $this->task($this->yesterday());
        $this->task(now(), ['is_automate_task' => 1]);          // made by the scheduler
        $this->task(now(), ['assignor' => 'boss@5core.com']);   // someone else's

        $this->getJson(self::DESKTOP.'/dar/status')->assertOk()
            ->assertJsonPath('assign_task.last_assigned', $this->yesterday()->setTimezone(TaskBusinessTime::tz())->format('d M Y'));
        $this->postJson(self::DESKTOP.'/clock-out')
            ->assertStatus(422)->assertJsonPath('assign_task_required', true);

        $this->postJson(self::DESKTOP.'/clock-out', ['assign_task_seen' => true])->assertOk()->assertJsonPath('ok', true);
    }

    public function test_a_task_assigned_today_means_no_popup_even_if_since_deleted(): void
    {
        $this->ready();
        $this->task(now(), ['assignor' => ' EMP@5core.com ', 'deleted_at' => now()]);

        $this->getJson(self::DESKTOP.'/dar/status')->assertOk()->assertJsonPath('assign_task', null);
        $this->postJson(self::DESKTOP.'/clock-out')->assertOk();
    }

    public function test_setting_up_a_recurring_task_today_counts(): void
    {
        $this->ready();
        DB::table('automate_tasks')->insert(['assignor' => 'emp@5core.com', 'created_at' => now()]);

        $this->getJson(self::DESKTOP.'/dar/status')->assertOk()->assertJsonPath('assign_task', null);
    }

    public function test_agents_without_the_popup_are_not_stopped(): void
    {
        $this->ready('1.5.7');

        $this->postJson(self::DESKTOP.'/clock-out')->assertOk()->assertJsonPath('ok', true);
    }
}
