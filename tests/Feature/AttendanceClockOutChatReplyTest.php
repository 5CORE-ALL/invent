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
 * Clock Out shows a popup for unread chat messages, with the chats to reply to.
 * Throw-away sqlite file + array cache only, never a real database.
 */
class AttendanceClockOutChatReplyTest extends TestCase
{
    private const DESKTOP = '/attendance/desktop-api';

    private string $dbFile = '';

    private User $me;

    protected function setUp(): void
    {
        if ((int) ini_get('memory_limit') !== -1 && (int) ini_get('memory_limit') < 512) {
            ini_set('memory_limit', '1G');
        }
        parent::setUp();

        $this->dbFile = tempnam(sys_get_temp_dir(), 'attch').'.sqlite';
        touch($this->dbFile);
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => $this->dbFile,
            'cache.default' => 'array',
            'attendance.dar.required' => true,
            'attendance.chat_reply.required' => true,
            'attendance.chat_reply.must_clear' => false,
            'attendance.chat_reply.min_agent_version' => '1.5.7',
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
        // Only the chat columns this flow touches.
        Schema::create('chat_channels', function ($t) {
            $t->id();
            $t->string('type');
            $t->string('name')->nullable();
            $t->string('dm_key')->nullable();
            $t->boolean('is_archived')->default(false);
            $t->timestamps();
        });
        Schema::create('chat_channel_members', function ($t) {
            $t->id();
            $t->unsignedBigInteger('channel_id');
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('last_read_message_id')->nullable();
            $t->timestamps();
        });
        Schema::create('chat_messages', function ($t) {
            $t->id();
            $t->unsignedBigInteger('channel_id');
            $t->unsignedBigInteger('user_id')->nullable();
            $t->text('body')->nullable();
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

    /** A chat I am in, holding one message per entry of $authors (null = the bot). */
    private function chat(string $type, string $name, array $authors, array $extra = []): int
    {
        $id = DB::table('chat_channels')->insertGetId($extra + ['type' => $type, 'name' => $name]);
        DB::table('chat_channel_members')->insert(['channel_id' => $id, 'user_id' => $this->me->id]);
        foreach ($authors as $author) {
            DB::table('chat_messages')->insert(['channel_id' => $id, 'user_id' => $author, 'body' => 'x']);
        }

        return $id;
    }

    /** On duty, DAR already filed, signed in to the agent. */
    private function ready(string $version = '1.5.7'): void
    {
        $this->me = User::forceCreate(['name' => 'Me', 'email' => 'emp@5core.com', 'password' => 'x', 'role' => 'member']);
        $d = AttendanceDevice::create([
            'user_id' => $this->me->id, 'machine_id' => 'machine-1', 'device_name' => 'PC', 'os_name' => 'Windows',
            'os_version' => '1', 'agent_version' => $version, 'last_seen_at' => now(), 'is_active' => true,
        ]);
        AttendanceSession::create([
            'user_id' => $this->me->id, 'attendance_device_id' => $d->id, 'started_at' => now()->subMinutes(5),
            'status' => 'active', 'clock_source' => 'desktop', 'work_location' => 'wfh',
        ]);
        Dar::create(['user_id' => $this->me->id, 'report_date' => now()->toDateString(), 'task' => 'done']);

        Sanctum::actingAs($this->me, ['attendance:agent']);
        $this->withHeader('X-Machine-Id', 'machine-1')->withHeader('X-Agent-Version', $version);
    }

    public function test_popup_lists_the_unread_chats_and_lets_the_person_clock_out(): void
    {
        $this->ready();
        $ravi = User::forceCreate(['name' => 'Ravi', 'email' => 'ravi@5core.com', 'password' => 'x', 'role' => 'member']);
        $dm = $this->chat('dm', 'Me · Ravi', [$ravi->id, $ravi->id], ['dm_key' => $this->me->id.':'.$ravi->id]);
        $this->chat('bot', 'whatever', [null]);
        $this->chat('public', 'general', [$this->me->id]);                         // only my own message
        $this->chat('group', 'Old', [$ravi->id], ['is_archived' => true]);          // archived chat

        $this->getJson(self::DESKTOP.'/dar/status')->assertOk()
            ->assertJsonPath('chat_replies.chats', 2)
            ->assertJsonPath('chat_replies.messages', 3)
            ->assertJsonPath('chat_replies.list.0', ['id' => $dm, 'name' => 'Ravi', 'unread' => 2])
            ->assertJsonPath('chat_replies.list.1.name', '5 Core Bot');
        $this->postJson(self::DESKTOP.'/clock-out')
            ->assertStatus(422)->assertJsonPath('chat_required', true)->assertJsonPath('chat_replies.must_clear', false);

        $this->postJson(self::DESKTOP.'/clock-out', ['chat_seen' => true])->assertOk()->assertJsonPath('ok', true);
    }

    public function test_no_chat_messages_means_no_popup(): void
    {
        $this->ready();
        $this->chat('public', 'general', []);

        $this->getJson(self::DESKTOP.'/dar/status')->assertOk()->assertJsonPath('chat_replies', null);
        $this->postJson(self::DESKTOP.'/clock-out')->assertOk()->assertJsonPath('ok', true);
    }

    public function test_must_clear_keeps_the_person_clocked_in_until_the_chats_are_read(): void
    {
        config(['attendance.chat_reply.must_clear' => true]);
        $this->ready();
        $this->chat('bot', 'bot', [null]);

        $this->postJson(self::DESKTOP.'/clock-out', ['chat_seen' => true])
            ->assertStatus(422)->assertJsonPath('chat_replies.must_clear', true);

        DB::table('chat_channel_members')->update(['last_read_message_id' => DB::table('chat_messages')->max('id')]);
        $this->postJson(self::DESKTOP.'/clock-out')->assertOk();
    }

    public function test_agents_without_the_popup_are_not_stopped(): void
    {
        $this->ready('1.5.6');
        $this->chat('bot', 'bot', [null]);

        $this->postJson(self::DESKTOP.'/clock-out')->assertOk()->assertJsonPath('ok', true);
    }
}
