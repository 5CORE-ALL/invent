<?php

namespace Tests\Feature;

use App\Models\AttendanceDevice;
use App\Models\AttendanceSession;
use App\Models\Dar;
use App\Models\OverdueDeclaration;
use App\Models\User;
use App\Services\Attendance\AttendanceOverdueService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * With overdue tasks, Clock Out also needs the ticked declaration.
 * The task counting itself is MySQL-only SQL, so the figures are faked here.
 * Throw-away sqlite file + array cache only, never a real database.
 */
class AttendanceClockOutOverdueTest extends TestCase
{
    private const DESKTOP = '/attendance/desktop-api';

    private string $dbFile = '';

    protected function setUp(): void
    {
        if ((int) ini_get('memory_limit') !== -1 && (int) ini_get('memory_limit') < 512) {
            ini_set('memory_limit', '1G');
        }
        parent::setUp();

        $this->dbFile = tempnam(sys_get_temp_dir(), 'attod').'.sqlite';
        touch($this->dbFile);
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => $this->dbFile,
            'cache.default' => 'array',
            'attendance.dar.required' => true,
            'attendance.dar.min_agent_version' => '1.5.0',
            'attendance.overdue.required' => true,
            'attendance.overdue.min_agent_version' => '1.5.4',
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
            '2026_12_23_000000_create_overdue_declarations_table',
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

    private function overdueTasks(int $count): void
    {
        $this->app->instance(AttendanceOverdueService::class, new class($count) extends AttendanceOverdueService
        {
            public function __construct(private int $count) {}

            protected function currentOverdue(User $user): int
            {
                return $this->count;
            }

            protected function averageOverdue(User $user): ?float
            {
                return 2.5;
            }

            protected function averageDaysLate(User $user): ?float
            {
                throw new \RuntimeException('figure unavailable');
            }

            protected function averageScore(User $user): ?float
            {
                return 3.75;
            }
        });
    }

    /** On duty, DAR already filed, signed in to the agent. */
    private function ready(string $version = '1.5.4'): User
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

    public function test_overdue_tasks_block_clock_out_until_declared(): void
    {
        $this->overdueTasks(4);
        $u = $this->ready();

        $this->postJson(self::DESKTOP.'/clock-out')
            ->assertStatus(422)
            ->assertJsonPath('overdue_required', true)
            ->assertJsonPath('overdue.current', 4)
            ->assertJsonPath('overdue.average', 2.5)
            ->assertJsonPath('overdue.days_late', null)
            ->assertJsonPath('overdue.score', 3.75);
        $this->getJson(self::DESKTOP.'/dar/status')->assertOk()->assertJsonPath('overdue.current', 4);

        $this->postJson(self::DESKTOP.'/overdue/declare')->assertStatus(422);
        $this->postJson(self::DESKTOP.'/overdue/declare', ['accepted' => false])->assertStatus(422);
        $this->assertSame(0, OverdueDeclaration::count());

        $this->postJson(self::DESKTOP.'/overdue/declare', ['accepted' => true])->assertOk();
        $this->postJson(self::DESKTOP.'/overdue/declare', ['accepted' => true])->assertOk(); // idempotent
        $this->assertSame(1, OverdueDeclaration::count());
        $this->assertSame(4, (int) OverdueDeclaration::where('user_id', $u->id)->value('current_overdue'));

        $this->getJson(self::DESKTOP.'/dar/status')->assertOk()->assertJsonPath('overdue', null);
        $this->postJson(self::DESKTOP.'/clock-out')->assertOk()->assertJsonPath('ok', true);
    }

    public function test_yesterdays_declaration_does_not_count(): void
    {
        $this->overdueTasks(1);
        $u = $this->ready();
        OverdueDeclaration::create([
            'user_id' => $u->id, 'declared_on' => now()->subDay()->toDateString(),
            'current_overdue' => 1, 'declaration' => AttendanceOverdueService::DECLARATION,
        ]);

        $this->postJson(self::DESKTOP.'/clock-out')->assertStatus(422)->assertJsonPath('overdue_required', true);
    }

    public function test_no_overdue_tasks_means_no_popup(): void
    {
        $this->overdueTasks(0);
        $this->ready();

        $this->postJson(self::DESKTOP.'/clock-out')->assertOk()->assertJsonPath('ok', true);
    }

    public function test_agents_without_the_popup_can_still_clock_out(): void
    {
        $this->overdueTasks(4);
        $this->ready('1.5.3');

        $this->getJson(self::DESKTOP.'/dar/status')->assertOk()->assertJsonPath('overdue', null);
        $this->postJson(self::DESKTOP.'/clock-out')->assertOk()->assertJsonPath('ok', true);
    }

    public function test_clock_out_is_not_blocked_before_the_table_is_migrated(): void
    {
        $this->overdueTasks(4);
        $this->ready();
        Schema::drop('overdue_declarations');

        $this->postJson(self::DESKTOP.'/clock-out')->assertOk()->assertJsonPath('ok', true);
    }
}
