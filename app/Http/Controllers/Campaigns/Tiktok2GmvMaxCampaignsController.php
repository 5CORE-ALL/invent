<?php

namespace App\Http\Controllers\Campaigns;

use App\Models\TikTokProductTwo;
use App\Services\TikTok2GmvMaxCampaignStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/**
 * TikTok 2 GMV Max campaigns: same page as /tiktok-gmv-max-campaigns, reading the
 * tiktok2_gmv_max_campaigns table (filled by the tiktok2-gmv-max-sync GitHub job).
 *
 * Creative-level totals and budget push are TikTok 1 only for now, so here the
 * creative columns stay empty and "Push budgets" is switched off.
 */
class Tiktok2GmvMaxCampaignsController extends TiktokGmvMaxCampaignsController
{
    protected function campaignStore(): string
    {
        return TikTok2GmvMaxCampaignStore::class;
    }

    protected function skuMap(): array
    {
        static $map = null;
        if (is_array($map)) {
            return $map;
        }

        $map = [];
        if (! Schema::hasTable('tiktok_products_two')) {
            return $map;
        }

        TikTokProductTwo::query()
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->get(['product_id', 'sku_id', 'sku'])
            ->each(function ($product) use (&$map) {
                $sku = trim((string) $product->sku);
                foreach ([$product->product_id, $product->sku_id] as $id) {
                    $id = trim((string) $id);
                    if ($id !== '' && $sku !== '') {
                        $map[$id] = $sku;
                    }
                }
            });

        return $map;
    }

    protected function creativeTotals(string $range): array
    {
        return [];
    }

    protected function viewData(): array
    {
        return [
            'account' => 'tt2',
            'accountLabel' => 'TikTok 2',
            'dataUrl' => route('tiktok2.gmv.max.campaigns.data'),
            'pushUrl' => route('tiktok2.gmv.max.campaigns.push.budget'),
            'bulkUrl' => route('tiktok2.gmv.max.campaigns.push.budgets'),
            'pushLogUrl' => route('tiktok2.gmv.max.campaigns.push.log'),
            'pushEnabled' => false,
            'emptyMessage' => 'No TikTok 2 GMV Max campaign data yet — it appears once the TikTok 2 Ads API sync is connected.',
        ];
    }

    public function pushBudget(Request $request): JsonResponse
    {
        return $this->pushNotConnected();
    }

    public function pushBudgets(Request $request): JsonResponse
    {
        return $this->pushNotConnected();
    }

    public function pushLog(): JsonResponse
    {
        return response()->json(['success' => true, 'data' => []]);
    }

    private function pushNotConnected(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Budget push is not connected for TikTok 2 yet.',
        ], 422);
    }
}
