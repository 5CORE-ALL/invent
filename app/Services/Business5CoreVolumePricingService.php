<?php

namespace App\Services;

use App\Http\Controllers\MarketPlace\Shopifyb2bController;
use App\Models\ProductMaster;
use App\Models\StoreListingPrice;
use App\Support\Business5CoreVolumePricingRule;
use App\Support\EbayVolumePricingRule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Push the saved Business 5 Core Volume Pricing onto every listed store product.
 * Buy 2 / Buy 3 / Buy 4 come from the same Weight + Dil + Std NPFT slabs as eBay 1.
 */
class Business5CoreVolumePricingService
{
    public function __construct(private Business5CoreB2bApiService $api)
    {
    }

    /**
     * @param  array<string, mixed>|null  $rules
     * @return array{status: string, message: string, listings: int, pushed: int, skipped: int, failed: int, errors: list<string>}
     */
    public function apply(?array $rules = null, ?callable $log = null): array
    {
        $say = $log ?? static function (string $m): void {};
        $rules = EbayVolumePricingRule::merge($rules ?? Business5CoreVolumePricingRule::loadRules());
        if (empty($rules['enabled'])) {
            return $this->result('failed', 'Business 5 Core Volume Pricing rules are off.');
        }
        if (! $this->api->isConfigured()) {
            return $this->result('failed', 'Business 5 Core store API is not configured.');
        }

        $listings = $this->listedProducts();
        $say('Listed Business 5 Core products: '.count($listings));
        if ($listings === []) {
            return $this->result('empty', 'No Business 5 Core listed products were found.');
        }

        $pushed = 0;
        $skipped = 0;
        $failed = 0;
        $errors = [];
        foreach ($listings as $i => $row) {
            $sku = (string) $row['sku'];
            $price = (float) $row['price'];
            $discounts = Business5CoreVolumePricingRule::discountsForRow($row, $rules);
            $tiers = Business5CoreVolumePricingRule::tiers($price, $discounts);
            if (count($tiers) < 2) {
                $skipped++;
                continue;
            }
            $res = $this->pushOne($row, $tiers, $discounts);
            if (! empty($res['success'])) {
                $pushed++;
            } elseif (! empty($res['skipped'])) {
                $skipped++;
            } else {
                $failed++;
                $msg = (string) ($res['message'] ?? 'Store rejected the volume pricing.');
                if (count($errors) < 20) {
                    $errors[] = $sku.': '.$msg;
                }
                Log::warning('Business 5 Core volume pricing push failed', ['sku' => $sku, 'error' => $msg]);
            }
            if (($i + 1) % 25 === 0) {
                $say('Pushed '.($i + 1).' / '.count($listings));
                Cache::put(Business5CoreVolumePricingRule::RESULT_KEY, [
                    'status' => 'running',
                    'message' => 'Applying Volume Pricing: '.($i + 1).' / '.count($listings),
                    'listings' => count($listings),
                    'pushed' => $pushed,
                    'skipped' => $skipped,
                    'failed' => $failed,
                    'at' => now()->toDateTimeString(),
                ], 7 * 86400);
            }
            usleep(120000);
        }

        $status = $failed > 0 && $pushed === 0 ? 'failed' : 'ok';
        $message = 'Pushed Volume Pricing ('.Business5CoreVolumePricingRule::label($rules).') to '.$pushed
            .' listing'.($pushed === 1 ? '' : 's')
            .($skipped ? ', skipped '.$skipped : '')
            .($failed ? ', failed '.$failed : '').'.';

        return [
            'status' => $status,
            'message' => $message,
            'listings' => count($listings),
            'pushed' => $pushed,
            'skipped' => $skipped,
            'failed' => $failed,
            'errors' => $errors,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listedProducts(): array
    {
        $metrics = $this->metricsBySku();
        $out = [];
        $storeRows = [];
        try {
            if ($this->api->isConfigured()) {
                $storeRows = $this->api->fetchAllListings();
            }
        } catch (\Throwable $e) {
            Log::warning('Business 5 Core store listings failed: '.$e->getMessage());
        }

        if ($storeRows !== []) {
            foreach ($storeRows as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $sku = trim((string) ($row['sku'] ?? ''));
                $id = (int) ($row['id'] ?? 0);
                $priceRaw = $row['selling_price'] ?? $row['price'] ?? 0;
                $price = is_array($priceRaw) ? (float) ($priceRaw['amount'] ?? 0) : (float) $priceRaw;
                if ($sku === '' || $id < 1 || $price < 0.01) {
                    continue;
                }
                $metric = $metrics[strtoupper($sku)] ?? [];
                $out[] = [
                    'id' => $id,
                    'sku' => $sku,
                    'slug' => trim((string) ($row['slug'] ?? '')),
                    'price' => round($price, 2),
                    'INV' => $metric['INV'] ?? ($row['qty'] ?? 0),
                    'L30' => $metric['L30'] ?? 0,
                    'B2B L30' => $metric['B2B L30'] ?? 0,
                    'STANDARD_PRICE' => $metric['STANDARD_PRICE'] ?? null,
                    'LP_productmaster' => $metric['LP_productmaster'] ?? 0,
                    'Ship_productmaster' => $metric['Ship_productmaster'] ?? 0,
                    'wt_act' => $metric['wt_act'] ?? (is_numeric($row['weight'] ?? null) ? (float) $row['weight'] : null),
                ];
            }

            return $out;
        }

        if (! Schema::hasTable('store_listing_prices')) {
            return [];
        }
        $rows = StoreListingPrice::query()
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->where('store_product_id', '>', 0)
            ->orderBy('sku')
            ->get(['store_product_id', 'sku', 'slug', 'selling_price', 'price']);

        foreach ($rows as $row) {
            $sku = trim((string) $row->sku);
            $price = (float) ($row->selling_price ?: $row->price);
            if ($sku === '' || $price < 0.01) {
                continue;
            }
            $metric = $metrics[strtoupper($sku)] ?? [];
            $out[] = [
                'id' => (int) $row->store_product_id,
                'sku' => $sku,
                'slug' => trim((string) $row->slug),
                'price' => round($price, 2),
                'INV' => $metric['INV'] ?? 0,
                'L30' => $metric['L30'] ?? 0,
                'B2B L30' => $metric['B2B L30'] ?? 0,
                'STANDARD_PRICE' => $metric['STANDARD_PRICE'] ?? null,
                'LP_productmaster' => $metric['LP_productmaster'] ?? 0,
                'Ship_productmaster' => $metric['Ship_productmaster'] ?? 0,
                'wt_act' => $metric['wt_act'] ?? null,
            ];
        }

        return $out;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function metricsBySku(): array
    {
        $out = [];
        try {
            foreach (app(Shopifyb2bController::class)->getViewShopifyB2bTabularData() as $row) {
                if (! is_array($row) || ! empty($row['is_parent_summary'])) {
                    continue;
                }
                $sku = trim((string) ($row['(Child) sku'] ?? $row['sku'] ?? ''));
                if ($sku === '' || stripos($sku, 'PARENT') === 0) {
                    continue;
                }
                $out[strtoupper($sku)] = [
                    'INV' => $row['INV'] ?? 0,
                    'L30' => $row['L30'] ?? 0,
                    'B2B L30' => $row['B2B L30'] ?? 0,
                    'STANDARD_PRICE' => $row['STANDARD_PRICE'] ?? null,
                    'LP_productmaster' => $row['LP_productmaster'] ?? 0,
                    'Ship_productmaster' => $row['Ship_productmaster'] ?? 0,
                    'price' => $row['Price'] ?? 0,
                    'Parent' => $row['Parent'] ?? '',
                    'GPFT%' => $row['GPFT%'] ?? 0,
                    'percentage' => $row['percentage'] ?? 0.95,
                    'image_path' => $row['image_path'] ?? '',
                    'product_url' => $row['S Link'] ?? ($row['B Link'] ?? ''),
                    'is_parent_summary' => false,
                    'sku' => $sku,
                ];
            }
        } catch (\Throwable $e) {
            Log::warning('Business 5 Core volume pricing metrics failed: '.$e->getMessage());
        }

        if ($out === [] || ! Schema::hasTable('product_master')) {
            return $this->attachWeights($out);
        }

        return $this->attachWeights($out);
    }

    /**
     * @param  array<string, array<string, mixed>>  $rows
     * @return array<string, array<string, mixed>>
     */
    private function attachWeights(array $rows): array
    {
        if ($rows === [] || ! Schema::hasTable('product_master')) {
            return $rows;
        }
        $skus = array_values(array_unique(array_map(static fn (array $r): string => (string) ($r['sku'] ?? ''), $rows)));
        foreach (array_chunk($skus, 400) as $chunk) {
            $masters = ProductMaster::query()->whereIn('sku', $chunk)->get(['sku', 'Values']);
            foreach ($masters as $master) {
                $sku = strtoupper(trim((string) $master->sku));
                if ($sku === '' || ! isset($rows[$sku])) {
                    continue;
                }
                $values = is_array($master->Values)
                    ? $master->Values
                    : (is_string($master->Values) ? json_decode($master->Values, true) : []);
                $values = is_array($values) ? $values : [];
                $rows[$sku]['wt_act'] = isset($values['wt_act']) && is_numeric($values['wt_act']) ? (float) $values['wt_act'] : null;
                if (! isset($rows[$sku]['Ship_productmaster']) || ! $rows[$sku]['Ship_productmaster']) {
                    $rows[$sku]['Ship_productmaster'] = $values['ship'] ?? 0;
                }
                if (! isset($rows[$sku]['LP_productmaster']) || ! $rows[$sku]['LP_productmaster']) {
                    $rows[$sku]['LP_productmaster'] = $values['lp'] ?? 0;
                }
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<array{qty: int, percent: float, price: string}>  $tiers
     * @param  array{buy2: float, buy3: float, buy4: float}  $discounts
     * @return array{success: bool, skipped?: bool, ignored?: bool, message?: string}
     */
    public function pushOne(array $row, array $tiers, array $discounts): array
    {
        $payload = [
            'id' => $row['id'],
            'sku' => $row['sku'],
            'volume_pricing' => array_map(static fn (array $tier): array => [
                'qty' => (int) $tier['qty'],
                'price' => (string) $tier['price'],
            ], $tiers),
            'volume_pricing_enabled' => true,
        ];

        try {
            $this->api->saveVolumePricing($payload);
            if ($this->storeKeptTiers($row, $tiers)) {
                return ['success' => true];
            }

            return ['success' => false, 'ignored' => true, 'message' => 'Store accepted the listing update but did not keep Volume Pricing.'];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<array{qty: int, percent: float, price: string}>  $tiers
     */
    private function storeKeptTiers(array $row, array $tiers): bool
    {
        try {
            $detail = $this->api->fetchVolumePricing(['sku' => $row['sku']]);
        } catch (\Throwable) {
            $slug = (string) ($row['slug'] ?? '');
            if ($slug === '') {
                return false;
            }
            try {
                $detail = $this->api->get('/api/listings/'.$slug);
            } catch (\Throwable) {
                return false;
            }
        }
        $product = is_array($detail['data'] ?? null) ? $detail['data'] : (is_array($detail['product'] ?? null) ? $detail['product'] : $detail);
        $kept = $product['volume_pricing'] ?? $product['volume_prices'] ?? $detail['volume_pricing'] ?? null;
        if (! is_array($kept) || $kept === []) {
            return false;
        }
        $want = [];
        foreach ($tiers as $tier) {
            if ((int) $tier['qty'] >= 2) {
                $want[(int) $tier['qty']] = (string) $tier['price'];
            }
        }
        $got = [];
        foreach ($kept as $tier) {
            if (! is_array($tier)) {
                continue;
            }
            $qty = (int) ($tier['qty'] ?? $tier['quantity'] ?? 0);
            $price = $tier['price'] ?? $tier['amount'] ?? null;
            if (is_array($price)) {
                $price = $price['amount'] ?? null;
            }
            if ($qty >= 2 && is_numeric($price)) {
                $got[$qty] = (float) $price;
            }
        }
        if ($want === [] || $got === []) {
            return false;
        }
        $unit = (float) ($tiers[0]['price'] ?? 0);
        foreach ($want as $qty => $dollar) {
            if (! isset($got[$qty])) {
                return false;
            }
            $kept = $got[$qty];
            if (abs($kept - (float) $dollar) < 0.02) {
                continue;
            }
            // The store may keep the tier as a share of the listing price (0.97 = 3% off).
            if ($unit > 0 && $kept > 0 && $kept <= 1 && abs(($kept * $unit) - (float) $dollar) < 0.03) {
                continue;
            }

            return false;
        }

        return true;
    }

    /**
     * @param  list<string>  $errors
     * @return array{status: string, message: string, listings: int, pushed: int, skipped: int, failed: int, errors: list<string>}
     */
    private function result(string $status, string $message, array $errors = []): array
    {
        return [
            'status' => $status,
            'message' => $message,
            'listings' => 0,
            'pushed' => 0,
            'skipped' => 0,
            'failed' => 0,
            'errors' => $errors,
        ];
    }
}
