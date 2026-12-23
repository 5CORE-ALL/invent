<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AutomatedTaskL2PermissionTest extends TestCase
{
    private int $taskId = 0;

    private User $assignor;

    private User $assignee;

    private User $outsider;

    private User $fullEditor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assignor = User::where('email', 'mgr-operations@5core.com')->firstOrFail();
        $this->assignee = User::where('email', 'ecomm1@5core.com')->firstOrFail();
        $this->outsider = User::where('email', 'dispatch@5core.com')->firstOrFail();
        $this->fullEditor = User::where('email', 'president@5core.com')->firstOrFail();

        $this->taskId = (int) DB::table('automate_tasks')->insertGetId([
            'title' => 'L2 permission test '.uniqid(),
            'group' => 'TEST-L2',
            'priority' => 'Normal',
            'description' => 'keep-me',
            'eta_time' => 10,
            'assignor' => $this->assignor->email,
            'assign_to' => $this->assignee->email,
            'link1' => 'https://example.com/l1',
            'link2' => 'https://example.com/l2-old',
            'link3' => 'https://example.com/sop',
            'link4' => 'https://example.com/video',
            'schedule_type' => 'daily',
            'schedule_time' => '12:00:00',
            'schedule_days' => '',
            'status' => 'Todo',
            'order' => 0,
            'workspace' => 0,
            'split_tasks' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        if (! empty($this->taskId)) {
            DB::table('tasks')->where('automate_task_id', $this->taskId)->delete();
            DB::table('automate_tasks')->where('id', $this->taskId)->delete();
        }

        parent::tearDown();
    }

    public function test_assignee_can_open_edit_form_with_only_l2_unlocked(): void
    {
        $response = $this->actingAs($this->assignee)->get('/tasks/automated/'.$this->taskId.'/edit');

        $response->assertOk();
        $response->assertSee('You can update L1, L2, Training, Video, Form, Form Report, Checklist, Image and Time. Other fields stay locked.');
        $response->assertDontSee('id="channel-task-from-edit-btn"', false);
        $response->assertDontSee('id="duplicate-from-edit-btn"', false);
        $this->assertDoesNotMatchRegularExpression('/id="l1"[^>]*(readonly|disabled)/', $response->getContent());
        $this->assertDoesNotMatchRegularExpression('/id="l2"[^>]*(readonly|disabled)/', $response->getContent());
        $this->assertDoesNotMatchRegularExpression('/id="training_link"[^>]*(readonly|disabled)/', $response->getContent());
        $this->assertDoesNotMatchRegularExpression('/id="video_link"[^>]*(readonly|disabled)/', $response->getContent());
        $this->assertDoesNotMatchRegularExpression('/id="image"[^>]*(readonly|disabled)/', $response->getContent());
        $this->assertDoesNotMatchRegularExpression('/id="schedule_time"[^>]*(readonly|disabled)/', $response->getContent());
        $this->assertMatchesRegularExpression('/id="title"[^>]*(readonly|disabled)/', $response->getContent());
        $this->assertMatchesRegularExpression('/id="group"[^>]*(readonly|disabled)/', $response->getContent());
        $this->assertMatchesRegularExpression('/id="assignor_id"[^>]*readonly/', $response->getContent());
        $this->assertMatchesRegularExpression('/id="assignee_id"[^>]*readonly/', $response->getContent());
        $this->assertDoesNotMatchRegularExpression('/<select[^>]*id="assignor_id"/', $response->getContent());
        $this->assertDoesNotMatchRegularExpression('/<select[^>]*id="assignee_id"/', $response->getContent());
    }

    public function test_assignor_still_gets_the_full_edit_form(): void
    {
        $response = $this->actingAs($this->assignor)->get('/tasks/automated/'.$this->taskId.'/edit');

        $response->assertOk();
        $response->assertSee('Edit Automated Task');
        $response->assertSee('id="channel-task-from-edit-btn"', false);
        $response->assertDontSee('Other fields stay locked.');
        $this->assertDoesNotMatchRegularExpression('/id="title"[^>]*(readonly|disabled)/', $response->getContent());
        $this->assertDoesNotMatchRegularExpression('/id="l1"[^>]*(readonly|disabled)/', $response->getContent());
    }

    public function test_president_still_gets_the_full_edit_form(): void
    {
        $response = $this->actingAs($this->fullEditor)->get('/tasks/automated/'.$this->taskId.'/edit');

        $response->assertOk();
        $response->assertSee('id="channel-task-from-edit-btn"', false);
        $this->assertDoesNotMatchRegularExpression('/id="title"[^>]*(readonly|disabled)/', $response->getContent());
    }

    public function test_assignee_can_save_l2_from_the_form_and_other_fields_stay_put(): void
    {
        $this->actingAs($this->assignee)
            ->put('/tasks/automated/'.$this->taskId, [
                'title' => 'Hacked title',
                'group' => 'HACKED',
                'schedule_type' => 'monthly',
                'l1' => 'https://example.com/l1-new',
                'l2' => 'https://example.com/l2-new',
                'training_link' => 'https://example.com/sop-new',
                'video_link' => 'https://example.com/video-new',
                'schedule_time' => '09:30',
                'etc_minutes' => 99,
            ])
            ->assertRedirect(route('tasks.automated'));

        $row = DB::table('automate_tasks')->where('id', $this->taskId)->first();
        $this->assertSame('https://example.com/l2-new', $row->link2);
        $this->assertSame('https://example.com/l1-new', $row->link1);
        $this->assertSame('https://example.com/sop-new', $row->link3);
        $this->assertSame('https://example.com/video-new', $row->link4);
        $this->assertStringStartsWith('09:30', (string) $row->schedule_time);
        $this->assertSame('TEST-L2', $row->group);
        $this->assertSame('keep-me', $row->description);
        $this->assertSame(10, (int) $row->eta_time);
        $this->assertSame('daily', $row->schedule_type);
        $this->assertStringStartsWith('L2 permission test ', $row->title);
    }

    public function test_assignee_can_save_l2_through_the_api_and_cannot_change_other_fields_there(): void
    {
        $this->actingAs($this->assignee)
            ->postJson('/tasks/automated/'.$this->taskId.'/l2', [
                'l2' => 'https://example.com/l2-api',
                'title' => 'Hacked title',
                'l1' => 'https://evil.example/l1',
            ])
            ->assertOk()
            ->assertJsonPath('link2', 'https://example.com/l2-api');

        $row = DB::table('automate_tasks')->where('id', $this->taskId)->first();
        $this->assertSame('https://example.com/l2-api', $row->link2);
        $this->assertSame('https://example.com/l1', $row->link1);
        $this->assertStringStartsWith('L2 permission test ', $row->title);
    }

    public function test_outsider_can_edit_links_but_cannot_change_other_fields(): void
    {
        $this->actingAs($this->outsider)
            ->get('/tasks/automated/'.$this->taskId.'/edit')
            ->assertOk()
            ->assertSee('You can update L1, L2, Training, Video, Form, Form Report, Checklist, Image and Time. Other fields stay locked.');

        $this->actingAs($this->outsider)
            ->put('/tasks/automated/'.$this->taskId, [
                'title' => 'Hacked title',
                'group' => 'HACKED',
                'schedule_type' => 'monthly',
                'l1' => 'https://example.com/l1-outsider',
                'l2' => 'https://example.com/l2-outsider',
                'training_link' => 'https://example.com/sop-outsider',
                'video_link' => 'https://example.com/video-outsider',
            ])
            ->assertRedirect(route('tasks.automated'));

        $this->actingAs($this->outsider)
            ->postJson('/tasks/automated/'.$this->taskId.'/l2', [
                'l2' => 'https://example.com/l2-outsider-api',
                'title' => 'Hacked title',
            ])
            ->assertOk()
            ->assertJsonPath('link2', 'https://example.com/l2-outsider-api');

        $this->actingAs($this->outsider)
            ->postJson('/tasks/automated/'.$this->taskId.'/sop', [
                'sop_link' => 'https://evil.example/sop',
            ])
            ->assertForbidden();

        $row = DB::table('automate_tasks')->where('id', $this->taskId)->first();
        $this->assertSame('https://example.com/l2-outsider-api', $row->link2);
        $this->assertSame('https://example.com/l1-outsider', $row->link1);
        $this->assertSame('https://example.com/sop-outsider', $row->link3);
        $this->assertSame('TEST-L2', $row->group);
        $this->assertSame('daily', $row->schedule_type);
        $this->assertStringStartsWith('L2 permission test ', $row->title);
    }

    public function test_assignee_still_cannot_update_sop_or_delete_the_template(): void
    {
        $this->actingAs($this->assignee)
            ->postJson('/tasks/automated/'.$this->taskId.'/sop', [
                'sop_link' => 'https://evil.example/sop',
            ])
            ->assertForbidden();

        $this->actingAs($this->assignee)
            ->deleteJson('/tasks/automated/'.$this->taskId)
            ->assertForbidden();

        $row = DB::table('automate_tasks')->where('id', $this->taskId)->first();
        $this->assertNotNull($row);
        $this->assertSame('https://example.com/sop', $row->link3);
    }

    public function test_assignor_can_still_update_the_whole_form(): void
    {
        $this->actingAs($this->assignor)
            ->put('/tasks/automated/'.$this->taskId, [
                'title' => 'Assignor full edit',
                'group' => 'TEST-L2-FULL',
                'schedule_type' => 'daily',
                'etc_minutes' => 15,
                'l1' => 'https://example.com/l1-full',
                'l2' => 'https://example.com/l2-full',
                'training_link' => 'https://example.com/sop-full',
                'video_link' => 'https://example.com/video-full',
            ])
            ->assertRedirect(route('tasks.automated'));

        $row = DB::table('automate_tasks')->where('id', $this->taskId)->first();
        $this->assertSame('Assignor full edit', $row->title);
        $this->assertSame('TEST-L2-FULL', $row->group);
        $this->assertSame('https://example.com/l1-full', $row->link1);
        $this->assertSame('https://example.com/l2-full', $row->link2);
        $this->assertSame(15, (int) $row->eta_time);
    }

    public function test_automated_data_marks_l2_editable_for_assignee_and_not_modifiable(): void
    {
        $rows = $this->actingAs($this->assignee)
            ->getJson('/tasks/automated/data')
            ->assertOk()
            ->json();

        $row = collect($rows)->firstWhere('id', $this->taskId);
        $this->assertNotNull($row);
        $this->assertTrue((bool) $row['can_edit_l2']);
        $this->assertFalse((bool) $row['can_modify']);
        $this->assertFalse((bool) $row['can_delete']);
    }

    public function test_automated_data_lists_the_template_for_an_outsider_who_can_edit_links(): void
    {
        $rows = $this->actingAs($this->outsider)
            ->getJson('/tasks/automated/data')
            ->assertOk()
            ->json();

        $row = collect($rows)->firstWhere('id', $this->taskId);
        $this->assertNotNull($row);
        $this->assertTrue((bool) $row['can_edit_l2']);
        $this->assertFalse((bool) $row['can_modify']);
        $this->assertFalse((bool) $row['can_delete']);
    }
}
