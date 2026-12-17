<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Services\Support\FlufSyncHealth;
use Illuminate\Http\JsonResponse;

/** Read-only status of the Fluf -> Shopify -> Depop/Vinted sales pipeline, shown on /depop/sheet and /vinted/sheet. */
class FlufSyncStatusController extends Controller
{
    public function __invoke(FlufSyncHealth $health): JsonResponse
    {
        $facts = $health->gather();
        $alerts = $health->evaluate($facts, config('fluf'));

        $channels = [];
        foreach (FlufSyncHealth::CHANNELS as $channel) {
            $c = $facts['channels'][$channel];
            $channels[$channel] = [
                'last_successful_sync' => $c['last_success_at'],
                'last_run_status' => $c['last_status'],
                'newest_shopify_order' => $c['last_tagged_order_date'],
                'newest_sheet_sale' => $c['last_sheet_sale_date'],
                'missing_from_sheet' => $c['missing_from_sheet'],
                'alerts' => array_values(array_map(
                    fn ($a) => ['code' => $a['code'], 'severity' => $a['severity'], 'message' => $a['message']],
                    array_filter($alerts, fn ($a) => in_array($a['channel'], [$channel, 'shopify', 'fluf'], true))
                )),
            ];
        }

        return response()->json([
            'checked_at' => $facts['now']->toDateTimeString(),
            'shopify_newest_order' => $facts['shopify_latest_order_date'],
            'channels' => $channels,
        ]);
    }
}
