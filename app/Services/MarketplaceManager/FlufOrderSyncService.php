<?php

namespace App\Services\MarketplaceManager;

use App\Models\FlufOrder;
use App\Models\OrderFulfillmentManualOrder;
use App\Services\FlufApiService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Pulls sales from the FLUF API and sends each one to:
 *   - Shopify (a paid order, deduplicated against FLUF's own mirror),
 *   - /order-fulfillment (one row per SKU line in order_fulfillment_manual_orders).
 * Vinted / Depop sheets are then fed by the existing fluf:sync-sales run from those Shopify orders.
 */
class FlufOrderSyncService
{
    public const REFERENCE_PREFIX = 'fluf:';

    public function __construct(
        private readonly FlufApiService $api,
        private readonly FlufShopifyOrderPushService $shopifyPush,
    ) {}

    /**
     * @param  callable(string): void|null  $log
     * @return array<string, int>
     */
    public function run(int $days, ?string $channel, bool $toShopify, bool $toApp, bool $dryRun, ?callable $log = null): array
    {
        $stats = [
            'fetched' => 0, 'skipped_channel' => 0, 'new' => 0, 'updated' => 0,
            'shopify_created' => 0, 'shopify_linked' => 0, 'shopify_failed' => 0, 'shopify_waiting' => 0,
            'app_created' => 0, 'app_updated' => 0,
        ];
        $say = $log ?? static function (string $m): void {};
        $since = Carbon::now('UTC')->subDays(max(1, $days))->toDateString();
        $skip = array_map('strtolower', array_map('trim', (array) config('fluf.api.skip_channels', [])));
        $createShopify = $toShopify && (bool) config('fluf.api.create_shopify_orders', true);
        $importApp = $toApp && (bool) config('fluf.api.import_to_app', true);
        $delay = max(0, (int) config('fluf.api.shopify_delay_minutes', 30));

        foreach ($this->api->orders($since, null, $channel) as $raw) {
            $stats['fetched']++;
            $data = $this->normalise($raw);
            if ($data === null) {
                continue;
            }
            if (in_array(strtolower($data['channel']), $skip, true)) {
                $stats['skipped_channel']++;

                continue;
            }
            if ($dryRun) {
                $say(sprintf('  [dry-run] %s %s  %s  %s %s  %s', $data['channel'], $data['order_id'], $data['status'], $data['currency'], $data['total'], $data['sold_at']));

                continue;
            }

            $order = FlufOrder::query()->where('channel', $data['channel'])->where('order_id', $data['order_id'])->first();
            if ($order === null) {
                $order = FlufOrder::query()->create($data);
                $stats['new']++;
            } else {
                $order->fill($data)->save();
                $stats['updated']++;
            }

            if ($createShopify && $this->shouldPushToShopify($order, $delay)) {
                $shopifyId = $this->shopifyPush->push($order);
                if ($shopifyId !== null) {
                    $order->shopify_order_id = $shopifyId;
                    $order->shopify_pushed_at = now();
                    $order->shopify_error = null;
                    $order->save();
                    $this->shopifyPush->lastDuplicateLinkMessage !== null ? $stats['shopify_linked']++ : $stats['shopify_created']++;
                    $say(($this->shopifyPush->lastDuplicateLinkMessage ?? 'Created Shopify order '.$shopifyId).' ['.$order->channel.' '.$order->order_id.']');
                } else {
                    $order->shopify_error = (string) $this->shopifyPush->lastFailureReason;
                    $order->save();
                    $stats['shopify_failed']++;
                    $say('  Shopify FAILED for '.$order->channel.' '.$order->order_id.': '.$order->shopify_error);
                }
            } elseif ($createShopify && ! $order->shopify_order_id && $this->eligibleForShopify($order)) {
                $stats['shopify_waiting']++;
            }

            if ($importApp) {
                $result = $this->syncToApp($order);
                if ($result === 'created') {
                    $stats['app_created']++;
                } elseif ($result === 'updated') {
                    $stats['app_updated']++;
                }
            }
        }

        Log::info('fluf:sync-orders finished', $stats);

        return $stats;
    }

    /**
     * Called when a Fluf-sourced row is fulfilled in /order-fulfillment: pass the tracking to FLUF.
     */
    public function shipFromReference(string $reference, string $tracking, ?string $carrier = null): ?string
    {
        if (! str_starts_with($reference, self::REFERENCE_PREFIX) || ! $this->api->isConfigured()) {
            return null;
        }
        $parts = explode(':', $reference, 3);
        if (count($parts) !== 3 || $parts[1] === '' || $parts[2] === '') {
            return null;
        }
        $result = $this->api->ship($parts[1], $parts[2], $tracking, $carrier);
        FlufOrder::query()->where('channel', $parts[1])->where('order_id', $parts[2])->update(['shipped' => true, 'status' => 'shipped']);

        if (array_key_exists('marketplace_updated', $result) && ! $result['marketplace_updated']) {
            return 'Sent to FLUF; the marketplace itself was not updated (FLUF could not dispatch it there).';
        }

        return ! empty($result['already_shipped']) ? 'FLUF already had this order as shipped.' : 'Marked shipped on FLUF / the marketplace.';
    }

    private function eligibleForShopify(FlufOrder $order): bool
    {
        return ! $order->refunded && ! $order->shipped && ! $order->delivered;
    }

    private function shouldPushToShopify(FlufOrder $order, int $delayMinutes): bool
    {
        if ($order->shopify_order_id || ! $this->eligibleForShopify($order)) {
            return false;
        }
        // Give FLUF's own Shopify mirror time to land first; the push also dedupes against it.
        return ! $order->sold_at || $order->sold_at->lte(now()->subMinutes($delayMinutes));
    }

    /**
     * @return 'created'|'updated'|'none'
     */
    private function syncToApp(FlufOrder $order): string
    {
        $label = FlufShopifyOrderPushService::channelLabel((string) $order->channel);
        $existing = OrderFulfillmentManualOrder::query()
            ->whereRaw('LOWER(marketplace) = ?', [strtolower($label)])
            ->where('order_id', (string) $order->order_id)
            ->get();

        $targetStatus = OrderFulfillmentManualOrder::STATUS_CREATED;
        if ($order->refunded) {
            $targetStatus = OrderFulfillmentManualOrder::STATUS_CANCELLED;
        } elseif ($order->shipped || $order->delivered) {
            $targetStatus = OrderFulfillmentManualOrder::STATUS_FULFILLED;
        }

        if ($existing->isNotEmpty()) {
            $changed = false;
            foreach ($existing as $row) {
                if (! str_starts_with((string) $row->reference, self::REFERENCE_PREFIX) || $row->status === $targetStatus) {
                    continue;
                }
                if ($row->status === OrderFulfillmentManualOrder::STATUS_FULFILLED) {
                    continue;
                }
                $row->status = $targetStatus;
                if ($targetStatus === OrderFulfillmentManualOrder::STATUS_FULFILLED && ! $row->fulfilled_at) {
                    $row->fulfilled_at = now();
                }
                $row->save();
                $changed = true;
            }
            $order->app_synced_at = now();
            $order->save();

            return $changed ? 'updated' : 'none';
        }

        $items = array_values(array_filter((array) $order->items, 'is_array'));
        if ($items === []) {
            $items = [['sku' => '', 'title' => $label.' order', 'quantity' => 1, 'price' => (float) ($order->items_total ?? $order->total ?? 0)]];
        }
        $orderDate = ($order->sold_at ?: now())->copy()->setTimezone('America/Los_Angeles')->format('Y-m-d H:i:s');
        $notes = 'Imported from FLUF'.($order->account ? ' ('.$order->account.')' : '')
            .($order->marketplace_url ? ' - '.$order->marketplace_url : '')
            .((float) ($order->fees ?? 0) > 0 ? ' - fees '.number_format((float) $order->fees, 2).' '.$order->currency : '');

        foreach ($items as $item) {
            $sku = trim((string) ($item['sku'] ?? ''));
            OrderFulfillmentManualOrder::query()->create([
                'marketplace' => $label,
                'order_id' => (string) $order->order_id,
                'order_date' => $orderDate,
                'sku' => $sku !== '' ? mb_substr($sku, 0, 191) : 'NO-SKU',
                'qty' => max(1, (int) ($item['quantity'] ?? 1)),
                'unit_price' => (float) ($item['price'] ?? 0),
                'paid' => true,
                'amount' => $order->total,
                'reference' => mb_substr(self::REFERENCE_PREFIX.$order->channel.':'.$order->order_id, 0, 128),
                'notes' => mb_substr($notes, 0, 1000),
                'status' => $targetStatus,
                'fulfilled_at' => $targetStatus === OrderFulfillmentManualOrder::STATUS_FULFILLED ? now() : null,
            ]);
        }
        $order->app_synced_at = now();
        $order->save();

        return 'created';
    }

    /**
     * @param  array<string, mixed>  $o
     * @return array<string, mixed>|null
     */
    private function normalise(array $o): ?array
    {
        $channel = strtolower(trim((string) ($o['channel'] ?? '')));
        $orderId = trim((string) ($o['order_id'] ?? ''));
        if ($channel === '' || $orderId === '') {
            return null;
        }
        $money = static fn ($v) => $v === null || $v === '' ? null : round((float) $v, 2);
        $soldAt = null;
        if (! empty($o['sold_at'])) {
            try {
                $soldAt = Carbon::parse((string) $o['sold_at'])->utc();
            } catch (\Throwable) {
                $soldAt = null;
            }
        }
        $items = [];
        foreach ((array) ($o['items'] ?? []) as $item) {
            if (is_array($item)) {
                $items[] = [
                    'title' => (string) ($item['title'] ?? ''),
                    'sku' => trim((string) ($item['sku'] ?? '')),
                    'quantity' => max(1, (int) ($item['quantity'] ?? 1)),
                    'price' => (float) ($item['price'] ?? 0),
                    'listing_id' => $item['listing_id'] ?? null,
                ];
            }
        }

        return [
            'channel' => $channel,
            'order_id' => $orderId,
            'account' => isset($o['account']) ? mb_substr((string) $o['account'], 0, 64) : null,
            'status' => isset($o['status']) ? mb_substr((string) $o['status'], 0, 32) : null,
            'shipped' => (bool) ($o['shipped'] ?? false),
            'delivered' => (bool) ($o['delivered'] ?? false),
            'refunded' => (bool) ($o['refunded'] ?? false),
            'sold_at' => $soldAt,
            'currency' => isset($o['currency']) ? strtoupper(mb_substr((string) $o['currency'], 0, 8)) : null,
            'total' => $money($o['total'] ?? null),
            'items_total' => $money($o['items_total'] ?? null),
            'shipping' => $money($o['shipping'] ?? null),
            'fees' => $money($o['fees'] ?? null),
            'refunded_amount' => $money($o['refunded_amount'] ?? null),
            'marketplace_url' => isset($o['marketplace_url']) ? mb_substr((string) $o['marketplace_url'], 0, 500) : null,
            'items' => $items,
            'raw' => $o,
        ];
    }
}
