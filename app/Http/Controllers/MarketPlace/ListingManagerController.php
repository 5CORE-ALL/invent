<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Models\AmazonListingRaw;
use App\Models\ChannelMaster;
use App\Models\ListingManagerChannelDraft;
use App\Models\ListingManagerEnabledChannel;
use App\Models\ListingManagerProductSnapshot;
use App\Models\ProductMaster;
use App\Models\ShopifySku;
use App\Services\AliExpressApiService;
use App\Services\AmazonSpApiService;
use App\Services\EbayApiService;
use App\Services\Ebay2ApiService;
use App\Services\FaireApiService;
use App\Services\EbayThreeApiService;
use App\Services\NeweggApiService;
use App\Services\ReverbApiService;
use App\Services\SheinApiService;
use App\Services\WayfairApiService;
use App\Services\MarketplaceManager\AliexpressListingPublishService;
use App\Services\MarketplaceManager\ListingManagerPublishDispatcher;
use App\Services\MarketplaceManager\MiraklListingPublishService;
use App\Services\MarketplaceManager\SheinListingPublishService;
use App\Services\MarketplaceManager\WayfairListingPublishService;
use App\Services\MarketplaceManager\Temu2ListingPublishService;
use App\Services\MarketplaceManager\Temu3ListingPublishService;
use App\Services\MarketplaceManager\TemuListingPublishService;
use App\Services\ShopifyApiService;
use App\Services\ShopifyCatalogSyncService;
use App\Services\Support\MarketplaceApiConfigService;
use App\Services\TikTok2ShopService;
use App\Services\TikTokShopService;
use App\Support\DetachedArtisan;
use App\Support\Marketplace\EbaySellAccountPolicies;
use App\Support\Marketplace\ListingChannelCounts;
use App\Support\Marketplace\ListingManagerAmazonHydrator;
use App\Support\Marketplace\ListingManagerImageStore;
use App\Support\Marketplace\ListingManagerEbayDescriptionBuilder;
use App\Support\Marketplace\ListingManagerEbayTradingPublisher;
use App\Support\Marketplace\ListingManagerEditorProfile;
use App\Support\Marketplace\ListingManagerFamily;
use App\Support\Marketplace\ListingManagerMasterLoader;
use App\Support\Marketplace\ListingManagerProductPublisher;
use App\Support\Marketplace\ListingManagerProductSnapshots;
use App\Support\Marketplace\ListingManagerPublishStatus;
use App\Support\Marketplace\WayfairClassQuestionForm;
use App\Support\Marketplace\WayfairPartnerClassCatalog;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class ListingManagerController extends Controller
{
    private const SYNC_FAMILY_CACHE = 'lm.sync_family.user.';

    public function index()
    {
        return view('market-places.listing-manager.index');
    }

    /**
     * Tabulator / grid data from amazon_listings_raw (Amazon origin).
     */
    public function data(Request $request)
    {
        try {
            $qName = trim((string) $request->input('q_name', ''));
            $qSku = trim((string) $request->input('q_sku', ''));
            $status = trim((string) $request->input('status', 'all'));
            $productType = trim((string) $request->input('product_type', 'all'));

            $rows = collect();
            if (Schema::hasTable('amazon_listings_raw')) {
            $query = AmazonListingRaw::query()
                ->whereNotNull('seller_sku')
                ->where('seller_sku', '!=', '');

            if ($qSku !== '') {
                $query->where('seller_sku', 'like', '%' . $qSku . '%');
            }
            if ($qName !== '') {
                $query->where('item_name', 'like', '%' . $qName . '%');
            }
            if ($productType !== '' && strtolower($productType) !== 'all') {
                $query->where('product_type', $productType);
            }
            if ($status !== '' && strtolower($status) !== 'all') {
                $query->where('condition_type_display', $status);
            }

            $rows = $query->orderBy('item_name')->orderBy('seller_sku')->get([
                'id',
                'seller_sku',
                'asin1',
                'item_name',
                'thumbnail_image',
                'quantity',
                'your_price',
                'list_price',
                'product_type',
                'condition_type_display',
                'brand',
                'raw_data',
                'report_imported_at',
                'updated_at',
            ]);
            }

            $draftCounts = [];
            $shopifyQty = [];
            $skus = $rows->pluck('seller_sku')->unique()->values()->all();
            if ($skus !== []) {
                $shopifyQty = ListingManagerAmazonHydrator::shopifyQuantities($skus);
                if (Schema::hasTable('listing_manager_channel_drafts')) {
                    $draftCounts = ListingManagerChannelDraft::query()
                        ->whereIn('seller_sku', $skus)
                        ->selectRaw('seller_sku, COUNT(*) as draft_count')
                        ->groupBy('seller_sku')
                        ->pluck('draft_count', 'seller_sku')
                        ->all();
                }
            }
            $imageLookups = $this->imageLookupsForSkus($skus);

            $amazonNorm = [];
            foreach ($skus as $sku) {
                $norm = ShopifySku::normalizeSkuForShopifyLookup((string) $sku);
                if ($norm !== '') {
                    $amazonNorm[$norm] = true;
                }
            }

            $data = $rows->map(function (AmazonListingRaw $row) use ($draftCounts, $imageLookups, $shopifyQty) {
                $raw = is_array($row->raw_data) ? $row->raw_data : [];
                $rawName = '';
                foreach ($raw as $k => $v) {
                    $norm = ltrim((string) $k, "\xEF\xBB\xBF");
                    if (strcasecmp($norm, 'item-name') === 0 || strcasecmp($norm, 'item_name') === 0) {
                        $rawName = trim((string) $v);
                        break;
                    }
                }
                $sku = (string) $row->seller_sku;
                $amazonQty = (int) ($row->quantity ?? ($raw['quantity'] ?? 0));
                $qty = array_key_exists($sku, $shopifyQty) ? (int) $shopifyQty[$sku] : $amazonQty;
                $price = $row->your_price !== null ? (float) $row->your_price : (isset($raw['price']) ? (float) $raw['price'] : null);
                $listPrice = $row->list_price !== null ? (float) $row->list_price : null;
                $thumb = trim((string) ($row->thumbnail_image ?: ($raw['image-url'] ?? $raw['image-url-1'] ?? '')));
                $cachedImages = ListingManagerImageStore::cachedForSku($sku);
                if ($cachedImages !== []) {
                    $thumb = $cachedImages[0];
                } elseif ($thumb !== '') {
                    $thumb = ListingManagerImageStore::localUrlIfCached($thumb) ?? $thumb;
                }
                $hero = $imageLookups['hero'][$sku] ?? ($thumb !== '' ? $thumb : null);

                return [
                    'id' => $row->id,
                    'thumbnail' => $thumb !== '' ? $thumb : null,
                    'hero_image' => $hero,
                    'name' => trim((string) ($row->item_name ?: $rawName ?: $row->seller_sku)),
                    'sku' => $sku,
                    'asin' => $row->asin1 ?: ($raw['asin1'] ?? null),
                    'origin' => 'Amazon',
                    'manage_stock' => 'Yes',
                    'in_stock' => $qty > 0 ? 'Yes' : 'No',
                    'total_available' => $qty,
                    'qty_source' => array_key_exists($sku, $shopifyQty) ? 'shopify' : 'amazon',
                    'variants' => 0,
                    'price' => $price,
                    'sale_price' => ($listPrice && $price && $listPrice > $price) ? $price : null,
                    'list_price' => $listPrice,
                    'product_type' => $row->product_type,
                    'condition' => $row->condition_type_display,
                    'brand' => $row->brand,
                    'draft_channels' => (int) ($draftCounts[$sku] ?? 0),
                ];
            })->values();

            $shopifyOnly = $this->shopifyListingManagerRows($qName, $qSku, $productType, $status, $amazonNorm);
            if ($shopifyOnly !== []) {
                $shopifySkus = array_values(array_unique(array_column($shopifyOnly, 'sku')));
                $shopifyImages = $this->imageLookupsForSkus($shopifySkus);
                $shopifyDrafts = [];
                if (Schema::hasTable('listing_manager_channel_drafts') && $shopifySkus !== []) {
                    $shopifyDrafts = ListingManagerChannelDraft::query()
                        ->whereIn('seller_sku', $shopifySkus)
                        ->selectRaw('seller_sku, COUNT(*) as draft_count')
                        ->groupBy('seller_sku')
                        ->pluck('draft_count', 'seller_sku')
                        ->all();
                }
                foreach ($shopifyOnly as $row) {
                    $sku = (string) $row['sku'];
                    $hero = $shopifyImages['hero'][$sku] ?? $row['thumbnail'];
                    $row['hero_image'] = $hero;
                    $row['draft_channels'] = (int) ($shopifyDrafts[$sku] ?? 0);
                    $data->push($row);
                }
            }

            return response()->json([
                'success' => true,
                'data' => $data,
                'meta' => [
                    'total' => $data->count(),
                    'in_stock' => $data->where('total_available', '>', 0)->count(),
                    'out_of_stock' => $data->where('total_available', '<=', 0)->count(),
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('ListingManager data failed: ' . $e->getMessage());

            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * LitCommerce-style product detail (All Products → click name).
     * Combines Amazon SP-API / amazon_listings_raw + Shopify main store when available.
     */
    public function showProduct(Request $request)
    {
        $sku = trim((string) $request->input('sku', ''));
        if ($sku === '') {
            return response()->json(['success' => false, 'message' => 'SKU is required.'], 422);
        }

        $forceRefresh = $request->boolean('refresh');
        $snapshot = ListingManagerProductSnapshot::forSku($sku);

        // Serve the stored copy instantly; only "Update from Store" (refresh=1) or a missing
        // snapshot waits on Amazon / Main Store / marketplace APIs.
        if (! $forceRefresh && $snapshot && $snapshot->hasPayload()) {
            $stale = $snapshot->isStale(ListingManagerProductSnapshots::STALE_HOURS);
            if ($stale) {
                ListingManagerProductSnapshots::refreshAfterResponse($sku);
            }
            $product = $this->overlayFreshLocalData($snapshot->payload, $sku);
            $product['snapshot'] = ListingManagerProductSnapshots::meta($snapshot, true, $stale);

            return response()->json(['success' => true, 'product' => $product]);
        }

        @set_time_limit(120);
        $started = microtime(true);
        $product = $this->buildProductPayload($sku);
        ListingManagerProductSnapshots::store($sku, $product, (int) round((microtime(true) - $started) * 1000));
        $product['sync_prefs'] = $this->loadSyncFamilyPrefs();
        $product['snapshot'] = ListingManagerProductSnapshots::meta(
            ListingManagerProductSnapshot::forSku($sku),
            false
        );

        return response()->json(['success' => true, 'product' => $product]);
    }

    /**
     * Parts of the product payload that come from our own database and are cheap to read fresh
     * on every open (Product Master edits, drafts, per-user sync prefs), layered over the snapshot.
     */
    private function overlayFreshLocalData(array $product, string $sku): array
    {
        try {
            $pm = Schema::hasTable('product_master')
                ? (array) (DB::table('product_master')->where('sku', $sku)->first() ?: [])
                : [];

            $title = self::firstFilled([$pm['title80'] ?? null, $pm['title100'] ?? null, $pm['title150'] ?? null]);
            if ($title !== null && $title !== '') {
                $product['title'] = $title;
            }
            $description = self::firstFilled([
                $pm['description_1500'] ?? null,
                $pm['description_html'] ?? null,
                $pm['product_description'] ?? null,
            ]);
            if ($description !== null && $description !== '') {
                $product['description'] = $description;
            }
            foreach ([
                'tags' => ['tags', 'generic_keyword'],
                'seo_description' => ['seo_description', 'meta_description'],
                'meta_title' => ['meta_title'],
                'short_description' => ['short_description'],
                'product_type' => ['product_type'],
                'vendor' => ['brand'],
                'manufacturer' => ['manufacturer'],
                'upc' => ['upc', 'barcode'],
            ] as $key => $cols) {
                foreach ($cols as $col) {
                    $value = trim((string) ($pm[$col] ?? ''));
                    if ($value !== '') {
                        $product[$key] = $value;
                        break;
                    }
                }
            }

            $gallery = $this->productMasterGallery($pm);
            if ($gallery !== []) {
                $product['images'] = $gallery;
                $product['hero_image'] = $gallery[0];
            }

            if (is_array($product['metafields'] ?? null)) {
                foreach ($product['metafields'] as $i => $m) {
                    $name = (string) ($m['name'] ?? '');
                    if (($m['source'] ?? '') === 'product_master' && array_key_exists($name, $pm)) {
                        $product['metafields'][$i]['value'] = (string) ($pm[$name] ?? '');
                    }
                }
            }

            $qty = ListingManagerAmazonHydrator::shopifyQuantity($sku, false);
            if ($qty !== null) {
                $product['quantity'] = $qty;
                $product['in_stock'] = $qty > 0 ? 'Yes' : 'No';
            }

            if (Schema::hasTable('listing_manager_channel_drafts')) {
                $product['drafts'] = ListingManagerChannelDraft::query()
                    ->with('channel:id,channel,logo')
                    ->where('seller_sku', $sku)
                    ->orderByDesc('updated_at')
                    ->get()
                    ->map(fn (ListingManagerChannelDraft $d) => $this->serializeDraft($d))
                    ->values()
                    ->all();
            }

            $product['master_content'] = ListingManagerMasterLoader::contentPack($sku);
        } catch (\Throwable $e) {
            Log::warning('ListingManager snapshot overlay failed: '.$e->getMessage());
        }

        $product['sync_prefs'] = $this->loadSyncFamilyPrefs();

        return $product;
    }

    /**
     * Build the full product-modal payload from live sources (Amazon, Main Store, marketplaces).
     * Slow; the result is stored in listing_manager_product_snapshots.
     */
    public function buildProductPayload(string $sku): array
    {
        $sku = trim($sku);
        $hydrated = ListingManagerAmazonHydrator::hydrate($sku, false);
        $listing = AmazonListingRaw::query()->where('seller_sku', $sku)->first();
        $raw = is_array($listing?->raw_data) ? $listing->raw_data : [];
        $pm = Schema::hasTable('product_master')
            ? (array) (DB::table('product_master')->where('sku', $sku)->first() ?: [])
            : [];

        $amazonImages = [];
        $shopifyImages = [];
        $shopify = ['success' => false];
        $cachedImages = ListingManagerImageStore::cachedForSku($sku);
        if ($cachedImages !== []) {
            $images = $cachedImages;
        } else {
            $amazonImages = $this->fetchLiveAmazonImages($sku, (string) ($hydrated['asin'] ?? ''));
            if ($amazonImages === [] && ! empty($hydrated['images'])) {
                $amazonImages = $hydrated['images'];
            }

            $pmImages = array_values(array_filter($hydrated['images'] ?? []));
            $images = $pmImages !== [] ? $pmImages : ($amazonImages !== [] ? $amazonImages : []);
            $images = ListingManagerImageStore::localizeMany($images, $sku);
        }

        try {
            $shopify = app(ShopifyApiService::class)->fetchProductDescriptionHtml($sku);
        } catch (\Throwable $e) {
            Log::warning('ListingManager showProduct Shopify: '.$e->getMessage());
        }
        $shopifyImages = array_values(array_filter(($shopify['images'] ?? []) ?: []));
        if ($cachedImages === [] && $images === [] && $shopifyImages !== []) {
            $images = ListingManagerImageStore::localizeMany($shopifyImages, $sku);
        }

        $imageLookups = $this->imageLookupsForSkus([$sku]);
        $heroImage = $imageLookups['hero'][$sku] ?? null;
        $pmImages = $imageLookups['pm_images'][$sku] ?? [];
        if ($images === []) {
            $images = $amazonImages !== [] ? $amazonImages : ($pmImages !== [] ? $pmImages : $shopifyImages);
            if ($images !== []) {
                $images = ListingManagerImageStore::localizeMany($images, $sku);
            }
        }
        if ($heroImage && ($images === [] || ($images[0] ?? '') !== $heroImage)) {
            $images = array_values(array_unique(array_merge([$heroImage], $images)));
        }
        if ($heroImage === null && $images !== []) {
            $heroImage = $images[0];
        }
        // Photos saved from the modal / Image Master (image1..image20) are the seller's chosen gallery.
        $editedImages = $this->productMasterGallery($pm);
        if ($editedImages !== []) {
            $images = $editedImages;
            $heroImage = $editedImages[0];
        }
        $description = self::firstFilled([
            $hydrated['description'] ?? null,
            $pm['description_1500'] ?? null,
            $pm['description_html'] ?? null,
            $pm['product_description'] ?? null,
            ($shopify['success'] ?? false) ? ($shopify['html'] ?? null) : null,
        ]);

        $title = self::firstFilled([
            $pm['title80'] ?? null,
            $pm['title100'] ?? null,
            $pm['title150'] ?? null,
            $hydrated['title'] ?? null,
            $listing?->item_name,
            ($shopify['success'] ?? false) ? ($shopify['title'] ?? null) : null,
            $sku,
        ]);

        $price = $hydrated['price'];
        $qty = ListingManagerAmazonHydrator::shopifyQuantity($sku, false) ?? $hydrated['quantity'];
        $listPrice = $listing?->list_price !== null ? (float) $listing->list_price : null;
        $salePrice = ($listPrice && $price && $listPrice > $price) ? $price : null;

        $dims = [
            'length' => $hydrated['package_length'] ?: ($pm['package_length'] ?? ''),
            'width' => $hydrated['package_width'] ?: '',
            'height' => $hydrated['package_height'] ?: '',
            'weight_lb' => $hydrated['package_weight_lb'] ?: '',
            'weight_oz' => $hydrated['package_weight_oz'] ?: '',
        ];
        if (is_array($listing?->item_dimensions)) {
            $idims = $listing->item_dimensions;
            $dims['length'] = $dims['length'] ?: (string) ($idims['length']['value'] ?? $idims['length'] ?? '');
            $dims['width'] = $dims['width'] ?: (string) ($idims['width']['value'] ?? $idims['width'] ?? '');
            $dims['height'] = $dims['height'] ?: (string) ($idims['height']['value'] ?? $idims['height'] ?? '');
        }

        // Channel drafts / listed status for Listings tab
        $drafts = [];
        if (Schema::hasTable('listing_manager_channel_drafts')) {
            $drafts = ListingManagerChannelDraft::query()
                ->with('channel:id,channel,logo')
                ->where('seller_sku', $sku)
                ->orderByDesc('updated_at')
                ->get()
                ->map(fn (ListingManagerChannelDraft $d) => $this->serializeDraft($d))
                ->values()
                ->all();
        }

        $amazonLive = ListingManagerPublishStatus::check('Amazon', $sku);
        $listedOn = [];
        if (empty($amazonLive['not_buyable']) && ($amazonLive['listed'] || trim((string) ($hydrated['asin'] ?? $listing?->asin1 ?? '')) !== '')) {
            $asin = (string) ($hydrated['asin'] ?? $listing?->asin1 ?? '');
            $amazonChannel = $this->amazonChannel();
            $listedOn[] = [
                'channel' => 'Amazon',
                'channel_id' => $amazonChannel?->id,
                'logo' => $amazonChannel?->logo,
                'product_name' => $title,
                'qty' => $qty,
                'price' => $price,
                'status' => strtolower((string) ($raw['status'] ?? 'Active')) === 'active' ? 'ACTIVE' : (string) ($raw['status'] ?? 'ACTIVE'),
                'external_url' => $asin !== '' ? 'https://www.amazon.com/dp/'.$asin : null,
                'listing_id' => $asin,
            ];
        }
        foreach ($drafts as $d) {
            $channelName = (string) ($d['channel'] ?? '');
            if ($channelName !== '' && ! $this->channelHasConnectedListingApi($channelName)) {
                continue;
            }
            $live = ListingManagerPublishStatus::check($channelName, $sku);
            // The SKU exists on the marketplace but cannot be bought (e.g. an incomplete Amazon SKU): not Active,
            // even when a draft was once marked listed.
            if ($live['not_buyable'] ?? false) {
                continue;
            }
            $draftListed = ($d['status'] ?? '') === 'listed';
            if (ListingManagerPublishStatus::requiresAppPublishForActive($channelName)) {
                if (! ($draftListed && ListingManagerPublishStatus::wasPublishedFromListingManager($d['notes'] ?? null))) {
                    continue;
                }
            } elseif (! ($draftListed || ($live['listed'] ?? false))) {
                continue;
            }
            $listedOn[] = [
                'channel' => $d['channel'] ?? '',
                'channel_id' => $d['channel_id'] ?? null,
                'logo' => $d['channel_logo'] ?? null,
                'product_name' => $d['title'] ?? $title,
                'qty' => $d['quantity'] ?? null,
                'price' => $d['price'] ?? null,
                'status' => 'ACTIVE',
                'external_url' => ! empty($d['external_listing_id']) && stripos((string) $d['channel'], 'ebay') !== false
                    ? 'https://www.ebay.com/itm/'.$d['external_listing_id']
                    : ($d['listing_page_url'] ?? null),
                'listing_id' => $d['external_listing_id'] ?? ($live['listing_id'] ?? null),
                'draft_id' => $d['id'] ?? null,
            ];
        }

        $enabledChannels = [];
        // Channels where the marketplace already has this SKU (possibly inactive) but Listing Manager
        // does not count it as Active. Push to Marketplaces may still update these.
        $updatableOn = [];
        try {
            $chRes = $this->channels(new Request())->getData(true);
            foreach (($chRes['channels'] ?? []) as $ch) {
                if (! ($ch['enabled'] ?? false)) {
                    continue;
                }
                $name = (string) ($ch['channel'] ?? '');
                $already = collect($listedOn)->contains(fn ($r) => strcasecmp((string) $r['channel'], $name) === 0);
                if ($already) {
                    continue;
                }
                $appOnly = ListingManagerPublishStatus::requiresAppPublishForActive($name);
                $live = $appOnly ? ['listed' => false] : ListingManagerPublishStatus::check($name, $sku, true);
                if ($appOnly && $this->channelHasConnectedListingApi($name)) {
                    $exists = ListingManagerPublishStatus::existsOnMarketplace($name, $sku);
                    if ($exists['exists']) {
                        $updatableOn[] = [
                            'channel' => $name,
                            'channel_id' => $ch['id'] ?? null,
                            'logo' => $ch['logo'] ?? null,
                            'listing_id' => $exists['listing_id'],
                            'state' => $exists['state'],
                        ];
                    }
                }
                if ($live['listed'] ?? false) {
                    $listedOn[] = [
                        'channel' => $name,
                        'channel_id' => $ch['id'] ?? null,
                        'logo' => $ch['logo'] ?? null,
                        'product_name' => $title,
                        'qty' => $qty,
                        'price' => $price,
                        'status' => 'ACTIVE',
                        'external_url' => null,
                        'listing_id' => $live['listing_id'] ?? null,
                    ];
                    continue;
                }
                $enabledChannels[] = [
                    'id' => $ch['id'],
                    'channel' => $name,
                    'logo' => $ch['logo'] ?? null,
                ];
            }
        } catch (\Throwable $e) {
            // ignore
        }

        $metafields = [];
        foreach ([
            'asin' => $hydrated['asin'] ?? $listing?->asin1,
            'brand' => $hydrated['brand'] ?? $listing?->brand,
            'product_type' => $hydrated['product_type'] ?? $listing?->product_type,
            'condition' => $hydrated['condition'] ?? $listing?->condition_type_display,
            'external_product_id' => $listing?->external_product_id ?? ($raw['product-id'] ?? null),
            'listing_id' => $raw['listing-id'] ?? null,
            'fulfillment_channel' => $raw['fulfillment-channel'] ?? null,
            'merchant_shipping_group' => $listing?->merchant_shipping_group ?? ($raw['merchant-shipping-group'] ?? null),
            'package_length' => $dims['length'],
            'package_width' => $dims['width'],
            'package_height' => $dims['height'],
            'package_weight_lb' => $dims['weight_lb'],
            'package_weight_oz' => $dims['weight_oz'],
            'shopify_product_id' => $shopify['product_id'] ?? null,
            'amazon_image_count' => count($amazonImages),
            'shopify_image_count' => count($shopifyImages),
        ] as $k => $v) {
            if ($v === null || $v === '') {
                continue;
            }
            $metafields[] = ['name' => $k, 'value' => is_scalar($v) ? (string) $v : json_encode($v), 'editable' => false, 'source' => 'listing'];
        }
        // Extra product_master keys that look like metafields
        $seenMeta = array_fill_keys(array_column($metafields, 'name'), true);
        foreach ($pm as $k => $v) {
            if ($v === null || $v === '' || in_array($k, ['id', 'sku', 'created_at', 'updated_at'], true)) {
                continue;
            }
            if (preg_match('/^(title|description|image|main_image|bullet)/i', (string) $k) || isset($seenMeta[(string) $k])) {
                continue;
            }
            if (is_scalar($v) || (is_string($v) && strlen($v) < 2000)) {
                $metafields[] = [
                    'name' => (string) $k,
                    'value' => is_scalar($v) ? (string) $v : (string) $v,
                    'editable' => $this->metafieldIsEditable((string) $k),
                    'source' => 'product_master',
                ];
            }
        }

        $changelog = [];
        if ($listing?->updated_at) {
            $changelog[] = [
                'thumbnail' => $images[0] ?? $hydrated['thumbnail'],
                'details' => 'Amazon listing data updated',
                'changed_at' => $listing->updated_at->toDateTimeString(),
            ];
        }
        if ($listing?->report_imported_at) {
            $changelog[] = [
                'thumbnail' => $images[0] ?? null,
                'details' => 'Imported from Amazon listings report',
                'changed_at' => Carbon::parse($listing->report_imported_at)->toDateTimeString(),
            ];
        }
        foreach ($drafts as $d) {
            $changelog[] = [
                'thumbnail' => $d['thumbnail'] ?? null,
                'details' => 'Channel draft '.$d['channel'].' → '.$d['status'].($d['ui_status'] ? ' ('.$d['ui_status'].')' : ''),
                'changed_at' => $d['updated_at'] ?? null,
            ];
        }

        return [
                'sku' => $sku,
                'asin' => $hydrated['asin'] ?? $listing?->asin1,
                'title' => $title,
                'status' => strtoupper((string) ($raw['status'] ?? 'ACTIVE')),
                'origin' => ($pm !== [] && (trim((string) ($pm['title80'] ?? $pm['title150'] ?? '')) !== '' || trim((string) ($pm['description_1500'] ?? '')) !== ''))
                    ? 'Product Master'
                    : (($shopify['success'] ?? false) ? 'Main Store' : 'Amazon'),
                'upc' => (string) ($hydrated['upc'] ?? ListingManagerAmazonHydrator::upcFromCpMaster($sku, $pm, $listing, $raw)),
                'mpn' => $sku,
                'vendor' => (string) ($hydrated['brand'] ?: config('listing_manager.default_brand', '5 Core')),
            'manufacturer' => (string) ($hydrated['manufacturer'] ?: config('listing_manager.default_manufacturer', '5 Core')),
            'parent' => ListingManagerFamily::parentKey($sku),
                'product_type' => (string) ($hydrated['product_type'] ?: ($pm['product_type'] ?? $listing?->product_type ?? '')),
                'tags' => (string) ($pm['tags'] ?? $pm['generic_keyword'] ?? ''),
                'collections' => (string) ($pm['collection'] ?? ''),
                'price' => $price,
                'sale_price' => $salePrice,
                'list_price' => $listPrice,
                'msrp' => $listPrice,
                'cost' => null,
                'manage_stock' => 'Yes',
                'in_stock' => (($qty ?? 0) > 0) ? 'Yes' : 'No',
                'quantity' => $qty,
                'condition' => (string) ($hydrated['condition'] ?: 'New'),
                'package_weight' => trim(($dims['weight_lb'] !== '' ? $dims['weight_lb'].' lb' : '').($dims['weight_oz'] !== '' ? ' '.$dims['weight_oz'].' oz' : '')),
                'package_dimensions' => trim(implode(' x ', array_filter([
                    $dims['length'] !== '' ? 'L: '.$dims['length'] : '',
                    $dims['width'] !== '' ? 'W: '.$dims['width'] : '',
                    $dims['height'] !== '' ? 'H: '.$dims['height'] : '',
                ]))).($dims['length'] !== '' ? ' in' : ''),
                'store_url' => (static function () use ($hydrated, $listing) {
                    $asin = trim((string) ($hydrated['asin'] ?? $listing?->asin1 ?? ''));

                    return $asin !== '' ? 'https://www.amazon.com/dp/'.$asin : null;
                })(),
                'description' => $description,
                'seo_description' => (string) ($pm['seo_description'] ?? $pm['meta_description'] ?? ''),
                'meta_title' => (string) ($pm['meta_title'] ?? ''),
                'short_description' => (string) ($pm['short_description'] ?? ''),
                'images' => $images,
                'hero_image' => $heroImage,
                'amazon_images' => $amazonImages,
                'shopify_images' => $shopifyImages,
                'variations' => $this->variationRowsForSku($sku),
                'metafields' => $metafields,
                'listed_on' => $listedOn,
                'updatable_on' => $updatableOn,
                'not_listed_on' => $enabledChannels,
                'drafts' => $drafts,
                'changelog' => $changelog,
                'master_content' => ListingManagerMasterLoader::contentPack($sku),
                'sync_prefs' => ['siblings' => false, 'parent' => false],
                'shopify_ok' => (bool) ($shopify['success'] ?? false),
                'amazon_media_ok' => $images !== [],
                'updated_at' => $listing?->updated_at?->toDateTimeString(),
                'imported_at' => $listing?->report_imported_at
                    ? Carbon::parse($listing->report_imported_at)->toDateTimeString()
                    : null,
        ];
    }

    /**
     * Save Product Info edits to Product Master (no marketplace API calls).
     */
    public function saveProduct(Request $request)
    {
        $validated = $request->validate([
            'sku' => 'required|string|max:255',
            'title' => 'nullable|string|max:500',
            'description' => 'nullable|string',
            'price' => 'nullable|numeric|min:0',
            'sale_price' => 'nullable|numeric|min:0',
            'upc' => 'nullable|string|max:64',
            'vendor' => 'nullable|string|max:255',
            'manufacturer' => 'nullable|string|max:255',
            'product_type' => 'nullable|string|max:255',
            'tags' => 'nullable|string|max:1000',
            'short_description' => 'nullable|string',
            'meta_title' => 'nullable|string|max:255',
            'seo_description' => 'nullable|string',
            'condition' => 'nullable|string|max:64',
            'bullets' => 'nullable|array|max:5',
            'bullets.*' => 'nullable|string|max:2000',
            'images' => 'nullable|array|max:'.ListingManagerProductPublisher::MAX_IMAGES,
            'images.*' => 'nullable|string|max:2048',
        ]);

        $publisher = new ListingManagerProductPublisher();
        $saved = $publisher->saveLocal((string) $validated['sku'], $validated);
        if (! $saved['saved']) {
            return response()->json(['success' => false, 'message' => $saved['message']], 422);
        }
        ListingManagerProductSnapshots::refreshAfterResponse((string) $validated['sku']);

        return response()->json([
            'success' => true,
            'message' => $saved['message'],
        ]);
    }

    /** product_master columns the Main Store MetaFields tab must never write. */
    private const METAFIELD_LOCKED = ['id', 'sku', 'parent', 'created_at', 'updated_at', 'Values', 'values'];

    private function metafieldIsEditable(string $name): bool
    {
        if ($name === '' || in_array($name, self::METAFIELD_LOCKED, true)) {
            return false;
        }
        if (! preg_match('/^[A-Za-z0-9_]{1,64}$/', $name)) {
            return false;
        }
        if (preg_match('/^(title|description|image|main_image|bullet)/i', $name)) {
            return false;
        }

        return Schema::hasTable('product_master') && Schema::hasColumn('product_master', $name);
    }

    /**
     * Inline edit of a Product Master-backed attribute from the Main Store MetaFields tab.
     */
    public function saveMetafield(Request $request): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'sku' => 'required|string|max:255',
            'name' => 'required|string|max:64',
            'value' => 'nullable|string|max:5000',
        ]);
        $sku = trim($validated['sku']);
        $name = trim($validated['name']);
        $value = trim((string) ($validated['value'] ?? ''));

        if (! $this->metafieldIsEditable($name)) {
            return response()->json([
                'success' => false,
                'message' => 'This attribute is read-only here (it comes from Amazon / Main Store, not Product Master).',
            ], 422);
        }

        $payload = [$name => $value === '' ? null : $value];
        if (Schema::hasColumn('product_master', 'updated_at')) {
            $payload['updated_at'] = now();
        }
        $updated = DB::table('product_master')->where('sku', $sku)->update($payload);
        if ($updated === 0) {
            $updated = DB::table('product_master')->whereRaw('LOWER(TRIM(sku)) = ?', [mb_strtolower($sku)])->update($payload);
        }
        if ($updated === 0) {
            return response()->json(['success' => false, 'message' => 'SKU not found in Product Master.'], 404);
        }
        ListingManagerProductSnapshots::refreshAfterResponse($sku);

        return response()->json([
            'success' => true,
            'message' => 'Saved '.$name.'.',
            'name' => $name,
            'value' => $value,
        ]);
    }

    /**
     * Save Product Info edits and push title / description / price to selected marketplaces.
     */
    public function pushProductToMarketplaces(Request $request)
    {
        $ids = $request->input('channel_ids', $request->input('channel_id'));
        if (! is_array($ids)) {
            $ids = $ids !== null && $ids !== '' ? [$ids] : [];
        }
        $request->merge([
            'channel_ids' => array_values(array_unique(array_filter(array_map('intval', $ids)))),
        ]);

        $validated = $request->validate([
            'sku' => 'required|string|max:255',
            'channel_ids' => 'required|array|min:1',
            'channel_ids.*' => 'integer|exists:channel_master,id',
            'parts' => 'nullable|array',
            'parts.*' => 'string|in:'.implode(',', ListingManagerProductPublisher::PARTS),
            'skip_save' => 'nullable|boolean',
            'update_only' => 'nullable|boolean',
            'title' => 'nullable|string|max:500',
            'description' => 'nullable|string',
            'aplus' => 'nullable|string',
            'variation_type' => 'nullable|string|max:255',
            'variation_name' => 'nullable|string|max:500',
            'price' => 'nullable|numeric|min:0',
            'sale_price' => 'nullable|numeric|min:0',
            'upc' => 'nullable|string|max:64',
            'vendor' => 'nullable|string|max:255',
            'manufacturer' => 'nullable|string|max:255',
            'product_type' => 'nullable|string|max:255',
            'tags' => 'nullable|string|max:1000',
            'short_description' => 'nullable|string',
            'meta_title' => 'nullable|string|max:255',
            'seo_description' => 'nullable|string',
            'condition' => 'nullable|string|max:64',
            'bullets' => 'nullable|array|max:5',
            'bullets.*' => 'nullable|string|max:2000',
            'images' => 'nullable|array|max:'.ListingManagerProductPublisher::MAX_IMAGES,
            'images.*' => 'nullable|string|max:2048',
        ]);

        @set_time_limit(120);
        @ini_set('max_execution_time', '120');

        try {
            $sku = (string) $validated['sku'];
            $parts = array_values($validated['parts'] ?? ['title', 'description', 'price']);
            $updateOnly = $request->boolean('update_only');
            $publisher = new ListingManagerProductPublisher();
            $saved = ['saved' => true, 'message' => 'Product Master already saved.'];
            if (! $request->boolean('skip_save')) {
                $saved = $publisher->saveLocal($sku, $validated);
            }

            // Marketplace content updates (title + bullets + description + images, each a
            // separate upstream call) regularly outlive the gateway timeout, so the modal asks
            // for a background run and polls pushJobStatus() for the per-channel outcome.
            if ($request->boolean('background') && DetachedArtisan::available()) {
                $token = (string) \Illuminate\Support\Str::uuid();
                self::writePushJob($token, [
                    'status' => 'queued',
                    'sku' => $sku,
                    'channel_ids' => array_values($validated['channel_ids']),
                    'fields' => $validated,
                    'parts' => $parts,
                    'update_only' => $updateOnly,
                    'saved' => $saved,
                    'created_at' => now()->toDateTimeString(),
                    'results' => [],
                ]);
                if (DetachedArtisan::spawn('listing-manager:push-channels', [$token])) {
                    return response()->json([
                        'success' => true,
                        'queued' => true,
                        'token' => $token,
                        'message' => 'Marketplace update started in the background.',
                        'saved' => $saved['saved'],
                        'results' => [],
                    ], 202);
                }
                self::forgetPushJob($token);
            }

            $rows = $publisher->pushSelectedChannels(
                $sku,
                self::pushChannels($validated['channel_ids']),
                $validated,
                $parts,
                $updateOnly
            );
            ListingManagerProductSnapshots::refreshAfterResponse($sku);

            return response()->json(self::pushResponseBody($rows, $saved));
        } catch (\Throwable $e) {
            Log::error('ListingManager pushProductToMarketplaces failed', [
                'sku' => $request->input('sku'),
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage() !== '' ? $e->getMessage() : 'Could not update marketplaces.',
                'results' => [],
                'total_success' => 0,
                'total_failed' => 1,
            ], 200);
        }
    }

    public static function pushJobCacheKey(string $token): string
    {
        return 'lm.push-job.'.preg_replace('/[^A-Za-z0-9\-]/', '', $token);
    }

    /**
     * File copy survives php artisan cache:clear, which otherwise drops an in-flight push
     * and the modal reports that the update is no longer tracked.
     */
    public static function pushJobFilePath(string $token): string
    {
        $safe = preg_replace('/[^A-Za-z0-9\-]/', '', $token) ?: 'job';

        return storage_path('app/listing-manager-push/'.$safe.'.json');
    }

    /**
     * @param  array<string, mixed>  $job
     */
    public static function writePushJob(string $token, array $job): void
    {
        Cache::put(self::pushJobCacheKey($token), $job, now()->addHours(2));
        $path = self::pushJobFilePath($token);
        $dir = dirname($path);
        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($path, json_encode($job, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function readPushJob(string $token): ?array
    {
        $job = Cache::get(self::pushJobCacheKey($token));
        if (is_array($job)) {
            return $job;
        }
        $path = self::pushJobFilePath($token);
        if (! is_file($path)) {
            return null;
        }
        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : null;
    }

    public static function forgetPushJob(string $token): void
    {
        Cache::forget(self::pushJobCacheKey($token));
        $path = self::pushJobFilePath($token);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * @param  list<int>  $channelIds
     * @return \Illuminate\Support\Collection<int, ChannelMaster>
     */
    private static function pushChannels(array $channelIds)
    {
        return ChannelMaster::query()
            ->whereIn('id', $channelIds)
            ->get(['id', 'channel']);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array{saved: bool, message: string}  $saved
     * @return array<string, mixed>
     */
    public static function pushResponseBody(array $rows, array $saved): array
    {
        $ok = 0;
        $fail = 0;
        $draftCount = 0;
        $skipped = 0;
        foreach ($rows as $row) {
            if (($row['mode'] ?? '') === 'skipped') {
                $skipped++;
                continue;
            }
            if (! empty($row['success'])) {
                $ok++;
            } else {
                $fail++;
            }
            if (($row['mode'] ?? '') === 'draft') {
                $draftCount++;
            }
        }

        return [
            'success' => $fail === 0,
            'message' => ($saved['message'] ?? '')
                .' Live updates: '.$ok.'.'
                .($fail > 0 ? ' '.$fail.' failed.' : '')
                .($draftCount > 0 ? ' '.$draftCount.' new-to-marketplace channel(s) saved as draft only.' : '')
                .($skipped > 0 ? ' '.$skipped.' not-listed channel(s) skipped.' : ''),
            'saved' => (bool) ($saved['saved'] ?? true),
            'drafts_updated' => $draftCount,
            'total_success' => $ok,
            'total_failed' => $fail,
            'total_skipped' => $skipped,
            'results' => $rows,
        ];
    }

    /**
     * Worker side of the background marketplace update (listing-manager:push-channels).
     *
     * @return array<string, mixed> final job payload
     */
    public function runPushJob(string $token): array
    {
        $job = self::readPushJob($token);
        if (! is_array($job)) {
            return ['status' => 'missing', 'message' => 'Push job not found (expired or never created).'];
        }
        $job['status'] = 'running';
        $job['started_at'] = now()->toDateTimeString();
        self::writePushJob($token, $job);

        $sku = (string) ($job['sku'] ?? '');
        try {
            $publisher = new ListingManagerProductPublisher();
            $rows = $publisher->pushSelectedChannels(
                $sku,
                self::pushChannels(array_map('intval', (array) ($job['channel_ids'] ?? []))),
                (array) ($job['fields'] ?? []),
                (array) ($job['parts'] ?? []),
                (bool) ($job['update_only'] ?? false)
            );
            try {
                ListingManagerProductSnapshots::refreshAfterResponse($sku);
            } catch (\Throwable $e) {
                Log::warning('ListingManager push job: snapshot refresh failed', ['sku' => $sku, 'error' => $e->getMessage()]);
            }
            $body = self::pushResponseBody($rows, (array) ($job['saved'] ?? ['saved' => true, 'message' => '']));
            $job = array_merge($job, $body, ['status' => 'done', 'finished_at' => now()->toDateTimeString()]);
        } catch (\Throwable $e) {
            Log::error('ListingManager push job failed', ['sku' => $sku, 'token' => $token, 'error' => $e->getMessage()]);
            $job['status'] = 'failed';
            $job['success'] = false;
            $job['message'] = $e->getMessage() !== '' ? $e->getMessage() : 'Could not update marketplaces.';
            $job['results'] = [];
            $job['finished_at'] = now()->toDateTimeString();
        }
        unset($job['fields']);
        self::writePushJob($token, $job);

        return $job;
    }

    /**
     * Mark a background push as crashed (called from the worker's shutdown handler).
     */
    public static function failPushJob(string $token, string $reason): void
    {
        $job = self::readPushJob($token);
        if (! is_array($job) || in_array($job['status'] ?? '', ['done', 'failed'], true)) {
            return;
        }
        unset($job['fields']);
        self::writePushJob($token, array_merge($job, [
            'status' => 'failed',
            'success' => false,
            'message' => $reason,
            'results' => [],
            'finished_at' => now()->toDateTimeString(),
        ]));
    }

    /**
     * Poll endpoint for a background marketplace update started by pushProductToMarketplaces().
     */
    public function pushJobStatus(string $token)
    {
        $job = self::readPushJob($token);
        if (! is_array($job)) {
            return response()->json([
                'status' => 'missing',
                'success' => false,
                'message' => 'The background update is no longer tracked (it expired or the server restarted). Check the marketplace directly.',
                'results' => [],
            ], 404);
        }
        $status = (string) ($job['status'] ?? 'queued');
        // A queued job whose worker never picked it up (spawn died) must not spin forever.
        if ($status === 'queued' && ! empty($job['created_at'])) {
            try {
                if (Carbon::parse($job['created_at'])->lt(now()->subMinutes(3))) {
                    self::failPushJob($token, 'The background worker never started. Check storage/logs/detached-artisan.log on the server.');
                    $job = self::readPushJob($token) ?: $job;
                    $status = 'failed';
                }
            } catch (\Throwable) {
                // ignore unparsable timestamps
            }
        }
        unset($job['fields']);

        return response()->json(array_merge($job, ['status' => $status]));
    }

    /**
     * Fetch a Product Master slice for the All Products modal (does not persist).
     */
    public function loadProductFromMaster(Request $request)
    {
        $sku = trim((string) $request->input('sku', ''));
        $source = trim((string) $request->input('source', ''));
        if (in_array(strtolower($source), ['description_aplus', 'aplus', 'aplus_description'], true)) {
            @set_time_limit(90);
            // master_content is re-read on every modal open, so no snapshot rebuild is needed here.
            $payload = ListingManagerMasterLoader::descriptionAplus($sku, $request->boolean('force'));

            return response()->json($payload, ($payload['success'] ?? false) ? 200 : 422);
        }
        $payload = ListingManagerMasterLoader::load($sku, $source);
        $siblings = $request->boolean('sync_siblings');
        $parent = $request->boolean('sync_parent');
        if (($payload['success'] ?? false) && ($siblings || $parent)) {
            $copied = ListingManagerMasterLoader::copyToFamily($sku, $source, $siblings, $parent);
            $payload['copied'] = $copied['copied'];
            $payload['copied_skus'] = $copied['skus'];
            if ($copied['copied'] > 0) {
                $payload['message'] = trim((string) ($payload['message'] ?? 'Synced.')).
                    ' Copied to '.$copied['copied'].' related SKU'.($copied['copied'] === 1 ? '' : 's').'.';
            }
        }

        return response()->json($payload, ($payload['success'] ?? false) ? 200 : 422);
    }

    public function saveMasterField(Request $request): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'sku' => 'required|string|max:255',
            'field' => 'required|string|in:title150,title100,title80,title75,title60,bullet1,bullet2,bullet3,bullet4,bullet5,description_html',
            'value' => 'nullable|string',
            'sync_siblings' => 'sometimes|boolean',
            'sync_parent' => 'sometimes|boolean',
        ]);

        $sku = trim($validated['sku']);
        $field = $validated['field'];
        $value = trim((string) ($validated['value'] ?? ''));
        if ($field === 'title150') {
            $value = mb_substr($value, 0, 170);
        } elseif ($field === 'title100') {
            $value = mb_substr($value, 0, 105);
        } elseif ($field === 'title80') {
            $value = mb_substr($value, 0, 80);
        } elseif ($field === 'title75') {
            $value = mb_substr($value, 0, 75);
        } elseif ($field === 'title60') {
            $value = mb_substr($value, 0, 60);
        }

        if (! Schema::hasTable('product_master')) {
            return response()->json(['success' => false, 'message' => 'product_master is missing.'], 422);
        }

        $column = $field;
        if ($field === 'description_html' && ! Schema::hasColumn('product_master', 'description_html')) {
            $column = Schema::hasColumn('product_master', 'description_1500') ? 'description_1500' : '';
        }
        if ($column === '' || ! Schema::hasColumn('product_master', $column)) {
            return response()->json(['success' => false, 'message' => "Column {$field} is not available."], 422);
        }

        $payload = [
            $column => $value === '' ? null : $value,
            'updated_at' => now(),
        ];
        if ($field === 'description_html' && $column === 'description_html' && Schema::hasColumn('product_master', 'description_1500')) {
            $plain = trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $payload['description_1500'] = $plain === '' ? null : mb_substr($plain, 0, 4000);
        }

        $updated = DB::table('product_master')->where('sku', $sku)->update($payload);
        if ($updated === 0) {
            $updated = DB::table('product_master')->whereRaw('LOWER(TRIM(sku)) = ?', [mb_strtolower($sku)])->update($payload);
        }
        if ($updated === 0) {
            return response()->json(['success' => false, 'message' => 'SKU not found in Product Master.'], 404);
        }

        $source = str_starts_with($field, 'title') ? 'title' : (str_starts_with($field, 'bullet') ? 'bullets' : 'description');
        $copied = ListingManagerMasterLoader::copyToFamily(
            $sku,
            $source,
            $request->boolean('sync_siblings'),
            $request->boolean('sync_parent')
        );
        $pack = ListingManagerMasterLoader::contentPack($sku);
        $message = 'Saved '.$field.'.';
        if ($copied['copied'] > 0) {
            $message .= ' Copied to '.$copied['copied'].' related SKU'.($copied['copied'] === 1 ? '' : 's').'.';
        }

        return response()->json([
            'success' => true,
            'message' => $message,
            'field' => $field,
            'value' => $value,
            'copied' => $copied['copied'],
            'master_content' => $pack,
        ]);
    }

    public function syncFamilyPrefs(): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'success' => true,
            'prefs' => $this->loadSyncFamilyPrefs(),
        ]);
    }

    public function saveSyncFamilyPrefs(Request $request): \Illuminate\Http\JsonResponse
    {
        $request->validate([
            'siblings' => 'required|boolean',
            'parent' => 'required|boolean',
        ]);
        $userId = (int) (Auth::id() ?? 0);
        if ($userId <= 0) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $prefs = $this->rememberSyncFamilyPrefs($request->boolean('siblings'), $request->boolean('parent'));

        return response()->json(['success' => true, 'prefs' => $prefs]);
    }

    /**
     * @return array{siblings: bool, parent: bool}
     */
    private function rememberSyncFamilyPrefs(bool $siblings, bool $parent): array
    {
        $prefs = ['siblings' => $siblings, 'parent' => $parent];
        $userId = (int) (Auth::id() ?? 0);
        if ($userId > 0) {
            Cache::forever(self::SYNC_FAMILY_CACHE.$userId, $prefs);
        }

        return $prefs;
    }

    /**
     * @return array{siblings: bool, parent: bool}
     */
    private function loadSyncFamilyPrefs(): array
    {
        $defaults = ['siblings' => false, 'parent' => false];
        $userId = (int) (Auth::id() ?? 0);
        if ($userId <= 0) {
            return $defaults;
        }
        $saved = Cache::get(self::SYNC_FAMILY_CACHE.$userId);
        if (! is_array($saved)) {
            return $defaults;
        }

        return [
            'siblings' => (bool) ($saved['siblings'] ?? false),
            'parent' => (bool) ($saved['parent'] ?? false),
        ];
    }

    /**
     * Fetch a Product Master slice into a channel draft and persist.
     */
    public function loadDraftFromMaster(Request $request, int $id)
    {
        $draft = ListingManagerChannelDraft::query()->with('channel:id,channel,logo')->findOrFail($id);
        if ($draft->status === 'listed') {
            return response()->json(['success' => false, 'message' => 'Cannot change a published listing from masters.'], 422);
        }

        $source = trim((string) $request->input('source', ''));
        $channelName = (string) ($draft->channel->channel ?? '');
        $payload = ListingManagerMasterLoader::load((string) $draft->seller_sku, $source, $channelName);
        if (! ($payload['success'] ?? false)) {
            return response()->json($payload, 422);
        }

        $details = ListingManagerPublishStatus::normalizeDetails(
            is_array($draft->listing_details) ? $draft->listing_details : []
        );

        if (! empty($payload['title'])) {
            $draft->title = (string) $payload['title'];
        }
        if (array_key_exists('price', $payload) && $payload['price'] !== null) {
            $draft->price = (float) $payload['price'];
        }
        if (array_key_exists('quantity', $payload) && $payload['quantity'] !== null) {
            $draft->quantity = (int) $payload['quantity'];
        }
        if (! empty($payload['description'])) {
            $details['description'] = (string) $payload['description'];
        }
        if (! empty($payload['images']) && is_array($payload['images'])) {
            $family = ListingManagerEditorProfile::family(ListingChannelCounts::normalize($channelName));
            $sourceImages = array_values(array_filter(array_map('strval', $payload['images'])));
            if ($family === 'tiktok') {
                $sourceImages = array_slice($sourceImages, 0, 9);
            }
            $images = ListingManagerImageStore::localizeMany($sourceImages, (string) $draft->seller_sku);
            if ($images === []) {
                $images = $sourceImages;
            }
            if ($images !== []) {
                $details['images'] = $images;
                $details['image_url'] = $images[0];
                $details['image_source_urls'] = ListingManagerImageStore::sourceUrlsForSku((string) $draft->seller_sku);
                $draft->thumbnail_image = $images[0];
                $snap = is_array($draft->amazon_snapshot) ? $draft->amazon_snapshot : [];
                $snap['images'] = $images;
                $snap['thumbnail_image'] = $images[0];
                $draft->amazon_snapshot = $snap;
                $payload['images'] = $images;
            }
        }
        if (! empty($payload['videos']) && is_array($payload['videos'])) {
            $details['videos'] = $payload['videos'];
        }
        if (! empty($payload['bullets']) && is_array($payload['bullets'])) {
            foreach (array_values($payload['bullets']) as $i => $bullet) {
                if ($i > 4) {
                    break;
                }
                $details['bullet_'.($i + 1)] = $bullet;
            }
        }
        foreach (['upc', 'brand', 'manufacturer', 'make', 'model', 'finish', 'year', 'condition_name', 'shipping_profile_id', 'package_length', 'package_width', 'package_height', 'package_weight_lb', 'package_weight_oz'] as $key) {
            if (array_key_exists($key, $payload) && $payload[$key] !== null && $payload[$key] !== '') {
                $details[$key] = $payload[$key];
            }
        }

        $details = $this->ensureIdentifierDefaults($details, (string) $draft->seller_sku);
        $draft->listing_details = $details;
        $ready = ListingManagerPublishStatus::readiness(
            $draft->title,
            $draft->price,
            $draft->quantity,
            $details,
            (string) $draft->status,
            $channelName
        );
        $draft->status = $ready['ready'] ? 'ready' : 'draft';
        $draft->save();

        $payload['draft'] = $this->serializeDraft($draft->fresh()->load('channel:id,channel,logo'), true);

        return response()->json($payload);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function parentGroups(Request $request)
    {
        $q = trim((string) $request->input('q', ''));

        return response()->json([
            'success' => true,
            'groups' => ListingManagerFamily::parentGroups($q),
        ]);
    }

    /**
     * Variation Master title, description, and bullets stored on the PARENT row.
     */
    public function variationContent(Request $request)
    {
        $sku = trim((string) $request->query('sku', ''));
        $parent = ListingManagerFamily::normalizeParentKey((string) $request->query('parent', ''));
        if ($parent === '' && $sku !== '') {
            $parent = ListingManagerFamily::parentKey($sku);
        }
        if ($parent === '') {
            return response()->json(['success' => false, 'message' => 'Pick a parent group first.'], 422);
        }

        \App\Support\Marketplace\VariationListingContent::forget($parent);
        $content = \App\Support\Marketplace\VariationListingContent::forParent($parent);
        if ($content['title'] === '' && $content['description'] === '' && $content['bullets'] === [] && $content['aplus'] === '' && $content['images'] === []) {
            return response()->json([
                'success' => false,
                'message' => 'Variation Master has no title, description, A+ content, bullets or images for '.$parent.'.',
            ]);
        }

        // Same rule as a Missing L publish: A+ HTML where the marketplace takes it, the text description elsewhere.
        $channel = trim((string) $request->query('channel', ''));
        $description = \App\Support\Marketplace\VariationListingContent::pickDescription($content, $channel);
        $usedAplus = $content['aplus'] !== '' && $description === $content['aplus'];

        return response()->json([
            'success' => true,
            'parent' => $parent,
            'title' => $content['title'],
            'description' => $description,
            'description_kind' => $usedAplus ? 'aplus' : 'text',
            'aplus' => $content['aplus'],
            'bullets' => $content['bullets'],
            'images' => $content['images'],
            'message' => 'Loaded from Variation Master ('.$parent.')'.($usedAplus ? ' with the A+ content' : '').'.',
        ]);
    }

    public function familyByParent(Request $request)
    {
        $parent = trim((string) $request->input('parent', ''));
        $sku = trim((string) $request->input('sku', ''));
        if ($parent === '') {
            return response()->json(['success' => false, 'message' => 'Parent group is required.'], 422);
        }

        $family = ListingManagerFamily::forParent($parent, $sku);

        return response()->json([
            'success' => true,
            'family' => $family,
            'variations' => $this->variationRowsForSku($sku !== '' ? $sku : (string) ($family['skus'][0] ?? ''), $family['parent'] ?? $parent),
        ]);
    }

    private function variationRowsForSku(string $sku, ?string $parent = null): array
    {
        $parent = trim((string) $parent);
        $family = $parent !== ''
            ? ListingManagerFamily::forParent($parent, $sku)
            : ListingManagerFamily::forSku($sku);
        $rows = [];
        foreach ($family['children'] as $child) {
            $childSku = (string) $child['sku'];
            try {
                $hydrated = ListingManagerAmazonHydrator::hydrate($childSku, false);
                $listing = AmazonListingRaw::query()->where('seller_sku', $childSku)->first();
            } catch (\Throwable $e) {
                $hydrated = ['title' => $childSku, 'price' => null, 'quantity' => null, 'asin' => null];
                $listing = null;
            }
            $rows[] = [
                'sku' => $childSku,
                'title' => $hydrated['title'] ?: $childSku,
                'price' => $hydrated['price'] ?? null,
                'quantity' => ListingManagerAmazonHydrator::shopifyQuantity($childSku, false) ?? ($hydrated['quantity'] ?? null),
                'asin' => $hydrated['asin'] ?? $listing?->asin1,
                'is_current' => (bool) $child['is_current'],
                'variation_label' => $child['variation_label'],
                'variation_type' => (string) ($child['variation_type'] ?? ''),
                'variation_name' => (string) ($child['variation_name'] ?? ''),
                'parent' => $family['parent'],
            ];
        }

        return $rows;
    }

    /**
     * @param  list<mixed>  $skus
     * @return list<string>
     */
    private function uniqueNormalizedSkus(array $skus): array
    {
        $out = [];
        foreach ($skus as $sku) {
            $sku = preg_replace('/\s+/u', ' ', trim((string) $sku)) ?? trim((string) $sku);
            if ($sku === '') {
                continue;
            }
            $key = strtoupper($sku);
            if (isset($out[$key])) {
                continue;
            }
            $out[$key] = $sku;
        }

        return array_values($out);
    }

    private function channelHasConnectedListingApi(string $channelName): bool
    {
        $channelName = trim($channelName);
        if ($channelName === '') {
            return false;
        }

        return app(MarketplaceApiConfigService::class)->isConfigured($channelName);
    }

    private function findChannelDraft(int $channelId, string $sku): ?ListingManagerChannelDraft
    {
        $sku = preg_replace('/\s+/u', ' ', trim($sku)) ?? trim($sku);
        if ($sku === '') {
            return null;
        }

        $normalized = strtoupper($sku);

        return ListingManagerChannelDraft::query()
            ->where('channel_id', $channelId)
            ->where(function ($q) use ($sku, $normalized) {
                $q->where('seller_sku', $sku)
                    ->orWhereRaw('UPPER(TRIM(seller_sku)) = ?', [$normalized])
                    ->orWhereRaw("UPPER(TRIM(REGEXP_REPLACE(seller_sku, '[[:space:]]+', ' '))) = ?", [$normalized]);
            })
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function upsertChannelDraft(int $channelId, string $sku, array $payload): string
    {
        $sku = preg_replace('/\s+/u', ' ', trim($sku)) ?? trim($sku);
        $existing = $this->findChannelDraft($channelId, $sku);

        try {
            if ($existing) {
                if ($existing->status !== 'listed') {
                    $existing->fill($payload)->save();
                }

                return 'updated';
            }

            ListingManagerChannelDraft::create(array_merge($payload, [
                'channel_id' => $channelId,
                'seller_sku' => $sku,
            ]));

            return 'created';
        } catch (QueryException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) !== 1062 && ! str_contains(strtolower($e->getMessage()), 'duplicate')) {
                throw $e;
            }

            $existing = $this->findChannelDraft($channelId, $sku);
            if ($existing && $existing->status !== 'listed') {
                $existing->fill($payload)->save();
            }

            return 'updated';
        }
    }

    private static function firstFilled(array $values): string
    {
        foreach ($values as $v) {
            $s = trim((string) ($v ?? ''));
            if ($s !== '') {
                return $s;
            }
        }

        return '';
    }

    /**
     * Shopify products that are not already in the Amazon catalog grid.
     *
     * @param  array<string, bool>  $excludeNormSkus
     * @return list<array<string, mixed>>
     */
    private function shopifyListingManagerRows(string $qName, string $qSku, string $productType, string $status, array $excludeNormSkus): array
    {
        $status = strtolower(trim($status));
        if ($status !== '' && $status !== 'all' && $status !== 'new') {
            return [];
        }

        $out = [];
        $seen = $excludeNormSkus;

        if (Schema::hasTable('shopify_catalog_variants') && Schema::hasTable('shopify_catalog_products')) {
            $query = DB::table('shopify_catalog_variants as v')
                ->join('shopify_catalog_products as p', 'p.id', '=', 'v.shopify_catalog_product_id')
                ->where('p.store', 'main')
                ->whereNotNull('v.sku')
                ->where('v.sku', '!=', '')
                ->whereRaw("LOWER(v.sku) NOT LIKE '%parent%'");
            if ($qSku !== '') {
                $query->where('v.sku', 'like', '%'.$qSku.'%');
            }
            if ($qName !== '') {
                $query->where('p.title', 'like', '%'.$qName.'%');
            }
            if ($productType !== '' && strtolower($productType) !== 'all') {
                $query->where('p.product_type', $productType);
            }
            $rows = $query->orderBy('p.title')->orderBy('v.sku')->get([
                'v.sku',
                'p.title',
                'v.variant_title',
                'v.price',
                'v.inventory_quantity',
                'p.product_type',
                'p.vendor',
            ]);
            $skuImages = [];
            $skus = $rows->pluck('sku')->map(fn ($s) => trim((string) $s))->filter()->unique()->values()->all();
            if ($skus !== [] && Schema::hasTable('shopify_skus')) {
                $skuImages = ShopifySku::query()
                    ->whereIn('sku', $skus)
                    ->whereNotNull('image_src')
                    ->where('image_src', '!=', '')
                    ->pluck('image_src', 'sku')
                    ->all();
            }
            foreach ($rows as $row) {
                $sku = trim((string) ($row->sku ?? ''));
                $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
                if ($sku === '' || ($norm !== '' && isset($seen[$norm]))) {
                    continue;
                }
                if ($norm !== '') {
                    $seen[$norm] = true;
                }
                $qty = (int) ($row->inventory_quantity ?? 0);
                $thumb = trim((string) ($skuImages[$sku] ?? ''));
                $out[] = [
                    'id' => 'shopify-'.$sku,
                    'thumbnail' => $thumb !== '' ? $thumb : null,
                    'hero_image' => $thumb !== '' ? $thumb : null,
                    'name' => trim((string) ($row->title ?: $sku)),
                    'sku' => $sku,
                    'asin' => null,
                    'origin' => 'Shopify',
                    'manage_stock' => 'Yes',
                    'in_stock' => $qty > 0 ? 'Yes' : 'No',
                    'total_available' => $qty,
                    'qty_source' => 'shopify',
                    'variants' => 0,
                    'price' => $row->price !== null ? (float) $row->price : null,
                    'sale_price' => null,
                    'list_price' => null,
                    'product_type' => $row->product_type,
                    'condition' => 'New',
                    'brand' => $row->vendor,
                    'draft_channels' => 0,
                ];
            }

            return $out;
        }

        if (! Schema::hasTable('shopify_skus')) {
            return [];
        }

        $query = ShopifySku::query()
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->whereRaw("LOWER(sku) NOT LIKE '%parent%'");
        if ($qSku !== '') {
            $query->where('sku', 'like', '%'.$qSku.'%');
        }
        if ($qName !== '') {
            $query->where('product_title', 'like', '%'.$qName.'%');
        }
        $rows = $query->orderBy('product_title')->orderBy('sku')->get([
            'id', 'sku', 'product_title', 'image_src', 'price', 'available_to_sell', 'inv',
        ]);
        foreach ($rows as $row) {
            $sku = trim((string) $row->sku);
            $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
            if ($sku === '' || ($norm !== '' && isset($seen[$norm]))) {
                continue;
            }
            if ($norm !== '') {
                $seen[$norm] = true;
            }
            $qty = (int) ($row->available_to_sell ?? $row->inv ?? 0);
            $thumb = trim((string) ($row->image_src ?? ''));
            $out[] = [
                'id' => 'shopify-'.$row->id,
                'thumbnail' => $thumb !== '' ? $thumb : null,
                'hero_image' => $thumb !== '' ? $thumb : null,
                'name' => trim((string) ($row->product_title ?: $sku)),
                'sku' => $sku,
                'asin' => null,
                'origin' => 'Shopify',
                'manage_stock' => 'Yes',
                'in_stock' => $qty > 0 ? 'Yes' : 'No',
                'total_available' => $qty,
                'qty_source' => 'shopify',
                'variants' => 0,
                'price' => $row->price !== null ? (float) $row->price : null,
                'sale_price' => null,
                'list_price' => null,
                'product_type' => null,
                'condition' => 'New',
                'brand' => null,
                'draft_channels' => 0,
            ];
        }

        return $out;
    }

    /**
     * Import / refresh all Amazon listing details into amazon_listings_raw.
     */
    public function importFromAmazon(Request $request)
    {
        try {
            set_time_limit(0);
            $service = new AmazonSpApiService();
            $result = $service->fetchAndStoreListingsReport();

            if (! ($result['success'] ?? false)) {
                return response()->json([
                    'success' => false,
                    'message' => $result['message'] ?? 'Amazon import failed.',
                ], 422);
            }

            $count = (int) ($result['count'] ?? 0);

            return response()->json([
                'success' => true,
                'message' => "Imported {$count} Amazon listings successfully.",
                'count' => $count,
            ]);
        } catch (\Throwable $e) {
            Log::error('ListingManager importFromAmazon failed: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Import / refresh all Shopify main-store products into listing manager.
     */
    public function importFromShopify(Request $request)
    {
        try {
            set_time_limit(0);
            $result = app(ShopifyCatalogSyncService::class)->syncCatalog('main');
            $variants = (int) ($result['variants'] ?? 0);
            $products = (int) ($result['products'] ?? 0);
            if ($products === 0 && $variants === 0 && ! ($result['completed'] ?? false)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Shopify import failed. Check Shopify API credentials and try again.',
                ], 422);
            }

            return response()->json([
                'success' => true,
                'message' => "Imported {$products} Shopify products ({$variants} variants).",
                'count' => $variants,
                'products' => $products,
            ]);
        } catch (\Throwable $e) {
            Log::error('ListingManager importFromShopify failed: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Channels available for "List Products On Channel" modal.
     */
    public function channels(Request $request)
    {
        $allActive = ChannelMaster::query()
            ->whereNotNull('channel')
            ->where('channel', '!=', '')
            ->get(['id', 'channel', 'logo', 'status'])
            ->filter(function ($c) {
                return ListingManagerPublishDispatcher::supportsListingApi((string) $c->channel);
            })
            ->sortBy(fn ($c) => strtolower(trim((string) $c->status)) === 'active' ? 0 : 1)
            ->unique(fn ($c) => ListingChannelCounts::normalize((string) $c->channel))
            ->sortBy(fn ($c) => strtolower((string) $c->channel))
            ->values();

        // Every active channel with a listing API is offered; an older saved subset hid some of them.
        $enabledIds = $allActive->pluck('id')->map(fn ($id) => (int) $id)->all();

        $enabledSet = array_fill_keys(array_map('intval', $enabledIds), true);

        $channels = $allActive->map(function ($c) use ($enabledSet) {
            return [
                'id' => $c->id,
                'channel' => $c->channel,
                'logo' => $c->logo,
                'enabled' => isset($enabledSet[(int) $c->id]),
                'listing_url' => ListingChannelCounts::listingUrl((string) $c->channel),
            ];
        })->values();

        return response()->json([
            'success' => true,
            'channels' => $channels,
            'enabled_ids' => array_values(array_map('intval', $enabledIds)),
        ]);
    }

    /**
     * Save which marketplaces appear in the List-on-Channel modal.
     */
    public function saveEnabledChannels(Request $request)
    {
        $request->validate([
            'channel_ids' => 'required|array',
            'channel_ids.*' => 'integer|exists:channel_master,id',
        ]);

        if (! Schema::hasTable('listing_manager_enabled_channels')) {
            return response()->json(['success' => false, 'message' => 'Run migrations first.'], 500);
        }

        $ids = array_values(array_unique(array_map('intval', $request->input('channel_ids', []))));

        ListingManagerEnabledChannel::query()->delete();
        foreach ($ids as $i => $id) {
            ListingManagerEnabledChannel::create([
                'channel_id' => $id,
                'is_enabled' => true,
                'sort_order' => $i,
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Marketplaces updated.',
            'enabled_ids' => $ids,
        ]);
    }

    /**
     * Add selected Amazon products to channel drafts (List Products On Channel).
     */
    public function addToChannelDrafts(Request $request)
    {
        $request->validate([
            'skus' => 'required|array|min:1',
            'skus.*' => 'string|max:255',
            'channel_ids' => 'required|array|min:1',
            'channel_ids.*' => 'integer|exists:channel_master,id',
        ]);

        if (! Schema::hasTable('listing_manager_channel_drafts')) {
            return response()->json(['success' => false, 'message' => 'Run migrations first.'], 500);
        }

        try {
        $skus = $this->uniqueNormalizedSkus($request->input('skus', []));
        if ($request->boolean('include_siblings')) {
            $expanded = [];
            foreach ($skus as $sku) {
                foreach (ListingManagerFamily::forSku($sku)['skus'] as $child) {
                    $expanded[] = $child;
                }
            }
            $skus = $this->uniqueNormalizedSkus($expanded);
        }
        $channelIds = array_values(array_unique(array_map('intval', $request->input('channel_ids', []))));

        $channelMap = ChannelMaster::query()
            ->whereIn('id', $channelIds)
            ->pluck('channel', 'id');

        $created = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($channelIds as $channelId) {
            $channelName = (string) ($channelMap[$channelId] ?? '');
            foreach ($skus as $sku) {
                try {
                $hydrated = ListingManagerAmazonHydrator::hydrate($sku, false, $channelName);
                if (! empty($hydrated['images'])) {
                    $hydrated['images'] = ListingManagerImageStore::localizeMany($hydrated['images'], $sku);
                    $hydrated['thumbnail'] = $hydrated['images'][0] ?? $hydrated['thumbnail'];
                }
                if ($hydrated['title'] === '' && $hydrated['images'] === [] && $hydrated['price'] === null) {
                        if (! AmazonListingRaw::query()->where('seller_sku', $sku)->exists()) {
                            $skipped++;
                            continue;
                        }
                    }

                    $details = $this->ensureIdentifierDefaults(
                        ListingManagerAmazonHydrator::detailsFromHydration($hydrated, [], $channelName),
                        $sku
                    );
                    $details['image_source_urls'] = ListingManagerImageStore::sourceUrlsForSku($sku);
                    $ready = ListingManagerPublishStatus::readiness(
                        $hydrated['title'],
                        $hydrated['price'],
                        $hydrated['quantity'],
                        $details,
                        'draft',
                        $channelName
                    );

                    $payload = [
                        'asin' => $hydrated['asin'],
                        'title' => $hydrated['title'],
                        'thumbnail_image' => $hydrated['thumbnail'],
                        'price' => $hydrated['price'],
                        'quantity' => $hydrated['quantity'],
                        'status' => $ready['ready'] ? 'ready' : 'draft',
                        'listing_details' => $details,
                        'amazon_snapshot' => $hydrated['snapshot'],
                        'created_by' => optional(Auth::user())->id,
                        'notes' => 'Added from Listing Manager',
                    ];

                    $result = $this->upsertChannelDraft($channelId, $sku, $payload);
                    if ($result === 'created') {
                        $created++;
                    } else {
                        $updated++;
                    }
                } catch (\Throwable $skuError) {
                    Log::warning('ListingManager draft skip: '.$skuError->getMessage(), [
                        'sku' => $sku,
                        'channel_id' => $channelId,
                    ]);
                    $skipped++;
                }
            }
        }

        $channelNames = $channelMap->implode(', ');

        return response()->json([
            'success' => true,
            'message' => "Added {$created} draft(s)" . ($updated ? ", updated {$updated}" : '') .
                " for: {$channelNames}." .
                ' Open Channel Listings → complete required fields → Save & Publish.',
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
        ]);
        } catch (\Throwable $e) {
            Log::error('ListingManager addToChannelDrafts failed: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Could not add drafts: '.$e->getMessage(),
            ], 422);
        }
    }

    /**
     * Channel Drafts grid for Listing Manager.
     */
    public function drafts(Request $request)
    {
        if (! Schema::hasTable('listing_manager_channel_drafts')) {
            return response()->json(['success' => true, 'data' => [], 'meta' => ['total' => 0]]);
        }

        $channelId = (int) $request->input('channel_id', 0);
        $status = trim((string) $request->input('status', 'all'));
        $tab = strtolower(trim((string) $request->input('tab', 'drafts'))); // drafts|active|all
        $q = trim((string) $request->input('q', ''));
        $qSku = trim((string) $request->input('q_sku', ''));

        $query = ListingManagerChannelDraft::query()->with('channel:id,channel,logo');

        if ($channelId > 0) {
            $query->where('channel_id', $channelId);
        }
        if ($status !== '' && strtolower($status) !== 'all') {
            $query->where('status', $status);
        }
        if ($tab === 'drafts') {
            $query->whereIn('status', ['draft', 'ready', 'queued', 'failed']);
        } elseif ($tab === 'active') {
            $query->where('status', 'listed');
        }
        if ($q !== '') {
            $query->where(function ($w) use ($q) {
                $w->where('title', 'like', '%' . $q . '%')
                    ->orWhere('asin', 'like', '%' . $q . '%');
            });
        }
        if ($qSku !== '') {
            $query->where('seller_sku', 'like', '%' . $qSku . '%');
        }

        $rows = $query->orderByDesc('updated_at')->limit(2000)->get();
        $imageLookups = $this->imageLookupsForSkus($rows->pluck('seller_sku')->unique()->values()->all());

        $data = $rows->map(function (ListingManagerChannelDraft $d) use ($imageLookups) {
            $row = $this->serializeDraft($d);
            $sku = trim((string) ($row['sku'] ?? ''));
            $row['hero_image'] = $imageLookups['hero'][$sku] ?? ($row['thumbnail'] ?? null);

            return $row;
        })->values();
        if ($tab === 'active') {
            $data = $data->filter(fn (array $row) => ($row['status'] ?? '') === 'listed')->values();
        } elseif ($tab === 'drafts') {
            $data = $data->filter(fn (array $row) => in_array((string) ($row['status'] ?? ''), ['draft', 'ready', 'queued', 'failed'], true))->values();
        }

        $baseMeta = ListingManagerChannelDraft::query();
        if ($channelId > 0) {
            $baseMeta->where('channel_id', $channelId);
        }
        $draftCount = (clone $baseMeta)->whereIn('status', ['draft', 'ready', 'queued', 'failed'])->count();
        $activeCount = (clone $baseMeta)->where('status', 'listed')->count();

        return response()->json([
            'success' => true,
            'data' => $data,
            'meta' => [
                'total' => $data->count(),
                'drafts_tab' => $draftCount,
                'active_tab' => $activeCount,
                'draft' => $data->where('status', 'draft')->count(),
                'ready' => $data->where('status', 'ready')->count(),
                'listed' => $data->where('status', 'listed')->count(),
                'failed' => $data->where('status', 'failed')->count(),
                'missing_info' => $data->where('ui_status', 'Missing Info')->count(),
            ],
        ]);
    }

    public function showDraft(int $id)
    {
        $draft = ListingManagerChannelDraft::query()->with('channel:id,channel,logo')->findOrFail($id);
        try {
            $this->backfillDraftFromStore($draft);
        } catch (\Throwable $e) {
            Log::warning('ListingManager showDraft backfill: '.$e->getMessage(), ['id' => $id]);
        }
        try {
            $this->persistDraftImages($draft->fresh());
        } catch (\Throwable $e) {
            Log::warning('ListingManager showDraft images: '.$e->getMessage(), ['id' => $id]);
        }
        try {
            $this->ensureDraftMediaAndPackage($draft->fresh(['channel:id,channel,logo']));
        } catch (\Throwable $e) {
            Log::warning('ListingManager showDraft media/package: '.$e->getMessage(), ['id' => $id]);
        }

        return response()->json([
            'success' => true,
            'draft' => $this->serializeDraft($draft->fresh()->load('channel:id,channel,logo'), true),
        ]);
    }

    /**
     * Force reload title/description/images/price/package from Amazon / product_master.
     */
    public function reloadDraftFromStore(int $id)
    {
        $draft = ListingManagerChannelDraft::query()->with('channel:id,channel,logo')->findOrFail($id);
        if ($draft->status === 'listed') {
            return response()->json(['success' => false, 'message' => 'Cannot reload a published listing.'], 422);
        }

        ListingManagerImageStore::forgetSku((string) $draft->seller_sku);
        $this->backfillDraftFromStore($draft, true);
        $this->persistDraftImages($draft->fresh(), true);

        return response()->json([
            'success' => true,
            'message' => 'Reloaded from main store (Shopify description + Amazon catalog).',
            'draft' => $this->serializeDraft($draft->fresh()->load('channel:id,channel,logo'), true),
        ]);
    }

    /**
     * Pull live title, description, images, quantity, and price from Shopify for this SKU.
     */
    public function fetchDraftFromShopify(int $id)
    {
        $draft = ListingManagerChannelDraft::query()->with('channel:id,channel,logo')->findOrFail($id);
        if ($draft->status === 'listed') {
            return response()->json(['success' => false, 'message' => 'Cannot fetch Shopify data onto a published listing.'], 422);
        }

        $sku = trim((string) $draft->seller_sku);
        if ($sku === '') {
            return response()->json(['success' => false, 'message' => 'Draft is missing a SKU.'], 422);
        }

        try {
            $shopify = app(ShopifyApiService::class)->fetchProductDescriptionHtml($sku);
        } catch (\Throwable $e) {
            Log::warning('ListingManager fetchDraftFromShopify failed: '.$e->getMessage(), ['sku' => $sku]);

            return response()->json([
                'success' => false,
                'message' => 'Shopify fetch failed. Check Shopify API credentials and try again.',
            ], 422);
        }

        if (! ($shopify['success'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => $shopify['message'] ?? 'No Shopify product found for this SKU.',
            ], 422);
        }

        $channelName = (string) ($draft->channel->channel ?? '');
        $details = ListingManagerPublishStatus::normalizeDetails(
            is_array($draft->listing_details) ? $draft->listing_details : []
        );

        $title = trim((string) ($shopify['title'] ?? ''));
        $html = trim((string) ($shopify['html'] ?? ''));
        $sourceImages = [];
        foreach (($shopify['images'] ?? []) as $url) {
            $url = trim((string) $url);
            if ($url !== '' && preg_match('#^https?://#i', $url) && ! in_array($url, $sourceImages, true)) {
                $sourceImages[] = $url;
            }
        }

        $qty = ListingManagerAmazonHydrator::shopifyQuantity($sku, true);
        $price = null;
        $shopifyRow = ShopifySku::firstForProductSku($sku);
        if ($shopifyRow && $shopifyRow->price !== null && (float) $shopifyRow->price > 0) {
            $price = (float) $shopifyRow->price;
        }

        $applied = [];
        if ($title !== '') {
            $draft->title = $title;
            $applied[] = 'title';
        }
        if ($html !== '') {
            $details['description'] = $html;
            $applied[] = 'description';
        }
        if ($sourceImages !== []) {
            $family = ListingManagerEditorProfile::family(ListingChannelCounts::normalize($channelName));
            if ($family === 'tiktok') {
                $sourceImages = array_slice($sourceImages, 0, 9);
            }
            $images = ListingManagerImageStore::localizeMany($sourceImages, $sku);
            if ($images === []) {
                $images = $sourceImages;
            }
            if ($images !== []) {
                $details['images'] = $images;
                $details['image_url'] = $images[0];
                $details['image_source_urls'] = ListingManagerImageStore::sourceUrlsForSku($sku);
                $draft->thumbnail_image = $images[0];
                $applied[] = 'images';
            }
        }
        if ($qty !== null) {
            $draft->quantity = (int) $qty;
            $applied[] = 'quantity';
        }
        if ($price !== null) {
            $draft->price = $price;
            $applied[] = 'price';
        }

        if ($applied === []) {
            return response()->json([
                'success' => false,
                'message' => 'Shopify returned this SKU but title, description, images, and quantity were empty.',
            ], 422);
        }

        $details = $this->ensureIdentifierDefaults($details, $sku);
        $draft->listing_details = $details;
        $snap = is_array($draft->amazon_snapshot) ? $draft->amazon_snapshot : [];
        if ($html !== '') {
            $snap['product_description'] = $html;
        }
        if ($title !== '') {
            $snap['item_name'] = $title;
            $snap['title'] = $title;
        }
        if (! empty($details['images'])) {
            $snap['images'] = $details['images'];
            $snap['thumbnail_image'] = $details['images'][0];
        }
        $snap['description_source'] = 'shopify';
        if (! empty($shopify['product_id'])) {
            $snap['shopify_product_id'] = $shopify['product_id'];
        }
        $draft->amazon_snapshot = $snap;

        $ready = ListingManagerPublishStatus::readiness(
            $draft->title,
            $draft->price,
            $draft->quantity,
            $details,
            (string) $draft->status,
            $channelName
        );
        $draft->status = $ready['ready'] ? 'ready' : 'draft';
        $draft->save();

        $fresh = $draft->fresh()->load('channel:id,channel,logo');

        return response()->json([
            'success' => true,
            'message' => 'Fetched from Shopify: '.implode(', ', $applied).'.',
            'title' => $fresh->title,
            'description' => $details['description'] ?? '',
            'images' => $details['images'] ?? [],
            'quantity' => $fresh->quantity,
            'price' => $fresh->price,
            'draft' => $this->serializeDraft($fresh, true),
        ]);
    }

    /**
     * Load description HTML from Amazon, Description Master, or Shopify.
     */
    public function loadDescriptionFromStore(Request $request, int $id)
    {
        $draft = ListingManagerChannelDraft::query()->with('channel:id,channel,logo')->findOrFail($id);
        if ($draft->status === 'listed') {
            return response()->json(['success' => false, 'message' => 'Cannot change description on a published listing.'], 422);
        }

        $source = strtolower(trim((string) $request->input('source', 'shopify')));
        $sku = (string) $draft->seller_sku;
        $html = '';
        $label = 'Shopify';

        if ($source === 'amazon') {
            $html = ListingManagerAmazonHydrator::amazonDescription($sku);
            $label = 'Amazon';
        } elseif (in_array($source, ['description_master', 'master', 'description-master'], true)) {
            $html = ListingManagerAmazonHydrator::descriptionMaster($sku);
            $label = 'Description Master';
        } elseif (in_array($source, ['aplus', 'a+', 'a_plus'], true)) {
            $source = 'aplus';
            $label = 'A+ Content';
            $html = $this->resolveAplusContent($sku);
            if ($html === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'No A+ content stored or fetchable for this SKU. Open Description Master → A+ Content to fetch or write it.',
                ], 422);
            }
        } else {
            $html = ListingManagerAmazonHydrator::shopifyDescription($sku);
            $label = 'Shopify';
        }

        if (trim($html) === '') {
            return response()->json([
                'success' => false,
                'message' => 'No description found on '.$label.' for this SKU.',
            ], 422);
        }

        $details = ListingManagerPublishStatus::normalizeDetails(
            is_array($draft->listing_details) ? $draft->listing_details : []
        );
        $details['description'] = $html;
        $draft->listing_details = $details;
        $snap = is_array($draft->amazon_snapshot) ? $draft->amazon_snapshot : [];
        $snap['product_description'] = $html;
        $snap['description_source'] = $source;
        $draft->amazon_snapshot = $snap;

        $channelName = (string) ($draft->channel->channel ?? '');
        $ready = ListingManagerPublishStatus::readiness(
            $draft->title,
            $draft->price,
            $draft->quantity,
            $details,
            (string) $draft->status,
            $channelName
        );
        $draft->status = $ready['ready'] ? 'ready' : 'draft';
        $draft->save();

        return response()->json([
            'success' => true,
            'message' => 'Description loaded from '.$label.'.',
            'source' => $source,
            'description' => $html,
            'images' => [],
            'draft' => $this->serializeDraft($draft->fresh()->load('channel:id,channel,logo'), true),
        ]);
    }

    /**
     * A+ HTML for a SKU: stored Shopify A+ (Description Master → A+ Content), fetched once from Shopify
     * when missing, then the stored Amazon A+ as a last resort.
     */
    private function resolveAplusContent(string $sku): string
    {
        $sku = trim($sku);
        if ($sku === '') {
            return '';
        }
        try {
            $product = \App\Models\ProductMaster::query()->where('sku', $sku)->first();
            if (! $product) {
                return '';
            }
            if (\App\Services\Support\ShopifyAplusContentSync::isSchemaReady()) {
                if (! \App\Services\Support\ShopifyAplusContentSync::hasContent($product)) {
                    try {
                        $res = app(\App\Services\Support\ShopifyAplusContentSync::class)->fetchAndStore($product, false);
                        if (isset($res['product']) && $res['product'] instanceof \App\Models\ProductMaster) {
                            $product = $res['product'];
                        }
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning('ListingManager: A+ fetch failed', ['sku' => $sku, 'error' => $e->getMessage()]);
                    }
                }
                $html = trim((string) ($product->shopify_aplus_content ?? ''));
                if ($html !== '') {
                    return $html;
                }
            }
            $amazon = trim((string) ($product->amazon_aplus_content ?? ''));

            return $amazon;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('ListingManager: resolveAplusContent failed', ['sku' => $sku, 'error' => $e->getMessage()]);

            return '';
        }
    }

    public function searchCategories(Request $request)
    {
        $q = trim((string) $request->input('q', ''));
        $channel = trim((string) $request->input('channel', ''));
        $title = trim((string) $request->input('title', ''));
        $description = trim((string) $request->input('description', ''));
        $family = ListingManagerEditorProfile::family(ListingChannelCounts::normalize($channel));

        if ($family === 'tiktok') {
            $key = ListingChannelCounts::normalize($channel);
            $svc = in_array($key, ['tiktok2', 'tiktokshop2', 'tiktoktwo'], true)
                ? app(TikTok2ShopService::class)
                : app(TikTokShopService::class);
            $result = $svc->searchListingCategories($q, $title, $description);

            return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
        }

        if ($family === 'reverb') {
            $result = app(ReverbApiService::class)->searchListingCategories($q, $title);

            return response()->json($result);
        }

        if ($family === 'shein') {
            $result = app(SheinApiService::class)->searchListingCategories($q, $title);

            return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
        }

        if ($family === 'wayfair') {
            $group = trim((string) $request->input('group', ''));
            $result = app(WayfairApiService::class)->searchListingClasses($q, $title, true, $group);

            return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
        }

        if ($family === 'amazon') {
            $result = app(AmazonSpApiService::class)->searchProductTypes($q, $title);

            return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
        }

        if ($family === 'temu') {
            $key = ListingChannelCounts::normalize($channel);
            $svc = match (true) {
                in_array($key, ['temu2', 'temutwo'], true) => app(Temu2ListingPublishService::class),
                in_array($key, ['temu3', 'temuthree'], true) => app(Temu3ListingPublishService::class),
                default => app(TemuListingPublishService::class),
            };
            $result = $svc->searchListingCategories($q, $title);

            return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
        }

        if ($family === 'faire') {
            $result = app(FaireApiService::class)->searchTaxonomyTypes($q !== '' ? $q : $title);

            return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
        }

        if ($family === 'newegg') {
            $key = ListingChannelCounts::normalize($channel);
            $platform = in_array($key, ['neweggb2b', 'newegg-b2b', 'newegg_b2b'], true) ? 'b2b' : 'b2c';
            $api = app(NeweggApiService::class);
            $result = $request->boolean('all')
                ? $api->allListingCategories($platform)
                : $api->searchListingCategories($q, $title, $platform);

            return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
        }

        if ($family === 'mirakl') {
            $result = app(\App\Services\MarketplaceManager\MiraklListingPublishService::class)
                ->searchListingCategories($q, $channel, $title, trim((string) $request->input('sku', '')));

            return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
        }

        if ($family === 'topdawg') {
            $result = app(\App\Services\MarketplaceManager\TopDawgListingPublishService::class)
                ->searchListingCategories($q, $title);

            return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
        }

        if ($family === 'alibaba') {
            $result = app(\App\Services\AlibabaApiService::class)->searchListingCategories($q, $title);

            return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
        }

        if ($family === 'aliexpress') {
            $result = app(AliExpressApiService::class)->searchListingCategories($q, $title);

            return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
        }

        if (mb_strlen($q) < 2) {
            return response()->json(['success' => true, 'categories' => []]);
        }

        $ebay = new Ebay2ApiService();
        if (! $ebay->isConfigured()) {
            return response()->json([
                'success' => false,
                'categories' => [],
                'message' => 'Ebay 2 API is not configured.',
            ], 422);
        }

        $result = $ebay->getCategorySuggestions($q);

        return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
    }

    public function wayfairQuestions(Request $request)
    {
        $classId = (int) $request->input('class_id', 0);
        if ($classId <= 0 || ! WayfairPartnerClassCatalog::isUsableClassId((string) $classId)) {
            return response()->json([
                'success' => false,
                'questions' => [],
                'required_ids' => [],
                'message' => 'Select a Wayfair class first.',
            ], 422);
        }

        $result = WayfairClassQuestionForm::forClass($classId);

        return response()->json($result, ($result['questions'] ?? []) !== [] || ($result['message'] ?? '') === '' ? 200 : 422);
    }

    public function wayfairResolveClass(Request $request)
    {
        $name = trim((string) $request->input('name', ''));
        $typedId = trim((string) $request->input('id', ''));
        $sku = trim((string) $request->input('sku', ''));
        $svc = app(WayfairApiService::class);
        $row = $typedId !== '' && WayfairPartnerClassCatalog::isUsableClassId($typedId)
            ? $svc->resolveListingClass($typedId, ['sku' => $sku])
            : $svc->resolveListingClass($name, ['sku' => $sku]);

        if ($row === null) {
            return response()->json([
                'success' => false,
                'id' => '',
                'name' => $name,
                'message' => 'Wayfair did not return this class yet. Select it again in a moment.',
            ], 422);
        }

        return response()->json(['success' => true] + $row);
    }

    public function businessPolicies(Request $request)
    {
        $channelKey = ListingChannelCounts::normalize((string) $request->input('channel', ''));
        $isEbay3 = in_array($channelKey, ['ebay3', 'ebaythree'], true);
        $isEbay1 = in_array($channelKey, ['ebay', 'ebay1', 'ebayone'], true);
        $defaults = EbaySellAccountPolicies::defaultsForChannel($channelKey);
        $result = ['success' => false, 'shipping' => [], 'payment' => [], 'return' => []];
        try {
            $ebay = $isEbay3
                ? new EbayThreeApiService()
                : ($isEbay1 ? new EbayApiService() : new Ebay2ApiService());
            if ($ebay->isConfigured()) {
                $result = $ebay->getBusinessPolicies();
            }
        } catch (\Throwable $e) {
            $result['message'] = $e->getMessage();
        }

        // Ensure screenshot defaults appear even if Account API scope is missing
        $ensure = function (array $list, string $id, string $name): array {
            $id = trim($id);
            if ($id === '') {
                return $list;
            }
            foreach ($list as $row) {
                if ((string) ($row['id'] ?? '') === $id) {
                    return $list;
                }
            }
            array_unshift($list, ['id' => $id, 'name' => $name !== '' ? "{$name} ({$id})" : $id]);

            return $list;
        };

        $shipping = $result['shipping'] ?? [];
        // Prefer matching "As Per Weight" by name when ID unknown
        $shipName = (string) ($defaults['shipping_policy_name'] ?? 'As Per Weight');
        $shipId = (string) ($defaults['shipping_policy_id'] ?? '');
        if ($shipId === '') {
            foreach ($shipping as $row) {
                if (stripos((string) ($row['name'] ?? ''), $shipName) !== false) {
                    $shipId = (string) $row['id'];
                    break;
                }
            }
        }
        $shipping = $ensure($shipping, $shipId, $shipName);
        $payment = $ensure(
            $result['payment'] ?? [],
            (string) ($defaults['payment_policy_id'] ?? ''),
            (string) ($defaults['payment_policy_name'] ?? 'eBay Managed Payments')
        );
        $return = $ensure(
            $result['return'] ?? [],
            (string) ($defaults['return_policy_id'] ?? ''),
            (string) ($defaults['return_policy_name'] ?? '30 days money back')
        );

        return response()->json([
            'success' => true,
            'shipping' => $shipping,
            'payment' => $payment,
            'return' => $return,
            'defaults' => [
                'shipping_policy_id' => $shipId,
                'payment_policy_id' => (string) ($defaults['payment_policy_id'] ?? ''),
                'return_policy_id' => (string) ($defaults['return_policy_id'] ?? ''),
                'location_city' => (string) ($defaults['location_city'] ?? 'Bellefontaine'),
                'location_country' => (string) ($defaults['location_country'] ?? 'US'),
                'location_postal_code' => (string) ($defaults['location_postal_code'] ?? '43311'),
            ],
            'api_ok' => (bool) ($result['success'] ?? false),
            'message' => $result['message'] ?? null,
        ]);
    }

    public function uploadDraftImage(Request $request, int $id)
    {
        $draft = ListingManagerChannelDraft::query()->findOrFail($id);
        $request->validate([
            'image' => 'required|image|max:8192',
        ]);

        $path = $request->file('image')->store('listing-manager/'.$draft->id, 'public');
        $url = '/storage/'.$path;
        ListingManagerImageStore::rememberSku((string) $draft->seller_sku, [$url]);

        $details = ListingManagerPublishStatus::normalizeDetails(
            is_array($draft->listing_details) ? $draft->listing_details : []
        );
        $images = is_array($details['images'] ?? null) ? $details['images'] : [];
        $images[] = $url;
        $details['images'] = array_values(array_unique($images));
        $details['image_url'] = $details['images'][0] ?? $url;
        $draft->listing_details = $details;
        $draft->thumbnail_image = $details['image_url'];
        $draft->save();

        return response()->json([
            'success' => true,
            'url' => $url,
            'images' => $details['images'],
            'draft' => $this->serializeDraft($draft->fresh()->load('channel:id,channel,logo'), true),
        ]);
    }

    /**
     * Optimize draft description to LitCommerce-style HTML (text + images).
     */
    public function optimizeDescription(Request $request, int $id)
    {
        $draft = ListingManagerChannelDraft::query()->with('channel:id,channel,logo')->findOrFail($id);
        $details = ListingManagerPublishStatus::normalizeDetails(
            is_array($draft->listing_details) ? $draft->listing_details : []
        );

        $source = trim((string) $request->input('description', $details['description'] ?? ''));
        if ($source === '') {
            $source = trim((string) ($draft->title ?? ''));
        }

        $images = $request->input('images');
        if (! is_array($images) || $images === []) {
            $images = is_array($details['images'] ?? null) ? $details['images'] : [];
        }
        $images = array_values(array_filter(array_map(fn ($u) => trim((string) $u), $images)));

        // If draft still has no usable images, pull Image Master only
        if ($images === []) {
            $images = ListingManagerAmazonHydrator::imageMasterCurrentUrls((string) $draft->seller_sku);
        }
        $images = ListingManagerImageStore::localizeMany($images, (string) $draft->seller_sku);

        $bullets = array_values(array_filter([
            $details['bullet_1'] ?? '',
            $details['bullet_2'] ?? '',
            $details['bullet_3'] ?? '',
            $details['bullet_4'] ?? '',
            $details['bullet_5'] ?? '',
        ], fn ($b) => trim((string) $b) !== ''));

        $html = ListingManagerEbayDescriptionBuilder::optimize(
            $source,
            $images,
            (string) ($draft->title ?? ''),
            $bullets
        );

        if (trim($html) === '') {
            return response()->json([
                'success' => false,
                'message' => 'Nothing to optimize — add description text or images first.',
            ], 422);
        }

        $details['description'] = $html;
        if ($images !== []) {
            $details['images'] = $images;
            $details['image_url'] = $images[0];
            $draft->thumbnail_image = $images[0];
        }
        $draft->listing_details = $details;
        $draft->save();

        return response()->json([
            'success' => true,
            'message' => 'Description optimized to HTML with '.count($images).' image(s).',
            'description' => $html,
            'images' => $images,
            'draft' => $this->serializeDraft($draft->fresh()->load('channel:id,channel,logo'), true),
        ]);
    }

    /**
     * Load product images from Image Master only.
     */
    public function loadDraftImages(int $id)
    {
        $draft = ListingManagerChannelDraft::query()->with('channel:id,channel,logo')->findOrFail($id);
        $sku = trim((string) $draft->seller_sku);
        $family = ListingManagerEditorProfile::family(ListingChannelCounts::normalize((string) ($draft->channel->channel ?? '')));
        $source = ListingManagerAmazonHydrator::imageMasterCurrentUrls($sku);
        if ($family === 'tiktok') {
            $source = array_slice($source, 0, 9);
        }

        if ($source === []) {
            return response()->json([
                'success' => false,
                'message' => 'No images found on Image Master for this SKU. Add photos on /image-master, then try again.',
                'images' => [],
            ], 422);
        }

        $images = ListingManagerImageStore::localizeMany($source, $sku);
        if ($images === []) {
            $images = array_values(array_filter(array_map('strval', $source)));
        }
        if ($images === []) {
            return response()->json([
                'success' => false,
                'message' => 'No images found on Image Master for this SKU. Add photos on /image-master, then try again.',
                'images' => [],
            ], 422);
        }

        $details = ListingManagerPublishStatus::normalizeDetails(
            is_array($draft->listing_details) ? $draft->listing_details : []
        );
        $details['images'] = $images;
        $details['image_url'] = $images[0];
        $details['image_source_urls'] = ListingManagerImageStore::sourceUrlsForSku($sku);
        $draft->listing_details = $details;
        $draft->thumbnail_image = $images[0];

        $snap = is_array($draft->amazon_snapshot) ? $draft->amazon_snapshot : [];
        $snap['images'] = $images;
        $snap['thumbnail_image'] = $images[0];
        $draft->amazon_snapshot = $snap;

        if ($draft->status !== 'listed') {
            $ready = ListingManagerPublishStatus::readiness(
                $draft->title,
                $draft->price,
                $draft->quantity,
                $details,
                (string) $draft->status,
                (string) ($draft->channel->channel ?? '')
            );
            $draft->status = $ready['ready'] ? 'ready' : 'draft';
        }
        $draft->save();

        // Persist thumbnail on amazon_listings_raw for next time
        if (Schema::hasTable('amazon_listings_raw') && Schema::hasColumn('amazon_listings_raw', 'thumbnail_image')) {
            AmazonListingRaw::query()
                ->where('seller_sku', $sku)
                ->update(['thumbnail_image' => $images[0]]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Loaded '.count($images).' image(s) from Image Master.',
            'images' => $images,
            'draft' => $this->serializeDraft($draft->fresh()->load('channel:id,channel,logo'), true),
        ]);
    }

    /**
     * @return list<string>
     */
    private function fetchLiveAmazonImages(string $sku, string $asin = '', bool $includeLocal = true): array
    {
        $images = [];
        $push = function ($url) use (&$images) {
            $url = trim((string) $url);
            if ($url === '') {
                return;
            }
            $ok = preg_match('#^https?://#i', $url)
                || str_starts_with($url, '/storage/')
                || ListingManagerImageStore::isStored($url);
            if (! $ok) {
                return;
            }
            // Skip known-broken Amazon ASIN placeholder patterns
            if (preg_match('#/images/P/[A-Z0-9]+#i', $url) && ! preg_match('#m\.media-amazon\.com/images/I/#i', $url)) {
                return;
            }
            if (! in_array($url, $images, true)) {
                $images[] = $url;
            }
        };

        $hydrated = [];
        if ($includeLocal) {
            $hydrated = ListingManagerAmazonHydrator::hydrate($sku);
            foreach ($hydrated['images'] as $u) {
                $push($u);
            }
            if ($images !== []) {
                return array_values($images);
            }
        }

        // 2) Amazon Listings Items media (best source)
        try {
            $media = (new AmazonSpApiService())->getListingsItemMedia($sku);
            if (! empty($media['success']) && ! empty($media['images']) && is_array($media['images'])) {
                foreach ($media['images'] as $img) {
                    if (is_string($img)) {
                        $push($img);
                    } elseif (is_array($img)) {
                        $push($img['url'] ?? $img['link'] ?? $img['media_location'] ?? null);
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('ListingManager loadDraftImages listings media failed: '.$e->getMessage());
        }

        // 3) Catalog Items API images by ASIN
        if ($images === []) {
            $asin = $asin !== '' ? $asin : (string) ($hydrated['asin'] ?? '');
            if ($asin !== '') {
                try {
                    $ctx = [];
                    $catalog = (new AmazonSpApiService())->getCatalogItemByAsin($asin, $ctx, 'images,summaries');
                    if (is_array($catalog)) {
                        foreach (($catalog['images'] ?? []) as $group) {
                            foreach (($group['images'] ?? []) as $img) {
                                $push($img['link'] ?? $img['url'] ?? null);
                            }
                        }
                        foreach (($catalog['summaries'] ?? []) as $summary) {
                            $push($summary['mainImage']['link'] ?? $summary['mainImage']['url'] ?? null);
                        }
                    }
                } catch (\Throwable $e) {
                    Log::warning('ListingManager loadDraftImages catalog failed: '.$e->getMessage());
                }
            }
        }

        return array_values($images);
    }

    /**
     * @param  list<mixed>  ...$groups
     * @return list<string>
     */
    private function mergeDraftImageUrls(array ...$groups): array
    {
        $out = [];
        $seen = [];
        foreach ($groups as $group) {
            foreach ($group as $url) {
                $url = trim((string) $url);
                if ($url === '') {
                    continue;
                }
                $key = strtolower((string) preg_replace('/[?#].*$/', '', $url));
                $key = (string) preg_replace('/_(grande|large|medium|small|pico|compact|master|\d+x\d+)(?=\.(jpe?g|png|webp|gif))/i', '', $key);
                if ($key === '' || isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $out[] = $url;
            }
        }

        return $out;
    }

    /**
     * Update LitCommerce-style listing details on a draft.
     */
    public function updateDraft(Request $request, int $id)
    {
        $draft = ListingManagerChannelDraft::query()->with('channel:id,channel')->findOrFail($id);

        $validated = $request->validate([
            'title' => 'nullable|string|max:1000',
            'price' => 'nullable|numeric|min:0',
            'quantity' => 'nullable|integer|min:0',
            'notes' => 'nullable|string|max:2000',
            'listing_details' => 'nullable|array',
        ]);

        if (array_key_exists('title', $validated)) {
            $draft->title = $validated['title'];
        }
        if (array_key_exists('price', $validated)) {
            $draft->price = $validated['price'];
        }
        if (array_key_exists('quantity', $validated)) {
            $draft->quantity = $validated['quantity'];
        }
        if (array_key_exists('notes', $validated)) {
            $draft->notes = $validated['notes'];
        }

        $details = is_array($draft->listing_details) ? $draft->listing_details : [];
        if (isset($validated['listing_details']) && is_array($validated['listing_details'])) {
            $details = $this->ensureIdentifierDefaults(
                ListingManagerPublishStatus::normalizeDetails(array_merge($details, $validated['listing_details'])),
                (string) $draft->seller_sku
            );
            if (! empty($details['image_url'])) {
                $draft->thumbnail_image = $details['image_url'];
            } elseif (! empty($details['images'][0])) {
                $draft->thumbnail_image = $details['images'][0];
            }
            $draft->listing_details = $details;
        } else {
            $details = $this->ensureIdentifierDefaults(
                ListingManagerPublishStatus::normalizeDetails($details),
                (string) $draft->seller_sku
            );
            $draft->listing_details = $details;
        }

        $channelName = (string) ($draft->channel->channel ?? '');
        if ($draft->status !== 'listed') {
            $ready = ListingManagerPublishStatus::readiness(
                $draft->title,
                $draft->price,
                $draft->quantity,
                $details,
                $draft->status,
                $channelName
            );
            $draft->status = $ready['ready'] ? 'ready' : 'draft';
        }

        $draft->save();
        // Amazon: the extra required fields entered here are kept on the Amz Data page too.
        if (ListingManagerEditorProfile::family(ListingChannelCounts::normalize($channelName)) === 'amazon'
            && is_array($details['amazon_extra_attributes'] ?? null) && $details['amazon_extra_attributes'] !== []) {
            \App\Services\MarketplaceManager\AmazonRequiredAttributes::rememberInAmzData(
                (string) $draft->seller_sku,
                (string) ($details['product_type'] ?? $details['category'] ?? $details['primary_category_id'] ?? ''),
                $details['amazon_extra_attributes']
            );
        }
        $draft->load('channel:id,channel,logo');

        return response()->json([
            'success' => true,
            'message' => 'Draft saved.',
            'draft' => $this->serializeDraft($draft, true),
        ]);
    }

    /**
     * Fields Amazon requires for the draft's product type that the editor does not already ask for, with the values
     * entered so far. Shown on the Product Identifiers tab so they are filled in before Publish.
     */
    public function amazonRequiredAttributes(Request $request, int $id)
    {
        $draft = ListingManagerChannelDraft::query()->findOrFail($id);
        $details = is_array($draft->listing_details) ? $draft->listing_details : [];
        $type = strtoupper(trim((string) $request->query('product_type', '')));
        if ($type === '') {
            $type = strtoupper(trim((string) ($details['product_type'] ?? $details['category'] ?? $details['primary_category_id'] ?? '')));
        }
        $service = app(\App\Services\MarketplaceManager\AmazonRequiredAttributes::class);
        $definition = $service->definition($type);
        $lastError = (string) (self::lastPublishError($draft->notes) ?? '');
        $fields = \App\Services\MarketplaceManager\AmazonRequiredAttributes::fieldsToAsk($definition, $lastError, $type);
        $saved = is_array($details['amazon_extra_attributes'] ?? null) ? $details['amazon_extra_attributes'] : [];
        // A value entered under a guessed name (special_features) belongs to the real attribute (special_feature).
        foreach ($fields as $field) {
            $fieldKey = (string) $field['key'];
            if (isset($saved[$fieldKey])) {
                continue;
            }
            foreach ($saved as $savedKey => $savedValue) {
                if (\App\Services\MarketplaceManager\AmazonRequiredAttributes::looseKey((string) $savedKey)
                    === \App\Services\MarketplaceManager\AmazonRequiredAttributes::looseKey($fieldKey)) {
                    $saved[$fieldKey] = $savedValue;
                    break;
                }
            }
        }
        // Amz Data holds the values per SKU: they fill what was not entered here.
        $fromAmz = \App\Services\MarketplaceManager\AmazonRequiredAttributes::amzValuesForFields((string) $draft->seller_sku, $fields);
        $values = $saved;
        $amzKeys = [];
        foreach ($fromAmz as $key => $value) {
            $has = isset($saved[$key]) && (is_array($saved[$key]) ? $saved[$key] !== [] : trim((string) $saved[$key]) !== '');
            if (! $has) {
                $values[$key] = $value;
                $amzKeys[] = $key;
            }
        }

        return response()->json([
            'success' => (bool) ($definition['ok'] ?? false) || $fields !== [],
            'message' => (string) ($definition['message'] ?? ''),
            'product_type' => $type,
            'fields' => $fields,
            'unsupported' => $definition['unsupported'] ?? [],
            'values' => (object) $values,
            'from_amz_data' => $amzKeys,
        ]);
    }

    /**
     * Save & Publish draft to the selected marketplace.
     */
    public function publishDraft(Request $request, int $id)
    {
        @set_time_limit(180);
        $draft = ListingManagerChannelDraft::query()->with('channel:id,channel')->findOrFail($id);
        $details = $this->ensureIdentifierDefaults(
            ListingManagerPublishStatus::normalizeDetails(
                is_array($draft->listing_details) ? $draft->listing_details : []
            ),
            (string) $draft->seller_sku
        );
        $channelName = (string) ($draft->channel->channel ?? '');
        $details = $this->applyLiveEbayPolicies($details, $channelName);
        if (ListingManagerEditorProfile::family(ListingChannelCounts::normalize($channelName)) === 'wayfair') {
            $details = $this->applyWayfairSuggestedClass($details, (string) $draft->seller_sku);
        }
        if (ListingManagerEditorProfile::family(ListingChannelCounts::normalize($channelName)) === 'shein') {
            $details = $this->applySheinSuggestedCategory($details, (string) $draft->seller_sku);
        }
        $draft->listing_details = $details;
        $draft->save();

        $this->applyFaireDraftTitle($draft, $channelName);
        $this->applyAmazonDraftTitle($draft, $channelName);
        $ready = ListingManagerPublishStatus::readiness(
            $draft->title,
            $draft->price,
            $draft->quantity,
            $details,
            $draft->status,
            $channelName
        );

        if (! $ready['ready']) {
            return response()->json([
                'success' => false,
                'message' => 'Complete all required fields before publishing.',
                'draft' => $this->serializeDraft($draft, true),
            ], 422);
        }

        $family = ListingManagerFamily::forSku((string) $draft->seller_sku);
        $familyChildCount = count($family['skus'] ?? []);
        $alreadyVariation = strtolower(trim((string) ($details['publish_mode'] ?? ''))) === 'variation'
            && count(array_filter((array) ($details['variation_skus'] ?? []))) > 1;
        $isAmazonDraft = ListingManagerEditorProfile::family(ListingChannelCounts::normalize($channelName)) === 'amazon';
        if ($draft->status === 'listed' && trim((string) $draft->external_listing_id) !== '') {
            $canRelistAsVariation = $familyChildCount > 1 && ! $alreadyVariation;
            if (! $canRelistAsVariation && ! $isAmazonDraft) {
                return response()->json([
                    'success' => true,
                    'message' => 'Already published (ItemID ' . $draft->external_listing_id . ').',
                    'draft' => $this->serializeDraft($draft, true),
                ]);
            }
        }

        $liveQty = ListingManagerAmazonHydrator::shopifyQuantity((string) $draft->seller_sku, true);
        if ($liveQty !== null) {
            $draft->quantity = $liveQty;
            $draft->save();
        }

        $details['images'] = ListingManagerImageStore::publishUrls(
            is_array($details['images'] ?? null) ? $details['images'] : [],
            is_array($details['image_source_urls'] ?? null)
                ? $details['image_source_urls']
                : ListingManagerImageStore::sourceUrlsForSku((string) $draft->seller_sku)
        );

        $requestMode = strtolower(trim((string) $request->input('mode', $request->input('publish_mode', ''))));
        if ($requestMode !== '') {
            $details['publish_mode'] = $requestMode === 'variation' ? 'variation' : 'single';
        }
        if ($request->has('variation_skus')) {
            $skus = $request->input('variation_skus', []);
            $details['variation_skus'] = is_array($skus)
                ? array_values(array_filter(array_map(static fn ($sku) => trim((string) $sku), $skus)))
                : [];
        }
        $isParentDraft = ListingManagerFamily::isParentSku((string) $draft->seller_sku);
        $relistSingleAsVariation = $draft->status === 'listed' && $familyChildCount > 1 && ! $alreadyVariation;
        if ($isParentDraft || $relistSingleAsVariation || ($familyChildCount > 1 && ($details['publish_mode'] ?? '') !== 'single')) {
            $details['publish_mode'] = 'variation';
            $selectedKids = array_values(array_filter(
                is_array($details['variation_skus'] ?? null) ? $details['variation_skus'] : [],
                static fn ($sku) => trim((string) $sku) !== '' && ! ListingManagerFamily::isParentSku((string) $sku)
            ));
            if (count($selectedKids) < 2) {
                $details['variation_skus'] = $family['skus'];
            }
        }
        // Never list a SKU twice on the same marketplace.
        if ($draft->status !== 'listed' && ($details['publish_mode'] ?? 'single') !== 'variation') {
            $duplicate = $this->existingMarketplaceListing($draft, $channelName);
            if ($duplicate !== null) {
                $draft->status = 'listed';
                if ($duplicate['id'] !== '' && trim((string) $draft->external_listing_id) === '') {
                    $draft->external_listing_id = $duplicate['id'];
                }
                $draft->listed_at = $draft->listed_at ?: now();
                $draft->notes = trim((string) $draft->notes."\nSKU already listed on {$channelName}; not published again.");
                $draft->save();

                return response()->json([
                    'success' => false,
                    'message' => $draft->seller_sku.' is already listed on '.$channelName
                        .($duplicate['id'] !== '' ? ' (ID '.$duplicate['id'].')' : '').'. It was not listed again; the draft is now marked as Active.',
                    'draft' => $this->serializeDraft($draft->fresh()->load('channel:id,channel,logo'), true),
                ], 409);
            }
        }

        $draft->listing_details = $details;
        $draft->save();

        if (ListingManagerPublishDispatcher::publishesInBackground($channelName) && $this->startBackgroundPublish($draft, $channelName)) {
            return response()->json([
                'success' => false,
                'queued' => true,
                'message' => 'Publishing '.$draft->seller_sku.' to '.$channelName.' in the background (image uploads and the marketplace import can take a few minutes). The row shows Publishing… until it finishes.',
                'draft' => $this->serializeDraft($draft->fresh()->load('channel:id,channel,logo'), true),
            ], 202);
        }

        $outcome = $this->executeDraftPublish($draft, $details, $channelName);

        return response()->json($outcome['body'], $outcome['status']);
    }

    /**
     * Where this SKU already exists on the draft's marketplace: another draft of the same SKU that is
     * listed, or (PLS) a live Shopify product. Null when it is safe to publish.
     *
     * @return array{id: string}|null
     */
    private function existingMarketplaceListing(ListingManagerChannelDraft $draft, string $channelName): ?array
    {
        try {
            $other = ListingManagerChannelDraft::query()
                ->where('channel_id', $draft->channel_id)
                ->where('id', '!=', $draft->id)
                ->whereRaw('UPPER(TRIM(seller_sku)) = ?', [strtoupper(trim((string) $draft->seller_sku))])
                ->where('status', 'listed')
                ->first();
            if ($other) {
                // "Listed" on another draft is only a note in our database. For Newegg ask Newegg itself: when it says the
                // Seller Part # is not there, the old draft status is stale, so publish for real and show Newegg's own answer.
                if (ListingManagerEditorProfile::family(ListingChannelCounts::normalize($channelName)) === 'newegg') {
                    $state = app(NeweggApiService::class)->sellerItemState((string) $draft->seller_sku);
                    if (($state['state'] ?? '') === 'gone') {
                        $other->status = 'failed';
                        $other->notes = trim((string) $other->notes."\nNewegg has no item for this Seller Part #; reset from Active on ".now()->format('Y-m-d H:i').'.');
                        $other->save();

                        return null;
                    }
                }

                return ['id' => trim((string) $other->external_listing_id)];
            }

            if (\App\Services\MarketplaceManager\DirectStoreListingPublishService::channelFor($channelName) === 'pls') {
                $live = app(\App\Services\MarketplaceManager\DirectStoreListingPublishService::class)
                    ->existingPlsProduct((string) $draft->seller_sku);
                if ($live) {
                    return ['id' => (string) ($live['product_id'] ?? '')];
                }
            }
        } catch (\Throwable $e) {
            Log::warning('ListingManager duplicate check failed', ['draft_id' => $draft->id, 'error' => $e->getMessage()]);
        }

        return null;
    }

    /**
     * Entry point for `artisan listing-manager:publish-draft`: runs the marketplace publish for a
     * draft that publishDraft() already validated and marked queued.
     *
     * @return array{status: int, body: array<string, mixed>}
     */
    public function runQueuedDraftPublish(int $id, bool $keepLock = false): array
    {
        $draft = ListingManagerChannelDraft::query()->with('channel:id,channel')->find($id);
        if (! $draft) {
            return ['status' => 404, 'body' => ['success' => false, 'message' => 'Draft '.$id.' not found.']];
        }
        $channelName = (string) ($draft->channel->channel ?? '');
        $details = $this->ensureIdentifierDefaults(
            ListingManagerPublishStatus::normalizeDetails(
                is_array($draft->listing_details) ? $draft->listing_details : []
            ),
            (string) $draft->seller_sku
        );

        // Re-assert the lock: the web request created it, but a deploy's cache:clear may have dropped it.
        Cache::put(self::backgroundPublishLockKey($id), now()->toDateTimeString(), now()->addMinutes(self::BACKGROUND_PUBLISH_LOCK_MINUTES));

        try {
            return $this->executeDraftPublish($draft, $details, $channelName);
        } catch (\Throwable $e) {
            Log::error('ListingManager background publish crashed', ['draft_id' => $id, 'error' => $e->getMessage()]);
            $draft->refresh();
            $draft->status = 'failed';
            $draft->notes = trim((string) $draft->notes."\nPublish failed: ".$e->getMessage());
            $draft->save();

            return ['status' => 500, 'body' => ['success' => false, 'message' => $e->getMessage()]];
        } finally {
            if (! $keepLock) {
                Cache::forget(self::backgroundPublishLockKey($id));
            }
        }
    }

    /**
     * Newegg feed follower: while the draft is still waiting on a Newegg Data Feed, re-run the publish
     * (which resumes the stored RequestId) every minute until Newegg answers or the window closes.
     * Runs inside `artisan listing-manager:publish-draft {id} --follow-newegg`.
     *
     * @return array{status: int, body: array<string, mixed>}
     */
    public function followNeweggFeed(int $id, int $maxMinutes = 40, int $intervalSeconds = 60): array
    {
        $lockKey = self::backgroundPublishLockKey($id);
        $followKey = self::neweggFollowLockKey($id);
        $deadline = now()->addMinutes($maxMinutes);
        $outcome = ['status' => 202, 'body' => ['success' => false, 'queued' => true, 'message' => 'Waiting for Newegg.']];
        // Hold the publish lock for the whole wait so the stale-queued guard and Check Live Status leave the row alone.
        Cache::put($lockKey, now()->toDateTimeString(), now()->addMinutes(self::BACKGROUND_PUBLISH_LOCK_MINUTES));
        Cache::put($followKey, now()->toDateTimeString(), now()->addMinutes(self::BACKGROUND_PUBLISH_LOCK_MINUTES));

        try {
            while (true) {
                sleep(max(5, $intervalSeconds));
                $draft = ListingManagerChannelDraft::query()->find($id);
                if (! $draft || $draft->status !== 'queued') {
                    // Finished elsewhere (or deleted); nothing left to follow.
                    return ['status' => 200, 'body' => ['success' => true, 'message' => 'Draft '.$id.' is no longer waiting on Newegg.']];
                }
                Cache::put($lockKey, now()->toDateTimeString(), now()->addMinutes(self::BACKGROUND_PUBLISH_LOCK_MINUTES));
                $outcome = $this->runQueuedDraftPublish($id, true);
                if (($outcome['body']['success'] ?? false) || empty($outcome['body']['queued'])) {
                    return $outcome;
                }
                if (now()->gte($deadline)) {
                    $draft = ListingManagerChannelDraft::query()->find($id);
                    if ($draft && $draft->status === 'queued') {
                        $draft->status = 'ready';
                        $draft->notes = trim((string) $draft->notes."\nNewegg has not finished the item feed after ".$maxMinutes
                            .' minutes. Click Save & Publish to check it again (the same RequestId is resumed).');
                        $draft->save();
                    }

                    return ['status' => 202, 'body' => ['success' => false, 'queued' => true,
                        'message' => 'Newegg feed still open after '.$maxMinutes.' minutes; stopped following.']];
                }
            }
        } finally {
            Cache::forget($followKey);
            Cache::forget($lockKey);
        }
    }

    public static function neweggFollowLockKey(int $draftId): string
    {
        return 'lm.newegg-follow.'.$draftId;
    }

    /**
     * Start the Newegg feed follower for a draft that just received a RequestId. True when a follower
     * is running (new or existing); false when no background process could be started.
     */
    private function startNeweggFeedFollow(ListingManagerChannelDraft $draft): bool
    {
        $id = (int) $draft->id;
        $followKey = self::neweggFollowLockKey($id);
        if (! Cache::add($followKey, now()->toDateTimeString(), now()->addMinutes(self::BACKGROUND_PUBLISH_LOCK_MINUTES))) {
            // Already being followed (the follower itself re-enters here after each check).
            return true;
        }
        // Hold the publish lock across the hand-off so the row is not judged stale before the follower starts.
        Cache::put(self::backgroundPublishLockKey($id), now()->toDateTimeString(), now()->addMinutes(self::BACKGROUND_PUBLISH_LOCK_MINUTES));
        if (DetachedArtisan::spawn('listing-manager:publish-draft', [$id, 'follow-newegg' => true])) {
            return true;
        }
        Cache::forget($followKey);

        return false;
    }

    /**
     * Upper bound for one Mirakl publish: several P41 imports + one OF01, each polled for minutes.
     */
    public const BACKGROUND_PUBLISH_LOCK_MINUTES = 45;

    public static function missingAttributesKey(int $draftId): string
    {
        return 'lm.missing-attrs.'.$draftId;
    }

    public static function backgroundPublishLockKey(int $draftId): string
    {
        return 'lm.publish-draft.running.'.$draftId;
    }

    /**
     * Mark the draft queued and start the CLI publish. False when no background process could be
     * started (Windows, exec disabled), in which case the caller publishes inline.
     */
    private function startBackgroundPublish(ListingManagerChannelDraft $draft, string $channelName): bool
    {
        $lockKey = self::backgroundPublishLockKey((int) $draft->id);
        if (! Cache::add($lockKey, now()->toDateTimeString(), now()->addMinutes(self::BACKGROUND_PUBLISH_LOCK_MINUTES))) {
            // A previous click is still running; report it as queued instead of starting a second import.
            return true;
        }

        $previousStatus = (string) $draft->status;
        $draft->status = 'queued';
        $draft->notes = trim((string) $draft->notes."\nPublishing to {$channelName} in background (".now()->format('Y-m-d H:i').').');
        $draft->save();

        if (DetachedArtisan::spawn('listing-manager:publish-draft', [(int) $draft->id])) {
            return true;
        }

        Cache::forget($lockKey);
        $draft->status = $previousStatus;
        $draft->save();

        return false;
    }

    /**
     * Dispatch the publish to the marketplace and record the outcome on the draft.
     *
     * @param  array<string, mixed>  $details
     * @return array{status: int, body: array<string, mixed>}
     */
    private function executeDraftPublish(ListingManagerChannelDraft $draft, array $details, string $channelName): array
    {
        $publishDetails = $details;
        $editorFamily = ListingManagerEditorProfile::family(ListingChannelCounts::normalize($channelName));
        if (in_array($editorFamily, ['ebay', 'reverb', 'temu'], true)) {
            $publishDetails['upc'] = '';
            $publishDetails['upc_does_not_apply'] = true;
            if (is_array($publishDetails['item_specifics'] ?? null)) {
                $publishDetails['item_specifics'] = ListingManagerEbayTradingPublisher::withoutUpcKeys($publishDetails['item_specifics']);
            }
        }
        $recoveredFeedId = '';
        if ($editorFamily === 'newegg' && trim((string) ($publishDetails['newegg_feed_request_id'] ?? '')) === '') {
            $recoveredFeedId = $this->recoverOpenNeweggFeedId((string) $draft->notes, $details);
            if ($recoveredFeedId !== '') {
                $publishDetails['newegg_feed_request_id'] = $recoveredFeedId;
            }
        }

        $result = app(ListingManagerPublishDispatcher::class)->publish($draft, $publishDetails);

        if ($editorFamily === 'newegg' && ! ($result['success'] ?? false) && empty($result['queued'])) {
            $failedFeedId = trim((string) ($result['request_id'] ?? ''));
            if ($failedFeedId !== '') {
                $details = $this->rememberFailedNeweggFeedId($details, $failedFeedId);
                $draft->listing_details = $details;
            }
            // The id scraped from the notes belonged to an earlier attempt that Newegg already rejected;
            // its stale error must not block a fresh submission with the current data.
            if ($recoveredFeedId !== '' && strcasecmp($failedFeedId, $recoveredFeedId) === 0) {
                $publishDetails['newegg_feed_request_id'] = '';
                $result = app(ListingManagerPublishDispatcher::class)->publish($draft, $publishDetails);
                $retryFeedId = trim((string) ($result['request_id'] ?? ''));
                if (! ($result['success'] ?? false) && empty($result['queued']) && $retryFeedId !== '') {
                    $details = $this->rememberFailedNeweggFeedId($details, $retryFeedId);
                    $draft->listing_details = $details;
                }
            }
        }

        if (! ($result['success'] ?? false)) {
            if (! empty($result['queued'])) {
                $draft->status = 'ready';
                $requestId = trim((string) ($result['request_id'] ?? ''));
                if ($requestId !== '') {
                    $details['newegg_feed_request_id'] = $requestId;
                    $draft->listing_details = $details;
                }
                $message = trim((string) ($result['message'] ?? ''));
                $status = 422;
                // Newegg answers a Data Feed minutes later; keep checking it in the background so the
                // user does not have to click Publish again, and show Publishing… meanwhile.
                if ($editorFamily === 'newegg' && $requestId !== '' && $this->startNeweggFeedFollow($draft)) {
                    $draft->status = 'queued';
                    $draft->publish_checked_at = now();
                    $status = 202;
                    $message = preg_replace('/\s*Click Publish again[^.]*\.\s*/i', ' ', $message) ?? $message;
                    $message = trim($message).' Checking Newegg automatically every minute; the row shows Publishing… until it lands.';
                }
                $notes = (string) $draft->notes;
                if ($message !== '' && ! str_contains($notes, $requestId !== '' ? $requestId : $message)) {
                    $draft->notes = trim($notes."\n".$message);
                }
                $draft->save();

                return ['status' => $status, 'body' => [
                    'success' => false,
                    'queued' => $status === 202,
                    'message' => $message !== '' ? $message : ($result['message'] ?? 'Publish queued.'),
                    'draft' => $this->serializeDraft($draft->fresh()->load('channel:id,channel,logo'), true),
                ]];
            }

            $draft->status = 'failed';
            unset($details['newegg_feed_request_id']);
            $draft->listing_details = $details;
            $draft->notes = trim((string) $draft->notes . "\nPublish failed: " . ($result['message'] ?? 'Unknown error'));
            $draft->save();

            // Shein / Temu stopped before sending anything because the category needs fields the SKU has no data
            // for: keep the questions with the draft so the page can open the "fill the missing attributes" window
            // (a background publish has no browser to answer to).
            $missingAttributes = is_array($result['missing_attributes'] ?? null) ? array_values($result['missing_attributes']) : [];
            if ($missingAttributes !== []) {
                Cache::put(self::missingAttributesKey((int) $draft->id), $missingAttributes, now()->addDays(2));
            } else {
                Cache::forget(self::missingAttributesKey((int) $draft->id));
            }

            $failBody = [
                'success' => false,
                'message' => $result['message'] ?? 'Publish failed.',
                'draft' => $this->serializeDraft($draft->fresh()->load('channel:id,channel,logo'), true),
            ];
            if ($missingAttributes !== []) {
                $failBody['missing_attributes'] = $missingAttributes;
            }

            return ['status' => 422, 'body' => $failBody];
        }
        Cache::forget(self::missingAttributesKey((int) $draft->id));

        unset($details['newegg_feed_request_id']);
        $itemId = trim((string) ($result['item_id'] ?? ''));
        $siblingSkus = is_array($result['sibling_skus'] ?? null) ? $result['sibling_skus'] : [(string) $draft->seller_sku];
        $now = now();
        foreach ($siblingSkus as $siblingSku) {
            $row = $siblingSku === (string) $draft->seller_sku
                ? $draft
                : ListingManagerChannelDraft::query()
                    ->where('channel_id', $draft->channel_id)
                    ->where('seller_sku', $siblingSku)
                    ->first();
            if (! $row) {
                continue;
            }
            $row->status = 'listed';
            $row->external_listing_id = $itemId !== '' ? $itemId : $row->external_listing_id;
            $row->listed_at = $now;
            $row->publish_checked_at = $now;
            if ($row->id === $draft->id) {
                $row->listing_details = $details;
            }
            $row->notes = trim((string) $row->notes."\nPublished to {$channelName} via Listing Manager.");
            $row->save();
        }
        ListingManagerProductSnapshots::refreshAfterResponse((string) $draft->seller_sku);

        return ['status' => 200, 'body' => [
            'success' => true,
            'message' => $result['message'] ?? ('Published to '.$channelName.'.'),
            'draft' => $this->serializeDraft($draft->fresh()->load('channel:id,channel,logo'), true),
        ]];
    }

    /**
     * Copy title / description / images / identifiers from this draft onto sibling drafts.
     */
    public function copyToSiblings(Request $request, int $id)
    {
        $draft = ListingManagerChannelDraft::query()->with('channel:id,channel,logo')->findOrFail($id);
        if ($draft->status === 'listed') {
            return response()->json(['success' => false, 'message' => 'Cannot copy a published listing onto siblings.'], 422);
        }

        $details = $this->ensureIdentifierDefaults(
            ListingManagerPublishStatus::normalizeDetails(
                is_array($draft->listing_details) ? $draft->listing_details : []
            ),
            (string) $draft->seller_sku
        );
        $parentGroup = trim((string) ($details['parent_group'] ?? ''));
        $family = $parentGroup !== ''
            ? ListingManagerFamily::forParent($parentGroup, (string) $draft->seller_sku)
            : ListingManagerFamily::forSku((string) $draft->seller_sku);
        $copied = 0;
        $created = 0;

        foreach ($family['skus'] as $siblingSku) {
            if (strcasecmp($siblingSku, (string) $draft->seller_sku) === 0) {
                continue;
            }
            $sibling = $this->findChannelDraft((int) $draft->channel_id, $siblingSku);

            $hydrated = ListingManagerAmazonHydrator::hydrate($siblingSku, false);
            $siblingDetails = $this->ensureIdentifierDefaults(
                ListingManagerAmazonHydrator::detailsFromHydration($hydrated, $details, (string) ($draft->channel->channel ?? '')),
                $siblingSku
            );
            $siblingDetails['description'] = $details['description'] ?? $siblingDetails['description'];
            $siblingDetails['images'] = $details['images'] ?? $siblingDetails['images'];
            $siblingDetails['image_url'] = $details['image_url'] ?? $siblingDetails['image_url'];
            $siblingDetails['brand'] = $details['brand'] ?? $siblingDetails['brand'];
            $siblingDetails['manufacturer'] = $details['manufacturer'] ?? $siblingDetails['manufacturer'];
            foreach (['primary_category_id', 'primary_category_path', 'secondary_category_id', 'shipping_policy_id', 'payment_policy_id', 'return_policy_id', 'condition', 'location_city', 'location_country', 'location_postal_code', 'parent_group', 'publish_mode'] as $keep) {
                if (trim((string) ($details[$keep] ?? '')) !== '') {
                    $siblingDetails[$keep] = $details[$keep];
                }
            }

            $payload = [
                'asin' => $hydrated['asin'] ?: ($sibling?->asin),
                'title' => $draft->title,
                'thumbnail_image' => $draft->thumbnail_image ?: $hydrated['thumbnail'],
                'price' => $hydrated['price'] ?? ($sibling?->price ?? $draft->price),
                'quantity' => $hydrated['quantity'] ?? ($sibling?->quantity ?? $draft->quantity),
                'listing_details' => $siblingDetails,
                'amazon_snapshot' => $hydrated['snapshot'],
                'notes' => trim((string) (($sibling?->notes ?? '')."\nCopied listing details from {$draft->seller_sku}.")),
            ];
            $ready = ListingManagerPublishStatus::readiness(
                $payload['title'],
                $payload['price'],
                $payload['quantity'],
                $siblingDetails,
                $sibling?->status ?? 'draft',
                (string) ($draft->channel->channel ?? '')
            );
            $payload['status'] = ($sibling && $sibling->status === 'listed') ? 'listed' : ($ready['ready'] ? 'ready' : 'draft');

            $result = $this->upsertChannelDraft((int) $draft->channel_id, $siblingSku, $payload);
            if ($result === 'created') {
                $created++;
            } else {
                $copied++;
            }
        }

        return response()->json([
            'success' => true,
            'message' => "Copied listing details to {$copied} sibling draft(s)".($created ? ", created {$created}" : '').'.',
            'copied' => $copied,
            'created' => $created,
            'draft' => $this->serializeDraft($draft->fresh()->load('channel:id,channel,logo'), true),
        ]);
    }

    /**
     * Re-check marketplace metrics: if item is live, mark draft as listed.
     */
    public function refreshDraftStatuses(Request $request)
    {
        if (! Schema::hasTable('listing_manager_channel_drafts')) {
            return response()->json(['success' => false, 'message' => 'Drafts table missing.'], 500);
        }

        $ids = $request->input('ids', []);
        $query = ListingManagerChannelDraft::query()->with('channel:id,channel');
        if (is_array($ids) && $ids !== []) {
            $query->whereIn('id', array_map('intval', $ids));
        } else {
            $query->whereIn('status', ['draft', 'ready', 'queued', 'failed', 'listed']);
        }

        $listed = 0;
        $stillMissing = 0;
        $checked = 0;

        foreach ($query->get() as $draft) {
            $checked++;
            $channelName = (string) ($draft->channel->channel ?? '');
            $isAmazon = ListingManagerEditorProfile::family(ListingChannelCounts::normalize($channelName)) === 'amazon';
            if ($isAmazon) {
                ListingManagerPublishStatus::forgetAmazonLiveCache((string) $draft->seller_sku);
            }
            $result = ListingManagerPublishStatus::check($channelName, (string) $draft->seller_sku);
            $draft->publish_checked_at = now();
            $requiresAppPublish = ListingManagerPublishStatus::requiresAppPublishForActive($channelName);
            $publishedFromApp = ListingManagerPublishStatus::wasPublishedFromListingManager($draft->notes);

            // aliexpress_metric can lag Seller Center; for Active AliExpress rows ask the API directly.
            $aliexpressGone = '';
            if (ListingChannelCounts::normalize($channelName) === 'aliexpress') {
                $candidateId = $draft->status === 'listed' ? trim((string) $draft->external_listing_id) : '';
                if ($candidateId === '') {
                    $candidateId = trim((string) ($result['listing_id'] ?? ''));
                }
                if (ctype_digit($candidateId)) {
                    $live = app(AliexpressListingPublishService::class)->liveProductStatus($candidateId);
                    if ($live['checked'] && (! $live['found'] || ! AliexpressListingPublishService::isSellableStatus($live['status']))) {
                        $aliexpressGone = $live['found']
                            ? 'AliExpress product #'.$candidateId.' is "'.$live['status'].'" (not on sale).'
                            : 'AliExpress no longer has product #'.$candidateId.'.';
                        $result = ['listed' => false, 'listing_id' => null, 'source' => 'aliexpress_api'];
                    }
                }
            }

            if ($aliexpressGone !== '' && $draft->status === 'listed') {
                $ready = ListingManagerPublishStatus::readiness(
                    $draft->title,
                    $draft->price,
                    $draft->quantity,
                    is_array($draft->listing_details) ? $draft->listing_details : [],
                    'draft',
                    $channelName
                );
                $draft->status = $ready['ready'] ? 'ready' : 'draft';
                $draft->listed_at = null;
                $draft->external_listing_id = null;
                $draft->notes = trim((string) $draft->notes."\nMoved back to Drafts: ".$aliexpressGone);
                $stillMissing++;
            } elseif ($result['listed'] && ! $requiresAppPublish) {
                $draft->status = 'listed';
                $draft->external_listing_id = $result['listing_id'];
                if ($isAmazon && trim((string) $result['listing_id']) !== '') {
                    $draft->asin = $result['listing_id'];
                }
                $draft->listed_at = $draft->listed_at ?: now();
                $draft->notes = trim((string) $draft->notes . "\nLive on {$channelName} via {$result['source']}.");
                $listed++;
            } elseif ($result['listed'] && $requiresAppPublish && $publishedFromApp) {
                $draft->status = 'listed';
                if (trim((string) ($result['listing_id'] ?? '')) !== '') {
                    $draft->external_listing_id = $result['listing_id'];
                }
                $draft->listed_at = $draft->listed_at ?: now();
                $listed++;
            } else {
                if ($draft->status === 'listed' && $isAmazon && ($result['source'] ?? '') === 'amazon_listings_api') {
                    $draft->status = 'ready';
                    $draft->listed_at = null;
                    $draft->external_listing_id = null;
                    $draft->asin = null;
                    $draft->notes = trim((string) $draft->notes."\nMoved back to Drafts: Amazon Seller Central does not have this SKU.");
                } elseif ($draft->status === 'listed' && $requiresAppPublish && ! ($result['listed'] ?? false)) {
                    $ready = ListingManagerPublishStatus::readiness(
                        $draft->title,
                        $draft->price,
                        $draft->quantity,
                        is_array($draft->listing_details) ? $draft->listing_details : [],
                        'draft',
                        $channelName
                    );
                    $draft->status = $ready['ready'] ? 'ready' : 'draft';
                    $draft->listed_at = null;
                    $draft->external_listing_id = null;
                    $draft->notes = trim((string) $draft->notes."\nMoved back to Drafts: ".$channelName.' catalog does not have this SKU.');
                } elseif ($draft->status === 'listed' && $requiresAppPublish && ! $publishedFromApp) {
                    $ready = ListingManagerPublishStatus::readiness(
                        $draft->title,
                        $draft->price,
                        $draft->quantity,
                        is_array($draft->listing_details) ? $draft->listing_details : [],
                        'draft',
                        $channelName
                    );
                    $draft->status = $ready['ready'] ? 'ready' : 'draft';
                    $draft->listed_at = null;
                    $draft->external_listing_id = null;
                    $draft->notes = trim((string) $draft->notes."\nMoved back to Drafts: not published from Listing Manager.");
                } elseif ($draft->status === 'listed' && in_array(ListingChannelCounts::normalize($channelName), \App\Support\Marketplace\EbayStaleDrafts::CHANNEL_KEYS, true)) {
                    // eBay: the listing was ended or deleted, so the draft is no longer listed.
                    \App\Support\Marketplace\EbayStaleDrafts::reset($draft, $channelName, 'eBay has no live listing for this SKU (ended or deleted)');
                } elseif ($draft->status === 'listed') {
                    // keep listed if we had an id before unless explicitly cleared
                } elseif ($draft->status === 'queued' && Cache::has(self::backgroundPublishLockKey((int) $draft->id))) {
                    // background publish still running; it will set listed/failed itself
                } else {
                    $ready = ListingManagerPublishStatus::readiness(
                        $draft->title,
                        $draft->price,
                        $draft->quantity,
                        is_array($draft->listing_details) ? $draft->listing_details : [],
                        (string) $draft->status,
                        $channelName
                    );
                    $draft->status = $ready['ready'] ? 'ready' : 'draft';
                }
                $stillMissing++;
            }
            $draft->save();
        }

        return response()->json([
            'success' => true,
            'message' => "Checked {$checked} draft(s): {$listed} live / published, {$stillMissing} not live yet.",
            'listed' => $listed,
            'not_listed' => $stillMissing,
            'checked' => $checked,
        ]);
    }

    /**
     * Newegg feed RequestId from the draft notes that may still be open. Ids on "Publish failed"
     * lines and ids Newegg already rejected are skipped, otherwise the same dead feed is re-checked
     * on every publish and its old error (e.g. disallowed HTML tag) blocks the SKU forever.
     *
     * @param  array<string, mixed>  $details
     */
    private function recoverOpenNeweggFeedId(string $notes, array $details): string
    {
        $failed = array_map(
            static fn ($id) => strtoupper(trim((string) $id)),
            is_array($details['newegg_failed_request_ids'] ?? null) ? $details['newegg_failed_request_ids'] : []
        );
        $open = '';
        foreach (preg_split('/\r?\n/', $notes) ?: [] as $line) {
            if (stripos($line, 'Publish failed') !== false) {
                continue;
            }
            if (! preg_match_all('/RequestId\s+([A-Z0-9]+)/i', $line, $m)) {
                continue;
            }
            foreach ($m[1] as $id) {
                if (! in_array(strtoupper($id), $failed, true)) {
                    $open = (string) $id;
                }
            }
        }

        return $open;
    }

    /**
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    private function rememberFailedNeweggFeedId(array $details, string $requestId): array
    {
        $requestId = trim($requestId);
        if ($requestId === '') {
            return $details;
        }
        $list = is_array($details['newegg_failed_request_ids'] ?? null) ? $details['newegg_failed_request_ids'] : [];
        $list = array_values(array_filter(array_map(static fn ($id) => trim((string) $id), $list)));
        if (! in_array($requestId, $list, true)) {
            $list[] = $requestId;
        }
        $details['newegg_failed_request_ids'] = array_slice($list, -20);

        return $details;
    }

    public function deleteDraft(int $id)
    {
        $draft = ListingManagerChannelDraft::query()->findOrFail($id);
        $sku = (string) $draft->seller_sku;
        $draft->delete();
        ListingManagerProductSnapshots::refreshAfterResponse($sku);

        return response()->json(['success' => true, 'message' => 'Draft removed.']);
    }

    public function productTypes()
    {
        $types = collect();
        if (Schema::hasTable('amazon_listings_raw')) {
            $types = $types->merge(AmazonListingRaw::query()
                ->whereNotNull('product_type')
                ->where('product_type', '!=', '')
                ->distinct()
                ->orderBy('product_type')
                ->limit(200)
                ->pluck('product_type'));
        }
        if (Schema::hasTable('shopify_catalog_products')) {
            $types = $types->merge(DB::table('shopify_catalog_products')
                ->where('store', 'main')
                ->whereNotNull('product_type')
                ->where('product_type', '!=', '')
                ->distinct()
                ->orderBy('product_type')
                ->limit(200)
                ->pluck('product_type'));
        }

        return response()->json([
            'success' => true,
            'types' => $types->filter()->unique()->sort()->values(),
        ]);
    }

    /**
     * Fill blank draft fields from Amazon / product_master (or force overwrite).
     */
    private function backfillDraftFromStore(ListingManagerChannelDraft $draft, bool $force = false): void
    {
        if ($draft->status === 'listed' && ! $force) {
            return;
        }

        $channelName = (string) ($draft->channel->channel ?? '');
        $details = is_array($draft->listing_details) ? $draft->listing_details : [];
        $images = is_array($details['images'] ?? null) ? $details['images'] : [];
        $desc = trim((string) ($details['description'] ?? ''));

        // Pull Shopify main-store HTML when description is missing or still plain Amazon text
        $isNewegg = ListingManagerAmazonHydrator::isNeweggChannel($channelName);
        $needsMainStoreDesc = $force
            || $desc === ''
            || (! $isNewegg && ! str_contains($desc, '<img') && ! str_contains($desc, 'shopify') && mb_strlen(strip_tags($desc)) < 2500);

        $hydrated = ListingManagerAmazonHydrator::hydrate((string) $draft->seller_sku, $needsMainStoreDesc, $channelName);

        $currentTitle = trim((string) $draft->title);
        $isFaire = ListingManagerAmazonHydrator::isFaireChannel($channelName);
        $faireTitle = $isFaire ? trim((string) ($hydrated['title'] ?? '')) : '';
        $needsTitle = $force || $currentTitle === ''
            || ($isFaire && $faireTitle !== '' && $faireTitle !== $currentTitle);
        $needsDesc = $needsMainStoreDesc;
        $needsImages = $force || $images === [];
        $needsPrice = $force || $draft->price === null || (float) $draft->price <= 0;
        $needsQty = $force || $draft->quantity === null;
        $needsPkg = $force
            || trim((string) ($details['package_length'] ?? '')) === ''
            || ((float) ($details['package_weight_lb'] ?? 0) + ((float) ($details['package_weight_oz'] ?? 0) / 16)) <= 0;

        if (! ($needsTitle || $needsDesc || $needsImages || $needsPrice || $needsQty || $needsPkg || $force)) {
            $draft->listing_details = ListingManagerPublishStatus::normalizeDetails($details);
            $draft->save();

            return;
        }

        $base = $force ? [] : $details;
        $merged = ListingManagerAmazonHydrator::detailsFromHydration($hydrated, $base, $channelName);
        if (! $force) {
            foreach (['primary_category_id', 'primary_category_path', 'secondary_category_id', 'shipping_policy_id', 'payment_policy_id', 'return_policy_id', 'condition'] as $keep) {
                if (trim((string) ($details[$keep] ?? '')) !== '') {
                    $merged[$keep] = $details[$keep];
                }
            }
        }

        // Always prefer main-store description when we fetched it
        if ($needsDesc && trim((string) ($hydrated['description'] ?? '')) !== '') {
            // Newegg drafts keep the standard 5 Core replacement description (set in detailsFromHydration).
            if (! ListingManagerAmazonHydrator::isNeweggChannel($channelName)) {
                $merged['description'] = $hydrated['description'];
            }
            if (! empty($hydrated['images'])) {
                $merged['images'] = $hydrated['images'];
                $merged['image_url'] = $hydrated['images'][0];
            }
        }

        if ($needsTitle || $force) {
            $draft->title = $hydrated['title'] ?: $draft->title;
        }
        if ($needsPrice || $force) {
            $draft->price = $hydrated['price'] ?? $draft->price;
        }
        if ($needsQty || $force) {
            $draft->quantity = $hydrated['quantity'] ?? $draft->quantity;
        }
        if ($needsImages || $force || ($needsDesc && ! empty($hydrated['images']))) {
            $draft->thumbnail_image = $hydrated['thumbnail'] ?: $draft->thumbnail_image;
        }
        if ($hydrated['asin']) {
            $draft->asin = $hydrated['asin'];
        }
        $draft->listing_details = $merged;
        $draft->amazon_snapshot = $hydrated['snapshot'];
        $draft->save();
        $this->persistDraftImages($draft, $force);

        if ($draft->status !== 'listed') {
            $ready = ListingManagerPublishStatus::readiness(
                $draft->title,
                $draft->price,
                $draft->quantity,
                is_array($draft->listing_details) ? $draft->listing_details : $merged,
                (string) $draft->status,
                $channelName
            );
            $draft->status = $ready['ready'] ? 'ready' : 'draft';
        }

        $draft->save();
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * Brand / Manufacturer = 5 Core, model/MPN = SKU, condition = New / Brand New,
     * package from Dim/Wt Master, UPC from CP Master.
     *
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    private function ensureIdentifierDefaults(array $details, string $sku): array
    {
        $sku = trim($sku);
        $specifics = is_array($details['item_specifics'] ?? null) ? $details['item_specifics'] : [];
        $upc = trim((string) ($details['upc'] ?? ''));
        $specificsUpc = trim((string) ($specifics['UPC'] ?? ''));
        if ($upc === '' || ListingManagerAmazonHydrator::looksLikeAsin($upc)) {
            $upc = $specificsUpc;
        }
        if (($upc === '' || ListingManagerAmazonHydrator::looksLikeAsin($upc)) && $sku !== '') {
            $upc = ListingManagerAmazonHydrator::upcFromCpMaster($sku);
        }
        if ($upc !== '') {
            $details['upc'] = $upc;
            $specifics['UPC'] = $upc;
            $details['item_specifics'] = $specifics;
        }

        return ListingManagerAmazonHydrator::applyMarketplaceConstants($details, $sku);
    }

    public function media(string $file)
    {
        return ListingManagerImageStore::serve($file);
    }

    /**
     * Fill missing images and apply Dim/Wt package + listing constants when the editor opens.
     */
    private function ensureDraftMediaAndPackage(?ListingManagerChannelDraft $draft): void
    {
        if (! $draft || $draft->status === 'listed') {
            return;
        }

        $details = $this->ensureIdentifierDefaults(
            ListingManagerPublishStatus::normalizeDetails(
                is_array($draft->listing_details) ? $draft->listing_details : []
            ),
            (string) $draft->seller_sku
        );
        $images = is_array($details['images'] ?? null) ? $details['images'] : [];
        $family = ListingManagerEditorProfile::family(ListingChannelCounts::normalize((string) ($draft->channel->channel ?? '')));
        $needsImages = $images === [] && trim((string) ($details['image_url'] ?? '')) === '';

        if ($needsImages) {
            $fetched = ListingManagerAmazonHydrator::imageMasterCurrentUrls((string) $draft->seller_sku);
            if ($family === 'tiktok') {
                $fetched = array_slice($fetched, 0, 9);
            }
            if ($fetched !== []) {
                $stored = ListingManagerImageStore::localizeMany($fetched, (string) $draft->seller_sku);
                if ($stored === []) {
                    $stored = $fetched;
                }
                if ($stored !== [] && count($stored) > count($images)) {
                    $details['images'] = $stored;
                    $details['image_url'] = $stored[0];
                    $details['image_source_urls'] = ListingManagerImageStore::sourceUrlsForSku((string) $draft->seller_sku);
                    $draft->thumbnail_image = $stored[0];
                }
            }
        }

        $draft->listing_details = $this->ensureIdentifierDefaults($details, (string) $draft->seller_sku);
        if ($draft->status !== 'listed') {
            $ready = ListingManagerPublishStatus::readiness(
                $draft->title,
                $draft->price,
                $draft->quantity,
                $draft->listing_details,
                (string) $draft->status,
                (string) ($draft->channel->channel ?? '')
            );
            $draft->status = $ready['ready'] ? 'ready' : 'draft';
        }
        $draft->save();
    }

    /**
     * Download remote draft images into local storage and point the draft at those files.
     */
    private function persistDraftImages(?ListingManagerChannelDraft $draft, bool $force = false): void
    {
        if (! $draft || ($draft->status === 'listed' && ! $force)) {
            return;
        }

        $details = ListingManagerPublishStatus::normalizeDetails(
            is_array($draft->listing_details) ? $draft->listing_details : []
        );
        $images = is_array($details['images'] ?? null) ? $details['images'] : [];
        if ($images === [] && trim((string) $draft->thumbnail_image) !== '') {
            $images = [(string) $draft->thumbnail_image];
        }
        $needsDownload = $force;
        foreach ($images as $url) {
            $url = trim((string) $url);
            if ($url !== '' && preg_match('#^https?://#i', $url) && ! ListingManagerImageStore::isStored($url)) {
                $needsDownload = true;
                break;
            }
        }
        if (! $needsDownload) {
            return;
        }

        $stored = ListingManagerImageStore::localizeMany($images, (string) $draft->seller_sku);
        if ($stored === []) {
            return;
        }

        $details['images'] = $stored;
        $details['image_url'] = $stored[0];
        $details['image_source_urls'] = ListingManagerImageStore::sourceUrlsForSku((string) $draft->seller_sku);
        $draft->listing_details = $details;
        $draft->thumbnail_image = $stored[0];
        $snap = is_array($draft->amazon_snapshot) ? $draft->amazon_snapshot : [];
        $snap['images'] = $stored;
        $snap['thumbnail_image'] = $stored[0];
        $draft->amazon_snapshot = $snap;
        $draft->save();
    }

    private function demoteUnverifiedAmazonDraft(ListingManagerChannelDraft $d): void
    {
        $channelName = (string) ($d->channel->channel ?? '');
        if (ListingManagerEditorProfile::family(ListingChannelCounts::normalize($channelName)) !== 'amazon') {
            return;
        }
        if ($d->status !== 'listed') {
            return;
        }
        $live = ListingManagerPublishStatus::amazonLiveOnSellerCentral((string) $d->seller_sku);
        if ($live['found'] ?? false) {
            $asin = trim((string) ($live['asin'] ?? ''));
            if ($asin !== '' && trim((string) $d->external_listing_id) !== $asin) {
                $d->external_listing_id = $asin;
                $d->asin = $asin;
                $d->save();
            }

            // Amazon has the SKU but nobody can buy it (no BUYABLE status). Give a fresh publish 20 minutes to
            // finish processing, then stop calling it Active and say why.
            if (($live['buyable'] ?? null) === false
                && (! $d->listed_at || $d->listed_at->lt(now()->subMinutes(20)))) {
                $issues = [];
                try {
                    $issues = app(\App\Services\AmazonSpApiService::class)->listingErrorIssues((string) $d->seller_sku, 4);
                } catch (\Throwable) {
                }
                $d->status = 'failed';
                $d->notes = trim((string) $d->notes
                    ."\nPublish failed: Amazon has this SKU but it is not buyable (status: "
                    .(implode(', ', (array) ($live['statuses'] ?? [])) ?: 'none')
                    .'). Common causes: quantity 0, no price, or an open listing error.'
                    .($issues !== [] ? ' Amazon says: '.implode(' | ', $issues) : ''));
                $d->save();
            }

            return;
        }
        if (! ($live['checked'] ?? false)) {
            return;
        }
        $d->status = 'ready';
        $d->listed_at = null;
        $d->external_listing_id = null;
        $d->asin = null;
        $reason = trim((string) ($live['message'] ?? 'Amazon Seller Central does not have this SKU.'));
        $d->notes = trim((string) $d->notes."\nMoved back to Drafts: ".$reason);
        $d->save();
    }

    /**
     * A draft stays "Publishing…" only while its background CLI process holds the publish lock.
     * If the process died (fatal error, OOM, server restart) nothing else clears the status, so
     * flip it to failed with an explanation instead of showing Publishing… forever.
     */
    private function failStaleQueuedDraft(ListingManagerChannelDraft $d): void
    {
        if ($d->status !== 'queued') {
            return;
        }
        if (Cache::has(self::backgroundPublishLockKey((int) $d->id))) {
            return;
        }
        // Give a just-queued row a moment: the lock is written right before the status.
        if ($d->updated_at && $d->updated_at->gt(now()->subMinutes(2))) {
            return;
        }
        $d->status = 'failed';
        $d->notes = trim((string) $d->notes."\nPublish failed: background publish process ended without reporting a result "
            .'(see storage/logs/detached-artisan.log and laravel.log). Click Save & Publish to retry.');
        $d->save();
    }

    /**
     * Last publish problem recorded on the draft notes, for the drafts grid / editor.
     */
    /** A failed draft whose notes have no "Publish failed:" line still shows its newest note instead of nothing. */
    public static function lastNoteLine(?string $notes): string
    {
        if (! is_string($notes) || trim($notes) === '') {
            return '';
        }
        $lines = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', trim($notes)) ?: [])));

        return $lines === [] ? '' : mb_substr((string) end($lines), 0, 600);
    }
    public static function lastPublishError(?string $notes): string
    {
        if (! is_string($notes) || trim($notes) === '') {
            return '';
        }
        $lines = preg_split('/\r?\n/', trim($notes)) ?: [];
        for ($i = count($lines) - 1; $i >= 0; $i--) {
            $line = trim($lines[$i]);
            if ($line === '') {
                continue;
            }
            if (preg_match('/^(Publish failed:|Moved back to Drafts:)/i', $line)) {
                return mb_substr($line, 0, 600);
            }
            // Anything after the last failure line is a newer, non-error event.
            if (preg_match('/^(Published to|Publishing to|Live on)/i', $line)) {
                return '';
            }
        }

        return '';
    }

    private function demoteUnpublishedLocalMetricDraft(ListingManagerChannelDraft $d): void
    {
        $channelName = (string) ($d->channel->channel ?? '');
        if (! ListingManagerPublishStatus::requiresAppPublishForActive($channelName)) {
            return;
        }
        if ($d->status !== 'listed') {
            return;
        }
        $sku = trim((string) $d->seller_sku);
        $ext = trim((string) $d->external_listing_id);
        // Mirakl (Macy's / Best Buy / Purchasing Power) identifies a listing by the shop SKU, so an
        // external id equal to the SKU is the real id there, not a placeholder.
        $skuIsRealId = MiraklListingPublishService::isMiraklListingChannel($channelName);
        $placeholder = $ext === ''
            || (! $skuIsRealId && strcasecmp($ext, $sku) === 0)
            || str_starts_with(strtolower($ext), 'td-')
            || str_starts_with(strtoupper($ext), 'NE-');
        if (ListingManagerPublishStatus::wasPublishedFromListingManager($d->notes) && ! $placeholder) {
            return;
        }
        $ready = ListingManagerPublishStatus::readiness(
            $d->title,
            $d->price,
            $d->quantity,
            is_array($d->listing_details) ? $d->listing_details : [],
            'draft',
            $channelName
        );
        $d->status = $ready['ready'] ? 'ready' : 'draft';
        $d->listed_at = null;
        $d->external_listing_id = null;
        $d->notes = trim((string) $d->notes."\nMoved back to Drafts: ".($placeholder
            ? $channelName.' catalog does not have this SKU.'
            : 'not published from Listing Manager.'));
        $d->save();
    }

    /**
     * Ebay 1 / 3 drafts must not keep Ebay 2 business-policy IDs.
     *
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    private function stripForeignEbay2Policies(array $details, string $channelName = ''): array
    {
        $ebay2 = (array) config('listing_manager.ebay2_defaults', []);
        foreach (['shipping_policy_id', 'payment_policy_id', 'return_policy_id'] as $field) {
            $value = trim((string) ($details[$field] ?? ''));
            $foreign = trim((string) ($ebay2[$field] ?? ''));
            if ($value !== '' && $foreign !== '' && $value === $foreign) {
                $details[$field] = '';
            }
        }
        $key = ListingChannelCounts::normalize($channelName);
        if (in_array($key, ['ebay3', 'ebaythree'], true)) {
            $details['best_offer'] = false;
        }

        return $details;
    }

    /**
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    private function applyLiveEbayPolicies(array $details, string $channelName): array
    {
        $key = ListingChannelCounts::normalize($channelName);
        try {
            if (in_array($key, ['ebay', 'ebay1', 'ebayone'], true)) {
                $svc = new EbayApiService();
                if (! $svc->isConfigured()) {
                    return $details;
                }
                $resolved = $svc->policyIdsForPayload($details);
            } elseif (in_array($key, ['ebay3', 'ebaythree'], true)) {
                $svc = new EbayThreeApiService();
                if (! $svc->isConfigured()) {
                    return $details;
                }
                $resolved = $svc->policyIdsForPayload($details);
            } else {
                return $details;
            }
            if (trim((string) ($resolved['shipping'] ?? '')) !== '') {
                $details['shipping_policy_id'] = $resolved['shipping'];
            }
            if (trim((string) ($resolved['payment'] ?? '')) !== '') {
                $details['payment_policy_id'] = $resolved['payment'];
            }
            if (trim((string) ($resolved['return'] ?? '')) !== '') {
                $details['return_policy_id'] = $resolved['return'];
            }
        } catch (\Throwable $e) {
            Log::warning('Listing manager live eBay policies failed: '.$e->getMessage());
        }

        return $details;
    }

    /**
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    private function applyWayfairSuggestedClass(array $details, string $sku): array
    {
        $classId = trim((string) ($details['primary_category_id'] ?? $details['category_id'] ?? ''));
        if (WayfairPartnerClassCatalog::isUsableClassId($classId)) {
            return $details;
        }
        if ($classId !== '') {
            $details['primary_category_id'] = '';
            $details['category_id'] = '';
        }
        try {
            $suggested = app(WayfairListingPublishService::class)->suggestClassForSku($sku);
        } catch (\Throwable $e) {
            Log::warning('Wayfair class suggest failed: '.$e->getMessage());

            return $details;
        }
        $id = (int) ($suggested['id'] ?? 0);
        if ($id <= 0 || ! WayfairPartnerClassCatalog::isUsableClassId((string) $id)) {
            return $details;
        }
        $details['primary_category_id'] = (string) $id;
        $details['category_id'] = (string) $id;
        $path = trim((string) ($suggested['path'] ?? $suggested['name'] ?? ''));
        if ($path !== '') {
            $details['primary_category_path'] = $path;
            $details['category_name'] = trim((string) ($suggested['name'] ?? $path));
        }

        return $details;
    }

    /**
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    private function applySheinSuggestedCategory(array $details, string $sku): array
    {
        $categoryId = trim((string) ($details['primary_category_id'] ?? $details['category_id'] ?? ''));
        if ($categoryId !== '' && preg_match('/^\d+$/', $categoryId)) {
            return $details;
        }

        try {
            $suggested = app(SheinListingPublishService::class)->suggestCategoryForSku($sku);
        } catch (\Throwable $e) {
            Log::warning('Shein category suggest failed: '.$e->getMessage());

            return $details;
        }

        $id = trim((string) ($suggested['id'] ?? ''));
        if ($id === '' || ! preg_match('/^\d+$/', $id)) {
            return $details;
        }

        $details['primary_category_id'] = $id;
        $details['category_id'] = $id;
        $path = trim((string) ($suggested['path'] ?? $suggested['name'] ?? ''));
        if ($path !== '') {
            $details['primary_category_path'] = $path;
            $details['category_name'] = trim((string) ($suggested['name'] ?? $path));
        }
        $productTypeId = (int) ($suggested['product_type_id'] ?? 0);
        if ($productTypeId > 0) {
            $details['product_type_id'] = $productTypeId;
        }

        return $details;
    }

    /**
     * Amazon: a draft made before the Title Master was filled keeps a placeholder title (blank, the SKU, or "5 CORE <SKU>").
     * Publishing that sends no real title, so the listing goes live without one. Take the Title Master title instead.
     */
    private function applyAmazonDraftTitle(ListingManagerChannelDraft $draft, string $channelName): void
    {
        if (ListingManagerEditorProfile::family(ListingChannelCounts::normalize($channelName)) !== 'amazon') {
            return;
        }
        $sku = trim((string) $draft->seller_sku);
        $current = trim((string) $draft->title);
        if ($sku === '') {
            return;
        }
        $compact = static fn (string $v): string => preg_replace('/[^a-z0-9]/', '', strtolower($v)) ?? '';
        $placeholder = $current === ''
            || $compact($current) === $compact($sku)
            || $compact(str_ireplace('5 core', '', $current)) === $compact($sku)
            || mb_strlen($current) <= mb_strlen($sku) + 10;
        if (! $placeholder) {
            return;
        }
        try {
            $loaded = ListingManagerMasterLoader::load($sku, 'title', $channelName);
        } catch (\Throwable) {
            return;
        }
        $master = trim((string) ($loaded['title'] ?? ''));
        if ($master === '' || $master === $current) {
            return;
        }
        $draft->title = $master;
        $draft->save();
    }

    private function applyFaireDraftTitle(ListingManagerChannelDraft $draft, string $channelName): void
    {
        if (! ListingManagerAmazonHydrator::isFaireChannel($channelName) || (string) $draft->status === 'listed') {
            return;
        }

        $loaded = ListingManagerMasterLoader::load((string) $draft->seller_sku, 'title', $channelName);
        $title = trim((string) ($loaded['title'] ?? ''));
        if ($title === '') {
            $title = trim((string) $draft->title);
        }
        if ($title !== '' && mb_strlen($title) > 60) {
            $title = mb_substr($title, 0, 60);
        }
        if ($title === '' || $title === trim((string) $draft->title)) {
            return;
        }

        $draft->title = $title;
        $draft->save();
    }

    private function serializeDraft(ListingManagerChannelDraft $d, bool $full = false): array
    {
        $this->demoteUnverifiedAmazonDraft($d);
        $this->demoteUnpublishedLocalMetricDraft($d);
        $this->failStaleQueuedDraft($d);
        $channelName = (string) ($d->channel->channel ?? '');
        $details = $this->ensureIdentifierDefaults(
            ListingManagerPublishStatus::normalizeDetails(
                is_array($d->listing_details) ? $d->listing_details : []
            ),
            (string) $d->seller_sku
        );
        if (in_array(ListingChannelCounts::normalize($channelName), ['ebay', 'ebay1', 'ebayone', 'ebay3', 'ebaythree'], true)) {
            $details = $this->stripForeignEbay2Policies($details, $channelName);
        }
        $limits = ListingManagerAmazonHydrator::limitsForChannel($channelName);
        if (ListingManagerAmazonHydrator::isFaireChannel($channelName)) {
            $limits['title'] = 60;
            if ($full) {
                $this->applyFaireDraftTitle($d, $channelName);
            }
        }
        if ($full && ListingManagerEditorProfile::family(ListingChannelCounts::normalize($channelName)) === 'wayfair') {
            $details = $this->applyWayfairSuggestedClass($details, (string) $d->seller_sku);
        }
        if ($full && ListingManagerEditorProfile::family(ListingChannelCounts::normalize($channelName)) === 'shein') {
            $details = $this->applySheinSuggestedCategory($details, (string) $d->seller_sku);
        }
        $ready = ListingManagerPublishStatus::readiness(
            $d->title,
            $d->price,
            $d->quantity,
            $details,
            (string) $d->status,
            $channelName
        );

        $payload = [
            'id' => $d->id,
            'channel_id' => $d->channel_id,
            'channel' => $channelName,
            'channel_logo' => $d->channel->logo ?? null,
            'listing_page_url' => ListingChannelCounts::listingUrl($channelName),
            'sku' => $d->seller_sku,
            'asin' => $d->asin,
            'title' => $d->title,
            'thumbnail' => $d->thumbnail_image,
            'price' => $d->price !== null ? (float) $d->price : null,
            'quantity' => $d->quantity,
            'status' => $d->status,
            'ui_status' => $ready['ui_status'],
            'external_listing_id' => $d->external_listing_id,
            'is_ready' => $ready['ready'],
            'missing_fields' => $ready['missing'],
            'tab_errors' => $ready['tab_errors'],
            'banners' => $ready['banners'],
            'limits' => $limits,
            'is_live' => $d->status === 'listed' && trim((string) $d->external_listing_id) !== '',
            'listed_at' => $d->listed_at?->toDateTimeString(),
            'publish_checked_at' => $d->publish_checked_at?->toDateTimeString(),
            'notes' => $d->notes,
            'last_error' => self::lastPublishError($d->notes) ?: ($d->status === 'failed' ? self::lastNoteLine($d->notes) : ''),
            'missing_attributes' => $d->status === 'failed' ? (array) (Cache::get(self::missingAttributesKey((int) $d->id)) ?: []) : [],
            'updated_at' => $d->updated_at?->toDateTimeString(),
            'amazon_snapshot' => is_array($d->amazon_snapshot) ? $d->amazon_snapshot : [],
            'can_direct_publish' => ListingManagerPublishDispatcher::canDirectPublish($channelName),
            'editor' => ListingManagerEditorProfile::forChannel($channelName),
        ];

        if ($full) {
            $payload['listing_details'] = $details;
            try {
                $parentGroup = trim((string) ($details['parent_group'] ?? ''));
                $family = $parentGroup !== ''
                    ? ListingManagerFamily::forParent($parentGroup, (string) $d->seller_sku)
                    : ListingManagerFamily::forSku((string) $d->seller_sku);
                $payload['family'] = $family;
                $payload['variations'] = $this->variationRowsForSku((string) $d->seller_sku, $family['parent'] ?? $parentGroup);
            } catch (\Throwable $e) {
                Log::warning('ListingManager serializeDraft family: '.$e->getMessage(), ['id' => $d->id]);
                $payload['family'] = [
                    'parent' => (string) $d->seller_sku,
                    'parent_label' => (string) $d->seller_sku,
                    'parent_sku' => null,
                    'children' => [],
                    'skus' => [(string) $d->seller_sku],
                ];
                $payload['variations'] = [];
            }
        }

        return $payload;
    }

    /**
     * Image Master hero lookups for listing-manager columns.
     *
     * @param  list<string>  $skus
     * @return array{hero: array<string, string>, pm_images: array<string, list<string>>}
     */
    private function imageLookupsForSkus(array $skus): array
    {
        $hero = [];
        $pmImages = [];
        $skus = array_values(array_filter(array_map(static fn ($s) => trim((string) $s), $skus)));
        if ($skus === []) {
            return ['hero' => $hero, 'pm_images' => $pmImages];
        }

        $skuSet = array_fill_keys($skus, true);
        $heroByNorm = [];
        $pmByNorm = [];

        if (Schema::hasTable('product_master')) {
            $select = ['sku', 'Values'];
            foreach (['main_image', 'image1', 'image2', 'image3', 'image4', 'image5', 'image6'] as $col) {
                if (Schema::hasColumn('product_master', $col)) {
                    $select[] = $col;
                }
            }
            $pmRows = ProductMaster::query()->whereIn('sku', $skus)->get($select);
            foreach ($pmRows as $pm) {
                $sku = trim((string) $pm->sku);
                if ($sku === '') {
                    continue;
                }
                $urls = $this->productMasterImageUrls($pm);
                if ($urls === []) {
                    continue;
                }
                $pmImages[$sku] = $urls;
                $hero[$sku] = $urls[0];
                $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
                if ($norm !== '') {
                    $heroByNorm[$norm] = $urls[0];
                    $pmByNorm[$norm] = $urls;
                }
            }
        }

        if (Schema::hasTable('shopify_skus')) {
            $shopifyRows = ShopifySku::query()->whereIn('sku', $skus)->get(['sku', 'image_src']);
            foreach ($shopifyRows as $row) {
                $sku = trim((string) $row->sku);
                $url = $this->normalizePublicImageUrl($row->image_src);
                if ($sku === '' || ! $url) {
                    continue;
                }
                if (! isset($hero[$sku])) {
                    $hero[$sku] = $url;
                }
                $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
                if ($norm !== '' && ! isset($heroByNorm[$norm])) {
                    $heroByNorm[$norm] = $url;
                }
            }
        }

        foreach ($skus as $sku) {
            if (! isset($skuSet[$sku])) {
                continue;
            }
            $norm = ShopifySku::normalizeSkuForShopifyLookup($sku);
            if ($norm === '') {
                continue;
            }
            if (! isset($hero[$sku]) && isset($heroByNorm[$norm])) {
                $hero[$sku] = $heroByNorm[$norm];
            }
            if (! isset($pmImages[$sku]) && isset($pmByNorm[$norm])) {
                $pmImages[$sku] = $pmByNorm[$norm];
            }
        }

        return ['hero' => $hero, 'pm_images' => $pmImages];
    }

    /**
     * Same order as Image Master preview: main_image, image1–image6, Values.image_path.
     *
     * @return list<string>
     */
    /**
     * Ordered gallery the seller saved on Product Master (image1..image20), empty when never set.
     *
     * @param  array<string, mixed>  $pm
     * @return list<string>
     */
    private function productMasterGallery(array $pm): array
    {
        $urls = [];
        for ($i = 1; $i <= ListingManagerProductPublisher::MAX_IMAGES; $i++) {
            $url = $this->normalizePublicImageUrl($pm['image'.$i] ?? null);
            if ($url && ! in_array($url, $urls, true)) {
                $urls[] = $url;
            }
        }

        return $urls;
    }

    private function amazonChannel(): ?ChannelMaster
    {
        static $cached = false;
        if ($cached !== false) {
            return $cached;
        }
        $cached = null;
        try {
            foreach (ChannelMaster::query()->whereNotNull('channel')->get(['id', 'channel', 'logo']) as $c) {
                if (in_array(ListingChannelCounts::normalize((string) $c->channel), ['amazon', 'amz'], true)) {
                    $cached = $c;
                    break;
                }
            }
        } catch (\Throwable) {
            $cached = null;
        }

        return $cached;
    }

    private function productMasterImageUrls(ProductMaster $pm): array
    {
        $urls = [];
        foreach (['main_image', 'image1', 'image2', 'image3', 'image4', 'image5', 'image6'] as $field) {
            $url = $this->normalizePublicImageUrl($pm->{$field} ?? null);
            if ($url && ! in_array($url, $urls, true)) {
                $urls[] = $url;
            }
        }

        $values = $pm->Values;
        if (is_string($values)) {
            $values = json_decode($values, true);
        }
        if (is_array($values)) {
            $url = $this->normalizePublicImageUrl($values['image_path'] ?? null);
            if ($url && ! in_array($url, $urls, true)) {
                $urls[] = $url;
            }
        }

        return $urls;
    }

    private function normalizePublicImageUrl(mixed $value): ?string
    {
        $v = trim((string) $value);
        if ($v === '' || $v === '-') {
            return null;
        }
        if (str_starts_with($v, '//')) {
            return 'https:'.$v;
        }
        if (str_starts_with($v, 'http://') || str_starts_with($v, 'https://')) {
            return $v;
        }

        return '/'.ltrim($v, '/');
    }
}
