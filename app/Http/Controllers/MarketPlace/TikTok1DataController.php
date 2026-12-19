<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\MarketPlace\Concerns\FillsSpecificsFromOtherChannels;
use App\Models\TiktokShopDataView;
use App\Models\TikTokProduct;
use App\Models\TiktokOrder;
use App\Services\MarketplaceManager\TikTokDataService;
use App\Services\MarketplaceManager\TikTokCategoryTree;
use App\Services\TikTokShopService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * "TikTok 1 Data": the same page as Ebay1 Data for the TikTok 1 shop. Every row is a Listing TikTok 1 row (Listed / Missing L),
 * the category and the item specifics are the ones TikTok Shop holds for the product (category attribute list), and the
 * column heads are TikTok's. Title and price are pushed with the TikTok calls the app already uses. Item specifics are
 * pushed only on request for the SKUs that are ticked, never by Auto Push. TikTok 2 extends this page.
 */
class TikTok1DataController extends Ebay1DataController
{
    // A blank category column takes the value Amz Data / eBay 1 Data has for the same field.
    use FillsSpecificsFromOtherChannels;

    /** The TikTok shop of this page: tiktok (TikTok 1) or tiktok2. TikTok 2 extends this page and only overrides these hooks and cfg(). */
    protected function shopKey(): string
    {
        return TikTokDataService::SHOP;
    }

    protected function apiClass(): string
    {
        return TikTokShopService::class;
    }

    protected function tiktokApi(): TikTokShopService
    {
        return app($this->apiClass());
    }

    protected function shopLabel(): string
    {
        return (string) ($this->cfg()['label'] ?? 'TikTok 1');
    }

    /** @var array<string, array{category_path: string, specifics: array<string, mixed>}>|null */
    private ?array $pulledMemo = null;

    /** @var array<string, true> product ids read from TikTok by this instance (a product with several SKUs is read once) */
    private array $pulledProducts = [];

    /**
     * Reads the product list of the shop from TikTok (100 products per call) and keeps the title of every SKU as its
     * product name. Only the title is stored; item specifics, category and edits waiting for Push stay as they are.
     *
     * @return array{products: int, skus: int, saved: int, error: string}
     */
    public function fetchTitles(?callable $progress = null): array
    {
        $api = $this->tiktokApi();
        if (! $api->isConfigured()) {
            return ['products' => 0, 'skus' => 0, 'saved' => 0, 'error' => 'TikTok credentials are not configured.'];
        }
        if (! Schema::hasTable($this->t('item_specifics'))) {
            return ['products' => 0, 'skus' => 0, 'saved' => 0, 'error' => 'Run php artisan migrate first (table '.$this->t('item_specifics').' is missing).'];
        }
        $products = $api->getAllProducts(0);
        if ($products === []) {
            return ['products' => 0, 'skus' => 0, 'saved' => 0, 'error' => 'TikTok returned no products.'];
        }

        $table = $this->t('item_specifics');
        $skus = $saved = 0;
        foreach ($products as $product) {
            if (! is_array($product)) {
                continue;
            }
            $title = trim((string) ($product['title'] ?? $product['name'] ?? ''));
            $productId = trim((string) ($product['id'] ?? $product['product_id'] ?? ''));
            if ($title === '') {
                continue;
            }
            foreach ((array) ($product['skus'] ?? []) as $skuRow) {
                $seller = is_array($skuRow) ? trim((string) ($skuRow['seller_sku'] ?? $skuRow['sku'] ?? '')) : '';
                if ($seller === '') {
                    continue;
                }
                $skus++;
                $key = $this->skuKey($seller);
                $row = DB::table($table)->where('sku', $key)->first();
                $decoded = $row ? json_decode((string) $row->specifics, true) : [];
                $decoded = is_array($decoded) ? $decoded : [];
                if (($decoded['__product_title'] ?? null) === $title) {
                    continue;
                }
                $decoded['__product_title'] = $title;
                $payload = ['specifics' => json_encode($decoded, JSON_UNESCAPED_UNICODE), 'updated_at' => now()];
                if ($row) {
                    DB::table($table)->where('sku', $key)->update($payload);
                } else {
                    DB::table($table)->insert($payload + ['sku' => $key, 'item_id' => $productId !== '' ? $productId : null, 'created_at' => now()]);
                }
                $saved++;
            }
            if ($progress !== null && $skus > 0 && ($skus % 200) < 5) {
                $progress($skus);
            }
        }
        $this->pulledMemo = null;

        return ['products' => count($products), 'skus' => $skus, 'saved' => $saved, 'error' => ''];
    }

    /**
     * Every SKU that has a live TikTok product id, for the command line pull.
     *
     * @return list<string>
     */
    public function pullTargets(bool $onlyMissing = false): array
    {
        if (! Schema::hasTable($this->metricsTable())) {
            return [];
        }
        $done = [];
        if ($onlyMissing && Schema::hasTable($this->t('item_specifics'))) {
            foreach (DB::table($this->t('item_specifics'))->whereNotNull('pulled_at')->pluck('sku') as $sku) {
                $done[$this->skuKey((string) $sku)] = true;
            }
        }
        $out = [];
        foreach (DB::table($this->metricsTable())->whereNotNull('sku')->where('sku', '!=', '')->orderBy('id')->pluck('sku') as $sku) {
            $key = $this->skuKey((string) $sku);
            if (isset($done[$key]) || isset($out[$key]) || $this->liveItemId((string) $sku) === '') {
                continue;
            }
            $out[$key] = (string) $sku;
        }

        return array_values($out);
    }

