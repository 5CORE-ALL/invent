<?php

namespace App\Services\Shipping;

use App\Http\Controllers\Channels\OrderFulfillmentController;
use App\Services\MarketplaceManager\MarketplaceShopifyStores;
use App\Services\MarketplaceManager\ShopifyRestClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Where the Label Studio gets its orders (no Veeqo):
 *
 *  1. the marketplaces' own order tables (the orders Order Fulfillment > Pending lists: waiting to ship, no tracking),
 *  2. then the open Shopify orders that are NOT a copy of one of those marketplace orders.
 *
 * Every marketplace is connected to Shopify, so each marketplace order usually has a Shopify copy. The copy is found
 * (order-claims table, then the marketplace order number inside the copy's name / tags / notes), and
 *  - it gives the marketplace order its ship-to address (the order tables keep no uniform address),
 *  - it is not listed a second time,
 *  - a copy that is already fulfilled / cancelled means the marketplace order has shipped, so it is not listed either.
 */
final class LabelStudioOrderSource
{
    private const API_VERSION = '2025-01';

    /** Cache key prefix: Shopify order id => the store (domain) it lives in, used again when the tracking is sent. */
    public const STORE_CACHE = 'ls_shopify_store:';

    /** True when at least one Shopify store could not be read completely on this fetch. */
    private bool $incomplete = false;

    /**
     * @return array{marketplace: list<array<string, mixed>>, shopify: list<array<string, mixed>>, error: ?string, shopify_error: ?string}
     */
    public function fetch(int $days = 90): array
    {
        $days = max(7, min(120, $days));
        $out = ['marketplace' => [], 'shopify' => [], 'error' => null, 'shopify_error' => null];

        // 1. marketplace orders
        $market = [];
        try {
            $market = app(OrderFulfillmentController::class)->pendingOrdersForLabelStudio(
                now()->subDays($days)->toDateString(),
                now()->toDateString()
            );
        } catch (\Throwable $e) {
            report($e);
            $out['error'] = 'Marketplace orders could not be read: '.$e->getMessage();
        }

        // 2. open Shopify orders
        $shopify = null;
        try {
            $shopify = $this->shopifyOpenOrders($days + 30);
            if ($shopify === null) {
                $out['shopify_error'] = 'Shopify did not answer (check the store credentials in .env).';
            } elseif ($this->incomplete) {
                $out['shopify_error'] = 'One of the Shopify stores did not answer completely, so some addresses may be missing.';
            }
        } catch (\Throwable $e) {
            report($e);
            $out['shopify_error'] = 'Shopify orders could not be read: '.$e->getMessage();
        }

        $out['marketplace'] = $this->linkMarketplaceOrders($market, $shopify);
        $linked = [];
        foreach ($out['marketplace'] as $m) {
            if (! empty($m['shopify_id'])) {
                $linked[(string) $m['shopify_id']] = (string) $m['order_id'];
            }
        }
        // A Shopify order nobody paired with a marketplace order may still be a copy: the claims table names the marketplace and
        // its order number (this is what lets Temu / Amazon ... be asked for the buyer address later).
        $claimOf = [];
        $unpaired = [];
        foreach ((array) $shopify as $order) {
            if (! isset($linked[(string) ($order['id'] ?? '')])) {
                $unpaired[] = (string) $order['id'];
            }
        }
        if ($unpaired !== [] && Schema::hasTable('marketplace_shopify_order_claims')) {
            try {
                foreach (array_chunk($unpaired, 500) as $chunk) {
                    foreach (DB::table('marketplace_shopify_order_claims')->whereIn('shopify_order_id', $chunk)->get(['channel', 'ref', 'shopify_order_id']) as $cl) {
                        $claimOf[(string) $cl->shopify_order_id] ??= ['channel' => strtolower((string) $cl->channel), 'ref' => trim((string) $cl->ref)];
                    }
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
        foreach ((array) $shopify as $order) {
            $id = (string) ($order['id'] ?? '');
            // Copies stay in the list (the label's tracking is sent back to them); they carry their marketplace order id so the
            // two count as one order.
            $order['marketplace_order_id'] = $linked[$id] ?? '';
            $order['claim_channel'] = $claimOf[$id]['channel'] ?? '';
            $order['claim_ref'] = $claimOf[$id]['ref'] ?? '';
            $out['shopify'][] = $order;
        }

        return $out;
    }

    /**
     * Pair every marketplace order with its Shopify copy.
     *
     * @param  list<array<string, mixed>>  $market
     * @param  list<array<string, mixed>>|null  $shopify  null when Shopify could not be read
     * @return list<array<string, mixed>>
     */
    private function linkMarketplaceOrders(array $market, ?array $shopify): array
    {
        $byId = [];
        $tokens = [];
        foreach ((array) $shopify as $order) {
            $id = (string) ($order['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $byId[$id] = $order;
            foreach (self::tokensOf($order) as $t) {
                $tokens[$t][$id] = true;
            }
        }

        // order-claims: the Shopify order each marketplace order was created as
        $claims = [];
        $refs = [];
        foreach ($market as $row) {
            $ref = strtolower(trim((string) ($row['order_id'] ?? '')));
            if ($ref !== '') {
                $refs[$ref] = true;
            }
        }
        if ($refs !== [] && Schema::hasTable('marketplace_shopify_order_claims')) {
            try {
                foreach (array_chunk(array_keys($refs), 500) as $chunk) {
                    foreach (DB::table('marketplace_shopify_order_claims')->whereIn(DB::raw('LOWER(ref)'), $chunk)->whereNotNull('shopify_order_id')->get(['channel', 'ref', 'shopify_order_id']) as $c) {
                        $claims[strtolower(trim((string) $c->ref))][] = ['channel' => strtolower((string) $c->channel), 'id' => trim((string) $c->shopify_order_id)];
                    }
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $used = [];
        $out = [];
        foreach ($market as $row) {
            $orderId = trim((string) ($row['order_id'] ?? ''));
            if ($orderId === '') {
                continue;
            }
            $slug = strtolower((string) ($row['mm_slug'] ?? ''));
            $ref = strtolower($orderId);
            $copy = null;
            $shipped = false;

            // a) the claims table
            $mine = array_values(array_filter($claims[$ref] ?? [], static fn ($c) => $c['id'] !== ''));
            usort($mine, static fn ($a, $b) => (int) (self::chan($b['channel']) === self::chan($slug)) <=> (int) (self::chan($a['channel']) === self::chan($slug)));
            foreach ($mine as $c) {
                if (isset($byId[$c['id']])) {
                    $copy = $byId[$c['id']];
                    break;
                }
            }
            // The copy is known but is not open and unfulfilled any more: the order has shipped.
            if ($copy === null && $mine !== [] && $shopify !== null && ! $this->incomplete) {
                $shipped = true;
            }

            // b) the marketplace order number inside the copy (name, tags, notes, line properties)
            if ($copy === null && ! $shipped) {
                foreach (self::refVariants($orderId) as $v) {
                    foreach (array_keys($tokens[$v] ?? []) as $sid) {
                        if (! isset($used[$sid])) {
                            $copy = $byId[$sid];
                            break 2;
                        }
                    }
                }
            }
            if ($copy !== null) {
                $used[(string) $copy['id']] = true;
            }
            if ($shipped) {
                continue;
            }
            $row['shopify_id'] = $copy !== null ? (string) $copy['id'] : '';
            $row['shopify'] = $copy;
            $out[] = $row;
        }

        return $out;
    }

    private static function chan(string $key): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower($key)) ?? '';
    }

    /** @return list<string> */
    private static function refVariants(string $orderId): array
    {
        $v = [strtolower(trim($orderId))];
        // Mirakl: "4855526171-A" on the marketplace, "4855526171-1" (line id) inside the Shopify copy.
        if (preg_match('/^(\d{6,})-[a-z0-9]+$/i', $orderId, $m) === 1) {
            $v[] = $m[1];
        }

        return array_values(array_unique(array_filter($v, static fn ($s) => strlen($s) >= 6)));
    }

    /**
     * Everything inside a Shopify order that can carry the marketplace order number.
     *
     * @param  array<string, mixed>  $order
     * @return list<string>
     */
    private static function tokensOf(array $order): array
    {
        $raw = [];
        $raw[] = (string) ($order['name'] ?? '');
        foreach (preg_split('/\s*,\s*/', (string) ($order['tags'] ?? '')) ?: [] as $t) {
            $raw[] = $t;
        }
        $raw[] = (string) ($order['note'] ?? '');
        foreach ((array) ($order['note_attributes'] ?? []) as $a) {
            if (is_array($a)) {
                $raw[] = (string) ($a['value'] ?? '');
            }
        }
        foreach ((array) ($order['line_items'] ?? []) as $li) {
            foreach ((array) (is_array($li) ? ($li['properties'] ?? []) : []) as $p) {
                if (is_array($p)) {
                    $raw[] = (string) ($p['value'] ?? '');
                }
            }
        }

        $out = [];
        foreach ($raw as $text) {
            $text = trim($text);
            if ($text === '') {
                continue;
            }
            foreach (preg_split('/[\s,;|]+/', $text) ?: [] as $word) {
                $w = strtolower(trim($word, " \t\n\r#:()[]\"'."));
                if ($w === '') {
                    continue;
                }
                $cands = [$w];
                // "TT2-577783990475330448", "amazon-113-1234567-1234567": the part after the channel prefix
                if (preg_match('/^[a-z]{1,10}\d{0,2}[-:_](.{6,})$/', $w, $m) === 1) {
                    $cands[] = $m[1];
                }
                foreach ($cands as $c) {
                    if (strlen($c) >= 6) {
                        $out[$c] = true;
                    }
                    // Mirakl line id "4855526171-1" -> order "4855526171"
                    if (preg_match('/^(\d{6,})-[a-z0-9]+$/', $c, $m2) === 1) {
                        $out[$m2[1]] = true;
                    }
                }
            }
        }

        return array_keys($out);
    }

    /**
     * Open Shopify orders of every store the marketplaces import into (Marketplace Manager > order settings), not only
     * the main one. null = no store answered.
     *
     * @return list<array<string, mixed>>|null
     */
    private function shopifyOpenOrders(int $days): ?array
    {
        $this->incomplete = false;
        $all = [];
        $answered = false;
        foreach (MarketplaceShopifyStores::configs() as $config) {
            $store = trim((string) ($config['store_url'] ?? ''));
            $orders = $this->openOrdersOfStore($config, $days);
            if ($orders === null) {
                $this->incomplete = true;

                continue;
            }
            $answered = true;
            foreach ($orders as $o) {
                $o['_store_url'] = $store;
                Cache::put(self::STORE_CACHE.$o['id'], $store, now()->addDays(60));
                $all[] = $o;
            }
        }

        return $answered ? $all : null;
    }

    /**
     * @param  array{store_url: string, token: string, store_key: string}  $config
     * @return list<array<string, mixed>>|null null = the store did not answer
     */
    private function openOrdersOfStore(array $config, int $days): ?array
    {
        $store = trim((string) ($config['store_url'] ?? ''));
        $token = trim((string) ($config['token'] ?? ''));
        if ($store === '' || $token === '') {
            return null;
        }
        $fields = 'id,name,order_number,created_at,cancelled_at,email,phone,tags,note,note_attributes,source_name,fulfillment_status,line_items,shipping_address,billing_address,shipping_lines,total_price,customer';
        $orders = [];
        $seen = [];
        $answered = false;
        foreach (['unfulfilled', 'partial'] as $status) {
            $url = 'https://'.$store.'/admin/api/'.self::API_VERSION.'/orders.json';
            $payload = [
                'status' => 'open',
                'fulfillment_status' => $status,
                'limit' => 250,
                'created_at_min' => now()->subDays($days)->toIso8601String(),
                'order' => 'created_at desc',
                'fields' => $fields,
            ];
            for ($page = 0; $page < 40; $page++) {
                $res = ShopifyRestClient::request('GET', $url, $token, $payload, 60, 4);
                if (! $res->successful()) {
                    if ($page === 0 && $status === 'unfulfilled') {
                        return null;
                    }
                    $this->incomplete = true;
                    break;
                }
                $answered = true;
                $chunk = $res->json('orders');
                if (! is_array($chunk) || $chunk === []) {
                    break;
                }
                foreach ($chunk as $o) {
                    if (! is_array($o) || empty($o['id']) || ! empty($o['cancelled_at'])) {
                        continue;
                    }
                    $id = (string) $o['id'];
                    if (isset($seen[$id])) {
                        continue;
                    }
                    $seen[$id] = true;
                    $orders[] = $o;
                }
                $link = (string) ($res->header('Link') ?: '');
                if (preg_match('/<([^>]+)>;\s*rel="next"/i', $link, $m) !== 1) {
                    break;
                }
                $url = $m[1];
                $payload = [];
            }
        }

        return $answered ? $orders : null;
    }
}