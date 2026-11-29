<?php

namespace App\Services\MarketplaceManager;

use App\Services\TikTokShopService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * TikTok 1 / TikTok 2 Data pages: reads the category and the item specifics (product attributes) of a live TikTok Shop
 * product exactly as TikTok holds them, and sends edited item specifics back with Partial Edit Product.
 *
 * TikTok answers a product with product_attributes [{id, name, values: [{id, name}]}] and a category_chains list; the
 * attribute list of a category (name, type, values TikTok allows) comes from GET /product/.../categories/{id}/attributes.
 */
class TikTokDataService
{
    public const SHOP = 'tiktok';

    /** $shop is the TikTok shop key (tiktok = TikTok 1, tiktok2): its own category file and attribute cache. */
    public function __construct(private TikTokShopService $api, private string $shop = self::SHOP) {}

    public string $lastError = '';

    public static function key(string $name): string
    {
        return strtolower(preg_replace('/[^a-z0-9]+/i', '', $name) ?? $name);
    }

    // ---- Reading ----

    /** @return array<string, mixed> */
    public function detail(string $productId, bool $fresh = false): array
    {
        return $this->api->productDetail($productId, $fresh);
    }

    /**
     * The leaf category TikTok holds for a product.
     *
     * @param  array<string, mixed>  $detail
     * @return array{id: int, name: string}  name is the path "A > B > C" when TikTok gives the chain
     */
    public function categoryOf(array $detail): array
    {
        $id = 0;
        $names = [];
        $chains = $detail['category_chains'] ?? $detail['categories'] ?? [];
        $leaf = 0;
        foreach ((array) $chains as $row) {
            if (! is_array($row)) {
                continue;
            }
            $name = trim((string) ($row['local_name'] ?? $row['name'] ?? $row['category_name'] ?? ''));
            if ($name !== '') {
                $names[] = $name;
            }
            $rowId = (int) ($row['id'] ?? $row['category_id'] ?? 0);
            if ($rowId > 0 && (! array_key_exists('is_leaf', $row) || ! empty($row['is_leaf']))) {
                $leaf = $rowId;
            } elseif ($rowId > 0 && $leaf === 0) {
                $id = $rowId;
            }
        }
        if ($leaf > 0) {
            $id = $leaf;
        }
        if ($id <= 0) {
            foreach (['leaf_category_id', 'category_id'] as $key) {
                if ((int) ($detail[$key] ?? 0) > 0) {
                    $id = (int) $detail[$key];
                    break;
                }
            }
        }
        if ($id <= 0) {
            $category = is_array($detail['category'] ?? null) ? $detail['category'] : [];
            $id = (int) ($category['id'] ?? $category['category_id'] ?? 0);
            if ($names === [] && ! empty($category['local_name'])) {
                $names[] = trim((string) $category['local_name']);
            }
        }

        return ['id' => $id, 'name' => implode(' > ', $names)];
    }

    private static function templateFile(int $catId, string $shop): string
    {
        return 'tiktok_cache/'.$shop.'_tpl_'.$catId.'.json';
    }

    /**
     * What is kept for a category: 'ready' (attribute list stored), 'empty' (TikTok gave none, tried less than a day ago)
     * or 'none' (never loaded, or too old). Reading never calls TikTok.
     *
     * @return array{state: string, props: list<array<string, mixed>>}
     */
    public static function cachedTemplate(int $catId, string $shop = self::SHOP): array
    {
        try {
            $disk = Storage::disk('local');
            $file = self::templateFile($catId, $shop);
            if ($catId > 0 && $disk->exists($file)) {
                $cached = json_decode((string) $disk->get($file), true);
                if (is_array($cached)) {
                    $age = now()->timestamp - (int) ($cached['at'] ?? 0);
                    if (! empty($cached['props']) && $age < 14 * 86400) {
                        return ['state' => 'ready', 'props' => $cached['props']];
                    }
                    if (empty($cached['props']) && $age < 86400) {
                        return ['state' => 'empty', 'props' => []];
                    }
                }
            }
        } catch (\Throwable $e) {
            // no cache
        }

        return ['state' => 'none', 'props' => []];
    }