    protected function cfg(): array
    {
        return [
            'key' => 'tiktok1',
            'label' => 'TikTok 1',
            'prefix' => 'tiktok1',
            'registry' => 'tiktokshop',
            'base' => '/tiktok1-item-data',
            'metric' => TikTokProduct::class,
            'dataView' => TiktokShopDataView::class,
            'service' => TikTokShopService::class,
            'main' => false,
            // TikTok wording and behaviour used by the page.
            'channel' => 'tiktok',
            'site' => 'TikTok Shop',
            'page' => 'TikTok 1 Data',
            'title_name' => 'Product name',
            'price_name' => 'Price',
            'title_max' => 150,
            'item_url' => 'https://shop.tiktok.com/view/product/',
            'col_titles' => [
                'item_id' => 'Product ID',
                'ebay_title' => 'Product name',
                'ebay_price' => 'Price',
                'ebay_stock' => 'Quantity',
                'ebay_l30' => 'Qty sold L30',
                'ebay_l60' => 'Qty sold L60',
                'views' => 'Views',
                'l7_views' => 'Views L7',
                'l1_views' => 'Views L1',
                'organic_clicks' => 'Reviews',
                'report_date' => 'Synced on',
                'category' => 'TikTok category',
            ],
            'hide' => ['ebay_l7'],
        ];
    }

    /** TikTok 1 and 2: Push Dim/Wt sends the package weight and size (partial_edit). */
    protected function dimWtEnabled(): bool
    {
        return true;
    }

    protected function dimWtNote(): string
    {
        return 'the package weight and size';
    }

    protected function titleName(): string
    {
        return 'Product name';
    }

    protected function priceName(): string
    {
        return 'Price';
    }

    protected function titleMax(): int
    {
        return 150;
    }

    protected function hasUpcColumn(): bool
    {
        return false;
    }

    /** Every SKU shows a UPC column with the code held in CP Master (TikTok keeps GTIN/UPC outside its attribute list). */
    protected function showsUpcColumn(): bool
    {
        return true;
    }

    protected function fillsFixedValues(): bool
    {
        // TikTok shows the values the pull saved. The eBay fixed values (Brand "5 Core", MPN = the SKU) must not replace them.
        return false;
    }

    /** Manufacturer "5 Core", Condition "New" and Country of Origin "China" are the same on every TikTok SKU. */
    protected function fillsMissingFixedValues(): bool
    {
        return true;
    }

    protected function categoryMasterColumn(): string
    {
        return 'category_tiktok';
    }

    /** Product ID of the live TikTok listing of a SKU, '' when it has none. */
    protected function liveItemId(string $sku): string
    {
        if (! Schema::hasTable($this->metricsTable())) {
            return '';
        }
        $productId = trim((string) DB::table($this->metricsTable())
            ->where('sku', $sku)
            ->whereNotNull('product_id')
            ->where('product_id', '!=', '')
            ->orderByDesc('id')
            ->value('product_id'));

        return preg_match('/^\d{10,25}$/', $productId) ? $productId : '';
    }

    protected function pulledSpecificsBySku(): array
    {
        if ($this->pulledMemo !== null) {
            return $this->pulledMemo;
        }
        $out = parent::pulledSpecificsBySku();
        if (Schema::hasTable($this->t('item_specifics')) && Schema::hasColumn($this->t('item_specifics'), 'category_id')) {
            foreach (DB::table($this->t('item_specifics'))->select(['sku', 'category_id'])->get() as $row) {
                $key = $this->skuKey((string) $row->sku);
                if (isset($out[$key])) {
                    $out[$key]['category_id'] = (string) ($row->category_id ?? '');
                }
            }
        }

        return $this->pulledMemo = $out;
    }

    /**
     * The category every SKU has on THIS page (the live TikTok category of a pulled product, else Category Master / CAT-5C
     * / Product Master), for the pages that mirror this one (TikTok 2).
     *
     * @param  iterable<int, object>  $listing
     * @return array{paths: array<string, string>, ids: array<string, string>}
     */
    public function mirrorCategories(iterable $listing = []): array
    {
        $paths = $this->categoriesBySku($listing);
        $ids = [];
        foreach ($this->pulledSpecificsBySku() as $key => $pulled) {
            $path = trim((string) ($pulled['category_path'] ?? ''));
            if ($path !== '') {
                $paths[$key] = $path;
                $ids[$key] = (string) ($pulled['category_id'] ?? '');
            }
        }

        return ['paths' => $paths, 'ids' => $ids];
    }

    /**
     * The columns TikTok 1 adds to every SKU of a category from TikTok's attribute list (shown blank until a value is known),
     * minus the ones deleted from that tab: category hash => [name key => name]. For the page that mirrors this one.
     *
     * @return array<string, array<string, string>>
     */
    public function mirrorTemplateHeads(): array
    {
        $mirror = $this->mirrorCategories([]);
        $idByPath = [];
        foreach ($mirror['ids'] as $key => $id) {
            if ((int) $id > 0 && isset($mirror['paths'][$key])) {
                $idByPath[$mirror['paths'][$key]] ??= (int) $id;
            }
        }
        $out = [];
        foreach (array_unique(array_values($mirror['paths'])) as $path) {
            $id = $idByPath[$path] ?? $this->categoryIdForPath((string) $path);
            if ($id <= 0) {
                continue;
            }
            $removed = $this->removedKeys((string) $path);
            foreach (TikTokDataService::columnNames(TikTokDataService::cachedTemplate($id, $this->shopKey())['props']) as $name) {
                $nameKey = $this->aspectKey($name);
                if ($nameKey !== '' && ! isset($removed[$nameKey])) {
                    $out[$this->categoryHash((string) $path)][$nameKey] = $name;
                }
            }
        }

        return $out;
    }

    // ---- Attribute columns of every category, without pulling each product ----

    /** @var array<string, int>|null lower case category path => TikTok category id (leaf categories) */
    private ?array $idByPath = null;

    /** @var array<int, list<string>> */
    private array $columnsMemo = [];

    /** @var array<int, true> categories whose attribute list has never been loaded */
    private array $needTemplate = [];

