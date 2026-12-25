<?php

namespace App\Services;

use App\Models\StoreListingPrice;
use App\Support\Business5CoreVolumePricingRule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Push the saved Business 5 Core Volume Pricing onto every listed store product.
 */
class Business5CoreVolumePricingService
{
    public function __construct(private Business5CoreB2bApiService $api)
    {
    }

    /**
     * @param  array{buy2?: mixed, buy3?: mixed, buy4?: mixed}|null  $discounts
     * @return array{status: string, message: string, listings: int, pushed: int, skipped: int, failed: int, errors: list<string>}
     */
    public function apply(?array $discounts = null, ?callable $log = null): array
    {
        $say = $log ?? static function (string $m): void {};
        $checked = Business5CoreVolumePricingRule::validate($discounts ?? Business5CoreVolumePricingRule::load());
        if (! $checked['ok']) {
            return $this->result('failed', (string) $checked['error']);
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
        $ignored = 0;
        foreach ($listings as $i => $row) {
            $sku = (string) $row['sku'];
            $price = (float) $row['price'];
            $tiers = Business5CoreVolumePricingRule::tiers($price, $checked['discounts']);
            if ($tiers === []) {
                $skipped++;
                continue;
            }
            $res = $this->pushOne($row, $tiers, $checked['discounts']);
            if (! empty($res['success'])) {
                $pushed++;
            } elseif (! empty($res['skipped'])) {
                $skipped++;
            } else {
                $failed++;
                $msg = (string) ($res['message'] ?? 'Store rejected the volume pricing.');
                if (! empty($res['ignored'])) {
                    $ignored++;
                }
                if (count($errors) < 20) {
                    $errors[] = $sku.': '.$msg;
                }
                Log::warning('Business 5 Core volume pricing push failed', ['sku' => $sku, 'error' => $msg]);
                if ($ignored >= 3 && $pushed === 0) {
                    $say('Store listing API is not keeping volume pricing. Stopping.');
                    break;
                }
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
            usleep(200000);
        }

        $status = $failed > 0 && $pushed === 0 ? 'failed' : 'ok';
        $message = 'Pushed Volume Pricing ('.Business5CoreVolumePricingRule::label($checked['discounts']).') to '.$pushed
            .' listing'.($pushed === 1 ? '' : 's')
            .($skipped ? ', skipped '.$skipped : '')
            .($failed ? ', failed '.$failed : '').'.';
        if ($ignored > 0 && $pushed === 0) {
            $message = 'The business5core.com listing API did not keep Volume Pricing. Buy 2 / Buy 3 / Buy 4 were saved in Invent, but the store still needs a volume-pricing API before checkout can use them.';
        }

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
     * @return list<array{id: int, sku: string, slug: string, price: float}>
     */
    public function listedProducts(): array
    {
        if (! Schema::hasTable('store_listing_prices')) {
            return [];
        }

        $out = [];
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
            $out[] = [
                'id' => (int) $row->store_product_id,
                'sku' => $sku,
                'slug' => trim((string) $row->slug),
                'price' => round($price, 2),
            ];
        }

        return $out;
    }

    /**
     * @param  array{id: int, sku: string, slug: string, price: float}  $row
     * @param  list<array{qty: int, percent: float, price: string}>  $tiers
     * @param  array{buy2: float, buy3: float, buy4: float}  $discounts
     * @return array{success: bool, skipped?: bool, ignored?: bool, message?: string}
     */
    public function pushOne(array $row, array $tiers, array $discounts): array
    {
        $payload = [
            'id' => $row['id'],
            'sku' => $row['sku'],
            'volume_pricing' => $tiers,
            'volume_pricing_enabled' => true,
            'buy2' => $discounts['buy2'],
            'buy3' => $discounts['buy3'],
            'buy4' => $discounts['buy4'],
        ];

        $attempts = [
            ['POST', '/api/volume-pricing'],
            ['PUT', '/api/volume-pricing/'.$row['id']],
            ['POST', '/api/listings'],
            ['PUT', '/api/listings/'.$row['id']],
        ];
        $last = 'Store rejected the volume pricing.';
        foreach ($attempts as [$method, $path]) {
            try {
                $this->api->send($method, $path, [], $payload);
                if ($this->storeKeptTiers($row, $tiers)) {
                    return ['success' => true];
                }
                $last = 'Store accepted the listing update but did not keep Volume Pricing.';

                return ['success' => false, 'ignored' => true, 'message' => $last];
            } catch (\Throwable $e) {
                $last = $e->getMessage();
                if (! str_contains($last, 'HTTP 404')
                    && ! str_contains($last, 'HTTP 405')
                    && ! str_contains($last, 'HTTP 501')) {
                    return ['success' => false, 'message' => $last];
                }
            }
        }

        return ['success' => false, 'message' => $last];
    }

    /**
     * @param  array{id: int, sku: string, slug: string, price: float}  $row
     * @param  list<array{qty: int, percent: float, price: string}>  $tiers
     */
    private function storeKeptTiers(array $row, array $tiers): bool
    {
        try {
            $detail = $this->api->get('/api/volume-pricing', ['sku' => $row['sku']]);
        } catch (\Throwable $e) {
            $slug = $row['slug'];
            if ($slug === '') {
                return false;
            }
            try {
                $detail = $this->api->get('/api/listings/'.$slug);
            } catch (\Throwable $ignored) {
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
                $got[$qty] = number_format((float) $price, 2, '.', '');
            }
        }

        return $want !== [] && $want === $got;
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
