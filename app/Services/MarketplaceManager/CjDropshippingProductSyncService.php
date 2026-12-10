<?php

namespace App\Services\MarketplaceManager;

use App\Models\CjVariant;
use App\Services\CjDropshippingApiService;

/**
 * Reads the products ("My Products") of the CJ Dropshipping account with their variants and CJ warehouse stock.
 * Read-only: nothing is written to CJ. Our SKU mapping (cj_variants.our_sku) is never overwritten here.
 */
class CjDropshippingProductSyncService
{
    public function __construct(private readonly CjDropshippingApiService $api)
    {
    }

    /** @return array{success: bool, message: string, products: int, variants: int} */
    public function syncProducts(): array
    {
        $products = $variants = 0;
        try {
            $page = 1;
            do {
                $res = $this->api->myProducts($page, 50);
                foreach ($res['list'] as $p) {
                    $pid = trim((string) ($p['productId'] ?? ''));
                    if ($pid === '') {
                        continue;
                    }
                    $products++;
                    usleep(400000); // 3 requests per second
                    foreach ($this->api->variants($pid) as $v) {
                        $vid = trim((string) ($v['vid'] ?? ''));
                        if ($vid === '') {
                            continue;
                        }
                        $variants++;
                        CjVariant::query()->updateOrCreate(['vid' => $vid], [
                            'pid' => $pid,
                            'product_name' => $this->str($p['nameEn'] ?? null, 300),
                            'product_sku' => $this->str($p['sku'] ?? null, 80),
                            'variant_sku' => $this->str($v['variantSku'] ?? null, 80),
                            'variant_key' => $this->str($v['variantKey'] ?? ($v['variantNameEn'] ?? null), 200),
                            'barcode' => $this->str($v['barcode'] ?? null, 80),
                            'image' => $this->str($v['variantImage'] ?? ($p['bigImage'] ?? null), 500),
                            'sell_price' => is_numeric($v['variantSellPrice'] ?? null) ? round((float) $v['variantSellPrice'], 2) : null,
                            'listed_synced_at' => now(),
                        ]);
                    }
                }
                $page++;
                $more = count($res['list']) >= 50 && ($page - 1) * 50 < $res['total'];
                if ($more) {
                    usleep(400000);
                }
            } while ($more);
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage(), 'products' => $products, 'variants' => $variants];
        }

        return [
            'success' => true,
            'message' => "CJ products read: {$products} product(s), {$variants} variant(s).",
            'products' => $products,
            'variants' => $variants,
        ];
    }

    /** @return array{success: bool, message: string, updated: int} */
    public function syncStock(): array
    {
        $updated = 0;
        try {
            foreach (CjVariant::query()->orderBy('id')->get() as $variant) {
                $areas = $this->api->stockByVid($variant->vid);
                $total = $us = $cn = 0;
                $detail = [];
                foreach ($areas as $a) {
                    $qty = (int) ($a['totalInventoryNum'] ?? 0);
                    $total += $qty;
                    $country = strtoupper((string) ($a['countryCode'] ?? ''));
                    $country === 'US' ? $us += $qty : ($country === 'CN' ? $cn += $qty : null);
                    $detail[] = [
                        'area' => (string) ($a['areaEn'] ?? ''),
                        'country' => $country,
                        'total' => $qty,
                        'cj' => (int) ($a['cjInventoryNum'] ?? 0),
                        'factory' => (int) ($a['factoryInventoryNum'] ?? 0),
                    ];
                }
                $variant->forceFill([
                    'stock_total' => $total,
                    'stock_us' => $us,
                    'stock_cn' => $cn,
                    'stock_areas' => $detail,
                    'stock_synced_at' => now(),
                ])->save();
                $updated++;
                usleep(400000);
            }
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage(), 'updated' => $updated];
        }

        return ['success' => true, 'message' => "CJ stock read for {$updated} variant(s).", 'updated' => $updated];
    }

    private function str(mixed $v, int $max): ?string
    {
        $s = trim((string) ($v ?? ''));

        return $s === '' ? null : mb_substr($s, 0, $max);
    }
}
