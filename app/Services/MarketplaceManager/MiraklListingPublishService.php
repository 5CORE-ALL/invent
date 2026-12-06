<?php

namespace App\Services\MarketplaceManager;

use App\Models\BestbuyPriceData;
use App\Models\BestbuyUSAListingStatus;
use App\Models\BestbuyUsaProduct;
use App\Models\MacyProduct;
use App\Models\MacysListingStatus;
use App\Models\MacysPriceData;
use App\Models\ProductMaster;
use App\Models\PurchasingPowerListingStatus;
use App\Models\PurchasingPowerProduct;
use App\Models\ShopifySku;
use App\Support\Marketplace\LmpStdPrice;
use App\Services\BestBuyApiService;
use App\Services\MacysApiService;
use App\Services\PurchasingPowerApiService;
use App\Support\Marketplace\ChannelListingRegistry;
use App\Support\Marketplace\ListingChannelCounts;
use App\Support\Marketplace\ListingManagerAmazonHydrator;
use App\Support\Marketplace\ListingManagerImageStore;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Publish Missing L SKUs to Macy's / Best Buy / Purchasing Power via Mirakl.
 */
class MiraklListingPublishService
{
    public function __construct(
        private MacysApiService $macys,
        private BestBuyApiService $bestbuy,
        private PurchasingPowerApiService $purchasingPower
    ) {
    }

    /**
     * @param  list<string>  $skus
     * @param  array<string, mixed>  $overrides  Listing Manager draft values (title, description, price,
     *                                           quantity, images, upc, brand) that win over Product Master;
     *                                           'relist' => true re-pushes a SKU already marked listed locally.
     * @return array{success: bool, message: string, goods_id?: string, sku_id?: string, skus?: list<string>}
     */
    public function publishSkus(
        array $skus,
        string $channel,
        bool $expandSiblings = true,
        string $mode = 'variation',
        string $parentHint = '',
        ?string $categoryCode = null,
        array $overrides = []
    ): array {
        $skus = $this->uniqueSkus($skus);
        if ($skus === []) {
            return ['success' => false, 'message' => 'SKU is required.'];
        }

        $channel = $this->normalizeChannel($channel);
        $api = $this->apiFor($channel);
        $label = $this->channelLabel($channel);
        if (! $api->isConfigured()) {
            return [
                'success' => false,
                'message' => $label.' API credentials are missing. Connect the marketplace API first.',
            ];
        }

        $mode = strtolower(trim($mode)) === 'single' ? 'single' : 'variation';
        $relist = filter_var($overrides['relist'] ?? false, FILTER_VALIDATE_BOOL);
        $publishSkus = ($expandSiblings && $mode === 'variation')
            ? $this->expandToPublishableSiblings($skus, $channel)
            : $this->filterPublishable($skus, $channel, $relist, $this->overrideImages($overrides) === []);

        if ($publishSkus === []) {
            return ['success' => false, 'message' => $this->publishBlockReason($skus, $channel, $label)];
        }

        if (count($publishSkus) > 1) {
            $ok = [];
            $fail = [];
            $listed = [];
            $lastId = null;
            foreach ($publishSkus as $sku) {
                $one = $this->publishSkus([$sku], $channel, false, 'single', $parentHint, $categoryCode, $this->overridesForSku($overrides, $sku));
                if ($one['success'] ?? false) {
                    $ok[] = $one['message'] ?? ('Published '.$sku);
                    foreach ($one['skus'] ?? [$sku] as $listedSku) {
                        $listed[] = $listedSku;
                    }
                    if (! empty($one['goods_id'])) {
                        $lastId = $one['goods_id'];
                    }
                } else {
                    $fail[] = $sku.': '.($one['message'] ?? 'Publish failed');
                }
            }

            return [
                'success' => $fail === [],
                'message' => trim(implode(' ', $ok).($fail !== [] ? ' '.implode(' ', $fail) : '')),
                'goods_id' => $lastId,
                'sku_id' => $lastId,
                'skus' => array_values(array_unique($listed)),
            ];
        }

        $sku = $publishSkus[0];
        $overrides = $this->overridesForSku($overrides, $sku);
        $product = $this->findProduct($sku);
        if (! $product) {
            return ['success' => false, 'message' => 'SKU not found in product master: '.$sku];
        }

        // Listing Manager draft values take precedence over Product Master defaults.
        $title = mb_substr(trim((string) ($overrides['title'] ?? '')), 0, 150);
        if ($title === '') {
            $title = $this->resolveTitle($product, $sku);
        }
        if ($title === '') {
            return ['success' => false, 'message' => $sku.': '.\App\Support\Marketplace\VariationListingContent::titleGapMessage()];
        }

        $price = $this->resolvePrice($sku, $product, $channel);
        if ($price === null || $price <= 0) {
            return [
                'success' => false,
                'message' => 'Set Std Prc on LMP Overall for '.$sku.'.',
            ];
        }

        $images = $this->productImages($product, $sku);
        if ($images === []) {
            $images = $this->overrideImages($overrides);
        }
        $images = array_slice(ListingManagerImageStore::withAllowedFormats($images), 0, 8);
        if ($images === []) {
            return ['success' => false, 'message' => 'No public image URL for '.$sku.'. Add an https image on CP Master (or Image Master).'];
        }

        $categoryCode = trim((string) $categoryCode);
        if ($categoryCode === '') {
            $categoryCode = $this->existingCategoryCode($sku, $channel);
        }

        $description = trim((string) ($overrides['description'] ?? ''));
        if ($description === '') {
            $description = $this->resolveDescription($product, $title);
        }
        $draftBullets = array_values(array_filter(array_map(static fn ($v) => trim((string) $v), (array) ($overrides['bullets'] ?? []))));
        $bullets = $draftBullets !== [] ? implode("\n", $draftBullets) : $this->resolveBullets($product);
        $inv = isset($overrides['quantity']) && is_numeric($overrides['quantity'])
            ? max(0, (int) $overrides['quantity'])
            : $this->shopifyInv($sku);
        $offerOptions = [];
        $upc = preg_replace('/\D+/', '', (string) ($overrides['upc'] ?? '')) ?: '';
        if ($upc === '') {
            $pmValues = is_array($product->Values ?? null) ? $product->Values : [];
            $upc = preg_replace('/\D+/', '', (string) ($pmValues['upc'] ?? $pmValues['gtin'] ?? '')) ?: '';
        }
        if ($upc !== '') {
            $offerOptions['upc'] = $upc;
        }

        // The picked category drives the P41 hierarchy for every push below.
        $api->setMiraklMcmHierarchyOverride($sku, $categoryCode);
        try {
            return $this->pushProduct($api, $sku, $title, $description, $bullets, $images, $price, $inv, $channel, $label, $categoryCode, $offerOptions);
        } finally {
            $api->setMiraklMcmHierarchyOverride($sku, '');
        }
    }

