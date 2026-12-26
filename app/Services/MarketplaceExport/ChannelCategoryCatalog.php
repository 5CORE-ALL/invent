<?php

namespace App\Services\MarketplaceExport;

use App\Services\BestBuyApiService;
use App\Services\MacysApiService;
use App\Support\Marketplace\ChannelItemData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * The categories a marketplace accepts and the columns each one needs (table channel_item_categories).
 *
 * Two sources, both read-only towards the marketplace:
 *  - the marketplace API (Macy's: Mirakl H11 category tree, PM11 attributes of a category);
 *  - the template sheet the marketplace gives (Macy's: Data / Columns sheets, R / O / N per category).
 * A category read from the sheet keeps its sheet columns; the API only fills categories that have none.
 */
class ChannelCategoryCatalog
{
    /** Columns the Item Data page already shows in its own fixed columns. */
    private const SKIP_CODES = ['categorycode', 'shopsku', 'productname', 'upc', 'sku', 'category'];

    /** @var array<string, list<array<string, mixed>>> */
    private array $memo = [];

    public function ready(): bool
    {
        return Schema::hasTable('channel_item_categories');
    }

    /** @return list<array{id: int, path: string, code: string, source: string, has_fields: bool}> */
    public function all(string $channel): array
    {
        if (! $this->ready()) {
            return [];
        }
        if (isset($this->memo[$channel])) {
            return $this->memo[$channel];
        }
        if ($channel === 'topdawg') {
            $this->seedTopDawgCategories();
        }
        $out = [];
        foreach (DB::table('channel_item_categories')->where('channel', $channel)->orderBy('path')->get(['id', 'path', 'code', 'source', 'fields']) as $row) {
            $out[] = [
                'id' => (int) $row->id,
                'path' => (string) $row->path,
                'code' => (string) ($row->code ?? ''),
                'source' => (string) $row->source,
                'has_fields' => trim((string) ($row->fields ?? '')) !== '' && trim((string) $row->fields) !== '[]',
            ];
        }

        return $this->memo[$channel] = $out;
    }

    public function forget(): void
    {
        $this->memo = [];
    }

    /** @return array{id: int, path: string, code: string, source: string, has_fields: bool}|null */
    public function find(string $channel, string $path): ?array
    {
        $needle = $this->norm($path);
        if ($needle === '') {
            return null;
        }
        foreach ($this->all($channel) as $row) {
            if ($this->norm($row['path']) === $needle) {
                return $row;
            }
        }

        return null;
    }

    /** @return array{id: int, path: string, code: string, source: string, has_fields: bool}|null */
    public function findById(string $channel, int $id): ?array
    {
        foreach ($this->all($channel) as $row) {
            if ($row['id'] === $id) {
                return $row;
            }
        }

        return null;
    }

    /**
     * A category from a code (Macy's price data stores categoryCode), a full path, or the last name of a path when
     * only one category ends with it.
     *
     * @return array{id: int, path: string, code: string, source: string, has_fields: bool}|null
     */
    public function findLoose(string $channel, string $code, string $label = ''): ?array
    {
        $code = trim($code);
        $rows = $this->all($channel);
        if ($code !== '') {
            foreach ($rows as $row) {
                if ($row['code'] !== '' && strcasecmp($row['code'], $code) === 0) {
                    return $row;
                }
            }
            if (($hit = $this->find($channel, $code)) !== null) {
                return $hit;
            }
        }
        $label = trim($label);
        if ($label !== '') {
            if (($hit = $this->find($channel, $label)) !== null) {
                return $hit;
            }
            $end = $this->norm($label);
            $found = [];
            foreach ($rows as $row) {
                $parts = explode('/', $this->norm($row['path']));
                if (end($parts) === $end) {
                    $found[] = $row;
                }
            }
            if (count($found) === 1) {
                return $found[0];
            }
        }

        return null;
    }

    /**
     * Columns of a category: [{name, code, req}] without the columns the page already has.
     *
     * @return list<array{name: string, code: string, req: string}>
     */
    public function fields(string $channel, string $path): array
    {
        $row = $this->find($channel, $path);
        if ($row === null) {
            return [];
        }
        $json = DB::table('channel_item_categories')->where('id', $row['id'])->value('fields');
        $list = json_decode((string) $json, true);
        $out = [];
        foreach (is_array($list) ? $list : [] as $f) {
            $name = trim((string) ($f['name'] ?? ''));
            $code = trim((string) ($f['code'] ?? ''));
            if ($name === '' || in_array(strtolower($code), self::SKIP_CODES, true) || in_array(strtolower($name), ['category code', 'shop sku', 'product name'], true)) {
                continue;
            }
            $out[] = ['name' => $name, 'code' => $code, 'req' => ($f['req'] ?? 'O') === 'R' ? 'R' : 'O'];
        }

        return $out;
    }

    /**
     * Imports the categories and columns of an uploaded template (export_templates row, parsed).
     *
     * @param  array<string, mixed>  $tpl  MarketplaceExportService::template()
     * @return array{categories: int, columns: int}
     */
    public function importSheet(string $channel, array $tpl): array
    {
        $now = now();
        $count = 0;
        $columns = 0;
        foreach ((array) ($tpl['categories'] ?? []) as $category) {
            $category = trim((string) $category);
            if ($category === '') {
                continue;
            }
            $fields = [];
            foreach ((array) ($tpl['fields'] ?? []) as $f) {
                $flag = (string) ($f['req'][$category] ?? 'O');
                if ($flag === 'N') {
                    continue;
                }
                $fields[] = ['name' => (string) $f['label'], 'code' => (string) $f['code'], 'req' => $flag === 'R' ? 'R' : 'O'];
            }
            $hash = sha1($this->norm($category));
            $payload = [
                'path' => $category,
                'source' => 'sheet',
                'fields' => json_encode($fields, JSON_UNESCAPED_UNICODE),
                'fields_at' => $now,
                'updated_at' => $now,
            ];
            $exists = DB::table('channel_item_categories')->where('channel', $channel)->where('path_hash', $hash)->exists();
            if ($exists) {
                DB::table('channel_item_categories')->where('channel', $channel)->where('path_hash', $hash)->update($payload);
            } else {
                DB::table('channel_item_categories')->insert($payload + ['channel' => $channel, 'path_hash' => $hash, 'created_at' => $now]);
            }
            $count++;
            $columns += count($fields);
        }
        $this->forget();

        return ['categories' => $count, 'columns' => $columns];
    }

    /**
     * TopDawg has no category API and its template sheet is not a category list, so a page with no sheet had nothing
     * to pick in Change Category. The categories the app publishes TopDawg listings under become the categories of the
     * page, once, with the columns of the uploaded TopDawg sheet when there is one. Existing rows are kept.
     */
    private function seedTopDawgCategories(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        try {
            if (DB::table('channel_item_categories')->where('channel', 'topdawg')->where('source', 'api')->exists()) {
                return;
            }
            $baseFields = null;
            foreach (DB::table('channel_item_categories')->where('channel', 'topdawg')->where('source', 'sheet')->orderBy('id')->get(['fields']) as $row) {
                if (trim((string) ($row->fields ?? '')) !== '' && trim((string) $row->fields) !== '[]') {
                    $baseFields = $row->fields;
                    break;
                }
            }
            $now = now();
            foreach (\App\Services\MarketplaceManager\TopDawgListingPublishService::categoryCatalog() as $cat) {
                $hash = sha1($this->norm($cat['path']));
                if (DB::table('channel_item_categories')->where('channel', 'topdawg')->where('path_hash', $hash)->exists()) {
                    continue;
                }
                DB::table('channel_item_categories')->insert([
                    'channel' => 'topdawg', 'path' => $cat['path'], 'path_hash' => $hash, 'code' => $cat['id'], 'source' => 'api',
                    'fields' => $baseFields, 'fields_at' => $baseFields !== null ? $now : null,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('TopDawg categories could not be added to Item Data', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Macy's category tree from the API (H11): every leaf category with its code. Existing rows keep their columns.
     *
     * @return array{count: int, error: string}
     */
    public function fetchTree(string $channel): array
    {
        if ($channel === 'doba') {
            return $this->syncDobaCategories();
        }
        $api = $this->api($channel);
        $label = $this->label($channel);
        if ($api === null) {
            return ['count' => 0, 'error' => $label.' has no category API in the app. Upload its template sheet instead.'];
        }
        if (! $api->isConfigured()) {
            return ['count' => 0, 'error' => $label.' API key is not set on this server.'];
        }
        try {
            $tree = $api->refreshMiraklMcmHierarchies();
        } catch (\Throwable $e) {
            Log::warning($label.' category tree failed', ['error' => $e->getMessage()]);

            return ['count' => 0, 'error' => $e->getMessage()];
        }
        if ($tree === []) {
            return ['count' => 0, 'error' => $label.' returned no categories (H11). Check the MCM API key, or upload the template sheet.'];
        }

        $byCode = [];
        $hasChildren = [];
        foreach ($tree as $node) {
            $byCode[$node['code']] = $node;
            if ($node['parent_code'] !== '') {
                $hasChildren[$node['parent_code']] = true;
            }
        }
        $now = now();
        $count = 0;
        foreach ($byCode as $code => $node) {
            if (isset($hasChildren[$code])) {
                continue; // only leaf categories can hold a product
            }
            $parts = [];
            $cursor = $code;
            $guard = 0;
            while ($cursor !== '' && isset($byCode[$cursor]) && $guard++ < 12) {
                array_unshift($parts, $byCode[$cursor]['label'] !== '' ? $byCode[$cursor]['label'] : $cursor);
                $cursor = $byCode[$cursor]['parent_code'];
            }
            $path = mb_substr(implode('/', $parts), 0, 500);
            $hash = sha1($this->norm($path));
            $existing = DB::table('channel_item_categories')->where('channel', $channel)->where('path_hash', $hash)->first(['id', 'code']);
            if ($existing) {
                if (trim((string) $existing->code) !== $code) {
                    DB::table('channel_item_categories')->where('id', $existing->id)->update(['code' => $code, 'updated_at' => $now]);
                }
            } else {
                DB::table('channel_item_categories')->insert([
                    'channel' => $channel, 'path' => $path, 'path_hash' => $hash, 'code' => $code, 'source' => 'api',
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            $count++;
        }
        $this->forget();

        return ['count' => $count, 'error' => ''];
    }

    /**
     * Doba: the categories Doba holds for your products (doba_metrics.cat_id, read from Doba's product list) become categories of
     * the page. Doba's template sheet is one flat sheet ("All products"), so each of them gets that sheet's columns.
     *
     * @return array{count: int, error: string}
     */
    private function syncDobaCategories(): array
    {
        try {
            $tree = app(\App\Services\DobaApiService::class)->savedCategoryTree();
        } catch (\Throwable $e) {
            return ['count' => 0, 'error' => $e->getMessage()];
        }
        if ($tree === []) {
            return ['count' => 0, 'error' => 'Doba category names are not downloaded yet: run php artisan doba:categories on the server once.'];
        }
        if (! Schema::hasTable('doba_metrics') || ! Schema::hasColumn('doba_metrics', 'cat_id')) {
            return ['count' => 0, 'error' => 'Doba category ids are not stored yet (doba_metrics.cat_id).'];
        }
        $ids = DB::table('doba_metrics')->whereNotNull('cat_id')->where('cat_id', '!=', '')->distinct()->pluck('cat_id')->map(fn ($v) => trim((string) $v))->filter()->all();

        $baseFields = null;
        foreach (DB::table('channel_item_categories')->where('channel', 'doba')->where('source', 'sheet')->orderBy('id')->get(['fields']) as $row) {
            if (trim((string) ($row->fields ?? '')) !== '' && trim((string) $row->fields) !== '[]') {
                $baseFields = $row->fields;
                break;
            }
        }

        $now = now();
        $count = 0;
        foreach ($ids as $id) {
            $name = trim((string) ($tree[$id]['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $path = $name;
            $hash = sha1($this->norm($path));
            $existing = DB::table('channel_item_categories')->where('channel', 'doba')->where('path_hash', $hash)->first(['id', 'code']);
            if ($existing && trim((string) $existing->code) !== '' && trim((string) $existing->code) !== $id) {
                // two Doba categories with the same name (e.g. Megaphones): keep both, told apart by their id
                $path = $name.' ('.$id.')';
                $hash = sha1($this->norm($path));
                $existing = DB::table('channel_item_categories')->where('channel', 'doba')->where('path_hash', $hash)->first(['id', 'code']);
            }
            if ($existing) {
                if (trim((string) $existing->code) !== $id) {
                    DB::table('channel_item_categories')->where('id', $existing->id)->update(['code' => $id, 'updated_at' => $now]);
                }
            } else {
                DB::table('channel_item_categories')->insert([
                    'channel' => 'doba', 'path' => mb_substr($path, 0, 500), 'path_hash' => $hash, 'code' => $id, 'source' => 'api',
                    'fields' => $baseFields, 'fields_at' => $baseFields !== null ? $now : null,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            $count++;
        }
        $this->forget();

        return ['count' => $count, 'error' => ''];
    }

    /** Adds one Doba category (id + name) as a category of the page, with the flat sheet's columns, when it is not there yet. */
    public function ensureDobaCategory(string $id, string $name): void
    {
        $id = trim($id);
        $name = trim($name);
        if ($id === '' || $name === '' || ! $this->ready()) {
            return;
        }
        foreach ($this->all('doba') as $row) {
            if (strcasecmp($row['code'], $id) === 0) {
                return;
            }
        }
        $path = $name;
        $hash = sha1($this->norm($path));
        if (DB::table('channel_item_categories')->where('channel', 'doba')->where('path_hash', $hash)->exists()) {
            $path = $name.' ('.$id.')';
            $hash = sha1($this->norm($path));
        }
        $baseFields = null;
        foreach (DB::table('channel_item_categories')->where('channel', 'doba')->where('source', 'sheet')->orderBy('id')->get(['fields']) as $row) {
            if (trim((string) ($row->fields ?? '')) !== '' && trim((string) $row->fields) !== '[]') {
                $baseFields = $row->fields;
                break;
            }
        }
        $now = now();
        DB::table('channel_item_categories')->updateOrInsert(
            ['channel' => 'doba', 'path_hash' => $hash],
            ['path' => mb_substr($path, 0, 500), 'code' => $id, 'source' => 'api', 'fields' => $baseFields,
                'fields_at' => $baseFields !== null ? $now : null, 'created_at' => $now, 'updated_at' => $now]
        );
        $this->forget();
    }

    /**
     * The columns of one category from the API (PM11). A category that already has columns from the sheet is kept.
     *
     * @return array{ok: bool, columns: int, message: string}
     */
    public function fetchFields(string $channel, int $id, bool $force = false): array
    {
        $row = DB::table('channel_item_categories')->where('channel', $channel)->where('id', $id)->first();
        if (! $row) {
            return ['ok' => false, 'columns' => 0, 'message' => 'Category not found.'];
        }
        $have = json_decode((string) ($row->fields ?? ''), true);
        if (! $force && is_array($have) && $have !== []) {
            return ['ok' => true, 'columns' => count($have), 'message' => ''];
        }
        $api = $this->api($channel);
        if ($api === null || trim((string) ($row->code ?? '')) === '') {
            return ['ok' => false, 'columns' => 0, 'message' => 'No columns known for this category. Upload the template sheet that has it.'];
        }
        if (! $api->isConfigured()) {
            return ['ok' => false, 'columns' => 0, 'message' => $this->label($channel).' API key is not set on this server.'];
        }
        try {
            $attributes = $api->miraklMcmCategoryAttributes((string) $row->code);
        } catch (\Throwable $e) {
            return ['ok' => false, 'columns' => 0, 'message' => $e->getMessage()];
        }
        $fields = [];
        foreach ($attributes as $a) {
            if (! is_array($a)) {
                continue;
            }
            $code = trim((string) ($a['code'] ?? ''));
            $label = trim((string) ($a['label'] ?? '')) ?: $code;
            if ($code === '' || strtoupper((string) ($a['role'] ?? '')) === 'CATEGORY') {
                continue;
            }
            $required = ($a['required'] ?? false) === true || strtoupper((string) ($a['requirement_level'] ?? '')) === 'REQUIRED';
            $fields[] = ['name' => $label, 'code' => $code, 'req' => $required ? 'R' : 'O'];
        }
        if ($fields === []) {
            return ['ok' => false, 'columns' => 0, 'message' => $this->label($channel).' returned no attributes for this category.'];
        }
        DB::table('channel_item_categories')->where('id', $row->id)->update([
            'fields' => json_encode($fields, JSON_UNESCAPED_UNICODE), 'fields_at' => now(), 'updated_at' => now(),
        ]);
        $this->forget();

        return ['ok' => true, 'columns' => count($fields), 'message' => ''];
    }

    /** True when the app can read this marketplace's category tree from its API (Mirakl MCM: Macy's, Best Buy). */
    public function hasApi(string $channel): bool
    {
        return in_array($channel, self::API_CHANNELS, true);
    }

    private const API_CHANNELS = ['macys', 'bestbuyusa'];

    private function api(string $channel): MacysApiService|BestBuyApiService|null
    {
        return match ($channel) {
            'macys' => new MacysApiService,
            'bestbuyusa' => new BestBuyApiService,
            default => null,
        };
    }

    private function label(string $channel): string
    {
        return ChannelItemData::find($channel)['label'] ?? $channel;
    }

    public function norm(string $path): string
    {
        $parts = preg_split('#\s*(?:/|>)\s*#u', mb_strtolower(trim($path))) ?: [];

        return implode('/', array_values(array_filter(array_map('trim', $parts), static fn ($p) => $p !== '')));
    }
}
