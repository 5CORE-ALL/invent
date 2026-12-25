<?php

namespace App\Http\Controllers\MarketPlace;

use App\Services\MarketplaceExport\ChannelCategoryCatalog;
use App\Services\MarketplaceExport\LinkedItemDataService;
use App\Services\MarketplaceExport\MarketplaceExportService;
use App\Support\Marketplace\ChannelItemData;
use App\Support\Marketplace\ChannelListingRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Item Data" page of every marketplace that has no page of its own (Walmart, Shein, Reverb, Faire, Mercari, ...):
 * the same page as eBay 1 Data / Amz Data (rows, category tabs, item-specific columns, Add / Edit / Delete Column,
 * Source Data, headers, colours, missing history), built on the engine of Ebay1DataController.
 *
 * - The rows are the listing rows of the marketplace (same Listed / Missing L decision as its listing page).
 * - A marketplace connected by API shows the title, price, stock and sales its API sync stored.
 * - The item specifics and categories are kept in the app (tables cid_<channel>_*, created on first use). They are entered
 *   with Import CSV and taken out with Export CSV, or typed in the page. Nothing is sent to the marketplace from here:
 *   this page has no live Pull / Push until a marketplace's attribute API is wired (ChannelItemData `live`).
 *
 * The channel comes from the route default "channel" (see routes/web.php).
 */
class ChannelItemDataController extends Ebay1DataController
{
    private const TABLES = [
        'item_specifics', 'extra_columns', 'column_sources', 'column_groups',
        'settings', 'pending_specifics', 'cell_styles', 'missing_history',
    ];

    /** Registry key => metric model of the marketplace API sync (title, price, stock and sales of each SKU). */
    private const METRIC_MODELS = [
        'walmart' => \App\Models\WalmartMetrics::class,
        'shein' => \App\Models\SheinMetric::class,
        'doba' => \App\Models\DobaMetric::class,
        'reverb' => \App\Models\ReverbMetric::class,
        // Macy's, Best Buy, TopDawg and Purchasing Power: the listing sync tables (price, stock, sold L30 / L60), like Best Buy.
        'macys' => \App\Models\MacyProduct::class,
        'topdawg' => \App\Models\TopDawgProduct::class,
        'purchasingpower' => \App\Models\PurchasingPowerProduct::class,
        'faire' => \App\Models\FaireMetric::class,
        'neweggb2c' => \App\Models\NeweggMetric::class,
        'neweggb2b' => \App\Models\NeweggMetric::class,
        'aliexpress' => \App\Models\AliexpressMetric::class,
        'alibaba' => \App\Models\AlibabaMetric::class,
        'bestbuyusa' => \App\Models\BestbuyUsaProduct::class,
    ];

    private ?array $cfgMemo = null;

    /** @return array{key: string, label: string, site: string, api: bool, live: bool, base: string, route: string} */
    private function channel(): array
    {
        $key = (string) (request()->route()?->parameter('channel') ?? '');
        $channel = ChannelItemData::find($key);
        if ($channel === null) {
            abort(404, 'Unknown marketplace.');
        }

        return $channel;
    }

    protected function cfg(): array
    {
        if ($this->cfgMemo !== null) {
            return $this->cfgMemo;
        }
        $c = $this->channel();
        $registry = ChannelListingRegistry::get($c['key']) ?? [];

        return $this->cfgMemo = [
            'key' => $c['key'],
            'label' => $c['label'],
            'prefix' => 'cid_'.$c['key'],
            'registry' => $c['key'],
            'base' => $c['base'],
            'metric' => null,
            'dataView' => $registry['dataView'] ?? null,
            'service' => null,
            'main' => false,
            // Wording and behaviour used by the shared page.
            'channel' => 'generic',
            'site' => $c['site'],
            'page' => $c['label'].' Data',
            'title_name' => 'Title',
            'price_name' => 'Price',
            'title_max' => 255,
            'item_url' => '',
            'id_regex' => '^.+$',
            'api' => $c['api'],
            'live' => $c['live'],
            'col_titles' => [
                'item_id' => 'Listing ID',
                'ebay_title' => 'Title',
                'ebay_price' => 'Price',
                'ebay_stock' => 'Stock',
                'ebay_l30' => 'Sold L30',
                'ebay_l60' => 'Sold L60',
                'views' => 'Views',
                'report_date' => 'Synced on',
                'category' => $c['site'].' category',
            ],
            'hide' => ['ebay_l7', 'ebay_l30', 'ebay_l60', 'l7_views', 'l1_views', 'organic_clicks'],
        ];
    }

