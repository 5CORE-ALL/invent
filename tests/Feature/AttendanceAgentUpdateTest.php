<?php

namespace Tests\Feature;

use App\Http\Middleware\CloseDbConnections;
use App\Models\AttendanceDevice;
use App\Models\User;
use App\Support\AttendanceAgentRelease;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttendanceAgentUpdateTest extends TestCase
{
    private const API = '/attendance/desktop-api';
    private string $root;
    private string $release;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().'/agent-update-'.bin2hex(random_bytes(8));
        $this->release = $this->root.'/app/attendance-releases/1.5.1';
        File::makeDirectory($this->release, 0755, true);
        $this->app->useStoragePath($this->root);
        config([
            'attendance.agent_version' => '1.4.8',
            'attendance.required_agent_version' => '1.5.1',
            'attendance.camera.required' => false,
            'attendance.camera.access_file' => $this->root.'/camera.json',
            'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array', 'session.driver' => 'array',
        ]);
        DB::purge('sqlite');
        $this->withoutMiddleware(CloseDbConnections::class);
        $size = 6 * 1024 * 1024;
        foreach (['5Core-Attendance-Setup.exe', '5Core-Attendance-Mac.dmg'] as $name) {
            $file = fopen($this->release.'/'.$name, 'wb');
            ftruncate($file, $size);
            fclose($file);
        }
        file_put_contents($this->release.'/published.json', json_encode([
            'version' => '1.5.1', 'windows_bytes' => $size, 'mac_bytes' => $size,
        ]));
    }

    protected function tearDown(): void
    {
        if (isset($this->root)) {
            File::deleteDirectory($this->root);
        }
        parent::tearDown();
    }

    public function test_only_a_complete_release_is_advertised_or_required(): void
    {
        $this->getJson(self::API.'/ping')->assertOk()->assertJsonPath('version', '1.5.1')
            ->assertJsonPath('minimum_agent_version', '1.5.1');
        foreach ([null, '', 'bad', '1.2.1', '1.4.10', '1.5.0'] as $old) {
            $this->assertTrue(AttendanceAgentRelease::requiresUpdate($old));
        }
        foreach (['1.5.1', '1.5.10', '2.0.0'] as $new) {
            $this->assertFalse(AttendanceAgentRelease::requiresUpdate($new));
        }
        unlink($this->release.'/5Core-Attendance-Mac.dmg');
        $this->getJson(self::API.'/ping')->assertJsonPath('version', '1.4.8')->assertJsonPath('minimum_agent_version', null);
        $this->assertFalse(AttendanceAgentRelease::requiresUpdate('1.4.10'));
    }

    public function test_only_new_clock_ins_are_blocked_and_downloads_use_the_new_pair(): void
    {
        foreach ([
            '2014_10_12_000000_create_users_table',
            '2026_06_30_100000_create_attendance_monitoring_tables',
            '2026_06_30_200000_add_attendance_agent_tables',
            '2026_06_30_300000_add_attendance_break_tracking',
            '2026_06_30_400000_create_attendance_payroll_tables',
            '2026_10_27_050000_add_timezone_to_attendance_policies',
            '2026_08_21_100000_create_attendance_live_sessions_table',
        ] as $migration) {
            Artisan::call('migrate', ['--path' => "database/migrations/{$migration}.php", '--force' => true]);
        }
        Schema::table('users', function ($table) {
            $table->string('designation')->nullable();
            $table->softDeletes();
        });
        Schema::create('designations', function ($table) {
            $table->id();
            $table->string('name');
        });
        $user = User::forceCreate(['name' => 'Example', 'email' => 'example@5core.com', 'password' => 'x']);
        AttendanceDevice::create(['user_id' => $user->id, 'machine_id' => 'desktop', 'agent_version' => '1.5.1', 'is_active' => true]);
        Sanctum::actingAs($user, ['attendance:agent']);
        $this->withHeader('X-Machine-Id', 'desktop');
        $this->postJson(self::API.'/clock-in')->assertStatus(426);
        $this->withHeader('X-Agent-Version', '1.4.10')->postJson(self::API.'/clock-in')
            ->assertStatus(426)->assertJsonPath('code', 'agent_update_required')
            ->assertJsonPath('agent_update.required', true)->assertJsonPath('agent_update.latest_version', '1.5.1');
        $this->assertDatabaseCount('attendance_sessions', 0);
        $this->withHeader('X-Agent-Version', '1.5.1')->postJson(self::API.'/clock-in')->assertOk();
        $this->withHeader('X-Agent-Version', '1.4.10')->postJson(self::API.'/pause')->assertOk();
        $this->postJson(self::API.'/resume')->assertOk();
        $this->postJson(self::API.'/clock-out')->assertOk();
        $this->actingAs($user, 'web');
        foreach (['windows' => route('attendance.agent.download'), 'mac' => route('attendance.agent.download.mac', 'universal')] as $platform => $url) {
            $response = $this->get($url)->assertOk();
            $this->assertSame(AttendanceAgentRelease::published()[$platform], $response->getFile()->getPathname());
        }
    }
}
