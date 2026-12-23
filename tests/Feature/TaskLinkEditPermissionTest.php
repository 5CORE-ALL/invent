<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TaskLinkEditPermissionTest extends TestCase
{
    private ?Task $task = null;

    private User $assignor;

    private User $assignee;

    private User $outsider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assignor = User::where('email', 'mgr-operations@5core.com')->firstOrFail();
        $this->assignee = User::where('email', 'ecomm1@5core.com')->firstOrFail();
        $this->outsider = User::where('email', 'dispatch@5core.com')->firstOrFail();

        $id = (int) DB::table('tasks')->insertGetId([
            'title' => 'Link edit permission test '.uniqid(),
            'group' => 'TEST-LINKS',
            'priority' => 'normal',
            'description' => 'keep-me',
            'eta_time' => 10,
            'assignor' => $this->assignor->email,
            'assign_to' => $this->assignee->email,
            'link1' => 'https://example.com/l1-old',
            'link2' => 'https://example.com/l2-old',
            'status' => 'Todo',
            'start_date' => now(),
            'completion_date' => now(),
            'is_automate_task' => 0,
            'order' => 0,
            'workspace' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->task = Task::findOrFail($id);
    }

    protected function tearDown(): void
    {
        if ($this->task) {
            Task::where('id', $this->task->id)->delete();
        }

        parent::tearDown();
    }

    public function test_outsider_can_see_the_task_and_save_links_without_changing_other_fields(): void
    {
        $rows = $this->actingAs($this->outsider)
            ->getJson('/tasks/data')
            ->assertOk()
            ->json();

        $row = collect($rows)->firstWhere('id', $this->task->id);
        $this->assertNotNull($row);

        $this->actingAs($this->outsider)
            ->getJson('/tasks/'.$this->task->id)
            ->assertOk()
            ->assertJsonPath('id', $this->task->id);

        $this->actingAs($this->outsider)
            ->putJson('/tasks/'.$this->task->id, [
                'title' => 'Hacked title',
                'group' => 'HACKED',
                'description' => 'changed',
                'priority' => 'high',
                'l1' => 'https://example.com/l1-outsider',
                'l2' => 'https://example.com/l2-outsider',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $fresh = $this->task->fresh();
        $this->assertSame('https://example.com/l1-outsider', $fresh->link1);
        $this->assertSame('https://example.com/l2-outsider', $fresh->link2);
        $this->assertSame('TEST-LINKS', $fresh->group);
        $this->assertSame('keep-me', $fresh->description);
        $this->assertSame('normal', $fresh->priority);
        $this->assertStringStartsWith('Link edit permission test ', $fresh->title);
    }
}