    /**
     * @param  list<string>  $images
     * @return array{success: bool, message: string, goods_id?: string, sku_id?: string, skus?: list<string>}
     */
    private function pushProduct(
        MacysApiService|BestBuyApiService|PurchasingPowerApiService $api,
        string $sku,
        string $title,
        string $description,
        string $bullets,
        array $images,
        float $price,
        int $inv,
        string $channel,
        string $label,
        string $categoryCode,
        array $offerOptions = []
    ): array {
        if (! $api->miraklMcmProductExists($sku)) {
            // The product may already be in the marketplace catalog under another SKU (same UPC). Attach the
            // offer to it instead of creating a duplicate product.
            $upcDigits = preg_replace('/\D+/', '', (string) ($offerOptions['upc'] ?? '')) ?: '';
            $catalog = $upcDigits !== '' ? $api->miraklMcmCatalogProductByUpc($upcDigits) : null;
            if ($catalog !== null) {
                $offerOptions['product_id_type'] = 'UPC';
                $offerOptions['product_id'] = $catalog['reference'];

                return $this->finishOffer($api, $sku, $title, $price, $inv, $channel, $label, $categoryCode, $offerOptions, [
                    $label.' already has this product in its catalog'.($catalog['product_sku'] !== '' ? ' (product '.$catalog['product_sku'].')' : '').'; your offer was attached to it.',
                ]);
            }

            $createRes = $api->createProductViaMiraklMcm($sku, [
                'title' => $title,
                'description' => $description,
                'bullets' => array_values(array_filter(array_map('trim', preg_split('/\R/', $bullets) ?: []))),
                'images' => $images,
                'upc' => (string) ($offerOptions['upc'] ?? ''),
                // Product Master MSRP (maximum retail price); our own price only when the SKU has none above it.
                'msrp' => \App\Support\Marketplace\MsrpCatalog::above($sku, $price) ?? $price,
            ]);
            if (empty($createRes['success'])) {
                return [
                    'success' => false,
                    'message' => $createRes['message'] ?? ($label.' product create failed for '.$sku.'.'),
                ];
            }

            return $this->finishOffer($api, $sku, $title, $price, $inv, $channel, $label, $categoryCode, $offerOptions, [trim((string) ($createRes['message'] ?? ''))]);
        }

        $titleRes = $api->updateTitle($sku, $title);
        if (empty($titleRes['success'])) {
            return [
                'success' => false,
                'message' => $titleRes['message'] ?? ($label.' title/create failed for '.$sku.'.'),
            ];
        }

        $parts = [trim((string) ($titleRes['message'] ?? ''))];
        if ($description !== '') {
            $descRes = $api->updateDescription($sku, $description, $images);
            if (empty($descRes['success'])) {
                $parts[] = trim((string) ($descRes['message'] ?? 'Description push failed'));
            }
        }
        $imgRes = $api->updateListingImages($sku, $images);
        if (empty($imgRes['success']) && method_exists($api, 'updateImages')) {
            $imgRes = $api->updateImages($sku, $images);
        }
        if (empty($imgRes['success'])) {
            $parts[] = trim((string) ($imgRes['message'] ?? 'Image push failed'));
        }
        if ($bullets !== '' && method_exists($api, 'updateBulletPoints')) {
            $api->updateBulletPoints($sku, $bullets);
        }

        return $this->finishOffer($api, $sku, $title, $price, $inv, $channel, $label, $categoryCode, $offerOptions, $parts);
    }