    protected function titleName(): string
    {
        return 'Title';
    }

    protected function priceName(): string
    {
        return 'Price';
    }

    protected function titleMax(): int
    {
        return 255;
    }

    protected function hasUpcColumn(): bool
    {
        return false;
    }

    protected function showsUpcColumn(): bool
    {
        return true;
    }

    protected function fillsFixedValues(): bool
    {
        // The values typed or imported here are shown as they are (eBay's fixed MPN / Model / Condition fill is not applied).
        return false;
    }

    protected function importMarksPending(): bool
    {
        return $this->cfg()['live'];
    }

    /** No category column of its own in Category Master: the stored category, then CAT-5C, then the Product Master category. */
    protected function categoryMasterColumn(): string
    {
        return 'category_'.$this->cfg()['key'];
    }

    protected function liveItemId(string $sku): string
    {
        return '';
    }

    // ---- Dim/Wt Master push (Reverb, Newegg B2C / B2B): the marketplace finds the listing by SKU ----

    protected function dimWtEnabled(): bool
    {
        return in_array($this->cfg()['key'], ['reverb', 'neweggb2c', 'neweggb2b'], true);
    }

    protected function dimWtNeedsLiveId(): bool
    {
        return false;
    }

    protected function dimWtNote(): string
    {
        return str_starts_with($this->cfg()['key'], 'newegg') ? 'the item weight and size' : 'the package weight and size';
    }

    protected function pushDimWtOne(string $sku, string $itemId, array $dw): array
    {
        $hasDims = $dw['l'] !== null && $dw['w'] !== null && $dw['h'] !== null;
        $l = (float) ($hasDims ? $dw['l'] : 0);
        $w = (float) ($hasDims ? $dw['w'] : 0);
        $h = (float) ($hasDims ? $dw['h'] : 0);
        $wt = (float) ($dw['wt'] ?? 0);
        $key = $this->cfg()['key'];
        if ($key === 'reverb') {
            return app(\App\Services\ReverbApiService::class)->updateDimWt($sku, $l, $w, $h, $wt);
        }

        return app(\App\Services\NeweggApiService::class)->updateDimWt($sku, $l, $w, $h, $wt, $key === 'neweggb2b' ? 'b2b' : 'b2c');
    }

    private function metricModel(): ?string
    {
        $model = self::METRIC_MODELS[$this->cfg()['key']] ?? null;

        return $model !== null && class_exists($model) ? $model : null;
    }

    protected function metricsTable(): string
    {
        $model = $this->metricModel();

        return $model === null ? '' : (new $model)->getTable();
    }

    /** Creates the tables of this marketplace the first time its page is opened (copies of the eBay 1 Data tables). */
    private function ensureTables(): void
    {
        $prefix = $this->cfg()['prefix'];
        $flag = 'cid_tables_ready.'.$prefix;
        if (Cache::get($flag)) {
            return;
        }
        foreach (self::TABLES as $name) {
            $to = $prefix.'_'.$name;
            if (Schema::hasTable($to)) {
                continue;
            }
            foreach (['ebay1_', 'temu1_', 'tiktok1_'] as $from) {
                if (Schema::hasTable($from.$name)) {
                    DB::statement('CREATE TABLE `'.$to.'` LIKE `'.$from.$name.'`');
                    break;
                }
            }
        }
        $ready = true;
        foreach (self::TABLES as $name) {
            $ready = $ready && Schema::hasTable($prefix.'_'.$name);
        }
        if ($ready) {
            Cache::put($flag, true, now()->addDay());
        }
    }

    public function index(Request $request)
    {
        $this->ensureTables();

        return parent::index($request);
    }

    public function rows(Request $request)
    {
        $this->ensureTables();

        return parent::rows($request);
    }

    public function importCsv(Request $request)
    {
        $this->ensureTables();

        return parent::importCsv($request);
    }

