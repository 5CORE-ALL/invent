<?php

namespace App\Http\Controllers\MarketPlace;

use App\Models\AmazonDataView;
use App\Models\AmazonDatasheet;
use App\Services\AmazonSpApiService;
use App\Services\MarketplaceManager\Amz1DataService;
use App\Support\Marketplace\AmazonListingCounts;
use App\Support\Marketplace\ListingCountsEngine;
use App\Support\Marketplace\ProductUpc;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * "Amz Data": the eBay 1 Data page for Amazon. Every row is a CP Master SKU with its Amazon listing (Listed / Missing L),
 * the category tabs are Amazon product types, and the columns are the fields Amazon defines for that product type.
 * Values are read from the live listing with Pull and sent back with Push (title, and item specifics for ticked rows).
 * The price is not edited here: it stays on the Amazon pricing pages.
 */
class Amz1DataController extends Ebay1DataController
{
    private const AMAZON_URL = 'https://www.amazon.com/dp/';

    public function __construct()
    {
        Amz1DataService::ensureTables();
    }

    protected function cfg(): array
    {
        return [
            'key' => 'amz1',
            'label' => 'Amazon',
            'prefix' => 'amz1',
            'registry' => 'amazon',
            'base' => '/amz-data',
            'metric' => AmazonDatasheet::class,
            'dataView' => AmazonDataView::class,
            'service' => AmazonSpApiService::class,
            'main' => false,
            'channel' => 'amazon',
            'site' => 'Amazon',
            'page' => 'Amz Data',
            'title_name' => 'Amazon title',
            'price_name' => 'Price',
            'title_max' => 200,
            'item_url' => self::AMAZON_URL,
            'id_regex' => '^[A-Za-z0-9]{10}$',
            'col_titles' => [
                'item_id' => 'ASIN',
                'ebay_title' => 'Amazon title',
                'ebay_stock' => 'Stock',
                'ebay_l7' => 'Units L7',
                'ebay_l30' => 'Units L30',
                'ebay_l60' => 'Units L60',
                'views' => 'Sessions L30',
                'l7_views' => 'Sessions L7',
                'l1_views' => 'Sessions L1',
                'organic_clicks' => 'Organic views',
                'report_date' => 'Synced on',
                'category' => 'Product type',
            ],
            'hide' => [],
        ];
    }

    /** The UPC is not pushed to Amazon from this page (no Push UPC button, no UPC pending flag). */
    protected function hasUpcColumn(): bool
    {
        return false;
    }

    /** Every SKU of every product type shows a UPC column with the code held in CP Master. */
    protected function showsUpcColumn(): bool
    {
        return true;
    }

    protected function fillsFixedValues(): bool
    {
        // Amazon shows the values the pull saved. The eBay fixed values (MPN = the SKU ...) must not replace them.
        return false;
    }

    protected function categoryMasterColumn(): string
    {
        return 'category_amz';
    }

    // ---- Rows: CP Master SKUs and their Amazon listing ----

    /** @var array<string, array{asin: string, seller_sku: string}>|null */
    private ?array $listingMemo = null;

    /** @return array<string, array{asin: string, seller_sku: string}> */
    private function listingsMap(): array
    {
        return $this->listingMemo ??= AmazonListingCounts::listingsByNormalizedSku();
    }

    /**
     * The same rows and the same Listed / Missing L decision as the Listing Amz page (FBA copies of a SKU left out).
     */
    protected function listingRows(): Collection
    {
        $masters = ListingCountsEngine::productMasters();
        $skus = ListingCountsEngine::productSkus();
        $shopify = ListingCountsEngine::requestShopifyMap();
        $nrlSet = AmazonListingCounts::nrlSetForSkus($skus);
        $listings = $this->listingsMap();

        return $masters
            ->filter(static fn ($item) => ! AmazonListingCounts::skuLooksLikeFba((string) $item->sku))
            ->map(function ($item) use ($shopify, $nrlSet, $listings) {
                $childSku = (string) $item->sku;
                $shopifyRow = ListingCountsEngine::shopifyRow($shopify, $childSku);
                $item->INV = ListingCountsEngine::shopifyInv($shopifyRow);
                $item->L30 = $shopifyRow?->quantity ?? 0;
                $item->nr_req = AmazonListingCounts::skuIsNrl($childSku, $nrlSet) ? 'NR' : 'REQ';

                $listing = AmazonListingCounts::pickListingForProductSku($childSku, $listings);
                $asin = AmazonListingCounts::asinFromApi($listing);
                $item->asin = $asin !== '' ? $asin : null;
                $item->listing_id = $item->asin;
                $item->buyer_link = $asin !== '' ? self::AMAZON_URL.rawurlencode($asin) : null;
                $item->listed = $asin !== '' ? 'Listed' : 'Pending';
                $item->page_created = false;

                return $item;
            })
            ->values();
    }

    /** ASIN of the live Amazon listing of a SKU, '' when it has none. */
    protected function liveItemId(string $sku): string
    {
        $listing = AmazonListingCounts::pickListingForProductSku($sku, $this->listingsMap());
        $asin = strtoupper(AmazonListingCounts::asinFromApi($listing));

        return preg_match('/^[A-Z0-9]{10}$/', $asin) === 1 ? $asin : '';
    }

    /** The SKU as Amazon holds it (spacing can differ from CP Master). */
    private function sellerSkuFor(string $sku): string
    {
        $listing = AmazonListingCounts::pickListingForProductSku($sku, $this->listingsMap());
        $seller = trim((string) ($listing['seller_sku'] ?? ''));

        return $seller !== '' ? $seller : $sku;
    }

    /**
     * Latest Amazon datasheet row per SKU, in the keys the page uses (ebay_* keys hold the Amazon figures).
     *
     * @return array<string, array<string, mixed>>
     */
    protected function metricsBySku(): array
    {
        $table = $this->metricsTable();
        if (! Schema::hasTable($table)) {
            return [];
        }
        $wanted = ['sku', 'asin', 'amazon_title', 'price', 'units_ordered_l7', 'units_ordered_l30', 'units_ordered_l60',
            'sessions_l1', 'sessions_l7', 'sessions_l30', 'organic_views', 'listing_status', 'updated_at'];
        $columns = array_values(array_filter($wanted, fn ($c) => Schema::hasColumn($table, $c)));
        if (! in_array('sku', $columns, true)) {
            return [];
        }

        $byKey = [];
        $byNorm = [];
        DB::table($table)->whereNotNull('sku')->orderBy('id')->select($columns)->chunk(1000, function ($rows) use (&$byKey, &$byNorm) {
            foreach ($rows as $row) {
                $r = (array) $row;
                $asin = strtoupper(trim((string) ($r['asin'] ?? '')));
                $metric = [
                    'sku' => $r['sku'],
                    'item_id' => $asin,
                    'ebay_link' => $asin !== '' ? self::AMAZON_URL.rawurlencode($asin) : '',
                    'ebay_title' => (string) ($r['amazon_title'] ?? ''),
                    'ebay_price' => $r['price'] ?? null,
                    'ebay_stock' => null,
                    'ebay_l7' => $r['units_ordered_l7'] ?? null,
                    'ebay_l30' => $r['units_ordered_l30'] ?? null,
                    'ebay_l60' => $r['units_ordered_l60'] ?? null,
                    'views' => $r['sessions_l30'] ?? null,
                    'l7_views' => $r['sessions_l7'] ?? null,
                    'l1_views' => $r['sessions_l1'] ?? null,
                    'organic_clicks' => $r['organic_views'] ?? null,
                    'listing_status' => (string) ($r['listing_status'] ?? ''),
                    'inactive_reason' => '',
                    'report_date' => ! empty($r['updated_at']) ? substr((string) $r['updated_at'], 0, 10) : '',
                ];
                $byKey[$this->skuKey((string) $r['sku'])] = $metric;
                $norm = AmazonDatasheet::normalizeSkuForLookup((string) $r['sku']);
                if ($norm !== '') {
                    $byNorm[$norm] = $metric;
                }
            }
        });

        // The stock of the listing comes from the listings report, which also fills a missing title and price.
        $report = [];
        if (Schema::hasTable('amazon_listings_raw')) {
            $reportColumns = array_values(array_filter(['seller_sku', 'quantity', 'item_name', 'your_price'], fn ($c) => Schema::hasColumn('amazon_listings_raw', $c)));
            if (in_array('seller_sku', $reportColumns, true)) {
                foreach (DB::table('amazon_listings_raw')->whereNotNull('seller_sku')->select($reportColumns)->get() as $row) {
                    $norm = AmazonDatasheet::normalizeSkuForLookup((string) $row->seller_sku);
                    if ($norm !== '') {
                        $report[$norm] = $row;
                    }
                }
            }
        }

        $stored = Amz1DataService::storedTitles();
        $out = $byKey;
        foreach (ListingCountsEngine::productSkus() as $productSku) {
            $key = $this->skuKey((string) $productSku);
            $metric = $out[$key] ?? null;
            $reportRow = null;
            foreach (AmazonListingCounts::skuLookupKeys((string) $productSku) as $lookup) {
                $norm = AmazonDatasheet::normalizeSkuForLookup($lookup);
                if ($metric === null && isset($byNorm[$norm])) {
                    $metric = $byNorm[$norm];
                }
                if ($reportRow === null && isset($report[$norm])) {
                    $reportRow = $report[$norm];
                }
            }
            $storedTitle = $stored[Amz1DataService::titleKey((string) $productSku)] ?? '';
            if ($metric === null && $reportRow === null && $storedTitle === '') {
                continue;
            }
            $metric ??= ['sku' => $productSku, 'item_id' => '', 'ebay_link' => '', 'ebay_title' => '', 'ebay_price' => null, 'ebay_stock' => null,
                'ebay_l7' => null, 'ebay_l30' => null, 'ebay_l60' => null, 'views' => null, 'l7_views' => null, 'l1_views' => null,
                'organic_clicks' => null, 'listing_status' => '', 'inactive_reason' => '', 'report_date' => ''];
            if ($reportRow !== null) {
                if (isset($reportRow->quantity) && is_numeric($reportRow->quantity)) {
                    $metric['ebay_stock'] = $reportRow->quantity;
                }
                // The title is Amazon's own: the item name of the listings report (what Amazon holds for the listing)
                // wins; the datasheet title is only used for a SKU the report has no name for.
                if (isset($reportRow->item_name) && trim((string) $reportRow->item_name) !== '') {
                    $metric['ebay_title'] = trim((string) $reportRow->item_name);
                }
                if (($metric['ebay_price'] ?? null) === null && isset($reportRow->your_price) && is_numeric($reportRow->your_price)) {
                    $metric['ebay_price'] = $reportRow->your_price;
                }
            }
            if (trim((string) ($metric['ebay_title'] ?? '')) === '' && $storedTitle !== '') {
                $metric['ebay_title'] = $storedTitle;
            }
            $out[$key] = $metric;
        }

        return $out;
    }

