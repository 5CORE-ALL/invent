<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use SimpleXMLElement;
use ZipArchive;
use Illuminate\Support\Str;
use App\Models\ProductStockMapping;
use App\Models\SheinDailyData;
use App\Models\SheinDailyDataL60;
use App\Models\SheinListingStatus;
use App\Models\SheinMetric;
use App\Models\SheinMmMetric;
use App\Models\SheinPricingPrice;
use App\Models\ShopifySku;
use App\Services\Support\SavesMarketplaceVideoMetrics;
use App\Services\Support\SavesMarketplaceImageMetrics;
use App\Services\Support\VideoMasterMarketplaceMethods;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class SheinApiService
{
    use SavesMarketplaceVideoMetrics;
    use SavesMarketplaceImageMetrics;
    use VideoMasterMarketplaceMethods;

    protected $appId;

    protected $appSecret;

    protected $baseUrl = 'https://openapi.sheincorp.com'; // or sandbox: openapi-test01.sheincorp.cn

    /** @var array<string, float>|null */
    private ?array $pushedPriceLookup = null;

    /** @var array<string, true> upper-cased skuCodes Shein refused during this run as not existing / not ours */
    private array $deadSkuCodes = [];

    /**
     * @return array<string, float>
     */
    private function sheinPushedLookup(): array
    {
        return $this->pushedPriceLookup ??= ChannelLivePriceSync::lookupMap('shein');
    }

    /** Counters set during listAllProducts() DB persistence */
    protected int $lastMetricCreated = 0;

    protected int $lastMetricUpdated = 0;

    /** @var array<string, SheinPricingPrice>|null */
    private ?array $pricingRowByNorm = null;

    /** @var array<string, SheinMetric>|null */
    private ?array $metricRowByNorm = null;

    public function __construct()
    {
        $this->appId = config('services.shein.app_id');
        $this->appSecret = config('services.shein.app_secret');
        $this->baseUrl = rtrim((string) (config('services.shein.base_url') ?: 'https://openapi.sheincorp.com'), '/');
    }

    /**
     * SHEIN seller Open API does not use a long-lived OAuth bearer for these calls.
     * Each request is signed with open key + secret (see generateSheinSignature).
     */
    public function getAccessToken(): ?string
    {
        return null;
    }

    /**
     * Update product title on SHEIN (seller backend).
     *
     * Endpoint (documented in SHEIN Open Platform — Product Management): POST
     * `{base_url}/open-api/openapi-business-backend/product/update`
     * Body: `skuCode` (seller SKU), `productName` (new title); optional `spuCode` when required by listing.
     *
     * @param  string  $sku  SHEIN seller SKU / skuCode (not your internal PM SKU unless they match)
     * @param  string|null  $spuCode  Optional SPU from listing (some accounts require it)
     * @return array{success: bool, message: string, title?: string}
     */
    public function updateTitle(string $sku, string $title, ?string $spuCode = null): array
    {
        $sku = trim($sku);
        if ($sku === '') {
            return ['success' => false, 'message' => 'SKU (seller skuCode) is required.'];
        }

        $openKeyId = config('services.shein.open_key_id');
        $secretKey = config('services.shein.secret_key');
        if (empty($openKeyId) || empty($secretKey)) {
            Log::error('Shein updateTitle: missing SHEIN_OPEN_KEY_ID or SHEIN_SECRET_KEY');

            return ['success' => false, 'message' => 'Configure SHEIN_OPEN_KEY_ID and SHEIN_SECRET_KEY in .env.'];
        }

        $maxLen = (int) config('services.shein.title_max_length', 80);
        if ($maxLen < 1) {
            $maxLen = 80;
        }

        $normalized = mb_substr(trim($title), 0, $maxLen);
        if ($normalized === '') {
            return ['success' => false, 'message' => 'Title is empty after trimming.'];
        }

        // /openapi-business-backend/product/update is rejected with openapi00007.
        // Edits go through publishOrEdit (edit_type=1) with the live SPU.
        return $this->editListedProduct($sku, ['title' => $normalized] + $this->freshMasterContentForPush($sku));
    }

    /**
     * Shein has no partial-update endpoint that accepts our signature. Each field
     * in one push is merged and sent as one publishOrEdit of the live product.
     *
     * @param  array{title?: string, description?: string, bullets?: list<string>, images?: list<string>}  $changes
     * @return array{success: bool, message: string, normalized_urls?: list<string>}
     */
    private function editListedProduct(string $sku, array $changes): array
    {
        $sku = trim($sku);
        $hash = md5(mb_strtolower($sku));
        $key = 'shein.lm.edit.'.$hash;
        $batchKey = 'shein.lm.batch.'.$hash;

        // Shein locks the SPU while an edit is in review, so a second publishOrEdit in the
        // same push (bullets → description → images) is rejected. Parts already carried by
        // the edit sent moments ago are reported as included instead of being re-sent.
        $batch = Cache::get($batchKey);
        $batchChanges = is_array($batch) && is_array($batch['changes'] ?? null) ? $batch['changes'] : [];
        if ($batchChanges !== [] && self::sheinChangesCovered($changes, $batchChanges)) {
            $spu = trim((string) ($batch['spu'] ?? ''));

            return [
                'success' => true,
                'message' => 'Included in the same Shein edit'.($spu !== '' ? ' for SPU '.$spu : '')
                    .' that was just sent in this push. Shein reviews edits before they show on the listing.',
            ];
        }

        $lockKey = 'shein.lm.locked.'.$hash;
        if (Cache::has($lockKey)) {
            $pending = Cache::get($key);
            Cache::put($key, array_merge(is_array($pending) ? $pending : [], $changes), now()->addMinutes(5));

            return ['success' => false, 'message' => 'Not sent — same Shein review lock as above.'];
        }

        $pending = Cache::get($key);
        $merged = array_merge($batchChanges, is_array($pending) ? $pending : [], $changes);
        Cache::put($key, $merged, now()->addMinutes(5));

        $result = app(\App\Services\MarketplaceManager\SheinListingPublishService::class)
            ->editListedSku($sku, $merged);
        $success = (bool) ($result['success'] ?? false);
        $message = (string) ($result['message'] ?? 'Shein update failed.');

        if ($success) {
            Cache::forget($key);
            Cache::put($batchKey, [
                'changes' => $merged,
                'spu' => (string) ($result['spu_name'] ?? ''),
            ], now()->addSeconds(self::SHEIN_PUSH_BATCH_TTL_SECONDS));
        } else {
            Log::warning('Shein listing edit rejected', ['sku' => $sku, 'changes' => array_keys($changes), 'shein' => $message]);
            $reason = self::sheinRawReason($message);
            if (self::sheinEditRejectedInReview($message)) {
                Cache::put($lockKey, true, now()->addSeconds(self::SHEIN_REVIEW_LOCK_TTL_SECONDS));
                $message = 'Shein rejected a previous edit of this SPU in review, so it is locked until the product is fixed in Seller Hub. Shein says: '.$reason;
            } elseif (self::sheinEditUnderReview($message)) {
                Cache::put($lockKey, true, now()->addSeconds(self::SHEIN_REVIEW_LOCK_TTL_SECONDS));
                $message = 'Shein is still reviewing a previous edit for this SPU; this change was not sent — push again after Shein finishes review. Shein says: '.$reason;
            } else {
                $message = 'Shein rejected the edit: '.$reason;
            }
        }

        return ['success' => $success, 'message' => $message];
    }

    private const SHEIN_PUSH_BATCH_TTL_SECONDS = 120;

    /** Long enough to cover the remaining parts of one push, short enough not to block a later retry. */
    private const SHEIN_REVIEW_LOCK_TTL_SECONDS = 60;

    /**
     * Only a pending review locks the SPU; rejected reviews and validation errors also mention
     * "审核" / "cannot be published" and must surface Shein's own reason instead.
     */
    private static function sheinEditUnderReview(string $message): bool
    {
        $m = mb_strtolower($message);
        if (self::sheinEditRejectedInReview($message)) {
            return false;
        }

        return str_contains($m, 'under review')
            || str_contains($m, 'in review')
            || str_contains($m, 'being reviewed')
            || str_contains($m, 'reviewing')
            || str_contains($m, 'pending review')
            || str_contains($m, 'auditing')
            || str_contains($m, '审核中')
            || str_contains($m, '待审核')
            || str_contains($m, '审核流程');
    }

    private static function sheinEditRejectedInReview(string $message): bool
    {
        $m = mb_strtolower($message);

        return str_contains($m, '审核不通过')
            || str_contains($m, '审核失败')
            || str_contains($m, '驳回')
            || str_contains($m, 'review failed')
            || str_contains($m, 'failed review')
            || str_contains($m, 'audit failed')
            || str_contains($m, 'rejected');
    }

    private static function sheinRawReason(string $message): string
    {
        $reason = trim((string) preg_replace('/^Shein did not (create the product|accept the edit):\s*/i', '', $message));

        return mb_strlen($reason) > 600 ? mb_substr($reason, 0, 600).'…' : ($reason !== '' ? $reason : 'no reason given');
    }

    /**
     * True when every requested part is already present, with the same value, in the edit
     * that was just submitted for this SKU.
     *
     * @param  array<string, mixed>  $changes
     * @param  array<string, mixed>  $sent
     */
    private static function sheinChangesCovered(array $changes, array $sent): bool
    {
        if ($changes === []) {
            return false;
        }
        foreach ($changes as $part => $value) {
            if (! array_key_exists($part, $sent)) {
                return false;
            }
            if (self::sheinComparableValue((string) $part, $value) !== self::sheinComparableValue((string) $part, $sent[$part])) {
                return false;
            }
        }

        return true;
    }

    private static function sheinComparableValue(string $part, mixed $value): string
    {
        if (is_array($value)) {
            $lines = array_values(array_filter(array_map(static fn ($v) => trim((string) $v), $value), static fn ($v) => $v !== ''));

            return mb_strtolower(implode("\n", $lines));
        }
        $text = (string) $value;
        if ($part === 'description') {
            $text = \App\Services\MarketplaceManager\SheinListingPublishService::sheinDescriptionText($text);
        }

        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text) ?? $text));
    }

    /**
     * Bullets / description this push just saved to Product Master (Listing Manager saves
     * before it pushes). Shein stores both in one text field and locks the SPU after an
     * edit, so the first edit of a push carries them together.
     *
     * @return array{bullets?: list<string>, description?: string}
     */
    private function freshMasterContentForPush(string ...$skus): array
    {
        try {
            if (! Schema::hasTable('product_master') || ! Schema::hasColumn('product_master', 'updated_at')) {
                return [];
            }
            $descColumns = array_values(array_filter(
                ['description_html', 'product_description', 'description_1500'],
                static fn ($c) => Schema::hasColumn('product_master', $c)
            ));
            $bulletColumns = array_values(array_filter(
                ['bullet1', 'bullet2', 'bullet3', 'bullet4', 'bullet5'],
                static fn ($c) => Schema::hasColumn('product_master', $c)
            ));
            if ($descColumns === [] && $bulletColumns === []) {
                return [];
            }
            foreach (array_unique(array_filter(array_map('trim', $skus))) as $sku) {
                $row = DB::table('product_master')
                    ->whereRaw('LOWER(TRIM(sku)) = ?', [mb_strtolower($sku)])
                    ->first(array_merge($descColumns, $bulletColumns, ['updated_at']));
                if (! $row || empty($row->updated_at)) {
                    continue;
                }
                if (Carbon::parse($row->updated_at)->lt(now()->subSeconds(self::SHEIN_PUSH_BATCH_TTL_SECONDS))) {
                    return [];
                }
                $out = [];
                foreach ($descColumns as $col) {
                    $html = trim((string) ($row->{$col} ?? ''));
                    if ($html !== '') {
                        $out['description'] = $html;
                        break;
                    }
                }
                $bullets = [];
                foreach ($bulletColumns as $col) {
                    $line = trim((string) ($row->{$col} ?? ''));
                    if ($line !== '') {
                        $bullets[] = $line;
                    }
                }
                if ($bullets !== []) {
                    $out['bullets'] = $bullets;
                }

                return $out;
            }
        } catch (\Throwable $e) {
            Log::debug('Shein fresh master content lookup failed', ['error' => $e->getMessage()]);
        }

        return [];
    }

    /**
     * @param  array<string, mixed>|null  $json
     */
    private function sheinResponseIndicatesSuccess(?array $json): bool
    {
        if ($json === null) {
            return false;
        }

        $code = $json['code'] ?? $json['errorCode'] ?? $json['status'] ?? null;

        if (isset($json['info']) && is_array($json['info'])) {
            $info = $json['info'];
            if (array_key_exists('code', $info)) {
                $code = $info['code'];
            }
        }

        if ($code === 0 || $code === 200 || $code === '0' || $code === '200') {
            return true;
        }

        if (! empty($json['success']) || (! empty($json['info']['success']))) {
            return true;
        }

        return false;
    }

    /**
     * @param  array<string, mixed>|null  $json
     */
    private function sheinExtractErrorMessage(?array $json): string
    {
        if ($json === null) {
            return 'Invalid or empty JSON response.';
        }

        $parts = [];
        foreach (['message', 'msg', 'errorMsg', 'sub_msg'] as $k) {
            if (! empty($json[$k])) {
                $parts[] = (string) $json[$k];
            }
        }
        if (isset($json['info']) && is_array($json['info'])) {
            foreach (['message', 'msg'] as $k) {
                if (! empty($json['info'][$k])) {
                    $parts[] = (string) $json['info'][$k];
                }
            }
        }

        return $parts !== [] ? implode(' — ', $parts) : json_encode($json);
    }

    public function metricsTableExists(): bool
    {
        try {
            return Schema::hasTable('shein_metrics');
        } catch (\Throwable $e) {
            Log::warning('shein_metrics table check failed', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Persist one getStock()/full-detail row into shein_metrics.
     * Renames old hash sellerSku rows to the resolved match SKU and keys by shein_sku_code.
     *
     * @param  array<string, mixed>  $item
     */
    public function persistSheinMetricRow(array $item): ?SheinMetric
    {
        if (! $this->metricsTableExists()) {
            return null;
        }

        $resolvedSku = trim((string) ($item['sku'] ?? ''));
        if ($resolvedSku === '') {
            Log::warning('Missing SKU in Shein inventory data', $item);

            return null;
        }

        $sheinCode = trim((string) ($item['shein_sku_code'] ?? ''));
        $sellerSkuRaw = trim((string) ($item['seller_sku'] ?? ''));
        $productNumber = trim((string) ($item['product_number'] ?? ''));
        $skuSource = (string) ($item['sku_source'] ?? '');

        $incomingPrice = isset($item['price']) && is_numeric($item['price']) ? (float) $item['price'] : null;
        $metricData = [
            'sku' => $resolvedSku,
            'inventory' => (int) ($item['quantity'] ?? $item['inventory'] ?? 0),
            'price' => ChannelLivePriceSync::preferIncoming(
                'shein',
                $resolvedSku,
                $incomingPrice,
                $this->sheinPushedLookup()
            ),
            'retail_price' => $item['retail_price'] ?? null,
            'views' => $item['views'] ?? 0,
            'rating' => $item['rating'] ?? null,
            'review_count' => $item['review_count'] ?? 0,
            'last_synced_at' => now(),
        ];

        if (Schema::hasColumn('shein_metrics', 'shein_sku_code') && $sheinCode !== '') {
            $metricData['shein_sku_code'] = $sheinCode;
        }
        if (Schema::hasColumn('shein_metrics', 'sku_source') && $skuSource !== '') {
            $metricData['sku_source'] = $skuSource;
        }
        foreach (['raw_data', 'product_name', 'spu_name', 'status', 'description', 'image_url', 'category'] as $key) {
            if (array_key_exists($key, $item)) {
                $metricData[$key] = $item[$key];
            }
        }

        try {
            $metric = $this->findExistingSheinMetricForPersist($sheinCode, $sellerSkuRaw, $resolvedSku);

            if ($metric) {
                $oldSku = (string) $metric->sku;
                // Avoid unique(sku) collisions when another row already owns the resolved SKU.
                if ($oldSku !== $resolvedSku) {
                    $conflict = SheinMetric::query()
                        ->where('sku', $resolvedSku)
                        ->where('id', '!=', $metric->id)
                        ->first();
                    if ($conflict) {
                        $conflictCode = trim((string) ($conflict->shein_sku_code ?? data_get($conflict->raw_data, 'skuCode', '')));
                        if ($sheinCode !== '' && $conflictCode === $sheinCode) {
                            $conflict->delete();
                        } elseif ($sheinCode !== '') {
                            $metricData['sku'] = $resolvedSku.' ['.$sheinCode.']';
                        }
                    }
                }

                $metric->fill($metricData);
                $metric->save();
            } else {
                try {
                    $metric = SheinMetric::updateOrCreate(
                        $sheinCode !== '' && Schema::hasColumn('shein_metrics', 'shein_sku_code')
                            ? ['shein_sku_code' => $sheinCode]
                            : ['sku' => $resolvedSku],
                        $metricData
                    );
                } catch (\Throwable $e) {
                    // Fallback if unique(sku) still conflicts.
                    if ($sheinCode !== '') {
                        $metricData['sku'] = $resolvedSku.' ['.$sheinCode.']';
                        $metric = SheinMetric::updateOrCreate(
                            Schema::hasColumn('shein_metrics', 'shein_sku_code')
                                ? ['shein_sku_code' => $sheinCode]
                                : ['sku' => $metricData['sku']],
                            $metricData
                        );
                    } else {
                        throw $e;
                    }
                }
            }

            // Remove stale hash rows for this listing after rename/create.
            $staleSkus = array_values(array_unique(array_filter([
                $sellerSkuRaw !== $metric->sku ? $sellerSkuRaw : null,
                $productNumber !== '' && $productNumber !== $metric->sku && $this->isUsableSheinSellerSku($productNumber) === false
                    ? $productNumber
                    : null,
            ])));
            if ($staleSkus !== []) {
                $q = SheinMetric::query()
                    ->whereIn('sku', $staleSkus)
                    ->where('id', '!=', $metric->id);
                if ($sheinCode !== '') {
                    $q->where(function ($inner) use ($sheinCode) {
                        $inner->where('shein_sku_code', $sheinCode)
                            ->orWhere('raw_data->skuCode', $sheinCode)
                            ->orWhereNull('shein_sku_code');
                    });
                }
                $q->delete();
            }

            // Keep shein_pricing_prices in sync when hash SKUs are remapped.
            $this->remapSheinPricingSku($sellerSkuRaw, (string) $metric->sku, $item);

            return $metric->fresh() ?? $metric;
        } catch (\Throwable $e) {
            Log::error('Shein persistSheinMetricRow failed', [
                'sku' => $resolvedSku,
                'shein_sku_code' => $sheinCode,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Find an existing metrics row for a Shein listing (prefer shein skuCode, then hash sellerSku).
     */
    private function findExistingSheinMetricForPersist(string $sheinCode, string $sellerSkuRaw, string $resolvedSku): ?SheinMetric
    {
        if ($sheinCode !== '' && Schema::hasColumn('shein_metrics', 'shein_sku_code')) {
            $byCode = SheinMetric::query()->where('shein_sku_code', $sheinCode)->first();
            if ($byCode) {
                return $byCode;
            }
        }

        if ($sheinCode !== '') {
            $byRaw = SheinMetric::query()->where('raw_data->skuCode', $sheinCode)->first();
            if ($byRaw) {
                return $byRaw;
            }
        }

        if ($sellerSkuRaw !== '' && $sellerSkuRaw !== $resolvedSku) {
            $bySeller = SheinMetric::query()->where('sku', $sellerSkuRaw)->first();
            if ($bySeller) {
                return $bySeller;
            }
        }

        return SheinMetric::query()->where('sku', $resolvedSku)->first();
    }

    /**
     * When a hash sellerSku is resolved, rewrite shein_pricing_prices.sku to the match SKU.
     *
     * @param  array<string, mixed>  $item
     */
    private function remapSheinPricingSku(string $fromSku, string $toSku, array $item): void
    {
        if ($fromSku === '' || $toSku === '' || $fromSku === $toSku) {
            return;
        }
        // Only remap unusable hash sellerSku → readable match SKU
        if ($this->isUsableSheinSellerSku($fromSku) || ! $this->isUsableSheinSellerSku($toSku)) {
            return;
        }

        try {
            if (! Schema::hasTable('shein_pricing_prices')) {
                return;
            }

            $from = \App\Models\SheinPricingPrice::query()->where('sku', $fromSku)->first();
            if (! $from) {
                return;
            }

            $to = \App\Models\SheinPricingPrice::query()->where('sku', $toSku)->first();
            if ($to) {
                $to->update([
                    'price' => $item['retail_price'] ?? $item['price'] ?? $to->price,
                    'special_offer_price' => $item['price'] ?? $to->special_offer_price,
                    'shein_stock' => $item['quantity'] ?? $to->shein_stock,
                ]);
                $from->delete();
            } else {
                $from->update(['sku' => $toSku]);
            }
        } catch (\Throwable $e) {
            Log::warning('Shein pricing SKU remap failed', [
                'from' => $fromSku,
                'to' => $toSku,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @return \App\Models\SheinMetric|null
     */
    private function safeSheinMetricFindBySku(string $sku)
    {
        if (! $this->metricsTableExists()) {
            return null;
        }

        try {
            return SheinMetric::query()->where('sku', $sku)->first();
        } catch (\Throwable $e) {
            Log::warning('SheinMetric find failed (table or connection issue)', [
                'sku' => $sku,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Resolve seller SKU for Shein API from metrics (SKU or spu_name / alternate keys).
     */
    private function resolveSheinSellerSku(string $identifier): string
    {
        $id = trim($identifier);
        if ($id === '' || ! $this->metricsTableExists()) {
            return $id;
        }

        try {
            $m = SheinMetric::query()
                ->where('sku', $id)
                ->orWhere('sku', strtoupper($id))
                ->orWhere('sku', strtolower($id))
                ->first();
            if (! $m && Schema::hasColumn('shein_metrics', 'spu_name')) {
                $m = SheinMetric::query()->where('spu_name', $id)->first();
            }

            return ($m && $m->sku) ? trim((string) $m->sku) : $id;
        } catch (\Throwable $e) {
            return $id;
        }
    }

    private function safeSheinMetricUpdateTitle(string $sku, string $normalizedTitle): void
    {
        if (! $this->metricsTableExists()) {
            Log::info('Shein updateTitle: shein_metrics missing; API update succeeded but local row not updated.');

            return;
        }

        try {
            SheinMetric::query()->where('sku', $sku)->update([
                'product_name' => $normalizedTitle,
                'last_synced_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Shein updateTitle: could not update shein_metrics (non-fatal)', [
                'sku' => $sku,
                'error' => $e->getMessage(),
            ]);
        }
    }

    function generateSheinSignature($path, $timestamp, $randomKey)
    {
        $openKeyId = config('services.shein.open_key_id');
        $secretKey = config('services.shein.secret_key');

        $value = $openKeyId . "&" . $timestamp . "&" . $path;

        $key = $secretKey . $randomKey;

        $hmacResult = hash_hmac('sha256', $value, $key, false); // false means return hexadecimal

        $base64Signature = base64_encode($hmacResult);

        $finalSignature = $randomKey . $base64Signature;

        return $finalSignature;
    }

    /**
     * Signed headers for SHEIN Open Platform (includes x-lt-randomKey required by auth policy).
     *
     * @return array<string, string>
     */
    protected function buildSheinAuthHeaders(string $endpoint): array
    {
        $timestamp = (int) round(microtime(true) * 1000);
        $random = Str::random(5);
        $signature = $this->generateSheinSignature($endpoint, $timestamp, $random);

        return [
            'Language' => $this->sheinLanguageHeader(),
            'x-lt-openKeyId' => (string) config('services.shein.open_key_id'),
            'x-lt-timestamp' => (string) $timestamp,
            'x-lt-signature' => $signature,
            'Content-Type' => 'application/json',
        ];
    }

    /**
     * Shein Open API Language header. `en-us` is rejected (language not exist).
     */
    protected function sheinLanguageHeader(): string
    {
        $configured = strtolower(trim((string) config('services.shein.language', '')));
        if ($configured !== '') {
            return $configured === 'en-us' ? 'en' : $configured;
        }

        $site = strtolower(trim((string) config('services.shein.sub_site', 'shein-us')));

        return match ($site) {
            'shein-br' => 'pt-br',
            'shein-mx', 'shein-es' => 'es',
            'shein-de' => 'de',
            'shein-fr' => 'fr',
            'shein-th' => 'th',
            'shein-cn' => 'zh-cn',
            default => 'en',
        };
    }


    /**
     * Fetch product by SPU name
     */
    public function fetchBySpu(string $spuName)
    {
        $endpoint = "/open-api/openapi-business-backend/product/full-detail";
        $timestamp = round(microtime(true) * 1000);
        $random = Str::random(5);
        $signature = $this->generateSheinSignature($endpoint, $timestamp, $random);
        $url = $this->baseUrl . $endpoint;

        $payload = [
            "skuCodes" => [$spuName]
        ];

        $response = Http::withoutVerifying()->withHeaders([
            "Language" => $this->sheinLanguageHeader(),
            "x-lt-openKeyId" => config('services.shein.open_key_id'),
            "x-lt-timestamp" => $timestamp,
            "x-lt-signature" => $signature,
            "Content-Type" => "application/json",
        ])->post($url, $payload);

        if (!$response->successful()) {
            Log::error("Shein API Error: " . $response->body());
            throw new \Exception("Shein API Error: " . $response->body());
        }

        $data = $response->json();
        return $data["info"] ?? [];
    }

    public function listAllProducts()
    {
        $this->lastMetricCreated = 0;
        $this->lastMetricUpdated = 0;

        $endpoint = '/open-api/openapi-business-backend/product/query';
        $pageSize = 400;
        $allProducts = [];
        $seenProducts = [];

        // Loop max 1000 pages (safe upper bound)
        for ($pageNum = 1; $pageNum <= 1000; $pageNum++) {

            $timestamp = round(microtime(true) * 1000);
            $random    = Str::random(5);
            $signature = $this->generateSheinSignature($endpoint, $timestamp, $random);

            $url = $this->baseUrl . $endpoint;

            $payload = [
                "pageNum"         => $pageNum,
                "pageSize"        => $pageSize,
                "insertTimeEnd"   => "",
                "insertTimeStart" => "",
                "updateTimeEnd"   => "",
                "updateTimeStart" => "",
            ];
            $request= Http::withoutVerifying()->withHeaders([
                "Language"       => $this->sheinLanguageHeader(),
                "x-lt-openKeyId" => config('services.shein.open_key_id'),
                "x-lt-timestamp" => $timestamp,
                "x-lt-signature" => $signature,
                "Content-Type"   => "application/json",
            ]);
            if (config('filesystems.default') === 'local') {$request = $request->withoutVerifying();}
            $response =$request->post($url, $payload);

            if (!$response->successful()) {
                throw new \Exception("Shein API Error: " . $response->body());
            }

            $data = $response->json();
            $products = $data["info"]["data"] ?? [];
            // dd($products);
            // If no products returned → stop looping
            if (empty($products)) {
                break;
            }

            // Shein can answer a page past the end with the last page again (never an empty one). Without this check the loop
            // ran all 1000 pages over the same products, the sync timed out and nothing reached shein_metrics.
            $fresh = [];
            foreach ($products as $p) {
                $key = is_array($p) ? strtoupper(trim((string) ($p['skcName'] ?? ''))) : '';
                if ($key === '' && is_array($p)) {
                    $key = strtoupper(trim((string) ((array) ($p['skuCodeList'] ?? []))[0] ?? ''));
                }
                if ($key === '') {
                    $fresh[] = $p;
                } elseif (! isset($seenProducts[$key])) {
                    $seenProducts[$key] = true;
                    $fresh[] = $p;
                }
            }
            if ($fresh === []) {
                break;
            }

            $allProducts = array_merge($allProducts, $fresh);
        }
        
        // Flatten every skuCode from every row (do not keep only skuCodeList[0]).
        $sheinSkuCodes = [];
        foreach ($allProducts as $item) {
            foreach (($item['skuCodeList'] ?? []) as $code) {
                $code = trim((string) $code);
                if ($code !== '') {
                    $sheinSkuCodes[] = $code;
                }
            }
        }
        $sheinSkuCodes = array_values(array_unique($sheinSkuCodes));

        $result = $this->getStock($sheinSkuCodes);

        if (! $this->metricsTableExists()) {
            Log::warning('shein_metrics table missing; skipping DB persistence. Run migrations to create shein_metrics.');
        } else {
            try {
                foreach ($result as $item) {
                    $metric = $this->persistSheinMetricRow($item);
                    if (! $metric) {
                        continue;
                    }

                    if ($metric->wasRecentlyCreated) {
                        $this->lastMetricCreated++;
                    } else {
                        $this->lastMetricUpdated++;
                    }
                }
            } catch (\Throwable $e) {
                Log::error('Shein listAllProducts: shein_metrics persistence failed (API data still returned)', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        Log::info('Shein Data Sync Complete', [
            'total_items' => count($result),
            'created_records' => $this->lastMetricCreated,
            'updated_records' => $this->lastMetricUpdated,
        ]);

        return $result;
    }


    /**
     * True when a Shein seller-facing SKU can match Shopify / product_master
     * (non-empty and not an auto-generated 32-char hex id).
     */
    public function isUsableSheinSellerSku(?string $sku): bool
    {
        $sku = trim((string) $sku);
        if ($sku === '') {
            return false;
        }

        return ! (bool) preg_match('/^[a-f0-9]{32}$/i', $sku);
    }

    /**
     * Pull readable seller SKU from full-detail attributeLists (产品型号 / product model).
     * Many hash-SKU listings still store the real SKU here.
     *
     * @param  array<string, mixed>  $item
     */
    public function extractSheinModelSku(array $item): ?string
    {
        foreach (($item['attributeLists'] ?? []) as $attr) {
            if (! is_array($attr)) {
                continue;
            }

            $name = strtolower(trim((string) (
                $attr['attributeMulti']['attributeMulti']
                ?? $attr['attributeName']
                ?? ''
            )));

            // 产品型号 = product model number on Shein seller backend
            if ($name !== '产品型号' && ! str_contains($name, '型号') && ! str_contains($name, 'model')) {
                continue;
            }

            $value = $attr['attributeAdditionList'][0]['additionValue']
                ?? $attr['attributeValueMulti']['attributeValueMulti']
                ?? $attr['attributeValue']
                ?? null;

            $value = trim((string) $value);
            if ($value !== '' && $this->isUsableSheinSellerSku($value)) {
                return $value;
            }
        }

        return null;
    }

    /**
     * Resolve the SKU used to match Shopify from a product/full-detail row.
     *
     * Prefer sellerSku; if empty/hex fall back to productNumber, then attributeLists 产品型号.
     *
     * @param  array<string, mixed>  $item
     * @return array{sku: ?string, source: string, usable: bool, seller_sku: string, product_number: string, model_sku: ?string, shein_sku_code: string}
     */
    public function resolveSheinMatchSku(array $item): array
    {
        $sellerSku = trim((string) ($item['sellerSku'] ?? ''));
        $productNumber = trim((string) ($item['productNumber'] ?? ''));
        $sheinSkuCode = trim((string) ($item['skuCode'] ?? ''));
        $modelSku = $this->extractSheinModelSku($item);

        if ($this->isUsableSheinSellerSku($sellerSku)) {
            return [
                'sku' => $sellerSku,
                'source' => 'sellerSku',
                'usable' => true,
                'seller_sku' => $sellerSku,
                'product_number' => $productNumber,
                'model_sku' => $modelSku,
                'shein_sku_code' => $sheinSkuCode,
            ];
        }

        if ($this->isUsableSheinSellerSku($productNumber)) {
            return [
                'sku' => $productNumber,
                'source' => 'productNumber',
                'usable' => true,
                'seller_sku' => $sellerSku,
                'product_number' => $productNumber,
                'model_sku' => $modelSku,
                'shein_sku_code' => $sheinSkuCode,
            ];
        }

        if ($modelSku !== null) {
            return [
                'sku' => $modelSku,
                'source' => 'attributeModel',
                'usable' => true,
                'seller_sku' => $sellerSku,
                'product_number' => $productNumber,
                'model_sku' => $modelSku,
                'shein_sku_code' => $sheinSkuCode,
            ];
        }

        // Last resort: keep whatever Shein stored (hash) so the row is not dropped.
        $fallback = $sellerSku !== '' ? $sellerSku : ($productNumber !== '' ? $productNumber : $sheinSkuCode);

        return [
            'sku' => $fallback !== '' ? $fallback : null,
            'source' => $fallback !== '' ? 'unmapped_hash' : 'missing',
            'usable' => false,
            'seller_sku' => $sellerSku,
            'product_number' => $productNumber,
            'model_sku' => $modelSku,
            'shein_sku_code' => $sheinSkuCode,
        ];
    }

    public function getStock(array $skuCodes)
    {
        $endpoint = '/open-api/openapi-business-backend/product/full-detail';
        $chunkSize = 100;
        $allStock = [];

        // Split SKU codes into chunks of 100
        $chunks = array_chunk(array_values(array_filter(array_map('strval', $skuCodes))), $chunkSize);

        foreach ($chunks as $chunk) {
            $timestamp = round(microtime(true) * 1000);
            $random = Str::random(5);
            $signature = $this->generateSheinSignature($endpoint, $timestamp, $random);
            $url = $this->baseUrl.$endpoint;

            $payload = [
                'skuCodes' => $chunk,
            ];

            $response = Http::withoutVerifying()->withHeaders([
                'Language' => $this->sheinLanguageHeader(),
                'x-lt-openKeyId' => config('services.shein.open_key_id'),
                'x-lt-timestamp' => $timestamp,
                'x-lt-signature' => $signature,
                'Content-Type' => 'application/json',
            ])->post($url, $payload);

            if (! $response->successful()) {
                Log::error('Shein API Error: '.$response->body());
                throw new \Exception('Shein API Error: '.$response->body());
            }

            $data = $response->json();

            if (isset($data['info']) && is_array($data['info'])) {
                foreach ($data['info'] as $item) {
                    if (! is_array($item)) {
                        continue;
                    }

                    $resolved = $this->resolveSheinMatchSku($item);
                    $matchSku = $resolved['sku'];
                    if ($matchSku === null || $matchSku === '') {
                        Log::warning('Shein getStock: no sellerSku/productNumber/skuCode on row', [
                            'item_keys' => array_keys($item),
                        ]);

                        continue;
                    }

                    $quantity = $item['goodsInventory']['inventoryQuantity'] ?? null;

                    // Extract price data from currentPrices array (actual API structure)
                    $price = null;
                    $retailPrice = null;
                    $costPrice = null;

                    if (isset($item['currentPrices']) && is_array($item['currentPrices']) && count($item['currentPrices']) > 0) {
                        $priceData = $item['currentPrices'][0];
                        $price = $priceData['salePrice'] ?? $priceData['specialPrice'] ?? null;
                        $retailPrice = $priceData['shopPrice'] ?? $priceData['suggestedRetailPrice'] ?? null;
                    }

                    // Extract views/visits data
                    $views = $item['viewCount'] ?? $item['visits'] ?? $item['pageViews'] ?? null;

                    // Extract rating data
                    $rating = $item['rating'] ?? $item['averageRating'] ?? $item['starRating'] ?? null;
                    $reviewCount = $item['reviewCount'] ?? $item['ratingCount'] ?? null;

                    // Extract additional product info (matching actual API structure)
                    $productName = $item['productName'] ?? null;
                    $spuName = $item['spuName'] ?? null;
                    $categoryName = $item['categoryName'] ?? null;
                    $description = $item['productDesc'] ?? null;

                    // Extract main image from imageList
                    $imageUrl = null;
                    if (isset($item['imageList']) && is_array($item['imageList'])) {
                        foreach ($item['imageList'] as $image) {
                            if (isset($image['imageType']) && $image['imageType'] === 'MAIN') {
                                $imageUrl = $image['imageUrl'] ?? null;
                                break;
                            }
                        }
                        // If no MAIN image, get first image
                        if (! $imageUrl && count($item['imageList']) > 0) {
                            $imageUrl = $item['imageList'][0]['imageUrl'] ?? null;
                        }
                    }

                    // Extract status from shelfDetails
                    $status = self::shelfStatusFromItem($item);

                    // Determine status from inventory if not set
                    if (! $status) {
                        if ($quantity === 0) {
                            $status = 'out_of_stock';
                        } elseif ($quantity > 0 && $quantity < 10) {
                            $status = 'low_stock';
                        } else {
                            $status = 'active';
                        }
                    }

                    $stockData = [
                        'sku' => $matchSku,
                        'sku_source' => $resolved['source'],
                        'sku_usable' => $resolved['usable'],
                        'seller_sku' => $resolved['seller_sku'],
                        'product_number' => $resolved['product_number'],
                        'model_sku' => $resolved['model_sku'],
                        'shein_sku_code' => $resolved['shein_sku_code'],
                        'quantity' => $quantity !== null ? (int) $quantity : 0,
                    ];

                    // Add price if available
                    if ($price !== null) {
                        $stockData['price'] = (float) $price;
                    }

                    if ($retailPrice !== null) {
                        $stockData['retail_price'] = (float) $retailPrice;
                    }

                    if ($costPrice !== null) {
                        $stockData['cost_price'] = (float) $costPrice;
                    }

                    // Add views if available
                    if ($views !== null) {
                        $stockData['views'] = (int) $views;
                    }

                    // Add rating if available
                    if ($rating !== null) {
                        $stockData['rating'] = (float) $rating;
                    }

                    if ($reviewCount !== null) {
                        $stockData['review_count'] = (int) $reviewCount;
                    }

                    // Add product info
                    if ($productName !== null) {
                        $stockData['product_name'] = $productName;
                    }

                    if ($spuName !== null) {
                        $stockData['spu_name'] = $spuName;
                    }

                    if ($status !== null) {
                        $stockData['status'] = $status;
                    }

                    if ($description !== null) {
                        $stockData['description'] = $description;
                    }

                    if ($imageUrl !== null) {
                        $stockData['image_url'] = $imageUrl;
                    }

                    if ($categoryName !== null) {
                        $stockData['category'] = $categoryName;
                    }

                    // Store raw API data
                    $stockData['raw_data'] = $item;

                    $allStock[] = $stockData;
                }
            }
        }

        Log::info('Shein Stock API - Chunks processed: '.count($chunks).', Products: '.count($allStock));

        return $allStock;
    }

    public function getStock1(array $spus)
{
    $endpoint = "/open-api/stock/stock-query";
    $chunkSize = 10;
    $allStock = [];

    // Split SPUs into chunks of 100
    $chunks = array_chunk($spus, $chunkSize);

    foreach ($chunks as $chunk) {
        $timestamp = round(microtime(true) * 1000);
        $random = Str::random(5);
        $signature = $this->generateSheinSignature($endpoint, $timestamp, $random);
        $url = $this->baseUrl . $endpoint;

        $payload = [
            "languageList" => ["en"],
            "skuCodeList" => [],       // must be empty
            "skcNameList" => [],       // must be empty
            "spuNameList" => $chunk,   // only this populated
            "warehouseType" => "3",    // required: 1, 2, or 3
        ];

        $response = Http::withoutVerifying()->withHeaders([
            "Language" => $this->sheinLanguageHeader(),
            "x-lt-openKeyId" => config('services.shein.open_key_id'),
            "x-lt-timestamp" => $timestamp,
            "x-lt-signature" => $signature,
            "Content-Type" => "application/json",
        ])->post($url, $payload);

        if (!$response->successful()) {
            throw new \Exception("Shein API Error: " . $response->body());
        }

        $data = $response->json();
        // dd($data['info']);
        if (isset($data["info"]["data"]) && is_array($data["info"]["data"])) {
            $allStock = array_merge($allStock, $data["info"]["data"]);
        }
    }

    return $allStock;
}

    /**
     * Fetch detailed product information by SKU
     * Includes: Price, Views, Rating, Inventory
     */
    /**
     * Why the last getProductDetails() call returned null: 'invalid_sku_code' (Shein no longer knows this skuCode:
     * listing removed / code replaced), 'rate_limited', or null (empty answer / no call yet).
     */
    public ?string $lastProductDetailsError = null;

    public function getProductDetails(string $sku)
    {
        $this->lastProductDetailsError = null;
        $endpoint = "/open-api/openapi-business-backend/product/full-detail";
        $timestamp = round(microtime(true) * 1000);
        $random = Str::random(5);
        $signature = $this->generateSheinSignature($endpoint, $timestamp, $random);
        $url = $this->baseUrl . $endpoint;

        $payload = [
            "skuCodes" => [$sku]
        ];

        $response = Http::withoutVerifying()->withHeaders([
            "Language" => $this->sheinLanguageHeader(),
            "x-lt-openKeyId" => config('services.shein.open_key_id'),
            "x-lt-timestamp" => $timestamp,
            "x-lt-signature" => $signature,
            "Content-Type" => "application/json",
        ])->post($url, $payload);

        if (!$response->successful()) {
            Log::error("Shein Product Details API Error for SKU: {$sku}", ['response' => $response->body()]);
            throw new \Exception("Shein API Error: " . $response->body());
        }

        $data = $response->json();

        if (isset($data["info"]) && is_array($data["info"]) && count($data["info"]) > 0) {
            $item = $data["info"][0];
            
            // Extract price from currentPrices array
            $price = null;
            $retailPrice = null;
            if (isset($item['currentPrices']) && is_array($item['currentPrices']) && count($item['currentPrices']) > 0) {
                $priceData = $item['currentPrices'][0];
                $price = $priceData['salePrice'] ?? $priceData['specialPrice'] ?? null;
                $retailPrice = $priceData['shopPrice'] ?? $priceData['suggestedRetailPrice'] ?? null;
            }
            
            // Extract main image from imageList
            $imageUrl = null;
            if (isset($item['imageList']) && is_array($item['imageList'])) {
                foreach ($item['imageList'] as $image) {
                    if (isset($image['imageType']) && $image['imageType'] === 'MAIN') {
                        $imageUrl = $image['imageUrl'] ?? null;
                        break;
                    }
                }
                if (!$imageUrl && count($item['imageList']) > 0) {
                    $imageUrl = $item['imageList'][0]['imageUrl'] ?? null;
                }
            }
            
            // Extract status from shelfDetails
            $status = self::shelfStatusFromItem($item);
            $quantity = $item['goodsInventory']['inventoryQuantity'] ?? 0;
            if (!$status) {
                $status = $quantity === 0 ? 'out_of_stock' : ($quantity < 10 ? 'low_stock' : 'active');
            }
            
            $resolved = $this->resolveSheinMatchSku($item);

            $productDetails = [
                'sku' => $resolved['sku'] ?? $sku,
                'sku_source' => $resolved['source'],
                'sku_usable' => $resolved['usable'],
                'seller_sku' => $resolved['seller_sku'],
                'product_number' => $resolved['product_number'],
                'model_sku' => $resolved['model_sku'],
                'shein_sku_code' => $resolved['shein_sku_code'],
                'product_name' => $item['productName'] ?? null,
                'spu_name' => $item['spuName'] ?? null,
                'quantity' => $quantity,
                'price' => $price,
                'retail_price' => $retailPrice,
                'cost_price' => null,
                'views' => $item['viewCount'] ?? $item['visits'] ?? $item['pageViews'] ?? 0,
                'rating' => $item['rating'] ?? $item['averageRating'] ?? $item['starRating'] ?? null,
                'review_count' => $item['reviewCount'] ?? $item['ratingCount'] ?? 0,
                'status' => $status,
                'description' => $item['productDesc'] ?? null,
                'image_url' => $imageUrl,
                'category' => $item['categoryName'] ?? null,
                'raw_data' => $item, // Store full response for debugging
            ];

            if ($this->metricsTableExists()) {
                try {
                    $this->persistSheinMetricRow($productDetails);
                } catch (\Throwable $e) {
                    Log::warning('Shein getProductDetails: could not save to shein_metrics', [
                        'sku' => $sku,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            Log::info('Shein Product Details Fetched', ['sku' => $sku, 'details' => $productDetails]);
            
            return $productDetails;
        }

        // Shein answers HTTP 200 with info=null for a skuCode it does not know ("无效的skuCode: [..]") and for rate limits.
        $answer = (string) ($data['msg'] ?? '').' '.(string) ($data['code'] ?? '');
        if (str_contains($answer, 'openapi00006') || stripos($answer, 'rate limit') !== false) {
            $this->lastProductDetailsError = 'rate_limited';
        } elseif (str_contains($answer, '无效的skuCode') || stripos($answer, 'invalid skucode') !== false) {
            $this->lastProductDetailsError = 'invalid_sku_code';
        }

        Log::warning('No product details found for SKU: ' . $sku, ['reason' => $this->lastProductDetailsError]);
        return null;
    }

    /**
     * 'active' when ANY shelf entry of the product is on shelf, 'inactive' when it has shelf entries and none is, null without
     * shelf data. (Only the first entry used to be read, so a product on shelf in one entry but not listed first showed as inactive.)
     *
     * @param  array<string, mixed>  $item
     */
    public static function shelfStatusFromItem(array $item): ?string
    {
        $shelves = $item['shelfDetails'] ?? null;
        if (! is_array($shelves) || $shelves === []) {
            return null;
        }
        foreach ($shelves as $shelf) {
            if (is_array($shelf) && filter_var($shelf['isOnShelf'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                return 'active';
            }
        }

        return 'inactive';
    }

    /**
     * Stale-listing check: read-only look at one Shein skuCode (product/full-detail). Unlike getProductDetails()
     * it never writes shein_metrics.
     *
     * live = Shein returned the product; off_shelf = it returned it and every shelf entry says isOnShelf false;
     * gone = HTTP 200 with no product and the "invalid skuCode" answer; error = anything else
     * (transport, HTTP error, rate limit, unreadable answer, a different skuCode in the answer).
     *
     * @return array{state: string, message: string, rate_limited: bool}
     */
    public function getSkuCodeState(string $skuCode): array
    {
        $skuCode = trim($skuCode);
        $error = static fn (string $message, bool $rateLimited = false): array => ['state' => 'error', 'message' => $message, 'rate_limited' => $rateLimited];
        if ($skuCode === '') {
            return $error('skuCode is required.');
        }
        if (! $this->isConfigured()) {
            return $error('Shein API credentials are not configured.');
        }

        $endpoint = '/open-api/openapi-business-backend/product/full-detail';
        try {
            $response = Http::withoutVerifying()
                ->timeout(60)
                ->withHeaders($this->buildSheinAuthHeaders($endpoint))
                ->asJson()
                ->post($this->baseUrl.$endpoint, ['skuCodes' => [$skuCode]]);
        } catch (\Throwable $e) {
            return $error($e->getMessage());
        }

        if (! $response->successful()) {
            return $error('HTTP '.$response->status().'.', $response->status() === 429);
        }
        $json = $response->json();
        if (! is_array($json)) {
            return $error('Unreadable answer.');
        }

        $answer = (string) ($json['msg'] ?? '').' '.(string) ($json['code'] ?? '');
        $info = $json['info'] ?? null;
        if (is_array($info) && $info !== []) {
            if (! array_is_list($info)) {
                return $error('Unexpected product list shape.');
            }
            $item = null;
            foreach ($info as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $code = trim((string) ($row['skuCode'] ?? ''));
                if (strcasecmp($code, $skuCode) === 0 || ($code === '' && count($info) === 1)) {
                    $item = $row;
                    break;
                }
            }
            if ($item === null) {
                return $error('Answer does not contain skuCode '.$skuCode.'.');
            }

            $shelves = $item['shelfDetails'] ?? null;
            if (is_array($shelves) && $shelves !== []) {
                $offShelf = 0;
                foreach ($shelves as $shelf) {
                    $flag = is_array($shelf) && array_key_exists('isOnShelf', $shelf)
                        ? filter_var($shelf['isOnShelf'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
                        : null;
                    if ($flag === false) {
                        $offShelf++;
                    }
                }
                if ($offShelf === count($shelves)) {
                    return ['state' => 'off_shelf', 'message' => 'Shein lists the product as off shelf.', 'rate_limited' => false];
                }
            }

            return ['state' => 'live', 'message' => 'Shein returned the product.', 'rate_limited' => false];
        }

        if (str_contains($answer, 'openapi00006') || stripos($answer, 'rate limit') !== false) {
            return $error('Shein rate limit.', true);
        }
        if (self::isDeadSkuCodeMessage($answer)) {
            return ['state' => 'gone', 'message' => 'Shein says the skuCode is invalid.', 'rate_limited' => false];
        }

        return $error('No product and no invalid-skuCode answer ('.mb_substr(trim($answer), 0, 120).').');
    }

    /**
     * Read-only diagnostics (artisan shein:probe-images --spec): one signed POST, any endpoint.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function probePost(string $endpoint, array $payload): array
    {
        return $this->sheinApiPost($endpoint, $payload);
    }

    /**
     * POST signed JSON to Shein Open API.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function sheinApiPost(string $endpoint, array $payload): array
    {
        $url = $this->baseUrl.$endpoint;
        // Empty body → JSON object {} (needed by express-channel); else send array as JSON.
        $body = $payload === [] ? new \stdClass : $payload;
        $response = Http::withoutVerifying()
            ->timeout(60)
            ->withHeaders($this->buildSheinAuthHeaders($endpoint))
            ->asJson()
            ->post($url, $body);

        $json = is_array($response->json()) ? $response->json() : null;
        if (! $response->successful()) {
            throw new \RuntimeException('Shein API HTTP '.$response->status().': '.mb_substr($response->body(), 0, 500));
        }
        if (! is_array($json)) {
            throw new \RuntimeException('Shein API invalid JSON: '.mb_substr($response->body(), 0, 500));
        }

        $code = $json['code'] ?? $json['Code'] ?? null;
        if (! ($code === 0 || $code === '0' || $code === 200 || $code === '200')) {
            throw new \RuntimeException('Shein API error: '.($json['msg'] ?? $json['Msg'] ?? $json['message'] ?? json_encode($json)));
        }

        return $json;
    }

    /** Shein Open API order timestamps are UTC+8 (Asia/Shanghai). */
    public const API_TIMEZONE = 'Asia/Shanghai';

    /**
     * Naive Shein timestamps are China wall clock. Offset/Z strings keep their instant.
     * Stored/returned as Asia/Shanghai Y-m-d H:i:s so SOF can convert to Eastern.
     */
    public static function apiDateTimeString(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance(\DateTimeImmutable::createFromInterface($value))
                ->timezone(self::API_TIMEZONE)
                ->format('Y-m-d H:i:s');
        }

        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }

        try {
            $hasOffset = (bool) preg_match('/(?:[zZ]|[+-]\d{2}:?\d{2})$/', $raw);
            $dt = $hasOffset
                ? Carbon::parse($raw)
                : Carbon::parse($raw, self::API_TIMEZONE);

            return $dt->timezone(self::API_TIMEZONE)->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return $raw;
        }
    }

    /**
     * Convert a display-timezone window into naive Asia/Shanghai SQL bounds
     * matching shein_daily_data.order_processed_on storage.
     *
     * @return array{0: string, 1: string}
     */
    public static function shanghaiSqlBounds(Carbon $start, Carbon $end): array
    {
        return [
            $start->copy()->timezone(self::API_TIMEZONE)->format('Y-m-d H:i:s'),
            $end->copy()->timezone(self::API_TIMEZONE)->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * Pacific calendar date for a stored Shein timestamp (Shanghai wall clock).
     */
    public static function pacificDateFromStored(mixed $stored): ?string
    {
        $raw = $stored instanceof \DateTimeInterface
            ? $stored->format('Y-m-d H:i:s')
            : trim((string) $stored);
        if ($raw === '') {
            return null;
        }

        try {
            return Carbon::parse($raw, self::API_TIMEZONE)
                ->timezone('America/Los_Angeles')
                ->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Order list — POST /open-api/order/order-list
     * start/end must be within 48 hours (Shein limit). Timezone: Asia/Shanghai.
     *
     * @return array{count:int, orderList: array<int, array<string, mixed>>, raw: array<string, mixed>}
     */
    public function getOrderList(string $startTime, string $endTime, int $queryType = 1, int $page = 1, int $pageSize = 30): array
    {
        $endpoint = '/open-api/order/order-list';
        $pageSize = max(1, min(30, $pageSize));
        $json = $this->sheinApiPost($endpoint, [
            'queryType' => $queryType,
            'startTime' => $startTime,
            'endTime' => $endTime,
            'page' => max(1, $page),
            'pageSize' => $pageSize,
        ]);

        $info = is_array($json['info'] ?? null) ? $json['info'] : [];

        return [
            'count' => (int) ($info['count'] ?? 0),
            'orderList' => is_array($info['orderList'] ?? null) ? $info['orderList'] : [],
            'raw' => $json,
        ];
    }

    /**
     * Order detail — POST /open-api/order/order-detail (max 30 orderNos per call).
     *
     * @param  array<int, string>  $orderNos
     * @return array{orders: array<int, array<string, mixed>>, raw: array<string, mixed>}
     */
    public function getOrderDetails(array $orderNos): array
    {
        $orderNos = array_values(array_filter(array_map(static fn ($n) => trim((string) $n), $orderNos)));
        if ($orderNos === []) {
            return ['orders' => [], 'raw' => []];
        }

        $endpoint = '/open-api/order/order-detail';
        $all = [];
        $lastRaw = [];
        foreach (array_chunk($orderNos, 30) as $chunk) {
            $json = $this->sheinApiPost($endpoint, ['orderNoList' => $chunk]);
            $lastRaw = $json;
            $info = $json['info'] ?? [];
            if (isset($info[0]) && is_array($info[0])) {
                $all = array_merge($all, $info);
            } elseif (isset($info['orderList']) && is_array($info['orderList'])) {
                $all = array_merge($all, $info['orderList']);
            } elseif (is_array($info) && isset($info['orderNo'])) {
                $all[] = $info;
            }
        }

        return ['orders' => $all, 'raw' => $lastRaw];
    }

    /**
     * Export receive address — POST /open-api/order/export-address (one orderNo per call).
     * Order-detail alone often returns a partial/masked receiveMsg; this is the dedicated
     * address API (same role as AliExpress receiptinfo.get).
     *
     * handleType: 1 = export address only; 2 = export + move status 1→2 (new orders).
     *
     * @return array{success: bool, message?: string, data?: array<string, mixed>, raw?: array<string, mixed>}
     */
    public function getOrderAddress(string $orderNo, int $handleType = 1): array
    {
        $orderNo = trim($orderNo);
        if ($orderNo === '') {
            return ['success' => false, 'message' => 'Order number is required.'];
        }

        $handleType = $handleType === 2 ? 2 : 1;
        $endpoint = '/open-api/order/export-address';

        try {
            $json = $this->sheinApiPost($endpoint, [
                'orderNo' => $orderNo,
                'handleType' => $handleType,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Shein getOrderAddress failed', [
                'order_no' => $orderNo,
                'handle_type' => $handleType,
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'message' => $e->getMessage()];
        }

        $info = is_array($json['info'] ?? null) ? $json['info'] : [];
        $list = $info['receiveMsgList'] ?? [];
        if (! is_array($list)) {
            $list = [];
        }

        $receive = null;
        foreach ($list as $row) {
            if (! is_array($row)) {
                continue;
            }
            if (trim((string) ($row['orderNo'] ?? '')) === $orderNo || count($list) === 1) {
                $receive = $row;
                break;
            }
        }

        if ($receive === null) {
            return [
                'success' => false,
                'message' => 'Shein export-address returned no receiveMsgList entry.',
                'raw' => $json,
            ];
        }

        return [
            'success' => true,
            'data' => $receive,
            'raw' => $json,
        ];
    }

    /**
     * Fetch orders raw data from Shein API (list + detail).
     * Walks backward in <=47h windows (Shein 48h limit).
     *
     * @return array{
     *   success: bool,
     *   message: string,
     *   order_count: int,
     *   detail_count: int,
     *   windows: int,
     *   order_list: array<int, array<string, mixed>>,
     *   order_details: array<int, array<string, mixed>>,
     *   saved_path: ?string
     * }
     */
    public function fetchOrdersRaw(int $days = 2, int $queryType = 1, bool $includeDetails = true, bool $saveToStorage = true): array
    {
        $days = max(1, min(60, $days));
        $tz = new \DateTimeZone('Asia/Shanghai');
        $end = new \DateTimeImmutable('now', $tz);
        $overallStart = $end->modify('-'.$days.' days');

        $orderList = [];
        $seen = [];
        $windows = 0;

        // Walk forward from overallStart in ~47h chunks up to now
        $cursor = $overallStart;
        while ($cursor < $end) {
            $windows++;
            $windowEnd = $cursor->modify('+47 hours');
            if ($windowEnd > $end) {
                $windowEnd = $end;
            }

            $page = 1;
            do {
                $result = $this->getOrderList(
                    $cursor->format('Y-m-d H:i:s'),
                    $windowEnd->format('Y-m-d H:i:s'),
                    $queryType,
                    $page,
                    30
                );
                foreach ($result['orderList'] as $row) {
                    $no = (string) ($row['orderNo'] ?? '');
                    if ($no === '' || isset($seen[$no])) {
                        continue;
                    }
                    $seen[$no] = true;
                    $orderList[] = $row;
                }
                $fetched = count($result['orderList']);
                $page++;
            } while ($fetched >= 30 && $page <= 200);

            $cursor = $windowEnd;
        }

        $orderDetails = [];
        if ($includeDetails && $orderList !== []) {
            $nos = array_values(array_map(static fn ($r) => (string) ($r['orderNo'] ?? ''), $orderList));
            $nos = array_values(array_filter($nos));
            $details = $this->getOrderDetails($nos);
            $orderDetails = $details['orders'];
        }

        $payload = [
            'fetched_at' => now()->toIso8601String(),
            'days' => $days,
            'queryType' => $queryType,
            'order_list' => $orderList,
            'order_details' => $orderDetails,
        ];

        $savedPath = null;
        if ($saveToStorage) {
            $dir = storage_path('app/shein');
            if (! is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            $savedPath = $dir.'/orders_raw_'.now()->format('Ymd_His').'.json';
            file_put_contents($savedPath, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
            // Keep a stable latest pointer
            file_put_contents($dir.'/orders_raw_latest.json', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
            $savedPath = 'storage/app/shein/'.basename($savedPath);
        }

        Log::info('Shein orders raw fetched', [
            'order_count' => count($orderList),
            'detail_count' => count($orderDetails),
            'days' => $days,
        ]);

        return [
            'success' => true,
            'message' => 'Shein orders raw data fetched from API.',
            'order_count' => count($orderList),
            'detail_count' => count($orderDetails),
            'windows' => $windows,
            'order_list' => $orderList,
            'order_details' => $orderDetails,
            'saved_path' => $savedPath,
        ];
    }

    /**
     * Sync price / stock from Shein API into shein_pricing_prices (replaces sheet upload).
     *
     * @return array{success: bool, message: string, updated: int, skipped: int}
     */
    public function syncPricingPricesFromApi(): array
    {
        $products = $this->listAllProducts();

        return $this->syncPricingPricesFromApiUsingProducts($products);
    }

    /**
     * Sync orders from Shein API into shein_daily_data (L30) or shein_daily_data_l60.
     * Replaces Seller Hub sheet upload.
     *
     * @param  'l30'|'l60'  $target
     * @return array{success: bool, message: string, imported: int, order_count: int, days: int}
     */
    public function syncOrdersToDailyData(int $days = 30, string $target = 'l30'): array
    {
        $target = strtolower($target) === 'l60' ? 'l60' : 'l30';
        $days = $target === 'l60' ? max(1, min(60, $days ?: 60)) : max(1, min(30, $days ?: 30));

        $modelClass = $target === 'l60' ? SheinDailyDataL60::class : SheinDailyData::class;
        $table = (new $modelClass)->getTable();
        if (! Schema::hasTable($table)) {
            return [
                'success' => false,
                'message' => "{$table} table missing — run migrations.",
                'imported' => 0,
                'order_count' => 0,
                'days' => $days,
            ];
        }

        // Pull both new + updated orders so we don't miss modifications in-window.
        $rawNew = $this->fetchOrdersRaw($days, 1, true, true);
        $rawUpd = $this->fetchOrdersRaw($days, 2, true, false);
        $detailsByNo = [];
        foreach (array_merge($rawNew['order_details'] ?? [], $rawUpd['order_details'] ?? []) as $od) {
            $no = (string) ($od['orderNo'] ?? '');
            if ($no !== '') {
                $detailsByNo[$no] = $od;
            }
        }

        $rows = [];
        foreach ($detailsByNo as $order) {
            $mapped = $this->mapSheinApiOrderToDailyRows($order);
            foreach ($mapped as $row) {
                $rows[] = $row;
            }
        }

        DB::transaction(function () use ($modelClass, $rows) {
            $modelClass::query()->delete();
            foreach (array_chunk($rows, 200) as $chunk) {
                foreach ($chunk as $row) {
                    $modelClass::create($row);
                }
            }
        });

        return [
            'success' => true,
            'message' => 'Synced '.count($rows)." order line(s) from Shein API into {$table} ({$days}d).",
            'imported' => count($rows),
            'order_count' => count($detailsByNo),
            'days' => $days,
        ];
    }

    /**
     * Map one order-detail payload into shein_daily_data row(s) (one per goods line).
     *
     * @param  array<string, mixed>  $order
     * @return array<int, array<string, mixed>>
     */
    public function mapSheinApiOrderToDailyRows(array $order): array
    {
        $orderNo = trim((string) ($order['orderNo'] ?? ''));
        if ($orderNo === '') {
            return [];
        }

        $statusCode = $order['orderStatus'] ?? null;
        $statusMap = [
            1 => 'Pending',
            2 => 'To Be Shipped',
            3 => 'To Be Shipped by SHEIN',
            4 => 'Shipped',
            5 => 'Received',
            6 => 'Refund',
            7 => 'To Be Collected by SHEIN',
        ];
        $status = $statusMap[(int) $statusCode] ?? (string) ($statusCode ?? '');

        $orderTime = $order['orderTime'] ?? $order['paymentTime'] ?? null;
        $processedOn = self::apiDateTimeString($orderTime);

        $currency = (string) ($order['saleCurrency'] ?? $order['orderCurrency'] ?? 'USD');
        $goodsList = is_array($order['orderGoodsInfoList'] ?? null) ? $order['orderGoodsInfoList'] : [];
        if ($goodsList === []) {
            return [[
                'order_type' => (string) ($order['orderType'] ?? null),
                'order_number' => $orderNo,
                'order_status' => $status,
                'seller_sku' => null,
                'shein_sku' => null,
                'skc' => null,
                'product_name' => null,
                'product_price' => null,
                'estimated_merchandise_revenue' => null,
                'commission' => isset($order['totalCommission']) ? (float) $order['totalCommission'] : null,
                'quantity' => 1,
                'seller_currency' => $currency,
                'order_processed_on' => $processedOn,
            ]];
        }

        $out = [];
        foreach ($goodsList as $goods) {
            if (! is_array($goods)) {
                continue;
            }
            $sellerSku = $this->resolveOrderLineSku($goods);
            $price = isset($goods['sellerCurrencyPrice'])
                ? (float) $goods['sellerCurrencyPrice']
                : (isset($goods['orderCurrencyPrice']) ? (float) $goods['orderCurrencyPrice'] : 0.0);
            $qty = 1; // Shein goods lines are typically one unit each
            $out[] = [
                'order_type' => (string) ($order['orderType'] ?? null),
                'order_number' => $orderNo,
                'order_status' => $status,
                'seller_sku' => $sellerSku !== '' ? $sellerSku : null,
                'shein_sku' => trim((string) ($goods['skuCode'] ?? '')) ?: null,
                'skc' => trim((string) ($goods['skc'] ?? '')) ?: null,
                'item_id' => isset($goods['goodsId']) ? (string) $goods['goodsId'] : null,
                'product_name' => trim((string) ($goods['goodsTitle'] ?? '')) ?: null,
                'product_price' => $price,
                'estimated_merchandise_revenue' => $price * $qty,
                'commission' => isset($goods['commission']) ? (float) $goods['commission'] : null,
                'quantity' => $qty,
                'seller_currency' => (string) ($goods['saleCurrency'] ?? $currency),
                'order_processed_on' => $processedOn,
            ];
        }

        return $out;
    }

    /**
     * Seller SKU for a Shein order/listing line.
     *
     * Listing identity is skuCode → shein_metrics.shein_sku_code (or shein_metric.product_id).
     * Order sellerSku is used only when that listing row is missing — Shein often
     * keeps a leftover/copied sellerSku on the order while the live listing SKU is correct.
     *
     * @param  array<string, mixed>  $goods
     */
    public function resolveOrderLineSku(array $goods): string
    {
        $seller = trim((string) ($goods['sellerSku'] ?? $goods['SellerPartNumber'] ?? ''));
        $goodsSn = trim((string) ($goods['goodsSn'] ?? ''));
        $code = trim((string) ($goods['skuCode'] ?? $goods['SheinItemNumber'] ?? ''));

        $fromListing = $this->sellerSkuForSheinSkuCode($code);
        if ($fromListing !== '') {
            return $fromListing;
        }

        if ($this->isUsableSheinSellerSku($seller)) {
            return $seller;
        }
        if ($this->isUsableSheinSellerSku($goodsSn)) {
            return $goodsSn;
        }

        if ($code !== '') {
            return $code;
        }

        return $seller !== '' ? $seller : $goodsSn;
    }

    /**
     * Current seller SKU for a Shein platform skuCode, or '' if unmapped.
     */
    public function sellerSkuForSheinSkuCode(string $code): string
    {
        $code = trim($code);
        if ($code === '' || ! $this->isPlatformSkuCode($code)) {
            return '';
        }

        if ($this->metricsTableExists()) {
            try {
                $metric = SheinMetric::query()->where('shein_sku_code', $code)->first();
                if ($metric && $this->isUsableSheinSellerSku((string) $metric->sku)) {
                    return trim((string) $metric->sku);
                }
            } catch (\Throwable $e) {
                // ignore
            }
        }

        try {
            if (Schema::hasTable('shein_metric')) {
                $row = DB::table('shein_metric')
                    ->where('product_id', $code)
                    ->where('sku', '!=', '')
                    ->whereColumn('sku', '!=', 'product_id')
                    ->first(['sku']);
                if ($row && $this->isUsableSheinSellerSku((string) $row->sku)) {
                    return trim((string) $row->sku);
                }
            }
        } catch (\Throwable $e) {
            // ignore
        }

        return '';
    }

    /**
     * Sync all product data to database
     * Updates: Price, Views, Rating, Inventory (+ pricing prices table)
     */
    public function syncAllProductData(): array
    {
        Log::info('Starting Shein Product Data Sync...');

        try {
            $result = $this->listAllProducts();
            $tableOk = $this->metricsTableExists();
            $pricing = $this->syncPricingPricesFromApiUsingProducts($result);

            return [
                'success' => true,
                'total_products' => count($result),
                'message' => $tableOk
                    ? 'Shein product data synced successfully.'
                    : 'Shein API data fetched; shein_metrics table missing — run migrations to persist rows.',
                'db_persisted' => $tableOk,
                'db_created' => $this->lastMetricCreated,
                'db_updated' => $this->lastMetricUpdated,
                'pricing_updated' => $pricing['updated'] ?? 0,
            ];
        } catch (\Throwable $e) {
            Log::error('Shein Sync Failed: '.$e->getMessage());

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $products
     * @return array{success: bool, message: string, updated: int, skipped: int}
     */
    private function syncPricingPricesFromApiUsingProducts(array $products): array
    {
        if (! Schema::hasTable('shein_pricing_prices')) {
            return ['success' => false, 'message' => 'shein_pricing_prices missing', 'updated' => 0, 'skipped' => 0];
        }

        $updated = 0;
        $skipped = 0;
        foreach ($products as $item) {
            $sku = trim((string) ($item['sku'] ?? ''));
            if ($sku === '') {
                $skipped++;

                continue;
            }
            $sale = isset($item['price']) ? (float) $item['price'] : 0.0;
            $retail = isset($item['retail_price']) ? (float) $item['retail_price'] : 0.0;
            $stock = (int) ($item['quantity'] ?? 0);
            $listed = $retail > 0 ? $retail : $sale;
            SheinPricingPrice::updateOrCreate(
                ['sku' => $sku],
                [
                    'price' => ChannelLivePriceSync::preferIncoming(
                        'shein',
                        $sku,
                        $listed > 0 ? $listed : null,
                        $this->sheinPushedLookup()
                    ) ?? max(0, $listed),
                    'original_price' => max(0, $retail),
                    // The page's Sp. Price. The product list lags a pushed price, so keep the last pushed S PRC when the list
                    // disagrees (same rule as `price` above). Otherwise every sync reverted the price the catch-up had
                    // just read back and the SKU turned blue again.
                    'special_offer_price' => ChannelLivePriceSync::preferIncoming(
                        'shein',
                        $sku,
                        ($sale > 0 ? $sale : $retail) > 0 ? ($sale > 0 ? $sale : $retail) : null,
                        $this->sheinPushedLookup()
                    ) ?? max(0, $sale > 0 ? $sale : $retail),
                    'shein_stock' => max(0, $stock),
                ]
            );
            $updated++;
        }

        return [
            'success' => true,
            'message' => "Synced {$updated} SKU price/stock row(s) from Shein API.",
            'updated' => $updated,
            'skipped' => $skipped,
        ];
    }

    /**
     * Update product description / selling points via Shein product update API (full text, no truncation).
     *
     * @return array{success: bool, message: string}
     */
    public function updateBulletPoints(string $identifier, string $bulletPoints): array
    {
        $bulletPoints = trim($bulletPoints);
        if (trim($identifier) === '' || $bulletPoints === '') {
            return ['success' => false, 'message' => 'SKU (or spu) and bullet points are required.'];
        }

        $sku = $this->resolveSheinSellerSku($identifier);

        $openKeyId = config('services.shein.open_key_id');
        $secretKey = config('services.shein.secret_key');
        if (empty($openKeyId) || empty($secretKey)) {
            return ['success' => false, 'message' => 'Configure SHEIN_OPEN_KEY_ID and SHEIN_SECRET_KEY in .env.'];
        }

        $lines = array_values(array_filter(array_map(
            static fn ($line) => trim((string) $line),
            preg_split('/\r\n|\r|\n/', $bulletPoints) ?: []
        ), static fn ($line) => $line !== ''));

        $fresh = $this->freshMasterContentForPush($identifier, $sku);
        $changes = ['bullets' => $lines];
        if (isset($fresh['description'])) {
            $changes['description'] = $fresh['description'];
        }

        return $this->editListedProduct($sku, $changes);
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function updateProductDescription(string $identifier, string $description): array
    {
        $description = trim($description);
        if (trim($identifier) === '' || $description === '') {
            return ['success' => false, 'message' => 'SKU (or spu) and description are required.'];
        }
        $sku = $this->resolveSheinSellerSku($identifier);

        return $this->editListedProduct($sku, ['description' => $description]);
    }

    /**
     * @param  list<string>  $videos
     * @return array{success: bool, message: string, normalized_urls?: list<string>}
     */
    public function updateVideos(string $identifier, array $videos, string $mode = 'replace'): array
    {
        $videos = array_slice(array_values(array_unique(array_filter(array_map('trim', $videos), fn ($v) => $v !== ''))), 0, 5);
        if (trim($identifier) === '' || $videos === []) {
            return ['success' => false, 'message' => 'SKU (or spu) and at least one video URL are required.'];
        }

        foreach ($videos as $url) {
            if (! preg_match('#^https?://#i', $url)) {
                return ['success' => false, 'message' => 'Invalid video URL (must be http/https).'];
            }
        }

        $sku = $this->resolveSheinSellerSku($identifier);
        $openKeyId = config('services.shein.open_key_id');
        $secretKey = config('services.shein.secret_key');
        if (empty($openKeyId) || empty($secretKey)) {
            return ['success' => false, 'message' => 'Configure SHEIN_OPEN_KEY_ID and SHEIN_SECRET_KEY in .env.'];
        }

        $endpoint = (string) config('services.shein.product_update_path', '/open-api/openapi-business-backend/product/update');
        $url = $this->baseUrl.$endpoint;
        $timestamp = (int) round(microtime(true) * 1000);
        $random = Str::random(5);
        $signature = $this->generateSheinSignature($endpoint, $timestamp, $random);
        $metric = $this->safeSheinMetricFindBySku($sku);
        $productName = $metric && ! empty($metric->product_name) ? $metric->product_name : $sku;

        $payloadAttempts = [
            ['skuCode' => $sku, 'productName' => $productName, 'videoUrl' => $videos[0], 'productVideoUrl' => $videos[0]],
            ['skuCode' => $sku, 'productName' => $productName, 'videoList' => array_map(fn ($v) => ['videoUrl' => $v], $videos)],
        ];
        if ($metric && ! empty($metric->spu_name)) {
            foreach ($payloadAttempts as &$payload) {
                $payload['spuCode'] = $metric->spu_name;
            }
            unset($payload);
        }

        $lastMessage = 'Shein video update failed.';
        foreach ($payloadAttempts as $payload) {
            try {
                $response = Http::withoutVerifying()->timeout(60)->withHeaders([
                    'Language' => $this->sheinLanguageHeader(),
                    'x-lt-openKeyId' => $openKeyId,
                    'x-lt-timestamp' => (string) $timestamp,
                    'x-lt-signature' => $signature,
                    'Content-Type' => 'application/json',
                ])->post($url, $payload);

                $json = is_array($response->json()) ? $response->json() : null;
                if ($response->successful() && $this->sheinResponseIndicatesSuccess($json)) {
                    $this->saveVideoUrlsToMetricsRow('shein_metrics', $sku, $videos);

                    return ['success' => true, 'message' => 'Shein product video updated.', 'normalized_urls' => $videos];
                }
                $lastMessage = $this->sheinExtractErrorMessage($json) ?: ('HTTP '.$response->status());
            } catch (\Throwable $e) {
                $lastMessage = $e->getMessage();
            }
        }

        return ['success' => false, 'message' => $lastMessage];
    }

    /**
     * @param  list<string>  $images
     * @return array{success: bool, message: string, normalized_urls?: list<string>}
     */
    public function updateImages(string $identifier, array $images, string $mode = 'replace'): array
    {
        $images = array_slice(array_values(array_unique(array_filter(array_map('trim', $images), fn ($v) => $v !== ''))), 0, 12);
        if (trim($identifier) === '' || $images === []) {
            return ['success' => false, 'message' => 'SKU (or spu) and at least one image URL are required.'];
        }

        foreach ($images as $url) {
            if (! preg_match('#^https?://#i', $url)) {
                return ['success' => false, 'message' => 'Invalid image URL (must be http/https).'];
            }
        }

        $sku = $this->resolveSheinSellerSku($identifier);
        $openKeyId = config('services.shein.open_key_id');
        $secretKey = config('services.shein.secret_key');
        if (empty($openKeyId) || empty($secretKey)) {
            return ['success' => false, 'message' => 'Configure SHEIN_OPEN_KEY_ID and SHEIN_SECRET_KEY in .env.'];
        }

        $result = $this->editListedProduct($sku, ['images' => $images]);
        if (! empty($result['success'])) {
            $this->saveImageUrlsToMetricsRow('shein_metrics', $sku, $images);
            $result['normalized_urls'] = $images;
        }

        return $result;
    }

    /**
     * True when SHEIN open key + secret are present (same as MarketplaceApiConfigService::sheinConfigured).
     */
    public function isConfigured(): bool
    {
        $openKeyId = config('services.shein.open_key_id') ?: config('services.shein.app_id');
        $secretKey = config('services.shein.secret_key')
            ?: config('services.shein.app_secret')
            ?: config('services.shein.app_s');

        return trim((string) $openKeyId) !== '' && trim((string) $secretKey) !== '';
    }

    /**
     * Cheap connection probe — one page of product/query or stock for a known skuCode.
     *
     * @return array{success: bool, message: string, sample_count?: int}
     */
    public function testConnection(): array
    {
        if (! $this->isConfigured()) {
            return [
                'success' => false,
                'message' => 'Configure SHEIN_OPEN_KEY_ID and SHEIN_SECRET_KEY in .env.',
            ];
        }

        try {
            $skuCode = null;
            if ($this->metricsTableExists()) {
                $skuCode = SheinMetric::query()
                    ->whereNotNull('shein_sku_code')
                    ->where('shein_sku_code', '!=', '')
                    ->value('shein_sku_code');
            }

            if ($skuCode) {
                $stock = $this->getStock([(string) $skuCode]);

                return [
                    'success' => true,
                    'message' => 'Connected. Shein full-detail (stock) responded for 1 skuCode.',
                    'sample_count' => count($stock),
                ];
            }

            // No cached sku — hit product query page 1.
            $endpoint = '/open-api/openapi-business-backend/product/query';
            $timestamp = round(microtime(true) * 1000);
            $random = Str::random(5);
            $signature = $this->generateSheinSignature($endpoint, $timestamp, $random);
            $response = Http::withoutVerifying()
                ->timeout(45)
                ->withHeaders([
                    'Language' => $this->sheinLanguageHeader(),
                    'x-lt-openKeyId' => config('services.shein.open_key_id') ?: config('services.shein.app_id'),
                    'x-lt-timestamp' => (string) $timestamp,
                    'x-lt-signature' => $signature,
                    'Content-Type' => 'application/json',
                ])
                ->post($this->baseUrl.$endpoint, [
                    'pageNum' => 1,
                    'pageSize' => 1,
                    'insertTimeEnd' => '',
                    'insertTimeStart' => '',
                    'updateTimeEnd' => '',
                    'updateTimeStart' => '',
                ]);

            $json = is_array($response->json()) ? $response->json() : null;
            if ($response->successful() && $this->sheinResponseIndicatesSuccess($json)) {
                $count = count($json['info']['data'] ?? []);

                return [
                    'success' => true,
                    'message' => 'Connected. Shein product/query responded.',
                    'sample_count' => $count,
                ];
            }

            return [
                'success' => false,
                'message' => $this->sheinExtractErrorMessage($json) ?: ('HTTP '.$response->status()),
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Connection test failed: '.$e->getMessage()];
        }
    }

    /**
     * List seller warehouses (GET /open-api/msc/warehouse/list).
     *
     * @return list<array{warehouseCode: string, warehouseName: string, saleCountryList?: list<string>, default?: bool}>
     */
    public function listWarehouses(): array
    {
        $endpoint = '/open-api/msc/warehouse/list';

        try {
            $response = Http::withoutVerifying()
                ->timeout(45)
                ->withHeaders($this->buildSheinAuthHeaders($endpoint))
                ->get($this->baseUrl.$endpoint);

            $json = is_array($response->json()) ? $response->json() : null;
            if (! $response->successful() || ! $this->sheinResponseIndicatesSuccess($json)) {
                Log::warning('Shein listWarehouses failed', [
                    'status' => $response->status(),
                    'body' => substr((string) $response->body(), 0, 500),
                ]);

                return [];
            }

            $list = $json['info']['list'] ?? [];
            if (! is_array($list)) {
                return [];
            }

            $out = [];
            foreach ($list as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $code = trim((string) ($row['warehouseCode'] ?? ''));
                if ($code === '') {
                    continue;
                }
                $isDefault = false;
                foreach (($row['countrySiteDefaultList'] ?? []) as $site) {
                    if (is_array($site) && (int) ($site['defaultFlag'] ?? 0) === 1) {
                        $isDefault = true;
                        break;
                    }
                }
                $out[] = [
                    'warehouseCode' => $code,
                    'warehouseName' => (string) ($row['warehouseName'] ?? $code),
                    'saleCountryList' => is_array($row['saleCountryList'] ?? null) ? $row['saleCountryList'] : [],
                    'default' => $isDefault,
                    'raw' => $row,
                ];
            }

            return $out;
        } catch (\Throwable $e) {
            Log::error('Shein listWarehouses exception', ['error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * Resolve warehouse for inventory writes.
     * Prefers SHEIN_WAREHOUSE_CODE, then cached default, then API warehouse list (defaultFlag / first).
     */
    public function resolveWarehouseCode(bool $forceRefresh = false): ?string
    {
        $configured = trim((string) config('services.shein.warehouse_code', ''));
        if ($configured !== '') {
            return $configured;
        }

        $cacheKey = 'shein_default_warehouse_code_v1';
        if (! $forceRefresh) {
            try {
                $cached = Cache::get($cacheKey);
                if (is_string($cached) && trim($cached) !== '') {
                    return trim($cached);
                }
            } catch (\Throwable $e) {
                // ignore cache
            }
        }

        $warehouses = $this->listWarehouses();
        if ($warehouses === []) {
            return null;
        }

        $picked = null;
        foreach ($warehouses as $wh) {
            if (! empty($wh['default'])) {
                $picked = $wh['warehouseCode'];
                break;
            }
        }
        if ($picked === null) {
            $picked = $warehouses[0]['warehouseCode'] ?? null;
        }

        if (is_string($picked) && $picked !== '') {
            try {
                Cache::put($cacheKey, $picked, now()->addDay());
            } catch (\Throwable $e) {
                // ignore
            }

            return $picked;
        }

        return null;
    }

    /**
     * True when $code is a Shein platform skuCode (not the merchant seller SKU).
     * change-inventory rejects seller SKUs with 商品SKU不存在 / SKC并非当前供应商所属.
     */
    public function isPlatformSkuCode(string $code, string $sellerSku = ''): bool
    {
        $code = trim($code);
        if ($code === '' || preg_match('/\s/', $code)) {
            return false;
        }
        // A code Shein just refused as unknown / not ours (see updateItemInventoryBulk).
        if (isset($this->deadSkuCodes[strtoupper($code)])) {
            return false;
        }
        // SKC names (sh2411..., sw2611...: two letters and a long run of digits) are not skuCodes either. skuCodes start
        // with "I", so those are left alone.
        if (preg_match('/^(?!i)[a-z]{1,2}\d{10,}$/i', $code)) {
            return false;
        }
        $sellerSku = trim($sellerSku);
        if ($sellerSku !== '' && strcasecmp($code, $sellerSku) === 0) {
            return false;
        }
        // SPU names like q250810622131 are not inventory skuCodes.
        if (preg_match('/^[a-z]\d{10,}$/i', $code)) {
            return false;
        }

        return true;
    }

    /**
     * @return list<string>
     */
    /**
     * Hyphen / space / compact keys so "TABLA MIC BLK" finds "TABLA-MIC-BLK".
     *
     * @return list<string>
     */
    public static function skuAliasesForLookup(string $sku): array
    {
        $sku = trim($sku);
        if ($sku === '') {
            return [];
        }
        $keys = [$sku, strtoupper($sku)];
        $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
        if ($norm !== '') {
            $keys[] = $norm;
        }
        foreach ([
            str_replace(' ', '-', $sku),
            str_replace('-', ' ', $sku),
            preg_replace('/\s+/', '-', $sku) ?: '',
        ] as $alias) {
            $alias = trim((string) $alias);
            if ($alias !== '') {
                $keys[] = $alias;
                $keys[] = strtoupper($alias);
            }
        }

        return array_values(array_unique(array_filter($keys)));
    }

    protected function sellerSkuIndexKeys(string $sku): array
    {
        return self::skuAliasesForLookup($sku);
    }

    /**
     * Resolve Shein skuCode for a seller SKU (shein_metrics.shein_sku_code / shein_metric.product_id).
     * Never falls back to the seller SKU — Shein inventory API requires platform skuCode.
     */
    public function resolveSheinSkuCode(string $sellerSku): string
    {
        $sellerSku = trim($sellerSku);
        if ($sellerSku === '') {
            return '';
        }

        $hit = $this->resolvePlatformSkuCodesForSellerSkus([$sellerSku], [], false);
        $norm = ShopifySku::normalizeSkuForShopifyLookup($sellerSku);

        return (string) ($hit[$norm]['sku_code'] ?? $hit[$sellerSku]['sku_code'] ?? '');
    }

    /**
     * Map seller SKUs to Shein platform skuCodes (local metrics, then live SPU / full-detail lookup).
     *
     * @param  list<string>  $sellerSkus
     * @param  array<string, string>  $spuBySku  seller SKU => SPU name (from Seller Hub links)
     * @return array<string, array{sku_code: string, seller_sku: string, warehouse_code?: string}> keyed by normalized seller SKU
     */
    public function resolvePlatformSkuCodesForSellerSkus(array $sellerSkus, array $spuBySku = [], bool $liveLookup = true): array
    {
        $wanted = [];
        foreach ($sellerSkus as $sku) {
            $sku = trim((string) $sku);
            if ($sku === '') {
                continue;
            }
            foreach ($this->sellerSkuIndexKeys($sku) as $key) {
                $wanted[$key] = $sku;
            }
        }
        if ($wanted === []) {
            return [];
        }

        $out = [];
        $this->mergeLocalSheinSkuCodeHits($wanted, $out);

        $hints = SheinListingStatus::skuCodeHintsForSellerSkus($sellerSkus);
        foreach ($hints as $sku => $code) {
            $code = trim((string) $code);
            $sku = trim((string) $sku);
            if ($sku === '' || ! $this->isPlatformSkuCode($code, $sku)) {
                continue;
            }
            $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
            $slot = $norm !== '' ? $norm : $sku;
            if (! isset($out[$slot])) {
                $out[$slot] = [
                    'sku_code' => $code,
                    'seller_sku' => $sku,
                ];
            }
        }

        $missing = [];
        foreach ($sellerSkus as $sku) {
            $sku = trim((string) $sku);
            if ($sku === '') {
                continue;
            }
            $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
            if (($norm !== '' && isset($out[$norm])) || isset($out[$sku])) {
                continue;
            }
            $missing[$sku] = true;
        }
        if ($missing === [] || ! $liveLookup) {
            $this->persistResolvedSheinSkuCodes($out);

            return $out;
        }

        $missingSkus = array_keys($missing);
        $this->mergeStockHitsIntoSkuCodeMap($this->safeGetStock(array_values($missingSkus)), $wanted, $out);
        $this->resolveViaSkcNames($missingSkus, $out);

        $still = [];
        foreach ($missingSkus as $sku) {
            $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
            if (($norm !== '' && isset($out[$norm])) || isset($out[$sku])) {
                continue;
            }
            $still[$sku] = true;
        }
        if ($still === []) {
            $this->persistResolvedSheinSkuCodes($out);

            return $out;
        }

        $spus = [];
        $metricSpus = $this->spuNamesFromSheinMetrics(array_keys($still));
        foreach (array_keys($still) as $sku) {
            $spu = trim((string) ($spuBySku[$sku] ?? ''));
            if ($spu === '') {
                $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
                $spu = trim((string) ($spuBySku[$norm] ?? $metricSpus[$sku] ?? $metricSpus[$norm] ?? ''));
            }
            if ($spu === '') {
                $spu = trim((string) ($metricSpus[$sku] ?? ''));
            }
            if ($spu !== '') {
                $spus[$spu] = true;
            }
        }
        $spuList = array_keys($spus);
        $spuMap = $spuBySku;
        foreach ($metricSpus as $key => $spu) {
            if (! isset($spuMap[$key])) {
                $spuMap[$key] = $spu;
            }
        }
        if ($spuList !== []) {
            $this->mergeLocalSheinSkuCodeHitsBySpu($spuMap, $wanted, $out);
            $spuRows = $this->queryStockBySpuNames($spuList);
            $this->mergeStockHitsIntoSkuCodeMap($spuRows, $wanted, $out);
            $this->bindSkuCodesByKnownSpu($spuMap, $spuRows, $wanted, $out);
            $this->mergeStockHitsIntoSkuCodeMap($this->safeGetStock($spuList), $wanted, $out);
        }

        $still = $this->unresolvedSellerSkus(array_keys($still), $out);
        if ($still !== []) {
            $this->mergeStockHitsIntoSkuCodeMap($this->queryStockBySkuCodeList($still), $wanted, $out);
            $skuCodesFromSellerQuery = $this->querySkuCodesBySellerSkus($still);
            if ($skuCodesFromSellerQuery !== []) {
                $this->mergeStockHitsIntoSkuCodeMap($this->safeGetStock($skuCodesFromSellerQuery), $wanted, $out);
            }
            $this->resolveMissingSkuCodesOneSpuAtATime($still, $spuMap, $wanted, $out);
        }

        $this->persistResolvedSheinSkuCodes($out);

        return $out;
    }

    /**
     * Some listings have an SKC name (sh2411..., sw2611...) saved where the skuCode should be, and Shein refuses it for
     * inventory. Ask Shein which skuCode(s) belong to that SKC (stock-query by skcNameList) and bind the real one.
     *
     * @param  list<string>  $sellerSkus
     * @param  array<string, array{sku_code: string, seller_sku: string, warehouse_code?: string}>  $out
     */
    protected function resolveViaSkcNames(array $sellerSkus, array &$out): void
    {
        foreach ($this->localSkcNamesForSellerSkus($sellerSkus) as $sku => $skc) {
            $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
            $slot = $norm !== '' ? $norm : $sku;
            if (isset($out[$slot])) {
                continue;
            }
            $rows = $this->queryStockBySkcName($skc);
            $codes = [];
            $exact = null;
            foreach ($rows as $row) {
                $code = trim((string) ($row['sku_code'] ?? ''));
                if (! $this->isPlatformSkuCode($code, $sku)) {
                    continue;
                }
                $codes[$code] = $row;
                $seller = ShopifySku::normalizeSkuForShopifyLookup((string) ($row['seller_sku'] ?? ''));
                if ($seller !== '' && $seller === $norm) {
                    $exact = $row;
                }
            }
            // The row whose seller SKU matches, else the only skuCode that SKC has.
            $pick = $exact ?? (count($codes) === 1 ? reset($codes) : null);
            if ($pick === null && $rows === []) {
                // stock-query by SKC answers [] for many listings. The product list still carries every SKC with its skuCode(s).
                $pick = $this->pickSkuCodeFromCatalogSkc($sku, $skc, $norm);
            }
            if ($pick === null) {
                continue;
            }
            $warehouse = trim((string) ($pick['warehouse_code'] ?? ''));
            $out[$slot] = array_filter([
                'sku_code' => trim((string) $pick['sku_code']),
                'seller_sku' => $sku,
                'warehouse_code' => $warehouse !== '' ? $warehouse : null,
            ]);
        }
    }

    /**
     * Resolve a seller SKU's skuCode from its SKC name using the Seller Hub product list (SKC => skuCodeList).
     *
     * @return array{sku_code: string}|null
     */
    protected function pickSkuCodeFromCatalogSkc(string $sellerSku, string $skc, string $norm): ?array
    {
        $codes = array_values(array_filter(
            $this->skcSkuCodeCatalog()[strtoupper(trim($skc))] ?? [],
            fn ($c) => $this->isPlatformSkuCode((string) $c, $sellerSku)
        ));
        if ($codes === []) {
            return null;
        }
        if (count($codes) === 1) {
            return ['sku_code' => $codes[0]];
        }

        // Several sizes under one SKC: ask Shein which of them carries this seller SKU.
        foreach ($this->safeGetStock($codes) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $code = trim((string) ($row['shein_sku_code'] ?? $row['sku_code'] ?? ''));
            $seller = ShopifySku::normalizeSkuForShopifyLookup((string) ($row['seller_sku'] ?? $row['sku'] ?? ''));
            if ($code !== '' && $seller !== '' && $seller === $norm && $this->isPlatformSkuCode($code, $sellerSku)) {
                return ['sku_code' => $code];
            }
        }

        return null;
    }

    /**
     * Every product on Shein as SKC name (upper case) => skuCode list, read page by page from product/query.
     * Cached for 6 hours (a full read is a handful of calls).
     *
     * @return array<string, list<string>>
     */
    public function skcSkuCodeCatalog(bool $refresh = false): array
    {
        $cacheKey = 'shein:skc-skucode-catalog:v1';
        if (! $refresh) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && $cached !== []) {
                return $cached;
            }
        }

        $endpoint = '/open-api/openapi-business-backend/product/query';
        $map = [];
        $firstSkcPrev = null;
        $complete = false;
        for ($page = 1; $page <= 150; $page++) {
            try {
                $response = Http::withoutVerifying()
                    ->timeout(90)
                    ->withHeaders($this->buildSheinAuthHeaders($endpoint))
                    ->post($this->baseUrl.$endpoint, [
                        'pageNum' => $page,
                        'pageSize' => 200,
                        'insertTimeEnd' => '',
                        'insertTimeStart' => '',
                        'updateTimeEnd' => '',
                        'updateTimeStart' => '',
                    ]);
                $json = is_array($response->json()) ? $response->json() : null;
            } catch (\Throwable $e) {
                Log::warning('Shein skcSkuCodeCatalog page failed', ['page' => $page, 'error' => $e->getMessage()]);
                break;
            }
            $rows = $json['info']['data'] ?? [];
            if (! is_array($rows) || $rows === []) {
                $complete = $json !== null && $map !== []; // an empty page after real pages = the end of the list
                break;
            }
            $firstSkc = strtoupper(trim((string) ($rows[0]['skcName'] ?? '')));
            if ($firstSkc !== '' && $firstSkc === $firstSkcPrev) {
                $complete = true;
                break; // the API repeated a page
            }
            $firstSkcPrev = $firstSkc;
            foreach ($rows as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $skc = strtoupper(trim((string) ($item['skcName'] ?? '')));
                $codes = array_values(array_filter(array_map(
                    static fn ($c) => trim((string) $c),
                    (array) ($item['skuCodeList'] ?? [])
                ), static fn ($c) => $c !== ''));
                if ($skc !== '' && $codes !== []) {
                    $map[$skc] = $codes;
                }
            }
            usleep(250000);
        }

        if ($map !== []) {
            Cache::put($cacheKey, $map, now()->addHours(6));
            if ($complete) {
                // Longer-lived copy of just the SKC names, used to hide listings Shein no longer has.
                Cache::put(self::SKC_NAMES_CACHE_KEY, array_keys($map), now()->addDays(3));
                $allCodes = [];
                foreach ($map as $codes) {
                    foreach ($codes as $c) {
                        $allCodes[strtoupper(trim((string) $c))] = true;
                    }
                }
                Cache::put(self::SKU_CODES_CACHE_KEY, array_keys($allCodes), now()->addDays(3));
            }
        }

        return $map;
    }

    public const SKC_NAMES_CACHE_KEY = 'shein:skc-names:v1';

    public const SKU_CODES_CACHE_KEY = 'shein:sku-codes:v1';

    /**
     * Every skuCode (upper case) Shein listed on the last complete product-list read, or null when unknown.
     *
     * @return array<string, true>|null
     */
    public static function knownSkuCodes(): ?array
    {
        try {
            $codes = Cache::get(self::SKU_CODES_CACHE_KEY);
        } catch (\Throwable) {
            return null;
        }
        if (! is_array($codes) || count($codes) < 100) {
            return null;
        }

        return array_fill_keys(array_map('strtoupper', $codes), true);
    }

    /**
     * Every SKC name (upper case) Shein listed on the last complete product-list read, or null when unknown.
     *
     * @return array<string, true>|null
     */
    public static function knownSkcNames(): ?array
    {
        try {
            $names = Cache::get(self::SKC_NAMES_CACHE_KEY);
        } catch (\Throwable) {
            return null;
        }
        if (! is_array($names) || count($names) < 100) {
            return null;
        }

        return array_fill_keys(array_map('strtoupper', $names), true);
    }

    public static function looksLikeSkcName(string $id): bool
    {
        return preg_match('/^(?!i)[a-z]{1,2}\d{10,}$/i', trim($id)) === 1;
    }
    /**
     * @param  list<string>  $sellerSkus
     * @return array<string, string> seller SKU => the SKC name saved as its "skuCode" in shein_metrics / shein_metric
     */
    protected function localSkcNamesForSellerSkus(array $sellerSkus): array
    {
        $alias = [];
        foreach ($sellerSkus as $sku) {
            $sku = trim((string) $sku);
            foreach ($this->sellerSkuIndexKeys($sku) as $key) {
                $alias[strtoupper($key)] = $sku;
            }
        }
        if ($alias === []) {
            return [];
        }

        $out = [];
        $isSkc = static fn (string $code): bool => (bool) preg_match('/^(?!i)[a-z]{1,2}\d{10,}$/i', $code);
        $keys = array_keys($alias);
        $read = function (string $table, string $codeColumn) use (&$out, $alias, $isSkc, $keys): void {
            try {
                if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $codeColumn)) {
                    return;
                }
                foreach (array_chunk($keys, 200) as $chunk) {
                    foreach (DB::table($table)->whereIn('sku', $chunk)->whereNotNull($codeColumn)->get(['sku', $codeColumn]) as $row) {
                        $code = trim((string) $row->{$codeColumn});
                        if (! $isSkc($code)) {
                            continue;
                        }
                        foreach ($this->sellerSkuIndexKeys((string) $row->sku) as $key) {
                            if (isset($alias[strtoupper($key)])) {
                                $out[$alias[strtoupper($key)]] ??= $code;
                                break;
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('Shein localSkcNamesForSellerSkus failed', ['table' => $table, 'error' => $e->getMessage()]);
            }
        };
        $read('shein_metrics', 'shein_sku_code');
        $read('shein_metric', 'product_id');

        return $out;
    }

    /**
     * Read-only diagnosis for one seller SKU: what is saved locally and what Shein answers to each lookup that is
     * used to find its skuCode. Used by `php artisan shein:probe-sku`.
     *
     * @return array<string, mixed>
     */
    public function probeSku(string $sellerSku): array
    {
        $sellerSku = trim($sellerSku);
        $out = ['seller_sku' => $sellerSku, 'local' => [], 'shein' => []];

        foreach ([['shein_metrics', 'shein_sku_code'], ['shein_metric', 'product_id']] as [$table, $col]) {
            try {
                if (Schema::hasTable($table)) {
                    $rows = DB::table($table)->whereIn('sku', self::skuAliasesForLookup($sellerSku))->get(['sku', $col]);
                    $out['local'][$table] = $rows->map(fn ($r) => $r->sku.' => '.$r->{$col})->all();
                }
            } catch (\Throwable $e) {
                $out['local'][$table] = 'error: '.$e->getMessage();
            }
        }
        $codes = [];
        foreach ($out['local'] as $list) {
            foreach ((array) $list as $line) {
                $codes[] = trim((string) substr((string) strrchr((string) $line, '>'), 1));
            }
        }
        $codes = array_values(array_unique(array_filter($codes)));

        $call = function (string $label, string $endpoint, array $payload) use (&$out): void {
            try {
                $response = Http::withoutVerifying()->timeout(90)
                    ->withHeaders($this->buildSheinAuthHeaders($endpoint))
                    ->post($this->baseUrl.$endpoint, $payload);
                $out['shein'][$label] = [
                    'http' => $response->status(),
                    'body' => mb_substr((string) $response->body(), 0, 1800),
                ];
            } catch (\Throwable $e) {
                $out['shein'][$label] = ['error' => $e->getMessage()];
            }
        };

        $query = ['pageNum' => 1, 'pageSize' => 20, 'insertTimeEnd' => '', 'insertTimeStart' => '', 'updateTimeEnd' => '', 'updateTimeStart' => ''];
        $call('product/query sellerSkuList', '/open-api/openapi-business-backend/product/query', $query + ['sellerSkuList' => [$sellerSku]]);
        $call('stock-query skuCodeList=[seller sku]', '/open-api/stock/stock-query', ['languageList' => ['en'], 'skuCodeList' => [$sellerSku], 'skcNameList' => [], 'spuNameList' => [], 'warehouseType' => '3']);
        foreach ($codes as $code) {
            $call('stock-query skcNameList=['.$code.']', '/open-api/stock/stock-query', ['languageList' => ['en'], 'skuCodeList' => [], 'skcNameList' => [$code], 'spuNameList' => [], 'warehouseType' => '3']);
            $call('stock-query skuCodeList=['.$code.']', '/open-api/stock/stock-query', ['languageList' => ['en'], 'skuCodeList' => [$code], 'skcNameList' => [], 'spuNameList' => [], 'warehouseType' => '3']);
            $call('full-detail skuCodes=['.$code.']', '/open-api/openapi-business-backend/product/full-detail', ['skuCodes' => [$code]]);
        }

        return $out;
    }

    /**
     * stock-query by one SKC name: the skuCode(s) of that SKC.
     *
     * @return list<array<string, mixed>>
     */
    protected function queryStockBySkcName(string $skc): array
    {
        $endpoint = '/open-api/stock/stock-query';
        $out = [];
        try {
            $response = Http::withoutVerifying()
                ->timeout(90)
                ->withHeaders($this->buildSheinAuthHeaders($endpoint))
                ->post($this->baseUrl.$endpoint, [
                    'languageList' => ['en'],
                    'skuCodeList' => [],
                    'skcNameList' => [$skc],
                    'spuNameList' => [],
                    'warehouseType' => '3',
                ]);
            $json = is_array($response->json()) ? $response->json() : null;
            if (! $response->successful()) {
                Log::warning('Shein stock-query by SKC failed', ['skc' => $skc, 'status' => $response->status(), 'body' => substr((string) $response->body(), 0, 300)]);

                return [];
            }
            $this->flattenSheinStockRows($json['info'] ?? $json, $out);
        } catch (\Throwable $e) {
            Log::warning('Shein stock-query by SKC exception', ['skc' => $skc, 'error' => $e->getMessage()]);
        }

        return $out;
    }

    /**
     * @param  list<string>  $sellerSkus
     * @param  array<string, array{sku_code: string, seller_sku: string, warehouse_code?: string}>  $out
     * @return list<string>
     */
    protected function unresolvedSellerSkus(array $sellerSkus, array $out): array
    {
        $still = [];
        foreach ($sellerSkus as $sku) {
            $sku = trim((string) $sku);
            if ($sku === '') {
                continue;
            }
            $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
            if (($norm !== '' && isset($out[$norm])) || isset($out[$sku])) {
                continue;
            }
            $still[] = $sku;
        }

        return $still;
    }

    /**
     * @param  list<string>  $sellerSkus
     * @return array<string, string> seller SKU / norm => SPU name
     */
    protected function spuNamesFromSheinMetrics(array $sellerSkus): array
    {
        if ($sellerSkus === [] || ! $this->metricsTableExists() || ! Schema::hasColumn('shein_metrics', 'spu_name')) {
            return [];
        }

        $wanted = [];
        foreach ($sellerSkus as $sku) {
            $sku = trim((string) $sku);
            if ($sku === '') {
                continue;
            }
            $wanted[$sku] = $sku;
            $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
            if ($norm !== '') {
                $wanted[$norm] = $sku;
            }
        }
        if ($wanted === []) {
            return [];
        }

        $out = [];
        try {
            foreach (SheinMetric::query()
                ->whereNotNull('spu_name')
                ->where('spu_name', '!=', '')
                ->whereIn('sku', array_keys($wanted))
                ->get(['sku', 'spu_name']) as $metric
            ) {
                $spu = trim((string) $metric->spu_name);
                $sku = trim((string) $metric->sku);
                if ($spu === '' || $sku === '') {
                    continue;
                }
                $req = $wanted[$sku] ?? $wanted[ShopifySku::normalizeSkuForShopifyLookup($sku)] ?? $sku;
                $out[$req] = $spu;
                $norm = ShopifySku::normalizeSkuForShopifyLookup($req);
                if ($norm !== '') {
                    $out[$norm] = $spu;
                }
            }
        } catch (\Throwable $e) {
            return [];
        }

        return $out;
    }

    /**
     * @param  array<string, string>  $wanted  raw/norm key => requested seller SKU
     * @param  array<string, array{sku_code: string, seller_sku: string, warehouse_code?: string}>  $out
     */
    protected function mergeLocalSheinSkuCodeHits(array $wanted, array &$out): void
    {
        if ($this->metricsTableExists()) {
            try {
                foreach (SheinMetric::query()
                    ->whereNotNull('shein_sku_code')
                    ->where('shein_sku_code', '!=', '')
                    ->get(['sku', 'shein_sku_code', 'raw_data']) as $metric
                ) {
                    $sku = trim((string) $metric->sku);
                    $code = trim((string) $metric->shein_sku_code);
                    if ($code === '' && is_array($metric->raw_data)) {
                        $code = trim((string) ($metric->raw_data['skuCode'] ?? $metric->raw_data['sku_code'] ?? ''));
                    }
                    if (! $this->isPlatformSkuCode($code, $sku)) {
                        continue;
                    }
                    $warehouse = $this->warehouseCodeFromSheinRaw(is_array($metric->raw_data) ? $metric->raw_data : []);
                    foreach ($this->sellerSkuIndexKeys($sku) as $key) {
                        if (! isset($wanted[$key])) {
                            continue;
                        }
                        $req = $wanted[$key];
                        $norm = ShopifySku::normalizeSkuForShopifyLookup($req);
                        $slot = $norm !== '' ? $norm : $req;
                        if (! isset($out[$slot])) {
                            $out[$slot] = array_filter([
                                'sku_code' => $code,
                                'seller_sku' => $req,
                                'warehouse_code' => $warehouse,
                            ]);
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('Shein mergeLocalSheinSkuCodeHits metrics failed', ['error' => $e->getMessage()]);
            }
        }

        try {
            if (Schema::hasTable('shein_metric')) {
                foreach (DB::table('shein_metric')
                    ->whereNotNull('product_id')
                    ->where('product_id', '!=', '')
                    ->where('sku', '!=', '')
                    ->whereColumn('sku', '!=', 'product_id')
                    ->get(['sku', 'product_id']) as $row
                ) {
                    $sku = trim((string) $row->sku);
                    $code = trim((string) $row->product_id);
                    if (! $this->isPlatformSkuCode($code, $sku)) {
                        continue;
                    }
                    foreach ($this->sellerSkuIndexKeys($sku) as $key) {
                        if (! isset($wanted[$key])) {
                            continue;
                        }
                        $req = $wanted[$key];
                        $norm = ShopifySku::normalizeSkuForShopifyLookup($req);
                        $slot = $norm !== '' ? $norm : $req;
                        if (! isset($out[$slot])) {
                            $out[$slot] = [
                                'sku_code' => $code,
                                'seller_sku' => $req,
                            ];
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            // ignore
        }
    }

    /**
     * Hub-listed SPUs are often missing from shein_metrics.sku but present as spu_name.
     *
     * @param  array<string, string>  $spuBySku
     * @param  array<string, string>  $wanted
     * @param  array<string, array{sku_code: string, seller_sku: string, warehouse_code?: string}>  $out
     */
    protected function mergeLocalSheinSkuCodeHitsBySpu(array $spuBySku, array $wanted, array &$out): void
    {
        if ($spuBySku === [] || ! $this->metricsTableExists() || ! Schema::hasColumn('shein_metrics', 'spu_name')) {
            return;
        }

        $spus = [];
        foreach ($spuBySku as $spu) {
            $spu = trim((string) $spu);
            if ($spu !== '') {
                $spus[strtolower($spu)] = $spu;
            }
        }
        if ($spus === []) {
            return;
        }

        try {
            $codesBySpu = [];
            foreach (SheinMetric::query()
                ->whereNotNull('spu_name')
                ->where('spu_name', '!=', '')
                ->whereNotNull('shein_sku_code')
                ->where('shein_sku_code', '!=', '')
                ->get(['sku', 'spu_name', 'shein_sku_code']) as $metric
            ) {
                $spuKey = strtolower(trim((string) $metric->spu_name));
                $code = trim((string) $metric->shein_sku_code);
                if ($spuKey === '' || ! isset($spus[$spuKey]) || ! $this->isPlatformSkuCode($code, (string) $metric->sku)) {
                    continue;
                }
                $codesBySpu[$spuKey][$code] = true;
            }
            foreach ($spuBySku as $sellerSku => $spu) {
                $sellerSku = trim((string) $sellerSku);
                $spuKey = strtolower(trim((string) $spu));
                if ($sellerSku === '' || $spuKey === '') {
                    continue;
                }
                $norm = ShopifySku::normalizeSkuForShopifyLookup($sellerSku);
                $slot = $norm !== '' ? $norm : $sellerSku;
                if (isset($out[$slot])) {
                    continue;
                }
                $codes = array_keys($codesBySpu[$spuKey] ?? []);
                if (count($codes) !== 1) {
                    continue;
                }
                $req = $wanted[$slot] ?? $wanted[$sellerSku] ?? $sellerSku;
                $out[$slot] = [
                    'sku_code' => $codes[0],
                    'seller_sku' => $req,
                ];
            }
        } catch (\Throwable $e) {
            // ignore
        }
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, string>  $wanted
     * @param  array<string, array{sku_code: string, seller_sku: string, warehouse_code?: string}>  $out
     */
    protected function mergeStockHitsIntoSkuCodeMap(array $rows, array $wanted, array &$out): void
    {
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $code = trim((string) ($row['shein_sku_code'] ?? $row['sku_code'] ?? $row['skuCode'] ?? ''));
            $seller = trim((string) ($row['seller_sku'] ?? $row['sellerSku'] ?? $row['sku'] ?? $row['product_number'] ?? ''));
            $warehouse = trim((string) ($row['warehouse_code'] ?? ''));
            if ($warehouse === '' && isset($row['raw_data']) && is_array($row['raw_data'])) {
                $warehouse = $this->warehouseCodeFromSheinRaw($row['raw_data']);
            }
            if (! $this->isPlatformSkuCode($code, $seller)) {
                continue;
            }
            $keys = $this->sellerSkuIndexKeys($seller);
            foreach (['sku', 'product_number', 'model_sku', 'seller_sku'] as $field) {
                $extra = trim((string) ($row[$field] ?? ''));
                if ($extra !== '') {
                    $keys = array_merge($keys, $this->sellerSkuIndexKeys($extra));
                }
            }
            $keys = array_values(array_unique(array_filter($keys)));
            foreach ($keys as $key) {
                if (! isset($wanted[$key])) {
                    continue;
                }
                $req = $wanted[$key];
                $norm = ShopifySku::normalizeSkuForShopifyLookup($req);
                $slot = $norm !== '' ? $norm : $req;
                if (isset($out[$slot])) {
                    continue;
                }
                $out[$slot] = array_filter([
                    'sku_code' => $code,
                    'seller_sku' => $req,
                    'warehouse_code' => $warehouse !== '' ? $warehouse : null,
                ]);
            }
        }
    }

    /**
     * When Shein returns a hash sellerSku, still bind the platform skuCode using the
     * Seller Hub SPU we already know for that listing.
     *
     * @param  array<string, string>  $spuBySku
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, string>  $wanted
     * @param  array<string, array{sku_code: string, seller_sku: string, warehouse_code?: string}>  $out
     */
    protected function bindSkuCodesByKnownSpu(array $spuBySku, array $rows, array $wanted, array &$out): void
    {
        $codesBySpu = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $spu = strtolower(trim((string) ($row['spu_name'] ?? $row['spuName'] ?? '')));
            $code = trim((string) ($row['shein_sku_code'] ?? $row['sku_code'] ?? $row['skuCode'] ?? ''));
            if ($spu === '' || ! $this->isPlatformSkuCode($code)) {
                continue;
            }
            $codesBySpu[$spu][$code] = true;
        }
        if ($codesBySpu === []) {
            return;
        }

        foreach ($spuBySku as $sellerSku => $spu) {
            $sellerSku = trim((string) $sellerSku);
            $spuKey = strtolower(trim((string) $spu));
            if ($sellerSku === '' || $spuKey === '') {
                continue;
            }
            $norm = ShopifySku::normalizeSkuForShopifyLookup($sellerSku);
            $slot = $norm !== '' ? $norm : $sellerSku;
            if (isset($out[$slot])) {
                continue;
            }
            $codes = array_keys($codesBySpu[$spuKey] ?? []);
            if (count($codes) !== 1) {
                continue;
            }
            $req = $wanted[$slot] ?? $wanted[$sellerSku] ?? $sellerSku;
            $out[$slot] = [
                'sku_code' => $codes[0],
                'seller_sku' => $req,
            ];
        }
    }

    /**
     * Last resort: one SPU → one skuCode for Hub-listed SKUs Shein sellerSku does not match.
     *
     * @param  list<string>  $sellerSkus
     * @param  array<string, string>  $spuBySku
     * @param  array<string, string>  $wanted
     * @param  array<string, array{sku_code: string, seller_sku: string, warehouse_code?: string}>  $out
     */
    protected function resolveMissingSkuCodesOneSpuAtATime(array $sellerSkus, array $spuBySku, array $wanted, array &$out): void
    {
        foreach ($sellerSkus as $sku) {
            $sku = trim((string) $sku);
            if ($sku === '') {
                continue;
            }
            $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
            if (($norm !== '' && isset($out[$norm])) || isset($out[$sku])) {
                continue;
            }
            $spu = trim((string) ($spuBySku[$sku] ?? ''));
            if ($spu === '' && $norm !== '') {
                $spu = trim((string) ($spuBySku[$norm] ?? ''));
            }
            if ($spu === '') {
                continue;
            }
            $rows = $this->queryStockBySpuNames([$spu]);
            $this->mergeStockHitsIntoSkuCodeMap($rows, $wanted, $out);
            $this->bindSkuCodesByKnownSpu([$sku => $spu, $norm => $spu], $rows, $wanted, $out);
            if (($norm !== '' && isset($out[$norm])) || isset($out[$sku])) {
                continue;
            }
            $codes = $this->querySkuCodesForOneSpu($spu);
            if ($codes !== []) {
                $detailRows = $this->safeGetStock($codes);
                $this->mergeStockHitsIntoSkuCodeMap($detailRows, $wanted, $out);
                $this->bindSkuCodesByKnownSpu([$sku => $spu, $norm => $spu], $detailRows, $wanted, $out);
            }
            if (($norm !== '' && isset($out[$norm])) || isset($out[$sku])) {
                continue;
            }
            if (count($codes) === 1) {
                $req = $wanted[$norm] ?? $wanted[$sku] ?? $sku;
                $slot = $norm !== '' ? $norm : $sku;
                $out[$slot] = [
                    'sku_code' => (string) $codes[0],
                    'seller_sku' => $req,
                ];
                continue;
            }
            $codes = [];
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $code = trim((string) ($row['shein_sku_code'] ?? $row['sku_code'] ?? ''));
                if ($this->isPlatformSkuCode($code, $sku)) {
                    $codes[$code] = true;
                }
            }
            if (count($codes) !== 1) {
                continue;
            }
            $req = $wanted[$norm] ?? $wanted[$sku] ?? $sku;
            $slot = $norm !== '' ? $norm : $sku;
            $out[$slot] = [
                'sku_code' => (string) array_key_first($codes),
                'seller_sku' => $req,
            ];
        }
    }

    /**
     * @param  array<string, array{sku_code: string, seller_sku: string, warehouse_code?: string}>  $hits
     */
    protected function persistResolvedSheinSkuCodes(array $hits): void
    {
        foreach ($hits as $hit) {
            $seller = trim((string) ($hit['seller_sku'] ?? ''));
            $code = trim((string) ($hit['sku_code'] ?? ''));
            if ($seller === '' || ! $this->isPlatformSkuCode($code, $seller)) {
                continue;
            }
            try {
                if ($this->metricsTableExists()) {
                    $existing = SheinMetric::query()
                        ->where('sku', $seller)
                        ->orWhere('shein_sku_code', $code)
                        ->first();
                    if ($existing) {
                        $oldCode = trim((string) $existing->shein_sku_code);
                        // A stored code that is not a live skuCode (refused by Shein, or an SKC name) is replaced.
                        if ($oldCode === '' || ($oldCode !== $code && ! $this->isPlatformSkuCode($oldCode, $seller))) {
                            $existing->shein_sku_code = $code;
                            $existing->save();
                        }
                    } else {
                        SheinMetric::query()->updateOrCreate(
                            ['sku' => $seller],
                            array_filter([
                                'shein_sku_code' => $code,
                                'sku_source' => Schema::hasColumn('shein_metrics', 'sku_source')
                                    ? 'inventory_sku_resolve'
                                    : null,
                            ])
                        );
                    }
                }
            } catch (\Throwable $e) {
                // ignore
            }
            try {
                if (Schema::hasTable('shein_metric')) {
                    SheinMmMetric::updateOrCreate(
                        ['sku' => $seller],
                        ['product_id' => $code]
                    );
                }
            } catch (\Throwable $e) {
                // ignore
            }
        }
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    protected function warehouseCodeFromSheinRaw(array $raw): string
    {
        $list = $raw['goodsInventory']['warehouseInventoryList'] ?? [];
        if (is_array($list)) {
            foreach ($list as $row) {
                $code = trim((string) ($row['warehouseCode'] ?? ''));
                if ($code !== '') {
                    return $code;
                }
            }
        }

        return trim((string) ($raw['goodsInventory']['warehouseCode'] ?? ''));
    }

    /**
     * @param  list<string>  $codes
     * @return list<array<string, mixed>>
     */
    protected function safeGetStock(array $codes): array
    {
        $codes = array_values(array_unique(array_filter(array_map(
            static fn ($c) => trim((string) $c),
            $codes
        ), static fn ($c) => $c !== '')));
        if ($codes === []) {
            return [];
        }
        try {
            $rows = $this->getStock($codes);

            return is_array($rows) ? $rows : [];
        } catch (\Throwable $e) {
            Log::warning('Shein safeGetStock failed', [
                'error' => $e->getMessage(),
                'count' => count($codes),
            ]);

            return [];
        }
    }

    /**
     * @param  list<string>  $spuNames
     * @return list<array<string, mixed>>
     */
    protected function queryStockBySpuNames(array $spuNames): array
    {
        $spuNames = array_values(array_unique(array_filter(array_map(
            static fn ($s) => trim((string) $s),
            $spuNames
        ), static fn ($s) => $s !== '')));
        if ($spuNames === []) {
            return [];
        }

        $endpoint = '/open-api/stock/stock-query';
        $out = [];
        foreach (array_chunk($spuNames, 10) as $chunk) {
            $chunkOut = [];
            foreach (['3', '1', '2'] as $warehouseType) {
                try {
                    $response = Http::withoutVerifying()
                        ->timeout(12)
                        ->withHeaders($this->buildSheinAuthHeaders($endpoint))
                        ->post($this->baseUrl.$endpoint, [
                            'languageList' => ['en'],
                            'skuCodeList' => [],
                            'skcNameList' => [],
                            'spuNameList' => $chunk,
                            'warehouseType' => $warehouseType,
                        ]);
                    $json = is_array($response->json()) ? $response->json() : null;
                    if (! $response->successful()) {
                        Log::warning('Shein stock-query by SPU failed', [
                            'status' => $response->status(),
                            'warehouseType' => $warehouseType,
                            'body' => substr((string) $response->body(), 0, 400),
                        ]);

                        continue;
                    }
                    $this->flattenSheinStockRows($json['info'] ?? $json, $chunkOut);
                    if ($chunkOut !== []) {
                        break;
                    }
                } catch (\Throwable $e) {
                    Log::warning('Shein stock-query by SPU exception', [
                        'error' => $e->getMessage(),
                        'warehouseType' => $warehouseType,
                    ]);
                }
            }
            $out = array_merge($out, $chunkOut);
        }

        return $out;
    }

    /**
     * @param  list<string>  $spuNames
     * @return list<string>
     */
    protected function querySkuCodesBySpuNames(array $spuNames): array
    {
        $spuNames = array_values(array_unique(array_filter(array_map(
            static fn ($s) => trim((string) $s),
            $spuNames
        ), static fn ($s) => $s !== '')));
        if ($spuNames === []) {
            return [];
        }

        $codes = [];
        foreach ($spuNames as $spu) {
            foreach ($this->querySkuCodesForOneSpu($spu) as $code) {
                $codes[$code] = true;
            }
        }

        return array_keys($codes);
    }

    /**
     * @return list<string>
     */
    protected function querySkuCodesForOneSpu(string $spu): array
    {
        $spu = trim($spu);
        if ($spu === '') {
            return [];
        }
        $want = strtolower($spu);
        $endpoint = '/open-api/openapi-business-backend/product/query';
        $codes = [];

        foreach ([
            ['spuNameList' => [$spu]],
            ['spuName' => $spu],
        ] as $filter) {
            try {
                $response = Http::withoutVerifying()
                    ->timeout(20)
                    ->withHeaders($this->buildSheinAuthHeaders($endpoint))
                    ->post($this->baseUrl.$endpoint, array_merge([
                        'pageNum' => 1,
                        'pageSize' => 10,
                        'insertTimeEnd' => '',
                        'insertTimeStart' => '',
                        'updateTimeEnd' => '',
                        'updateTimeStart' => '',
                    ], $filter));
                $json = is_array($response->json()) ? $response->json() : null;
                $products = $json['info']['data'] ?? [];
                if (! is_array($products) || $products === []) {
                    continue;
                }
                foreach ($products as $item) {
                    if (! is_array($item)) {
                        continue;
                    }
                    $itemSpu = strtolower(trim((string) ($item['spuName'] ?? $item['spu_name'] ?? $item['spuCode'] ?? '')));
                    if ($itemSpu !== '' && $itemSpu !== $want) {
                        continue;
                    }
                    if ($itemSpu === '' && count($products) > 2) {
                        continue;
                    }
                    foreach (($item['skuCodeList'] ?? []) as $code) {
                        $code = trim((string) $code);
                        if ($this->isPlatformSkuCode($code)) {
                            $codes[$code] = true;
                        }
                    }
                    $single = trim((string) ($item['skuCode'] ?? ''));
                    if ($this->isPlatformSkuCode($single)) {
                        $codes[$single] = true;
                    }
                }
                if ($codes !== []) {
                    return array_keys($codes);
                }
            } catch (\Throwable $e) {
                Log::warning('Shein product/query by SPU failed', [
                    'spu' => $spu,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return array_keys($codes);
    }

    /**
     * Look up platform skuCodes by seller SKU when SPU / local metrics are missing.
     *
     * @param  list<string>  $sellerSkus
     * @return list<string>
     */
    protected function querySkuCodesBySellerSkus(array $sellerSkus): array
    {
        $sellerSkus = array_values(array_unique(array_filter(array_map(
            static fn ($s) => trim((string) $s),
            $sellerSkus
        ), static fn ($s) => $s !== '')));
        if ($sellerSkus === []) {
            return [];
        }

        $expanded = [];
        foreach ($sellerSkus as $sku) {
            foreach (self::skuAliasesForLookup((string) $sku) as $alias) {
                $expanded[$alias] = true;
            }
        }
        $sellerSkus = array_keys($expanded);
        if ($sellerSkus === []) {
            return [];
        }

        $endpoint = '/open-api/openapi-business-backend/product/query';
        $codes = [];
        $wantedNorms = [];
        foreach ($sellerSkus as $sku) {
            foreach ($this->sellerSkuIndexKeys($sku) as $key) {
                $wantedNorms[$key] = true;
                $wantedNorms[strtoupper($key)] = true;
            }
        }

        foreach (array_chunk($sellerSkus, 20) as $chunk) {
            foreach ([
                ['sellerSkuList' => $chunk],
                ['skuNameList' => $chunk],
            ] as $filter) {
                try {
                    $response = Http::withoutVerifying()
                        ->timeout(90)
                        ->withHeaders($this->buildSheinAuthHeaders($endpoint))
                        ->post($this->baseUrl.$endpoint, array_merge([
                            'pageNum' => 1,
                            'pageSize' => max(20, min(50, count($chunk) * 5)),
                            'insertTimeEnd' => '',
                            'insertTimeStart' => '',
                            'updateTimeEnd' => '',
                            'updateTimeStart' => '',
                        ], $filter));
                    $json = is_array($response->json()) ? $response->json() : null;
                    $products = $json['info']['data'] ?? [];
                    if (! is_array($products) || $products === []) {
                        continue;
                    }
                    if (count($products) > max(20, count($chunk) * 8)) {
                        continue;
                    }
                    foreach ($products as $item) {
                        if (! is_array($item)) {
                            continue;
                        }
                        $seller = trim((string) ($item['sellerSku'] ?? $item['supplierSku'] ?? $item['skuName'] ?? ''));
                        $sellerNorm = ShopifySku::normalizeSkuForShopifyLookup($seller);
                        $matched = $seller !== '' && (
                            isset($wantedNorms[strtoupper($seller)])
                            || ($sellerNorm !== '' && isset($wantedNorms[$sellerNorm]))
                        );
                        if (! $matched && ! (count($chunk) === 1 && count($products) === 1)) {
                            continue;
                        }
                        $compareSku = $seller !== '' ? $seller : ($chunk[0] ?? '');
                        foreach (($item['skuCodeList'] ?? []) as $code) {
                            $code = trim((string) $code);
                            if ($this->isPlatformSkuCode($code, $compareSku)) {
                                $codes[$code] = true;
                            }
                        }
                        $single = trim((string) ($item['skuCode'] ?? ''));
                        if ($this->isPlatformSkuCode($single, $compareSku)) {
                            $codes[$single] = true;
                        }
                    }
                } catch (\Throwable $e) {
                    Log::warning('Shein product/query by seller SKU failed', ['error' => $e->getMessage()]);
                }
            }
        }

        return array_keys($codes);
    }

    /**
     * stock-query by skuCodeList (seller SKU or platform skuCode).
     *
     * @param  list<string>  $codes
     * @return list<array<string, mixed>>
     */
    protected function queryStockBySkuCodeList(array $codes): array
    {
        $codes = array_values(array_unique(array_filter(array_map(
            static fn ($s) => trim((string) $s),
            $codes
        ), static fn ($s) => $s !== '')));
        if ($codes === []) {
            return [];
        }

        $endpoint = '/open-api/stock/stock-query';
        $out = [];
        foreach (array_chunk($codes, 10) as $chunk) {
            try {
                $response = Http::withoutVerifying()
                    ->timeout(90)
                    ->withHeaders($this->buildSheinAuthHeaders($endpoint))
                    ->post($this->baseUrl.$endpoint, [
                        'languageList' => ['en'],
                        'skuCodeList' => $chunk,
                        'skcNameList' => [],
                        'spuNameList' => [],
                        'warehouseType' => '3',
                    ]);
                $json = is_array($response->json()) ? $response->json() : null;
                if (! $response->successful()) {
                    Log::warning('Shein stock-query by skuCode failed', [
                        'status' => $response->status(),
                        'body' => substr((string) $response->body(), 0, 400),
                    ]);

                    continue;
                }
                $this->flattenSheinStockRows($json['info'] ?? $json, $out);
            } catch (\Throwable $e) {
                Log::warning('Shein stock-query by skuCode exception', ['error' => $e->getMessage()]);
            }
        }

        return $out;
    }

    /**
     * @param  mixed  $node
     * @param  list<array<string, mixed>>  $out
     */
    protected function flattenSheinStockRows(mixed $node, array &$out, string $spuHint = ''): void
    {
        if (! is_array($node)) {
            return;
        }
        $spu = trim((string) ($node['spuName'] ?? $node['spu_name'] ?? $node['spuCode'] ?? '')) ?: $spuHint;
        $code = trim((string) ($node['skuCode'] ?? $node['sku_code'] ?? ''));
        if ($this->isPlatformSkuCode($code)) {
            $seller = trim((string) ($node['sellerSku'] ?? $node['seller_sku'] ?? $node['supplierSku'] ?? $node['sku'] ?? ''));
            $out[] = [
                'sku_code' => $code,
                'shein_sku_code' => $code,
                'seller_sku' => $seller,
                'sku' => $seller,
                'spu_name' => $spu,
                'warehouse_code' => trim((string) ($node['warehouseCode'] ?? '')),
                'quantity' => (int) ($node['inventoryQuantity'] ?? $node['usableInventory'] ?? 0),
            ];
        }
        foreach ($node as $value) {
            if (is_array($value)) {
                $this->flattenSheinStockRows($value, $out, $spu);
            }
        }
    }

    /**
     * Push absolute inventory for one seller SKU.
     * POST /open-api/gsp/goods/change-inventory (warehouse auto-resolved from API if unset).
     *
     * @return array{success: bool, message: string}
     */
    public function updateInventory(string $sellerSku, int $quantity): array
    {
        $sellerSku = trim($sellerSku);
        $quantity = max(0, (int) $quantity);

        if ($sellerSku === '') {
            return ['success' => false, 'message' => 'Seller SKU is required.'];
        }

        if (! $this->isConfigured()) {
            return ['success' => false, 'message' => 'Configure SHEIN_OPEN_KEY_ID and SHEIN_SECRET_KEY in .env.'];
        }

        $skuCode = $this->resolveSheinSkuCode($sellerSku);
        $warehouse = $this->resolveWarehouseCode();
        if ($warehouse === null || $warehouse === '') {
            return [
                'success' => false,
                'message' => 'No Shein warehouse found. Set SHEIN_WAREHOUSE_CODE or ensure /open-api/msc/warehouse/list returns a warehouse.',
            ];
        }

        $bulk = $this->updateItemInventoryBulk([[
            'sku' => $sellerSku,
            'sku_code' => $skuCode,
            'quantity' => $quantity,
            'warehouse_code' => $warehouse,
        ]]);

        if (($bulk['pushed'] ?? 0) > 0) {
            return [
                'success' => true,
                'message' => "Inventory {$quantity} pushed to Shein for {$sellerSku} (skuCode {$skuCode}, warehouse {$warehouse}).",
            ];
        }

        return [
            'success' => false,
            'message' => (string) ($bulk['error_message'] ?? 'Shein inventory update failed'),
        ];
    }

    /**
     * Push sale price for one seller SKU via product/price/save.
     *
     * shopPrice is the list/retail; specialPrice is the sale when it is below shopPrice.
     *
     * @return array{success: bool, message: string, sku?: string, sku_code?: string, price?: float, shop_price?: float}
     */
    public function updatePrice(string $sellerSku, float $salePrice, ?float $shopPrice = null): array
    {
        $bulk = $this->updateItemPriceBulk([[
            'sku' => $sellerSku,
            'price' => $salePrice,
            'shop_price' => $shopPrice,
        ]]);

        $first = $bulk['results'][0] ?? [];
        if (($bulk['pushed'] ?? 0) > 0 && ! empty($first['success'])) {
            return [
                'success' => true,
                'message' => (string) ($first['message'] ?? $bulk['error_message'] ?? 'Shein price updated.'),
                'sku' => (string) ($first['sku'] ?? $sellerSku),
                'sku_code' => (string) ($first['sku_code'] ?? ''),
                'price' => isset($first['price']) ? (float) $first['price'] : round($salePrice, 2),
                'shop_price' => isset($first['shop_price']) ? (float) $first['shop_price'] : null,
            ];
        }

        return [
            'success' => false,
            'message' => (string) ($first['error'] ?? $bulk['error_message'] ?? 'Shein price update failed'),
            'sku' => $sellerSku,
        ];
    }

    /**
     * Shein OpenapiChangeSalePriceReq.riseReason is an int enum (API 3001682).
     * A label like "Market price adjustment" 400s the whole product/price/save batch.
     */
    public const PRICE_RISE_REASON_MARKET_ADJUSTMENT = 1;

    /**
     * Build one product/price/save row (Shein productCode = platform skuCode).
     *
     * @return array{currencyCode: string, productCode: string, site: string, shopPrice: float, specialPrice: float|null, riseReason?: int}
     */
    public function buildPriceSaveEntry(
        string $productCode,
        float $salePrice,
        float $shopPrice,
        ?float $previousShopPrice = null,
        ?string $site = null,
        ?string $currency = null
    ): array {
        $sale = round(max(0.01, $salePrice), 2);
        $shop = round(max($shopPrice, $sale), 2);
        $site = trim((string) ($site ?: config('services.shein.sub_site', 'shein-us'))) ?: 'shein-us';
        $currency = strtoupper(trim((string) ($currency ?: config('services.shein.currency', 'USD')))) ?: 'USD';

        $entry = [
            'currencyCode' => $currency,
            'productCode' => trim($productCode),
            'site' => $site,
            'shopPrice' => $shop,
            'specialPrice' => $shop > $sale + 0.001 ? $sale : null,
        ];
        if ($previousShopPrice !== null && $shop > ((float) $previousShopPrice) + 0.001) {
            $entry['riseReason'] = $this->priceRiseReasonCode();
        }

        return $entry;
    }

    protected function priceRiseReasonCode(): int
    {
        $code = (int) config('services.shein.price_rise_reason', self::PRICE_RISE_REASON_MARKET_ADJUSTMENT);

        return $code > 0 ? $code : self::PRICE_RISE_REASON_MARKET_ADJUSTMENT;
    }

    /**
     * Bulk price push (up to 100 SKUs per Shein API request).
     *
     * @param  list<array{sku?: string, seller_part_number?: string, price: float|int|string, shop_price?: float|int|string|null}>  $items
     * @param  bool  $persistLocal  Write the pushed price into shein_pricing_prices / shein_metrics right away.
     * @return array{ok: bool, pushed: int, failed: int, error_message: ?string, results: list<array<string, mixed>>}
     */
    public function updateItemPriceBulk(array $items, ?string $defaultCountry = null, bool $persistLocal = true): array
    {
        $results = [];
        $pushed = 0;
        $failed = 0;
        $lastError = null;
        unset($defaultCountry);

        if (! $this->isConfigured()) {
            return [
                'ok' => false,
                'pushed' => 0,
                'failed' => count($items),
                'error_message' => 'Configure SHEIN_OPEN_KEY_ID and SHEIN_SECRET_KEY in .env.',
                'results' => [],
            ];
        }

        $endpoint = (string) config(
            'services.shein.price_update_path',
            '/open-api/openapi-business-backend/product/price/save'
        );

        $prepared = [];
        foreach ($items as $item) {
            $sku = trim((string) ($item['sku'] ?? $item['seller_part_number'] ?? $item['sellerSku'] ?? ''));
            $sale = isset($item['price']) ? (float) $item['price'] : 0.0;
            $shopHint = isset($item['shop_price']) && is_numeric($item['shop_price'])
                ? (float) $item['shop_price']
                : null;
            if ($sku === '' || $sale <= 0) {
                $failed++;
                $lastError = $sku === '' ? 'SKU is required.' : 'Price must be > 0.';
                $results[] = [
                    'sku' => $sku,
                    'success' => false,
                    'error' => $lastError,
                ];

                continue;
            }

            $skuCode = $this->resolvePlatformSkuCodeForPricePush($sku);
            if ($skuCode === '' || ! $this->isPlatformSkuCode($skuCode, $sku)) {
                $failed++;
                $lastError = 'No Shein skuCode for '.$sku.' — sync Shein products first.';
                $results[] = [
                    'sku' => $sku,
                    'success' => false,
                    'error' => $lastError,
                ];

                continue;
            }

            $existing = $this->sheinListedPricesForSku($sku);
            $shop = $shopHint !== null && $shopHint > 0 ? $shopHint : (float) ($existing['shop'] ?? 0);
            $entry = $this->buildPriceSaveEntry(
                $skuCode,
                $sale,
                $shop,
                $existing['shop'] ?? null
            );
            $prepared[] = [
                'sku' => $sku,
                'sku_code' => $skuCode,
                'sale' => round($sale, 2),
                'shop' => (float) $entry['shopPrice'],
                'entry' => $entry,
            ];
        }

        foreach (array_chunk($prepared, 100) as $chunk) {
            $payload = [
                'productPriceList' => array_map(static fn ($row) => $row['entry'], $chunk),
            ];

            try {
                $response = Http::withoutVerifying()
                    ->timeout(60)
                    ->withHeaders($this->buildSheinAuthHeaders($endpoint))
                    ->post($this->baseUrl.$endpoint, $payload);
                $json = is_array($response->json()) ? $response->json() : null;
                $ok = $response->successful() && $this->sheinResponseIndicatesSuccess($json);
                if (! $ok) {
                    $lastError = $this->sheinExtractErrorMessage($json)
                        ?: ('HTTP '.$response->status().': '.mb_substr((string) $response->body(), 0, 400));
                    foreach ($chunk as $row) {
                        $failed++;
                        $results[] = [
                            'sku' => $row['sku'],
                            'sku_code' => $row['sku_code'],
                            'success' => false,
                            'error' => $lastError,
                        ];
                    }

                    continue;
                }

                // price/save answers code "0" / "OK" for the whole request even when single SKUs were refused
                // (e.g. {"productCode":"I..","success":false,"message":"SKU does not exist"}). Read the per-SKU result,
                // otherwise a refused SKU is reported as pushed and the Price column never catches up.
                $perSku = [];
                foreach ((array) ($json['info']['data'] ?? []) as $entryResult) {
                    if (is_array($entryResult) && isset($entryResult['productCode'])) {
                        $perSku[strtoupper(trim((string) $entryResult['productCode']))] = $entryResult;
                    }
                }

                foreach ($chunk as $row) {
                    $skuResult = $perSku[strtoupper($row['sku_code'])] ?? null;
                    if ($skuResult !== null && array_key_exists('success', $skuResult) && ! $skuResult['success']) {
                        $failed++;
                        $lastError = trim((string) ($skuResult['message'] ?? '')) ?: 'Shein refused the price.';
                        $results[] = [
                            'sku' => $row['sku'],
                            'sku_code' => $row['sku_code'],
                            'success' => false,
                            'error' => $lastError,
                            // Shein does not know this skuCode any more: retrying can never work.
                            'invalid_sku_code' => self::isDeadSkuCodeMessage($lastError),
                        ];

                        continue;
                    }

                    // Shein puts a price change under review. Callers that show the Price column pass false so it only
                    // moves when a live pull / sync reads the new price.
                    if ($persistLocal) {
                        $this->persistLocalSheinPushedPrice($row['sku'], $row['sale'], $row['shop']);
                    }
                    $pushed++;
                    $results[] = [
                        'sku' => $row['sku'],
                        'sku_code' => $row['sku_code'],
                        'success' => true,
                        'price' => $row['sale'],
                        'shop_price' => $row['shop'],
                        'message' => 'Price $'.number_format($row['sale'], 2).' pushed to Shein.',
                    ];
                }
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                foreach ($chunk as $row) {
                    $failed++;
                    $results[] = [
                        'sku' => $row['sku'],
                        'sku_code' => $row['sku_code'],
                        'success' => false,
                        'error' => $lastError,
                    ];
                }
            }
        }

        return [
            'ok' => $pushed > 0 && $failed === 0,
            'pushed' => $pushed,
            'failed' => $failed,
            'error_message' => $failed > 0 ? $lastError : null,
            'results' => $results,
        ];
    }

    /**
     * Shein's wording when a skuCode no longer exists (listing removed / code replaced), from price/save and full-detail.
     */
    public static function isDeadSkuCodeMessage(string $message): bool
    {
        $m = mb_strtolower($message);

        return str_contains($m, 'sku does not exist')
            || str_contains($m, 'does not belong to the current supplier')
            || str_contains($message, '商品SKU不存在')
            || str_contains($message, '并非当前供应商')
            || str_contains($m, 'invalid skucode')
            || str_contains($message, '无效的skuCode');
    }

    private function resolvePlatformSkuCodeForPricePush(string $sellerSku): string
    {
        $hit = $this->resolvePlatformSkuCodesForSellerSkus([$sellerSku], [], true);
        $norm = ShopifySku::normalizeSkuForShopifyLookup($sellerSku);

        return trim((string) ($hit[$norm]['sku_code'] ?? $hit[$sellerSku]['sku_code'] ?? ''));
    }

    /**
     * @return array{shop: float, sale: float}
     */
    private function sheinListedPricesForSku(string $sku): array
    {
        $norm = $this->normalizeSellerSku($sku);
        $shop = 0.0;
        $sale = 0.0;
        $row = $norm !== '' ? ($this->pricingRowsByNorm()[$norm] ?? null) : null;
        if ($row) {
            $shop = max((float) ($row->original_price ?? 0), (float) ($row->price ?? 0));
            $sale = (float) ($row->special_offer_price ?? 0);
        }
        $metric = $norm !== '' ? ($this->metricRowsByNorm()[$norm] ?? null) : null;
        if ($metric) {
            if ($shop <= 0) {
                $shop = max((float) ($metric->retail_price ?? 0), (float) ($metric->price ?? 0));
            }
            if ($sale <= 0) {
                $sale = (float) ($metric->price ?? 0);
            }
        }

        return ['shop' => $shop, 'sale' => $sale];
    }

    private function persistLocalSheinPushedPrice(string $sku, float $sale, float $shop): void
    {
        $sale = round(max(0, $sale), 2);
        $shop = round(max($shop, $sale), 2);
        $norm = $this->normalizeSellerSku($sku);
        if ($norm === '') {
            return;
        }

        $row = $this->pricingRowsByNorm()[$norm] ?? null;
        if ($row) {
            $row->special_offer_price = $sale;
            $row->price = $shop;
            if ((float) ($row->original_price ?? 0) < $shop) {
                $row->original_price = $shop;
            }
            $row->save();
        } elseif (Schema::hasTable('shein_pricing_prices')) {
            $row = SheinPricingPrice::query()->create([
                'sku' => $sku,
                'price' => $shop,
                'original_price' => $shop,
                'special_offer_price' => $sale,
                'shein_stock' => 0,
            ]);
            $this->pricingRowByNorm[$norm] = $row;
        }

        $metric = $this->metricRowsByNorm()[$norm] ?? $this->safeSheinMetricFindBySku($sku);
        if ($metric) {
            $metric->price = $sale;
            if (Schema::hasColumn('shein_metrics', 'retail_price') && (float) ($metric->retail_price ?? 0) < $shop) {
                $metric->retail_price = $shop;
            }
            $metric->save();
            $this->metricRowByNorm[$norm] = $metric;
        }
    }

    /**
     * @return array<string, SheinPricingPrice>
     */
    private function pricingRowsByNorm(): array
    {
        if ($this->pricingRowByNorm !== null) {
            return $this->pricingRowByNorm;
        }
        $this->pricingRowByNorm = [];
        if (! Schema::hasTable('shein_pricing_prices')) {
            return $this->pricingRowByNorm;
        }
        foreach (SheinPricingPrice::query()->get() as $row) {
            $n = $this->normalizeSellerSku((string) $row->sku);
            if ($n !== '' && ! isset($this->pricingRowByNorm[$n])) {
                $this->pricingRowByNorm[$n] = $row;
            }
        }

        return $this->pricingRowByNorm;
    }

    /**
     * @return array<string, SheinMetric>
     */
    private function metricRowsByNorm(): array
    {
        if ($this->metricRowByNorm !== null) {
            return $this->metricRowByNorm;
        }
        $this->metricRowByNorm = [];
        if (! $this->metricsTableExists()) {
            return $this->metricRowByNorm;
        }
        foreach (SheinMetric::query()->get() as $row) {
            $n = $this->normalizeSellerSku((string) $row->sku);
            if ($n !== '' && ! isset($this->metricRowByNorm[$n])) {
                $this->metricRowByNorm[$n] = $row;
            }
        }

        return $this->metricRowByNorm;
    }

    private function normalizeSellerSku(string $sku): string
    {
        $sku = str_replace(["\xC2\xA0", "\xE2\x80\xAF", "\xA0"], ' ', trim($sku));
        $clean = @iconv('UTF-8', 'UTF-8//IGNORE', $sku);

        return trim(strtoupper(preg_replace('/\s+/u', ' ', $clean !== false ? $clean : $sku)));
    }

    /**
     * Bulk inventory push (up to 100 SKUs per Shein API request).
     * changeInventoryQuantity is the absolute target qty (not a delta).
     *
     * @param  list<array{seller_part_number?: string, sku?: string, sku_code?: string, quantity: int|string, warehouse_code?: string}>  $items
     * @return array{ok: bool, pushed: int, failed: int, blocked_by_cloudflare: bool, error_message: ?string, results: list<array<string, mixed>>}
     */
    public function updateItemInventoryBulk(array $items, bool $isRetry = false): array
    {
        $results = [];
        $pushed = 0;
        $failed = 0;
        $lastError = null;

        if (! $this->isConfigured()) {
            return [
                'ok' => false,
                'pushed' => 0,
                'failed' => count($items),
                'blocked_by_cloudflare' => false,
                'error_message' => 'Configure SHEIN_OPEN_KEY_ID and SHEIN_SECRET_KEY in .env.',
                'results' => [],
            ];
        }

        $warehouse = $this->resolveWarehouseCode();
        if ($warehouse === null || $warehouse === '') {
            return [
                'ok' => false,
                'pushed' => 0,
                'failed' => count($items),
                'blocked_by_cloudflare' => false,
                'error_message' => 'No Shein warehouse found. Set SHEIN_WAREHOUSE_CODE or ensure warehouse/list works.',
                'results' => [],
            ];
        }

        $endpoint = (string) config(
            'services.shein.stock_update_path',
            '/open-api/gsp/goods/change-inventory'
        );

        $normalized = [];
        foreach ($items as $i) {
            $sku = trim((string) ($i['seller_part_number'] ?? $i['sku'] ?? ''));
            $qty = max(0, (int) ($i['quantity'] ?? 0));
            $skuCode = trim((string) ($i['sku_code'] ?? ''));
            if ($skuCode === '' && $sku !== '') {
                $skuCode = $this->resolveSheinSkuCode($sku);
            }
            $wh = trim((string) ($i['warehouse_code'] ?? '')) ?: $warehouse;
            if ($sku === '' || ! $this->isPlatformSkuCode($skuCode, $sku)) {
                $failed++;
                $lastError = 'Missing Shein skuCode (seller SKU cannot be pushed)';
                $results[] = [
                    'seller_part_number' => $sku,
                    'success' => false,
                    'status' => 0,
                    'error' => $lastError,
                    'raw' => null,
                ];

                continue;
            }
            $normalized[] = [
                'sku' => $sku,
                'sku_code' => $skuCode,
                'quantity' => $qty,
                'warehouse_code' => $wh,
            ];
        }

        foreach (array_chunk($normalized, 100) as $chunk) {
            $requests = [];
            foreach ($chunk as $row) {
                $requests[] = [
                    'changeInventoryQuantity' => $row['quantity'],
                    'skuCode' => $row['sku_code'],
                    'warehouseCode' => $row['warehouse_code'],
                ];
            }

            $payload = [
                'systemName' => 'openapi',
                'updateSkuInventoryQuantityRequests' => $requests,
            ];

            try {
                $response = Http::withoutVerifying()
                    ->timeout(90)
                    ->withHeaders($this->buildSheinAuthHeaders($endpoint))
                    ->post($this->baseUrl.$endpoint, $payload);

                $json = is_array($response->json()) ? $response->json() : null;
                $successCodes = [];
                foreach (($json['info']['successList'] ?? []) as $okRow) {
                    if (is_array($okRow) && ! empty($okRow['skuCode'])) {
                        $successCodes[trim((string) $okRow['skuCode'])] = true;
                    }
                }
                $failedByCode = [];
                foreach (($json['info']['failedList'] ?? []) as $failRow) {
                    if (! is_array($failRow)) {
                        continue;
                    }
                    $c = trim((string) ($failRow['skuCode'] ?? ''));
                    if ($c !== '') {
                        $failedByCode[$c] = (string) ($failRow['reason'] ?? $failRow['msg'] ?? $failRow['code'] ?? 'failed');
                    }
                }

                $httpOk = $response->successful() && $this->sheinResponseIndicatesSuccess($json);
                if (! $httpOk && $successCodes === [] && $failedByCode === []) {
                    $lastError = $this->sheinExtractErrorMessage($json) ?: ('HTTP '.$response->status());
                    foreach ($chunk as $row) {
                        $failed++;
                        $results[] = [
                            'seller_part_number' => $row['sku'],
                            'success' => false,
                            'status' => $response->status(),
                            'error' => $lastError,
                            'raw' => $json,
                        ];
                    }

                    continue;
                }

                foreach ($chunk as $row) {
                    $code = $row['sku_code'];
                    if (isset($failedByCode[$code])) {
                        $err = $failedByCode[$code];
                        $failed++;
                        $lastError = $err;
                        $results[] = [
                            'seller_part_number' => $row['sku'],
                            'success' => false,
                            'status' => $response->status(),
                            'error' => $err,
                            'raw' => $json,
                        ];

                        continue;
                    }

                    // successList hit, or HTTP OK with empty failedList (treat chunk as success)
                    $okRow = isset($successCodes[$code])
                        || ($httpOk && $failedByCode === []);
                    if ($okRow) {
                        $pushed++;
                        $results[] = [
                            'seller_part_number' => $row['sku'],
                            'success' => true,
                            'status' => 200,
                            'error' => null,
                            'raw' => null,
                        ];

                        continue;
                    }

                    $err = $lastError ?: 'Shein inventory update failed';
                    $failed++;
                    $lastError = $err;
                    $results[] = [
                        'seller_part_number' => $row['sku'],
                        'success' => false,
                        'status' => $response->status(),
                        'error' => $err,
                        'raw' => $json,
                    ];
                }
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                Log::error('Shein updateItemInventoryBulk exception', ['error' => $lastError]);
                foreach ($chunk as $row) {
                    $failed++;
                    $results[] = [
                        'seller_part_number' => $row['sku'],
                        'success' => false,
                        'status' => 0,
                        'error' => $lastError,
                        'raw' => null,
                    ];
                }
            }
        }

        // Shein answers "Product SKU does not exist -- SKC is not owned by the current supplier" when the stored code is
        // not a live skuCode (a leftover / replaced listing, or an SKC name saved as the code). Forget that code, look the
        // real skuCode up on Shein by seller SKU and push those rows once more.
        if (! $isRetry) {
            $retryItems = [];
            $retrySkus = [];
            $codeBySku = [];
            foreach ($normalized as $row) {
                $codeBySku[$row['sku']] = $row;
            }
            foreach ($results as $res) {
                $sku = (string) ($res['seller_part_number'] ?? '');
                if (! empty($res['success']) || $sku === '' || ! isset($codeBySku[$sku]) || ! self::isDeadSkuCodeMessage((string) ($res['error'] ?? ''))) {
                    continue;
                }
                $this->deadSkuCodes[strtoupper($codeBySku[$sku]['sku_code'])] = true;
                $retrySkus[$sku] = $codeBySku[$sku];
            }
            if ($retrySkus !== []) {
                $fresh = $this->resolvePlatformSkuCodesForSellerSkus(array_keys($retrySkus), [], true);
                foreach ($retrySkus as $sku => $row) {
                    $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
                    $newCode = trim((string) (($norm !== '' ? ($fresh[$norm]['sku_code'] ?? null) : null) ?? ($fresh[$sku]['sku_code'] ?? '')));
                    if ($newCode === '' || strcasecmp($newCode, $row['sku_code']) === 0 || ! $this->isPlatformSkuCode($newCode, $sku)) {
                        continue;
                    }
                    $retryItems[] = [
                        'sku' => $sku,
                        'sku_code' => $newCode,
                        'quantity' => $row['quantity'],
                        'warehouse_code' => (string) (($norm !== '' ? ($fresh[$norm]['warehouse_code'] ?? '') : '') ?: $row['warehouse_code']),
                    ];
                }
                if ($retryItems !== []) {
                    $again = $this->updateItemInventoryBulk($retryItems, true);
                    $bySku = [];
                    foreach ((array) ($again['results'] ?? []) as $res) {
                        $bySku[(string) ($res['seller_part_number'] ?? '')] = $res;
                    }
                    foreach ($results as $i => $res) {
                        $sku = (string) ($res['seller_part_number'] ?? '');
                        if (empty($res['success']) && isset($bySku[$sku]) && in_array($sku, array_column($retryItems, 'sku'), true)) {
                            $results[$i] = $bySku[$sku];
                            $failed--;
                            if (! empty($bySku[$sku]['success'])) {
                                $pushed++;
                            } else {
                                $failed++;
                                $lastError = (string) ($bySku[$sku]['error'] ?? $lastError);
                            }
                        }
                    }
                    if ($pushed > 0 && $failed === 0) {
                        $lastError = null;
                    }
                }
            }
        }

        return [
            'ok' => $pushed > 0,
            'pushed' => $pushed,
            'failed' => $failed,
            'blocked_by_cloudflare' => false,
            'error_message' => $lastError,
            'results' => $results,
            'warehouse_code' => $warehouse,
        ];
    }

    /**
     * Available express channels for seller-fulfill shipping.
     * POST /open-api/order/express-channel
     *
     * @return array{success: bool, message?: string, channels?: list<array{site: string, express_id_code: string, express_channel_code: string}>}
     */
    public function getExpressChannels(bool $useCache = true): array
    {
        $cacheKey = 'shein:express-channels:v1';
        if ($useCache) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && isset($cached['channels'])) {
                return $cached;
            }
        }

        try {
            $json = $this->sheinApiPost('/open-api/order/express-channel', []);
        } catch (\Throwable $e) {
            Log::warning('Shein getExpressChannels failed', ['error' => $e->getMessage()]);

            return ['success' => false, 'message' => $e->getMessage(), 'channels' => []];
        }

        $info = is_array($json['info'] ?? null) ? $json['info'] : [];
        $rawChannels = $info['expressChannels'] ?? $info['express_channels'] ?? [];
        if (! is_array($rawChannels)) {
            $rawChannels = [];
        }

        $channels = [];
        foreach ($rawChannels as $row) {
            if (! is_array($row)) {
                continue;
            }
            $code = trim((string) ($row['expressIdCode'] ?? $row['express_id_code'] ?? ''));
            if ($code === '') {
                continue;
            }
            $channels[] = [
                'site' => trim((string) ($row['site'] ?? '')),
                'express_id_code' => $code,
                'express_channel_code' => trim((string) ($row['expressChannelCode'] ?? $row['express_channel_code'] ?? '')),
            ];
        }

        $result = [
            'success' => true,
            'channels' => $channels,
            'message' => count($channels).' express channel(s).',
        ];
        Cache::put($cacheKey, $result, now()->addHours(6));

        return $result;
    }

    /**
     * Map a Shopify / common carrier name to a Shein expressIdCode from express-channel.
     */
    public function resolveExpressIdCode(string $carrierHint): string
    {
        $hint = trim($carrierHint);
        $channels = $this->getExpressChannels(true);
        $list = is_array($channels['channels'] ?? null) ? $channels['channels'] : [];

        if ($list === []) {
            return $hint !== '' ? $hint : 'UPS';
        }

        $normalize = static function (string $value): string {
            $value = strtolower(trim($value));
            $value = preg_replace('/[^a-z0-9]+/', '', $value) ?? $value;

            return $value;
        };

        $hintNorm = $normalize($hint);
        $aliases = [
            'usps' => ['usps', 'unitedstatespostalservice', 'uspostal'],
            'ups' => ['ups', 'unitedparcelservice'],
            'fedex' => ['fedex', 'federalexpress'],
            'dhl' => ['dhl', 'dhlexpress', 'dhlecommerce', 'dhlecommercesolutions'],
            'ontrac' => ['ontrac'],
            'lasership' => ['lasership', 'onfleet'],
            'amazon' => ['amazon', 'amazonlogistic', 'amazonlogistics', 'amzl'],
            'canadapost' => ['canadapost'],
            'purolator' => ['purolator'],
        ];

        // Exact / contains match against Shein expressIdCode.
        foreach ($list as $ch) {
            $code = (string) ($ch['express_id_code'] ?? '');
            $codeNorm = $normalize($code);
            if ($hintNorm !== '' && ($codeNorm === $hintNorm || str_contains($codeNorm, $hintNorm) || str_contains($hintNorm, $codeNorm))) {
                return $code;
            }
        }

        // Alias family match (e.g. Shopify "UPS®" → Shein "UPS").
        $family = null;
        foreach ($aliases as $key => $needles) {
            foreach ($needles as $needle) {
                if ($hintNorm !== '' && str_contains($hintNorm, $needle)) {
                    $family = $key;
                    break 2;
                }
            }
        }
        if ($family !== null) {
            foreach ($list as $ch) {
                $code = (string) ($ch['express_id_code'] ?? '');
                $codeNorm = $normalize($code);
                foreach ($aliases[$family] as $needle) {
                    if (str_contains($codeNorm, $needle)) {
                        return $code;
                    }
                }
            }
        }

        // Prefer a well-known carrier already on the account.
        foreach (['UPS', 'USPS', 'FedEx', 'DHL', 'Amazon Logistic'] as $preferred) {
            foreach ($list as $ch) {
                $code = (string) ($ch['express_id_code'] ?? '');
                if (strcasecmp($code, $preferred) === 0) {
                    return $code;
                }
            }
        }

        // Last resort: first channel, or the original hint.
        if ($hint !== '') {
            return $hint;
        }

        return (string) ($list[0]['express_id_code'] ?? 'UPS');
    }

    /**
     * Upload tracking / mark shipped on Shein (seller fulfill).
     * POST /open-api/order/import-batch-multiple-express
     *
     * @param  list<array<string, mixed>>  $items  each may include goods_id / shein_item_number / goodsId
     * @return array{success: bool, message: string, express_id_code?: string, raw?: array<string, mixed>}
     */
    public function shipOrder(
        string $orderNumber,
        string $trackingNumber,
        string $shipCarrier,
        string $shipService,
        array $items
    ): array {
        $orderNumber = trim($orderNumber);
        $trackingNumber = trim($trackingNumber);
        if ($orderNumber === '' || $trackingNumber === '') {
            return ['success' => false, 'message' => 'Order number and tracking number are required.'];
        }

        $goodsIds = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $gid = $item['goods_id'] ?? $item['goodsId'] ?? $item['shein_item_number'] ?? null;
            if ($gid === null || $gid === '') {
                continue;
            }
            // goodsId must be numeric for Shein; skip skuCodes mistakenly passed as id.
            if (! is_numeric($gid)) {
                continue;
            }
            $goodsIds[] = (int) $gid;
        }
        $goodsIds = array_values(array_unique($goodsIds));

        if ($goodsIds === []) {
            return [
                'success' => false,
                'message' => 'No Shein goodsId found on order lines. Pull the order from Shein, then retry tracking push.',
            ];
        }

        $expressIdCode = $this->resolveExpressIdCode($shipCarrier !== '' ? $shipCarrier : $shipService);
        $infoList = [];
        foreach ($goodsIds as $goodsId) {
            $infoList[] = [
                'expressCode' => $trackingNumber,
                'expressIdCode' => $expressIdCode,
                'goodsId' => $goodsId,
                'status' => 2, // 2 = update waybill
            ];
        }

        $endpoint = '/open-api/order/import-batch-multiple-express';

        try {
            $json = $this->sheinApiPost($endpoint, [
                'orderNo' => $orderNumber,
                'infoList' => $infoList,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Shein shipOrder failed', [
                'order' => $orderNumber,
                'tracking' => $trackingNumber,
                'carrier' => $expressIdCode,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'message' => $e->getMessage(),
                'express_id_code' => $expressIdCode,
            ];
        }

        // Partial success: code=0 but info contains rows with errorMsg.
        $info = $json['info'] ?? $json['Info'] ?? [];
        $errors = [];
        if (is_array($info)) {
            foreach ($info as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $err = trim((string) ($row['errorMsg'] ?? $row['error_msg'] ?? $row['msg'] ?? ''));
                if ($err !== '') {
                    $gid = $row['goodsId'] ?? $row['goods_id'] ?? '?';
                    $errors[] = "goodsId {$gid}: {$err}";
                }
            }
        }

        if ($errors !== []) {
            // If every line failed → overall failure; otherwise partial success.
            $failedCount = count($errors);
            $total = count($infoList);
            if ($failedCount >= $total) {
                return [
                    'success' => false,
                    'message' => 'Shein rejected tracking: '.implode('; ', $errors),
                    'express_id_code' => $expressIdCode,
                    'raw' => $json,
                ];
            }

            Log::warning('Shein shipOrder partial failure', [
                'order' => $orderNumber,
                'errors' => $errors,
            ]);
        }

        Log::info('Shein shipOrder: tracking uploaded', [
            'order' => $orderNumber,
            'tracking' => $trackingNumber,
            'express_id_code' => $expressIdCode,
            'goods_ids' => $goodsIds,
        ]);

        return [
            'success' => true,
            'message' => "Tracking {$trackingNumber} uploaded to Shein ({$expressIdCode}).",
            'express_id_code' => $expressIdCode,
            'raw' => $json,
        ];
    }

    /**
     * Unread seller IM / message-center count, if SHEIN exposes it on this account.
     *
     * @return array{success: bool, count: int, possible: bool, message?: string}
     */
    public function getPendingMessageCount(): array
    {
        $paths = [
            '/open-api/message/unread-count',
            '/open-api/cs/im/unread',
            '/open-api/im/conversation/unread-count',
            '/open-api/openapi-business-backend/message/unread',
        ];
        $last = 'No possible API';

        foreach ($paths as $path) {
            try {
                $json = $this->sheinApiPost($path, []);
            } catch (\Throwable $e) {
                $last = $e->getMessage();
                continue;
            }
            $info = is_array($json['info'] ?? null) ? $json['info'] : $json;
            foreach (['unreadCount', 'unread_count', 'count', 'total', 'unReadCount'] as $key) {
                if (isset($info[$key]) && is_numeric($info[$key])) {
                    return ['success' => true, 'count' => (int) $info[$key], 'possible' => true];
                }
            }
        }

        return ['success' => false, 'count' => 0, 'possible' => false, 'message' => $last];
    }

    /**
     * Convert a public image URL to a Shein-hosted URL.
     * POST /open-api/goods/transform-pic
     */
    public function transformListingImage(string $url, int $imageType = 2): ?string
    {
        $url = trim(str_replace(' ', '%20', $url));
        if ($url === '') {
            return null;
        }
        if (! preg_match('#^https?://#i', $url)) {
            $this->imageErrors[] = $url.': not a public http(s) image URL';

            return null;
        }

        try {
            $json = $this->sheinApiPost('/open-api/goods/transform-pic', [
                'image_type' => $imageType,
                'original_url' => $url,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Shein transform-pic failed', ['url' => $url, 'error' => $e->getMessage()]);
            $this->imageErrors[] = $url.': '.$e->getMessage();

            return null;
        }

        $info = is_array($json['info'] ?? null) ? $json['info'] : [];
        $transformed = trim((string) ($info['transformed'] ?? $info['imageUrl'] ?? $info['image_url'] ?? ''));
        if ($transformed === '') {
            $reason = trim((string) ($info['failure_reason'] ?? $info['msg'] ?? $json['msg'] ?? ''));
            Log::warning('Shein transform-pic empty', [
                'url' => $url,
                'reason' => $reason !== '' ? $reason : null,
            ]);
            $this->imageErrors[] = $url.': '.($reason !== '' ? $reason : 'Shein returned no hosted image');

            return null;
        }

        return $transformed;
    }

    /** @var list<string> "url: reason" for every image Shein did not take since the last reset */
    private array $imageErrors = [];

    public function resetImageErrors(): void
    {
        $this->imageErrors = [];
    }

    /** @return list<string> */
    public function lastImageErrors(): array
    {
        return array_values(array_unique($this->imageErrors));
    }

    /**
     * Upload listing images: first is main (type 1), the rest are detail (type 2).
     *
     * @param  list<string>  $urls
     * @return list<array{image_sort: int, image_type: string, image_url: string}>
     */
    public function uploadListingImages(array $urls): array
    {
        $out = [];
        $sort = 1;
        foreach (array_values($urls) as $i => $url) {
            $type = $i === 0 ? 1 : 2;
            $hosted = $this->transformListingImage((string) $url, $type);
            if ($hosted === null) {
                continue;
            }
            $out[] = [
                'image_sort' => $sort,
                'image_type' => (string) $type,
                'image_url' => $hosted,
            ];
            $sort++;
        }

        if (count($out) === 1) {
            $dup = $this->transformListingImage((string) ($urls[0] ?? ''), 2);
            if ($dup !== null) {
                $out[] = [
                    'image_sort' => 2,
                    'image_type' => '2',
                    'image_url' => $dup,
                ];
            } else {
                $out[] = [
                    'image_sort' => 2,
                    'image_type' => '2',
                    'image_url' => $out[0]['image_url'],
                ];
            }
        }

        return $out;
    }

    /**
     * Create or edit a Shein product.
     * POST /open-api/goods/product/publishOrEdit
     *
     * @param  array<string, mixed>  $payload
     * @return array{success: bool, message: string, spu_name?: string, sku_code?: string, info?: array<string, mixed>}
     */
    public function publishOrEditProduct(array $payload): array
    {
        // Seller Hub → Supply and Sales Information has a mandatory "SKU Image" per SKC: the product's main image. It is
        // added to every SKC that has none (new listings and every edit, so updating images keeps it too). Shein's image
        // type for it is tried from SHEIN_SKU_IMAGE_TYPES (the one that worked last time first); an answer that refuses
        // the image falls back to the next type and finally to the plain payload, so a publish is never worse than before.
        // Every configured type is sent at once (the main image repeated under each), so whichever one Shein reads as the
        // SKU image is there. A refusal about the picture falls back to one type at a time and finally to the plain payload.
        $types = $this->skuImageTypes();
        $attempts = [];
        $all = self::withSkuImage($payload, $types);
        if ($all === null) {
            // Nothing to add (the SKC already has its SKU image, or there is no image): send as it is.
            return $this->sendPublishOrEdit($payload);
        }
        $attempts['all'] = $all;
        if (count($types) > 1) {
            foreach ($types as $type) {
                $one = self::withSkuImage($payload, [$type]);
                if ($one !== null) {
                    $attempts[$type] = $one;
                }
            }
        }

        foreach ($attempts as $label => $variant) {
            $result = $this->sendPublishOrEdit($variant);
            if (! empty($result['success'])) {
                $result['message'] = rtrim((string) ($result['message'] ?? '')).' The main image was also sent as the SKU image (image type '.($label === 'all' ? implode(' + ', $types) : $label).').';

                return $result;
            }
            $text = mb_strtolower(implode(' | ', array_map('strval', (array) ($result['validation'] ?? []))).' '.(string) ($result['message'] ?? ''));
            Log::warning('Shein publishOrEdit with SKU image type '.$label.' was not accepted', ['message' => mb_substr($text, 0, 800)]);
            if (! preg_match('/image|picture|photo|\bimg\b/u', $text)) {
                // Not about the picture: the same answer the plain payload would get.
                return $result;
            }
        }

        return $this->sendPublishOrEdit($payload);
    }

    /** Shein image types sent for the "SKU Image" of Seller Hub (SHEIN_SKU_IMAGE_TYPES, comma separated). */
    private function skuImageTypes(): array
    {
        $configured = trim((string) config('services.shein.sku_image_types', '6,5'));

        return array_values(array_unique(array_filter(array_map('intval', preg_split('/[\s,;]+/', $configured) ?: []), static fn ($t) => $t > 0)));
    }

    /**
     * The payload with the main image of every SKC repeated as its SKU image of this type; null when no SKC needs one.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    private static function withSkuImage(array $payload, array $types): ?array
    {
        $changed = false;
        foreach ((array) ($payload['skc_list'] ?? []) as $i => $skc) {
            $list = is_array($skc['image_info']['image_info_list'] ?? null) ? $skc['image_info']['image_info_list'] : [];
            if ($list === []) {
                continue;
            }
            $present = [];
            $main = '';
            foreach ($list as $row) {
                $rowType = (int) ($row['image_type'] ?? 0);
                if ($rowType === 1 && $main === '') {
                    $main = trim((string) ($row['image_url'] ?? ''));
                }
                $present[$rowType] = true;
            }
            if ($main === '') {
                $main = trim((string) ($list[0]['image_url'] ?? ''));
            }
            if ($main === '') {
                continue;
            }
            foreach ($types as $type) {
                if (isset($present[$type])) {
                    continue;
                }
                $payload['skc_list'][$i]['image_info']['image_info_list'][] = [
                    'image_sort' => 1,
                    'image_type' => (string) $type,
                    'image_url' => $main,
                ];
                $changed = true;
            }
        }

        return $changed ? $payload : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{success: bool, message: string, spu_name?: string, sku_code?: string, info?: array<string, mixed>}
     */
    private function sendPublishOrEdit(array $payload): array
    {
        try {
            $json = $this->sheinApiPost('/open-api/goods/product/publishOrEdit', $payload);
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }

        $info = is_array($json['info'] ?? null) ? $json['info'] : [];
        $spu = $this->firstNestedString($info, [
            'spu_name', 'spuName', 'spu', 'product_spu', 'productSpu',
        ]);
        $skuCode = $this->firstNestedString($info, [
            'sku_code', 'skuCode', 'shein_sku_code', 'skc', 'skc_name',
        ]);

        // Shein returns code 0 / "OK" even when validation failed; the real verdict is info.success
        // and the field-level messages in pre_valid_result / mcc_valid_result. Notices such as
        // "Sensitive words have been automatically removed" ride along without failing the call.
        $notices = [];
        $validation = [];
        foreach (self::publishValidationMessages($info) as $line) {
            if (self::isPublishNotice($line)) {
                $notices[] = $line;
            } else {
                $validation[] = $line;
            }
        }
        $isEdit = (int) ($payload['edit_type'] ?? 0) === 1;
        $declaredSuccess = $info['success'] ?? null;
        $failed = $declaredSuccess === false || $declaredSuccess === 'false' || $declaredSuccess === 0 || $declaredSuccess === '0'
            || ($declaredSuccess === null && $spu === '' && $skuCode === '' && $validation !== []);
        if ($failed) {
            $reason = $validation !== [] ? implode(' | ', $validation) : trim((string) ($json['msg'] ?? 'validation failed'));
            if ($notices !== []) {
                $reason .= ' (Shein also noted: '.implode(' | ', $notices).')';
            }

            return [
                'success' => false,
                'message' => ($isEdit ? 'Shein did not accept the edit: ' : 'Shein did not create the product: ').$reason,
                'validation' => $validation,
                'notices' => $notices,
                'info' => $info,
            ];
        }
        if ($spu === '' && $skuCode === '' && $isEdit && $validation === []) {
            $spu = trim((string) ($payload['spu_name'] ?? ''));
        }
        if ($spu === '' && $skuCode === '') {
            return [
                'success' => false,
                'message' => 'Shein answered OK but returned no SPU/SKU code, so the product was not '.($isEdit ? 'updated.' : 'created.')
                    .($validation !== [] ? ' '.implode(' | ', $validation) : ''),
                'validation' => $validation,
                'notices' => $notices,
                'info' => $info,
            ];
        }

        Log::info('Shein publishOrEdit accepted', [
            'supplier_code' => $payload['supplier_code'] ?? null,
            'spu' => $spu,
            'sku_code' => $skuCode,
            'info' => mb_substr(json_encode($info, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '', 0, 4000),
        ]);

        $ids = array_filter(['SPU '.$spu => $spu !== '', 'SKC/SKU '.$skuCode => $skuCode !== '']);

        return [
            'success' => true,
            'message' => 'Shein accepted the product ('.implode(', ', array_keys($ids)).'). '
                .'New products go through Shein\'s review before they show in Seller Hub; search Product List by that SPU code.'
                // Shein keeps a product as a DRAFT in Seller Hub when it still reports missing fields: say which.
                .($validation !== [] ? ' Shein still reports (the product may stay a draft in Seller Hub until fixed): '.implode(' | ', array_slice($validation, 0, 8)).'.' : '')
                .($notices !== [] ? ' Shein note: '.implode(' | ', $notices) : ''),
            'warnings' => $validation,
            'spu_name' => $spu !== '' ? $spu : null,
            'sku_code' => $skuCode !== '' ? $skuCode : null,
            'notices' => $notices,
            'info' => $info,
        ];
    }

    /** Informational publishOrEdit lines (Shein already fixed the content itself), not rejections. */
    public static function isPublishNotice(string $line): bool
    {
        $m = mb_strtolower($line);

        return str_contains($m, 'automatically removed')
            || str_contains($m, 'auto removed')
            || str_contains($m, 'automatically deleted')
            || str_contains($m, '已自动')
            || (str_contains($m, 'sensitive word') && str_contains($m, 'removed'));
    }

    /**
     * Flatten publishOrEdit validation feedback ("module/form: message") from pre_valid_result,
     * mcc_valid_result and any loose messages/errors arrays.
     *
     * @param  array<string, mixed>  $info
     * @return list<string>
     */
    public static function publishValidationMessages(array $info): array
    {
        $out = [];
        foreach (['pre_valid_result', 'mcc_valid_result', 'valid_result', 'errors', 'messages'] as $key) {
            $block = $info[$key] ?? null;
            if (is_string($block) && trim($block) !== '') {
                $out[] = trim($block);
                continue;
            }
            if (! is_array($block)) {
                continue;
            }
            foreach ($block as $row) {
                if (is_string($row)) {
                    if (trim($row) !== '') {
                        $out[] = trim($row);
                    }
                    continue;
                }
                if (! is_array($row)) {
                    continue;
                }
                $label = trim(implode('/', array_filter([
                    trim((string) ($row['module'] ?? '')),
                    trim((string) ($row['form'] ?? $row['field'] ?? '')),
                ])));
                $messages = $row['messages'] ?? $row['message'] ?? $row['msg'] ?? [];
                $messages = is_array($messages) ? $messages : [$messages];
                foreach ($messages as $msg) {
                    $msg = trim((string) $msg);
                    if ($msg === '') {
                        continue;
                    }
                    $out[] = $label !== '' ? $label.': '.$msg : $msg;
                }
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * Search leaf categories from POST /open-api/goods/query-category-tree.
     *
     * @return array{success: bool, categories: list<array{id: string, path: string, name: string, product_type_id: int}>, message?: string}
     */
    public function searchListingCategories(string $query, string $title = ''): array
    {
        $q = trim($query !== '' ? $query : $title);
        try {
            $leaves = $this->listingCategoryLeaves();
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'categories' => [],
                'message' => 'Shein category tree failed: '.$e->getMessage(),
            ];
        }

        if ($leaves === []) {
            return [
                'success' => false,
                'categories' => [],
                'message' => 'Shein returned no categories. Confirm the Open API goods permission is approved.',
            ];
        }

        if ($q === '') {
            return ['success' => true, 'categories' => array_slice($leaves, 0, 25)];
        }

        $qLower = mb_strtolower($q);
        $words = preg_split('/\s+/', $qLower) ?: [];
        $scored = [];
        foreach ($leaves as $leaf) {
            $hay = mb_strtolower((string) ($leaf['path'] ?? ''));
            $score = 0;
            if ($hay !== '' && str_contains($hay, $qLower)) {
                $score += 12;
            }
            foreach ($words as $word) {
                if ($word !== '' && str_contains($hay, $word)) {
                    $score += 2;
                }
            }
            if ($score > 0) {
                $scored[] = $leaf + ['_score' => $score];
            }
        }
        usort($scored, static fn ($a, $b) => ($b['_score'] ?? 0) <=> ($a['_score'] ?? 0));

        $out = [];
        foreach (array_slice($scored, 0, 25) as $row) {
            unset($row['_score']);
            $out[] = $row;
        }

        return ['success' => true, 'categories' => $out];
    }

    /**
     * @return array{id: string, path: string, name: string, product_type_id: int}|null
     */
    public function findListingCategory(int $categoryId): ?array
    {
        if ($categoryId <= 0) {
            return null;
        }
        foreach ($this->listingCategoryLeaves() as $leaf) {
            if ((int) ($leaf['id'] ?? 0) === $categoryId) {
                return $leaf;
            }
        }

        return null;
    }

    /**
     * Required / sale attributes for a Shein product_type_id.
     *
     * @return array{sale: list<array<string, mixed>>, product: list<array<string, mixed>>}
     */
    public function listingAttributeTemplate(int $productTypeId): array
    {
        $empty = ['sale' => [], 'product' => [], 'all' => []];
        if ($productTypeId <= 0) {
            return $empty;
        }

        $cacheKey = 'shein_attr_template_v3:'.$productTypeId;
        try {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && isset($cached['sale'], $cached['product'], $cached['all'])) {
                return $cached;
            }
        } catch (\Throwable) {
        }

        try {
            $json = $this->sheinApiPost('/open-api/goods/query-attribute-template', [
                'product_type_id_list' => [$productTypeId],
            ]);
        } catch (\Throwable $e) {
            Log::warning('Shein query-attribute-template failed', [
                'product_type_id' => $productTypeId,
                'error' => $e->getMessage(),
            ]);

            return $empty;
        }

        $rows = $json['info']['data'] ?? $json['info'] ?? [];
        if (! is_array($rows)) {
            return $empty;
        }
        $infos = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $list = $row['attribute_infos'] ?? $row['attributeInfos'] ?? null;
            if (is_array($list)) {
                $infos = $list;
                break;
            }
        }

        $sale = [];
        $product = [];
        $all = [];
        foreach ($infos as $attr) {
            if (! is_array($attr)) {
                continue;
            }
            $label = (int) ($attr['attribute_label'] ?? $attr['attributeLabel'] ?? 0);
            $mode = (int) ($attr['attribute_mode'] ?? $attr['attributeMode'] ?? 0);
            $status = (int) ($attr['attribute_status'] ?? $attr['attributeStatus'] ?? 0);
            $name = mb_strtolower(trim((string) ($attr['attribute_name'] ?? $attr['attributeName'] ?? $attr['attribute_name_en'] ?? '')));
            if ($mode === 2) {
                $sale[] = $attr;
                continue;
            }
            // Every non-sale field of the category: the publish fills the ones it has data for.
            $all[] = $attr;
            if ($status === 3 || $label === 1 || str_contains($name, 'model')) {
                $product[] = $attr;
            }
        }

        $out = ['sale' => $sale, 'product' => $product, 'all' => $all];
        try {
            Cache::put($cacheKey, $out, now()->addHours(12));
        } catch (\Throwable) {
        }

        return $out;
    }

    public function listingBrandCode(?string $preferred = null): string
    {
        $configured = trim((string) config('services.shein.brand_code', ''));
        if ($configured !== '') {
            return $configured;
        }

        $brands = $this->listingBrands();
        $needles = array_values(array_filter([
            trim((string) $preferred),
            trim((string) config('listing_manager.default_brand', '')),
            '5 core',
            '5core',
        ], static fn ($v) => $v !== ''));

        foreach ($needles as $needle) {
            $n = mb_strtolower($needle);
            foreach ($brands as $brand) {
                $code = (string) ($brand['code'] ?? '');
                $name = mb_strtolower((string) ($brand['name'] ?? ''));
                if ($code !== '' && ($code === $needle || ($name !== '' && str_contains($name, $n)))) {
                    return $code;
                }
            }
        }

        return (string) ($brands[0]['code'] ?? '');
    }

    public function listingWarehouseId(): ?string
    {
        $code = $this->resolveWarehouseCode();

        return $code !== null && $code !== '' ? $code : null;
    }

    /**
     * Pull category / brand / product type from a listed sibling's full-detail.
     *
     * @return array{category_id: int, product_type_id: int, brand_code: string, path: string}
     */
    public function taxonomyFromListedProduct(string $skuOrCode): array
    {
        $empty = ['category_id' => 0, 'product_type_id' => 0, 'brand_code' => '', 'path' => ''];
        $skuOrCode = trim($skuOrCode);
        if ($skuOrCode === '') {
            return $empty;
        }

        try {
            $details = $this->getProductDetails($skuOrCode);
        } catch (\Throwable $e) {
            Log::warning('Shein taxonomy lookup failed', ['sku' => $skuOrCode, 'error' => $e->getMessage()]);

            return $empty;
        }
        if (! is_array($details)) {
            return $empty;
        }

        $raw = is_array($details['raw_data'] ?? null) ? $details['raw_data'] : $details;
        $categoryId = (int) $this->firstNestedString($raw, [
            'categoryId', 'category_id', 'productCategoryId', 'product_category_id',
        ]);
        $productTypeId = (int) $this->firstNestedString($raw, [
            'productTypeId', 'product_type_id',
        ]);
        $brand = $this->firstNestedString($raw, ['brandCode', 'brand_code']);
        $path = trim((string) ($details['category'] ?? $this->firstNestedString($raw, [
            'categoryName', 'category_name',
        ])));

        if ($categoryId <= 0 && $productTypeId <= 0 && $brand === '') {
            return $empty;
        }

        return [
            'category_id' => $categoryId,
            'product_type_id' => $productTypeId,
            'brand_code' => $brand,
            'path' => $path,
        ];
    }

    /**
     * @return list<array{id: string, path: string, name: string, product_type_id: int}>
     */
    public function listingCategoryLeaves(): array
    {
        $cacheKey = 'shein_category_leaves_v1';
        try {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && $cached !== []) {
                return $cached;
            }
        } catch (\Throwable) {
        }

        $json = $this->sheinApiPost('/open-api/goods/query-category-tree', []);
        $roots = $json['info']['data'] ?? $json['info'] ?? [];
        if (! is_array($roots)) {
            return [];
        }

        $leaves = [];
        $walk = function ($nodes, array $path) use (&$walk, &$leaves): void {
            if (! is_array($nodes)) {
                return;
            }
            $list = isset($nodes['category_id']) || isset($nodes['categoryId']) ? [$nodes] : $nodes;
            foreach ($list as $node) {
                if (! is_array($node)) {
                    continue;
                }
                $id = (int) ($node['category_id'] ?? $node['categoryId'] ?? 0);
                $name = trim((string) ($node['category_name'] ?? $node['categoryName'] ?? ''));
                $nextPath = $name !== '' ? array_merge($path, [$name]) : $path;
                $children = $node['children'] ?? [];
                $isLeaf = ! empty($node['last_category']) || ! empty($node['lastCategory'])
                    || ! is_array($children) || $children === [];
                if ($isLeaf && $id > 0) {
                    $leaves[] = [
                        'id' => (string) $id,
                        'path' => implode(' > ', $nextPath),
                        'name' => $name !== '' ? $name : ('Category '.$id),
                        'product_type_id' => (int) ($node['product_type_id'] ?? $node['productTypeId'] ?? 0),
                    ];
                    continue;
                }
                if (is_array($children) && $children !== []) {
                    $walk($children, $nextPath);
                }
            }
        };
        $walk($roots, []);

        try {
            Cache::put($cacheKey, $leaves, now()->addHours(12));
        } catch (\Throwable) {
        }

        return $leaves;
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    public function listingBrands(): array
    {
        $cacheKey = 'shein_brand_list_v1';
        try {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && $cached !== []) {
                return $cached;
            }
        } catch (\Throwable) {
        }

        try {
            $json = $this->sheinApiPost('/open-api/goods/query-brand-list', []);
        } catch (\Throwable $e) {
            Log::warning('Shein query-brand-list failed', ['error' => $e->getMessage()]);

            return [];
        }

        $rows = $json['info']['data'] ?? $json['info'] ?? [];
        if (! is_array($rows)) {
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $code = trim((string) ($row['brand_code'] ?? $row['brandCode'] ?? ''));
            if ($code === '') {
                continue;
            }
            $out[] = [
                'code' => $code,
                'name' => trim((string) ($row['brand_name_en'] ?? $row['brand_name'] ?? $row['brandName'] ?? $code)),
            ];
        }

        try {
            Cache::put($cacheKey, $out, now()->addHours(12));
        } catch (\Throwable) {
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $haystack
     * @param  list<string>  $keys
     */
    private function firstNestedString(array $haystack, array $keys): string
    {
        foreach ($keys as $key) {
            if (isset($haystack[$key]) && ! is_array($haystack[$key])) {
                $value = trim((string) $haystack[$key]);
                if ($value !== '') {
                    return $value;
                }
            }
        }
        foreach ($haystack as $value) {
            if (! is_array($value)) {
                continue;
            }
            $hit = $this->firstNestedString($value, $keys);
            if ($hit !== '') {
                return $hit;
            }
        }

        return '';
    }
}