    /**
     * Title, price, stock and sales of each SKU from the marketplace API sync (best effort: the columns of the metric
     * table are recognised by name). A marketplace without an API sync shows blank cells.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function metricsBySku(): array
    {
        $table = $this->metricsTable();
        if ($table === '' || ! Schema::hasTable($table) || ! Schema::hasColumn($table, 'sku')) {
            return [];
        }
        $columns = Schema::getColumnListing($table);
        $pick = static function (array $exact, ?string $pattern = null) use ($columns): ?string {
            foreach ($exact as $name) {
                if (in_array($name, $columns, true)) {
                    return $name;
                }
            }
            if ($pattern !== null) {
                foreach ($columns as $name) {
                    if (preg_match($pattern, $name)) {
                        return $name;
                    }
                }
            }

            return null;
        };
        $map = [
            'ebay_title' => $pick(['title', 'product_name', 'item_title', 'product_title', 'listing_title', 'name'], '/title$/'),
            'ebay_link' => $pick(['link', 'url', 'product_url', 'listing_url']),
            'ebay_price' => $pick(['price', 'sale_price', 'selling_price', 'current_price'], '/price$/'),
            'ebay_stock' => $pick(['stock', 'quantity', 'qty', 'inventory', 'available_quantity', 'inventory_quantity', 'remaining_inventory'], '/(stock|quantity|inventory)$/'),
            'ebay_l7' => $pick(['l7', 'sold_l7'], '/(^|_)l7$/'),
            'ebay_l30' => $pick(['l30', 'sold_l30'], '/(^|_)l30$/'),
            'ebay_l60' => $pick(['l60', 'sold_l60'], '/(^|_)l60$/'),
            'views' => $pick(['views', 'page_views']),
            'listing_status' => $pick(['listing_status', 'status']),
            'report_date' => $pick(['report_date', 'updated_at']),
        ];
        $map = array_filter($map, static fn ($column) => $column !== null);
        $select = array_values(array_unique(array_merge(['sku'], array_values($map))));

        $out = [];
        $query = DB::table($table)->whereNotNull('sku')->select($select);
        if (in_array('id', $columns, true)) {
            $query->orderBy('id');
        }
        $query->get()->each(function ($row) use (&$out, $map) {
            $item = [];
            foreach ($map as $target => $column) {
                $item[$target] = $row->{$column} ?? null;
            }
            // Later rows replace earlier ones, so the newest row of a SKU wins.
            $out[$this->skuKey((string) $row->sku)] = $item;
        });

        return $out;
    }

    /**
     * Title, price and stock of a SKU from our masters, for the cells the marketplace gave nothing for (its API sync has
     * no row for the SKU, or the marketplace has no sync here): the Title Master title (150 / 100 / 80 / 60), the Std Prc of
     * the pricing pages (amazon_data_view.STANDARD_PRICE) and the inventory of the CP Master listing row.
     *
     * @param  iterable<int, object>  $listing
     * @return array<string, array{title?: string, price?: float, stock?: float}>
     */
    protected function masterRowValues(iterable $listing): array
    {
        $out = [];
        $skus = [];
        foreach ($listing as $item) {
            $sku = trim((string) ($item->sku ?? ''));
            if ($sku === '' || stripos($sku, 'PARENT') !== false) {
                continue;
            }
            $key = $this->skuKey($sku);
            $skus[$key] = $sku;
            if (isset($item->INV) && is_numeric($item->INV)) {
                $out[$key]['stock'] = (float) $item->INV;
            }
        }
        if ($skus === []) {
            return $out;
        }

        try {
            if (Schema::hasTable('product_master')) {
                $titleColumns = array_values(array_filter(['title150', 'title100', 'title80', 'title60'], static fn ($c) => Schema::hasColumn('product_master', $c)));
                if ($titleColumns !== []) {
                    foreach (array_chunk(array_values($skus), 500) as $chunk) {
                        foreach (DB::table('product_master')->whereIn('sku', $chunk)->get(array_merge(['sku'], $titleColumns)) as $row) {
                            foreach ($titleColumns as $column) {
                                $title = trim((string) ($row->{$column} ?? ''));
                                if ($title !== '' && strcasecmp($title, (string) $row->sku) !== 0) {
                                    $out[$this->skuKey((string) $row->sku)]['title'] = $title;
                                    break;
                                }
                            }
                        }
                    }
                }
            }
            foreach (array_chunk(array_values($skus), 500) as $chunk) {
                foreach (\App\Models\AmazonDataView::whereIn('sku', $chunk)->get(['sku', 'value']) as $row) {
                    $val = is_array($row->value) ? $row->value : (json_decode((string) ($row->value ?? ''), true) ?: []);
                    $std = $val['STANDARD_PRICE'] ?? null;
                    if (is_numeric($std) && (float) $std > 0) {
                        $out[$this->skuKey((string) $row->sku)]['price'] = round((float) $std, 2);
                    }
                }
            }
        } catch (\Throwable $e) {
            // the cells simply stay blank
        }

        return $out;
    }

    // ---- Categories: kept in the app. Pick one that is already in use, or type a new one. ----

