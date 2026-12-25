<?php

namespace App\Services\MarketplaceExport;

use App\Support\Marketplace\AutomatedListingPage;
use App\Support\Marketplace\ChannelItemData;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Item Data page of a marketplace that shares its data with Marketplace Export (Macy's, Best Buy, Doba, TopDawg,
 * Purchasing Power): which category a SKU is in, the columns that category needs, and the values our masters can
 * already give for them.
 *
 *  - The category of a SKU: the one stored on the page, else (Macy's) the category the marketplace holds for the live
 *    offer, else the category of a SKU under the same parent. A marketplace with a single category (a flat template such
 *    as Doba's) puts every SKU in it. Always a category of the catalog.
 *  - A new active CP Master SKU is a row of the page by itself (the rows are the CP Master listing rows). syncNew() also
 *    gives it a stored row, its parent's category and every value the masters know, so only the missing fields stay red.
 *
 * One instance serves one marketplace; forChannel() gives the instance of another.
 */
class LinkedItemDataService
{
    private string $channel;

    public function __construct(
        private readonly ChannelCategoryCatalog $catalog,
        private readonly MarketplaceExportService $export,
        string $channel = 'macys',
    ) {
        $this->channel = $channel;
    }

    /** The service of another marketplace (its own table, catalog rows and export template). */
    public function forChannel(string $channel): static
    {
        if ($channel === $this->channel) {
            return $this;
        }
        $other = new static($this->catalog, $this->export, $channel);
        $other->sourceMemo = $this->sourceMemo;

        return $other;
    }

    public function channel(): string
    {
        return $this->channel;
    }

    public function table(): string
    {
        return 'cid_'.$this->channel.'_item_specifics';
    }

    public function ready(): bool
    {
        return Schema::hasTable($this->table());
    }

    /** The export template of this marketplace (uploaded on Marketplace Export), or null. */
    public function template(): ?array
    {
        return $this->export->template($this->templateKey());
    }

    /** Key of the uploaded export template that belongs to this marketplace (falls back to the channel key). */
    public function templateKey(): string
    {
        if ($this->templateKeyMemo === null) {
            $this->templateKeyMemo = $this->channel;
            foreach ($this->export->templateList() as $t) {
                if ((ChannelItemData::forTemplate((string) $t['key'])['key'] ?? '') === $this->channel) {
                    $this->templateKeyMemo = (string) $t['key'];
                    break;
                }
            }
        }

        return $this->templateKeyMemo;
    }

    private ?string $templateKeyMemo = null;

    /**
     * A page that has no categories yet takes them from the export template already uploaded on Marketplace Export.
     * Returns true when categories were loaded.
     */
    public function importExistingTemplate(): bool
    {
        if (! $this->catalog->ready() || $this->catalog->all($this->channel) !== []) {
            return false;
        }
        $tpl = $this->template();
        if ($tpl === null) {
            return false;
        }
        $this->catalog->importSheet($this->channel, $tpl);

        return $this->catalog->all($this->channel) !== [];
    }

    public function skuKey(string $sku): string
    {
        return strtoupper(trim(str_replace("\u{00a0}", ' ', $sku)));
    }

    /**
     * Macy's category path of each SKU (key = SKU key). Stored on the page first, then the live offer, then the parent.
     *
     * @param  iterable<int, object>  $listing
     * @return array<string, string>
     */
    public function categoriesBySku(iterable $listing): array
    {
        $byKey = [];
        if ($this->ready()) {
            foreach (DB::table($this->table())->whereNotNull('category_path')->where('category_path', '!=', '')->get(['sku', 'category_path']) as $row) {
                $hit = $this->catalog->find($this->channel, (string) $row->category_path);
                if ($hit !== null) {
                    $byKey[$this->skuKey((string) $row->sku)] = $hit['path'];
                }
            }
        }

        // A category chosen or suggested on Marketplace Export for this template counts too.
        if (Schema::hasTable('export_sku_data')) {
            $rows = DB::table('export_sku_data')->where('template_key', $this->templateKey())
                ->whereNotNull('category_code')->where('category_code', '!=', '')->get(['sku', 'category_code']);
            foreach ($rows as $row) {
                $key = $this->skuKey((string) $row->sku);
                $hit = $this->catalog->find($this->channel, (string) $row->category_code);
                if ($hit !== null && ! isset($byKey[$key])) {
                    $byKey[$key] = $hit['path'];
                }
            }
        }

        // Doba: the category Doba itself holds for the SKU (doba_metrics.cat_id, from Doba's product list). It replaces the
        // placeholder "All products"; a category chosen by hand on the page stays.
        if ($this->channel === 'doba' && Schema::hasTable('doba_metrics') && Schema::hasColumn('doba_metrics', 'cat_id')) {
            $placeholder = $this->catalog->norm(ExportTemplateParser::SINGLE_CATEGORY);
            foreach (DB::table('doba_metrics')->whereNotNull('cat_id')->where('cat_id', '!=', '')->get(['sku', 'cat_id']) as $row) {
                $key = $this->skuKey((string) $row->sku);
                if ($key === '' || (isset($byKey[$key]) && $this->catalog->norm($byKey[$key]) !== $placeholder)) {
                    continue;
                }
                $hit = $this->catalog->findLoose($this->channel, (string) $row->cat_id);
                if ($hit !== null) {
                    $byKey[$key] = $hit['path'];
                }
            }
        }

        // A marketplace with a single category (a flat template): every SKU is in it.
        $all = $this->catalog->all($this->channel);
        if (count($all) === 1) {
            $only = (string) $all[0]['path'];
            $out = [];
            foreach ($listing as $item) {
                $key = $this->skuKey((string) ($item->sku ?? ''));
                if ($key !== '') {
                    $out[$key] = $only;
                }
            }

            return $out;
        }

        if ($this->channel === 'macys' && Schema::hasTable('macys_price_data') && Schema::hasColumn('macys_price_data', 'category_code')) {
            $cols = array_values(array_filter(['sku', 'product_sku', 'category_code', 'category_label'], static fn ($c) => Schema::hasColumn('macys_price_data', $c)));
            $rows = DB::table('macys_price_data')->whereNotNull('category_code')->where('category_code', '!=', '')->orderBy('id')->get($cols);
            foreach ($rows as $row) {
                $hit = $this->catalog->findLoose($this->channel, (string) $row->category_code, (string) ($row->category_label ?? ''));
                if ($hit === null) {
                    continue;
                }
                foreach (['sku', 'product_sku'] as $c) {
                    $k = $this->skuKey((string) ($row->{$c} ?? ''));
                    if ($k !== '' && ! isset($byKey[$k])) {
                        $byKey[$k] = $hit['path'];
                    }
                }
            }
        }

        $byParent = [];
        foreach ($listing as $item) {
            $key = $this->skuKey((string) ($item->sku ?? ''));
            $parent = $this->skuKey((string) ($item->parent ?? ''));
            if ($parent !== '' && isset($byKey[$key]) && ! isset($byParent[$parent])) {
                $byParent[$parent] = $byKey[$key];
            }
        }
        $out = $byKey;
        foreach ($listing as $item) {
            $key = $this->skuKey((string) ($item->sku ?? ''));
            $parent = $this->skuKey((string) ($item->parent ?? ''));
            if (! isset($out[$key]) && $parent !== '' && isset($byParent[$parent])) {
                $out[$key] = $byParent[$parent];
            }
        }

        if ($this->channel === 'doba') {
            // A SKU Doba has no category for yet (not listed) stays in the flat sheet's own category.
            // A SKU not on Doba yet gets the Doba category that fits it (its siblings' category, else the best title match).
            $missing = [];
            foreach ($listing as $item) {
                $key = $this->skuKey((string) ($item->sku ?? ''));
                if ($key !== '' && ! isset($out[$key])) {
                    $missing[$key] = trim((string) ($item->sku ?? ''));
                }
            }
            if ($missing !== []) {
                try {
                    $suggested = app(\App\Services\DobaApiService::class)->suggestCategoriesForSkus(array_values($missing));
                    foreach ($missing as $key => $rawSku) {
                        $cat = $suggested[strtoupper($rawSku)] ?? null;
                        if ($cat === null || $cat['name'] === '') {
                            continue;
                        }
                        $hit = $this->catalog->findLoose($this->channel, $cat['id']);
                        if ($hit === null) {
                            $this->catalog->ensureDobaCategory($cat['id'], $cat['name']);
                            $hit = $this->catalog->findLoose($this->channel, $cat['id']);
                        }
                        if ($hit !== null) {
                            $out[$key] = $hit['path'];
                        }
                    }
                } catch (\Throwable) {
                    // the SKUs just stay in the flat sheet's category
                }
            }

            $flat = $this->catalog->find($this->channel, ExportTemplateParser::SINGLE_CATEGORY);
            if ($flat !== null) {
                foreach ($listing as $item) {
                    $key = $this->skuKey((string) ($item->sku ?? ''));
                    if ($key !== '' && ! isset($out[$key])) {
                        $out[$key] = $flat['path'];
                    }
                }
            }
        }

        return $out;
    }

    /**
     * A SKU without a category gets the one that fits its title best (one per parent, every child shares it), stored on
     * the page. Only for a marketplace with several categories and no source of its own for them (Purchasing Power ...).
     * A category that is already there is never changed.
     *
     * @param  iterable<int, object>  $listing
     * @return int  groups (parents) that got a category
     */
    public function suggestMissing(iterable $listing): int
    {
        $all = $this->catalog->all($this->channel);
        if (! $this->ready() || count($all) < 2) {
            return 0;
        }
        $paths = array_values(array_map(static fn ($c) => (string) $c['path'], $all));
        $have = $this->categoriesBySku($listing);

        $titles = [];
        $cols = array_values(array_filter(['title150', 'title100', 'title80', 'title60'], static fn ($c) => Schema::hasColumn('product_master', $c)));
        foreach (DB::table('product_master')->whereNotNull('sku')->get(array_merge(['sku'], $cols)) as $row) {
            foreach ($cols as $c) {
                if (trim((string) ($row->$c ?? '')) !== '') {
                    $titles[$this->skuKey((string) $row->sku)] = trim((string) $row->$c);
                    break;
                }
            }
        }

        $groups = [];
        foreach ($listing as $item) {
            $sku = trim((string) ($item->sku ?? ''));
            if ($sku === '' || stripos($sku, 'PARENT') !== false) {
                continue;
            }
            $key = $this->skuKey($sku);
            $parent = trim((string) ($item->parent ?? ''));
            $group = ($parent !== '' && stripos($parent, 'PARENT') !== 0) ? 'p:'.$this->skuKey($parent) : 's:'.$key;
            $groups[$group]['skus'][] = $sku;
            $groups[$group]['has'] = ($groups[$group]['has'] ?? false) || (($have[$key] ?? '') !== '');
            if (isset($titles[$key]) && count($groups[$group]['titles'] ?? []) < 3) {
                $groups[$group]['titles'][] = $titles[$key];
            }
        }

        $done = 0;
        foreach ($groups as $g) {
            if ($g['has'] || empty($g['titles'])) {
                continue;
            }
            $cat = $this->export->suggestCategory(implode(' ', $g['titles']), $paths);
            if ($cat === null) {
                continue;
            }
            $this->storeCategory($g['skus'], $cat);
            $done++;
        }

        return $done;
    }

    /**
     * The category every product SKU has on the Macy's Data page (for the export page, which shares it).
     *
     * @param  list<array{sku: string, parent: string}>  $products
     * @return array<string, string>  SKU key => category path
     */
    public function categoriesForProducts(array $products): array
    {
        return $this->categoriesBySku(array_map(static fn ($p) => (object) ['sku' => $p['sku'], 'parent' => $p['parent']], $products));
    }

    /**
     * Stores the category of SKUs on the Macy's Data page (empty = remove the stored one).
     *
     * @param  list<string>  $skus
     */
    public function storeCategory(array $skus, string $category): void
    {
        if (! $this->ready()) {
            return;
        }
        $now = now();
        foreach (array_unique(array_map(fn ($s) => $this->skuKey((string) $s), $skus)) as $key) {
            if ($key === '') {
                continue;
            }
            if (DB::table($this->table())->where('sku', $key)->exists()) {
                DB::table($this->table())->where('sku', $key)->update(['category_path' => $category !== '' ? $category : null, 'updated_at' => $now]);
            } elseif ($category !== '') {
                DB::table($this->table())->insert(['sku' => $key, 'category_path' => $category, 'specifics' => '{}', 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    /**
     * Fills the blank cells of the Macy's columns of each SKU from our masters (title, UPC, brand, description,
     * bullets, images, dimensions ... through the mapping of the export template). A value that is already there is kept.
     *
     * @param  list<string>  $skus
     * @param  array<string, string>  $categories  SKU key => category path (from categoriesBySku)
     * @return array{filled: int, skus: int, skipped: int}
     */
    public function fill(array $skus, array $categories): array
    {
        $tpl = $this->template();
        if ($tpl === null || ! $this->ready()) {
            return ['filled' => 0, 'skus' => 0, 'skipped' => count($skus)];
        }
        $mapping = $this->export->mapping($this->templateKey());
        $inTemplate = array_flip(array_map('strval', $tpl['categories']));
        $filled = 0;
        $touched = 0;
        $skipped = 0;
        $fieldsMemo = [];

        foreach ($skus as $sku) {
            $key = $this->skuKey($sku);
            $category = $categories[$key] ?? '';
            if ($category === '') {
                $skipped++;

                continue;
            }
            $fieldsMemo[$category] ??= $this->catalog->fields($this->channel, $category);
            $columns = $fieldsMemo[$category];
            if ($columns === []) {
                $skipped++;

                continue;
            }

            $stored = DB::table($this->table())->where('sku', $key)->first();
            $specifics = $stored ? (json_decode((string) $stored->specifics, true) ?: []) : [];
            $specifics = is_array($specifics) ? $specifics : [];

            $master = $this->export->masterValues($sku);
            $resolved = $this->export->resolve($tpl, isset($inTemplate[$category]) ? $category : '', $mapping, [], $master);
            $options = $this->optionsByLabel();
            $have = [];
            foreach ($specifics as $name => $value) {
                if (trim((string) (is_scalar($value) ? $value : '')) !== '') {
                    $have[$this->aspectKey((string) $name)] = (string) $name;
                }
            }
            $before = $specifics;

            // Every column of the category, required or optional, that has a value somewhere is filled; a column nobody
            // has a value for stays as it is. A value already typed is never replaced.
            foreach ($columns as $column) {
                $k = $this->aspectKey($column['name']);
                // MSRP always follows the Std Prc of /macys-pricing; every other column keeps what it already has.
                $follows = $k === 'msrp' && $this->export->standardPrice($sku) !== null;
                if (isset($have[$k]) && ! $follows) {
                    continue;
                }
                $r = $resolved[$column['code']] ?? null;
                $value = '';
                if ($r !== null && ! $r['applicable']) {
                    continue;
                }
                if ($r !== null && $r['value'] !== '') {
                    if ($r['invalid']) {
                        continue;
                    }
                    $value = $r['value'];
                } else {
                    // The export mapping gives nothing for this column: the master value whose name fits the column head.
                    $masterKey = $this->masterKeyForName($column['name']);
                    $raw = $masterKey !== null ? trim((string) ($master[$masterKey] ?? '')) : '';
                    if ($raw !== '') {
                        $choices = $options[$k] ?? [];
                        $value = $choices !== [] ? (string) ($this->pickOption($choices, $raw) ?? '') : $raw;
                    }
                }
                if ($value === '') {
                    continue;
                }
                $target = $have[$k] ?? $column['name'];
                if ($follows && trim((string) ($specifics[$target] ?? '')) === $value) {
                    continue;
                }
                $specifics[$target] = $value;
            }

            // Fixed values (Brand, MPN / Model, Manufacturer, Country of Origin) and the value eBay 1 Data / Amz Data hold
            // for a column of the same head, for what is still blank.
            $specifics = $this->enrich($specifics, $key, $sku, $category);

            $changed = 0;
            foreach ($specifics as $name => $value) {
                if (($before[$name] ?? null) !== $value) {
                    $changed++;
                }
            }

            $payload = ['specifics' => json_encode($specifics, JSON_UNESCAPED_UNICODE), 'updated_at' => now()];
            if ($stored) {
                if ($changed > 0) {
                    DB::table($this->table())->where('sku', $key)->update($payload);
                }
            } else {
                DB::table($this->table())->insert($payload + ['sku' => $key, 'category_path' => $category, 'created_at' => now()]);
            }
            if ($changed > 0) {
                $filled += $changed;
                $touched++;
            }
        }

        return ['filled' => $filled, 'skus' => $touched, 'skipped' => $skipped];
    }

    /**
     * New active CP Master SKUs (no stored row yet): stored with their category and filled from the masters.
     *
     * @return array{new: int, filled: int, skus: int, no_category: int}
     */
    public function syncNew(int $limit = 200): array
    {
        if (! $this->ready()) {
            return ['new' => 0, 'filled' => 0, 'skus' => 0, 'no_category' => 0];
        }
        $listing = AutomatedListingPage::rows($this->channel, false, false);
        $this->suggestMissing($listing);
        $categories = $this->categoriesBySku($listing);
        // A row that only holds a category (no values yet) is still new: its cells get filled.
        $known = array_flip(array_map(
            fn ($s) => $this->skuKey((string) $s),
            DB::table($this->table())->whereNotNull('specifics')->whereNotIn('specifics', ['', '{}', '[]'])->pluck('sku')->all()
        ));

        $new = [];
        foreach ($listing as $item) {
            $sku = trim((string) ($item->sku ?? ''));
            if ($sku === '' || stripos($sku, 'PARENT') !== false || isset($known[$this->skuKey($sku)])) {
                continue;
            }
            $new[] = $sku;
        }
        $total = count($new);
        $new = array_slice($new, 0, max(1, $limit));

        $noCategory = 0;
        foreach ($new as $sku) {
            if (($categories[$this->skuKey($sku)] ?? '') === '') {
                $noCategory++;
            }
        }
        $result = $this->fill($new, $categories);

        return ['new' => $total, 'filled' => $result['filled'], 'skus' => $result['skus'], 'no_category' => $noCategory];
    }

    private function aspectKey(string $name): string
    {
        return strtolower(preg_replace('/[^a-z0-9]+/i', '', $name) ?? $name);
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Fixed values and values taken from eBay 1 Data / Amz Data
    // ---------------------------------------------------------------------------------------------------------------

    /** Fields that carry the same value on every SKU, as on eBay 1 Data (every spelling of the column name). */
    private const FIXED_ALWAYS = [
        'brand' => ['brand', 'brandname'],
        'mpn' => ['mpn', 'model', 'modelnumber', 'modelname', 'modelno', 'partnumber', 'manufacturerpartnumber', 'mfrpartnumber', 'manufacturerpart', 'manufacturerpartno'],
    ];

    /** Fixed too, but a value that is already typed is kept (eBay 1 Data treats them the same way). */
    private const FIXED_BLANK = [
        'manufacturer' => ['manufacturer', 'manufacturername', 'maker'],
        'origin' => ['countryoforigin', 'countryregionoforigin', 'countryoforiginregion', 'countryofmanufacture', 'countryregionofmanufacture', 'countryofmanufacturer', 'origin'],
    ];

    /** Names the same field goes by on the marketplaces: the first of each group is the shared key. */
    private const FIELD_ALIASES = [
        'mpn' => ['manufacturerpartnumber', 'partnumber', 'mfrpartnumber', 'manufacturerpart', 'manufacturerpartno'],
        'model' => ['modelnumber', 'modelname', 'modelno'],
        'countryoforigin' => ['countryregionofmanufacture', 'countryofmanufacture', 'countryofmanufacturer', 'countryregionoforigin', 'madein'],
        'numberofitems' => ['numberinpack', 'itempackagequantity', 'unitcount', 'quantityinpack', 'packquantity', 'piececount'],
        'color' => ['colour', 'colorname', 'colorfamily'],
        'brand' => ['brandname'],
        'manufacturer' => ['manufacturername', 'maker'],
        'material' => ['materialtype', 'materialcomposition', 'productmaterial'],
        'itemweight' => ['weight', 'productweight'],
        'itemlength' => ['length', 'productlength'],
        'itemwidth' => ['width', 'productwidth'],
        'itemheight' => ['height', 'productheight'],
    ];

    /** @var array<string, array<string, array<string, string>>>|null */
    private ?array $sourceMemo = null;

    /** @var array<string, list<array{name: string, code: string, req: string}>> */
    private array $fieldsMemo = [];

    /** @var array<string, list<string>>|null  column label key => dropdown values of the template */
    private ?array $optionMemo = null;

    /** @var array<string, list<string>> */
    private array $keysMemo = [];

    /**
     * The Macy's columns of a SKU as the page and the export show them:
     *  - Brand and MPN / Model are always applied (Brand 5 Core, MPN and Model the SKU), Manufacturer (5 Core) and
     *    Country of Origin when blank - the rule of eBay 1 Data;
     *  - every other blank column takes the value eBay 1 Data, then Amz Data, holds for the column of the same name
     *    (only when it fits the dropdown of the column, if it has one).
     * A column that already has a value is never replaced by a source value.
     *
     * @param  array<string, mixed>  $specifics
     * @return array<string, mixed>
     */
    public function enrich(array $specifics, string $skuKey, string $sku, string $category): array
    {
        if ($category === '') {
            return $specifics;
        }
        $this->fieldsMemo[$category] ??= $this->catalog->fields($this->channel, $category);
        $fields = $this->fieldsMemo[$category];
        if ($fields === []) {
            return $specifics;
        }

        return $this->applyEnrich($specifics, $fields, $skuKey, $sku);
    }

    /**
     * Same rules for a marketplace with no category catalog: the columns are the ones the SKU already has.
     *
     * @param  array<string, mixed>  $specifics
     * @return array<string, mixed>
     */
    public function enrichNames(array $specifics, string $skuKey, string $sku): array
    {
        $fields = [];
        foreach (array_keys($specifics) as $name) {
            $name = (string) $name;
            if ($name !== '' && ! str_starts_with($name, '__')) {
                $fields[] = ['name' => $name, 'code' => '', 'req' => 'O'];
            }
        }

        return $fields === [] ? $specifics : $this->applyEnrich($specifics, $fields, $skuKey, $sku);
    }

    /**
     * @param  array<string, mixed>  $specifics
     * @param  list<array{name: string, code: string, req: string}>  $fields
     * @return array<string, mixed>
     */
    private function applyEnrich(array $specifics, array $fields, string $skuKey, string $sku): array
    {
        $sku = $sku !== '' ? $sku : $skuKey;
        $source = $this->sourceValues()[$skuKey] ?? [];
        $options = $this->optionsByLabel();

        $present = [];
        foreach ($specifics as $name => $value) {
            $present[$this->aspectKey((string) $name)] ??= (string) $name;
        }

        foreach ($fields as $field) {
            $own = $this->aspectKey($field['name']);
            if ($own === '' || in_array($field['code'], ['categoryCode', 'shopSku', 'productName', 'UPC'], true)) {
                continue;
            }
            $target = $present[$own] ?? $field['name'];
            $current = $this->blank((string) (is_scalar($specifics[$target] ?? null) ? $specifics[$target] : '')) ? '' : trim((string) $specifics[$target]);
            $choices = $options[$own] ?? [];

            if (in_array($own, self::FIXED_ALWAYS['brand'], true)) {
                $specifics[$target] = '5 Core';

                continue;
            }
            if (in_array($own, self::FIXED_ALWAYS['mpn'], true)) {
                $specifics[$target] = $sku;

                continue;
            }
            if ($current !== '') {
                continue;
            }
            if (in_array($own, self::FIXED_BLANK['manufacturer'], true)) {
                $specifics[$target] = '5 Core';

                continue;
            }
            if (in_array($own, self::FIXED_BLANK['origin'], true)) {
                $pick = $choices !== [] ? ($this->pickOption($choices, 'Imported') ?? $this->pickOption($choices, 'China')) : 'China';
                if ($pick !== null) {
                    $specifics[$target] = $pick;
                }

                continue;
            }

            foreach ($this->matchKeys($field['name']) as $matchKey) {
                if (! isset($source[$matchKey])) {
                    continue;
                }
                $value = $choices !== [] ? $this->pickOption($choices, $source[$matchKey]) : $source[$matchKey];
                if ($value !== null && $value !== '') {
                    $specifics[$target] = $value;
                    break;
                }
            }
        }

        return $specifics;
    }

    /**
     * The key of the master value (MarketplaceExportService::masterValues) a column head asks for, or null. Used for the
     * columns the export mapping has nothing for: Description, Short Description, Title, UPC, Color, Price, Weight,
     * Length / Width / Height, Bullet Point 1-5, Image URL 1-n ...
     */
    private function masterKeyForName(string $name): ?string
    {
        $k = $this->aspectKey($name);
        if ($k === '') {
            return null;
        }
        if (preg_match('/^(product|item|long|detailed|full|main)?description$/', $k) === 1) {
            return 'description';
        }
        if (preg_match('/^(short|brief|summary)(product|item)?description$/', $k) === 1) {
            return 'description_500';
        }
        if (preg_match('/^(product|item)?(title|name)$/', $k) === 1 && $k !== 'name') {
            return 'title';
        }
        if (in_array($k, ['upc', 'gtin', 'ean', 'barcode', 'upcgtin', 'upcean', 'productupc', 'gtin12'], true)) {
            return 'upc';
        }
        if (preg_match('/^colou?r(name|family)?$/', $k) === 1) {
            return 'color';
        }
        if (in_array($k, ['price', 'sellingprice', 'saleprice', 'offerprice'], true)) {
            return 'price';
        }
        if ($k === 'msrp') {
            return 'msrp';
        }
        if (in_array($k, ['listprice', 'regularprice'], true)) {
            return 'list_price';
        }
        if (preg_match('/^(item|product|shipping|package)?weight(lb|lbs|pounds)?$/', $k) === 1) {
            return 'weight_lb';
        }
        foreach (['length' => 'package_length', 'width' => 'package_width', 'height' => 'package_height'] as $dimension => $source) {
            if (preg_match('/^(item|product|package|shipping)?'.$dimension.'(in|inches)?$/', $k) === 1) {
                return $source;
            }
        }
        if (preg_match('/^(bulletpoint|bullet|keyfeature|keyproductfeature|feature|productfeature)s?([1-5])$/', $k, $m) === 1) {
            return 'bullet_'.$m[2];
        }
        if (preg_match('/^(main|primary)(image|imageurl|photo)$/', $k) === 1 || in_array($k, ['image', 'imageurl', 'image1', 'imageurl1'], true)) {
            return 'image_1';
        }
        if (preg_match('/^(additional|other|extra)?(image|imageurl|photo)(\d{1,2})$/', $k, $m) === 1 && (int) $m[3] >= 1 && (int) $m[3] <= 11) {
            return 'image_'.(int) $m[3];
        }

        return null;
    }

    /**
     * Gives the stored SKUs of this marketplace the values the masters (and eBay 1 Data / Amz Data) have gained since they
     * were last filled: a batch per call, round and round through all stored SKUs, so everything is revisited over a day or
     * two. Typed values are never replaced.
     *
     * @return array{checked: int, filled: int, skus: int, skipped: int}
     */
    public function refreshStored(int $limit = 60): array
    {
        $none = ['checked' => 0, 'filled' => 0, 'skus' => 0, 'skipped' => 0];
        if (! $this->ready()) {
            return $none;
        }
        $cursorKey = 'linked_item_data.refresh_cursor.'.$this->channel;
        $last = (string) Cache::get($cursorKey, '');
        $rows = DB::table($this->table())
            ->whereNotNull('category_path')
            ->where('category_path', '!=', '')
            ->where('sku', '>', $last)
            ->orderBy('sku')
            ->limit(max(1, $limit))
            ->get(['sku', 'category_path']);
        if ($rows->isEmpty()) {
            Cache::forget($cursorKey); // the next run starts again from the first SKU

            return $none;
        }
        Cache::forever($cursorKey, (string) $rows->last()->sku);

        $skus = [];
        $categories = [];
        foreach ($rows as $row) {
            $skus[] = (string) $row->sku;
            $categories[$this->skuKey((string) $row->sku)] = (string) $row->category_path;
        }

        return ['checked' => count($skus)] + $this->fill($skus, $categories);
    }

    /**
     * What eBay 1 Data and Amz Data hold per SKU: SKU key => match key => value (eBay 1 first, Amazon for what it lacks).
     *
     * @return array<string, array<string, string>>
     */
    private function sourceValues(): array
    {
        if ($this->sourceMemo !== null) {
            return $this->sourceMemo;
        }
        // Reading every eBay 1 / Amz Data row is slow and the export data page asks for it with every small batch, so the
        // result is kept for a few minutes (the background fill re-reads it when it needs fresh values).
        try {
            $cached = Cache::get('lid_source_values');
            if (is_array($cached)) {
                return $this->sourceMemo = $cached;
            }
        } catch (\Throwable) {
        }
        $this->sourceMemo = $this->readSourceValues();
        try {
            Cache::put('lid_source_values', $this->sourceMemo, 600);
        } catch (\Throwable) {
            // too big for this cache store: it is simply read again next time
        }

        return $this->sourceMemo;
    }

    /** @return array<string, array<string, string>> */
    private function readSourceValues(): array
    {
        $this->sourceMemo = [];
        foreach (['ebay1_item_specifics', 'amz1_item_specifics'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach (DB::table($table)->select(['sku', 'specifics'])->get() as $row) {
                $decoded = json_decode((string) $row->specifics, true);
                if (! is_array($decoded)) {
                    continue;
                }
                $key = $this->skuKey((string) $row->sku);
                foreach ($decoded as $name => $value) {
                    $name = (string) $name;
                    $value = is_scalar($value) ? trim((string) $value) : '';
                    if ($name === '' || str_starts_with($name, '__') || $this->blank($value)) {
                        continue;
                    }
                    foreach ($this->matchKeys($name) as $matchKey) {
                        $this->sourceMemo[$key][$matchKey] ??= $value;
                    }
                }
            }
        }

        return $this->sourceMemo;
    }

    /** @return array<string, list<string>> */
    private function optionsByLabel(): array
    {
        if ($this->optionMemo !== null) {
            return $this->optionMemo;
        }
        $this->optionMemo = [];
        $tpl = $this->template();
        foreach ($tpl['fields'] ?? [] as $f) {
            if (! empty($f['options'])) {
                $this->optionMemo[$this->aspectKey((string) $f['label'])] = array_values(array_map('strval', $f['options']));
            }
        }

        return $this->optionMemo;
    }

    /** @param  list<string>  $options */
    private function pickOption(array $options, string $value): ?string
    {
        $want = $this->aspectKey($value);
        foreach ($options as $option) {
            if ($this->aspectKey($option) === $want) {
                return $option;
            }
        }

        return null;
    }

    private function blank(string $value): bool
    {
        return in_array(strtolower(trim($value)), ['', 'does not apply', 'not applicable', 'n/a', '—'], true);
    }

    /**
     * The keys a column name can be matched by, best first: its own key, the same without a leading "Item" or a
     * trailing "Name" / "Number", then the shared key of its alias group.
     *
     * @return list<string>
     */
    private function matchKeys(string $name): array
    {
        if (isset($this->keysMemo[$name])) {
            return $this->keysMemo[$name];
        }
        $own = $this->aspectKey($name);
        if ($own === '') {
            return $this->keysMemo[$name] = [];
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

        return $this->keysMemo[$name] = array_values(array_unique($keys));
    }
}
