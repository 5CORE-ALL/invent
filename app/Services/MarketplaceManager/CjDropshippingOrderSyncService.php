<?php

namespace App\Services\MarketplaceManager;

use App\Models\CjOrder;
use App\Services\CjDropshippingApiService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pulls the orders of the CJ Dropshipping account into cj_orders.
 *
 * CJ is connected to Shopify, so its order list holds every Shopify order, including the ones that came from
 * the other marketplaces (the Shopify note says "Imported from Temu Order #…", "Doba order …", "TikTok Shop order …").
 * Those are tagged with their marketplace as `source`; what is left (is_cj_native) are the CJdropshipping orders.
 * Orders whose CJ product SKU starts with CJ are also kept, even when Shopify sold them on another marketplace,
 * because those are the catalog items CJ actually fulfilled.
 */
class CjDropshippingOrderSyncService
{
    public function __construct(private readonly CjDropshippingApiService $api)
    {
    }

    /**
     * @param  int|null  $maxPages  null = every page (full history); otherwise the newest N pages of 200
     * @return array{success: bool, message: string, fetched: int, created: int, updated: int, total: int}
     */
    public function sync(?int $maxPages = 5, ?callable $progress = null): array
    {
        $fetched = $created = $updated = $skipped = 0;
        $total = 0;
        $page = 1;

        // Only CJdropshipping orders are kept: drop the other marketplaces' orders and repeated order numbers
        // that an earlier sync saved.
        $this->prune();

        try {
            do {
                $result = $this->api->listOrders($page, 200);
                $total = $result['total'];
                $list = $result['list'];
                $shopify = $this->shopifyOrders($list);
                foreach ($list as $row) {
                    $fetched++;
                    $outcome = $this->upsert($row, $shopify[trim((string) ($row['orderNum'] ?? ''))] ?? null);
                    if ($outcome === 'created') {
                        $created++;
                    } elseif ($outcome === 'updated') {
                        $updated++;
                    } else {
                        $skipped++;
                    }
                }
                if ($progress) {
                    $progress($page, $fetched, $total);
                }

                $page++;
                $more = count($list) >= 200 && $fetched < $total && ($maxPages === null || $page <= $maxPages);
                if ($more) {
                    usleep(400000); // CJ allows 3 requests per second
                }
            } while ($more);
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
                'fetched' => $fetched,
                'created' => $created,
                'updated' => $updated,
                'total' => $total,
            ];
        }