    /**
     * GET {base}/ebay-categories?q=
     * The categories already in use (this page's tabs, CAT-5C, the Product Master category), filtered by the search. A
     * typed name that is not in the list is offered as a new category.
     */
    public function ebayCategories(Request $request)
    {
        $this->ensureTables();
        if ($this->isLinked()) {
            return $this->linkedCategoryList($request);
        }
        $query = trim((string) $request->query('q', ''));
        $found = [];
        $add = function (string $path) use (&$found): void {
            $path = trim($path);
            if ($path !== '') {
                $found[mb_strtolower($path)] ??= $path;
            }
        };
        if (Schema::hasTable($this->t('item_specifics'))) {
            foreach (DB::table($this->t('item_specifics'))->whereNotNull('category_path')->distinct()->pluck('category_path') as $path) {
                $add((string) $path);
            }
        }
        if (Schema::hasTable('category_masters')) {
            if (Schema::hasColumn('category_masters', 'category_5c')) {
                foreach (DB::table('category_masters')->whereNotNull('category_5c')->distinct()->pluck('category_5c') as $path) {
                    $add((string) $path);
                }
            }
        }
        if (Schema::hasTable('product_categories') && Schema::hasColumn('product_categories', 'category_name')) {
            foreach (DB::table('product_categories')->pluck('category_name') as $path) {
                $add((string) $path);
            }
        }

        $tokens = array_values(array_filter(preg_split('/\s+/', mb_strtolower($query)) ?: []));
        $results = [];
        foreach ($found as $hay => $path) {
            $ok = true;
            foreach ($tokens as $token) {
                if (! str_contains($hay, $token)) {
                    $ok = false;
                    break;
                }
            }
            if ($ok) {
                $results[] = ['id' => substr(md5($hay), 0, 12), 'path' => $path];
            }
        }
        usort($results, static fn ($a, $b) => strcasecmp($a['path'], $b['path']));
        $total = count($results);
        $results = array_slice($results, 0, 200);
        if ($query !== '' && ! isset($found[mb_strtolower($query)])) {
            array_unshift($results, ['id' => 'new', 'path' => $query]);
        }

        return response()->json([
            'success' => true,
            'results' => $results,
            'total' => $total,
            'fetched_at' => '',
            'note' => $query !== '' && ! isset($found[mb_strtolower($query)]) ? 'The first row creates "'.$query.'" as a new category.' : '',
        ]);
    }

    /**
     * POST {base}/change-category
     * Moves the SKUs to the category in the app (the stored copy of each SKU decides its tab). The category is kept
     * as it is typed; the item specifics already stored stay.
     */
    public function changeCategory(Request $request)
    {
        $this->ensureTables();
        if ($this->isLinked()) {
            $blocked = $this->linkedPrepareCategoryChange($request);
            if ($blocked !== null) {
                return $blocked;
            }
        }
        $data = $request->validate([
            'skus' => 'required|array|min:1|max:5000',
            'skus.*' => 'required|string|max:191',
            'category_id' => 'required|string|max:64',
            'category_path' => 'required|string|max:500',
        ]);
        $path = trim((string) $data['category_path']);
        if ($path === '') {
            return response()->json(['success' => false, 'message' => 'Choose or type a category.'], 422);
        }
        $path = mb_substr($path, 0, 500);
        $skus = array_values(array_unique(array_filter(array_map('trim', $data['skus']))));
        $now = now();
        $pulls = 0;
        $results = [];

        DB::transaction(function () use ($skus, $path, $now, &$pulls, &$results) {
            foreach ($skus as $sku) {
                $key = $this->skuKey($sku);
                $payload = ['category_path' => $path, 'updated_at' => $now];
                if (DB::table($this->t('item_specifics'))->where('sku', $key)->exists()) {
                    DB::table($this->t('item_specifics'))->where('sku', $key)->update($payload);
                } else {
                    DB::table($this->t('item_specifics'))->insert($payload + ['sku' => $key, 'specifics' => json_encode([]), 'created_at' => $now]);
                }
                $pulls++;
                $results[] = ['sku' => $sku, 'ebay' => 'not_live', 'message' => 'Changed in the app.'];
            }
        });

        return response()->json([
            'success' => true,
            'skus' => count($skus),
            'failed' => 0,
            'results' => $results,
            'category_master_rows' => 0,
            'pull_rows' => $pulls,
            'category_id' => (string) $data['category_id'],
            'category_path' => $path,
        ]);
    }

    // ---- Delete Column: in the app only. ----

