<?php

namespace Tests\Feature;

use App\Models\AutoChatEvent;
use App\Support\Ace\AceEngine;
use App\Support\AutomatedTaskImmediateFirer;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AceRuleTemplateCleanupTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (! AceEngine::ready() || ! Schema::hasTable('automate_tasks') || ! Schema::hasColumn('automate_tasks', 'ace_id')) {
            $this->markTestSkipped('ATE template tables are not ready.');
        }
    }

    public function test_deleted_or_paused_rule_cannot_fire_its_daily_template(): void
    {
        $ace = $this->makeRule(true);
        $template = $this->makeTemplate((int) $ace->id, 'Todo');

        $this->assertTrue(AceEngine::templateMayFire($template));

        $ace->is_active = false;
        $ace->save();
        $this->assertFalse(AceEngine::templateMayFire($template));

        $ace->delete();
        $this->assertFalse(AceEngine::templateMayFire($template));
        $this->assertNull(AutomatedTaskImmediateFirer::fireTemplate((int) $template->id));
    }

    public function test_ordinary_automated_template_still_may_fire(): void
    {
        $template = $this->makeTemplate(null, 'Todo');

        $this->assertTrue(AceEngine::templateMayFire($template));
    }

    public function test_deleting_a_rule_archives_its_daily_templates(): void
    {
        $ace = $this->makeRule(true);
        $mine = $this->makeTemplate((int) $ace->id, 'Todo');
        $other = $this->makeTemplate(null, 'Todo');

        $archived = AceEngine::archiveRuleTemplates((int) $ace->id);

        $this->assertSame(1, $archived);
        $this->assertSame('Archived', DB::table('automate_tasks')->where('id', $mine->id)->value('status'));
        $this->assertSame('Todo', DB::table('automate_tasks')->where('id', $other->id)->value('status'));
    }

    private function makeRule(bool $active): AutoChatEvent
    {
        return AutoChatEvent::query()->create([
            'name' => 'ATE cleanup test '.uniqid(),
            'page' => 'users',
            'trigger_type' => 'badge',
            'task_title' => 'Fix Tag Mariya · Req ({Tag_Mariya_Req})',
            'is_active' => $active,
        ]);
    }

    private function makeTemplate(?int $aceId, string $status): object
    {
        $id = (int) DB::table('automate_tasks')->insertGetId([
            'title' => 'ATE cleanup template '.uniqid(),
            'group' => 'TEST-ATE-CLEANUP',
            'priority' => 'Normal',
            'description' => '',
            'eta_time' => 10,
            'assignor' => 'mgr-operations@5core.com',
            'assign_to' => 'ecomm1@5core.com',
            'schedule_type' => 'daily',
            'schedule_time' => '12:00:00',
            'schedule_days' => '',
            'status' => $status,
            'order' => 0,
            'workspace' => 0,
            'split_tasks' => 0,
            'ace_id' => $aceId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('automate_tasks')->where('id', $id)->first();
    }
}
