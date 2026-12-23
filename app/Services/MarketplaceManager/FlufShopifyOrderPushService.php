<?php

namespace App\Services\MarketplaceManager;

use App\Models\FlufOrder;
use App\Services\ShopifyStoreSelector;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Creates a Shopify order for a sale FLUF reported through its API (Vinted, Depop, Etsy, ...).
 *
 * FLUF itself can mirror marketplace sales into Shopify, so this never creates blindly:
 *   1. a Shopify order that already carries the marketplace order id / our fluf tag is reused,
 *   2. a mirrored order already in shopify_raw_orders (same channel, SKU, qty, date) is reused,
 *   3. the create claim in the trait stops two processes creating the same order.
 */
class FlufShopifyOrderPushService
{
    use FindsExistingShopifyOrderByChannelRef;

    public ?string $lastFailureReason = null;

    public ?int $lastApiStatus = null;

    public ?string $lastDuplicateLinkMessage = null;

    /** Create the Shopify order already fulfilled (sale shipped on the marketplace / backfill). */
    private bool $createFulfilled = false;

    /** @var list<string> */
    private const NOTE_KEYS = ['fluf_order_id', 'marketplace_order_id'];

    /**
     * @return string|null Shopify order id (new or already existing) or null on failure
     */
    public function push(FlufOrder $order, bool $fulfilled = false): ?string
    {
        $this->createFulfilled = $fulfilled;
        $this->lastFailureReason = null;
        $this->lastDuplicateLinkMessage = null;

        $config = $this->shopifyConfig();
        if (trim((string) ($config['store_url'] ?? '')) === '' || trim((string) ($config['token'] ?? '')) === '') {
            $this->lastFailureReason = 'Shopify store credentials are not configured.';

            return null;
        }

        $local = $this->findLocalMirror($order);
        if ($local !== null) {
            $this->lastDuplicateLinkMessage = 'Already in Shopify as '.$local.' (FLUF mirror found in shopify_raw_orders).';

            return $local;
        }

        $ourRef = $this->ourRef($order);
        $refs = [$ourRef];
        $raw = trim((string) $order->order_id);
        // Short numeric ids would collide with Shopify order names (#1234), so only long / non-numeric ids are searched.
        if ($raw !== '' && ! (ctype_digit($raw) && strlen($raw) < 9)) {
            $refs[] = $raw;
        }

        $payload = ['order' => $this->buildPayload($order, $ourRef)];

        return $this->postOrderGuarded($config, $payload, $refs, [''], self::NOTE_KEYS, 'FlufOrderPush');
    }

    public static function channelLabel(string $channel): string
    {
        $key = strtolower(trim($channel));
        $map = [
            'vinted' => 'Vinted', 'depop' => 'Depop', 'etsy' => 'Etsy', 'ebay' => 'eBay', 'poshmark' => 'Poshmark',
            'mercari' => 'Mercari', 'grailed' => 'Grailed', 'whatnot' => 'Whatnot', 'shopify' => 'Shopify',
            'tiktok' => 'TikTok', 'amazon' => 'Amazon', 'facebook' => 'Facebook', 'vestiaire' => 'Vestiaire',
        ];

        return $map[$key] ?? ucfirst($key);
    }