    // ---- Browse category: the breadcrumb on the Amazon product page (not the product type) ----

    /** @var array<string, string>|null sku key => "Musical Instruments › Microphones & Accessories › Microphones" */
    private ?array $browseMemo = null;

    protected function extraRowFields(string $skuKey): array
    {
        if ($this->browseMemo === null) {
            $this->browseMemo = [];
            if (Schema::hasTable(Amz1DataService::BROWSE_TABLE)) {
                foreach (DB::table(Amz1DataService::BROWSE_TABLE)->select(['sku', 'path'])->get() as $row) {
                    $this->browseMemo[(string) $row->sku] = (string) $row->path;
                }
            }
        }

        $dw = $this->dimWtMap()[$skuKey] ?? null;
        $state = '';
        if ($dw !== null) {
            $stored = $this->dimWtSyncMap()[$skuKey] ?? null;
            $state = $stored === null ? 'pending' : ($stored === $this->dimWtHash($dw) ? 'synced' : 'changed');
        }

        return [
            'browse_category' => $this->browseMemo[$skuKey] ?? '',
            'dw_wt' => $dw['wt'] ?? null,
            'dw_l' => $dw['l'] ?? null,
            'dw_w' => $dw['w'] ?? null,
            'dw_h' => $dw['h'] ?? null,
            'dw_state' => $state,
        ];
    }

    // ---- Item weight and size from Dim/Wt Master (Product Master Values), pushed to the Amazon listing ----

    /** @var array<string, array{wt: ?float, l: ?float, w: ?float, h: ?float}>|null */
    private ?array $dimWtMemo = null;

    /** @var array<string, string>|null sku key => hash of the values last sent to Amazon */
    private ?array $dimWtSyncMemo = null;

    /**
     * Item weight (lb) and size (inches) of every SKU in Dim/Wt Master: Itm wt GW, Item L / W / H IN (the Decl value
     * is used when the actual one is empty, a weight in kg is converted). A SKU with no figure at all is left out.
     *
     * @return array<string, array{wt: ?float, l: ?float, w: ?float, h: ?float}>
     */
    private function dimWtMap(): array
    {
        if ($this->dimWtMemo !== null) {
            return $this->dimWtMemo;
        }
        $this->dimWtMemo = [];
        if (! Schema::hasTable('product_master') || ! Schema::hasColumn('product_master', 'Values')) {
            return $this->dimWtMemo;
        }
        foreach (DB::table('product_master')->whereNotNull('sku')->select(['sku', 'Values'])->get() as $row) {
            $dw = self::dimWtFromValues($row->Values ?? null);
            if ($dw !== null) {
                $this->dimWtMemo[$this->skuKey((string) $row->sku)] = $dw;
            }
        }

        return $this->dimWtMemo;
    }

    /**
     * @param  mixed  $raw  Product Master "Values" (json text or array)
     * @return array{wt: ?float, l: ?float, w: ?float, h: ?float}|null
     */
    private static function dimWtFromValues(mixed $raw): ?array
    {
        $values = is_string($raw) ? json_decode($raw, true) : $raw;
        if (! is_array($values)) {
            return null;
        }
        $num = static function (array $keys) use ($values): ?float {
            foreach ($keys as $key) {
                $v = $values[$key] ?? null;
                if (is_string($v)) {
                    $v = str_replace(',', '', trim($v));
                }
                if ($v !== null && $v !== '' && is_numeric($v) && (float) $v > 0) {
                    return round((float) $v, 3);
                }
            }

            return null;
        };
        $wt = $num(['wt_act', 'wt_decl']);
        if ($wt === null) {
            $kg = $num(['wt_act_kg']);
            $wt = $kg !== null ? round($kg * 2.20462, 3) : null;
        }
        $dw = ['wt' => $wt, 'l' => $num(['l', 'l_decl']), 'w' => $num(['w', 'w_decl']), 'h' => $num(['h', 'h_decl'])];
        if ($dw['wt'] === null && $dw['l'] === null && $dw['w'] === null && $dw['h'] === null) {
            return null;
        }

        return $dw;
    }

    /** @param array{wt: ?float, l: ?float, w: ?float, h: ?float} $dw */
    private function dimWtHash(array $dw): string
    {
        return md5(implode('|', [number_format((float) ($dw['wt'] ?? 0), 3, '.', ''), number_format((float) ($dw['l'] ?? 0), 3, '.', ''),
            number_format((float) ($dw['w'] ?? 0), 3, '.', ''), number_format((float) ($dw['h'] ?? 0), 3, '.', '')]));
    }

    /** @return array<string, string> */
    private function dimWtSyncMap(): array
    {
        if ($this->dimWtSyncMemo === null) {
            $this->dimWtSyncMemo = [];
            if (Schema::hasTable(Amz1DataService::DIMWT_TABLE)) {
                foreach (DB::table(Amz1DataService::DIMWT_TABLE)->select(['sku', 'values_hash'])->get() as $row) {
                    $this->dimWtSyncMemo[(string) $row->sku] = (string) $row->values_hash;
                }
            }
        }

        return $this->dimWtSyncMemo;
    }

    /**
     * POST /amz-data/push-dimwt
     * Sends the item weight (pounds) and size (inches) of Dim/Wt Master to the live Amazon listing of each SKU
     * (package weight and package dimensions, Listings Items PATCH). "auto": only a SKU whose figures changed since the
     * last push is sent; a SKU never pushed is left for the Push Dim/Wt button.
     */
    public function pushDimWt(Request $request)
    {
        $validated = $request->validate([
            'skus' => 'required|array|min:1|max:10',
            'skus.*' => 'required|string|max:191',
            'auto' => 'nullable|boolean',
        ]);
        @set_time_limit(300);
        $api = app(AmazonSpApiService::class);
        if (! $api->isConfigured()) {
            return response()->json(['success' => false, 'message' => 'Amazon SP-API is not connected.'], 500);
        }
        $auto = $request->boolean('auto');
        $results = [];

        foreach (array_values(array_unique(array_map('trim', $validated['skus']))) as $sku) {
            $key = $this->skuKey($sku);
            if ($this->liveItemId($sku) === '') {
                $results[] = ['sku' => $sku, 'status' => 'skipped', 'message' => 'Not listed on Amazon.'];

                continue;
            }
            $dw = $this->dimWtMap()[$key] ?? null;
            if ($dw === null) {
                // A combo SKU takes its size and weight from its components (same rule as the listing publisher).
                $pkg = \App\Support\Marketplace\ListingManagerAmazonHydrator::dimWtPackage($sku);
                $wt = round((float) ($pkg['weight_lb'] ?? 0) + ((float) ($pkg['weight_oz'] ?? 0) / 16), 3);
                $dw = ['wt' => $wt > 0 ? $wt : null, 'l' => (float) ($pkg['length'] ?? 0) ?: null, 'w' => (float) ($pkg['width'] ?? 0) ?: null, 'h' => (float) ($pkg['height'] ?? 0) ?: null];
                if ($dw['wt'] === null && $dw['l'] === null && $dw['w'] === null && $dw['h'] === null) {
                    $dw = null;
                }
            }
            if ($dw === null) {
                $results[] = ['sku' => $sku, 'status' => 'skipped', 'message' => 'No weight or size for this SKU in Dim/Wt Master.'];

                continue;
            }
            $hash = $this->dimWtHash($dw);
            $stored = $this->dimWtSyncMap()[$key] ?? null;
            if ($auto && ($stored === null || $stored === $hash)) {
                $results[] = ['sku' => $sku, 'status' => 'skipped', 'message' => $stored === null ? 'Not pushed yet: use Push Dim/Wt.' : 'Already up to date.'];

                continue;
            }
            $hasDims = $dw['l'] !== null && $dw['w'] !== null && $dw['h'] !== null;
            if (! $hasDims && $dw['wt'] === null) {
                $results[] = ['sku' => $sku, 'status' => 'skipped', 'message' => 'Length, width and height are all needed (only some are in Dim/Wt Master).'];

                continue;
            }

            try {
                $r = $api->updateDimWt($this->sellerSkuFor($sku), (float) ($hasDims ? $dw['l'] : 0), (float) ($hasDims ? $dw['w'] : 0), (float) ($hasDims ? $dw['h'] : 0), (float) ($dw['wt'] ?? 0));
            } catch (\Throwable $e) {
                $r = ['success' => false, 'message' => $e->getMessage()];
            }
            if ($r['success'] ?? false) {
                $sent = ($hasDims ? $dw['l'].' x '.$dw['w'].' x '.$dw['h'].' in' : 'no size').', '.($dw['wt'] !== null ? $dw['wt'].' lb' : 'no weight');
                DB::table(Amz1DataService::DIMWT_TABLE)->updateOrInsert(['sku' => $key], ['values_hash' => $hash, 'sent' => $sent, 'pushed_at' => now(), 'updated_at' => now(), 'created_at' => now()]);
                $this->dimWtSyncMemo[$key] = $hash;
                $note = trim((string) ($r['message'] ?? ''));
                $results[] = ['sku' => $sku, 'status' => 'pushed', 'message' => str_starts_with($note, 'Partly') ? $note : 'Amazon accepted '.$sent.' (package and item).'];
            } else {
                $results[] = ['sku' => $sku, 'status' => 'failed', 'message' => (string) ($r['message'] ?? 'Amazon rejected it.')];
            }
        }

        return response()->json(['success' => true, 'results' => $results]);
    }

    // ---- Categories are Amazon product types ----

    /** @var array<string, string>|null normalized seller SKU => product type (from the listings report) */
    private ?array $typeIndexMemo = null;

