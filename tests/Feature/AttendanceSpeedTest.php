<?php

namespace Tests\Feature;

use App\Mail\SpeedTestAlert;
use App\Models\AttendanceDevice;
use App\Models\AttendanceSession;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttendanceSpeedTest extends TestCase
{
    private const API = '/attendance/desktop-api/speed-test';
    private const METRICS = ['download_mbps' => 52.12, 'upload_mbps' => 7.23, 'latency_ms' => 85.1];
    private string $database;
    private AttendanceSession $session;
    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        // The HTTP middleware purges the DB connection between requests.
        $this->database = tempnam(sys_get_temp_dir(), 'speed-test');
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $this->database,
            'cache.default' => 'array', 'session.driver' => 'array']);
        DB::purge('sqlite');
        $this->assertSame($this->database, DB::connection()->getDatabaseName());
        foreach ([
            '2014_10_12_000000_create_users_table',
            '2026_06_30_100000_create_attendance_monitoring_tables',
            '2026_06_30_200000_add_attendance_agent_tables',
            '2026_06_30_300000_add_attendance_break_tracking',
            '2026_12_13_020000_create_speed_tests_table',
        ] as $migration) {
            Artisan::call('migrate', ['--path' => "database/migrations/{$migration}.php", '--force' => true]);
        }
        Schema::table('users', function ($table) {
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
        });
        Schema::create('permissions', function ($table) {
            $table->string('role');
            $table->json('permissions');
        });
        $this->freezeSecond();
        $this->employee = User::forceCreate(['name' => 'Alex', 'email' => 'alex@example.com', 'password' => 'x']);
        $device = AttendanceDevice::create(['user_id' => $this->employee->id, 'machine_id' => 'pc', 'is_active' => true]);
        $this->session = AttendanceSession::create([
            'user_id' => $this->employee->id, 'attendance_device_id' => $device->id,
            'status' => 'active', 'started_at' => now(), 'clock_source' => 'desktop',
            'heartbeat_count' => 1, 'last_activity_state' => 'working',
        ]);
        Sanctum::actingAs($this->employee, ['attendance:agent']);
        $this->withHeader('X-Machine-Id', 'pc');
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        if (isset($this->database)) {
            unlink($this->database);
        }
        parent::tearDown();
    }

    private function claim(): string
    {
        $wait = $this->postJson(self::API.'/claim')->assertOk()->json('retry_after');
        $this->assertGreaterThanOrEqual(60, $wait);
        $this->assertLessThanOrEqual(1800, $wait);
        $this->postJson(self::API.'/claim')->assertJsonPath('retry_after', $wait);
        $this->travel($wait)->seconds();
        $this->session->touch();
        $run = $this->postJson(self::API.'/claim')->assertOk()
            ->assertJson(['download_bytes' => 2097152, 'upload_bytes' => 524288])->json('run_id');
        $this->postJson(self::API.'/claim')->assertJsonPath('retry_after', 900);

        return self::API.'/'.$run;
    }

    public function test_random_schedule_transfers_saves_once_and_alerts_once(): void
    {
        $run = $this->claim();
        $this->postJson($run.'/ping')->assertOk();
        $download = $this->postJson($run.'/download')->assertOk()->assertHeader('Content-Type', 'application/octet-stream');
        $this->assertSame(2097152, strlen($download->getContent()));
        $fast = $this->postJson($run.'/download?bytes=4194304')->assertOk();
        $this->assertSame(4194304, strlen($fast->getContent()));
        $full = $this->postJson($run.'/download?bytes=16777216')->assertOk();
        $this->assertSame(16777216, strlen($full->getContent()));
        $this->postJson($run.'/upload')->assertStatus(422);
        $this->call('POST', $run.'/upload', [], [], [], [
            'HTTP_X_MACHINE_ID' => 'pc', 'CONTENT_TYPE' => 'application/octet-stream',
        ], str_repeat('a', 524288))->assertOk();
        $this->postJson($run.'/complete', ['latency_ms' => -10])->assertStatus(422);
        $this->postJson($run.'/complete', self::METRICS + ['user_id' => 999])->assertOk();
        $this->postJson($run.'/complete', self::METRICS)->assertStatus(409);
        $this->assertDatabaseCount('speed_tests', 1);
        $this->assertDatabaseHas('speed_tests', self::METRICS + ['user_id' => $this->employee->id]);
        $this->artisan('attendance:speed-test-alerts')->assertSuccessful();
        $this->artisan('attendance:speed-test-alerts')->assertSuccessful();
        Mail::assertSent(SpeedTestAlert::class, 1);
        Mail::assertSent(SpeedTestAlert::class, fn ($mail) => $mail->hasTo('president@5core.com')
            && str_contains($mail->render(), '52.12 Mbps'));
        $this->travel(15 * 86400 - 1)->seconds();
        $this->session->touch();
        $this->postJson(self::API.'/claim')->assertJsonPath('retry_after', 1);
        $this->travel(1)->seconds();
        $this->postJson(self::API.'/claim')->assertOk()->assertJsonMissingPath('run_id');
        $this->assertDatabaseCount('speed_tests', 2);
    }

    public function test_only_current_working_machine_can_run_and_interrupted_attempts_are_replaced(): void
    {
        $run = $this->claim();
        AttendanceDevice::create(['user_id' => $this->employee->id, 'machine_id' => 'other', 'is_active' => true]);
        $this->postJson($run.'/download', [], ['X-Machine-Id' => 'other'])->assertForbidden();
        $this->session->update(['last_activity_state' => 'idle']);
        $this->postJson(self::API.'/claim')->assertForbidden();
        $this->session->update(['status' => 'paused', 'last_activity_state' => 'working']);
        $this->postJson($run.'/complete', self::METRICS)->assertForbidden();
        $this->session->update(['status' => 'active']);
        $this->travel(15)->minutes();
        $this->postJson(self::API.'/claim')->assertForbidden();
        $this->session->touch();
        $this->postJson($run.'/complete', self::METRICS)->assertStatus(409);
        $new = $this->postJson(self::API.'/claim')->assertOk()->json('run_id');
        $this->assertNotSame($run, self::API.'/'.$new);
        $this->postJson(self::API.'/'.$new.'/complete', self::METRICS)->assertOk();
        $this->assertDatabaseCount('speed_tests', 1);
    }

    public function test_report_is_restricted_searchable_and_lists_scheduled_checks(): void
    {
        $run = $this->claim();
        $this->postJson($run.'/complete', self::METRICS)->assertOk();
        $url = '/attendance/speed-test';
        $this->actingAs($this->employee, 'web')->getJson($url)->assertForbidden();
        $president = User::forceCreate(['name' => 'President', 'email' => 'president@5core.com', 'password' => 'x']);
        DB::table('speed_tests')->insert(['user_id' => $president->id, 'scheduled_at' => now('UTC')]);
        $report = $this->actingAs($president, 'web')->getJson($url)->assertOk()->assertJsonPath('last_row', 2);
        $rows = collect($report->json('data'));
        $this->assertSame('Pending', $rows->firstWhere('name', 'Alex')['alert']);
        $this->assertNull($rows->firstWhere('name', 'President')['download_mbps']);
        $this->assertSame('Scheduled', $rows->firstWhere('name', 'President')['status']);
        $this->getJson($url.'?search=missing')->assertJsonPath('last_row', 0);
        // The global sidebar has unrelated MySQL-only marketplace queries.
        view()->share('hideInventSidebar', true);
        $this->get($url)->assertOk()->assertSee('id="speed-tests"', false)->assertSee('new Tabulator');
    }
}
