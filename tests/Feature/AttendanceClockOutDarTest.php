<?php

namespace Tests\Feature;

use App\Models\AttendanceDevice;
use App\Models\AttendanceSession;
use App\Models\Dar;
use App\Models\DarSkip;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Clock Out in the desktop app asks for the day's DAR first: it has to be filed or skipped.
 * Throw-away sqlite file + array cache only, never a real database.
 */
class AttendanceClockOutDarTest extends TestCase
{
    private const DESKTOP = '/attendance/desktop-api';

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

        $this->dbFile = tempnam(sys_get_temp_dir(), 'attdar').'.sqlite';
        touch($this->dbFile);
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => $this->dbFile,
            'cache.default' => 'array',
            'attendance.dar.required' => true,
            'attendance.dar.min_agent_version' => '1.5.0',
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
            '2026_12_10_120000_create_dar_skips_table',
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

    private function onDuty(string $email = 'emp@5core.com'): User
    {
        $u = User::forceCreate(['name' => 'U '.$email, 'email' => $email, 'password' => 'x', 'role' => 'member']);
        $d = AttendanceDevice::create([
            'user_id' => $u->id, 'machine_id' => 'machine-1', 'device_name' => 'PC', 'os_name' => 'Windows',
            'os_version' => '1', 'agent_version' => '1.5.0', 'last_seen_at' => now(), 'is_active' => true,
        ]);
        AttendanceSession::create([
            'user_id' => $u->id, 'attendance_device_id' => $d->id, 'started_at' => now()->subMinutes(5),
            'status' => 'active', 'clock_source' => 'desktop', 'work_location' => 'wfh',
        ]);

        return $u;
    }

    private function agent(User $u, ?string $version = '1.5.0'): self
    {
        Sanctum::actingAs($u, ['attendance:agent']);
        $this->withHeader('X-Machine-Id', 'machine-1');
        if ($version !== null) {
            $this->withHeader('X-Agent-Version', $version);
        }

        return $this;
    }

    private function openSessions(User $u): int
    {
        return AttendanceSession::where('user_id', $u->id)->whereIn('status', ['active', 'paused'])->count();
    }

    public function test_clock_out_is_refused_until_the_dar_is_filed_or_skipped(): void
    {
        $u = $this->onDuty();

        $this->agent($u)->postJson(self::DESKTOP.'/clock-out')
            ->assertStatus(422)
            ->assertJsonPath('dar_required', true)
            ->assertJsonPath('ok', false);
        $this->assertSame(1, $this->openSessions($u), 'session must stay open');
    }

    public function test_submitting_the_dar_allows_clock_out(): void
    {
        $u = $this->onDuty();

        $this->agent($u)->getJson(self::DESKTOP.'/dar/status')->assertOk()->assertJsonPath('satisfied', false);

        $this->agent($u)->postJson(self::DESKTOP.'/dar', ['tasks' => [
            ['task' => 'Fixed listings', 'time_taken' => 90],
            ['task' => 'Vendor calls', 'time_taken' => null],
        ]])->assertOk()->assertJsonPath('created', 2)->assertJsonPath('filed', true);

        $row = Dar::where('user_id', $u->id)->where('task', 'Fixed listings')->firstOrFail();
        $this->assertSame(now()->toDateString(), $row->report_date->toDateString());
        $this->assertSame(2, Dar::where('user_id', $u->id)->count());

        $this->agent($u)->postJson(self::DESKTOP.'/clock-out')->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(0, $this->openSessions($u));
    }

    public function test_skip_for_today_allows_clock_out_without_a_dar(): void
    {
        $u = $this->onDuty();

        $this->agent($u)->postJson(self::DESKTOP.'/dar/skip')->assertOk()->assertJsonPath('skipped', true);
        $this->agent($u)->postJson(self::DESKTOP.'/dar/skip')->assertOk(); // idempotent
        $this->assertSame(1, DarSkip::where('user_id', $u->id)->count());
        $this->assertSame(0, Dar::count());

        $this->agent($u)->postJson(self::DESKTOP.'/clock-out')->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(0, $this->openSessions($u));
    }

    public function test_a_skip_from_another_day_does_not_count(): void
    {
        $u = $this->onDuty();
        DarSkip::create(['user_id' => $u->id, 'skip_date' => now()->subDay()->toDateString()]);
        Dar::create(['user_id' => $u->id, 'report_date' => now()->subDay()->toDateString(), 'task' => 'old']);

        $this->agent($u)->postJson(self::DESKTOP.'/clock-out')->assertStatus(422)->assertJsonPath('dar_required', true);
    }

    public function test_someone_elses_dar_does_not_count(): void
    {
        $u = $this->onDuty();
        $other = User::forceCreate(['name' => 'O', 'email' => 'other@5core.com', 'password' => 'x', 'role' => 'member']);
        Dar::create(['user_id' => $other->id, 'report_date' => now()->toDateString(), 'task' => 'theirs']);
        DarSkip::create(['user_id' => $other->id, 'skip_date' => now()->toDateString()]);

        $this->agent($u)->postJson(self::DESKTOP.'/clock-out')->assertStatus(422);
    }

    public function test_dar_validation_rejects_empty_and_bad_input(): void
    {
        $u = $this->onDuty();

        $this->agent($u)->postJson(self::DESKTOP.'/dar', ['tasks' => []])->assertStatus(422);
        $this->agent($u)->postJson(self::DESKTOP.'/dar', ['tasks' => [['task' => '   ']]])->assertStatus(422);
        $this->agent($u)->postJson(self::DESKTOP.'/dar', ['tasks' => [['task' => 'x', 'time_taken' => -1]]])->assertStatus(422);
        $this->agent($u)->postJson(self::DESKTOP.'/dar', ['tasks' => [['task' => 'x', 'time_taken' => 99999]]])->assertStatus(422);
        $this->assertSame(0, Dar::count());

        // Still not satisfied, so clock out stays blocked.
        $this->agent($u)->postJson(self::DESKTOP.'/clock-out')->assertStatus(422);
    }

    public function test_agents_without_the_dar_screen_can_still_clock_out(): void
    {
        $old = $this->onDuty('old@5core.com');
        $this->agent($old, '1.4.9')->postJson(self::DESKTOP.'/clock-out')->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(0, $this->openSessions($old));

        $none = $this->onDuty('none@5core.com');
        $this->agent($none, null)->postJson(self::DESKTOP.'/clock-out')->assertOk();
        $this->assertSame(0, $this->openSessions($none));
    }

    public function test_the_gate_can_be_switched_off(): void
    {
        config(['attendance.dar.required' => false]);
        $u = $this->onDuty();

        $this->agent($u)->postJson(self::DESKTOP.'/clock-out')->assertOk();
        $this->assertSame(0, $this->openSessions($u));
    }

    public function test_dar_endpoints_need_authentication(): void
    {
        $this->getJson(self::DESKTOP.'/dar/status')->assertStatus(401);
        $this->postJson(self::DESKTOP.'/dar', ['tasks' => [['task' => 'x']]])->assertStatus(401);
        $this->postJson(self::DESKTOP.'/dar/skip')->assertStatus(401);
    }
}
