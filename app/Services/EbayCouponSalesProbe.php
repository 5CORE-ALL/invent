<?php

namespace App\Services;

use App\Models\ShopifySku;
use App\Services\MarketplaceManager\Ebay1OrderSyncService;
use App\Services\MarketplaceManager\Ebay2OrderSyncService;
use App\Services\MarketplaceManager\Ebay3OrderSyncService;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Live sales probe for the Coupon Automation: "what did this eBay account sell in the last few days?"
 *
 * WHY: the page's E L30 is refreshed once a day (eBay 2 / 3 metrics) or three times a day (eBay 1 orders table), so a
 * sale could sit unseen for hours. The coupon job reads the account's recent orders straight from eBay on every run
 * and adds them on top of the page's E L30 (E L30 used = max(page E L30, sold in the probe window)).
 *
 * READ-ONLY and side-effect free: one GET of /sell/fulfillment/v1/order per page (max 200 orders per page). It writes
 * nothing to the database, queues no Shopify import and no address job (the regular order sync does those, this does
 * not). It reuses each account's existing OAuth path, so no new credential or scope is needed. Credentials are never
 * logged or returned.
 *
 * eBay limit: Order resource 100,000 calls per day. One run is 1-3 calls per account, ~430 calls/day at most.
 * A failed probe is reported as ok=false and the caller then refuses to ADD anything (it can still remove).
 */
class EbayCouponSalesProbe
{
    private const BASE = 'https://api.ebay.com';

    /**
     * @return array{ok:bool,message:?string,channel:string,checked_at:?string,days:int,orders:int,lines:int,attempts:int,by_sku:array<string,int>,by_item:array<string,int>}
     */
    public function recentSales(string $channel): array
    {
        $channel = strtolower(trim($channel));
        $days = max(1, (int) config('ebay_coupon_automation.probe_days', 3));
        $out = [
            'ok' => false, 'message' => null, 'channel' => $channel, 'checked_at' => null, 'days' => $days,
            'orders' => 0, 'lines' => 0, 'attempts' => 0, 'by_sku' => [], 'by_item' => [],
        ];

        $token = $this->token($channel);
        if ($token === null) {
            $out['message'] = 'could not get an eBay order token';

            return $out;
        }

        $from = Carbon::now('UTC')->subDays($days)->format('Y-m-d\TH:i:s.000\Z');
        $offset = 0;
        $limit = 200;
        for ($page = 0; $page < 25; $page++) {
            $resp = $this->get($token, [
                'filter' => 'creationdate:['.$from.'..]',
                'limit' => $limit,
                'offset' => $offset,
            ], $out['attempts']);
            if ($resp === null || ! $resp->successful()) {
                $out['message'] = $resp === null ? 'eBay orders could not be reached' : 'eBay orders returned HTTP '.$resp->status();
                $out['by_sku'] = $out['by_item'] = [];

                return $out; // never a half-read result
            }
            $json = $resp->json();
            $orders = is_array($json) && is_array($json['orders'] ?? null) ? $json['orders'] : [];
            if ($orders === []) {
                break;
            }
            foreach ($orders as $order) {
                if (! is_array($order)) {
                    continue;
                }
                $out['orders']++;
                if (($order['cancelStatus']['cancelState'] ?? '') === 'CANCELED' || ($order['orderPaymentStatus'] ?? '') === 'FULLY_REFUNDED') {
                    continue; // same exclusions as the page's E L30
                }
                foreach ((array) ($order['lineItems'] ?? []) as $line) {
                    if (! is_array($line)) {
                        continue;
                    }
                    $qty = max(1, (int) ($line['quantity'] ?? 1));
                    $out['lines']++;
                    $sku = ShopifySku::normalizeSkuForShopifyLookup((string) ($line['sku'] ?? ''));
                    if ($sku !== '') {
                        $out['by_sku'][$sku] = ($out['by_sku'][$sku] ?? 0) + $qty;
                    }
                    $item = trim((string) ($line['legacyItemId'] ?? ''));
                    if ($item !== '' && $item !== '0') {
                        $out['by_item'][$item] = ($out['by_item'][$item] ?? 0) + $qty;
                    }
                }
            }
            $total = (int) ($json['total'] ?? 0);
            $offset += $limit;
            if ($offset >= $total) {
                break;
            }
        }

        $out['ok'] = true;
        $out['checked_at'] = Carbon::now('UTC')->toIso8601String();

        return $out;
    }

    /**
     * One GET with retry of TEMPORARY failures only (timeouts, HTTP 429 and 5xx). A 4xx other than 429 is final.
     *
     * @param  array<string,mixed>  $query
     */
    private function get(string $token, array $query, int &$attempts): ?\Illuminate\Http\Client\Response
    {
        $times = max(1, (int) config('ebay_coupon_automation.retry_times', 3));
        $pauseMs = max(0, (int) config('ebay_coupon_automation.retry_ms', 400));
        $resp = null;
        for ($try = 1; $try <= $times; $try++) {
            $attempts++;
            try {
                $resp = Http::withToken($token)->acceptJson()->timeout(45)->get(self::BASE.'/sell/fulfillment/v1/order', $query);
            } catch (ConnectionException $e) {
                $resp = null;
                Log::channel('ebay_zero_sold_coupon')->warning('[coupon automation] sales_probe_retry', ['attempt' => $try, 'reason' => 'network: '.substr($e->getMessage(), 0, 120)]);
            }
            if ($resp !== null) {
                $status = $resp->status();
                if ($resp->successful() || ($status !== 429 && $status < 500)) {
                    return $resp;
                }
                Log::channel('ebay_zero_sold_coupon')->warning('[coupon automation] sales_probe_retry', ['attempt' => $try, 'reason' => 'HTTP '.$status]);
            }
            if ($try < $times && $pauseMs > 0) {
                usleep($pauseMs * 1000 * $try);
            }
        }

        return $resp;
    }

    protected function token(string $channel): ?string
    {
        $service = match ($channel) {
            'ebay2' => app(Ebay2OrderSyncService::class),
            'ebay3' => app(Ebay3OrderSyncService::class),
            default => app(Ebay1OrderSyncService::class),
        };
        try {
            // Each order sync service already knows how to get this account's Sell Fulfillment token.
            $m = new \ReflectionMethod($service, 'getAccessToken');
            $m->setAccessible(true);
            $token = $m->invoke($service);
        } catch (\Throwable $e) {
            Log::channel('ebay_zero_sold_coupon')->warning('[coupon automation] sales_probe_token_failed', ['channel' => $channel, 'error' => substr($e->getMessage(), 0, 160)]);

            return null;
        }

        return is_string($token) && $token !== '' ? $token : null;
    }
}