    private function ourRef(FlufOrder $order): string
    {
        return 'fluf-'.strtolower((string) $order->channel).'-'.$order->order_id;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPayload(FlufOrder $order, string $ourRef): array
    {
        $label = self::channelLabel((string) $order->channel);
        $config = $this->shopifyConfig();
        $lines = [];
        foreach ((array) $order->items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $sku = trim((string) ($item['sku'] ?? ''));
            $line = [
                // Shopify rejects line item titles over 255 characters (Depop titles are longer).
                'title' => mb_substr((string) (($item['title'] ?? '') !== '' ? $item['title'] : ($sku !== '' ? $sku : 'FLUF item')), 0, 250),
                'quantity' => max(1, (int) ($item['quantity'] ?? 1)),
                'price' => number_format((float) ($item['price'] ?? 0), 2, '.', ''),
            ];
            if ($sku !== '') {
                $line['sku'] = $sku;
                $variantId = ShopifyVariantIdLookup::idForSku((string) $config['store_url'], (string) $config['token'], $sku);
                if ($variantId !== null) {
                    $line['variant_id'] = $variantId;
                }
            }
            $lines[] = $line;
        }
        if ($lines === []) {
            $lines[] = [
                'title' => $label.' order '.$order->order_id,
                'quantity' => 1,
                'price' => number_format((float) ($order->items_total ?? $order->total ?? 0), 2, '.', ''),
            ];
        }

        $note = 'FLUF '.$label.' order '.$order->order_id
            .($order->account ? ' ('.$order->account.')' : '')
            .($order->marketplace_url ? ' - '.$order->marketplace_url : '');

        $payload = [
            'line_items' => $lines,
            'financial_status' => 'paid',
            // FLUF keeps marketplace stock aligned itself; decrementing here would count the sale twice.
            'inventory_behavior' => 'bypass',
            'send_receipt' => false,
            'send_fulfillment_receipt' => false,
            'source_name' => 'fluf',
            'tags' => implode(', ', [$label, 'fluf', $ourRef]),
            'note' => $note,
            'note_attributes' => [
                ['name' => 'fluf_order_id', 'value' => $ourRef],
                ['name' => 'marketplace_order_id', 'value' => (string) $order->order_id],
                ['name' => 'marketplace', 'value' => $label],
            ],
        ];
        if ($this->createFulfilled) {
            $payload['fulfillment_status'] = 'fulfilled';
        }
        if ($order->sold_at) {
            $payload['created_at'] = Carbon::parse($order->sold_at)->toIso8601String();
            $payload['processed_at'] = $payload['created_at'];
        }
        if ((float) ($order->shipping ?? 0) > 0) {
            $payload['shipping_lines'] = [[
                'title' => 'Shipping',
                'price' => number_format((float) $order->shipping, 2, '.', ''),
                'code' => 'FLUF',
            ]];
        }
        $currency = strtoupper(trim((string) $order->currency));
        if ($currency !== '') {
            $payload['currency'] = $currency;
        }

        return $payload;
    }

    /**
     * FLUF's own Shopify mirror (Channels > Shopify > "Manage all channels' orders") lands in shopify_raw_orders
     * through shopify:sync-orders. Match it by channel + SKU + quantity + date so we never double it.
     */
    private function findLocalMirror(FlufOrder $order): ?string
    {
        if (! Schema::hasTable('shopify_raw_orders') || ! $order->sold_at) {
            return null;
        }
        $channel = strtolower(trim((string) $order->channel));
        $item = null;
        foreach ((array) $order->items as $candidate) {
            if (is_array($candidate) && trim((string) ($candidate['sku'] ?? '')) !== '') {
                $item = $candidate;
                break;
            }
        }
        if ($item === null || $channel === '') {
            return null;
        }

        $sold = Carbon::parse($order->sold_at);
        $rows = DB::table('shopify_raw_orders')
            ->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim((string) $item['sku']))])
            ->where('quantity', max(1, (int) ($item['quantity'] ?? 1)))
            ->whereBetween('order_date', [$sold->copy()->subDays(3)->toDateString(), $sold->copy()->addDays(3)->toDateString()])
            ->where(function ($q) use ($channel) {
                $q->where('tags', 'like', '%'.$channel.'%')->orWhere('source_name', 'like', '%'.$channel.'%');
            })
            ->pluck('order_id');

        foreach ($rows as $shopifyId) {
            $shopifyId = (string) $shopifyId;
            $taken = FlufOrder::query()->where('shopify_order_id', $shopifyId)->where('id', '!=', $order->id)->exists();
            if (! $taken) {
                return $shopifyId;
            }
        }

        return null;
    }

    /**
     * @return array{store_url: string, token: string}
     */
    protected function shopifyConfig(): array
    {
        $storeKey = (string) (config('fluf.api.shopify_store') ?: 'main');
        if ($storeKey === 'business') {
            $storeKey = 'main';
        }

        return app(ShopifyStoreSelector::class)->getConfigForStore($storeKey);
    }

    /**
     * @param  array{store_url: string, token: string}  $config
     * @param  array<string, mixed>  $payload
     */
    protected function postOrder(array $config, array $payload): ?string
    {
        $url = 'https://'.$config['store_url'].'/admin/api/2024-01/orders.json';

        try {
            $withoutCurrency = false;
            $response = null;
            for ($attempt = 1; $attempt <= 5; $attempt++) {
                $body = $payload;
                if ($withoutCurrency && isset($body['order']['currency'])) {
                    $body['order']['note'] = ($body['order']['note'] ?? '').' [amounts in '.$body['order']['currency'].']';
                    unset($body['order']['currency']);
                }
                $response = Http::withoutVerifying()->withHeaders([
                    'X-Shopify-Access-Token' => $config['token'],
                    'Content-Type' => 'application/json',
                ])->timeout(60)->post($url, $body);

                if ($response->status() === 429) {
                    $wait = (float) ($response->header('Retry-After') ?: (2 * $attempt));
                    usleep((int) (max(2.0, min(15.0, $wait)) * 1000000) + random_int(0, 700000));

                    continue;
                }
                // Store can't take this presentment currency: retry once in shop currency (nothing was created on 422).
                if ($response->status() === 422 && ! $withoutCurrency && stripos((string) $response->body(), 'currency') !== false) {
                    $withoutCurrency = true;

                    continue;
                }
                break;
            }

            $this->lastApiStatus = $response->status();
            if ($response->successful()) {
                $id = (string) ($response->json('order.id') ?? '');
                if ($id === '') {
                    $this->lastFailureReason = 'Shopify returned no order id.';

                    return null;
                }

                return $id;
            }

            $this->lastFailureReason = 'HTTP '.$response->status().': '.mb_substr((string) $response->body(), 0, 300);
            Log::error('FlufShopifyOrderPushService: Shopify order create failed', [
                'status' => $response->status(),
                'body' => mb_substr((string) $response->body(), 0, 500),
            ]);

            return null;
        } catch (\Throwable $e) {
            $this->lastFailureReason = $e->getMessage();
            Log::error('FlufShopifyOrderPushService: exception', ['error' => $e->getMessage()]);

            return null;
        }
    }
}