    /**
     * POST {base}/delete-specific
     * Removes the column from the open category tab (added column and Source Data link) and its value from the stored
     * copy of each SKU sent. Nothing is changed on the marketplace.
     */
    public function deleteSpecific(Request $request)
    {
        $this->ensureTables();
        $this->rememberCopyRemoved($request);
        $validated = $request->validate([
            'name' => 'nullable|string|max:191',
            'names' => 'nullable|array|max:500',
            'names.*' => 'required|string|max:191',
            'category' => 'nullable|string|max:500',
            'items' => 'nullable|array|max:50',
            'items.*.sku' => 'required|string|max:191',
            'items.*.item_id' => 'nullable|string|max:191',
        ]);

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

        if (array_key_exists('category', $validated)) {
            $hash = $this->categoryHash((string) $validated['category']);
            DB::table($this->t('extra_columns'))->where('category_hash', $hash)->whereIn('name_key', $wantedKeys)->delete();
            DB::table($this->t('column_sources'))->where('category_hash', $hash)->whereIn('column_key', $wantedKeys)->delete();
            Cache::forget($this->cacheKey('column_options'));
        }

        $results = [];
        foreach ((array) ($validated['items'] ?? []) as $entry) {
            $sku = trim((string) $entry['sku']);
            $key = $this->skuKey($sku);
            DB::table($this->t('pending_specifics'))->where('sku', $key)->whereIn('name_key', $wantedKeys)->delete();
            $stored = DB::table($this->t('item_specifics'))->where('sku', $key)->first();
            $decoded = $stored ? json_decode((string) $stored->specifics, true) : [];
            $decoded = is_array($decoded) ? $decoded : [];
            $changed = false;
            foreach (array_keys($decoded) as $storedName) {
                if (in_array($this->aspectKey((string) $storedName), $wantedKeys, true)) {
                    unset($decoded[$storedName]);
                    $changed = true;
                }
            }
            if ($changed) {
                DB::table($this->t('item_specifics'))->where('sku', $key)->update([
                    'specifics' => json_encode($decoded, JSON_UNESCAPED_UNICODE),
                    'updated_at' => now(),
                ]);
            }
            $results[] = ['sku' => $sku, 'status' => 'app_only', 'message' => 'Removed in the app.'];
        }

        return response()->json(['success' => true, 'results' => $results]);
    }

    // ---- No live listing change from this page. ----

    public function pushSpecifics(Request $request)
    {
        return response()->json([
            'success' => false,
            'message' => $this->cfg()['label'].' has no live item-specifics push from this page. Use Export CSV, and upload the file in the '.$this->cfg()['site'].' seller portal.',
        ], 422);
    }

    public function saveNrReq(Request $request)
    {
        if (! is_string($this->cfg()['dataView']) || ! class_exists($this->cfg()['dataView'])) {
            return response()->json(['success' => false, 'message' => 'REQ / NRL is not stored for '.$this->cfg()['label'].' (every SKU is REQ).'], 422);
        }

        return parent::saveNrReq($request);
    }

    public function syncFromMain()
    {
        return response()->json(['success' => false, 'message' => 'This page has no main page to follow.'], 422);
    }

    // ---- Macy's: the categories and columns are Macy's own (API or the template sheet), chosen parent wise ----

    private ?ChannelCategoryCatalog $catalogMemo = null;

    /** @var array<string, list<string>> */
    private array $linkedColumnMemo = [];

    /** True for a marketplace whose Item Data page shares its data with Marketplace Export (Macy's, Best Buy, Doba ...). */
    private function isLinked(): bool
    {
        return ChannelItemData::isExportLinked($this->cfg()['key']);
    }

    private function channelKey(): string
    {
        return $this->cfg()['key'];
    }

    private function channelLabel(): string
    {
        return $this->cfg()['label'];
    }

    private function catalog(): ChannelCategoryCatalog
    {
        return $this->catalogMemo ??= new ChannelCategoryCatalog;
    }

    private ?LinkedItemDataService $linkedDataMemo = null;

    private bool $suggestedOnce = false;

    private function linkedData(): LinkedItemDataService
    {
        return $this->linkedDataMemo ??= new LinkedItemDataService($this->catalog(), app(MarketplaceExportService::class), $this->channelKey());
    }

    /**
     * Macy's: Brand / MPN / Model / Manufacturer / Country of Origin carry the same fixed values as eBay 1 Data, and a blank
     * column takes the value eBay 1 Data or Amz Data holds for the column of the same name.
     */
    protected function fillSpecificsFromElsewhere(array $specifics, string $skuKey, string $sku = '', string $category = ''): array
    {
        if (! $this->isLinked()) {
            // A marketplace without a category catalog: its blank columns still take the fixed values and the value of
            // the column of the same name on eBay 1 Data / Amz Data.
            return $specifics === [] ? $specifics : $this->linkedData()->enrichNames($specifics, $skuKey, $sku);
        }
        if ($category === '') {
            return $specifics;
        }

        return $this->linkedData()->enrich($specifics, $skuKey, $sku, $category);
    }

