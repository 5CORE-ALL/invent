<?php

namespace Tests\Feature;

use App\Models\AttendanceDevice;
use App\Models\AttendanceSession;
use App\Models\ChatMessage;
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
 * Clock Out offers to message everyone who still has to finish a task the person assigned.
 * Throw-away sqlite file + array cache only, never a real database.
 */
class AttendanceClockOutTaskReminderTest extends TestCase
{
    private const DESKTOP = '/attendance/desktop-api';

    private string $dbFile = '';

    protected function setUp(): void
    {
        if ((int) ini_get('memory_limit') !== -1 && (int) ini_get('memory_limit') < 512) {
            ini_set('memory_limit', '1G');
        }
        parent::setUp();

        $this->dbFile = tempnam(sys_get_temp_dir(), 'attrm').'.sqlite';
        touch($this->dbFile);
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => $this->dbFile,
            'cache.default' => 'array',
            'attendance.dar.required' => true,
            'attendance.done_tasks.required' => true,
            'attendance.done_tasks.must_clear' => false,
            'attendance.done_tasks.min_agent_version' => '1.5.5',
            'attendance.task_reminders.required' => true,
            'attendance.task_reminders.must_send' => false,
            'attendance.task_reminders.min_agent_version' => '1.5.6',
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
            $t->string('title')->nullable();
            $t->string('status')->nullable();
            $t->string('assignor')->nullable();
            $t->string('assign_to')->nullable();
            $t->dateTime('start_date')->nullable();
            $t->softDeletes();
        });
        // Only the chat columns this flow touches.
        Schema::create('chat_channels', function ($t) {
            $t->id();
            $t->string('type');
            $t->string('name')->nullable();
            $t->string('slug')->nullable();
            $t->string('dm_key')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });
        Schema::create('chat_channel_members', function ($t) {
            $t->id();
            $t->unsignedBigInteger('channel_id');
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('last_read_message_id')->nullable();
            $t->boolean('muted')->default(false);
            $t->timestamps();
        });
        Schema::create('chat_messages', function ($t) {
            $t->id();
            $t->unsignedBigInteger('channel_id');
            $t->unsignedBigInteger('user_id')->nullable();
            $t->boolean('is_bot')->default(false);
            $t->text('body')->nullable();
            $t->string('command')->nullable();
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

    private function user(string $name, string $email, bool $active = true): User
    {
        return User::forceCreate(['name' => $name, 'email' => $email, 'password' => 'x', 'role' => 'member', 'is_active' => $active]);
    }

    private function task(string $title, string $assignTo, string $status = 'Todo', array $extra = []): void
    {
        DB::table('tasks')->insert($extra + [
            'title' => $title, 'status' => $status, 'assignor' => 'boss@5core.com', 'assign_to' => $assignTo,
        ]);
    }

    /** On duty, DAR already filed, signed in to the agent. */
    private function ready(string $version = '1.5.6'): User
    {
        $u = $this->user('Boss', 'boss@5core.com');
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

    public function test_everyone_with_unfinished_tasks_is_messaged_once(): void
    {
        $boss = $this->ready();
        $ravi = $this->user('Ravi Kumar', 'ravi@5core.com');
        $asha = $this->user('Asha', 'asha@5core.com');
        $this->user('Left', 'left@5core.com', false);
        $this->task('Pack boxes', 'ravi@5core.com');
        $this->task('Count stock', ' RAVI@5core.com , asha@5core.com', 'Working');
        $this->task('Finished', 'ravi@5core.com', 'Done');
        $this->task('Cleared', 'ravi@5core.com', 'Todo', ['deleted_at' => now()]);
        $this->task('Next week', 'ravi@5core.com', 'Todo', ['start_date' => now()->addWeek()]);
        $this->task('Gone', 'left@5core.com');
        $this->task('Mine', 'boss@5core.com');

        $this->getJson(self::DESKTOP.'/dar/status')->assertOk()
            ->assertJsonPath('task_reminders.people', 2)
            ->assertJsonPath('task_reminders.tasks', 2)
            ->assertJsonPath('task_reminders.recipients.0', ['name' => 'Ravi Kumar', 'tasks' => 2]);
        // The Done task brings up its own popup first; answering it leads to this one.
        $this->postJson(self::DESKTOP.'/clock-out')
            ->assertStatus(422)->assertJsonPath('done_tasks_required', true);
        $this->postJson(self::DESKTOP.'/clock-out', ['done_tasks_seen' => true])
            ->assertStatus(422)->assertJsonPath('task_reminders_required', true);

        $this->postJson(self::DESKTOP.'/tasks/remind', ['note' => 'Today please.'])
            ->assertOk()->assertJsonPath('sent', 2)->assertJsonPath('failed', 0)->assertJsonPath('task_reminders', null);

        $messages = ChatMessage::query()->orderBy('id')->get();
        $this->assertCount(2, $messages);
        $this->assertSame([$boss->id, $boss->id], $messages->pluck('user_id')->map(fn ($id) => (int) $id)->all());
        $this->assertStringContainsString('Hi Ravi, please finish the 2 tasks', $messages[0]->body);
        $this->assertStringContainsString('• Pack boxes', $messages[0]->body);
        $this->assertStringContainsString('Today please.', $messages[0]->body);
        $this->assertStringNotContainsString('Pack boxes', $messages[1]->body);
        $this->assertSame(
            [$boss->id.':'.$ravi->id, $boss->id.':'.$asha->id],
            DB::table('chat_channels')->orderBy('id')->pluck('dm_key')->all()
        );

        // Sending again the same day does nothing, and Clock Out goes through.
        $this->postJson(self::DESKTOP.'/tasks/remind')->assertOk()->assertJsonPath('sent', 0);
        $this->postJson(self::DESKTOP.'/clock-out', ['done_tasks_seen' => true])->assertOk()->assertJsonPath('ok', true);
    }

    public function test_the_person_may_clock_out_without_sending(): void
    {
        $this->ready();
        $this->user('Ravi', 'ravi@5core.com');
        $this->task('Pack boxes', 'ravi@5core.com');

        $this->postJson(self::DESKTOP.'/clock-out', ['task_reminders_seen' => true])->assertOk();
        $this->assertSame(0, ChatMessage::query()->count());
    }

    public function test_must_send_keeps_the_person_clocked_in_until_the_messages_are_sent(): void
    {
        config(['attendance.task_reminders.must_send' => true]);
        $this->ready();
        $this->user('Ravi', 'ravi@5core.com');
        $this->task('Pack boxes', 'ravi@5core.com');

        $this->postJson(self::DESKTOP.'/clock-out', ['task_reminders_seen' => true])
            ->assertStatus(422)->assertJsonPath('task_reminders.must_send', true);
        $this->postJson(self::DESKTOP.'/tasks/remind')->assertOk();
        $this->postJson(self::DESKTOP.'/clock-out')->assertOk();
    }

    public function test_agents_without_the_popup_are_not_stopped(): void
    {
        $this->ready('1.5.5');
        $this->user('Ravi', 'ravi@5core.com');
        $this->task('Pack boxes', 'ravi@5core.com');

        $this->postJson(self::DESKTOP.'/clock-out')->assertOk()->assertJsonPath('ok', true);
    }
}