    /** @return array<string, string> */
    private function typeIndex(): array
    {
        if ($this->typeIndexMemo !== null) {
            return $this->typeIndexMemo;
        }
        $this->typeIndexMemo = [];
        if (Schema::hasTable('amazon_listings_raw') && Schema::hasColumn('amazon_listings_raw', 'product_type')) {
            $rows = DB::table('amazon_listings_raw')->whereNotNull('product_type')->where('product_type', '!=', '')
                ->whereNotNull('seller_sku')->select(['seller_sku', 'product_type'])->get();
            foreach ($rows as $row) {
                $type = strtoupper(trim((string) $row->product_type));
                $norm = AmazonDatasheet::normalizeSkuForLookup((string) $row->seller_sku);
                if ($norm !== '' && preg_match(Amz1DataService::TYPE_PATTERN, $type) === 1) {
                    $this->typeIndexMemo[$norm] = $type;
                }
            }
        }

        return $this->typeIndexMemo;
    }

    private function reportTypeFor(string $sku): string
    {
        $index = $this->typeIndex();
        foreach (AmazonListingCounts::skuLookupKeys($sku) as $lookup) {
            $norm = AmazonDatasheet::normalizeSkuForLookup($lookup);
            if ($norm !== '' && isset($index[$norm])) {
                return $index[$norm];
            }
        }

        return '';
    }

    /**
     * The category of a SKU is its Amazon product type: what a pull or Change Category saved comes first (the page
     * reads that itself), then the product type in the listings report. Categories come from Amazon only: a SKU
     * Amazon has not given a product type for yet stays under "No category" (Category Master is never used)
     * until Fetch categories or Pull reads it from Amazon.
     */
    protected function categoriesBySku(iterable $listing): array
    {
        $out = [];
        foreach ($listing as $item) {
            $sku = trim((string) ($item->sku ?? ''));
            $type = $this->reportTypeFor($sku);
            if ($type !== '') {
                $out[$this->skuKey($sku)] = $type;
            }
        }

        return $out;
    }

    /** The product type a stored category stands for ('' when it is not a product type). */
    private function typeFromCategory(string $category): string
    {
        $type = strtoupper(trim($category));

        return preg_match(Amz1DataService::TYPE_PATTERN, $type) === 1 ? $type : '';
    }

    /** @var array<string, list<string>> */
    private array $columnNamesMemo = [];

    /** @var array<string, true> product types whose fields were never loaded */
    private array $needTypes = [];

    /**
     * Every SKU of a product type shows the fields Amazon defines for it as columns, blank until its value is known.
     * Reads the stored lists only; a type without one is loaded by the page (load-attributes).
     */
    protected function withChannelColumns(array $specifics, string $category, ?array $live): array
    {
        $removed = $this->removedKeys($category);
        $specifics = $this->withoutRemoved($specifics, $removed);
        $type = $this->typeFromCategory($category);
        if ($type === '') {
            return $specifics;
        }
        if (! isset($this->columnNamesMemo[$type])) {
            $cached = Amz1DataService::cachedColumns($type);
            if ($cached['state'] === 'none') {
                $this->needTypes[$type] = true;
            }
            $this->columnNamesMemo[$type] = array_map(static fn ($c) => (string) $c['title'], $cached['columns']);
        }
        if ($this->columnNamesMemo[$type] === []) {
            return $specifics;
        }
        $have = [];
        foreach (array_keys($specifics) as $name) {
            $have[$this->aspectKey((string) $name)] = true;
        }
        foreach ($this->columnNamesMemo[$type] as $name) {
            $nameKey = $this->aspectKey($name);
            if (! isset($have[$nameKey]) && ! isset($removed[$nameKey])) {
                $specifics[$name] = '';
            }
        }

        return $specifics;
    }

    /** @var array<string, array<string, true>> category hash => keys of the columns deleted from that tab */
    private array $removedMemo = [];

    /**
     * The columns deleted from a product type tab. Amazon keeps defining them for the type, so without this list
     * the next load would bring them back.
     *
     * @return array<string, true>
     */
    private function removedKeys(string $category): array
    {
        $hash = $this->categoryHash($category);
        if (! isset($this->removedMemo[$hash])) {
            $this->removedMemo[$hash] = [];
            if (Schema::hasTable(Amz1DataService::REMOVED_TABLE)) {
                foreach (DB::table(Amz1DataService::REMOVED_TABLE)->where('category_hash', $hash)->pluck('name_key') as $key) {
                    $this->removedMemo[$hash][(string) $key] = true;
                }
            }
        }

        return $this->removedMemo[$hash];
    }

    /**
     * @param  array<string, mixed>  $specifics
     * @param  array<string, true>  $removed
     * @return array<string, mixed>
     */
    private function withoutRemoved(array $specifics, array $removed): array
    {
        if ($removed === []) {
            return $specifics;
        }
        foreach (array_keys($specifics) as $name) {
            if (isset($removed[$this->aspectKey((string) $name)])) {
                unset($specifics[$name]);
            }
        }

        return $specifics;
    }

    protected function rowsExtra(): array
    {
        return ['attr_pending' => array_keys($this->needTypes), 'extra_tabs' => $this->customTabs()];
    }

    /** @return list<string> product types of the tabs created by hand */
    private function customTabs(): array
    {
        try {
            if (! Schema::hasTable(Amz1DataService::TABS_TABLE)) {
                return [];
            }

            return DB::table(Amz1DataService::TABS_TABLE)->orderBy('product_type')->pluck('product_type')
                ->map(static fn ($t) => (string) $t)->values()->all();
        } catch (\Throwable) {
            return [];
        }
    }

    // ---- Title from Title Master, matching columns from eBay 1 Data ----

    /**
     * The Amazon title column is the title Amazon itself holds for each SKU (listings report item name, else the
     * datasheet title; Pull and Push keep both current). Title Master's Title 60 is no longer used here, so no
     * Title Master title replaces the real Amazon title.
     *
     * @return array<string, string>
     */
    protected function masterTitlesBySku(): array
    {
        return [];
    }

    /**
     * Keeps the local copies of Amazon's title in step with what Amazon has just returned or accepted, so the column
     * shows it at once (the listings report refreshes the same copies later with Amazon's own data).
     */
    private function rememberAmazonTitle(string $sku, string $title): void
    {
        $title = trim($title);
        if ($title === '') {
            return;
        }
        try {
            Amz1DataService::storeTitle($this->sellerSkuFor($sku), $sku, $title);
        } catch (\Throwable $e) {
            Log::info('AmzData: could not keep the Amazon title', ['sku' => $sku, 'error' => $e->getMessage()]);
        }
    }

    /** @var array<string, array<string, string>>|null SKU key => eBay 1 aspect key => value */
    private ?array $ebayValuesMemo = null;

    /**
     * The item specifics of every SKU as eBay 1 Data holds them, by aspect key (blank and "Does not apply" left out).
     *
     * @return array<string, array<string, string>>
     */
    private function ebayValuesBySku(): array
    {
        if ($this->ebayValuesMemo !== null) {
            return $this->ebayValuesMemo;
        }
        $this->ebayValuesMemo = [];
        if (! Schema::hasTable('ebay1_item_specifics')) {
            return $this->ebayValuesMemo;
        }
        foreach (DB::table('ebay1_item_specifics')->select(['sku', 'specifics'])->get() as $row) {
            $decoded = json_decode((string) $row->specifics, true);
            if (! is_array($decoded)) {
                continue;
            }
            $values = [];
            foreach ($decoded as $name => $value) {
                $name = (string) $name;
                $value = is_scalar($value) ? trim((string) $value) : '';
                if ($name === '' || str_starts_with($name, '__') || $this->isBlankValue($value)) {
                    continue;
                }
                // The value is kept under every key the name can be matched by (Brand = Brand Name, MPN = Part Number ...).
                foreach ($this->matchKeys($name) as $matchKey) {
                    if (! isset($values[$matchKey])) {
                        $values[$matchKey] = $value;
                    }
                }
            }
            if ($values !== []) {
                $this->ebayValuesMemo[$this->skuKey((string) $row->sku)] = $values;
            }
        }

        return $this->ebayValuesMemo;
    }

    private function isBlankValue(string $value): bool
    {
        return in_array(strtolower(trim($value)), ['', 'does not apply', 'not applicable', '—'], true);
    }

    /**
     * A blank Amazon cell takes the value eBay 1 Data has for the column of the same name. Only the columns the SKU
     * already has are filled (never a second column for the same field), and a value Amazon holds is kept.
     */
    protected function fillSpecificsFromElsewhere(array $specifics, string $skuKey, string $sku = '', string $category = ''): array
    {
        $specifics = $this->withFixedBrandAndOrigin($specifics);
        $ebay = $this->ebayValuesBySku()[$skuKey] ?? [];
        // eBay 1 Data always shows these for every SKU, whatever eBay holds: MPN and Model are the SKU, the maker is 5 Core.
        $fixed = $sku !== '' ? ['mpn' => $sku, 'model' => $sku, 'manufacturer' => '5 Core'] : [];
        if ($ebay === [] && $fixed === []) {
            return $specifics;
        }
        $filled = [];
        foreach ($specifics as $name => $value) {
            $name = (string) $name;
            if ($name === '' || str_starts_with($name, '__') || ! $this->isBlankValue(is_scalar($value) ? (string) $value : '')) {
                continue;
            }
            $keys = $this->matchKeys($name);
            // The first column of a field takes the value; a repeated spelling of it stays as it is.
            if ($keys === [] || isset($filled[$keys[0]])) {
                continue;
            }
            $found = null;
            foreach ($keys as $matchKey) {
                if (isset($ebay[$matchKey])) {
                    $found = $ebay[$matchKey];
                    break;
                }
            }
            if ($found === null) {
                foreach ($keys as $matchKey) {
                    if (isset($fixed[$matchKey])) {
                        $found = $fixed[$matchKey];
                        break;
                    }
                }
            }
            if ($found !== null) {
                $filled[$keys[0]] = true;
                $specifics[$name] = $found;
            }
        }

        return $specifics;
    }

    /**
     * Brand is always "5 Core" and Country of Origin is always "CN" on every SKU, whatever Amazon or an earlier edit held
     * (every spelling of the column: Brand, Brand Name, Country of Origin, Country/Region of Origin ...).
     *
     * @param  array<string, mixed>  $specifics
     * @return array<string, mixed>
     */
    private function withFixedBrandAndOrigin(array $specifics): array
    {
        foreach (array_keys($specifics) as $name) {
            $name = (string) $name;
            if ($name === '' || str_starts_with($name, '__')) {
                continue;
            }
            $own = $this->aspectKey($name);
            if (in_array($own, ['brand', 'brandname'], true)) {
                $specifics[$name] = '5 Core';
            } elseif (in_array($own, ['countryoforigin', 'countryregionoforigin', 'countryoforiginregion', 'countryofmanufacture', 'countryregionofmanufacture', 'countryofmanufacturer'], true)) {
                $specifics[$name] = 'CN';
            }
        }

        return $specifics;
    }