    /** True once Macy's categories were loaded (sheet or API). Until then the page keeps its old categories. */
    private function linkedCatalogReady(): bool
    {
        if (! $this->isLinked()) {
            return false;
        }
        if ($this->channelKey() === 'doba' && $this->catalog()->ready()) {
            // Doba: the page's categories are the ones Doba holds for your products (kept up to date every few minutes).
            \Illuminate\Support\Facades\Cache::remember('doba_item_categories_synced_v1', 300, function () {
                try {
                    return $this->catalog()->fetchTree('doba')['count'];
                } catch (\Throwable) {
                    return 0;
                }
            });
            $this->catalog()->forget();
        }
        if ($this->catalog()->all($this->channelKey()) === []) {
            try {
                $this->linkedData()->importExistingTemplate(); // the template already uploaded on Marketplace Export
            } catch (\Throwable) {
                // The page keeps its own categories until a sheet is uploaded here.
            }
        }

        return $this->catalog()->all($this->channelKey()) !== [];
    }

    /** Every SKU of a Macy's category shows the columns Macy's requires for it, blank until its value is known. */
    protected function withChannelColumns(array $specifics, string $category, ?array $live): array
    {
        if ($category === '' || ! $this->isLinked()) {
            return $specifics;
        }
        if (! isset($this->linkedColumnMemo[$category])) {
            $this->linkedColumnMemo[$category] = array_values(array_map(
                static fn ($f) => $f['name'],
                array_filter($this->catalog()->fields($this->channelKey(), $category), static fn ($f) => $f['req'] === 'R')
            ));
        }
        if ($this->linkedColumnMemo[$category] === []) {
            return $specifics;
        }
        $have = [];
        foreach (array_keys($specifics) as $name) {
            $have[$this->aspectKey((string) $name)] = true;
        }
        foreach ($this->linkedColumnMemo[$category] as $name) {
            if (! isset($have[$this->aspectKey($name)])) {
                $specifics[$name] = '';
            }
        }

        return $specifics;
    }

    /** Macy's category of each SKU: stored here, else Macy's live category, else the category of its parent's SKUs. */
    protected function categoriesBySku(iterable $listing): array
    {
        if ($this->linkedCatalogReady()) {
            if (! $this->suggestedOnce) {
                $this->suggestedOnce = true;
                try {
                    $this->linkedData()->suggestMissing($listing); // SKUs without a category: the best fit by title
                } catch (\Throwable) {
                    // the SKUs just stay without a category
                }
            }

            return $this->linkedData()->categoriesBySku($listing);
        }

        return parent::categoriesBySku($listing);
    }

    /** A stored category that Macy's does not have (old CAT-5C names) is not shown as a tab; the SKU needs a real one. */
    protected function pulledSpecificsBySku(): array
    {
        $out = parent::pulledSpecificsBySku();
        if (! $this->linkedCatalogReady()) {
            return $out;
        }
        foreach ($out as $key => $row) {
            $path = (string) ($row['category_path'] ?? '');
            if ($path !== '') {
                $hit = $this->catalog()->find($this->channelKey(), $path);
                $out[$key]['category_path'] = $hit['path'] ?? '';
                // Doba: the flat sheet's "All products" is only a placeholder; the category Doba holds for the SKU
                // (doba_metrics.cat_id) decides instead. A category chosen by hand is kept.
                if ($this->channelKey() === 'doba' && $hit !== null
                    && $this->catalog()->norm($hit['path']) === $this->catalog()->norm(\App\Services\MarketplaceExport\ExportTemplateParser::SINGLE_CATEGORY)) {
                    $out[$key]['category_path'] = '';
                }
            }
        }

        return $out;
    }

    /** The column picker also offers every column Macy's defines (the optional ones too). */
    public function columnOptions()
    {
        $response = parent::columnOptions();
        if (! $this->isLinked() || ! $this->catalog()->ready()) {
            return $response;
        }
        $payload = $response->getData(true);
        $names = (array) ($payload['columns'] ?? []);
        $seen = [];
        foreach ($names as $name) {
            $seen[$this->aspectKey((string) $name)] = true;
        }
        foreach (DB::table('channel_item_categories')->where('channel', $this->channelKey())->whereNotNull('fields')->pluck('fields') as $json) {
            foreach ((array) json_decode((string) $json, true) as $f) {
                $name = trim((string) ($f['name'] ?? ''));
                $key = $this->aspectKey($name);
                if ($name !== '' && $key !== '' && ! isset($seen[$key])) {
                    $seen[$key] = true;
                    $names[] = $name;
                }
            }
        }
        usort($names, static fn ($a, $b) => strcasecmp((string) $a, (string) $b));

        return response()->json(['success' => true, 'columns' => array_values($names)]);
    }