    private function normalPath(string $path): string
    {
        $parts = array_values(array_filter(array_map('trim', explode('>', mb_strtolower($path))), static fn ($p) => $p !== ''));

        return implode(' > ', $parts);
    }

    private function categoryIdForPath(string $path): int
    {
        if ($this->idByPath === null) {
            $this->idByPath = [];
            foreach (TikTokCategoryTree::read($this->shopKey())['nodes'] as $id => $full) {
                if (is_string($full) && $full !== '') {
                    $this->idByPath[$this->normalPath($full)] = (int) $id;
                }
            }
            // The TikTok category id saved on Category Master, for a path the category tree does not know (yet).
            if (Schema::hasTable('category_masters') && Schema::hasColumn('category_masters', 'category_tiktok_id')) {
                $masters = DB::table('category_masters')->whereNotNull('category_tiktok')->where('category_tiktok', '!=', '')
                    ->whereNotNull('category_tiktok_id')->where('category_tiktok_id', '!=', '')->get(['category_tiktok', 'category_tiktok_id']);
                foreach ($masters as $m) {
                    $key = $this->normalPath((string) $m->category_tiktok);
                    if (! isset($this->idByPath[$key]) && ctype_digit(trim((string) $m->category_tiktok_id))) {
                        $this->idByPath[$key] = (int) trim((string) $m->category_tiktok_id);
                    }
                }
            }
        }

        return $this->idByPath[$this->normalPath($path)] ?? 0;
    }

    /**
     * Every SKU of a category shows the attributes TikTok defines for it as columns, blank until its value is known.
     * Reads the stored attribute lists only; a category without one is loaded by the page (load-attributes).
     */
    protected function withChannelColumns(array $specifics, string $category, ?array $live): array
    {
        $removed = $this->removedKeys($category);
        $specifics = $this->withoutRemoved($specifics, $removed);
        $id = (int) ($live['category_id'] ?? 0);
        if ($id <= 0 && $category !== '') {
            $id = $this->categoryIdForPath($category);
        }
        if ($id <= 0) {
            return $specifics;
        }
        if (! isset($this->columnsMemo[$id])) {
            $cached = TikTokDataService::cachedTemplate($id, $this->shopKey());
            if ($cached['state'] === 'none') {
                $this->needTemplate[$id] = true;
            }
            $this->columnsMemo[$id] = TikTokDataService::columnNames($cached['props']);
        }
        if ($this->columnsMemo[$id] === []) {
            return $specifics;
        }
        $have = [];
        foreach (array_keys($specifics) as $name) {
            $have[$this->aspectKey((string) $name)] = true;
        }
        foreach ($this->columnsMemo[$id] as $name) {
            $nameKey = $this->aspectKey($name);
            if (! isset($have[$nameKey]) && ! isset($removed[$nameKey])) {
                $specifics[$name] = '';
            }
        }

        return $specifics;
    }

    // ---- Columns deleted from a category tab: TikTok still defines them, so they must stay off the tab ----

    /** @var array<string, array<string, true>> category hash => keys of the columns deleted from that tab */
    private array $removedMemo = [];

    private ?bool $removedTableReady = null;

    /** The table of deleted columns is created the first time it is needed (a deploy is git pull, not always migrate). */
    private function removedTable(): ?string
    {
        $table = $this->t('removed_columns');
        if ($this->removedTableReady === null) {
            try {
                if (! Schema::hasTable($table)) {
                    Schema::create($table, function (\Illuminate\Database\Schema\Blueprint $blueprint) {
                        $blueprint->id();
                        $blueprint->char('category_hash', 40);
                        $blueprint->string('category', 500)->nullable();
                        $blueprint->string('name', 191);
                        $blueprint->string('name_key', 191);
                        $blueprint->unsignedBigInteger('removed_by')->nullable();
                        $blueprint->timestamps();
                        $blueprint->unique(['category_hash', 'name_key']);
                    });
                }
                $this->removedTableReady = Schema::hasTable($table);
            } catch (\Throwable $e) {
                Log::warning('TikTokData: could not create the deleted columns table', ['error' => $e->getMessage()]);
                $this->removedTableReady = false;
            }
        }

        return $this->removedTableReady ? $table : null;
    }