        return [
            'success' => true,
            'message' => "CJ orders synced: {$fetched} read of {$total} on CJ — {$created} new CJdropshipping, {$updated} updated, {$skipped} skipped (other marketplaces or duplicates).",
            'fetched' => $fetched,
            'created' => $created,
            'updated' => $updated,
            'total' => $total,
        ];
    }

    /**
     * Which marketplace an order came from, read from the Shopify note CJ stores as the order remark.
     *
     * @return array{source: string, ref: ?string, native: bool}
     */
    public static function classify(?string $remark, ?string $orderNum = null): array
    {
        $remark = trim((string) $remark);

        // TikTok copies on Shopify are named #TT-{id} / #TT2-{id}.
        if (preg_match('/^#?TT(2)?-(\S+)/i', trim((string) $orderNum), $m)) {
            return ['source' => $m[1] === '2' ? 'tiktok2' : 'tiktok', 'ref' => $m[2], 'native' => false];
        }

        if (preg_match('/^Imported from\s+(.+?)\s+Order\b\s*#?\s*([^\s]+)?/i', $remark, $m)) {
            return ['source' => self::slug($m[1]), 'ref' => isset($m[2]) ? trim($m[2]) : null, 'native' => false];
        }
        if (preg_match('/^TikTok Shop\s*(2)?\s*order\s*#?\s*([^\s]+)?/i', $remark, $m)) {
            return ['source' => ($m[1] ?? '') === '2' ? 'tiktok2' : 'tiktok', 'ref' => isset($m[2]) ? trim($m[2]) : null, 'native' => false];
        }
        if (preg_match('/^Doba order\s*#?\s*([^\s]+)?/i', $remark, $m)) {
            return ['source' => 'doba', 'ref' => isset($m[1]) ? trim($m[1]) : null, 'native' => false];
        }
        if (preg_match('/^Imported from\s+(\S+)/i', $remark, $m)) {
            return ['source' => self::slug($m[1]), 'ref' => null, 'native' => false];
        }

        return ['source' => 'cjdropshipping', 'ref' => null, 'native' => true];
    }

    private static function slug(string $label): string
    {
        $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '', $label) ?? '');

        return $slug !== '' ? $slug : 'other';
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array{source_name: ?string, tags: ?string}|null  $shopify  our Shopify copy of this order
     * @return 'created'|'updated'|'skipped'
     */
    private function upsert(array $row, ?array $shopify = null): string
    {
        $orderId = trim((string) ($row['orderId'] ?? ''));
        if ($orderId === '') {
            return 'skipped';
        }

        $remark = (string) ($row['remark'] ?? '');
        $class = self::classify($remark, (string) ($row['orderNum'] ?? ''));
        $products = is_array($row['products'] ?? null) ? $row['products'] : [];
        $sku = '';
        $cjSku = '';
        foreach ($products as $p) {
            if (! is_array($p)) {
                continue;
            }
            $lineSku = trim((string) ($p['sku'] ?? ''));
            if ($lineSku === '') {
                continue;
            }
            if ($sku === '') {
                $sku = $lineSku;
            }
            if ($cjSku === '' && self::isCjCatalogSku($lineSku)) {
                $cjSku = $lineSku;
            }
        }
        if ($cjSku !== '') {
            $sku = $cjSku;
        }
        $keepNative = $class['native'] && self::shopifyMarksCj($shopify);
        // CJ holds every Shopify order. Keep a native order only when Shopify names CJ Dropshipping.
        // Also keep any order CJ fulfilled with a catalog SKU (CJ…), including Doba / eBay / Reverb sales.
        if (! $keepNative && $cjSku === '') {
            return 'skipped';
        }

        $existing = CjOrder::query()->where('order_id', $orderId)->first();

        // The same store order number saved under another CJ order id is a duplicate: keep the first one.
        $orderNum = trim((string) ($row['orderNum'] ?? ''));
        if ($existing === null && $orderNum !== ''
            && CjOrder::query()->where('order_num', $orderNum)->exists()) {
            return 'skipped';
        }

        $model = $existing ?? new CjOrder(['order_id' => $orderId]);
        $model->fill([
            'cj_order_id' => $this->str($row['cjOrderId'] ?? null, 60),
            'order_num' => $this->str($row['orderNum'] ?? null, 60),
            'status' => $this->str($row['orderStatus'] ?? null, 40),
            'sub_status' => $this->str($row['subStatus'] ?? null, 60),
            'source' => $class['source'],
            'is_cj_native' => $class['native'],
            'source_ref' => $this->str($class['ref'], 120),
            'remark' => $remark !== '' ? $remark : null,
            'shop_id' => $this->str($row['shopId'] ?? null, 40),
            'shop_name' => $this->str($row['shopName'] ?? null, 120),
            'customer_name' => $this->str($row['shippingCustomerName'] ?? null, 190),
            'ship_country' => $this->str($row['shippingCountryCode'] ?? null, 8),
            'ship_province' => $this->str($row['shippingProvince'] ?? null, 120),
            'ship_city' => $this->str($row['shippingCity'] ?? null, 120),
            'logistic_name' => $this->str($row['logisticName'] ?? null, 120),
            'track_number' => $this->str($row['trackNumber'] ?? null, 120),
            'tracking_url' => $this->str($row['trackingUrl'] ?? null, 500),
            'product_amount' => $this->money($row['productAmount'] ?? null),
            'order_amount' => $this->money($row['orderAmount'] ?? null),
            'postage_amount' => $this->money($row['postageAmount'] ?? null),
            'currency' => $this->str($row['currency'] ?? null, 8),
            'sku' => $sku !== '' ? mb_substr($sku, 0, 120) : null,
            'store_created_at' => $this->date($row['storeCreateDate'] ?? null),
            'cj_created_at' => $this->date($row['createDate'] ?? null),
            'paid_at' => $this->date($row['paymentDate'] ?? null),
            'products' => $products,
            'synced_at' => now(),
        ]);
        $model->save();

        return $existing === null ? 'created' : 'updated';
    }

    /** @param  array{source_name: ?string, tags: ?string}|null  $shopify */
    public static function shopifyMarksCj(?array $shopify): bool
    {
        if ($shopify === null) {
            return false;
        }
        $text = strtolower(trim((string) ($shopify['source_name'] ?? '').' '.(string) ($shopify['tags'] ?? '')));

        return $text !== '' && preg_match('/cj\s*-?\s*drop|cjdropshipping|(^|[\s,_])cj([\s,_]|$)/', $text) === 1;
    }

    public static function isCjCatalogSku(?string $sku): bool
    {
        return str_starts_with(strtoupper(trim((string) $sku)), 'CJ');
    }

    /**
     * Shopify source_name / tags of the CJ orders on this page, from our shopify_raw_orders copy, by order name.
     *
     * @param  list<array<string, mixed>>  $list
     * @return array<string, array{source_name: ?string, tags: ?string}>
     */
    private function shopifyOrders(array $list): array
    {
        $names = [];
        foreach ($list as $row) {
            $n = trim((string) ($row['orderNum'] ?? ''));
            if ($n !== '') {
                $names[$n] = true;
            }
        }
        if ($names === [] || ! Schema::hasTable('shopify_raw_orders')) {
            return [];
        }

        $out = [];
        foreach (array_chunk(array_keys($names), 500) as $chunk) {
            $rows = DB::table('shopify_raw_orders')
                ->whereIn('order_number', $chunk)
                ->get(['order_number', 'source_name', 'tags']);
            foreach ($rows as $r) {
                $key = trim((string) $r->order_number);
                $out[$key] = [
                    'source_name' => $r->source_name,
                    // an order has one row per line item: keep every tag we see
                    'tags' => trim(($out[$key]['tags'] ?? '').' '.(string) $r->tags),
                ];
            }
        }

        return $out;
    }

    /** Removes saved orders of other marketplaces and repeated store order numbers (the first one stays). */
    private function prune(): void
    {
        CjOrder::query()
            ->where('is_cj_native', false)
            ->where(function ($q) {
                $q->whereNull('sku')->orWhere('sku', 'not like', 'CJ%');
            })
            ->delete();

        // Saved orders that Shopify does not name as CJ Dropshipping (saved by the earlier, remark-only rule).
        // Catalog SKU orders stay: those are the CJ items that were actually sold.
        CjOrder::query()->select(['id', 'order_num', 'sku'])->orderBy('id')->chunkById(500, function ($chunk) {
            $info = $this->shopifyOrders($chunk->map(fn ($o) => ['orderNum' => $o->order_num])->all());
            $drop = $chunk->filter(function ($o) use ($info) {
                if (self::isCjCatalogSku($o->sku)) {
                    return false;
                }

                return ! self::shopifyMarksCj($info[trim((string) $o->order_num)] ?? null);
            })->pluck('id');
            if ($drop->isNotEmpty()) {
                CjOrder::query()->whereIn('id', $drop->all())->delete();
            }
        });

        $dupNums = CjOrder::query()
            ->whereNotNull('order_num')
            ->groupBy('order_num')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('order_num');
        foreach ($dupNums as $num) {
            $keep = CjOrder::query()->where('order_num', $num)->orderBy('id')->value('id');
            CjOrder::query()->where('order_num', $num)->where('id', '!=', $keep)->delete();
        }
    }

    private function str(mixed $v, int $max): ?string
    {
        $s = trim((string) ($v ?? ''));

        return $s === '' ? null : mb_substr($s, 0, $max);
    }

    private function money(mixed $v): ?float
    {
        return is_numeric($v) ? round((float) $v, 2) : null;
    }

    private function date(mixed $v): ?string
    {
        $s = trim((string) ($v ?? ''));
        if ($s === '') {
            return null;
        }
        try {
            return Carbon::parse($s)->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return null;
        }
    }
}