    private function linkedCategoryList(Request $request)
    {
        $query = mb_strtolower(trim((string) $request->query('q', '')));
        $tokens = array_values(array_filter(preg_split('/\s+/', $query) ?: []));
        $rows = $this->catalog()->all($this->channelKey());
        $results = [];
        foreach ($rows as $row) {
            $hay = mb_strtolower($row['path']);
            $ok = true;
            foreach ($tokens as $token) {
                if (! str_contains($hay, $token)) {
                    $ok = false;
                    break;
                }
            }
            if ($ok) {
                $results[] = ['id' => $row['code'] !== '' ? $row['code'] : (string) $row['id'], 'path' => $row['path']];
            }
        }
        $total = count($results);

        return response()->json([
            'success' => true,
            'results' => array_slice($results, 0, 300),
            'total' => $total,
            'fetched_at' => '',
            'note' => $rows === []
                ? 'No '.$this->channelLabel().' categories yet. Use "'.$this->channelLabel().' sheet" to upload the template'.($this->catalog()->hasApi($this->channelKey()) ? ', or "Categories from API" to read them from the API' : '').'.'
                : 'Only '.$this->channelLabel()."'s own categories can be chosen. The category applies to every SKU under the same parent.",
        ]);
    }

    /**
     * Change Category on this page: only a category Macy's has, and always for the whole parent (every SKU that shares
     * the parent of a chosen SKU). Returns an error response, or null after rewriting the request.
     */
    private function linkedPrepareCategoryChange(Request $request)
    {
        $catalog = $this->catalog();
        if ($catalog->all($this->channelKey()) === []) {
            return response()->json(['success' => false, 'message' => $this->channelLabel().' categories are not loaded yet. Use "'.$this->channelLabel().' sheet" to upload the template'.($catalog->hasApi($this->channelKey()) ? ', or "Categories from API" to read them from the API' : '').'.'], 422);
        }
        $hit = $catalog->find($this->channelKey(), (string) $request->input('category_path', ''))
            ?? $catalog->findLoose($this->channelKey(), (string) $request->input('category_id', ''));
        if ($hit === null) {
            return response()->json(['success' => false, 'message' => 'Pick a category from the '.$this->channelLabel()." list. A typed name that is not in it is not accepted."], 422);
        }
        if (! $hit['has_fields']) {
            try {
                $catalog->fetchFields($this->channelKey(), $hit['id']);
            } catch (\Throwable) {
                // The columns can still be loaded later with "All fields".
            }
        }
        $request->merge([
            'category_path' => $hit['path'],
            'category_id' => $hit['code'] !== '' ? $hit['code'] : (string) $hit['id'],
            'skus' => $this->linkedWithSiblings((array) $request->input('skus', [])),
        ]);

        return null;
    }

    /**
     * The SKUs plus every other SKU that has the same parent.
     *
     * @param  array<int, mixed>  $skus
     * @return list<string>
     */
    private function linkedWithSiblings(array $skus): array
    {
        $parentOf = [];
        $kids = [];
        foreach ($this->listingRows() as $item) {
            $sku = trim((string) ($item->sku ?? ''));
            if ($sku === '' || stripos($sku, 'PARENT') !== false) {
                continue;
            }
            $parent = $this->skuKey((string) ($item->parent ?? ''));
            $parentOf[$this->skuKey($sku)] = $parent;
            if ($parent !== '') {
                $kids[$parent][] = $sku;
            }
        }
        $out = [];
        foreach ($skus as $sku) {
            $sku = trim((string) $sku);
            if ($sku === '') {
                continue;
            }
            $out[$sku] = true;
            $parent = $parentOf[$this->skuKey($sku)] ?? '';
            foreach ($kids[$parent] ?? [] as $child) {
                $out[$child] = true;
            }
        }

        return array_slice(array_map('strval', array_keys($out)), 0, 5000);
    }

