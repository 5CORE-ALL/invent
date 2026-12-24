<?php

namespace Tests\Feature;

use App\Models\AttendanceDailySummary;
use App\Models\Dar;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * DAR can only be filed for today, and the DAR vs tasks modal gets time spent,
 * missed tasks, and missed DAR flags. Throw-away sqlite file only.
 */
class DarFilingAndUserDetailTest extends TestCase
{
    private string $dbFile = '';

    protected function setUp(): void
    {
        if ((int) ini_get('memory_limit') !== -1 && (int) ini_get('memory_limit') < 512) {
            ini_set('memory_limit', '1G');
        }
        parent::setUp();
        $this->travelTo('2026-12-23 12:00:00'); // a Wednesday, so yesterday is a working day

        $this->dbFile = tempnam(sys_get_temp_dir(), 'darui').'.sqlite';
        touch($this->dbFile);
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => $this->dbFile,
            'cache.default' => 'array',
        ]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        $this->assertSame($this->dbFile, DB::connection()->getDatabaseName());
        Cache::flush();

        foreach ([
            '2014_10_12_000000_create_users_table',
            '2026_06_06_140000_create_dars_table',
            '2026_06_30_100000_create_attendance_monitoring_tables',
            '2026_02_04_035215_create_deleted_tasks_table',
        ] as $m) {
            Artisan::call('migrate', ['--path' => "database/migrations/{$m}.php", '--force' => true]);
        }

        Schema::table('users', function ($t) {
            $t->string('role')->nullable();
            $t->string('avatar')->nullable();
            $t->boolean('is_active')->default(true);
            $t->softDeletes();
        });
        Schema::create('designations', function ($t) {
            $t->id();
            $t->string('name')->nullable();
            $t->timestamps();
        });
        Schema::create('permissions', function ($t) {
            $t->string('role');
            $t->json('permissions');
        });

