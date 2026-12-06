<?php

namespace App\Http\Controllers\MarketPlace;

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
        'macys' => \App\Models\MacyMetric::class,
        'faire' => \App\Models\FaireMetric::class,
        'neweggb2c' => \App\Models\NeweggMetric::class,
        'neweggb2b' => \App\Models\NeweggMetric::class,
        'aliexpress' => \App\Models\AliexpressMetric::class,
        'alibaba' => \App\Models\AlibabaMetric::class,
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
            'hide' => ['ebay_l7', 'l7_views', 'l1_views', 'organic_clicks'],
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
            'ebay_stock' => $pick(['stock', 'quantity', 'qty', 'inventory', 'available_quantity', 'inventory_quantity'], '/(stock|quantity)$/'),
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

    // ---- Categories: kept in the app. Pick one that is already in use, or type a new one. ----

    /**
     * GET {base}/ebay-categories?q=
     * The categories already in use (this page's tabs, CAT-5C, the Product Master category), filtered by the search. A
     * typed name that is not in the list is offered as a new category.
     */
    public function ebayCategories(Request $request)
    {
        $this->ensureTables();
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
}
