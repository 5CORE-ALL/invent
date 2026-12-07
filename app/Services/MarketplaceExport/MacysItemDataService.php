<?php

namespace App\Services\MarketplaceExport;

use App\Support\Marketplace\AutomatedListingPage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Macy's Data page (/macys-item-data): which Macy's category a SKU is in, the columns that category needs, and the
 * values our masters can already give for them.
 *
 *  - The category of a SKU: the one stored on the page, else the category Macy's holds for the live offer
 *    (macys_price_data), else the category of a SKU under the same parent. Always a category of the catalog.
 *  - A new active CP Master SKU is a row of the page by itself (the rows are the CP Master listing rows). sync() also gives
 *    it a stored row, its parent's category and every value the masters know, so only the missing fields stay red.
 */
class MacysItemDataService
{
    public const CHANNEL = 'macys';

    public const TABLE = 'cid_macys_item_specifics';

    public function __construct(
        private readonly ChannelCategoryCatalog $catalog,
        private readonly MarketplaceExportService $export,
    ) {}

    public function ready(): bool
    {
        return Schema::hasTable(self::TABLE);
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
            foreach (DB::table(self::TABLE)->whereNotNull('category_path')->where('category_path', '!=', '')->get(['sku', 'category_path']) as $row) {
                $hit = $this->catalog->find(self::CHANNEL, (string) $row->category_path);
                if ($hit !== null) {
                    $byKey[$this->skuKey((string) $row->sku)] = $hit['path'];
                }
            }
        }

        if (Schema::hasTable('macys_price_data') && Schema::hasColumn('macys_price_data', 'category_code')) {
            $cols = array_values(array_filter(['sku', 'product_sku', 'category_code', 'category_label'], static fn ($c) => Schema::hasColumn('macys_price_data', $c)));
            $rows = DB::table('macys_price_data')->whereNotNull('category_code')->where('category_code', '!=', '')->orderBy('id')->get($cols);
            foreach ($rows as $row) {
                $hit = $this->catalog->findLoose(self::CHANNEL, (string) $row->category_code, (string) ($row->category_label ?? ''));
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

        return $out;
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
        $tpl = $this->export->template(self::CHANNEL);
        if ($tpl === null || ! $this->ready()) {
            return ['filled' => 0, 'skus' => 0, 'skipped' => count($skus)];
        }
        $mapping = $this->export->mapping(self::CHANNEL);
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
            $fieldsMemo[$category] ??= $this->catalog->fields(self::CHANNEL, $category);
            $columns = $fieldsMemo[$category];
            if ($columns === []) {
                $skipped++;

                continue;
            }

            $stored = DB::table(self::TABLE)->where('sku', $key)->first();
            $specifics = $stored ? (json_decode((string) $stored->specifics, true) ?: []) : [];
            $specifics = is_array($specifics) ? $specifics : [];

            $resolved = $this->export->resolve($tpl, isset($inTemplate[$category]) ? $category : '', $mapping, [], $this->export->masterValues($sku));
            $have = [];
            foreach ($specifics as $name => $value) {
                if (trim((string) (is_scalar($value) ? $value : '')) !== '') {
                    $have[$this->aspectKey((string) $name)] = (string) $name;
                }
            }

            $changed = 0;
            foreach ($columns as $column) {
                if ($column['req'] !== 'R') {
                    continue; // only the columns the page shows (required ones) are stored, optional ones stay on the export page
                }
                $k = $this->aspectKey($column['name']);
                if (isset($have[$k])) {
                    continue;
                }
                $r = $resolved[$column['code']] ?? null;
                if ($r === null || ! $r['applicable'] || $r['value'] === '' || $r['invalid']) {
                    continue;
                }
                $specifics[$column['name']] = $r['value'];
                $changed++;
            }

            $payload = ['specifics' => json_encode($specifics, JSON_UNESCAPED_UNICODE), 'updated_at' => now()];
            if ($stored) {
                if ($changed > 0) {
                    DB::table(self::TABLE)->where('sku', $key)->update($payload);
                }
            } else {
                DB::table(self::TABLE)->insert($payload + ['sku' => $key, 'category_path' => $category, 'created_at' => now()]);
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
        $listing = AutomatedListingPage::rows(self::CHANNEL, false, false);
        $categories = $this->categoriesBySku($listing);
        $known = array_flip(array_map(fn ($s) => $this->skuKey((string) $s), DB::table(self::TABLE)->pluck('sku')->all()));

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
}
