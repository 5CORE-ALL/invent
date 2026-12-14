<?php

namespace App\Services\Veeqo;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SKUs for Veeqo order numbers from the order-fulfillment sources:
 * Veeqo shipments, Veeqo API lookups (veeqo_order_skus), Amazon orders/items,
 * Shopify raw orders (#123, Amz111-…, 01-…, #TT-…), eBay 1-3, TikTok 1-2.
 */
class OrderSkuLookup
{
    /**
     * @param  list<string>  $orderNumbers
     * @return array<string, string> order number => comma-separated SKUs
     */
    public function forOrders(array $orderNumbers): array
    {
        $orders = array_values(array_unique(array_filter(array_map(fn ($o) => trim((string) $o), $orderNumbers))));
        $found = [];
        if ($orders === []) {
            return [];
        }

        // An order can be written "#346627" (Shopify / Veeqo) or "346627" (UPS reference "Order #346627"):
        // look up every spelling and report the result under the order number as it was asked for.
        $aliases = [];
        foreach ($orders as $order) {
            foreach ($this->variants($order) as $variant) {
                $aliases[$variant] ??= $order;
            }
        }
        $want = array_map('strval', array_keys($aliases));

        $this->collect($found, $want, fn (array $missing) => $this->pairs('veeqo_billing_shipments', 'order_number', 'skus', $missing, true));
        $this->collect($found, $want, fn (array $missing) => $this->pairs('veeqo_order_skus', 'order_number', 'skus', $missing, true));
        $this->collect($found, $want, fn (array $missing) => $this->amazon($missing));
        $this->collect($found, $want, fn (array $missing) => $this->shopify($missing));
        foreach (['ebay1_order_metrics', 'ebay2_order_metrics', 'ebay3_order_metrics'] as $table) {
            $this->collect($found, $want, fn (array $missing) => $this->pairs($table, 'order_number', 'sku', $missing));
        }
        foreach (['tiktok_orders' => '#TT-', 'tiktok2_orders' => '#TT2-'] as $table => $prefix) {
            $this->collect($found, $want, fn (array $missing) => $this->prefixed($table, 'order_id', 'seller_sku', $missing, $prefix));
            $this->collect($found, $want, fn (array $missing) => $this->pairs($table, 'order_id', 'seller_sku', array_values(array_filter($missing, 'ctype_digit'))));
        }

        // Other marketplaces' order tables (an order can be keyed by order number or order id).
        foreach (['reverb_order_metrics', 'topdawg_order_metrics', 'shein_order_metrics', 'faire_order_metrics', 'newegg_order_metrics',
            'alibaba_order_metrics', 'aliexpress_order_metrics', 'ebay1_order_metrics', 'ebay2_order_metrics', 'ebay3_order_metrics'] as $table) {
            $this->collect($found, $want, fn (array $missing) => $this->pairs($table, 'order_number', 'sku', $missing));
            $this->collect($found, $want, fn (array $missing) => $this->pairs($table, 'order_id', 'sku', $missing));
        }
        // Order Fulfillment: tracked orders, manually added orders and 4Seller orders.
        $this->collect($found, $want, fn (array $missing) => $this->pairs('order_fulfillment_trackings', 'order_id', 'sku', $missing));
        $this->collect($found, $want, fn (array $missing) => $this->pairs('order_fulfillment_manual_orders', 'order_id', 'sku', $missing));
        $this->collect($found, $want, fn (array $missing) => $this->pairs('fourseller_orders', 'order_number', 'shop_sku', $missing));
        $this->collect($found, $want, fn (array $missing) => $this->pairs('fourseller_orders', 'order_number', 'stock_sku', $missing));

        $byOrder = [];
        foreach ($found as $variant => $skus) {
            $order = $aliases[(string) $variant] ?? (string) $variant;
            $byOrder[$order] = ($byOrder[$order] ?? []) + $skus;
        }

        return array_map(fn (array $skus) => implode(', ', array_keys($skus)), $byOrder);
    }

    /**
     * SKUs for tracking numbers (UPS / Shippo lines carry a tracking number, not an order number).
     *
     * @param  list<string>  $trackingNumbers
     * @return array<string, string> tracking number => comma-separated SKUs
     */
    public function forTrackings(array $trackingNumbers): array
    {
        $want = array_values(array_unique(array_filter(array_map(fn ($t) => trim((string) $t), $trackingNumbers))));
        if ($want === []) {
            return [];
        }
        $found = [];
        $this->collect($found, $want, fn (array $missing) => $this->pairs('veeqo_billing_shipments', 'tracking_number', 'skus', $missing, true));
        $this->collect($found, $want, fn (array $missing) => $this->pairs('order_fulfillment_trackings', 'tracking_number', 'sku', $missing));
        $this->collect($found, $want, fn (array $missing) => $this->pairs('fourseller_orders', 'tracking_no', 'shop_sku', $missing));

        // A tracking number that belongs to a Veeqo / fulfillment order whose SKU is only known under the order number.
        $missing = array_values(array_diff($want, array_keys($found)));
        if ($missing !== [] && $this->has('veeqo_billing_shipments', ['tracking_number', 'order_number'])) {
            try {
                $orderOf = DB::table('veeqo_billing_shipments')->whereIn('tracking_number', $missing)
                    ->whereNotNull('order_number')->where('order_number', '!=', '')
                    ->pluck('order_number', 'tracking_number')->all();
                $bySku = $this->forOrders(array_values(array_unique(array_map('strval', $orderOf))));
                foreach ($orderOf as $tracking => $order) {
                    if (isset($bySku[(string) $order])) {
                        foreach ($this->split($bySku[(string) $order]) as $one) {
                            $found[(string) $tracking][$one] = true;
                        }
                    }
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return array_map(fn (array $skus) => implode(', ', array_keys($skus)), $found);
    }

    /**
     * @return list<string>
     */
    private function variants(string $order): array
    {
        $variants = [$order];
        if (preg_match('/^\d+$/', $order)) {
            $variants[] = '#'.$order;
        } elseif (preg_match('/^#\d+$/', $order)) {
            $variants[] = substr($order, 1);
        }

        return $variants;
    }

    /**
     * @param  array<string, array<string, true>>  $found
     * @param  list<string>  $want
     * @param  callable(list<string>): iterable<array{0: string, 1: string}>  $source
     */
    private function collect(array &$found, array $want, callable $source): void
    {
        $missing = array_values(array_diff($want, array_keys($found)));
        if ($missing === []) {
            return;
        }
        try {
            foreach ($source($missing) as [$order, $sku]) {
                foreach ($this->split($sku) as $one) {
                    $found[$order][$one] = true;
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * @param  list<string>  $orders
     * @return list<array{0: string, 1: string}>
     */
    private function pairs(string $table, string $orderCol, string $skuCol, array $orders, bool $csv = false): array
    {
        if (! $this->has($table, [$orderCol, $skuCol])) {
            return [];
        }

        return DB::table($table)->whereIn($orderCol, $orders)->whereNotNull($skuCol)->where($skuCol, '!=', '')
            ->get([$orderCol, $skuCol])
            ->map(fn ($r) => [(string) $r->{$orderCol}, (string) $r->{$skuCol}])
            ->all();
    }

    /**
     * @param  list<string>  $orders
     * @return list<array{0: string, 1: string}>
     */
    private function prefixed(string $table, string $orderCol, string $skuCol, array $orders, string $prefix): array
    {
        $map = [];
        foreach ($orders as $order) {
            if (str_starts_with($order, $prefix)) {
                $map[substr($order, strlen($prefix))] = $order;
            }
        }
        if ($map === []) {
            return [];
        }

        return array_map(fn ($p) => [$map[$p[0]], $p[1]], $this->pairs($table, $orderCol, $skuCol, array_map('strval', array_keys($map))));
    }

    /**
     * @param  list<string>  $orders
     * @return list<array{0: string, 1: string}>
     */
    private function amazon(array $orders): array
    {
        $orders = array_values(array_filter($orders, fn ($o) => (bool) preg_match('/^\d{3}-\d{7}-\d{7}$/', $o)));
        if ($orders === [] || ! $this->has('amazon_order_items', ['amazon_order_id', 'sku']) || ! $this->has('amazon_orders', ['id', 'amazon_order_id'])) {
            return [];
        }

        return DB::table('amazon_order_items as i')
            ->join('amazon_orders as o', 'o.id', '=', 'i.amazon_order_id')
            ->whereIn('o.amazon_order_id', $orders)
            ->whereNotNull('i.sku')->where('i.sku', '!=', '')
            ->get(['o.amazon_order_id as order_number', 'i.sku'])
            ->map(fn ($r) => [(string) $r->order_number, (string) $r->sku])
            ->all();
    }

    /**
     * @param  list<string>  $orders
     * @return list<array{0: string, 1: string}>
     */
    private function shopify(array $orders): array
    {
        $map = [];
        foreach ($orders as $order) {
            $map[$order] = $order;
            if (preg_match('/^\d{3}-\d{7}-\d{7}$/', $order)) {
                $map['Amz'.$order] = $order;
            }
        }

        return array_map(fn ($p) => [$map[$p[0]] ?? $p[0], $p[1]], $this->pairs('shopify_raw_orders', 'order_number', 'sku', array_keys($map)));
    }

    /**
     * @return list<string>
     */
    private function split(string $skus): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $skus)), fn ($s) => $s !== ''));
    }

    /**
     * @param  list<string>  $columns
     */
    private function has(string $table, array $columns): bool
    {
        static $cache = [];
        $key = $table.':'.implode(',', $columns);
        if (! array_key_exists($key, $cache)) {
            $cache[$key] = Schema::hasTable($table) && Schema::hasColumns($table, $columns);
        }

        return $cache[$key];
    }
}
