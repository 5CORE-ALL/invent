<?php

namespace Tests\Feature;

use App\Models\EbaySkuDailyData;
use App\Models\User;
use Carbon\Carbon;
use Tests\TestCase;

/**
 * eBay Analytics Price chart: a $0 daily collect must not cliff the graph.
 *
 * Run: php artisan test tests/Feature/EbayPriceMetricsHistoryTest.php
 */
class EbayPriceMetricsHistoryTest extends TestCase
{
    public function test_sku_price_history_keeps_last_real_price_across_zero_collect(): void
    {
        $user = User::query()->first();
        if (! $user) {
            $this->markTestSkipped('No local user available to authenticate.');
        }
        $this->actingAs($user);

        $sku = 'PRICE GRAPH TEST SKU';
        $today = Carbon::now('America/Los_Angeles')->startOfDay();
        $this->cleanupSku($sku);

        try {
            // Capture day D is labeled as D-1 on the chart.
            $this->snapshot($sku, $today->copy()->subDays(4), 47.99);
            $this->snapshot($sku, $today->copy()->subDays(3), 0);
            // today-2 capture is missing, so as-of today-3 is a gap.
            $this->snapshot($sku, $today->copy()->subDays(1), 65.99);
            $this->snapshot($sku, $today, 65.99);

            $response = $this->getJson('/ebay-metrics-history?days=7&sku='.urlencode($sku));
            $response->assertOk();
            $rows = collect($response->json());
            $this->assertNotEmpty($rows);

            $asOfEnd = $today->copy()->subDay()->toDateString();
            $window = $rows->filter(fn ($row) => ($row['date'] ?? '') <= $asOfEnd);
            $this->assertNotEmpty($window);
            $this->assertFalse(
                $window->contains(fn ($row) => (float) ($row['price'] ?? 0) <= 0),
                'Price history still contains a $0 day: '.$window->pluck('price', 'date')->toJson()
            );

            $byDate = $window->keyBy(fn ($row) => $row['date'] ?? '');
            $zeroDay = $today->copy()->subDays(4)->toDateString();
            $gapDay = $today->copy()->subDays(3)->toDateString();
            $this->assertSame(47.99, (float) ($byDate[$zeroDay]['price'] ?? 0));
            $this->assertSame(47.99, (float) ($byDate[$gapDay]['price'] ?? 0));
            $this->assertSame(65.99, (float) ($byDate[$asOfEnd]['price'] ?? 0));
        } finally {
            $this->cleanupSku($sku);
        }
    }

    private function snapshot(string $sku, Carbon $recordDate, float $price): void
    {
        EbaySkuDailyData::create([
            'sku' => $sku,
            'record_date' => $recordDate->toDateString(),
            'daily_data' => [
                'price' => $price,
                'views' => 10,
                'l7_views' => 2,
                'cvr_percent' => 0,
                'ad_percent' => 0,
                'ebay_l30' => 0,
            ],
        ]);
    }

    private function cleanupSku(string $sku): void
    {
        EbaySkuDailyData::where('sku', $sku)->delete();
    }
}