    /** @return array<string, true> */
    private function removedKeys(string $category): array
    {
        $hash = $this->categoryHash($category);
        if (! isset($this->removedMemo[$hash])) {
            $this->removedMemo[$hash] = [];
            $table = $this->removedTable();
            if ($table !== null) {
                foreach (DB::table($table)->where('category_hash', $hash)->pluck('name_key') as $key) {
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

    /** A column added again by hand is wanted on the tab again. */
    public function addColumn(Request $request)
    {
        $table = $this->removedTable();
        if ($table !== null) {
            $category = trim((string) $request->input('category', ''));
            $keys = [];
            foreach (array_merge((array) $request->input('names', []), $request->filled('name') ? [$request->input('name')] : []) as $candidate) {
                $key = $this->aspectKey(trim((string) $candidate));
                if ($key !== '') {
                    $keys[] = $key;
                }
            }
            if ($keys !== []) {
                $hash = $this->categoryHash($category);
                DB::table($table)->where('category_hash', $hash)->whereIn('name_key', $keys)->delete();
                unset($this->removedMemo[$hash]);
            }
        }

        return parent::addColumn($request);
    }

    protected function rowsExtra(): array
    {
        return ['attr_pending' => array_keys($this->needTemplate)];
    }

    /**
     * POST /tiktok1-item-data/load-attributes   { category_ids: [..] }
     * Loads (and stores) the attribute list of up to 3 TikTok categories, so their columns show for every SKU.
     */
    public function loadAttributes(Request $request)
    {
        $data = $request->validate([
            'category_ids' => 'required|array|min:1|max:3',
            'category_ids.*' => 'required|integer|min:1',
        ]);
        @set_time_limit(300);
        $api = $this->tiktokApi();
        if (! $api->isConfigured()) {
            return response()->json(['success' => false, 'message' => 'TikTok credentials are not configured.'], 500);
        }
        $service = new TikTokDataService($api, $this->shopKey());
        $results = [];
        foreach ($data['category_ids'] as $id) {
            try {
                $props = $service->template((int) $id, true);
                $names = TikTokDataService::columnNames($props);
                // Saved under the path the page shows for this category, so the columns land on that tab.
                foreach ($this->pathsForCategory((int) $id) as $path) {
                    $service->saveCategoryColumns($this->t('item_specifics'), $path, $names);
                }
                $results[] = [
                    'id' => (int) $id,
                    'ok' => $props !== [],
                    'columns' => count(TikTokDataService::columnNames($props)),
                    'message' => $props !== [] ? '' : ($service->lastError !== '' ? $service->lastError : 'TikTok returned no attributes.'),
                ];
            } catch (\Throwable $e) {
                Log::warning('TikTokData: load attributes failed', ['category_id' => $id, 'error' => $e->getMessage()]);
                $results[] = ['id' => (int) $id, 'ok' => false, 'columns' => 0, 'message' => $e->getMessage()];
            }
        }

        return response()->json(['success' => true, 'results' => $results]);
    }

    /** True when the attribute list of this category is already stored (no TikTok call needed). */
    public function hasSavedFields(int $id): bool
    {
        return TikTokDataService::cachedTemplate($id, $this->shopKey())['state'] !== 'none';
    }

    /**
     * GET /tiktok1-item-data/category-field-targets
     * Every TikTok category the SKUs of this page belong to, so the All fields button can fetch each one once.
     */
    public function categoryFieldTargets()
    {
        $ids = [];
        if (Schema::hasTable($this->t('item_specifics')) && Schema::hasColumn($this->t('item_specifics'), 'category_id')) {
            foreach (DB::table($this->t('item_specifics'))->whereNotNull('category_id')->distinct()->pluck('category_id') as $id) {
                if ((int) $id > 0) {
                    $ids[(int) $id] = true;
                }
            }
        }
        if (Schema::hasTable('category_masters') && Schema::hasColumn('category_masters', 'category_tiktok_id')) {
            foreach (DB::table('category_masters')->whereNotNull('category_tiktok_id')->distinct()->pluck('category_tiktok_id') as $id) {
                if (ctype_digit(trim((string) $id)) && (int) $id > 0) {
                    $ids[(int) trim((string) $id)] = true;
                }
            }
        }
        if (Schema::hasTable('category_masters') && Schema::hasColumn('category_masters', 'category_tiktok')) {
            foreach (DB::table('category_masters')->whereNotNull('category_tiktok')->where('category_tiktok', '!=', '')->distinct()->pluck('category_tiktok') as $path) {
                $id = $this->categoryIdForPath((string) $path);
                if ($id > 0) {
                    $ids[$id] = true;
                }
            }
        }

        $categories = [];
        foreach (array_keys($ids) as $id) {
            $paths = $this->pathsForCategory($id);
            $categories[] = ['id' => $id, 'path' => $paths[0] ?? ('Category '.$id)];
        }
        usort($categories, static fn ($a, $b) => strcasecmp($a['path'], $b['path']));

        return response()->json(['success' => true, 'categories' => $categories]);
    }

    /**
     * The category path the page shows for a TikTok category id: the one stored with the pulled SKUs, else the tree path.
     *
     * @return list<string>
     */
    private function pathsForCategory(int $id): array
    {
        $paths = [];
        if (Schema::hasTable($this->t('item_specifics'))) {
            foreach (DB::table($this->t('item_specifics'))->where('category_id', (string) $id)->whereNotNull('category_path')->distinct()->pluck('category_path') as $path) {
                $path = trim((string) $path);
                if ($path !== '') {
                    $paths[$path] = true;
                }
            }
        }
        if ($paths === []) {
            $tree = TikTokCategoryTree::path($this->shopKey(), (string) $id);
            if ($tree !== '') {
                $paths[$tree] = true;
            }
        }

        return array_keys($paths);
    }

    /**
     * Latest TikTok product row per SKU, in the keys the page uses (ebay_* keys hold the TikTok figures).
     *
     * @return array<string, array<string, mixed>>
     */
    protected function metricsBySku(): array
    {
        $table = $this->metricsTable();
        if (! Schema::hasTable($table)) {
            return [];
        }
        $wanted = ['sku', 'product_id', 'sku_id', 'price', 'stock', 'views', 'views_l1', 'views_l7', 'reviews', 'listing_status', 'updated_at'];
        $columns = array_values(array_filter($wanted, fn ($c) => Schema::hasColumn($table, $c)));
        if (! in_array('sku', $columns, true)) {
            return [];
        }

        $sold30 = $this->soldBySku(30);
        $sold60 = $this->soldBySku(60);

        $out = [];
        DB::table($table)->whereNotNull('sku')->orderBy('id')->select($columns)->chunk(1000, function ($rows) use (&$out, $sold30, $sold60) {
            foreach ($rows as $row) {
                $r = (array) $row;
                $productId = trim((string) ($r['product_id'] ?? ''));
                $key = $this->skuKey((string) $r['sku']);
                $out[$key] = [
                    'sku' => $r['sku'],
                    'item_id' => $productId,
                    'ebay_link' => $productId !== '' ? rtrim((string) ($this->cfg()['item_url'] ?? ''), '/').'/'.rawurlencode($productId) : '',
                    'ebay_price' => $r['price'] ?? null,
                    'ebay_stock' => $r['stock'] ?? null,
                    'ebay_l7' => null,
                    'ebay_l30' => $sold30[$key] ?? 0,
                    'ebay_l60' => $sold60[$key] ?? 0,
                    'views' => $r['views'] ?? null,
                    'l7_views' => $r['views_l7'] ?? null,
                    'l1_views' => $r['views_l1'] ?? null,
                    'organic_clicks' => $r['reviews'] ?? null,
                    'listing_status' => $r['listing_status'] ?? '',
                    'inactive_reason' => '',
                    'report_date' => ! empty($r['updated_at']) ? substr((string) $r['updated_at'], 0, 10) : '',
                    'ebay_title' => '',
                ];
            }
        });

        // The product name is the one read from TikTok with the pull; before that, the one TikTok sync stored.
        $titleTable = $this->titleTable();
        if ($titleTable !== '' && Schema::hasTable($titleTable)) {
            foreach (DB::table($titleTable)->whereNotNull('title')->where('title', '!=', '')->select(['sku', 'title'])->get() as $row) {
                $key = $this->skuKey((string) $row->sku);
                if (isset($out[$key])) {
                    $out[$key]['ebay_title'] = (string) $row->title;
                }
            }
        }
        foreach ($this->pulledSpecificsBySku() as $key => $pull) {
            $name = trim((string) ($pull['specifics']['__product_title'] ?? ''));
            if ($name !== '' && isset($out[$key])) {
                $out[$key]['ebay_title'] = $name;
            }
        }

        return $out;
    }

    /** Table that holds the product title of each SKU (TikTok 1: tiktok_metrics). */
    protected function titleTable(): string
    {
        return 'tiktok_metrics';
    }

    /**
     * Units sold in the last $days days per SKU key, from the TikTok orders of this shop.
     *
     * @return array<string, int>
     */
    protected function soldBySku(int $days): array
    {
        try {
            $raw = $this->orderModel()::soldQtyL30(null, $days);
        } catch (\Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($raw as $sku => $qty) {
            $key = $this->skuKey((string) $sku);
            $out[$key] = ($out[$key] ?? 0) + (int) $qty;
        }

        return $out;
    }

    /** @return class-string */
    protected function orderModel(): string
    {
        return TiktokOrder::class;
    }
    // ---- Pull: category and item specifics exactly as TikTok holds them ----

    /**
     * POST /tiktok1-data/pull   { skus: [..] }
     */
    public function pullFromTikTok(Request $request)
    {
        $data = $request->validate([
            'skus' => 'required|array|min:1|max:8',
            'skus.*' => 'required|string|max:191',
        ]);
        if (! Schema::hasTable($this->t('item_specifics'))) {
            return response()->json(['success' => false, 'message' => 'Run php artisan migrate first (table '.$this->t('item_specifics').' is missing).'], 500);
        }
        @set_time_limit(300);

        $api = $this->tiktokApi();
        if (! $api->isConfigured()) {
            return response()->json(['success' => false, 'message' => 'TikTok credentials are not configured.'], 500);
        }
        $service = new TikTokDataService($api, $this->shopKey());
        $pending = $this->pendingSpecificsBySku();

        $results = [];
        foreach ($data['skus'] as $sku) {
            $sku = trim((string) $sku);
            $productId = $this->liveItemId($sku);
            if ($productId === '') {
                $results[] = ['sku' => $sku, 'status' => 'skipped', 'message' => 'Not listed on '.$this->shopLabel().' (no product ID).'];

                continue;
            }
            try {
                $keep = [];
                foreach (array_keys($pending[$this->skuKey($sku)] ?? []) as $nameKey) {
                    $keep[(string) $nameKey] = true;
                }
                $done = $service->pull($this->t('item_specifics'), $sku, $productId, $keep, ! isset($this->pulledProducts[$productId]));
                $this->pulledProducts[$productId] = true;
                $results[] = [
                    'sku' => $sku,
                    'status' => $done['ok'] ? 'pulled' : 'failed',
                    'message' => $done['message'],
                    'category' => $done['category'],
                    'properties' => $done['properties'],
                ];
            } catch (\Throwable $e) {
                Log::warning('TikTokData: pull failed', ['sku' => $sku, 'error' => $e->getMessage()]);
                $results[] = ['sku' => $sku, 'status' => 'failed', 'message' => $e->getMessage()];
            }
        }
        $this->pulledMemo = null;
        \Illuminate\Support\Facades\Cache::forget($this->cacheKey('column_options'));

        return response()->json(['success' => true, 'results' => $results]);
    }

    // ---- Push: title and price as the app already pushes them; item specifics only on request (test) ----

    /**
     * POST /tiktok1-data/push
     * Title: Partial Edit Product (title). Price: Update Price of the product's SKU.
     * Item specifics are sent only when the page asks for it ("specifics": true, set for ticked rows), never by Auto Push.
     */
    public function pushSpecifics(Request $request)
    {
        $validated = $request->validate([
            'items' => 'required|array|min:1|max:10',
            'items.*.sku' => 'required|string|max:191',
            'items.*.item_id' => 'nullable|string|max:64',
            'items.*.specifics' => 'nullable|array|max:300',
            'items.*.title' => 'nullable|string|max:500',
            'items.*.price' => 'nullable|numeric|min:0.01|max:100000',
            'specifics' => 'nullable|boolean',
            'auto' => 'nullable|boolean',
        ]);
        @set_time_limit(300);

        // Same rule as the eBay pages: every filled column of the pushed rows goes out (Auto Push stays title / price only).
        $sendSpecifics = ! $request->boolean('auto');
        $api = $this->tiktokApi();
        $service = new TikTokDataService($api, $this->shopKey());
        $results = [];

        foreach ($validated['items'] as $entry) {
            $sku = trim((string) $entry['sku']);
            $productId = trim((string) ($entry['item_id'] ?? ''));
            if (! preg_match('/^\d{6,20}$/', $productId)) {
                $productId = $this->liveItemId($sku);
            }
            if ($productId === '') {
                $results[] = ['sku' => $sku, 'status' => 'skipped', 'message' => 'Not listed on '.$this->shopLabel().'.'];

                continue;
            }

            $edits = [];
            if ($sendSpecifics) {
                foreach ((array) ($entry['specifics'] ?? []) as $name => $value) {
                    $name = trim((string) $name);
                    $value = is_scalar($value) ? trim((string) $value) : '';
                    if ($name !== '' && $value !== '' && ! str_starts_with($name, '__') && strcasecmp($name, 'UPC') !== 0) {
                        $edits[$name] = $value;
                    }
                }
            }
            $title = trim((string) ($entry['title'] ?? ''));
            $price = is_numeric($entry['price'] ?? null) ? round((float) $entry['price'], 2) : 0.0;
            if ($edits === [] && $title === '' && $price <= 0) {
                $results[] = ['sku' => $sku, 'status' => 'skipped', 'message' => $sendSpecifics
                    ? 'No values to send.'
                    : 'No title or price to send. Item specifics are sent only for ticked rows (test).'];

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
                    $this->setStoredReserved($sku, '__product_title', $title);
                    $messages[] = 'Product name updated.';
                } else {
                    $failed = true;
                    $messages[] = 'Product name: '.(string) ($r['message'] ?? 'TikTok rejected it.');
                }
            }

            if ($price > 0) {
                try {
                    $r = $this->pushPrice($api, $sku, $productId, $price);
                } catch (\Throwable $e) {
                    $r = ['success' => false, 'message' => $e->getMessage()];
                }
                if ($r['success'] ?? false) {
                    $this->clearPendingPrice($sku);
                    if (Schema::hasColumn($this->metricsTable(), 'price')) {
                        DB::table($this->metricsTable())->where('sku', $sku)->update(['price' => $price]);
                    }
                    $messages[] = 'Price set to '.number_format($price, 2).'.';
                } else {
                    $failed = true;
                    $messages[] = 'Price: '.(string) ($r['message'] ?? 'TikTok rejected it.');
                }
            }

            if ($edits !== []) {
                try {
                    $r = $service->pushProperties($productId, $edits);
                } catch (\Throwable $e) {
                    Log::warning('TikTokData: item specifics push failed', ['sku' => $sku, 'error' => $e->getMessage()]);
                    $r = ['success' => false, 'message' => $e->getMessage(), 'applied' => []];
                }
                if ($r['success']) {
                    $this->clearPendingSpecifics($sku, $r['applied']);
                    $this->storeAppliedSpecifics($sku, $edits, $r['applied']);
                    $messages[] = $r['message'];
                } else {
                    $failed = true;
                    $messages[] = 'Item specifics: '.$r['message'];
                }
            }

            $results[] = ['sku' => $sku, 'status' => $failed ? 'failed' : 'pushed', 'message' => trim(implode(' ', $messages))];
        }

        return response()->json(['success' => true, 'results' => $results]);
    }

    /**
     * Sets the price of the SKU on TikTok (Update Price needs the product id and the SKU id of the listing).
     *
     * @return array{success: bool, message: string}
     */
    private function pushPrice(TikTokShopService $api, string $sku, string $productId, float $price): array
    {
        $skuId = '';
        if (Schema::hasTable($this->metricsTable()) && Schema::hasColumn($this->metricsTable(), 'sku_id')) {
            $skuId = trim((string) DB::table($this->metricsTable())->where('sku', $sku)->whereNotNull('sku_id')->orderByDesc('id')->value('sku_id'));
        }
        if ($skuId === '') {
            $live = $api->findActiveListingBySellerSku($sku);
            $skuId = trim((string) ($live['sku_id'] ?? ''));
        }
        if ($skuId === '') {
            return ['success' => false, 'message' => 'TikTok SKU id not found for this SKU. Sync TikTok listings first.'];
        }

        return $api->updateProductPrice($productId, $skuId, $price);
    }

    /**
     * @param  array<string, string>  $edits
     * @param  list<string>  $applied
     */
    private function storeAppliedSpecifics(string $sku, array $edits, array $applied): void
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
            $decoded[$target] = $edits[$name] ?? '';
        }
        $this->writeSpecifics($sku, $decoded);
    }

    private function setStoredReserved(string $sku, string $field, string $value): void
    {
        $decoded = $this->storedSpecifics($sku);
        $decoded[$field] = $value;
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

    // ---- Delete column: app only (TikTok holds the list of attributes of a category) ----

    /**
     * POST /tiktok1-data/delete-specific
     * Removes the column from the open category tab and from the stored copy of each SKU. Nothing is deleted on TikTok:
     * the attributes of a category belong to TikTok. A later pull brings the category's own attributes back.
     */
    public function deleteSpecific(Request $request)
    {
        $this->rememberCopyRemoved($request);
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
            return response()->json(['success' => false, 'message' => 'Run php artisan migrate first (table '.$this->t('item_specifics').' is missing).'], 500);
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
            \Illuminate\Support\Facades\Cache::forget($this->cacheKey('column_options'));
        }

        // Remember the deletion for the tab: TikTok still defines the attribute for the category, and every SKU of the
        // tab (not only the ones sent here) must stop showing it.
        if (array_key_exists('category', $validated) && ($removedTable = $this->removedTable()) !== null) {
            $category = trim((string) $validated['category']);
            $hash = $this->categoryHash($category);
            foreach ($names as $nameKey => $name) {
                if (! DB::table($removedTable)->where('category_hash', $hash)->where('name_key', $nameKey)->exists()) {
                    DB::table($removedTable)->insert([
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
            $results[] = ['sku' => $sku, 'status' => 'app_only', 'message' => 'Removed in the app. TikTok is not changed.'];
        }

        return response()->json(['success' => true, 'results' => $results]);
    }

    // ---- Change category: TikTok's own category tree; the category is changed in the app ----

    /** Starts `php artisan tiktok:categories` detached from this request. False when the server does not allow it. */
    private function startCategoryDownloadProcess(string $shop): bool
    {
        try {
            if (PHP_OS_FAMILY === 'Windows' || ! function_exists('exec')) {
                return false;
            }
            if (in_array('exec', array_map('trim', explode(',', (string) ini_get('disable_functions'))), true)) {
                return false;
            }
            $php = (new \Symfony\Component\Process\PhpExecutableFinder())->find(false);
            if (! is_string($php) || $php === '') {
                return false;
            }
            $cmd = 'cd '.escapeshellarg(base_path()).' && nohup '.escapeshellarg($php).' artisan tiktok:categories --shop='
                .escapeshellarg($shop === 'tiktok2' ? 'tiktok2' : 'tiktok1').' > /dev/null 2>&1 &';
            exec($cmd);

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * GET /tiktok1-item-data/ebay-categories?q=&refresh=1   (the route name is shared with the eBay pages)
     */
    public function ebayCategories(Request $request)
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '1024M');
        $shop = $this->shopKey();
        $state = TikTokCategoryTree::read($shop);
        $crawlNote = '';
        if ($state['nodes'] === [] || $request->boolean('refresh')) {
            // TikTok's whole category tree is a big answer that takes a minute or more, longer than a page request may last.
            // So it is downloaded in the background (after this answer is sent) and kept in a file; this answer says so,
            // and the next search reads the file.
            $statusKey = 'tiktok_categories_job_'.$shop;
            $job = Cache::get($statusKey);
            $job = is_array($job) ? $job : [];
            $age = time() - (int) ($job['at'] ?? 0);
            $running = ($job['state'] ?? '') === 'running' && $age < 900;
            $failed = ($job['state'] ?? '') === 'failed' && $age < 90;
            if ($running) {
                $crawlNote = 'The TikTok categories are being downloaded in the background (1 to 3 minutes). Search again shortly.';
            } elseif ($failed && ! $request->boolean('refresh')) {
                $crawlNote = 'The last download of the TikTok categories failed: '.($job['message'] ?? 'unknown error');
            } else {
                $api = $this->tiktokApi();
                if (TikTokCategoryTree::unreadable($shop)) {
                    $crawlNote = 'The saved TikTok category list cannot be read by the website (file permission). On the server run: php artisan tiktok:categories';
                } elseif (! $api->isConfigured()) {
                    $crawlNote = 'TikTok credentials are not configured.';
                } elseif (app()->runningInConsole()) {
                    // The command line has no time limit: download now.
                    $r = TikTokCategoryTree::download($api, $shop);
                    $crawlNote = $r['error'];
                    $state = TikTokCategoryTree::read($shop);
                } elseif ($this->startCategoryDownloadProcess($shop)) {
                    // A separate command-line process downloads the list, so this answer is sent at once.
                    Cache::put($statusKey, ['state' => 'running', 'at' => time(), 'message' => ''], now()->addMinutes(20));
                    $crawlNote = 'The TikTok categories are being downloaded from TikTok in the background (1 to 3 minutes). Search again shortly.';
                } else {
                    Cache::put($statusKey, ['state' => 'running', 'at' => time(), 'message' => ''], now()->addMinutes(20));
                    app()->terminating(function () use ($shop, $statusKey, $api) {
                        ignore_user_abort(true);
                        @set_time_limit(600);
                        @ini_set('memory_limit', '1024M');
                        try {
                            $r = TikTokCategoryTree::download($api, $shop);
                            Cache::put($statusKey, $r['count'] > 0 && $r['error'] === ''
                                ? ['state' => 'done', 'at' => time(), 'message' => '']
                                : ['state' => 'failed', 'at' => time(), 'message' => $r['error'] !== '' ? $r['error'] : 'TikTok returned no categories.'], now()->addMinutes(20));
                        } catch (\Throwable $e) {
                            Cache::put($statusKey, ['state' => 'failed', 'at' => time(), 'message' => $e->getMessage()], now()->addMinutes(20));
                        }
                    });
                    $crawlNote = 'The TikTok categories are being downloaded from TikTok in the background (1 to 3 minutes). Search again shortly.';
                }
            }
        }
        $nodes = $state['nodes'];
        if ($nodes === []) {
            return response()->json([
                'success' => false,
                'message' => $crawlNote !== '' ? $crawlNote : 'The TikTok categories could not be loaded.',
                'results' => [],
                'total' => 0,
                'retry' => $crawlNote !== '' && str_contains($crawlNote, 'background'),
            ], 202);
        }

        $tokens = array_values(array_filter(preg_split('/\s+/', mb_strtolower(trim((string) $request->query('q', '')))) ?: []));
        $results = [];
        $total = 0;
        foreach ($nodes as $id => $path) {
            $path = (string) $path;
            if ($path === '') {
                continue;
            }
            $hay = mb_strtolower($path);
            $ok = true;
            foreach ($tokens as $token) {
                if (! str_contains($hay, $token)) {
                    $ok = false;
                    break;
                }
            }
            if (! $ok) {
                continue;
            }
            $total++;
            if (count($results) < 200) {
                $results[] = ['id' => (string) $id, 'path' => $path];
            }
        }
        usort($results, static fn ($a, $b) => strcasecmp($a['path'], $b['path']));

        return response()->json([
            'success' => true,
            'results' => $results,
            'total' => $total,
            'fetched_at' => (string) ($state['updated_at'] ?? ''),
            'note' => $crawlNote,
        ]);
    }
    /**
     * GET /tiktok1-item-data/category-suggestions?q=<title>&paths[]=<category path of a sibling>
     * Suggestions for the Change Category window: what TikTok recommends for the title, and the category ID (in this shop's
     * category list) of every category the sibling SKUs already sit in.
     */
    public function categorySuggestions(Request $request)
    {
        @set_time_limit(120);
        @ini_set('memory_limit', '1024M');
        $shop = $this->shopKey();
        $title = trim((string) $request->query('q', ''));
        $paths = array_slice(array_values(array_unique(array_filter(array_map(
            static fn ($p) => trim((string) $p),
            (array) $request->query('paths', [])
        )))), 0, 30);

        $nodes = TikTokCategoryTree::read($shop)['nodes'];
        $flat = static fn (string $p): string => mb_strtolower(trim(preg_replace('/\s*>\s*/u', '>', preg_replace('/\s+/u', ' ', $p) ?? $p) ?? $p));
        $byPath = [];
        foreach ($nodes as $id => $path) {
            $byPath[$flat((string) $path)] = (string) $id;
        }

        $siblings = [];
        foreach ($paths as $path) {
            $id = $byPath[$flat($path)] ?? '';
            if ($id !== '') {
                $siblings[] = ['id' => $id, 'path' => (string) $nodes[$id], 'from' => $path];
            }
        }

        $found = [];
        $note = '';
        if ($title !== '') {
            try {
                $api = $this->tiktokApi();
                if ($api->isConfigured()) {
                    $result = $api->searchListingCategories('', mb_substr($title, 0, 300));
                    if ($result['success'] ?? false) {
                        foreach (array_slice((array) ($result['categories'] ?? []), 0, 8) as $cat) {
                            $id = trim((string) ($cat['id'] ?? ''));
                            if ($id !== '') {
                                $found[] = ['id' => $id, 'path' => (string) ($nodes[$id] ?? ($cat['path'] ?? $id))];
                            }
                        }
                    }
                    if ($found === []) {
                        $note = (string) ($result['message'] ?? '');
                    }
                } else {
                    $note = 'TikTok credentials are not configured.';
                }
            } catch (\Throwable $e) {
                $note = $e->getMessage();
            }
        }

        return response()->json(['success' => true, 'siblings' => $siblings, 'ebay' => $found, 'note' => $note]);
    }

    /**
     * POST /tiktok1-data/change-category
     * App only: Category Master (TikTok column) and the stored TikTok copy of each SKU. The live TikTok product keeps its
     * category, and the next pull from TikTok restores the category TikTok has.
     */
    public function changeCategory(Request $request)
    {
        $data = $request->validate([
            'skus' => 'required|array|min:1|max:5000',
            'skus.*' => 'required|string|max:191',
            'category_id' => 'required|string|max:64',
            'category_path' => 'nullable|string|max:500',
        ]);
        $categoryId = trim((string) $data['category_id']);
        $path = TikTokCategoryTree::path($this->shopKey(), $categoryId);
        if ($path === '') {
            $path = trim((string) ($data['category_path'] ?? ''));
        }
        if ($path === '') {
            return response()->json(['success' => false, 'message' => 'That category is not in the TikTok category list.'], 422);
        }
        if (mb_strlen($path) > 255) {
            return response()->json(['success' => false, 'message' => 'The category path is longer than 255 characters.'], 422);
        }

        $skus = array_values(array_unique(array_filter(array_map('trim', $data['skus']))));
        $now = now();
        $userId = $request->user()?->id;
        $masters = 0;
        $pulls = 0;
        $results = [];
        foreach ($skus as $sku) {
            $results[] = ['sku' => $sku, 'ebay' => 'not_live', 'message' => 'Changed in the app only. The live TikTok product keeps its category.'];
        }

        DB::transaction(function () use ($skus, $categoryId, $path, $now, $userId, &$masters, &$pulls) {
            if (Schema::hasTable('category_masters') && Schema::hasColumn('category_masters', 'category_tiktok')) {
                $hasId = Schema::hasColumn('category_masters', 'category_tiktok_id');
                $parents = [];
                if (Schema::hasTable('product_master')) {
                    foreach (array_chunk($skus, 500) as $chunk) {
                        foreach (DB::table('product_master')->whereIn('sku', $chunk)->get(['sku', 'parent']) as $pm) {
                            $parents[$this->skuKey((string) $pm->sku)] = trim((string) ($pm->parent ?? ''));
                        }
                    }
                }
                $existing = [];
                foreach (array_chunk($skus, 500) as $chunk) {
                    foreach (DB::table('category_masters')->whereIn('sku', $chunk)->get() as $row) {
                        $existing[$this->skuKey((string) $row->sku)] = $row;
                    }
                }
                foreach ($skus as $sku) {
                    $key = $this->skuKey($sku);
                    $payload = ['category_tiktok' => $path, 'updated_at' => $now];
                    if ($hasId) {
                        $payload['category_tiktok_id'] = $categoryId;
                    }
                    if (Schema::hasColumn('category_masters', 'updated_by')) {
                        $payload['updated_by'] = $userId;
                    }
                    if (isset($existing[$key])) {
                        DB::table('category_masters')->where('id', $existing[$key]->id)->update($payload);
                    } else {
                        $parent = $parents[$key] ?? '';
                        DB::table('category_masters')->insert($payload + [
                            'sku' => $sku,
                            'parent' => $parent !== '' ? $parent : null,
                            'created_at' => $now,
                        ]);
                    }
                    $masters++;
                }
            }
            if (Schema::hasTable($this->t('item_specifics'))) {
                $hasId = Schema::hasColumn($this->t('item_specifics'), 'category_id');
                foreach (array_chunk($skus, 500) as $chunk) {
                    $payload = ['category_path' => $path, 'updated_at' => $now];
                    if ($hasId) {
                        $payload['category_id'] = $categoryId;
                    }
                    $pulls += DB::table($this->t('item_specifics'))->whereIn('sku', array_map(fn ($s) => $this->skuKey($s), $chunk))->update($payload);
                }
            }
        });

        return response()->json([
            'success' => true,
            'skus' => count($skus),
            'failed' => 0,
            'results' => $results,
            'category_master_rows' => $masters,
            'pull_rows' => $pulls,
            'category_id' => $categoryId,
            'category_path' => $path,
        ]);
    }
}