    /**
     * @param  list<string>  $parts
     * @return array{success: bool, message: string, goods_id?: string, sku_id?: string, skus?: list<string>}
     */
    private function finishOffer(
        MacysApiService|BestBuyApiService|PurchasingPowerApiService $api,
        string $sku,
        string $title,
        float $price,
        int $inv,
        string $channel,
        string $label,
        string $categoryCode,
        array $offerOptions,
        array $parts
    ): array {
        // The offer (OF01) is what makes the product sellable; P41 alone only fills the catalog.
        $offerId = '';
        $offerOk = false;
        $offerRes = [];
        try {
            $offerRes = $api->upsertMiraklMcmOffer($sku, $price, $inv, $offerOptions);
            $offerOk = (bool) ($offerRes['success'] ?? false);
            $parts[] = trim((string) ($offerRes['message'] ?? ''));
            $offerId = trim((string) ($offerRes['offer_id'] ?? ''));
        } catch (\Throwable $e) {
            $parts[] = $label.' offer (OF01) failed: '.$e->getMessage();
            Log::warning('Mirakl publish offer import failed', ['sku' => $sku, 'channel' => $channel, 'error' => $e->getMessage()]);
        }

        if (! $offerOk) {
            // Legacy follow-ups; they only work when an offer already exists on the marketplace.
            try {
                $priceRes = $api->updatePrice($sku, $price);
                if (empty($priceRes['success'])) {
                    $parts[] = trim((string) ($priceRes['message'] ?? 'Price will apply after the offer is live'));
                }
            } catch (\Throwable $e) {
                $parts[] = 'Price follow-up: '.$e->getMessage();
            }
            try {
                $invRes = $api->updateItemInventoryBulk([['sku' => $sku, 'quantity' => $inv]]);
                if (is_array($invRes) && isset($invRes['success']) && ! $invRes['success']) {
                    $parts[] = trim((string) ($invRes['message'] ?? 'Inventory follow-up pending'));
                }
            } catch (\Throwable $e) {
                Log::warning('Mirakl publish inventory follow-up failed', [
                    'sku' => $sku,
                    'channel' => $channel,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $message = trim(implode(' ', array_filter($parts)));

        if (! $offerOk) {
            // The product was sent but there is no offer, so it is NOT listed: it stays in Missing L.
            $this->forgetListingCaches($channel);

            return [
                'success' => false,
                'message' => $label.' did not accept the offer for '.$sku.', so it is not listed yet. '.$message,
            ];
        }

        $found = array_key_exists('offer_active', $offerRes) && $offerRes['offer_active'] !== null;
        $active = $found && $offerRes['offer_active'] === true;
        $upc = preg_replace('/\D+/', '', (string) ($offerOptions['upc'] ?? '')) ?: '';
        if ($found) {
            // Make Listed / Missing L follow this offer straight away.
            MiraklMcmOfferIndex::noteOffer($channel, $sku, $active, $upc, array_map('strval', (array) ($offerRes['offer_reasons'] ?? [])));
        }
        $this->persistListed($sku, $title, $price, $inv, $channel, $categoryCode, ! $active);
        $this->forgetListingCaches($channel);

        if ($active) {
            return [
                'success' => true,
                'message' => $message ?: ('Published '.$sku.' to '.$label.'.'),
                'goods_id' => $offerId !== '' ? $offerId : $sku,
                'sku_id' => $sku,
                'skus' => [$sku],
            ];
        }

        // Accepted, but not live yet. Shown as "page created" (not Listed, not Missing L) until it goes live.
        $reasons = array_filter(array_map('strval', (array) ($offerRes['offer_reasons'] ?? [])));

        return [
            'success' => true,
            'message' => trim(($message !== '' ? $message.' ' : '').$label.' still has to approve this product before the offer goes live'
                .($reasons !== [] ? ' ('.implode(', ', $reasons).')' : ' (this can take hours)')
                .'. It shows as "page created" until then and turns Listed by itself.'),
            'goods_id' => '',
            'sku_id' => $sku,
            'skus' => [$sku],
        ];
    }

    /**
     * Draft field overrides belong to the draft's own SKU; siblings only inherit the relist flag.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function overridesForSku(array $overrides, string $sku): array
    {
        $target = trim((string) ($overrides['sku'] ?? ''));
        if ($target === '' || strcasecmp($target, trim($sku)) === 0) {
            return $overrides;
        }

        return array_intersect_key($overrides, ['relist' => true, 'sku' => true]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return list<string>
     */
    private function overrideImages(array $overrides): array
    {
        $images = is_array($overrides['images'] ?? null) ? $overrides['images'] : [];
        $out = [];
        foreach ($images as $url) {
            $url = trim((string) $url);
            if ($url !== '' && preg_match('~^https://~i', $url) && ! in_array($url, $out, true)) {
                $out[] = $url;
            }
            if (count($out) >= 8) {
                break;
            }
        }

        return $out;
    }

    /**
     * The category this SKU already has on the marketplace (its saved offer / product), so the publish window
     * can show it pre-filled. Never guessed from the title: a new product needs the user to pick one.
     *
     * @return array{id: string, path: string, name: string}|null
     */
    public function suggestCategoryForSku(string $sku, string $channel): ?array
    {
        $channel = $this->normalizeChannel($channel);
        $code = $this->existingCategoryCode(trim($sku), $channel);
        if ($code === '') {
            return null;
        }
        foreach ($this->categoryRowsForChannel($channel) as $row) {
            if (strcasecmp($row['id'], $code) === 0) {
                return ['id' => $row['id'], 'path' => $row['path'], 'name' => $row['name']];
            }
        }

        return ['id' => $code, 'path' => $code, 'name' => $code];
    }

    /**
     * Category picker data. Without a search it lists every leaf category (alphabetical by path); with a SKU
     * (or title) the best matches for that product come first and are flagged "suggested".
     *
     * @return array{success: bool, categories: list<array{id: string, name: string, path: string, suggested?: bool}>, suggested_count?: int, total?: int, message?: string}
     */
    public function searchListingCategories(string $q, string $channel, string $title = '', string $sku = ''): array
    {
        $channel = $this->normalizeChannel($channel);
        $label = $this->channelLabel($channel);
        $rows = $this->categoryRowsForChannel($channel);
        if ($rows === []) {
            $api = $this->apiFor($channel);

            return [
                'success' => false,
                'categories' => [],
                'message' => $api->isConfigured()
                    ? $label.' returned no categories (Mirakl H11 /api/hierarchies). Check the MCM API key and try again.'
                    : $label.' MCM API key is not configured, so its category tree cannot be loaded.',
            ];
        }

        $title = trim($title);
        if ($title === '' && trim($sku) !== '') {
            try {
                $product = $this->findProduct($sku);
                $title = $product ? $this->resolveTitle($product, trim($sku)) : '';
            } catch (\Throwable) {
                $title = '';
            }
        }

        $needle = mb_strtolower(trim($q));
        $terms = $needle !== '' ? array_values(array_filter(preg_split('/\s+/', $needle) ?: [])) : [];

        // Words of the product title, used to rank suggestions.
        $stop = ['the', 'and', 'for', 'with', 'pair', 'pcs', 'pack', 'set', 'inch', 'new', 'black', 'white', 'red', 'blue', 'pro', 'core'];
        $words = [];
        foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($title)) ?: [] as $w) {
            if (mb_strlen($w) < 3 || in_array($w, $stop, true) || is_numeric($w)) {
                continue;
            }
            $words[$w] = true;
            if (mb_strlen($w) > 3 && str_ends_with($w, 's')) {
                $words[mb_substr($w, 0, -1)] = true;
            }
        }
        $words = array_keys($words);

        $suggestScore = function (array $row) use ($words): int {
            $name = mb_strtolower($row['name']);
            $path = mb_strtolower($row['path']);
            $score = 0;
            foreach ($words as $w) {
                if (str_contains($name, $w)) {
                    $score += 3;
                } elseif (str_contains($path, $w)) {
                    $score += 1;
                }
            }

            return $score;
        };

        $suggested = [];
        if ($words !== [] && $terms === []) {
            foreach ($rows as $row) {
                if (! $row['leaf']) {
                    continue;
                }
                $score = $suggestScore($row);
                if ($score > 0) {
                    $suggested[] = [$score, $row];
                }
            }
            usort($suggested, fn ($a, $b) => $b[0] <=> $a[0] ?: strcmp($a[1]['path'], $b[1]['path']));
            $suggested = array_slice($suggested, 0, 8);
        }
        $suggestedIds = [];
        $out = [];
        foreach ($suggested as [, $row]) {
            $suggestedIds[$row['id']] = true;
            $out[] = ['id' => $row['id'], 'name' => $row['name'], 'path' => $row['path'], 'suggested' => true];
        }
        $suggestedCount = count($out);

        $rest = [];
        foreach ($rows as $row) {
            if (isset($suggestedIds[$row['id']])) {
                continue;
            }
            if ($terms !== []) {
                $hay = mb_strtolower($row['id'].' '.$row['path']);
                foreach ($terms as $term) {
                    if (! str_contains($hay, $term)) {
                        continue 2;
                    }
                }
                $score = (str_contains(mb_strtolower($row['name']), $needle) ? 3 : 1) + ($row['leaf'] ? 2 : 0);
            } else {
                if (! $row['leaf']) {
                    continue;
                }
                $score = 0;
            }
            $rest[] = [$score, $row];
        }
        usort($rest, fn ($a, $b) => $b[0] <=> $a[0] ?: strcmp($a[1]['path'], $b[1]['path']));

        $total = count($rest) + $suggestedCount;
        foreach (array_slice($rest, 0, 1500) as [, $row]) {
            $out[] = ['id' => $row['id'], 'name' => $row['name'], 'path' => $row['path']];
        }

        return ['success' => true, 'categories' => $out, 'suggested_count' => $suggestedCount, 'total' => $total];
    }
    public static function isMiraklListingChannel(string $channel): bool
    {
        $key = ListingChannelCounts::normalize($channel);

        return in_array($key, ['macys', 'macy', 'bestbuy', 'bestbuyusa', 'purchasingpower'], true);
    }

    /**
     * @param  list<string>  $seedSkus
     * @return list<string>
     */
    private function expandToPublishableSiblings(array $seedSkus, string $channel): array
    {
        $seeds = ProductMaster::query()
            ->whereNull('deleted_at')
            ->whereIn('sku', $seedSkus)
            ->get();

        $parentKeys = [];
        foreach ($seeds as $product) {
            $parent = trim((string) ($product->parent ?? ''));
            $parentKeys[$parent !== '' ? $parent : trim((string) $product->sku)] = true;
        }

        $children = collect();
        foreach (array_keys($parentKeys) as $parent) {
            $group = ProductMaster::query()
                ->whereNull('deleted_at')
                ->where('parent', $parent)
                ->whereRaw('UPPER(TRIM(sku)) NOT LIKE ?', ['PARENT%'])
                ->orderBy('sku')
                ->get();
            if ($group->isEmpty()) {
                $group = $seeds->filter(function ($product) use ($parent) {
                    $key = trim((string) ($product->parent ?? ''));
                    if ($key === '') {
                        $key = trim((string) $product->sku);
                    }

                    return $key === $parent && stripos((string) $product->sku, 'PARENT') === false;
                })->values();
            }
            $children = $children->concat($group);
        }

        return $this->filterPublishable(
            $children->map(fn ($p) => trim((string) $p->sku))->filter()->unique()->values()->all(),
            $channel
        );
    }

    /**
     * @param  list<string>  $skus
     * @return list<string>
     */
    private function filterPublishable(array $skus, string $channel, bool $relist = false, bool $requireMasterImages = true): array
    {
        $cfg = ChannelListingRegistry::get($channel);
        // P41/OF01 are upserts, so a Listing Manager re-publish may target a SKU already marked listed
        // locally (e.g. after a partial earlier attempt); only bulk "Missing L" publishes skip those.
        $listedMap = (! $relist && $cfg) ? ChannelListingRegistry::loadListedIds($cfg, $skus) : [];
        $out = [];
        foreach ($skus as $sku) {
            $sku = trim((string) $sku);
            if ($sku === '' || stripos($sku, 'PARENT') !== false) {
                continue;
            }
            if (trim((string) ($listedMap[strtolower($sku)] ?? '')) !== '') {
                continue;
            }
            $product = $this->findProduct($sku);
            if (! $product || ($requireMasterImages && $this->productImages($product, $sku) === [])) {
                continue;
            }
            $out[] = $sku;
        }

        return $out;
    }

    /**
     * @param  list<string>  $skus
     */
    private function publishBlockReason(array $skus, string $channel, string $label): string
    {
        $reasons = [];
        foreach ($this->uniqueSkus($skus) as $sku) {
            $product = $this->findProduct($sku);
            if (! $product) {
                $reasons[] = $sku.': not in product master';
                continue;
            }
            if ($this->productImages($product, $sku) === []) {
                $reasons[] = $sku.': no public https image';
                continue;
            }
            $reasons[] = $sku.': already listed on '.$label;
        }

        return $reasons !== []
            ? implode('; ', $reasons)
            : 'No Missing L child SKUs left to publish (already listed or missing images).';
    }

    private function persistListed(
        string $sku,
        string $title,
        float $price,
        int $inv,
        string $channel,
        string $categoryCode,
        bool $pending = false
    ): void {
        try {
            $statusValue = [
                'listed' => $pending ? 'Pending' : 'Listed',
                'listing_id' => $sku,
                'category_code' => $categoryCode,
                'title' => $title,
                // Offer sent but not live yet: the Missing L count shows it as "page created" for up to 14 days.
                'pending_offer' => $pending,
                'published_at' => now()->toIso8601String(),
            ];
            if ($channel === 'macys' && Schema::hasTable('macy_products')) {
                $existing = MacyProduct::query()->where('sku', $sku)->first()
                    ?: MacyProduct::query()->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first();
                $payload = ['price' => $price, 'stock' => max(0, $inv), 'listing_status' => $pending ? 'pending' : 'listed'];
                if ($existing) {
                    $existing->fill($payload)->save();
                } else {
                    MacyProduct::create(array_merge(['sku' => $sku], $payload));
                }
                if (Schema::hasTable('macys_listing_statuses')) {
                    MacysListingStatus::updateOrCreate(['sku' => $sku], ['value' => $statusValue]);
                }
            } elseif ($channel === 'bestbuyusa' && Schema::hasTable('bestbuy_usa_products')) {
                $existing = BestbuyUsaProduct::query()->where('sku', $sku)->first()
                    ?: BestbuyUsaProduct::query()->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first();
                $payload = ['price' => $price, 'stock' => max(0, $inv), 'listing_status' => $pending ? 'pending' : 'listed'];
                if ($existing) {
                    $existing->fill($payload)->save();
                } else {
                    BestbuyUsaProduct::create(array_merge(['sku' => $sku], $payload));
                }
                if (Schema::hasTable('bestbuy_usa_listing_statuses')) {
                    BestbuyUSAListingStatus::updateOrCreate(['sku' => $sku], ['value' => $statusValue]);
                }
            } elseif ($channel === 'purchasingpower' && Schema::hasTable('purchasing_power_products')) {
                $existing = PurchasingPowerProduct::query()->where('sku', $sku)->first()
                    ?: PurchasingPowerProduct::query()->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])->first();
                $payload = ['price' => $price, 'stock' => max(0, $inv), 'listing_status' => $pending ? 'pending' : 'listed'];
                if ($existing) {
                    $existing->fill($payload)->save();
                } else {
                    PurchasingPowerProduct::create(array_merge(['sku' => $sku], $payload));
                }
                if (Schema::hasTable('purchasing_power_listing_statuses')) {
                    PurchasingPowerListingStatus::updateOrCreate(['sku' => $sku], ['value' => $statusValue]);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Mirakl persist listed failed', [
                'sku' => $sku,
                'channel' => $channel,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function forgetListingCaches(string $channel): void
    {
        try {
            Cache::forget(ListingChannelCounts::TOTAL_CACHE_KEY);
            Cache::forget('listing_channel_counts_v1:inv:'.$channel);
            Cache::forget('listing_channel_counts_v1:cp:'.$channel);
        } catch (\Throwable) {
        }
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    /**
     * Operator category tree from Mirakl H11, with the codes already used on our price data
     * merged in (they may be leaves the tree call did not return).
     *
     * @return list<array{id: string, name: string, path: string, leaf: bool}>
     */
    private function categoryRowsForChannel(string $channel): array
    {
        $byCode = [];
        $hasChildren = [];
        try {
            $tree = $this->apiFor($channel)->fetchMiraklMcmHierarchies();
        } catch (\Throwable $e) {
            Log::warning('Mirakl hierarchy fetch failed', ['channel' => $channel, 'error' => $e->getMessage()]);
            $tree = [];
        }
        foreach ($tree as $node) {
            $byCode[$node['code']] = $node;
            if ($node['parent_code'] !== '') {
                $hasChildren[$node['parent_code']] = true;
            }
        }

        $pathFor = function (string $code) use ($byCode): string {
            $parts = [];
            $guard = 0;
            while ($code !== '' && isset($byCode[$code]) && $guard++ < 12) {
                array_unshift($parts, $byCode[$code]['label'] !== '' ? $byCode[$code]['label'] : $code);
                $code = $byCode[$code]['parent_code'];
            }

            return implode(' > ', $parts);
        };

        $rows = [];
        foreach ($byCode as $code => $node) {
            $name = $node['label'] !== '' ? $node['label'] : $code;
            $rows[$code] = [
                'id' => $code,
                'name' => $name,
                'path' => $pathFor($code) ?: $name,
                'leaf' => ! isset($hasChildren[$code]),
            ];
        }

        foreach ($this->priceDataCategoryRows($channel) as $row) {
            if (isset($rows[$row['id']])) {
                continue;
            }
            $rows[$row['id']] = [
                'id' => $row['id'],
                'name' => $row['name'] !== '' ? $row['name'] : $row['id'],
                'path' => $row['name'] !== '' ? $row['name'] : $row['id'],
                'leaf' => true,
            ];
        }

        return array_values($rows);
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    private function priceDataCategoryRows(string $channel): array
    {
        if ($channel === 'purchasingpower') {
            return [];
        }
        $table = $channel === 'bestbuyusa' ? 'bestbuy_price_data' : 'macys_price_data';
        $model = $channel === 'bestbuyusa' ? BestbuyPriceData::class : MacysPriceData::class;
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'category_code')) {
            return [];
        }

        return $model::query()
            ->whereNotNull('category_code')
            ->where('category_code', '!=', '')
            ->selectRaw('category_code, MAX(category_label) as category_label')
            ->groupBy('category_code')
            ->orderBy('category_code')
            ->limit(400)
            ->get()
            ->map(fn ($row) => [
                'id' => trim((string) $row->category_code),
                'name' => trim((string) ($row->category_label ?? '')),
            ])
            ->all();
    }

    private function existingCategoryCode(string $sku, string $channel): string
    {
        $table = $channel === 'bestbuyusa' ? 'bestbuy_price_data' : 'macys_price_data';
        $model = $channel === 'bestbuyusa' ? BestbuyPriceData::class : MacysPriceData::class;
        if (! Schema::hasTable($table)) {
            return '';
        }
        $row = $model::query()
            ->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])
            ->orWhereRaw('UPPER(TRIM(product_sku)) = ?', [strtoupper($sku)])
            ->orderByDesc('id')
            ->first(['category_code']);

        return trim((string) ($row->category_code ?? ''));
    }

    private function apiFor(string $channel): MacysApiService|BestBuyApiService|PurchasingPowerApiService
    {
        return match ($channel) {
            'macys' => $this->macys,
            'purchasingpower' => $this->purchasingPower,
            default => $this->bestbuy,
        };
    }

    private function normalizeChannel(string $channel): string
    {
        $key = ListingChannelCounts::normalize($channel);

        return match ($key) {
            'macy', 'macys' => 'macys',
            'bestbuy', 'bestbuyusa' => 'bestbuyusa',
            'purchasingpower' => 'purchasingpower',
            default => $key,
        };
    }

    private function channelLabel(string $channel): string
    {
        return match ($this->normalizeChannel($channel)) {
            'macys' => "Macy's",
            'bestbuyusa' => 'Best Buy',
            'purchasingpower' => 'Purchasing Power',
            default => 'Mirakl',
        };
    }

    private function resolveTitle(ProductMaster $product, string $sku): string
    {
        $fromVariation = \App\Support\Marketplace\VariationListingContent::titleFor($product);
        if ($fromVariation !== null) {
            return $fromVariation;
        }
        foreach (['title80', 'title100', 'title150', 'title60'] as $field) {
            $title = trim((string) ($product->{$field} ?? ''));
            if ($title !== '') {
                return mb_substr($title, 0, 150);
            }
        }
        $shopify = ShopifySku::mapByProductSkus([$sku])->get($sku);

        return mb_substr(trim((string) ($shopify->product_title ?? $shopify->title ?? $product->parent ?? $sku)), 0, 150);
    }

    private function resolvePrice(string $sku, ProductMaster $product, string $channel): ?float
    {
        return LmpStdPrice::forSku($sku);
    }

    private function resolveDescription(ProductMaster $product, string $title): string
    {
        $fromVariation = \App\Support\Marketplace\VariationListingContent::descriptionFor($product);
        if ($fromVariation !== null) {
            return $fromVariation;
        }
        foreach (['product_description', 'description_800', 'description_600', 'description_1000', 'description_1500'] as $col) {
            $text = trim((string) ($product->{$col} ?? ''));
            if ($text !== '') {
                return $text;
            }
        }

        return $title;
    }

    private function resolveBullets(ProductMaster $product): string
    {
        $fromVariation = \App\Support\Marketplace\VariationListingContent::bulletsFor($product);
        if ($fromVariation !== null) {
            return implode("\n", $fromVariation);
        }
        $lines = [];
        foreach (['bullet_1', 'bullet_2', 'bullet_3', 'bullet_4', 'bullet_5'] as $col) {
            $line = trim((string) ($product->{$col} ?? ''));
            if ($line !== '') {
                $lines[] = $line;
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @return list<string>
     */
    private function productImages(ProductMaster $product, string $sku): array
    {
        return ListingManagerAmazonHydrator::publishImageUrls($sku, trim((string) ($product->parent ?? '')), 8);
    }

    private function shopifyInv(string $sku): int
    {
        $shopify = ShopifySku::mapByProductSkus([$sku])->get($sku);

        return max(0, (int) ($shopify->available_to_sell ?? $shopify->inv ?? 0));
    }

    private function findProduct(string $sku): ?ProductMaster
    {
        $sku = trim($sku);
        if ($sku === '') {
            return null;
        }

        return ProductMaster::query()
            ->whereNull('deleted_at')
            ->where('sku', $sku)
            ->first()
            ?: ProductMaster::query()
                ->whereNull('deleted_at')
                ->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($sku)])
                ->first();
    }

    /**
     * @param  list<string>  $skus
     * @return list<string>
     */
    private function uniqueSkus(array $skus): array
    {
        $out = [];
        foreach ($skus as $sku) {
            $sku = trim((string) $sku);
            if ($sku !== '' && ! in_array($sku, $out, true)) {
                $out[] = $sku;
            }
        }

        return $out;
    }
}
