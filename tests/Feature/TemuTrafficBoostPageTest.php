<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\TemuTrafficBoostService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class TemuTrafficBoostPageTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\CloseDbConnections::class);
    }

    public function test_guest_is_redirected(): void
    {
        $this->get(route('temu.traffic.boost', [], false))->assertRedirect();
    }

    public function test_page_renders_the_tabulator_and_approved_rules_modal(): void
    {
        $user = User::query()->first() ?? User::factory()->create();
        $this->actingAs($user);

        $html = $this->get(route('temu.traffic.boost', [], false))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Temu Traffic Boost', $html);
        $this->assertStringContainsString('TOP PRODUCT ALERT', $html);
        $this->assertStringContainsString('Approved rules', $html);
        $this->assertStringContainsString('id="ttb-rules-modal"', $html);
        $this->assertStringContainsString('Pull from Temu', $html);
        $this->assertStringContainsString('temu-traffic-boost-table', $html);
        $this->assertStringContainsString('Set to a fixed value', $html);
        $this->assertStringContainsString((string) TemuTrafficBoostService::defaultRules()['horizon_days'], $html);
    }
}
