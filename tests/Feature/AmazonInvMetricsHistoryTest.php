<?php

namespace Tests\Feature;

use App\Models\AmazonSkuDailyData;
use App\Models\ShopifySku;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Amazon Analytics INV chart: daily snapshots stopped storing INV, so history
 * must fill from Shopify inventory history and pin today to live INV.
 *
 * Run: php artisan test tests/Feature/AmazonInvMetricsHistoryTest.php
 */
class AmazonInvMetricsHistoryTest extends TestCase
{
    public function test_sku_inv_history_fills_from_shopify_and_uses_live_inv_today(): void
    {
        $user = User::query()->first();
        if (! $user) {
            $this->markTestSkipped('No local user available to authenticate.');
        }
        $this->actingAs($user);

        $sku = 'INV GRAPH TEST SKU';
        $today = Carbon::now('America/Los_Angeles')->startOfDay();
        $d3 = $today->copy()->subDays(3)->toDateString();
        $d2 = $today->copy()->subDays(2)->toDateString();
        $d1 = $today->copy()->subDays(1)->toDateString();

        $this->cleanupSku($sku);

        try {
            ShopifySku::create([
                'sku' => $sku,
                'inv' => 16,
                'quantity' => 4,
            ]);

            foreach ([$d3 => 21, $d2 => 19, $d1 => 18] as $date => $closing) {
                DB::table('shopifysku_inventory_history')->insert([
                    'sku' => $sku,
                    'opening_inventory' => $closing,
                    'closing_inventory' => $closing,
                    'sold_quantity' => 0,
                    'restocked_quantity' => 0,
                    'snapshot_date' => $date,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            AmazonSkuDailyData::create([
                'sku' => $sku,
                'record_date' => $d1,
                'daily_data' => [
                    'price' => 19.99,
                    'sprice' => 19.99,
                    'views' => 40,
                    'cvr_percent' => 5,
                    'a_l30' => 2,
                    'l30' => 4,
                ],
            ]);

            $response = $this->getJson('/amazon-metrics-history?days=30&sku='.urlencode($sku));
            $response->assertOk();
            $rows = collect($response->json());
            $this->assertNotEmpty($rows);

            $byDate = $rows->keyBy(fn ($row) => $row['full_date'] ?? $row['date'] ?? '');
            $this->assertSame(21, (int) ($byDate[$d3]['inv'] ?? -1));
            $this->assertSame(19, (int) ($byDate[$d2]['inv'] ?? -1));
            $this->assertSame(18, (int) ($byDate[$d1]['inv'] ?? -1));
            $this->assertSame(16, (int) ($byDate[$today->toDateString()]['inv'] ?? -1));
            $this->assertFalse($rows->contains(fn ($row) => ($row['inv'] ?? null) === null));
        } finally {
            $this->cleanupSku($sku);
        }
    }

    private function cleanupSku(string $sku): void
    {
        AmazonSkuDailyData::where('sku', $sku)->delete();
        ShopifySku::where('sku', $sku)->delete();
        DB::table('shopifysku_inventory_history')->where('sku', $sku)->delete();
    }
}
