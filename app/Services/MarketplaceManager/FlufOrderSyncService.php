<?php

namespace App\Services\MarketplaceManager;

use App\Models\FlufOrder;
use App\Models\OrderFulfillmentManualOrder;
use App\Services\FlufApiService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Pulls sales from the FLUF API and sends each one to:
 *   - Shopify (a paid order, deduplicated against FLUF's own mirror),
 *   - /order-fulfillment (one row per SKU line in order_fulfillment_manual_orders).
 * Vinted / Depop sheets are then fed by the existing fluf:sync-sales run from those Shopify orders.
 */
class FlufOrderSyncService
{
    public const REFERENCE_PREFIX = 'fluf:';

    /**
     * Backfill: the day each channel's import stopped. Only orders from that day on are imported; a sale on
     * the boundary day that already exists in Shopify is detected and linked, not created again.
     */
    public const BACKFILL_SINCE = [
        'depop' => '2026-12-04',
        'vinted' => '2026-12-11',
        'mercari' => '2026-12-03',
    ];

    /** Treat every imported order as fulfilled (backfill of already shipped sales). */
    private bool $forceFulfilled = false;

    public function __construct(
        private readonly FlufApiService $api,
        private readonly FlufShopifyOrderPushService $shopifyPush,
    ) {}

    /**
     * @param  callable(string): void|null  $log
     * @param  array{backfill?: bool, since?: ?string, mark_fulfilled?: bool}  $opts
     * @return array<string, int>
     */
    public function run(int $days, ?string $channel, bool $toShopify, bool $toApp, bool $dryRun, ?callable $log = null, array $opts = []): array
    {
        $stats = [
            'fetched' => 0, 'skipped_channel' => 0, 'new' => 0, 'updated' => 0,
            'shopify_created' => 0, 'shopify_linked' => 0, 'shopify_failed' => 0, 'shopify_waiting' => 0,
            'app_created' => 0, 'app_updated' => 0, 'mercari_rows' => 0,
        ];
        $say = $log ?? static function (string $m): void {};
        $backfill = (bool) ($opts['backfill'] ?? false);
        $this->forceFulfilled = $backfill || (bool) ($opts['mark_fulfilled'] ?? false);
        $since = ! empty($opts['since']) ? (string) $opts['since'] : Carbon::now('UTC')->subDays(max(1, $days))->toDateString();
        $skip = array_map('strtolower', array_map('trim', (array) config('fluf.api.skip_channels', [])));
        $createShopify = $toShopify && (bool) config('fluf.api.create_shopify_orders', true);
        $importApp = $toApp && (bool) config('fluf.api.import_to_app', true);
        $delay = $backfill ? 0 : max(0, (int) config('fluf.api.shopify_delay_minutes', 30));

        if ($backfill && ! $dryRun && empty($opts['since'])) {
            $say('Removed '.$this->pruneBeforeCutoff().' earlier-imported row(s) from before the cut-off dates.');
        }

        $jobs = [];
        $wanted = $channel ? array_values(array_filter(array_map('trim', explode(',', strtolower($channel))))) : [];
        if ($backfill) {
            foreach ($wanted !== [] ? $wanted : array_keys(self::BACKFILL_SINCE) as $c) {
                $jobs[] = [$c, ! empty($opts['since']) ? $since : (self::BACKFILL_SINCE[$c] ?? $since)];
            }
        } elseif ($wanted !== []) {
            foreach ($wanted as $c) {
                $jobs[] = [$c, $since];
            }
        } else {
            $jobs[] = [null, $since];
        }

        foreach ($this->fetchAll($jobs) as $raw) {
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
                $shopifyId = $this->shopifyPush->push($order, $this->isFulfilled($order));
                // Shopify allows ~2 calls/second; on a rate limit wait and try once more (nothing was created).
                if ($shopifyId === null && str_contains((string) $this->shopifyPush->lastFailureReason, '429')) {
                    sleep(10);
                    $shopifyId = $this->shopifyPush->push($order, $this->isFulfilled($order));
                }
                if ($shopifyId !== null && $this->shopifyPush->lastDuplicateLinkMessage === null) {
                    usleep(1200000);
                }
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

            // Mercari has its own sales sheet (mercari_daily_data); filled on backfill only so a later CSV upload cannot double it.
            if ($backfill && $order->channel === 'mercari' && ! $order->refunded) {
                $stats['mercari_rows'] += $this->syncMercariSheet($order);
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

    /**
     * An earlier backfill used a one-day wider window. Drop the rows it added to /order-fulfillment (and the Mercari
     * sheet) for sales from before each channel's cut-off date, so only the missing days remain.
     */
    private function pruneBeforeCutoff(): int
    {
        $removed = 0;
        foreach (self::BACKFILL_SINCE as $channel => $cutoff) {
            $label = FlufShopifyOrderPushService::channelLabel($channel);
            $removed += OrderFulfillmentManualOrder::query()
                ->where('reference', 'like', self::REFERENCE_PREFIX.$channel.':%')
                ->where('order_date', '<', $cutoff.' 00:00:00')
                ->whereRaw('LOWER(marketplace) = ?', [strtolower($label)])
                ->delete();
            if ($channel === 'mercari' && Schema::hasTable('mercari_daily_data')) {
                $ids = FlufOrder::query()->where('channel', 'mercari')->where('sold_at', '<', $cutoff.' 00:00:00')->pluck('order_id')->all();
                if ($ids !== []) {
                    $removed += DB::table('mercari_daily_data')->whereIn('item_id', $ids)->where('created_at', '>=', now()->subHours(8))->delete();
                }
            }
        }

        return $removed;
    }

    /**
     * @param  list<array{0: ?string, 1: string}>  $jobs  [channel, since] pairs
     * @return \Generator<int, array<string, mixed>>
     */
    private function fetchAll(array $jobs): \Generator
    {
        foreach ($jobs as [$channel, $since]) {
            yield from $this->api->orders($since, null, $channel);
        }
    }

    /** @var array<string, string>|null UPPER(sku) => sku, longest first */
    private ?array $pmSkus = null;

    /**
     * The Product Master SKU a listing title ends with (longest match), or ''.
     */
    private function skuFromTitle(string $title): string
    {
        if ($this->pmSkus === null) {
            $this->pmSkus = [];
            if (Schema::hasTable('product_master')) {
                foreach (DB::table('product_master')->whereNull('deleted_at')->whereNotNull('sku')->pluck('sku') as $s) {
                    $s = trim(str_replace("\xC2\xA0", ' ', (string) $s));
                    if ($s === '' || stripos($s, 'PARENT') === 0) {
                        continue;
                    }
                    $this->pmSkus[strtoupper(preg_replace('/\s+/', ' ', $s))] = $s;
                }
                uksort($this->pmSkus, static fn ($a, $b) => strlen($b) <=> strlen($a));
            }
        }
        $t = strtoupper(preg_replace('/\s+/', ' ', trim(str_replace("\xC2\xA0", ' ', $title))));
        foreach ($this->pmSkus as $upper => $sku) {
            $len = strlen($upper);
            if (strlen($t) > $len && str_ends_with($t, $upper) && in_array($t[strlen($t) - $len - 1], [' ', '-'], true)) {
                return $sku;
            }
        }

        return '';
    }

    private function isFulfilled(FlufOrder $order): bool
    {
        return $this->forceFulfilled || $order->shipped || $order->delivered;
    }

    private function eligibleForShopify(FlufOrder $order): bool
    {
        if ($order->refunded) {
            return false;
        }

        return $this->forceFulfilled || (! $order->shipped && ! $order->delivered);
    }

    /**
     * One mercari_daily_data row per item line (the Mercari sales sheets read SKUs out of the title).
     */
    private function syncMercariSheet(FlufOrder $order): int
    {
        if (! Schema::hasTable('mercari_daily_data')) {
            return 0;
        }
        $oid = (string) $order->order_id;
        $exists = DB::table('mercari_daily_data')
            ->where(function ($q) use ($oid) {
                $q->where('item_id', $oid)->orWhere('item_id', 'like', $oid.'-%');
            })->exists();
        if ($exists) {
            return 0;
        }
        $sold = ($order->sold_at ?: now())->copy()->setTimezone('America/Los_Angeles');
        $items = array_values(array_filter((array) $order->items, 'is_array'));
        $added = 0;
        foreach ($items as $i => $item) {
            $sku = trim((string) ($item['sku'] ?? ''));
            $price = round((float) ($item['price'] ?? 0) * max(1, (int) ($item['quantity'] ?? 1)), 2);
            if ($sku !== '') {
                // Already on the sheet from a CSV upload: same SKU in the title, same price, same day +-1.
                $dup = DB::table('mercari_daily_data')
                    ->whereBetween('sold_date', [$sold->copy()->subDay()->startOfDay()->format('Y-m-d H:i:s'), $sold->copy()->addDay()->endOfDay()->format('Y-m-d H:i:s')])
                    ->where('item_price', $price)
                    ->where('item_title', 'like', '%'.$sku.'%')
                    ->exists();
                if ($dup) {
                    continue;
                }
            }
            $fees = $i === 0 ? $order->fees : null;
            $shipping = $i === 0 && (float) ($order->shipping ?? 0) > 0 ? (float) $order->shipping : null;
            DB::table('mercari_daily_data')->insert([
                'item_id' => $i === 0 ? $oid : $oid.'-'.($i + 1),
                'sold_date' => $sold->format('Y-m-d H:i:s'),
                'completed_date' => $sold->format('Y-m-d H:i:s'),
                'item_title' => mb_substr(trim(($sku !== '' ? $sku.' - ' : '').(string) ($item['title'] ?? '')), 0, 1000),
                'order_status' => 'Completed',
                'item_price' => $price,
                'buyer_shipping_fee' => $shipping,
                'mercari_selling_fee' => $fees,
                'net_seller_proceeds' => $fees !== null ? round($price - (float) $fees, 2) : null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $added++;
        }

        return $added;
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
        } elseif ($this->isFulfilled($order)) {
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
                // Stored as app-timezone wall clock: Eloquent writes the Carbon's own wall time and reads it back
                // in the app timezone, so a UTC value would come back shifted by the UTC offset.
                $soldAt = Carbon::parse((string) $o['sold_at'])->setTimezone((string) config('app.timezone', 'UTC'));
            } catch (\Throwable) {
                $soldAt = null;
            }
        }
        $items = [];
        foreach ((array) ($o['items'] ?? []) as $item) {
            if (is_array($item)) {
                $sku = trim((string) ($item['sku'] ?? ''));
                if ($sku === '') {
                    // Fluf often sends no SKU, but the listing title ends with it ("... capo al red").
                    $sku = $this->skuFromTitle((string) ($item['title'] ?? ''));
                }
                $items[] = [
                    'title' => (string) ($item['title'] ?? ''),
                    'sku' => $sku,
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