        Schema::create('tasks', function ($t) {
            $t->id();
            $t->string('title')->nullable();
            $t->string('group')->nullable();
            $t->string('status')->nullable();
            $t->string('assign_to')->nullable();
            $t->integer('eta_time')->nullable();
            $t->integer('etc_done')->nullable();
            $t->dateTime('start_date')->nullable();
            $t->dateTime('completion_date')->nullable();
            $t->tinyInteger('is_missed')->default(0);
            $t->timestamps();
            $t->softDeletes();
        });
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        if ($this->dbFile !== '' && is_file($this->dbFile)) {
            @unlink($this->dbFile);
        }
        parent::tearDown();
    }

    private function user(): User
    {
        return User::forceCreate([
            'name' => 'Asha',
            'email' => 'asha@5core.com',
            'password' => 'x',
            'role' => 'member',
            'created_at' => now()->subDays(20),
        ]);
    }

    public function test_dar_cannot_be_filed_for_yesterday(): void
    {
        $user = $this->user();

        $this->actingAs($user)->postJson('/dar/store', [
            'user_id' => $user->id,
            'report_date' => now()->subDay()->toDateString(),
            'task' => 'Late filing',
            'time_taken' => 30,
        ])->assertStatus(422)
            ->assertJsonPath('message', 'DAR can only be filed for today. Filing it the next day is not allowed.');

        $this->assertSame(0, Dar::count());
    }

    public function test_yesterdays_dar_cannot_be_deleted_the_next_day(): void
    {
        $user = $this->user();
        $row = Dar::create([
            'user_id' => $user->id,
            'report_date' => now()->subDay()->toDateString(),
            'task' => 'Old DAR',
            'time_taken' => 20,
        ]);

        $this->actingAs($user)->postJson('/dar/delete/'.$row->id)
            ->assertStatus(422);

        $this->assertSame(1, Dar::count());
    }

    public function test_yesterdays_dar_cannot_be_updated_the_next_day(): void
    {
        $user = $this->user();
        $row = Dar::create([
            'user_id' => $user->id,
            'report_date' => now()->subDay()->toDateString(),
            'task' => 'Old DAR',
            'time_taken' => 20,
        ]);

        $this->actingAs($user)->postJson('/dar/update/'.$row->id, [
            'user_id' => $user->id,
            'report_date' => now()->toDateString(),
            'task' => 'Edited late',
            'time_taken' => 25,
        ])->assertStatus(422)
            ->assertJsonPath('message', 'DAR can only be filed for today. Filing it the next day is not allowed.');

        $this->assertSame('Old DAR', $row->fresh()->task);
    }

    public function test_dar_can_be_filed_for_today(): void
    {
        $user = $this->user();

        $this->actingAs($user)->postJson('/dar/store', [
            'user_id' => $user->id,
            'report_date' => now()->toDateString(),
            'task' => 'Filed today',
            'time_taken' => 45,
        ])->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame(now()->toDateString(), Dar::first()->report_date->toDateString());
    }

    public function test_user_detail_includes_time_spent_missed_tasks_and_missed_dar(): void
    {
        $user = $this->user();
        $today = now()->toDateString();
        $yesterday = now()->subDay()->toDateString();

        Dar::create([
            'user_id' => $user->id,
            'report_date' => $today,
            'task' => 'Wrote the report',
            'time_taken' => 40,
        ]);

        AttendanceDailySummary::create([
            'user_id' => $user->id,
            'work_date' => $today,
            'active_seconds' => 5400,
            'total_work_seconds' => 7200,
        ]);
        AttendanceDailySummary::create([
            'user_id' => $user->id,
            'work_date' => $yesterday,
            'first_clock_in' => $yesterday.' 09:00:00',
            'active_seconds' => 3600,
            'total_work_seconds' => 3600,
        ]);
        AttendanceDailySummary::create([
            'user_id' => $user->id,
            'work_date' => '2026-12-19',
            'first_clock_in' => '2026-12-19 09:00:00',
            'active_seconds' => 3600,
            'total_work_seconds' => 3600,
        ]);

        DB::table('tasks')->insert([
            'title' => 'Finished listing',
            'group' => 'Ops',
            'status' => 'Done',
            'assign_to' => $user->email,
            'eta_time' => 30,
            'etc_done' => 25,
            'start_date' => $today.' 09:00:00',
            'completion_date' => $today.' 11:00:00',
            'is_missed' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('tasks')->insert([
            'title' => 'Missed follow-up',
            'group' => 'Ops',
            'status' => 'Todo',
            'assign_to' => $user->email,
            'eta_time' => 20,
            'etc_done' => null,
            'start_date' => $yesterday.' 09:00:00',
            'completion_date' => null,
            'is_missed' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $res = $this->actingAs($user)->getJson('/dar/user-detail?user_id='.$user->id)
            ->assertOk()
            ->json();

        $days = collect($res['days'])->keyBy('date');
        $this->assertCount(23, $res['days']);

        $this->assertSame(90, $days[$today]['time_spent']);
        $this->assertFalse($days[$today]['dar_missed']);
        $this->assertCount(1, $days[$today]['dar']);
        $this->assertSame('Finished listing', $days[$today]['tasks'][0]['title']);
        $this->assertFalse($days[$today]['tasks'][0]['missed']);

        $this->assertTrue($days[$yesterday]['logged_in']);
        $this->assertTrue($days[$yesterday]['dar_missed']);
        $this->assertSame([], $days[$yesterday]['dar']);
        $this->assertSame('Missed follow-up', $days[$yesterday]['tasks'][0]['title']);
        $this->assertTrue($days[$yesterday]['tasks'][0]['missed']);

        // A worked Saturday with no DAR is missed. A Sunday with no work is not.
        $this->assertTrue($days['2026-12-19']['logged_in']);
        $this->assertTrue($days['2026-12-19']['dar_missed']);
        $this->assertFalse($days['2026-12-20']['dar_missed']);
        $this->assertFalse($days[now()->subDays(21)->toDateString()]['dar_missed']);
    }
}
