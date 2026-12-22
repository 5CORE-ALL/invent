<?php

namespace Tests\Feature;

use App\Models\Inventory;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class VerificationAdjustmentRemarkIsolationTest extends TestCase
{
    private string $sku;

    private User $user;

    /** @var list<int> */
    private array $createdIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::where('email', 'president@5core.com')->firstOrFail();
        $this->sku = 'VA-REMARK-ISO-'.uniqid();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Inventory::where('sku', $this->sku)->delete();
        if ($this->createdIds !== []) {
            Inventory::whereIn('id', $this->createdIds)->delete();
        }
        Cache::flush();

        parent::tearDown();
    }

    public function test_saving_a_remark_does_not_overwrite_another_persons_approved_entry(): void
    {
        $previous = Inventory::create([
            'sku' => $this->sku,
            'on_hand' => 216,
            'verified_stock' => 215,
            'to_adjust' => -1,
            'reason' => 'Replacement (All Issues)',
            'remarks' => 'Riya original remark',
            'is_approved' => true,
            'approved_by' => 'Riya Sheth',
            'approved_at' => now()->subDay(),
            'is_verified' => true,
            'is_hide' => 0,
        ]);
        $this->createdIds[] = $previous->id;

        $response = $this->actingAs($this->user)
            ->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class)
            ->postJson('/save-remark', [
                'sku' => $this->sku,
                'remark' => 'TEST HRIT',
            ]);

        $response->assertOk()->assertJsonPath('success', true);

        $previous->refresh();
        $this->assertSame('Riya original remark', $previous->remarks);
        $this->assertSame('Riya Sheth', $previous->approved_by);

        $saved = Inventory::where('sku', $this->sku)
            ->where('id', '!=', $previous->id)
            ->orderByDesc('id')
            ->first();

        $this->assertNotNull($saved);
        $this->assertSame('TEST HRIT', $saved->remarks);
        $this->assertFalse((bool) $saved->is_approved);
        $this->assertSame($this->user->name, $saved->approved_by);
    }

    public function test_accept_stores_the_remark_only_on_the_new_entry(): void
    {
        $previous = Inventory::create([
            'sku' => $this->sku,
            'on_hand' => 216,
            'verified_stock' => 215,
            'to_adjust' => -1,
            'reason' => 'Replacement (All Issues)',
            'remarks' => 'Riya original remark',
            'is_approved' => true,
            'approved_by' => 'Riya Sheth',
            'approved_at' => now()->subDay(),
            'is_verified' => true,
            'is_hide' => 0,
        ]);
        $this->createdIds[] = $previous->id;

        $response = $this->actingAs($this->user)
            ->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class)
            ->postJson('/update-verified-stock', [
                'sku' => $this->sku,
                'on_hand' => 216,
                'verified_stock' => 216,
                'to_adjust' => 0,
                'reason' => 'Count',
                'remarks' => 'TEST HRIT',
                'is_approved' => 1,
            ]);

        $response->assertOk()->assertJsonPath('success', true);

        $previous->refresh();
        $this->assertSame('Riya original remark', $previous->remarks);

        $accepted = Inventory::where('sku', $this->sku)
            ->where('id', '!=', $previous->id)
            ->orderByDesc('id')
            ->first();

        $this->assertNotNull($accepted);
        $this->assertSame('TEST HRIT', $accepted->remarks);
        $this->assertSame('Count', $accepted->reason);
        $this->assertTrue((bool) $accepted->is_approved);
        $this->createdIds[] = $accepted->id;
    }

    public function test_saving_a_remark_does_not_overwrite_an_outgoing_replacement_entry(): void
    {
        $previous = Inventory::create([
            'sku' => $this->sku,
            'verified_stock' => 2,
            'to_adjust' => -2,
            'reason' => 'Replacement (All Issues)',
            'comment' => 'Auto from All Issues #2869',
            'remarks' => null,
            'is_approved' => true,
            'approved_by' => 'Riya Sheth',
            'approved_at' => now()->subDay(),
            'is_verified' => true,
            'is_hide' => 0,
            'type' => 'outgoing',
        ]);
        $this->createdIds[] = $previous->id;

        $response = $this->actingAs($this->user)
            ->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class)
            ->postJson('/save-remark', [
                'sku' => $this->sku,
                'remark' => 'TEST HRIT',
            ]);

        $response->assertOk()->assertJsonPath('success', true);

        $previous->refresh();
        $this->assertNull($previous->remarks);
        $this->assertSame('Riya Sheth', $previous->approved_by);
        $this->assertSame('outgoing', $previous->type);
        $this->assertSame('Auto from All Issues #2869', $previous->comment);

        $saved = Inventory::where('sku', $this->sku)
            ->where('id', '!=', $previous->id)
            ->orderByDesc('id')
            ->first();

        $this->assertNotNull($saved);
        $this->assertSame('TEST HRIT', $saved->remarks);
        $this->assertFalse((bool) $saved->is_approved);
        $this->createdIds[] = $saved->id;
    }

    public function test_sku_history_keeps_each_entrys_own_remark(): void
    {
        $riya = Inventory::create([
            'sku' => $this->sku,
            'verified_stock' => 2,
            'to_adjust' => -2,
            'reason' => 'Replacement (All Issues)',
            'comment' => 'Auto from All Issues #2869',
            'remarks' => null,
            'is_approved' => true,
            'approved_by' => 'Riya Sheth',
            'approved_at' => now()->subDays(2),
            'is_verified' => true,
            'is_hide' => 0,
            'type' => 'outgoing',
        ]);
        $this->createdIds[] = $riya->id;

        $own = Inventory::create([
            'sku' => $this->sku,
            'on_hand' => 216,
            'verified_stock' => 215,
            'to_adjust' => -1,
            'reason' => 'Count',
            'remarks' => 'TEST HRIT',
            'is_approved' => true,
            'approved_by' => $this->user->name,
            'approved_at' => now()->subDay(),
            'is_verified' => true,
            'is_hide' => 0,
        ]);
        $this->createdIds[] = $own->id;

        $response = $this->actingAs($this->user)
            ->getJson('/sku-adjustment-history?sku='.urlencode($this->sku));

        $response->assertOk();
        $rows = collect($response->json('data'));

        $riyaRow = $rows->first(fn ($row) => (int) ($row['verified_stock'] ?? 0) === 2
            && ($row['reason'] ?? '') === 'Replacement (All Issues)');
        $ownRow = $rows->first(fn ($row) => ($row['remarks'] ?? '') === 'TEST HRIT');

        $this->assertNotNull($riyaRow);
        $this->assertNotSame('TEST HRIT', $riyaRow['remarks'] ?? null);
        $this->assertNotNull($ownRow);
        $this->assertSame('TEST HRIT', $ownRow['remarks']);
    }

    public function test_empty_remark_blur_does_not_wipe_existing_remarks(): void
    {
        $previous = Inventory::create([
            'sku' => $this->sku,
            'on_hand' => 10,
            'verified_stock' => 10,
            'to_adjust' => 0,
            'reason' => 'Count',
            'remarks' => 'keep me',
            'is_approved' => true,
            'approved_by' => 'Riya Sheth',
            'approved_at' => now()->subDay(),
            'is_verified' => true,
            'is_hide' => 0,
        ]);
        $this->createdIds[] = $previous->id;

        $response = $this->actingAs($this->user)
            ->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class)
            ->postJson('/save-remark', [
                'sku' => $this->sku,
                'remark' => '',
            ]);

        $response->assertOk()->assertJsonPath('success', true);

        $previous->refresh();
        $this->assertSame('keep me', $previous->remarks);
        $this->assertSame(1, Inventory::where('sku', $this->sku)->count());
    }
}