    /** Names the same field goes by on eBay and Amazon: the first of each group is the shared key. */
    private const FIELD_ALIASES = [
        'mpn' => ['manufacturerpartnumber', 'partnumber', 'mfrpartnumber', 'manufacturerpart', 'manufacturerpartno'],
        'model' => ['modelnumber', 'modelname', 'modelno'],
        'countryoforigin' => ['countryregionofmanufacture', 'countryofmanufacture', 'countryofmanufacturer', 'countryregionoforigin', 'madein'],
        'numberofitems' => ['numberinpack', 'itempackagequantity', 'unitcount', 'quantityinpack', 'packquantity', 'piececount'],
        'color' => ['colour', 'colorname', 'colorfamily'],
        'brand' => ['brandname'],
        'manufacturer' => ['manufacturername', 'maker'],
        'material' => ['materialtype', 'materialcomposition'],
        'itemweight' => ['weight', 'productweight'],
        'itemlength' => ['length', 'productlength'],
        'itemwidth' => ['width', 'productwidth'],
        'itemheight' => ['height', 'productheight'],
    ];

    /**
     * The keys a column name can be matched by, best first: its own key, the same without a leading "Item" or a
     * trailing "Name" / "Number", then the shared key of its alias group.
     *
     * @return list<string>
     */
    private function matchKeys(string $name): array
    {
        $own = $this->aspectKey($name);
        if ($own === '') {
            return [];
        }
        $keys = [$own];
        $bare = $own;
        if (strlen($bare) > 8 && str_starts_with($bare, 'item')) {
            $bare = substr($bare, 4);
            $keys[] = $bare;
        }
        foreach (['name', 'number'] as $suffix) {
            if (strlen($bare) > strlen($suffix) + 2 && str_ends_with($bare, $suffix)) {
                $keys[] = substr($bare, 0, -strlen($suffix));
            }
        }
        foreach ($keys as $candidate) {
            foreach (self::FIELD_ALIASES as $shared => $aliases) {
                if ($candidate === $shared || in_array($candidate, $aliases, true)) {
                    $keys[] = $shared;
                    break 2;
                }
            }
        }

        // Last resort: the same words in a different form ("Water resistant" = "Water Resistance Level").
        $words = preg_split('/[^a-z0-9]+/', strtolower($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $stems = [];
        foreach ($words as $word) {
            if (in_array($word, ['item', 'name', 'number', 'level', 'product', 'the', 'of', 'for', 'and', 'a', 'an'], true)) {
                continue;
            }
            $stems[substr($word, 0, 5)] = true;
        }
        if (count($stems) >= 2) {
            $stemList = array_keys($stems);
            sort($stemList);
            $keys[] = 'words:'.implode('+', $stemList);
        }

        return array_values(array_unique($keys));
    }

    /**
     * Every product type known here: the listings report, the SKUs already pulled, the types already loaded.
     *
     * @return list<string>
     */
    private function knownProductTypes(): array
    {
        $types = [];
        if (Schema::hasTable('amazon_listings_raw') && Schema::hasColumn('amazon_listings_raw', 'product_type')) {
            foreach (DB::table('amazon_listings_raw')->whereNotNull('product_type')->distinct()->pluck('product_type') as $type) {
                $type = strtoupper(trim((string) $type));
                if (preg_match(Amz1DataService::TYPE_PATTERN, $type) === 1) {
                    $types[$type] = true;
                }
            }
        }
        if (Schema::hasTable($this->t('item_specifics'))) {
            foreach (DB::table($this->t('item_specifics'))->whereNotNull('category_path')->distinct()->pluck('category_path') as $path) {
                $type = $this->typeFromCategory((string) $path);
                if ($type !== '') {
                    $types[$type] = true;
                }
            }
        }
        if (Schema::hasTable(Amz1DataService::TYPE_TABLE)) {
            foreach (DB::table(Amz1DataService::TYPE_TABLE)->pluck('product_type') as $type) {
                $types[strtoupper((string) $type)] = true;
            }
        }
        $list = array_keys($types);
        sort($list);

        return $list;
    }

    /**
     * POST /amz-data/load-attributes   { category_ids: [..] }   (product types)
     * Loads (and stores) the fields of up to 3 product types, so their columns show for every SKU.
     */
    public function loadAttributes(Request $request)
    {
        $data = $request->validate([
            'category_ids' => 'required|array|min:1|max:3',
            'category_ids.*' => 'required|string|max:120',
        ]);
        @set_time_limit(300);
        $api = app(AmazonSpApiService::class);
        if (! $api->isConfigured()) {
            return response()->json(['success' => false, 'message' => 'Amazon SP-API is not connected.'], 500);
        }
        $service = new Amz1DataService($api);
        $results = [];
        foreach ($data['category_ids'] as $id) {
            $id = strtoupper(trim((string) $id));
            try {
                $loaded = $service->loadDefinition($id);
                $results[] = [
                    'id' => $id,
                    'ok' => $loaded['ok'] && $loaded['columns'] !== [],
                    'columns' => count($loaded['columns']),
                    'message' => $loaded['ok'] ? ($loaded['columns'] === [] ? 'Amazon lists no simple item-specific fields for this product type.' : '') : $loaded['message'],
                ];
            } catch (\Throwable $e) {
                Log::warning('AmzData: load attributes failed', ['product_type' => $id, 'error' => $e->getMessage()]);
                $results[] = ['id' => $id, 'ok' => false, 'columns' => 0, 'message' => $e->getMessage()];
            }
        }
        Cache::forget($this->cacheKey('column_options'));

        return response()->json(['success' => true, 'results' => $results]);
    }

    /**
     * GET /amz-data/category-field-targets
     * Every product type known here, so the All fields button can fetch each one once.
     */
    public function categoryFieldTargets()
    {
        $categories = [];
        foreach ($this->knownProductTypes() as $type) {
            $categories[] = ['id' => $type, 'path' => $type];
        }

        return response()->json(['success' => true, 'categories' => $categories]);
    }

    // ---- Pull: product type and values exactly as Amazon holds them ----

    /** @var array<string, array{category_path: string, specifics: array<string, mixed>}>|null */
    private ?array $pulledMemo = null;

    protected function pulledSpecificsBySku(): array
    {
        return $this->pulledMemo ??= parent::pulledSpecificsBySku();
    }

    /**
     * POST /amz-data/pull   { skus: [..] }
     * Reads the product type and the values of each listed SKU. A value read from Amazon replaces what the app had for
     * that field; fields Amazon holds no value for keep what the app has, and edits not pushed yet are kept.
     */
    public function pullFromAmazon(Request $request)
    {
        $data = $request->validate([
            'skus' => 'required|array|min:1|max:8',
            'skus.*' => 'required|string|max:191',
        ]);
        if (! Schema::hasTable($this->t('item_specifics'))) {
            return response()->json(['success' => false, 'message' => 'The Amz Data tables could not be created.'], 500);
        }
        @set_time_limit(300);

        $api = app(AmazonSpApiService::class);
        if (! $api->isConfigured()) {
            return response()->json(['success' => false, 'message' => 'Amazon SP-API is not connected.'], 500);
        }
        $service = new Amz1DataService($api);
        $pending = $this->pendingSpecificsBySku();

        $results = [];
        foreach ($data['skus'] as $sku) {
            $sku = trim((string) $sku);
            $asin = $this->liveItemId($sku);
            if ($asin === '') {
                $results[] = ['sku' => $sku, 'status' => 'skipped', 'message' => 'Not listed on Amazon (no ASIN).'];

                continue;
            }
            try {
                $listing = $service->fetchListing($this->sellerSkuFor($sku));
                if ($listing === null) {
                    $results[] = ['sku' => $sku, 'status' => 'failed', 'message' => $service->lastError !== '' ? $service->lastError : 'Amazon did not return the listing.'];

                    continue;
                }
                $type = $listing['product_type'];
                if (preg_match(Amz1DataService::TYPE_PATTERN, $type) !== 1) {
                    $results[] = ['sku' => $sku, 'status' => 'failed', 'message' => 'Amazon returned no product type for this listing.'];

                    continue;
                }
                $this->rememberAmazonTitle($sku, (string) ($listing['title'] ?? ''));
                $columns = $service->columnsFor($type);
                // The browse category (shopper breadcrumb) is read together with the product type; a failure here is not a pull failure.
                try {
                    Amz1DataService::storeBrowseCategories([$this->skuKey($sku) => $asin], $service->browseCategories([$asin]));
                    $this->browseMemo = null;
                } catch (\Throwable $e) {
                    Log::info('AmzData: browse category not read', ['sku' => $sku, 'error' => $e->getMessage()]);
                }
                $filled = $this->storePulled($sku, $asin, $type, $columns, $listing['attributes'], $service, $pending[$this->skuKey($sku)] ?? []);
                $note = $columns === [] ? ' No fields could be loaded for this product type'.($service->lastError !== '' ? ': '.$service->lastError : '.') : '';
                $results[] = [
                    'sku' => $sku,
                    'status' => 'pulled',
                    'message' => $type.': '.$filled.' value'.($filled === 1 ? '' : 's').' read.'.$note,
                    'category' => $type,
                    'properties' => $filled,
                ];
            } catch (\Throwable $e) {
                Log::warning('AmzData: pull failed', ['sku' => $sku, 'error' => $e->getMessage()]);
                $results[] = ['sku' => $sku, 'status' => 'failed', 'message' => $e->getMessage()];
            }
        }
        $this->pulledMemo = null;
        Cache::forget($this->cacheKey('column_options'));

        return response()->json(['success' => true, 'results' => $results]);
    }

    /**
     * @param  list<array<string, mixed>>  $columns
     * @param  array<string, mixed>  $attributes
     * @param  array<string, string>  $pending  aspect key => name of the cells edited here and not pushed yet
     * @return int How many values were read from Amazon
     */
    private function storePulled(string $sku, string $asin, string $type, array $columns, array $attributes, Amz1DataService $service, array $pending): int
    {
        $stored = $this->storedSpecifics($sku);
        $filled = 0;
        foreach ($columns as $column) {
            $title = (string) $column['title'];
            $aspect = $this->aspectKey($title);
            if (isset($pending[$aspect])) {
                continue;
            }
            $text = $service->attributeText($attributes, $column);
            if ($text === '') {
                continue;
            }
            $target = $title;
            foreach (array_keys($stored) as $existing) {
                if ($this->aspectKey((string) $existing) === $aspect) {
                    $target = (string) $existing;
                    break;
                }
            }
            $stored[$target] = $text;
            $filled++;
        }

        $key = $this->skuKey($sku);
        $payload = [
            'item_id' => $asin,
            'category_path' => $type,
            'specifics' => json_encode($stored, JSON_UNESCAPED_UNICODE),
            'pulled_at' => now(),
            'updated_at' => now(),
        ];
        if (DB::table($this->t('item_specifics'))->where('sku', $key)->exists()) {
            DB::table($this->t('item_specifics'))->where('sku', $key)->update($payload);
        } else {
            DB::table($this->t('item_specifics'))->insert($payload + ['sku' => $key, 'created_at' => now()]);
        }

        return $filled;
    }

    // ---- Push: title as the app already pushes it; item specifics only for ticked rows ----

    /**
     * POST /amz-data/push
     * Title: the Amazon title update the app already uses. Item specifics are sent only when the page asks for it
     * ("specifics": true, set for ticked rows), never by Auto Push, and only for fields of the SKU's product type.
     */
    public function pushSpecifics(Request $request)
    {
        $validated = $request->validate([
            'items' => 'required|array|min:1|max:10',
            'items.*.sku' => 'required|string|max:191',
            'items.*.item_id' => 'nullable|string|max:64',
            'items.*.specifics' => 'nullable|array|max:300',
            'items.*.title' => 'nullable|string|max:200',
            'items.*.price' => 'nullable|numeric',
            'specifics' => 'nullable|boolean',
            'auto' => 'nullable|boolean',
        ]);
        @set_time_limit(300);

        // Same rule as the eBay pages: every filled column of the pushed rows goes out (Auto Push stays title / price only).
        $sendSpecifics = ! $request->boolean('auto');
        $api = app(AmazonSpApiService::class);
        if (! $api->isConfigured()) {
            return response()->json(['success' => false, 'message' => 'Amazon SP-API is not connected.'], 500);
        }
        $service = new Amz1DataService($api);
        $results = [];

        foreach ($validated['items'] as $entry) {
            $sku = trim((string) $entry['sku']);
            if ($this->liveItemId($sku) === '') {
                $results[] = ['sku' => $sku, 'status' => 'skipped', 'message' => 'Not listed on Amazon.'];

                continue;
            }

            $edits = [];
            if ($sendSpecifics) {
                foreach ((array) ($entry['specifics'] ?? []) as $name => $value) {
                    $name = trim((string) $name);
                    $value = is_scalar($value) ? trim((string) $value) : '';
                    // The UPC column shows the CP Master code; it is not an item-specific field sent to Amazon.
                    if ($name !== '' && $value !== '' && ! str_starts_with($name, '__') && $this->aspectKey($name) !== 'upc') {
                        $edits[$name] = $value;
                    }
                }
            }
            $title = trim((string) ($entry['title'] ?? ''));
            if ($edits === [] && $title === '') {
                $results[] = ['sku' => $sku, 'status' => 'skipped', 'message' => $sendSpecifics
                    ? 'No values to send.'
                    : 'No title to send. Item specifics are sent only for ticked rows.'];

                continue;
            }

            $messages = [];
            $failed = false;

            if ($title !== '') {
                try {
                    $r = $api->updateTitle($sku, $title);
                } catch (\Throwable $e) {
                    $r = ['success' => false, 'message' => $e->getMessage()];
                }
                if ($r['success'] ?? false) {
                    $this->clearPendingTitle($sku);
                    $this->rememberAmazonTitle($sku, $title);
                    $messages[] = 'Amazon title updated.';
                } else {
                    $failed = true;
                    $messages[] = 'Title: '.(string) ($r['message'] ?? 'Amazon rejected it.');
                }
            }

            if ($edits !== []) {
                $type = $this->typeFromCategory((string) ($this->pulledSpecificsBySku()[$this->skuKey($sku)]['category_path'] ?? ''));
                if ($type === '') {
                    $type = $this->reportTypeFor($sku);
                }
                if ($type === '') {
                    $failed = true;
                    $messages[] = 'Item specifics: pull this SKU first, so its Amazon product type is known.';
                } else {
                    try {
                        $byTitle = [];
                        foreach ($service->columnsFor($type) as $column) {
                            $byTitle[$this->aspectKey((string) $column['title'])] = $column;
                        }
                        $changes = [];
                        $unknown = [];
                        foreach ($edits as $name => $value) {
                            $column = $byTitle[$this->aspectKey($name)] ?? null;
                            if ($column === null) {
                                $unknown[] = $name;

                                continue;
                            }
                            $changes[(string) $column['key']] = ['column' => $column, 'value' => $value];
                        }
                        if ($changes === []) {
                            $failed = true;
                            $messages[] = 'Item specifics: none of these columns is an Amazon field of '.$type.($unknown !== [] ? ' ('.implode(', ', array_slice($unknown, 0, 5)).')' : '').'.';
                        } else {
                            $r = $service->patchAttributes($this->sellerSkuFor($sku), $type, $changes);
                            if ($r['applied'] !== []) {
                                $this->clearPendingSpecifics($sku, $r['applied']);
                                $this->storeApplied($sku, $edits, $r['applied']);
                            }
                            if ($r['rejected'] !== [] || ! $r['success']) {
                                $failed = true;
                            }
                            $messages[] = 'Item specifics: '.$r['message'];
                            if ($unknown !== []) {
                                $messages[] = 'Not Amazon fields of '.$type.': '.implode(', ', array_slice($unknown, 0, 5)).'.';
                            }
                        }
                    } catch (\Throwable $e) {
                        Log::warning('AmzData: item specifics push failed', ['sku' => $sku, 'error' => $e->getMessage()]);
                        $failed = true;
                        $messages[] = 'Item specifics: '.$e->getMessage();
                    }
                }
            }

            $results[] = ['sku' => $sku, 'status' => $failed ? 'failed' : 'pushed', 'message' => trim(implode(' ', $messages))];
        }

        return response()->json(['success' => true, 'results' => $results]);
    }

    /**
     * @param  array<string, string>  $edits
     * @param  list<string>  $applied
     */
    private function storeApplied(string $sku, array $edits, array $applied): void
    {
        $decoded = $this->storedSpecifics($sku);
        foreach ($applied as $name) {
            $target = $name;
            foreach (array_keys($decoded) as $existing) {
                if ($this->aspectKey((string) $existing) === $this->aspectKey($name)) {
                    $target = (string) $existing;
                    break;
                }
            }
            foreach ($edits as $editName => $value) {
                if ($this->aspectKey((string) $editName) === $this->aspectKey($name)) {
                    $decoded[$target] = $value;
                }
            }
        }
        $this->writeSpecifics($sku, $decoded);
    }

    /** @return array<string, mixed> */
    private function storedSpecifics(string $sku): array
    {
        $row = DB::table($this->t('item_specifics'))->where('sku', $this->skuKey($sku))->first();
        $decoded = $row ? json_decode((string) $row->specifics, true) : [];

        return is_array($decoded) ? $decoded : [];
    }

    /** @param array<string, mixed> $decoded */
    private function writeSpecifics(string $sku, array $decoded): void
    {
        $payload = ['specifics' => json_encode($decoded, JSON_UNESCAPED_UNICODE), 'updated_at' => now()];
        $key = $this->skuKey($sku);
        if (DB::table($this->t('item_specifics'))->where('sku', $key)->exists()) {
            DB::table($this->t('item_specifics'))->where('sku', $key)->update($payload);
        } else {
            DB::table($this->t('item_specifics'))->insert($payload + ['sku' => $key, 'created_at' => now()]);
        }
    }

    /** The price is not edited here: it follows the Amazon pricing pages. */
    protected function saveEbayPrices(array $skus, string $value)
    {
        return response()->json([
            'success' => false,
            'message' => 'The Amazon price is not changed on this page. Use the Amazon pricing pages.',
        ], 422);
    }

    // ---- Delete column: app only (Amazon holds the list of fields of a product type) ----

    /**
     * POST /amz-data/delete-specific
     * Removes the column from the open product type tab and from the stored copy of each SKU. Nothing is deleted on
     * Amazon: the fields of a product type belong to Amazon. A later pull brings the type's own fields back.
     */
    public function deleteSpecific(Request $request)
    {
        $validated = $request->validate([
            'name' => 'nullable|string|max:191',
            'names' => 'nullable|array|max:500',
            'names.*' => 'required|string|max:191',
            'category' => 'nullable|string|max:500',
            'items' => 'nullable|array|max:20',
            'items.*.sku' => 'required|string|max:191',
            'items.*.item_id' => 'nullable|string|max:64',
        ]);
        if (! Schema::hasTable($this->t('item_specifics'))) {
            return response()->json(['success' => false, 'message' => 'The Amz Data tables could not be created.'], 500);
        }

        $names = [];
        foreach (array_merge((array) ($validated['names'] ?? []), isset($validated['name']) ? [$validated['name']] : []) as $candidate) {
            $candidate = trim((string) $candidate);
            if ($candidate !== '' && $this->aspectKey($candidate) !== '') {
                $names[$this->aspectKey($candidate)] = $candidate;
            }
        }
        if ($names === []) {
            return response()->json(['success' => false, 'message' => 'Choose a column.'], 422);
        }
        $wantedKeys = array_keys($names);

        if (array_key_exists('category', $validated) && Schema::hasTable($this->t('extra_columns'))) {
            $hash = $this->categoryHash((string) $validated['category']);
            DB::table($this->t('extra_columns'))->where('category_hash', $hash)->whereIn('name_key', $wantedKeys)->delete();
            if (Schema::hasTable($this->t('column_sources'))) {
                DB::table($this->t('column_sources'))->where('category_hash', $hash)->whereIn('column_key', $wantedKeys)->delete();
            }
            Cache::forget($this->cacheKey('column_options'));
        }

        // Remember the deletion for the tab: Amazon still defines the field for the product type, and every SKU of the
        // tab (not only the ones sent here) must stop showing it.
        if (array_key_exists('category', $validated) && Schema::hasTable(Amz1DataService::REMOVED_TABLE)) {
            $category = trim((string) $validated['category']);
            $hash = $this->categoryHash($category);
            foreach ($names as $nameKey => $name) {
                $exists = DB::table(Amz1DataService::REMOVED_TABLE)->where('category_hash', $hash)->where('name_key', $nameKey)->exists();
                if (! $exists) {
                    DB::table(Amz1DataService::REMOVED_TABLE)->insert([
                        'category_hash' => $hash,
                        'category' => mb_substr($category, 0, 500),
                        'name' => $name,
                        'name_key' => $nameKey,
                        'removed_by' => $request->user()?->id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
            unset($this->removedMemo[$hash]);
        }

        $results = [];
        foreach ((array) ($validated['items'] ?? []) as $entry) {
            $sku = trim((string) $entry['sku']);
            $key = $this->skuKey($sku);
            if (Schema::hasTable($this->t('pending_specifics'))) {
                DB::table($this->t('pending_specifics'))->where('sku', $key)->whereIn('name_key', $wantedKeys)->delete();
            }
            $decoded = $this->storedSpecifics($sku);
            $changed = false;
            foreach (array_keys($decoded) as $storedName) {
                if (in_array($this->aspectKey((string) $storedName), $wantedKeys, true)) {
                    unset($decoded[$storedName]);
                    $changed = true;
                }
            }
            if ($changed) {
                $this->writeSpecifics($sku, $decoded);
            }
            $results[] = ['sku' => $sku, 'status' => 'app_only', 'message' => 'Removed in the app. Amazon is not changed.'];
        }

        return response()->json(['success' => true, 'results' => $results]);
    }

    // ---- Add column: one column on the product type tab, matched with the fields Amazon defines for the type ----

    /**
     * POST /amz-data/add-column
     * Reads the product type's current field list from Amazon first, so the new column is matched with a real Amazon
     * field: a name that is an Amazon field is added once under Amazon's own title (and is sent to Amazon by Push),
     * a name Amazon does not define is added as an app column only, and the answer says so. A column deleted from
     * the tab before comes back when it is added again.
     */
    public function addColumn(Request $request)
    {
        $category = trim((string) $request->input('category', ''));
        $requested = array_merge((array) $request->input('names', []), $request->filled('name') ? [(string) $request->input('name')] : []);

        $type = $this->typeFromCategory($category);
        $fields = [];
        $synced = false;
        if ($type !== '') {
            $columns = [];
            try {
                $api = app(AmazonSpApiService::class);
                if ($api->isConfigured()) {
                    $loaded = (new Amz1DataService($api))->loadDefinition($type);
                    if ($loaded['ok'] && $loaded['columns'] !== []) {
                        $columns = $loaded['columns'];
                        $synced = true;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('AmzData: could not refresh the product type for add-column', ['type' => $type, 'error' => $e->getMessage()]);
            }
            if ($columns === []) {
                $columns = Amz1DataService::cachedColumns($type)['columns'];
            }
            foreach ($columns as $column) {
                $fields[$this->aspectKey((string) $column['title'])] = (string) $column['title'];
                $fields[$this->aspectKey((string) ($column['key'] ?? ''))] ??= (string) $column['title'];
            }
            unset($fields['']);
        }

        $names = [];
        $report = [];
        foreach ($requested as $candidate) {
            $candidate = trim(preg_replace('/\s+/u', ' ', (string) $candidate) ?? '');
            $candidateKey = $this->aspectKey($candidate);
            if ($candidate === '' || $candidateKey === '') {
                continue;
            }
            $title = $fields[$candidateKey] ?? null;
            $final = $title ?? $candidate;
            $names[$this->aspectKey($final)] = $final;
            $report[$this->aspectKey($final)] = ['name' => $final, 'amazon_field' => $title !== null];
        }

        // A column deleted from this tab earlier is wanted again.
        if ($names !== [] && Schema::hasTable(Amz1DataService::REMOVED_TABLE)) {
            $hash = $this->categoryHash($category);
            DB::table(Amz1DataService::REMOVED_TABLE)->where('category_hash', $hash)->whereIn('name_key', array_keys($names))->delete();
            unset($this->removedMemo[$hash]);
        }

        $request->merge(['names' => array_values($names), 'name' => null]);
        $response = parent::addColumn($request);
        $payload = $response->getData(true);
        if (! ($payload['success'] ?? false)) {
            return $response;
        }

        $report = array_values($report);
        $plain = array_values(array_filter($report, static fn ($r) => ! $r['amazon_field']));
        $message = '';
        if ($type === '') {
            $message = 'Added in the app. This tab has no Amazon product type, so nothing can be matched with Amazon.';
        } elseif ($plain !== []) {
            $message = '"'.implode('", "', array_column($plain, 'name')).'" '.(count($plain) === 1 ? 'is' : 'are').' not an Amazon field of '.$type.': added in the app only, Amazon will not accept '.(count($plain) === 1 ? 'it' : 'them').' on Push.';
        } elseif ($synced) {
            $message = 'Matched with the Amazon fields of '.$type.'.';
        }

        return response()->json($payload + ['amazon' => $report, 'synced' => $synced, 'message' => $message]);
    }

    // ---- Change category: an Amazon product type, changed in the app ----

    /**
     * Product types for a shopper-facing category name that Amazon's own product type list does not contain
     * (Seller Central shows "Product type: X" under a browse path such as ... > Sheet Music Stands).
     * Words are matched in singular form, so "Sheet Music Stands" finds "sheet music stand".
     */
    private const BROWSE_HINTS = [
        'sheet music stand' => [
            'type' => 'INSTRUMENT_PARTS_AND_ACCESSORIES',
            'path' => 'Musical Instruments > Instrument Accessories > General Accessories > Sheet Music Stands',
        ],
    ];

    private function singularWord(string $word): string
    {
        return strlen($word) > 3 && str_ends_with($word, 's') && ! str_ends_with($word, 'ss') ? substr($word, 0, -1) : $word;
    }

    /**
     * GET /amz-data/ebay-categories?q=   (the route name is shared with the eBay pages)
     * Product types matching what is typed, best first:
     *  1. the product type of SKUs whose Amazon browse category (shopper breadcrumb) has those words, and the known hints,
     *  2. Amazon's own suggestion for that item name,
     *  3. Amazon's full product type list (name and display name),
     *  4. the product types already used here,
     *  5. Amazon's keyword search.
     */
    public function ebayCategories(Request $request)
    {
        @set_time_limit(120);
        $q = trim((string) $request->query('q', ''));
        $words = array_values(array_filter(preg_split('/[\s_]+/', mb_strtolower($q === '__none__' ? '' : $q)) ?: []));
        $stems = array_values(array_unique(array_map(fn ($w) => $this->singularWord($w), $words)));
        $matches = function (string $hay) use ($stems): bool {
            $hay = mb_strtolower(str_replace('_', ' ', $hay));
            foreach ($stems as $stem) {
                if (! str_contains($hay, $stem)) {
                    return false;
                }
            }

            return true;
        };

        /** @var array<string, array{id: string, path: string, rank: int}> $found */
        $found = [];
        $add = function (string $type, string $path, int $rank) use (&$found): void {
            $type = strtoupper(trim($type));
            if (preg_match(Amz1DataService::TYPE_PATTERN, $type) !== 1) {
                return;
            }
            if (! isset($found[$type]) || $rank < $found[$type]['rank']) {
                $found[$type] = ['id' => $type, 'path' => $path !== '' ? $path : $type, 'rank' => $rank];
            }
        };

        $note = '';
        if ($stems !== []) {
            // 1. Browse category words -> the product type of the SKUs that sit in that category.
            $phrase = implode(' ', $stems);
            foreach (self::BROWSE_HINTS as $hint => $info) {
                if (str_contains($phrase, $hint) || (count($stems) >= 2 && str_contains($hint, $phrase))) {
                    $add($info['type'], $info['type'].' - '.$info['path'], 0);
                }
            }
            try {
                if (Schema::hasTable(Amz1DataService::BROWSE_TABLE) && Schema::hasTable('amazon_listings_raw')) {
                    $browse = DB::table(Amz1DataService::BROWSE_TABLE)
                        ->where(function ($w) use ($stems) {
                            foreach ($stems as $stem) {
                                $w->where('path', 'like', '%'.$stem.'%');
                            }
                        })
                        ->select(['sku', 'path'])->limit(400)->get();
                    if ($browse->isNotEmpty()) {
                        $pathBySku = [];
                        foreach ($browse as $row) {
                            $pathBySku[strtoupper(trim((string) $row->sku))] = (string) $row->path;
                        }
                        $typeBySku = DB::table('amazon_listings_raw')
                            ->whereIn('seller_sku', array_keys($pathBySku))
                            ->whereNotNull('product_type')->where('product_type', '!=', '')
                            ->pluck('product_type', 'seller_sku');
                        $count = [];
                        foreach ($typeBySku as $sku => $type) {
                            $key = strtoupper(trim((string) $type)).'|'.($pathBySku[strtoupper(trim((string) $sku))] ?? '');
                            $count[$key] = ($count[$key] ?? 0) + 1;
                        }
                        arsort($count);
                        foreach ($count as $key => $n) {
                            [$type, $path] = explode('|', $key, 2);
                            $add($type, $type.' - '.$path.' ('.$n.' SKU'.($n === 1 ? '' : 's').')', 0);
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::debug('Amz Data: browse category lookup skipped', ['error' => $e->getMessage()]);
            }

            // 2. 3. 5. Amazon.
            try {
                $api = app(AmazonSpApiService::class);
                if ($api->isConfigured()) {
                    $byName = $api->searchProductTypes('', $q);
                    foreach ((array) ($byName['categories'] ?? []) as $row) {
                        $add((string) ($row['id'] ?? ''), (string) ($row['path'] ?? ''), 1);
                    }
                    foreach ($api->allProductTypes() as $row) {
                        $label = $row['display'] !== '' && strcasecmp($row['display'], $row['name']) !== 0 ? $row['display'].' ('.$row['name'].')' : $row['name'];
                        if ($matches($row['name'].' '.$row['display'])) {
                            $add($row['name'], $label, 2);
                        }
                    }
                }
            } catch (\Throwable $e) {
                $note = $e->getMessage();
            }
        }

        // 4. The product types already used here.
        foreach ($this->knownProductTypes() as $type) {
            if ($stems === [] || $matches($type)) {
                $add($type, $type, 3);
            }
        }

        if ($stems !== []) {
            try {
                $api = app(AmazonSpApiService::class);
                if ($api->isConfigured()) {
                    $search = $api->searchProductTypes(implode(' ', $stems));
                    foreach ((array) ($search['categories'] ?? []) as $row) {
                        $add((string) ($row['id'] ?? ''), (string) ($row['path'] ?? ''), 4);
                    }
                    if (($search['success'] ?? true) === false && $found === []) {
                        $note = (string) ($search['message'] ?? $note);
                    }
                }
            } catch (\Throwable $e) {
                $note = $note !== '' ? $note : $e->getMessage();
            }

            // A product type code typed in full is offered as it is; Amazon checks it before any change is applied.
            $typed = strtoupper(preg_replace('/[\s]+/', '_', trim($q)) ?? '');
            if ($typed !== '' && preg_match(Amz1DataService::TYPE_PATTERN, $typed) === 1 && ! isset($found[$typed]) && str_contains($q, '_')) {
                $add($typed, $typed.' (as typed)', 5);
            }
        }

        $results = array_values($found);
        usort($results, static fn ($a, $b) => ($a['rank'] <=> $b['rank']) ?: strcasecmp($a['path'], $b['path']));
        $total = count($results);

        return response()->json([
            'success' => true,
            'results' => array_map(static fn ($r) => ['id' => $r['id'], 'path' => $r['path']], array_slice($results, 0, 200)),
            'total' => $total,
            'fetched_at' => '',
            'note' => $note,
        ]);
    }
    /**
     * POST /amz-data/fetch-titles   { skus: [..up to 100] }
     * Reads the title Amazon shows for the live listing (ASIN) of each SKU, 20 ASINs per Amazon call, and keeps it for the
     * "Amazon title" column. Read only: nothing is changed on Amazon.
     */
    public function fetchTitles(Request $request)
    {
        $data = $request->validate([
            'skus' => 'required|array|min:1|max:100',
            'skus.*' => 'required|string|max:191',
        ]);
        @set_time_limit(300);
        $api = app(AmazonSpApiService::class);
        if (! $api->isConfigured()) {
            return response()->json(['success' => false, 'message' => 'Amazon SP-API is not connected.'], 500);
        }

        $byAsin = [];
        $noListing = [];
        foreach (array_values(array_unique(array_map('trim', $data['skus']))) as $sku) {
            $asin = $this->liveItemId($sku);
            if ($asin === '') {
                $noListing[] = $sku;

                continue;
            }
            $byAsin[$asin][] = $sku;
        }

        $service = new Amz1DataService($api);
        $titles = $byAsin === [] ? [] : $service->catalogTitles(array_keys($byAsin));
        $fetched = 0;
        $notFound = [];
        foreach ($byAsin as $asin => $skus) {
            $title = $titles[$asin] ?? '';
            foreach ($skus as $sku) {
                if ($title === '') {
                    $notFound[] = $sku;

                    continue;
                }
                $this->rememberAmazonTitle($sku, $title);
                $fetched++;
            }
        }

        return response()->json([
            'success' => true,
            'fetched' => $fetched,
            'no_listing' => $noListing,
            'not_found' => $notFound,
            'message' => $service->lastError,
        ]);
    }

    /**
     * POST /amz-data/create-tab   { product_type, token? }
     * Creates the tab of an Amazon product type picked from Amazon's own list, loads the fields Amazon defines for it
     * (the tab's columns), then reads the seller's live Amazon listings and puts every SKU Amazon holds under that
     * product type (and that exists in this app) into the tab. The listings are read in steps: each answer carries the
     * token of the next step, and the page keeps calling until it is empty. Read only on Amazon: no listing is changed.
     */
    public function createTab(Request $request)
    {
        $data = $request->validate(['product_type' => 'required|string|max:120', 'token' => 'nullable|string|max:4000']);
        $type = strtoupper((string) preg_replace('/\s+/', '_', trim((string) $data['product_type'])));
        if (preg_match(Amz1DataService::TYPE_PATTERN, $type) !== 1) {
            return response()->json(['success' => false, 'message' => '"'.$data['product_type'].'" is not an Amazon product type.'], 422);
        }
        if (! Schema::hasTable($this->t('item_specifics')) || ! Schema::hasTable(Amz1DataService::TABS_TABLE)) {
            return response()->json(['success' => false, 'message' => 'The Amz Data tables could not be created.'], 500);
        }
        $api = app(AmazonSpApiService::class);
        if (! $api->isConfigured()) {
            return response()->json(['success' => false, 'message' => 'Amazon SP-API is not connected.'], 500);
        }
        ignore_user_abort(true);
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');
        $service = new Amz1DataService($api);
        $token = trim((string) ($data['token'] ?? ''));
        $first = $token === '';
        $now = now();

        $columns = null;
        $amazonSkus = [];
        $scanned = 0;
        $next = '';
        $source = 'Amazon live listings';
        if ($first) {
            // The fields of the product type (this also proves Amazon knows the type).
            $definition = $service->loadDefinition($type);
            if (! $definition['ok']) {
                return response()->json([
                    'success' => false,
                    'message' => 'Amazon could not load the product type '.$type.': '.($definition['message'] ?: 'unknown error'),
                ], 422);
            }
            $columns = count($definition['columns']);
            DB::table(Amz1DataService::TABS_TABLE)->updateOrInsert(
                ['product_type' => $type],
                ['created_by' => $request->user()?->id, 'skus_found' => 0, 'fetched_at' => $now, 'updated_at' => $now, 'created_at' => $now]
            );
            $this->pulledMemo = null;
            Cache::forget($this->cacheKey('column_options'));
        }

        $live = $service->listingsOfProductType($type, $first ? null : $token);
        if ($live['ok']) {
            foreach ($live['items'] as $item) {
                $amazonSkus[$item['sku']] = $item['asin'];
            }
            $scanned = $live['scanned'];
            $next = $live['next'];
        } elseif ($first && Schema::hasTable('amazon_listings_raw') && Schema::hasColumn('amazon_listings_raw', 'product_type')) {
            // Amazon's live search did not answer: the listings report copy still tells which SKUs sit in this type.
            $source = 'listings report ('.($live['message'] !== '' ? $live['message'] : 'live search unavailable').')';
            foreach (DB::table('amazon_listings_raw')->whereRaw('UPPER(TRIM(product_type)) = ?', [$type])->whereNotNull('seller_sku')->pluck('seller_sku') as $sellerSku) {
                $sellerSku = trim((string) $sellerSku);
                if ($sellerSku !== '') {
                    $amazonSkus[$sellerSku] = '';
                }
            }
        } else {
            return response()->json([
                'success' => false,
                'message' => 'Amazon could not list the SKUs: '.($live['message'] !== '' ? $live['message'] : 'unknown error').' The tab '.$type.' is created; press Create tab again to retry.',
                'product_type' => $type,
            ], 502);
        }

        // Amazon seller SKU -> the SKU of this app.
        $byKey = [];
        foreach (ListingCountsEngine::productSkus() as $masterSku) {
            $masterSku = trim((string) $masterSku);
            if ($masterSku === '' || stripos($masterSku, 'PARENT') !== false || AmazonListingCounts::skuLooksLikeFba($masterSku)) {
                continue;
            }
            foreach (AmazonListingCounts::skuLookupKeys($masterSku) as $lookup) {
                $norm = AmazonDatasheet::normalizeSkuForLookup($lookup);
                if ($norm !== '' && ! isset($byKey[$norm])) {
                    $byKey[$norm] = $masterSku;
                }
            }
        }
        $mine = [];
        $notInApp = 0;
        foreach (array_keys($amazonSkus) as $sellerSku) {
            $match = null;
            foreach (AmazonListingCounts::skuLookupKeys((string) $sellerSku) as $lookup) {
                $norm = AmazonDatasheet::normalizeSkuForLookup($lookup);
                if ($norm !== '' && isset($byKey[$norm])) {
                    $match = $byKey[$norm];
                    break;
                }
            }
            if ($match === null) {
                $notInApp++;

                continue;
            }
            $mine[$this->skuKey($match)] = true;
        }

        // Put them in the tab (the tab is the stored product type of the SKU, as Pull and Change Category store it).
        $moved = 0;
        $already = 0;
        DB::transaction(function () use ($mine, $type, $now, &$moved, &$already) {
            foreach (array_chunk(array_keys($mine), 500) as $chunk) {
                $have = [];
                foreach (DB::table($this->t('item_specifics'))->whereIn('sku', $chunk)->get(['sku', 'category_path']) as $stored) {
                    $have[$this->skuKey((string) $stored->sku)] = strtoupper(trim((string) $stored->category_path));
                }
                $changing = [];
                foreach ($chunk as $key) {
                    if (($have[$key] ?? null) === $type) {
                        $already++;
                    } else {
                        $changing[] = $key;
                        $moved++;
                    }
                }
                if ($changing === []) {
                    continue;
                }
                DB::table($this->t('item_specifics'))->whereIn('sku', $changing)->update(['category_path' => $type, 'updated_at' => $now]);
                $missing = array_values(array_filter($changing, static fn ($key) => ! isset($have[$key])));
                foreach (array_chunk($missing, 200) as $part) {
                    DB::table($this->t('item_specifics'))->insert(array_map(static fn ($key) => [
                        'sku' => $key,
                        'category_path' => $type,
                        'specifics' => json_encode((object) []),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ], $part));
                }
                // Edits waiting for Auto Push belonged to the old product type.
                if (Schema::hasTable($this->t('pending_specifics'))) {
                    $moving = array_values(array_filter($changing, static fn ($key) => ($have[$key] ?? '') !== ''));
                    if ($moving !== []) {
                        DB::table($this->t('pending_specifics'))->whereIn('sku', $moving)->delete();
                    }
                }
            }
        });
        DB::table(Amz1DataService::TABS_TABLE)->where('product_type', $type)->update([
            'skus_found' => DB::raw('skus_found + '.count($mine)),
            'fetched_at' => $now,
            'updated_at' => $now,
        ]);
        $this->pulledMemo = null;

        Log::info('AmzData: product type tab step', [
            'user' => $request->user()?->email, 'product_type' => $type, 'first' => $first, 'source' => $source,
            'scanned' => $scanned, 'in_app' => count($mine), 'moved' => $moved, 'more' => $next !== '',
        ]);

        return response()->json([
            'success' => true,
            'product_type' => $type,
            'columns' => $columns,
            'source' => $source,
            'scanned' => $scanned,
            'in_app' => count($mine),
            'moved' => $moved,
            'already' => $already,
            'not_in_app' => $notInApp,
            'next' => $next,
        ]);
    }

    /**
     * POST /amz-data/remove-tab   { product_type }
     * Removes a tab created by hand. SKUs keep their product type: a tab with SKUs in it stays, only an empty one goes away.
     */
    public function removeTab(Request $request)
    {
        $data = $request->validate(['product_type' => 'required|string|max:120']);
        $type = strtoupper(trim((string) $data['product_type']));
        if (Schema::hasTable(Amz1DataService::TABS_TABLE)) {
            DB::table(Amz1DataService::TABS_TABLE)->where('product_type', $type)->delete();
        }

        return response()->json(['success' => true]);
    }

    /**
     * POST /amz-data/change-product-type   { sku, product_type, apply }
     * Changes the product type of ONE live Amazon listing. Without apply, Amazon only checks the change (nothing is
     * changed). With apply, the change is sent only after that same check found no error. The app's copy follows
     * once Amazon accepted it.
     */
    public function changeProductType(Request $request)
    {
        $data = $request->validate([
            'sku' => 'required|string|max:191',
            'product_type' => 'required|string|max:120',
            'apply' => 'nullable|boolean',
        ]);
        $sku = trim((string) $data['sku']);
        $type = strtoupper(trim((string) $data['product_type']));
        $apply = (bool) ($data['apply'] ?? false);

        if ($this->liveItemId($sku) === '') {
            return response()->json(['success' => false, 'message' => 'This SKU has no live Amazon listing.', 'issues' => []], 422);
        }
        $api = app(AmazonSpApiService::class);
        if (! $api->isConfigured()) {
            return response()->json(['success' => false, 'message' => 'Amazon SP-API is not connected.', 'issues' => []], 500);
        }

        $service = new Amz1DataService($api);
        @set_time_limit(180);
        $result = $service->changeProductType($this->sellerSkuFor($sku), $type, $apply);

        if ($result['applied']) {
            Log::warning('AmzData: product type changed on Amazon', [
                'user' => $request->user()?->email,
                'sku' => $sku,
                'from' => $result['old_type'],
                'to' => $result['new_type'],
            ]);
            if (Schema::hasTable($this->t('item_specifics'))) {
                $key = $this->skuKey($sku);
                $now = now();
                $updated = DB::table($this->t('item_specifics'))->where('sku', $key)->update(['category_path' => $type, 'updated_at' => $now]);
                if ($updated === 0) {
                    DB::table($this->t('item_specifics'))->insert([
                        'sku' => $key,
                        'category_path' => $type,
                        'specifics' => json_encode((object) []),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
            $this->pulledMemo = null;
        }

        // The fields the new product type requires: known values go in the box already (the page asks for the rest).
        $missing = [];
        foreach ((array) ($result['missing'] ?? []) as $field) {
            $default = '';
            if (($field['key'] ?? '') === 'part_number') {
                $default = $sku;
            } elseif (($field['key'] ?? '') === 'externally_assigned_product_identifier') {
                $default = (string) (ProductUpc::forSkus([$sku])[$sku]['upc'] ?? '');
            }
            $missing[] = $field + ['default' => $default];
        }
        $result['missing'] = $missing;

        return response()->json(['success' => $result['ok']] + $result, $result['ok'] || $result['issues'] !== [] ? 200 : 422);
    }

    /**
     * POST /amz-data/change-category   { skus, category_id (the product type) }
     * Each SKU with a live Amazon listing is changed on Amazon first (checked, then applied); the stored copy in the app
     * (its tab and columns) takes the new product type only for the SKUs Amazon accepted. A SKU with no live listing
     * is changed in the app only.
     */
    public function changeCategory(Request $request)
    {
        $data = $request->validate([
            'skus' => 'required|array|min:1|max:5000',
            'skus.*' => 'required|string|max:191',
            'category_id' => 'required|string|max:120',
            'category_path' => 'nullable|string|max:500',
            // Values for the fields the new product type requires (attribute key => text), typed in the dialog.
            'fields' => 'nullable|array|max:30',
            'fields.*' => 'nullable|string|max:500',
        ]);
        $fields = [];
        foreach ((array) ($data['fields'] ?? []) as $fieldKey => $fieldText) {
            if (is_string($fieldKey) && is_scalar($fieldText) && trim((string) $fieldText) !== '') {
                $fields[$fieldKey] = trim((string) $fieldText);
            }
        }
        $type = strtoupper(trim((string) $data['category_id']));
        if (preg_match(Amz1DataService::TYPE_PATTERN, $type) !== 1) {
            return response()->json(['success' => false, 'message' => '"'.$data['category_id'].'" is not an Amazon product type.'], 422);
        }
        if (! Schema::hasTable($this->t('item_specifics'))) {
            return response()->json(['success' => false, 'message' => 'The Amz Data tables could not be created.'], 500);
        }

        @set_time_limit(300);
        $skus = array_values(array_unique(array_filter(array_map('trim', $data['skus']))));
        $now = now();
        $userId = $request->user()?->id;

        // A SKU with a live Amazon listing is changed on Amazon FIRST (Amazon checks the new product type, then it is
        // applied), and the app follows only for the SKUs Amazon accepted, so the app and Amazon never disagree.
        // A SKU with no live listing (Missing L) is changed in the app only.
        $results = [];
        $toSave = [];
        $service = null;
        $apiOk = true;
        foreach ($skus as $sku) {
            if ($this->liveItemId($sku) === '') {
                $results[] = ['sku' => $sku, 'ebay' => 'not_live', 'message' => 'No live Amazon listing: changed in the app only.'];
                $toSave[] = $sku;

                continue;
            }
            if ($service === null) {
                $api = app(AmazonSpApiService::class);
                if (! $api->isConfigured()) {
                    $apiOk = false;
                } else {
                    $service = new Amz1DataService($api);
                }
            }
            if (! $apiOk || $service === null) {
                $results[] = ['sku' => $sku, 'ebay' => 'failed', 'message' => 'Amazon SP-API is not connected.'];

                continue;
            }

            try {
                $res = $service->changeProductType($this->sellerSkuFor($sku), $type, true, $fields);
            } catch (\Throwable $e) {
                $res = ['ok' => false, 'applied' => false, 'old_type' => '', 'new_type' => $type, 'message' => $e->getMessage(), 'issues' => [], 'missing' => []];
            }
            // Amazon already holds this product type: nothing to send, the app just has to follow.
            $already = ! $res['applied'] && $res['old_type'] !== '' && strcasecmp($res['old_type'], $type) === 0;
            if ($res['applied'] || $already) {
                $results[] = ['sku' => $sku, 'ebay' => 'pushed', 'message' => $already ? 'Amazon already has '.$type.'.' : 'Changed on Amazon.'];
                $toSave[] = $sku;
            } else {
                $missing = [];
                foreach ((array) ($res['missing'] ?? []) as $field) {
                    // Known values go in the box already: Part Number is the SKU, the product ID is the UPC held in CP Master.
                    $default = '';
                    if (($field['key'] ?? '') === 'part_number') {
                        $default = $sku;
                    } elseif (($field['key'] ?? '') === 'externally_assigned_product_identifier') {
                        $default = (string) (ProductUpc::forSkus([$sku])[$sku]['upc'] ?? '');
                    }
                    $missing[] = $field + ['default' => $default];
                }
                $results[] = ['sku' => $sku, 'ebay' => 'failed', 'message' => trim((string) ($res['message'] ?? '')) ?: 'Amazon did not accept the change.', 'missing' => $missing];
            }
            Log::warning('AmzData: change category', [
                'user_id' => $userId, 'sku' => $sku, 'to' => $type,
                'applied' => (bool) $res['applied'], 'already' => $already, 'message' => (string) ($res['message'] ?? ''),
            ]);
        }

        $failed = count(array_filter($results, static fn ($r) => $r['ebay'] === 'failed'));
        if ($toSave === []) {
            return response()->json([
                'success' => false,
                'message' => 'Amazon did not accept the change for any SKU, so nothing was changed in the app.',
                'skus' => 0,
                'failed' => $failed,
                'results' => $results,
                'category_id' => $type,
                'category_path' => $type,
            ], 422);
        }

        $rows = 0;
        DB::transaction(function () use ($toSave, $type, $now, &$rows) {
            foreach (array_chunk($toSave, 500) as $chunk) {
                $keys = array_values(array_unique(array_map(fn ($s) => $this->skuKey($s), $chunk)));
                // Case-insensitive match (the column collation is), so a stored copy is updated and never inserted twice.
                $have = [];
                foreach (DB::table($this->t('item_specifics'))->whereIn('sku', $keys)->pluck('sku') as $stored) {
                    $have[$this->skuKey((string) $stored)] = true;
                }
                $rows += DB::table($this->t('item_specifics'))->whereIn('sku', $keys)->update(['category_path' => $type, 'updated_at' => $now]);
                $missing = array_values(array_filter($keys, static fn ($key) => ! isset($have[$key])));
                foreach (array_chunk($missing, 200) as $part) {
                    DB::table($this->t('item_specifics'))->insert(array_map(static fn ($key) => [
                        'sku' => $key,
                        'category_path' => $type,
                        'specifics' => json_encode((object) []),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ], $part));
                    $rows += count($part);
                }
            }
            // Old edits waiting for Auto Push belong to the old product type, so they are dropped.
            if (Schema::hasTable($this->t('pending_specifics'))) {
                foreach (array_chunk(array_map(fn ($s) => $this->skuKey($s), $toSave), 500) as $chunk) {
                    DB::table($this->t('pending_specifics'))->whereIn('sku', $chunk)->delete();
                }
            }
        });
        $this->pulledMemo = null;

        // Read it back: only SKUs that really carry the new type in the app count as moved.
        $saved = 0;
        foreach (array_chunk(array_map(fn ($s) => $this->skuKey($s), $toSave), 500) as $chunk) {
            $saved += DB::table($this->t('item_specifics'))->whereIn('sku', $chunk)->where('category_path', $type)->count();
        }
        $saved = min($saved, count($toSave));

        return response()->json([
            'success' => true,
            'skus' => $saved,
            'failed' => $failed,
            'results' => $results,
            'category_master_rows' => 0,
            'pull_rows' => $rows,
            'category_id' => $type,
            'category_path' => $type,
        ]);
    }
}
