<?php

namespace Tests\Feature;

use App\Models\InventoryWarehouse;
use App\Models\TransitContainerDetail;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Transit Container INV: a row that already pushed successfully must not push again.
 *
 * Run: php artisan test tests/Feature/TransitContainerPushOnceTest.php
 */
class TransitContainerPushOnceTest extends TestCase
{
    private function actingUser(): User
    {
        $user = User::query()->first();
        if ($user) {
            return $user;
        }

        return User::factory()->create();
    }

    public function test_successful_transit_row_is_skipped_even_when_force_is_sent(): void
    {
        Http::fake();
        $this->actingAs($this->actingUser());

        $row = TransitContainerDetail::create([
            'tab_name' => 'Container Push Once Test',
            'our_sku' => 'PUSH ONCE SKU',
            'no_of_units' => 2,
            'total_ctn' => 3,
        ]);

        $warehouse = InventoryWarehouse::create([
            'tab_name' => 'Container Push Once Test',
            'transit_container_id' => $row->id,
            'our_sku' => 'PUSH ONCE SKU',
            'push_status' => 'success',
            'pushed' => 1,
        ]);

        try {
            $response = $this->postJson('/inventory-warehouse/push-single', [
                'tab_name' => 'Container Push Once Test',
                'force' => true,
                'data' => [
                    'id' => $row->id,
                    'our_sku' => 'PUSH ONCE SKU',
                    'no_of_units' => 2,
                    'total_ctn' => 3,
                    'pcs_qty' => 6,
                ],
            ]);

            $response->assertOk();
            $response->assertJson([
                'success' => true,
                'status' => 'skipped',
                'row_id' => $row->id,
                'message' => 'Already pushed successfully',
            ]);

            Http::assertNothingSent();

            $warehouse->refresh();
            $this->assertSame('success', $warehouse->push_status);
            $this->assertTrue((bool) $warehouse->pushed);
        } finally {
            $warehouse->delete();
            $row->forceDelete();
        }
    }

    public function test_success_is_found_by_row_id_even_if_tab_name_differs(): void
    {
        Http::fake();
        $this->actingAs($this->actingUser());

        $row = TransitContainerDetail::create([
            'tab_name' => 'Container Push Once Test B',
            'our_sku' => 'PUSH ONCE SKU B',
            'no_of_units' => 1,
            'total_ctn' => 1,
        ]);

        $warehouse = InventoryWarehouse::create([
            'tab_name' => 'Old Tab Name',
            'transit_container_id' => $row->id,
            'our_sku' => 'PUSH ONCE SKU B',
            'push_status' => 'success',
            'pushed' => 1,
        ]);

        try {
            $response = $this->postJson('/inventory-warehouse/push-single', [
                'tab_name' => 'Container Push Once Test B',
                'data' => [
                    'id' => $row->id,
                    'our_sku' => 'PUSH ONCE SKU B',
                    'pcs_qty' => 1,
                ],
            ]);

            $response->assertOk();
            $response->assertJson(['status' => 'skipped']);
            Http::assertNothingSent();
        } finally {
            $warehouse->delete();
            $row->forceDelete();
        }
    }

    public function test_transit_page_does_not_offer_a_second_push_for_successful_skus(): void
    {
        $this->actingAs($this->actingUser());

        $response = $this->get('/transit-container-details');

        $response->assertOk();
        $response->assertSee('A SKU that was pushed successfully cannot be pushed a second time.', false);
        $response->assertDontSee('Do you want to re-push them to Shopify?', false);
        $response->assertDontSee('force: forceRepush', false);
    }
}