    /**
     * The attributes of a TikTok category, kept in a file for two weeks.
     *
     * @return list<array<string, mixed>> id, name, isSale, required, multiple, custom, values [[id, name]]
     */
    public function template(int $catId, bool $fresh = false): array
    {
        $this->lastError = '';
        if ($catId <= 0) {
            return [];
        }
        if (! $fresh) {
            $cached = self::cachedTemplate($catId, $this->shop);
            if ($cached['state'] === 'ready') {
                return $cached['props'];
            }
        }

        $props = [];
        foreach ($this->api->categoryAttributeList((string) $catId) as $attr) {
            $props[] = $this->compact($attr);
        }
        $props = array_values(array_filter($props, static fn ($p) => $p['id'] !== '' && $p['name'] !== ''));
        $file = self::templateFile($catId, $this->shop);
        if ($props === []) {
            $this->lastError = $this->api->lastCategoryAttributeError !== ''
                ? $this->api->lastCategoryAttributeError
                : 'TikTok returned no attributes for category '.$catId.'.';
            Log::warning('TikTokData: no category attributes returned', ['shop' => $this->shop, 'category_id' => $catId, 'error' => $this->lastError]);
            try {
                Storage::disk('local')->put($file, json_encode(['at' => now()->timestamp, 'props' => []]));
            } catch (\Throwable $e) {
                // not remembered
            }

            return [];
        }
        try {
            Storage::disk('local')->put($file, json_encode(['at' => now()->timestamp, 'props' => $props], JSON_UNESCAPED_UNICODE));
        } catch (\Throwable $e) {
            // not cached
        }

        return $props;
    }

