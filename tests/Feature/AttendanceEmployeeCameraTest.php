<?php

namespace Tests\Feature;

use App\Models\AttendanceDevice;
use App\Models\AttendanceSession;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Employee-initiated webcam: the employee turns it on from the desktop agent, only the exact
 * president@5core.com account can see it, nothing is stored. In-memory sqlite + array cache only.
 */
class AttendanceEmployeeCameraTest extends TestCase
{
    private const DESKTOP = '/attendance/desktop-api';

    private string $dbFile = '';

    private string $accessFile = '';

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        if ($this->dbFile !== '' && is_file($this->dbFile)) {
            @unlink($this->dbFile);
        }
        if ($this->accessFile !== '' && is_file($this->accessFile)) {
            @unlink($this->accessFile);
        }
        parent::tearDown();
    }

    protected function setUp(): void
    {
        if ((int) ini_get('memory_limit') !== -1 && (int) ini_get('memory_limit') < 512) {
            ini_set('memory_limit', '1G');
        }
        parent::setUp();

        // Never touch a real database or cache. A throw-away sqlite FILE is used instead of
        // :memory: because HTTP requests in this app reconnect the DB, which drops a memory DB.
        $this->dbFile = tempnam(sys_get_temp_dir(), 'attcam').'.sqlite';
        touch($this->dbFile);
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => $this->dbFile,
            'cache.default' => 'array',
            // Never touch the real storage/app file.
            'attendance.camera.access_file' => ($this->accessFile = sys_get_temp_dir().'/attcam-access-'.uniqid().'.json'),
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
        ] as $m) {
            Artisan::call('migrate', ['--path' => "database/migrations/{$m}.php", '--force' => true]);
        }
        // Columns the production users table has on top of the stock Laravel migration.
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

    private function user(string $email, string $role = 'member'): User
    {
        return User::forceCreate(['name' => 'U '.$email, 'email' => $email, 'password' => 'x', 'role' => $role]);
    }

    private function device(User $u, string $machine = 'machine-1'): AttendanceDevice
    {
        return AttendanceDevice::create([
            'user_id' => $u->id, 'machine_id' => $machine, 'device_name' => 'PC', 'os_name' => 'Windows',
            'os_version' => '1', 'agent_version' => '1.4.8', 'last_seen_at' => now(), 'is_active' => true,
        ]);
    }

    private function attSession(User $u, ?AttendanceDevice $d, string $status = 'active'): AttendanceSession
    {
        return AttendanceSession::create([
            'user_id' => $u->id, 'attendance_device_id' => $d?->id, 'started_at' => now()->subMinutes(5),
            'status' => $status, 'clock_source' => 'desktop', 'work_location' => 'wfh',
        ]);
    }

    private function agent(User $u, string $machine = 'machine-1'): self
    {
        Sanctum::actingAs($u, ['attendance:agent']);

        return $this->withHeader('X-Machine-Id', $machine);
    }

    private function jpeg(): UploadedFile
    {
        // Smallest valid JPEG header + padding; only the signature matters to the server.
        return UploadedFile::fake()->createWithContent('camera.jpg', "\xFF\xD8\xFF\xE0".str_repeat("\x00", 200)."\xFF\xD9");
    }

    private function frame(User $u, ?UploadedFile $file = null)
    {
        return $this->agent($u)->post(self::DESKTOP.'/camera/frame', ['frame' => $file ?? $this->jpeg()], ['Accept' => 'application/json']);
    }

    /** @return array{0: User, 1: User, 2: AttendanceSession} employee, president, active session */
    private function onDuty(): array
    {
        $employee = $this->user('emp@5core.com');
        $president = $this->user('president@5core.com', 'superadmin');
        $d = $this->device($employee);

        return [$employee, $president, $this->attSession($employee, $d)];
    }

    public function test_camera_cannot_start_without_an_active_attendance_session(): void
    {
        $employee = $this->user('emp@5core.com');
        $d = $this->device($employee);

        $this->agent($employee)->postJson(self::DESKTOP.'/camera/start')->assertStatus(422)->assertJsonPath('camera_on', false);

        $this->attSession($employee, $d, 'paused'); // on a break is not "active"
        $this->agent($employee)->postJson(self::DESKTOP.'/camera/start')->assertStatus(422);
    }

    public function test_camera_requires_a_registered_device_and_the_session_device(): void
    {
        [$employee] = $this->onDuty();

        Sanctum::actingAs($employee, ['attendance:agent']);
        $this->postJson(self::DESKTOP.'/camera/start')->assertStatus(422); // no machine id

        // A registered second machine is not the one the session is bound to.
        $this->device($employee, 'machine-2');
        $this->agent($employee, 'machine-2')->postJson(self::DESKTOP.'/camera/start')->assertStatus(422);

        $this->agent($employee, 'machine-1')->postJson(self::DESKTOP.'/camera/start')->assertOk()->assertJsonPath('camera_on', true);
    }

    public function test_agent_camera_api_needs_authentication_and_the_agent_ability(): void
    {
        $this->postJson(self::DESKTOP.'/camera/start')->assertStatus(401);
        $this->postJson(self::DESKTOP.'/camera/frame')->assertStatus(401);
        $this->postJson(self::DESKTOP.'/camera/stop')->assertStatus(401);
    }

    public function test_full_flow_start_view_frame_stop(): void
    {
        [$employee, $president] = $this->onDuty();
        $viewUrl = route('attendance.live.camera', $employee);

        // Camera OFF by default: nothing to see.
        $this->actingAs($president)->get($viewUrl)->assertNoContent()->assertHeader('X-Camera-State', 'off');

        // Employee turns it on.
        $this->agent($employee)->postJson(self::DESKTOP.'/camera/start')->assertOk();

        // Nobody is watching yet: frames are discarded unread.
        $r = $this->frame($employee)->assertOk();
        $this->assertFalse($r->json('accepted'));
        $this->assertTrue($r->json('camera_on'));

        // President opens the page: camera is ON but no frame yet.
        $this->actingAs($president)->get($viewUrl)->assertNoContent()->assertHeader('X-Camera-State', 'connecting');

        // Next frame is kept for the President and served as JPEG, never cacheable.
        $r = $this->frame($employee)->assertOk();
        $this->assertTrue($r->json('accepted'));
        $this->assertTrue($r->json('viewer_active'));

        $view = $this->actingAs($president)->get($viewUrl);
        $view->assertOk()->assertHeader('X-Camera-State', 'on');
        $this->assertSame('image/jpeg', $view->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', (string) $view->headers->get('Cache-Control'));
        $this->assertSame('nosniff', $view->headers->get('X-Content-Type-Options'));
        $this->assertStringStartsWith("\xFF\xD8\xFF", $view->getContent());

        // Employee turns it off: gone immediately, frame and flag dropped.
        $this->agent($employee)->postJson(self::DESKTOP.'/camera/stop')->assertOk()->assertJsonPath('camera_on', false);
        $this->actingAs($president)->get($viewUrl)->assertNoContent()->assertHeader('X-Camera-State', 'off');
        $this->assertFalse($this->frame($employee)->json('accepted'));
        $this->assertNull(Cache::get('attendance:camera:frame:'.$employee->id));
    }

    public function test_nothing_is_written_to_disk_or_database(): void
    {
        [$employee, $president] = $this->onDuty();
        $tablesBefore = Schema::getTableListing();

        $this->agent($employee)->postJson(self::DESKTOP.'/camera/start')->assertOk();
        $this->actingAs($president)->get(route('attendance.live.camera', $employee));
        $this->frame($employee)->assertOk();
        $this->actingAs($president)->get(route('attendance.live.camera', $employee))->assertOk();

        $this->assertSame([], Storage::disk('attendance')->allFiles());
        $this->assertSame(0, DB::table('attendance_screenshots')->count());
        $this->assertSame($tablesBefore, Schema::getTableListing());
    }

    public function test_non_jpeg_and_oversized_frames_are_rejected(): void
    {
        [$employee, $president] = $this->onDuty();
        $this->agent($employee)->postJson(self::DESKTOP.'/camera/start')->assertOk();
        $this->actingAs($president)->get(route('attendance.live.camera', $employee));

        $html = UploadedFile::fake()->createWithContent('camera.jpg', '<html><script>alert(1)</script></html>');
        $this->frame($employee, $html)->assertStatus(422);

        $big = UploadedFile::fake()->createWithContent('camera.jpg', "\xFF\xD8\xFF\xE0".str_repeat('a', 600 * 1024));
        $this->frame($employee, $big)->assertStatus(422);

        $this->actingAs($president)->get(route('attendance.live.camera', $employee))->assertHeader('X-Camera-State', 'connecting');
    }

    public function test_camera_stops_when_attendance_ends_or_pauses(): void
    {
        [$employee, $president, $session] = $this->onDuty();
        $viewUrl = route('attendance.live.camera', $employee);

        // Clock out through the agent API.
        $this->agent($employee)->postJson(self::DESKTOP.'/camera/start')->assertOk();
        $this->agent($employee)->postJson(self::DESKTOP.'/clock-out')->assertOk();
        $this->actingAs($president)->get($viewUrl)->assertHeader('X-Camera-State', 'off');

        // Attendance ended some other way (auto close / admin) without the agent saying anything.
        $s2 = $this->attSession($employee, AttendanceDevice::where('user_id', $employee->id)->first());
        $this->agent($employee)->postJson(self::DESKTOP.'/camera/start')->assertOk();
        $s2->update(['status' => 'completed', 'ended_at' => now()]);
        $this->actingAs($president)->get($viewUrl)->assertHeader('X-Camera-State', 'off');
        $r = $this->frame($employee)->assertOk();
        $this->assertTrue($r->json('stop'));
        $this->assertFalse($r->json('accepted'));

        // Break (pause) turns it off as well; it never comes back on its own.
        $s3 = $this->attSession($employee, AttendanceDevice::where('user_id', $employee->id)->first());
        $this->agent($employee)->postJson(self::DESKTOP.'/camera/start')->assertOk();
        $this->agent($employee)->postJson(self::DESKTOP.'/pause')->assertOk();
        $this->actingAs($president)->get($viewUrl)->assertHeader('X-Camera-State', 'off');
        $this->agent($employee)->postJson(self::DESKTOP.'/resume')->assertOk();
        $this->actingAs($president)->get($viewUrl)->assertHeader('X-Camera-State', 'off');
    }

    public function test_camera_state_expires_when_the_agent_disappears(): void
    {
        [$employee, $president] = $this->onDuty();
        $this->agent($employee)->postJson(self::DESKTOP.'/camera/start')->assertOk();
        $this->actingAs($president)->get(route('attendance.live.camera', $employee))->assertHeader('X-Camera-State', 'connecting');

        // App crashed / network gone for longer than the state TTL.
        Cache::forget('attendance:camera:state:'.$employee->id);
        $this->actingAs($president)->get(route('attendance.live.camera', $employee))->assertHeader('X-Camera-State', 'off');

        // The agent still has the camera on locally and reconnects: it re-announces itself.
        $r = $this->frame($employee)->assertOk();
        $this->assertFalse($r->json('camera_on'));
        $this->assertFalse($r->json('stop'));
        $this->agent($employee)->postJson(self::DESKTOP.'/camera/start')->assertOk();
        $this->actingAs($president)->get(route('attendance.live.camera', $employee))->assertHeader('X-Camera-State', 'connecting');
    }

    public function test_only_the_exact_president_account_can_view_the_camera(): void
    {
        [$employee, $president] = $this->onDuty();
        $this->agent($employee)->postJson(self::DESKTOP.'/camera/start')->assertOk();
        $this->actingAs($president)->get(route('attendance.live.camera', $employee));
        $this->frame($employee)->assertOk();
        $url = route('attendance.live.camera', $employee);

        $this->actingAs($president)->get($url)->assertOk();
        // Shobha's account is the only other allowed viewer.
        $shobha = $this->user('software5@5core.com', 'superadmin');
        $this->actingAs($shobha)->get($url)->assertOk()->assertHeader('X-Camera-State', 'on');

        foreach ([
            ['admin@5core.com', 'admin'],
            ['manager@5core.com', 'manager'],
            ['software@5core.com', 'superadmin'],
            ['hr@5core.com', 'superadmin'],
            ['tech-support@5core.com', 'superadmin'],
            ['president@5core.com.evil.com', 'superadmin'],
            ['xpresident@5core.com', 'superadmin'],
            ['president2@5core.com', 'superadmin'],
        ] as [$email, $role]) {
            $other = $this->user($email, $role);
            $this->actingAs($other)->get($url)->assertForbidden();
        }

        // The employee cannot view their own (or anybody's) camera through the viewer route.
        $this->actingAs($employee)->get($url)->assertForbidden();

    }

    public function test_live_page_shows_the_camera_box_only_to_the_president(): void
    {
        [$employee, $president] = $this->onDuty();
        $admin = $this->user('software@5core.com', 'superadmin');

        $page = $this->actingAs($president)->get(route('attendance.live.show', $employee))->assertOk();
        $page->assertSee('id="camBox"', false)->assertSee('Camera OFF')->assertSee('id="camAvatar"', false);
        $jsonUrl = str_replace('/', '\\/', route('attendance.live.camera', $employee)); // @json escapes slashes
        $page->assertSee($jsonUrl, false);
        // The screen video elements are still there and separate from the camera box.
        $page->assertSee('id="liveVideo"', false)->assertSee('id="liveCanvas"', false);

        $adminPage = $this->actingAs($admin)->get(route('attendance.live.show', $employee))->assertOk();
        $adminPage->assertDontSee('id="camBox"', false);
        $adminPage->assertDontSee($jsonUrl, false);
    }

    public function test_guests_cannot_view_the_camera(): void
    {
        [$employee] = $this->onDuty();

        $this->get(route('attendance.live.camera', $employee))->assertRedirect();
    }

    public function test_employee_only_controls_their_own_camera(): void
    {
        [$employee, $president] = $this->onDuty();
        $other = $this->user('other@5core.com');
        $otherDevice = $this->device($other);
        $this->attSession($other, $otherDevice);

        $this->agent($employee)->postJson(self::DESKTOP.'/camera/start')->assertOk();
        $this->agent($other)->postJson(self::DESKTOP.'/camera/start')->assertOk();

        // Other employee turning theirs off must not affect the first employee.
        $this->agent($other)->postJson(self::DESKTOP.'/camera/stop')->assertOk();
        $this->actingAs($president)->get(route('attendance.live.camera', $employee))->assertHeader('X-Camera-State', 'connecting');
        $this->actingAs($president)->get(route('attendance.live.camera', $other))->assertHeader('X-Camera-State', 'off');

        // No route lets an employee pick another user: the agent API has no user parameter at all.
        $this->assertStringNotContainsString('{user', route('attendance.desktop-api.camera.frame', [], false));
    }

    public function test_camera_requirement_defaults_off_and_screen_live_is_independent(): void
    {
        // The requirement is a master switch that defaults to OFF (nothing is forced until it is enabled).
        $this->assertFalse((bool) config('attendance.camera.required'));

        [$employee] = $this->onDuty();
        // Camera works without any screen live-watch request being open.
        $this->agent($employee)->postJson(self::DESKTOP.'/camera/start')->assertOk();
        $this->assertFalse(app(\App\Services\Attendance\AttendanceLiveWatchService::class)->isWatchRequested($employee->id));

        // ...and the screen live-watch command is unaffected by camera state.
        $this->agent($employee)->getJson(self::DESKTOP.'/live-command')->assertOk()->assertJsonPath('live_watch.requested', false);
    }

    // ---- Camera REQUIRED for the timer (President / Shobha approve who may work with it OFF) ----

    private function requireCamera(bool $on = true): void
    {
        config(['attendance.camera.required' => $on]);
    }

    private function access(): \App\Services\Attendance\AttendanceCameraAccess
    {
        return app(\App\Services\Attendance\AttendanceCameraAccess::class);
    }

    public function test_camera_is_not_required_until_the_master_switch_is_on(): void
    {
        $this->assertFalse((bool) config('attendance.camera.required'));
        $employee = $this->user('emp@5core.com');
        $this->device($employee);

        $this->agent($employee)->getJson(self::DESKTOP.'/live-command')->assertOk()->assertJsonPath('camera_required', false);
        $this->agent($employee)->postJson(self::DESKTOP.'/clock-in')->assertOk(); // nothing changes while it is off
    }

    public function test_timer_does_not_start_unless_the_camera_is_on(): void
    {
        $this->requireCamera();
        $employee = $this->user('emp@5core.com');
        $this->device($employee);

        $this->agent($employee)->getJson(self::DESKTOP.'/live-command')->assertOk()->assertJsonPath('camera_required', true);

        // No camera: clock-in is refused and no session is created.
        $this->agent($employee)->postJson(self::DESKTOP.'/clock-in')
            ->assertStatus(422)->assertJsonPath('code', 'camera_required')->assertJsonPath('ok', false);
        $this->assertSame(0, AttendanceSession::query()->where('user_id', $employee->id)->count());

        // Camera can be switched on before the timer (even though nobody is clocked in)...
        $this->agent($employee)->postJson(self::DESKTOP.'/camera/start')->assertOk()->assertJsonPath('camera_on', true);
        $f = $this->frame($employee)->assertOk();
        $this->assertTrue($f->json('camera_on'));
        $this->assertFalse((bool) $f->json('stop'));

        // ...and then the timer starts, with the camera attached to the new session.
        $this->agent($employee)->postJson(self::DESKTOP.'/clock-in')->assertOk()->assertJsonPath('session.status', 'active');
        $this->assertTrue($this->frame($employee)->json('camera_on'));
    }

    public function test_resume_from_a_break_needs_the_camera_again(): void
    {
        $this->requireCamera();
        [$employee, $president] = $this->onDuty();
        $this->agent($employee)->postJson(self::DESKTOP.'/camera/start')->assertOk();

        $this->agent($employee)->postJson(self::DESKTOP.'/pause')->assertOk()->assertJsonPath('status', 'paused');
        // Pausing switches the camera off, so resuming without turning it back on is refused.
        $this->agent($employee)->postJson(self::DESKTOP.'/resume')->assertStatus(422)->assertJsonPath('code', 'camera_required');
        $this->assertSame('paused', AttendanceSession::query()->where('user_id', $employee->id)->first()->status);

        $this->agent($employee)->postJson(self::DESKTOP.'/camera/start')->assertOk();
        $this->agent($employee)->postJson(self::DESKTOP.'/resume')->assertOk()->assertJsonPath('status', 'active');
        $this->assertTrue($this->frame($employee)->json('camera_on'));
    }

    public function test_an_employee_approved_for_camera_off_can_work_without_it(): void
    {
        $this->requireCamera();
        $approved = $this->user('off@5core.com');
        $other = $this->user('must@5core.com');
        $this->device($approved);
        $this->device($other, 'machine-2');
        $this->access()->setOffApproved($approved->id, true, 1);

        $this->agent($approved)->getJson(self::DESKTOP.'/live-command')->assertOk()->assertJsonPath('camera_required', false);
        $this->agent($approved)->postJson(self::DESKTOP.'/clock-in')->assertOk();

        // The approval is per employee: everyone else still needs the camera.
        $this->agent($other, 'machine-2')->postJson(self::DESKTOP.'/clock-in')->assertStatus(422)->assertJsonPath('code', 'camera_required');

        // Taking the approval away brings the requirement back (resume after a break needs the camera).
        $this->access()->setOffApproved($approved->id, false, 1);
        $this->agent($approved)->postJson(self::DESKTOP.'/pause')->assertOk();
        $this->agent($approved)->postJson(self::DESKTOP.'/resume')->assertStatus(422);
    }

    public function test_allowing_the_camera_does_not_exempt_anyone(): void
    {
        // Only an explicit camera-OFF approval exempts; using/enabling the camera never does.
        $this->requireCamera();
        $employee = $this->user('emp@5core.com');
        $this->device($employee);
        $this->agent($employee)->postJson(self::DESKTOP.'/camera/start')->assertOk();
        Cache::forget('attendance:camera:state:'.$employee->id); // the camera went off again
        $this->agent($employee)->postJson(self::DESKTOP.'/clock-in')->assertStatus(422)->assertJsonPath('code', 'camera_required');
    }

    public function test_server_pauses_a_required_timer_whose_camera_stays_off(): void
    {
        $this->requireCamera();
        config(['attendance.camera.required_server_pause_seconds' => 30]);
        $employee = $this->user('emp@5core.com');
        $d = $this->device($employee);
        $this->attSession($employee, $d); // running timer, camera never on (e.g. old app)

        $beat = fn () => $this->agent($employee)->postJson(self::DESKTOP.'/heartbeat', [
            'is_active' => true, 'activity_state' => 'working', 'elapsed_seconds' => 15, 'idle_seconds' => 0,
        ]);

        $this->assertNull($beat()->assertOk()->json('camera_paused'));
        $this->travel(40)->seconds();
        $r = $beat()->assertOk();
        $this->assertTrue($r->json('camera_paused'));
        $this->assertSame('paused', AttendanceSession::query()->where('user_id', $employee->id)->first()->status);

        // With the camera ON the timer is left alone.
        $this->agent($employee)->postJson(self::DESKTOP.'/camera/start')->assertOk();
        $this->agent($employee)->postJson(self::DESKTOP.'/resume')->assertOk();
        $this->travel(60)->seconds();
        $this->agent($employee)->postJson(self::DESKTOP.'/camera/start')->assertOk();
        $this->assertNull($beat()->assertOk()->json('camera_paused'));
    }

    public function test_only_president_and_shobha_can_open_or_change_camera_access(): void
    {
        // The real team query uses MySQL REGEXP (not in SQLite); the list itself is not what is tested here.
        $this->partialMock(\App\Services\Attendance\AttendanceService::class, function ($m) {
            $m->shouldReceive('monitorableEmployees')->andReturnUsing(fn () => User::query()->orderBy('name')->get());
        });
        // The real app layout needs dozens of tables (menus, permissions...); render the page in a bare layout.
        $stub = sys_get_temp_dir().'/attcam-views-'.uniqid();
        mkdir($stub.'/layouts', 0777, true);
        file_put_contents($stub.'/layouts/vertical.blade.php', '@yield("content")');
        \Illuminate\Support\Facades\View::getFinder()->prependLocation($stub);
        \Illuminate\Support\Facades\View::flushFinderCache();

        $employee = $this->user('emp@5core.com');
        $president = $this->user('president@5core.com', 'superadmin');
        $shobha = $this->user('software5@5core.com', 'member');

        $url = route('attendance.camera-access');
        $post = route('attendance.camera-access.update', $employee);

        $this->get($url)->assertRedirect(); // guests
        foreach ([
            $this->user('software@5core.com', 'superadmin'),
            $this->user('hr@5core.com', 'admin'),
            $this->user('tech-support@5core.com', 'admin'),
            $employee,
        ] as $nope) {
            $this->actingAs($nope)->get($url)->assertForbidden();
            $this->actingAs($nope)->postJson($post, ['approved' => true])->assertForbidden();
        }
        $this->assertFalse($this->access()->isOffApproved($employee->id));

        $this->actingAs($president)->get($url)->assertOk()->assertSee('Camera Access')->assertSee('emp@5core.com')->assertSee('Camera required');
        $this->actingAs($shobha)->postJson($post, ['approved' => true])->assertOk()->assertJsonPath('approved', true);
        $this->assertTrue($this->access()->isOffApproved($employee->id));

        // The page shows the saved state, and bad input is rejected.
        $this->actingAs($president)->get($url)->assertOk()->assertSee('Approved (camera may be OFF)');
        $this->actingAs($president)->postJson($post, [])->assertStatus(422);
    }

    public function test_camera_off_approvals_are_saved_per_employee_without_the_database(): void
    {
        $a = $this->user('a@5core.com');
        $b = $this->user('b@5core.com');
        $access = $this->access();

        $access->setOffApproved($a->id, true, 1);
        $access->setOffApproved($b->id, true, 1);
        $access->setOffApproved($b->id, false, 1);

        $this->assertTrue($access->isOffApproved($a->id));
        $this->assertFalse($access->isOffApproved($b->id));
        $this->assertSame([$a->id], array_keys($access->approvedOff()));
        $this->assertFileExists($this->accessFile);
        $this->assertSame([], Storage::disk('attendance')->allFiles());
    }

    // ---- Once the employee turned the camera ON, only the President can turn it off ----

    public function test_president_can_turn_an_active_camera_off_and_the_agent_is_told_to_stop(): void
    {
        [$employee, $president] = $this->onDuty();
        $offUrl = route('attendance.live.camera.off', $employee);
        $viewUrl = route('attendance.live.camera', $employee);

        $this->agent($employee)->postJson(self::DESKTOP.'/camera/start')->assertOk();
        $this->actingAs($president)->get($viewUrl)->assertHeader('X-Camera-State', 'connecting');
        $this->assertTrue($this->frame($employee)->json('accepted'));

        $this->actingAs($president)->postJson($offUrl)->assertOk()->assertJsonPath('camera_on', false);

        // Gone for the viewer straight away.
        $this->actingAs($president)->get($viewUrl)->assertNoContent()->assertHeader('X-Camera-State', 'off');

        // The employee's agent is told to stop on its next frame, which is not stored.
        $r = $this->frame($employee)->assertOk();
        $this->assertTrue($r->json('stop'));
        $this->assertSame('president', $r->json('reason'));
        $this->assertFalse($r->json('accepted'));
        $this->actingAs($president)->get($viewUrl)->assertNoContent()->assertHeader('X-Camera-State', 'off');

        // The signal is one-shot, and the employee may switch the camera on again later (not a block).
        $this->agent($employee)->postJson(self::DESKTOP.'/camera/start')->assertOk();
        $this->assertFalse((bool) $this->frame($employee)->json('stop'));
    }

    public function test_only_the_president_accounts_can_turn_a_camera_off_and_see_who_is_on(): void
    {
        // The real team query uses MySQL REGEXP (not in SQLite).
        $this->partialMock(\App\Services\Attendance\AttendanceService::class, function ($m) {
            $m->shouldReceive('monitorableEmployees')->andReturnUsing(fn () => User::query()->orderBy('name')->get());
        });
        [$employee] = $this->onDuty();
        $offUrl = route('attendance.live.camera.off', $employee);
        $this->agent($employee)->postJson(self::DESKTOP.'/camera/start')->assertOk();

        foreach ([
            $employee,
            $this->user('software@5core.com', 'superadmin'),
            $this->user('hr@5core.com', 'admin'),
        ] as $nope) {
            $this->actingAs($nope)->postJson($offUrl)->assertForbidden();
            $this->actingAs($nope)->getJson(route('attendance.camera-access.status'))->assertForbidden();
        }
        // Still running: nobody unauthorised could stop it, and the employee has no stop-by-others path.
        $this->assertTrue($this->frame($employee)->json('camera_on'));

        $shobha = $this->user('software5@5core.com');
        $this->actingAs($shobha)->getJson(route('attendance.camera-access.status'))->assertOk()->assertJsonPath('on.0', $employee->id);
        $this->actingAs($shobha)->postJson($offUrl)->assertOk();
        $this->actingAs($shobha)->getJson(route('attendance.camera-access.status'))->assertOk()->assertJsonPath('on', []);
    }
}