    /** POST {base}/import-template — the marketplace's template sheet: its categories and column heads become this page's. */
    public function linkedImportTemplate(Request $request)
    {
        $request->validate(['file' => 'required|file|extensions:xlsx,xlsm|max:20480']);
        if (! $this->catalog()->ready() || ! \Illuminate\Support\Facades\Schema::hasTable('export_templates')) {
            return response()->json(['success' => false, 'message' => 'Run php artisan migrate first (tables of the marketplace export are missing).'], 500);
        }
        // The same template as on Marketplace Export: an already uploaded one of this marketplace is replaced under its own name.
        $export = app(MarketplaceExportService::class);
        $name = $this->channelLabel();
        foreach ($export->templateList() as $t) {
            if ((ChannelItemData::forTemplate((string) $t['key'])['key'] ?? '') === $this->channelKey()) {
                $name = (string) $t['name'];
                break;
            }
        }
        $request->merge(['name' => $name]);
        $response = app(MarketplaceExportController::class)->uploadTemplate($request);
        if ($response->getStatusCode() >= 400) {
            return $response;
        }
        $tpl = $export->template((string) ($response->getData(true)['key'] ?? ''));
        if ($tpl === null) {
            return response()->json(['success' => false, 'message' => 'The template was saved but could not be read back.'], 500);
        }
        $result = $this->catalog()->importSheet($this->channelKey(), $tpl);

        return response()->json([
            'success' => true,
            'categories' => $result['categories'],
            'columns' => $result['columns'],
            'message' => $this->channelLabel().' sheet read: '.$result['categories'].' categories, '.count($tpl['fields']).' column heads.',
        ]);
    }

    /**
     * GET {base}/category-field-targets — "Categories from API": reads the category tree from the marketplace API (when it
     * answers), then lists the categories in use (and the sheet categories) so each one's columns can be loaded.
     */
    public function linkedFieldTargets()
    {
        $this->ensureTables();
        $catalog = $this->catalog();
        if (! $catalog->ready()) {
            return response()->json(['success' => false, 'message' => 'Run php artisan migrate first (table channel_item_categories is missing).'], 500);
        }
        @set_time_limit(300);
        $tree = $catalog->fetchTree($this->channelKey());
        if ($catalog->all($this->channelKey()) === []) {
            return response()->json(['success' => false, 'message' => ($tree['error'] !== '' ? $tree['error'] : 'No '.$this->channelLabel().' categories yet.').' Upload the '.$this->channelLabel().' sheet instead.'], 422);
        }

        $inUse = [];
        foreach ($this->linkedData()->categoriesBySku($this->listingRows()) as $path) {
            $inUse[mb_strtolower($path)] = true;
        }
        $categories = [];
        foreach ($catalog->all($this->channelKey()) as $row) {
            if ($row['source'] === 'sheet' || isset($inUse[mb_strtolower($row['path'])])) {
                $categories[] = ['id' => $row['id'], 'path' => $row['path']];
            }
        }

        return response()->json([
            'success' => true,
            'categories' => $categories,
            'tree_count' => $tree['count'],
            'tree_error' => $tree['error'],
        ]);
    }

    /** POST {base}/load-attributes { category_ids: [..] } — loads the columns of up to 3 Macy's categories. */
    public function linkedLoadFields(Request $request)
    {
        $data = $request->validate([
            'category_ids' => 'required|array|min:1|max:3',
            'category_ids.*' => 'required|integer|min:1',
        ]);
        @set_time_limit(300);
        $results = [];
        foreach ($data['category_ids'] as $id) {
            $r = $this->catalog()->fetchFields($this->channelKey(), (int) $id);
            $results[] = ['id' => (int) $id, 'ok' => $r['ok'], 'columns' => $r['columns'], 'message' => $r['message']];
        }

        return response()->json(['success' => true, 'results' => $results]);
    }

    /**
     * POST {base}/fill-masters { items: [{sku, category}] } — fills the blank Macy's cells of up to 10 SKUs from the
     * masters (title, UPC, brand, description, bullets, images, dimensions ...). Values already there are kept.
     */
    public function linkedFillMasters(Request $request)
    {
        $this->ensureTables();
        $data = $request->validate([
            'items' => 'required|array|min:1|max:10',
            'items.*.sku' => 'required|string|max:191',
            'items.*.category' => 'nullable|string|max:500',
        ]);
        @set_time_limit(300);
        $skus = [];
        $categories = [];
        foreach ($data['items'] as $item) {
            $hit = $this->catalog()->find($this->channelKey(), (string) ($item['category'] ?? ''));
            $sku = trim((string) $item['sku']);
            $skus[] = $sku;
            if ($hit !== null) {
                $categories[$this->skuKey($sku)] = $hit['path'];
            }
        }
        $result = $this->linkedData()->fill($skus, $categories);

        return response()->json(['success' => true] + $result);
    }
}