    /**
     * @param  array<string, mixed>  $attr
     * @return array<string, mixed>
     */
    private function compact(array $attr): array
    {
        $values = [];
        foreach ((array) ($attr['values'] ?? $attr['value_list'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $vid = trim((string) ($row['id'] ?? $row['value_id'] ?? ''));
            $label = trim((string) ($row['name'] ?? $row['value_name'] ?? $row['value'] ?? ''));
            if ($label !== '') {
                $values[] = [$vid, $label];
            }
        }
        $type = strtoupper((string) ($attr['type'] ?? $attr['attribute_type'] ?? ''));
        $required = ! empty($attr['is_requried']) || ! empty($attr['is_required']) || ! empty($attr['is_mandatory']);

        return [
            'id' => trim((string) ($attr['id'] ?? $attr['attribute_id'] ?? '')),
            'name' => trim((string) ($attr['name'] ?? $attr['attribute_name'] ?? '')),
            'isSale' => str_contains($type, 'SALES'),
            'required' => $required,
            'multiple' => ! empty($attr['is_multiple_selection']) || ! empty($attr['is_multiple']),
            'custom' => ! empty($attr['is_customizable']) || ! empty($attr['is_custom']),
            'values' => $values,
        ];
    }

    /**
     * Saves a category's attribute names as its columns (the channel's extra_columns table), so the fields stay with
     * the category instead of only with the SKU that was pulled. Names already stored are left as they are.
     *
     * @param  list<string>  $names
     */
    public function saveCategoryColumns(string $itemTable, string $path, array $names): void
    {
        $path = trim($path);
        $extra = preg_replace('/item_specifics$/', 'extra_columns', $itemTable);
        if ($path === '' || $names === [] || $extra === null || $extra === $itemTable || ! Schema::hasTable($extra)) {
            return;
        }
        $hash = sha1(mb_strtolower($path));
        $have = [];
        foreach (DB::table($extra)->where('category_hash', $hash)->pluck('name_key') as $key) {
            $have[(string) $key] = true;
        }
        $now = now();
        foreach ($names as $name) {
            $name = trim((string) $name);
            $key = self::key($name);
            if ($name === '' || $key === '' || isset($have[$key])) {
                continue;
            }
            try {
                DB::table($extra)->insert([
                    'category' => mb_substr($path, 0, 500),
                    'category_hash' => $hash,
                    'name' => mb_substr($name, 0, 191),
                    'name_key' => mb_substr($key, 0, 191),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } catch (\Throwable $e) {
                // Another SKU of this category saved the same column a moment earlier.
            }
            $have[$key] = true;
        }
    }

    /**
     * The item-specific columns of a category: every attribute that is not a variation option.
     *
     * @param  list<array<string, mixed>>  $tpl
     * @return list<string>
     */
    public static function columnNames(array $tpl): array
    {
        $names = [];
        foreach ($tpl as $prop) {
            $name = (string) ($prop['name'] ?? '');
            if ($name !== '' && empty($prop['isSale']) && ! preg_match('/\b(upc|gtin|ean|isbn|barcode)\b/i', $name)) {
                $names[] = $name;
            }
        }

        return $names;
    }

    /**
     * The attribute entries TikTok holds on a product.
     *
     * @param  array<string, mixed>  $detail
     * @return list<array<string, mixed>>
     */
    private function attributeEntries(array $detail): array
    {
        $out = [];
        foreach ((array) ($detail['product_attributes'] ?? []) as $entry) {
            if (is_array($entry)) {
                $out[] = $entry;
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return list<string>
     */
    private function entryValues(array $entry): array
    {
        $out = [];
        foreach ((array) ($entry['values'] ?? []) as $value) {
            $text = is_array($value) ? trim((string) ($value['name'] ?? $value['value_name'] ?? $value['value'] ?? '')) : trim((string) $value);
            if ($text !== '') {
                $out[] = $text;
            }
        }

        return $out;
    }

    /**
     * Reads one product from TikTok and stores its category and item specifics.
     *
     * @return array{ok: bool, message: string, category: string, properties: int}
     */
    public function pull(string $table, string $sku, string $productId, array $keepKeys = [], bool $fresh = true): array
    {
        $detail = $this->detail($productId, $fresh);
        if ($detail === []) {
            return ['ok' => false, 'message' => 'TikTok did not return the product (product ID '.$productId.').', 'category' => '', 'properties' => 0];
        }
        $cat = $this->categoryOf($detail);
        $tpl = $this->template($cat['id']);

        $path = $cat['id'] > 0 ? TikTokCategoryTree::path($this->shop, (string) $cat['id']) : '';
        if ($path === '') {
            $path = $cat['name'];
        }
        if ($path === '' && $cat['id'] > 0) {
            $path = 'Category '.$cat['id'];
        }

        $byId = [];
        foreach ($tpl as $prop) {
            $byId[$prop['id']] = $prop;
        }

        $specifics = [];
        // Every attribute of the category is a column, blank when the product has no value for it.
        foreach ($tpl as $prop) {
            if ($prop['name'] !== '' && ! $prop['isSale'] && ! preg_match('/\b(upc|gtin|ean|isbn|barcode)\b/i', $prop['name'])) {
                $specifics[$prop['name']] = '';
            }
        }
        foreach ($this->attributeEntries($detail) as $entry) {
            $id = trim((string) ($entry['id'] ?? $entry['attribute_id'] ?? ''));
            $attr = $byId[$id] ?? null;
            if ($attr !== null && $attr['isSale']) {
                continue;
            }
            $name = $attr !== null ? (string) $attr['name'] : trim((string) ($entry['name'] ?? $entry['attribute_name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $value = implode(', ', $this->entryValues($entry));
            if ($value === '') {
                continue;
            }
            $specifics[$name] = ($specifics[$name] ?? '') !== '' ? $specifics[$name].', '.$value : $value;
        }
        if ($tpl === [] && $specifics === []) {
            Log::warning('TikTokData: nothing readable', ['shop' => $this->shop, 'sku' => $sku, 'product_id' => $productId, 'cat' => $cat['id'], 'keys' => array_keys($detail)]);
        }

        $key = strtoupper(trim(str_replace("\u{00a0}", ' ', $sku)));
        $stored = DB::table($table)->where('sku', $key)->first();
        $old = $stored ? json_decode((string) $stored->specifics, true) : [];
        $old = is_array($old) ? $old : [];
        // Edits that are not on TikTok yet are kept, and so are the title and price waiting for Push.
        foreach ($old as $name => $value) {
            $oldKey = self::key((string) $name);
            if (str_starts_with((string) $name, '__ebay_')) {
                $specifics[$name] = $value;
            } elseif (isset($keepKeys[$oldKey])) {
                foreach (array_keys($specifics) as $existing) {
                    if (self::key((string) $existing) === $oldKey) {
                        unset($specifics[$existing]);
                    }
                }
                $specifics[$name] = $value;
            }
        }
        $specifics['__product_title'] = trim((string) ($detail['title'] ?? ''));

        $payload = [
            'item_id' => $productId,
            'category_id' => $cat['id'] > 0 ? (string) $cat['id'] : null,
            'category_path' => $path !== '' ? mb_substr($path, 0, 255) : null,
            'specifics' => json_encode($specifics, JSON_UNESCAPED_UNICODE),
            'pulled_at' => now(),
            'updated_at' => now(),
        ];
        if ($stored) {
            DB::table($table)->where('sku', $key)->update($payload);
        } else {
            DB::table($table)->insert($payload + ['sku' => $key, 'created_at' => now()]);
        }

        // The category keeps the field list, so every SKU of it shows these columns, not only the one just pulled.
        if ($tpl !== []) {
            $this->saveCategoryColumns($table, $path, self::columnNames($tpl));
        }

        $filled = count(array_filter($specifics, static fn ($v, $k) => ! str_starts_with((string) $k, '__') && trim((string) $v) !== '', ARRAY_FILTER_USE_BOTH));

        return [
            'ok' => true,
            'message' => ($path !== '' ? $path : 'No category').': '.$filled.' item specific'.($filled === 1 ? '' : 's')
                .($tpl === [] ? ' (the category attribute list could not be read, so only the names TikTok returned are shown)' : ''),
            'category' => $path,
            'properties' => $filled,
        ];
    }

    // ---- Writing (only on the SKUs the user ticks) ----

    /**
     * Sends edited item specifics of one product with Partial Edit Product, then reads the product back.
     * Every attribute TikTok already holds is sent again unchanged, so only the edited ones differ.
     *
     * @param  array<string, string>  $edits  attribute name => value
     * @return array{success: bool, message: string, applied: list<string>}
     */
    public function pushProperties(string $productId, array $edits): array
    {
        $detail = $this->detail($productId, true);
        if ($detail === []) {
            return ['success' => false, 'message' => 'TikTok did not return the product, so nothing was sent.', 'applied' => []];
        }
        $cat = $this->categoryOf($detail);
        $tpl = $this->template($cat['id']);
        if ($tpl === []) {
            return ['success' => false, 'message' => 'The TikTok attribute list of this category could not be read, so nothing was sent.', 'applied' => []];
        }

        $byKey = [];
        foreach ($tpl as $prop) {
            if ($prop['name'] !== '') {
                $byKey[self::key($prop['name'])] = $prop;
            }
        }

        // What TikTok holds now, attribute by attribute (ids and value ids/names only).
        $current = [];
        foreach ($this->attributeEntries($detail) as $entry) {
            $id = trim((string) ($entry['id'] ?? $entry['attribute_id'] ?? ''));
            $values = [];
            foreach ((array) ($entry['values'] ?? []) as $value) {
                if (! is_array($value)) {
                    $name = trim((string) $value);
                    if ($name !== '') {
                        $values[] = ['name' => $name];
                    }

                    continue;
                }
                $row = [];
                $valueId = trim((string) ($value['id'] ?? $value['value_id'] ?? ''));
                $valueName = trim((string) ($value['name'] ?? $value['value_name'] ?? ''));
                if ($valueId !== '') {
                    $row['id'] = $valueId;
                }
                if ($valueName !== '') {
                    $row['name'] = $valueName;
                }
                if ($row !== []) {
                    $values[] = $row;
                }
            }
            if ($id !== '' && $values !== []) {
                $current[$id] = ['id' => $id, 'values' => $values];
            }
        }

        $applied = [];
        $problems = [];
        $expect = [];
        foreach ($edits as $name => $value) {
            $prop = $byKey[self::key((string) $name)] ?? null;
            $value = trim((string) $value);
            if ($prop === null) {
                $problems[] = '"'.$name.'" is not an attribute of this TikTok category';

                continue;
            }
            if ($prop['isSale']) {
                $problems[] = '"'.$name.'" is a variation option, not an item specific';

                continue;
            }
            if ($value === '') {
                continue;
            }
            $wanted = $prop['multiple']
                ? array_values(array_filter(array_map('trim', explode(',', $value)), static fn ($v) => $v !== ''))
                : [$value];
            $rows = [];
            $bad = [];
            foreach ($wanted as $one) {
                $hit = null;
                foreach ($prop['values'] as [$valueId, $label]) {
                    if (mb_strtolower(trim((string) $label)) === mb_strtolower($one)) {
                        $hit = ['id' => (string) $valueId, 'name' => (string) $label];
                        break;
                    }
                }
                if ($hit !== null) {
                    $rows[] = array_filter($hit, static fn ($v) => $v !== '');
                } elseif ($prop['values'] === [] || $prop['custom']) {
                    $rows[] = ['name' => $one];
                } else {
                    $bad[] = $one;
                }
            }
            if ($bad !== []) {
                $sample = implode(', ', array_slice(array_map(static fn ($r) => (string) $r[1], $prop['values']), 0, 8));
                $problems[] = '"'.implode(', ', $bad).'" is not one of the values TikTok allows for '.$name.' (for example: '.$sample.')';

                continue;
            }
            $current[$prop['id']] = ['id' => $prop['id'], 'values' => $rows];
            $applied[] = (string) $name;
            $expect[(string) $name] = ['prop' => $prop, 'values' => array_map(static fn ($r) => (string) ($r['name'] ?? ''), $rows)];
        }

        if ($applied === []) {
            return [
                'success' => false,
                'message' => $problems !== [] ? implode('; ', $problems).'.' : 'No item specific values to send.',
                'applied' => [],
            ];
        }
        $notes = $problems !== [] ? ' Not sent: '.implode('; ', $problems).'.' : '';

        $res = $this->api->editProductFields($productId, ['product_attributes' => array_values($current)]);
        if (! ($res['success'] ?? false)) {
            Log::warning('TikTokData: attribute update rejected', ['shop' => $this->shop, 'product_id' => $productId, 'error' => $res['message'] ?? '', 'sent' => $applied]);

            return ['success' => false, 'message' => 'TikTok rejected the item specifics: '.trim((string) ($res['message'] ?? 'unknown error')), 'applied' => []];
        }

        // The product is read back: a field TikTok drops is reported, not shown as sent.
        $missing = [];
        foreach ([2, 4] as $wait) {
            sleep($wait);
            $after = $this->detail($productId, true);
            if ($after === []) {
                break;
            }
            $missing = [];
            foreach ($expect as $name => $info) {
                $found = false;
                foreach ($this->attributeEntries($after) as $entry) {
                    if (trim((string) ($entry['id'] ?? '')) !== $info['prop']['id']) {
                        continue;
                    }
                    $have = array_map('mb_strtolower', $this->entryValues($entry));
                    $found = true;
                    foreach ($info['values'] as $want) {
                        if (! in_array(mb_strtolower($want), $have, true)) {
                            $found = false;
                        }
                    }
                    break;
                }
                if (! $found) {
                    $missing[] = $name;
                }
            }
            if ($missing === []) {
                return ['success' => true, 'message' => 'Item specifics updated on TikTok ('.implode(', ', $applied).').'.$notes, 'applied' => $applied];
            }
        }
        if ($missing !== []) {
            return [
                'success' => false,
                'message' => 'TikTok accepted the update but the live product still shows the old value of '.implode(', ', $missing)
                    .'. It may be waiting for TikTok review.',
                'applied' => [],
            ];
        }

        return ['success' => true, 'message' => 'Item specifics sent to TikTok ('.implode(', ', $applied).'); the live product could not be read back.'.$notes, 'applied' => $applied];
    }
}
